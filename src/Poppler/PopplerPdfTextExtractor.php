<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PageDrawing;
use PdfReader\Layout\PdfImageListReader;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Profile\Conventions;

/**
 * Reads PDFs with the poppler programs pdfinfo (page count), pdftotext (text), pdftohtml (layout), pdfimages (list of
 * the images) and pdftocairo (drawings of the pages, for the vector graphics), all installed on the host.
 *
 * The PDF reaches pdftotext through a pipe, so no file is written for the text. The other programs, and pdftotext when it
 * writes the word boxes for the layout, need a file, which is created with mode 0600 in the system's temporary directory
 * and removed again in every case. `pdfimages -list` only lists the images and `pdftocairo -svg … -` writes the drawing
 * to its standard output: no image file is written.
 *
 * What extractLayout() reads from the drawings of its pages is kept for extractVectorRegions(), so that no page is drawn
 * twice. That call lets go of it (16 MB for the 446 pages of bl-afp-2027-2030); without the call it stays until another PDF comes.
 */
final class PopplerPdfTextExtractor implements PdfTextExtractor
{
    /** The longest the reading of the drawn rules takes in all; a document of many tables has about 200 pages to draw. */
    private const RULED_LINES_BUDGET_SECONDS = 45;

    private readonly PopplerXmlLayoutReader $layoutReader;

    /** Of the PDF whose layout was read last; null when its graphics are read too. */
    private ?DrawnPagesOfAPdf $drawnPages = null;

    /**
     * The parameters of an @internal type (the process runner and the readers) are test seams and not covered by
     * semantic versioning.
     *
     * @param int $timeoutSeconds limit for pdftotext (pdfinfo gets at most the shorter of this and
     *                                `$pdfinfoTimeoutSeconds`)
     * @param int $maxLayoutBytes limit for the XML of pdftohtml, kept low because the whole XML is parsed in memory
     * @param int $layoutTimeoutSeconds limit for pdftohtml, shorter than for pdftotext: when the layout fails, the
     *                                  plain text is extracted after it, and both together must stay near the old total
     * @param int $maxPageSvgBytes      limit for the drawing of one page; a page with a larger drawing (a detailed map, a
     *                                  photo drawn as paths) is skipped
     * @param int $pdfinfoTimeoutSeconds limit for pdfinfo
     * @param int $pdfinfoMaxOutputBytes limit for the output of pdfinfo
     * @param int $pdfimagesTimeoutSeconds limit for pdfimages
     * @param int $pdfimagesMaxOutputBytes limit for the output of pdfimages
     * @param int $pdftocairoPageTimeoutSeconds limit for pdftocairo per page; `forLimits()` sets all limits at once
     * @param Conventions $conventions the conventions of the profile, for the amounts and the page numbers of the default layout reader
     */
    public function __construct(
        private readonly string $pdftotextProgram = 'pdftotext',
        private readonly string $pdfinfoProgram = 'pdfinfo',
        private readonly int $timeoutSeconds = 60,
        private readonly int $maxTextBytes = 8_000_000,
        private readonly ProcessRunner $processRunner = new ProcessRunner(),
        private readonly string $pdftohtmlProgram = 'pdftohtml',
        private readonly int $maxLayoutBytes = 10_000_000,
        ?PopplerXmlLayoutReader $layoutReader = null,
        private readonly int $layoutTimeoutSeconds = 30,
        private readonly string $pdfimagesProgram = 'pdfimages',
        private readonly PdfImageListReader $imageListReader = new PdfImageListReader(),
        private readonly string $pdftocairoProgram = 'pdftocairo',
        private readonly int $maxPageSvgBytes = 8_000_000,
        private readonly SvgDrawingReader $drawingReader = new SvgDrawingReader(),
        private readonly string $temporaryDirectory = '',
        private readonly int $pdfinfoTimeoutSeconds = 20,
        private readonly int $pdfinfoMaxOutputBytes = 100_000,
        private readonly int $pdfimagesTimeoutSeconds = 10,
        private readonly int $pdfimagesMaxOutputBytes = 1_000_000,
        private readonly int $pdftocairoPageTimeoutSeconds = 5,
        Conventions $conventions = new Conventions(),
    ) {
        $this->layoutReader = $layoutReader ?? new PopplerXmlLayoutReader($conventions);
    }

    /**
     * The extractor with the given limits for every poppler program and for the drawings, and the default programs.
     */
    public static function forLimits(PopplerLimits $limits, Conventions $conventions = new Conventions()): self
    {
        return new self(
            timeoutSeconds: $limits->pdftotextTimeoutSeconds,
            maxTextBytes: $limits->pdftotextMaxOutputBytes,
            maxLayoutBytes: $limits->pdftohtmlMaxOutputBytes,
            layoutTimeoutSeconds: $limits->pdftohtmlTimeoutSeconds,
            maxPageSvgBytes: $limits->pdftocairoPageMaxOutputBytes,
            drawingReader: new SvgDrawingReader($limits->maxDrawnPathsPerPage, $limits->maxPathDataBytes),
            pdfinfoTimeoutSeconds: $limits->pdfinfoTimeoutSeconds,
            pdfinfoMaxOutputBytes: $limits->pdfinfoMaxOutputBytes,
            pdfimagesTimeoutSeconds: $limits->pdfimagesTimeoutSeconds,
            pdfimagesMaxOutputBytes: $limits->pdfimagesMaxOutputBytes,
            pdftocairoPageTimeoutSeconds: $limits->pdftocairoPageTimeoutSeconds,
            conventions: $conventions,
        );
    }

    public function pageCount(string $pdf, ?TimeBudget $budget = null): int
    {
        $report = $this->runOnTemporaryFile($pdf, fn(string $file): string => $this->processRunner->run(
            [$this->pdfinfoProgram, $file],
            '',
            $this->limitWithin($budget, min($this->timeoutSeconds, $this->pdfinfoTimeoutSeconds)),
            $this->pdfinfoMaxOutputBytes,
        ));

        if (preg_match('/^Pages:\s+(\d+)/m', $report, $match) !== 1) {
            throw new TextExtractionFailedException('pdfinfo did not report a page count');
        }

        return (int) $match[1];
    }

    public function extractLayout(string $pdf, ?TimeBudget $budget = null): PdfLayout
    {
        $drawnPages = $this->findOrStartDrawnPagesOf($pdf);

        return $this->runOnTemporaryFile($pdf, function (string $file) use ($drawnPages, $budget): PdfLayout {
            $xml = $this->processRunner->run(
                [$this->pdftohtmlProgram, '-xml', '-i', '-stdout', $file],
                '',
                $this->limitWithin($budget, $this->layoutTimeoutSeconds),
                $this->maxLayoutBytes,
            );

            // The pages that the layout reader asks for have their rules read; one collector, so that both requests share its time.
            $collector = null;

            return $this->layoutReader->read($xml, function (array $pageIndexes) use (&$collector, $file, $drawnPages, $budget): array|RulesShortfall {
                $collector ??= $this->rulesCollector($file, $drawnPages, $budget);

                return $collector->collect($pageIndexes);
            }, fn(array $pageIndexes): WordBoxScan => $this->wordBoxCollector($file, $budget)->collect($pageIndexes));
        });
    }

    /**
     * The drawn pages of this PDF: those kept from the last call, or new ones when that was for another PDF.
     */
    private function findOrStartDrawnPagesOf(string $pdf): DrawnPagesOfAPdf
    {
        if ($this->drawnPages === null || !$this->drawnPages->isOf($pdf)) {
            $this->drawnPages = DrawnPagesOfAPdf::of($pdf);
        }

        return $this->drawnPages;
    }

    private function rulesCollector(string $file, DrawnPagesOfAPdf $drawnPages, ?TimeBudget $budget): PageRulesCollector
    {
        return new PageRulesCollector(
            $this->drawingReader,
            fn(int $page, int $timeLimit): string => $this->drawPage($file, $page, $timeLimit),
            $drawnPages,
            $this->pdftocairoPageTimeoutSeconds,
            TimeBudget::startingNow(self::RULED_LINES_BUDGET_SECONDS),
            $budget,
        );
    }

    private function wordBoxCollector(string $file, ?TimeBudget $budget): WordBoxCollector
    {
        return new WordBoxCollector(new WordBoxReader(), function (int $firstPage, int $lastPage) use ($file, $budget): string {
            $budget?->ensureTimeLeftFor('the word boxes');

            return $this->processRunner->run(
                [$this->pdftotextProgram, '-bbox-layout', '-enc', 'UTF-8', '-f', (string) $firstPage, '-l', (string) $lastPage, $file, '-'],
                '',
                $this->limitWithin($budget, $this->timeoutSeconds),
                $this->maxTextBytes,
            );
        });
    }

    private function drawPage(string $file, int $page, int $timeLimitSeconds): string
    {
        return $this->processRunner->run(
            [$this->pdftocairoProgram, '-svg', '-f', (string) $page, '-l', (string) $page, $file, '-'],
            '',
            $timeLimitSeconds,
            $this->maxPageSvgBytes,
        );
    }

    public function extractImages(string $pdf, ?TimeBudget $budget = null): array
    {
        $list = $this->runOnTemporaryFile($pdf, fn(string $file): string => $this->processRunner->run(
            [$this->pdfimagesProgram, '-list', $file],
            '',
            $this->limitWithin($budget, $this->pdfimagesTimeoutSeconds),
            $this->pdfimagesMaxOutputBytes,
        ));

        return $this->imageListReader->read($list);
    }

    /**
     * One pdftocairo call per page (a range would only give the first page), none for a page that extractLayout() has
     * drawn: each gets at most the page limit (5 seconds and 8 MB by default). The scan ends before the first page that is
     * not drawn yet when less than a second of the budget is left. A page whose call fails or whose drawing cannot be read
     * is skipped. When the PDF cannot be written to a temporary file, the scan finds nothing and lists every page as
     * failed. So no failure of poppler is thrown, but a fault in our own code is, for example in the search for grids.
     */
    public function extractVectorRegions(string $pdf, int $pageCount, TimeBudget $budget): VectorRegionScan
    {
        $drawnPages = $this->findOrStartDrawnPagesOf($pdf);

        try {
            return $this->runOnTemporaryFile($pdf, fn(string $file): VectorRegionScan => $this->scanPages($file, $drawnPages, $pageCount, $budget));
        } catch (TextExtractionFailedException $error) {
            return new VectorRegionScan([], $pageCount, 0, $pageCount >= 1 ? range(1, $pageCount) : [], $error->getMessage());
        } finally {
            $this->drawnPages = null;
        }
    }

    /**
     * @throws TextExtractionFailedException when the page cannot be drawn or its drawing cannot be read
     */
    private function drawAndReadPage(string $file, int $page, TimeBudget $budget): PageDrawing
    {
        $timeLimit = $budget->limitFor($this->pdftocairoPageTimeoutSeconds);
        $svg = $this->drawPage($file, $page, $timeLimit);

        return $this->drawingReader->readDrawing($svg, $page - 1);
    }

    private function scanPages(string $file, DrawnPagesOfAPdf $drawnPages, int $pageCount, TimeBudget $budget): VectorRegionScan
    {
        $regions = [];
        $placedImages = [];
        $drawnGrids = [];
        $failedPages = [];
        $firstFailure = null;
        $scannedPageCount = 0;

        for ($page = 1; $page <= $pageCount; ++$page) {
            $drawing = $drawnPages->drawingOf($page - 1);

            if ($drawing === null && $budget->remainingSeconds() < 1) {
                break;
            }

            ++$scannedPageCount;

            try {
                $drawing ??= $this->drawAndReadPage($file, $page, $budget);
                array_push($regions, ...$drawing->regions);
                array_push($placedImages, ...$drawing->placedImages);
                array_push($drawnGrids, ...$drawing->grids);
            } catch (TextExtractionFailedException $error) {
                $failedPages[] = $page;
                $firstFailure ??= $error->getMessage();
            }
        }

        return new VectorRegionScan($regions, $pageCount, $scannedPageCount, $failedPages, $firstFailure, $placedImages, $drawnGrids);
    }

    /**
     * pdfinfo, pdftohtml, pdfimages and pdftocairo cannot read a PDF from a pipe: the PDF goes to a file that only the
     * current process user can read, and the file is removed in every case.
     *
     * @template T
     *
     * @param \Closure(string): T $run receives the path of the file
     *
     * @return T
     */
    private function runOnTemporaryFile(string $pdf, \Closure $run): mixed
    {
        $directory = $this->temporaryDirectory !== '' ? $this->temporaryDirectory : sys_get_temp_dir();
        // tempnam would silently fall back to the system's directory when this one is unusable.
        $temporaryFile = is_dir($directory) && is_writable($directory) ? tempnam($directory, 'pdfreader-pdf') : false;

        if ($temporaryFile === false) {
            throw new TextExtractionFailedException('Cannot create a temporary file for poppler');
        }

        try {
            if (file_put_contents($temporaryFile, $pdf) === false) {
                throw new TextExtractionFailedException('Cannot write the temporary file for poppler');
            }

            return $run($temporaryFile);
        } finally {
            @unlink($temporaryFile);
        }
    }

    public function extractText(string $pdf, ?TimeBudget $budget = null): string
    {
        return $this->processRunner->run(
            [$this->pdftotextProgram, '-enc', 'UTF-8', '-', '-'],
            $pdf,
            $this->limitWithin($budget, $this->timeoutSeconds),
            $this->maxTextBytes,
        );
    }

    private function limitWithin(?TimeBudget $budget, int $stepLimitSeconds): int
    {
        return $budget === null ? $stepLimitSeconds : $budget->limitFor($stepLimitSeconds);
    }
}
