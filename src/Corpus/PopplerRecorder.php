<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\ProcessRunner;

/**
 * Runs the poppler programs once for a PDF of the corpus and writes their raw output: the layout (`pdftohtml -xml`), the
 * list of images (`pdfimages -list`) and the drawing of every page (`pdftocairo -svg`), with the limits per call that
 * the library uses. The layout is written last: a document counts as recorded when it is there. Every git state reads these
 * files with its own readers, so a change of a reader is part of what the comparison shows.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PopplerRecorder implements PdfRecorder
{
    private const PDFINFO_TIMEOUT_SECONDS = 20;
    private const LAYOUT_TIMEOUT_SECONDS = 60;
    private const LAYOUT_MAX_BYTES = 10_000_000;
    private const IMAGES_TIMEOUT_SECONDS = 10;
    private const IMAGES_MAX_BYTES = 1_000_000;
    private const DRAWING_TIMEOUT_SECONDS = 5;
    private const DRAWING_MAX_BYTES = 8_000_000;

    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly CorpusStore $store,
        private readonly int $maxPages = 60,
    ) {}

    /**
     * @return self::RECORDED|self::SKIPPED
     *
     * @throws TextExtractionFailedException when pdfinfo, pdftohtml or pdfimages fail
     */
    public function record(string $id): string
    {
        $this->assertTheProgramsAreInstalled();

        $pdf = $this->store->pdfPath($id);
        $directory = $this->store->recordingDirectory($id);
        $this->store->makeDirectory($directory);
        @unlink($this->store->layoutPath($id));

        $pages = $this->pageCount($pdf);

        if ($pages > $this->maxPages) {
            $this->writeMeta($id, ['skipped' => sprintf('%d pages, more than %d', $pages, $this->maxPages), 'maxPages' => $this->maxPages]);

            return self::SKIPPED;
        }

        $layout = $this->runner->run(['pdftohtml', '-xml', '-i', '-stdout', $pdf], '', self::LAYOUT_TIMEOUT_SECONDS, self::LAYOUT_MAX_BYTES);
        $images = $this->runner->run(['pdfimages', '-list', $pdf], '', self::IMAGES_TIMEOUT_SECONDS, self::IMAGES_MAX_BYTES);
        $failedPages = [];

        foreach ($this->store->svgPages($id) as $file) {
            @unlink($file);
        }

        for ($page = 1; $page <= $pages; ++$page) {
            try {
                $svg = $this->runner->run(['pdftocairo', '-svg', '-f', (string) $page, '-l', (string) $page, $pdf, '-'], '', self::DRAWING_TIMEOUT_SECONDS, self::DRAWING_MAX_BYTES);
                $this->store->writeFile($this->store->svgPath($id, $page), $svg);
            } catch (TextExtractionFailedException) {
                $failedPages[] = $page;
            }
        }

        $this->store->writeFile($this->store->imagesPath($id), $images);
        $this->writeMeta($id, ['pages' => $pages, 'failedDrawings' => $failedPages]);
        $this->store->writeFile($this->store->layoutPath($id), $layout);

        return self::RECORDED;
    }

    /**
     * The version of the poppler programs, from `pdftohtml -v` (which writes it to the error output), e.g. "26.10.0".
     */
    public static function popplerVersion(): string
    {
        $output = (string) shell_exec('pdftohtml -v 2>&1');

        return preg_match('/version\s+(\d+(?:\.\d+)+)/', $output, $match) === 1 ? $match[1] : 'unknown';
    }

    private function assertTheProgramsAreInstalled(): void
    {
        foreach (['pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo'] as $program) {
            $isInstalled = false;

            foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
                if ($directory !== '' && is_executable($directory . '/' . $program)) {
                    $isInstalled = true;
                    break;
                }
            }

            if (!$isInstalled) {
                throw new TextExtractionFailedException($program . ' is not installed');
            }
        }
    }

    private function pageCount(string $pdf): int
    {
        $report = $this->runner->run(['pdfinfo', $pdf], '', self::PDFINFO_TIMEOUT_SECONDS, 100_000);

        if (preg_match('/^Pages:\s+(\d+)/m', $report, $match) !== 1) {
            throw new TextExtractionFailedException('pdfinfo did not report a page count');
        }

        return (int) $match[1];
    }

    /**
     * @param array<string, mixed> $facts
     */
    private function writeMeta(string $id, array $facts): void
    {
        $this->store->writeFile(
            $this->store->metaPath($id),
            json_encode(['poppler' => self::popplerVersion(), 'recorded' => date('c')] + $facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
        );
    }
}
