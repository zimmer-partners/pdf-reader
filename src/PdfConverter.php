<?php

declare(strict_types=1);

namespace PdfReader;

use PdfReader\Completeness\ScanPages;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\Poppler\PdfTextExtractor;
use PdfReader\Poppler\ProcessRunner;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Profile;
use PdfReader\Report\ConversionFacts;
use PdfReader\Report\FallbackCause;
use PdfReader\Report\ReadingCheck;
use PdfReader\Report\ReadingReport;
use PdfReader\Report\ReportSentences;
use PdfReader\Report\WordCheckOutcome;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\PlainTextOfScanPages;
use PdfReader\Structure\ScanPageReading;
use PdfReader\Structure\TextReflower;

/**
 * Converts the bytes of a PDF into a Document: the layout is read and structured (headings, tables, graphic hints,
 * lists, paragraphs, figure hints); when the layout cannot be read or structured, or holds too little text, the plain
 * text is extracted and reflowed instead. Without the list of images the document has no figure hints, even where the
 * drawings place images: only the list tells a repeated image and a scan from a figure. Without the vector graphics it has
 * no graphic hints.
 *
 * pdftotext runs in every conversion. A page whose text pdftotext reads and the layout does not (a scan with an
 * invisible text layer, see ScanPages) is taken out of the layout and gets its reflowed plain text at its place
 * (ScanPageInsertion); a layout that holds too little text without those pages takes the plain path as a whole. When
 * the plain text cannot be read beside the layout, the document is built from the layout alone.
 *
 * All poppler steps of one conversion share a time budget: no step gets more than is left. When nothing is left, the
 * layout step and the plain path fail the conversion; the image list and the plain text beside the layout are
 * skipped and reported. The search for vector graphics has a budget of its own (see
 * ReaderSettings) and never fails the conversion. Details that cost only a hint or the structure are reported to the
 * problem reporter of the settings.
 *
 * When a reading reporter or a problem reporter is set, every conversion that produced a document is reported at its
 * end (ReadingReport: the path and why, the pages that got the plain text, the words of pdftotext missing from the
 * document, see ReadingCheck); the reading reporter gets the report, the problem reporter its sentences
 * (ReportSentences). The report never changes the document; a fault of the check, of the report or of the reading
 * reporter does not fail the conversion (the problem reporter is called as it is, and a check that ran out of memory
 * would end the process: ReadingCheck skips it when its estimate does not fit).
 *
 * @internal moved from the web view of bs-docs; use PdfReader
 */
final class PdfConverter
{
    /**
     * The least text of a document, in characters without white space. ScanPages takes the same amount as the least
     * text of a scan page (MIN_CHARACTERS_OF_THE_PLAIN_TEXT): change both together.
     */
    private const MIN_TEXT_CHARACTERS = 20;

    private readonly DocumentStructurer $structurer;

    private readonly TextReflower $reflower;

    private readonly InlineSpanBuilder $spanBuilder;

    private readonly ScanPageReading $scanPageReading;

    private readonly ReadingCheck $readingCheck;

    /**
     * @param ScanPageReading|null $scanPageReading the steps of the scan pages; null for PlainTextOfScanPages with the
     *                                              conventions of the profile (tests pass one that fails)
     * @param ReadingCheck|null    $readingCheck    the check of the words for the reading report (tests pass one whose
     *                                              intl is missing or whose account fails)
     */
    public function __construct(
        Profile $profile,
        private readonly PdfTextExtractor $extractor,
        private readonly ReaderSettings $settings,
        ?ScanPageReading $scanPageReading = null,
        ?ReadingCheck $readingCheck = null,
    ) {
        $this->structurer = DocumentStructurer::forProfile($profile);
        $this->reflower = new TextReflower(conventions: $profile->conventions);
        $this->spanBuilder = new InlineSpanBuilder($profile->conventions);
        $this->scanPageReading = $scanPageReading ?? PlainTextOfScanPages::forConventions($profile->conventions);
        $this->readingCheck = $readingCheck ?? new ReadingCheck();
    }

    /**
     * Reads and structures the layout, or else the plain text, within what is left of the budget.
     *
     * @param (\Closure(): void)|null $onIncompleteReading called when the document lacks a part of the reading that another
     *                                                    run may get (the drawn rules, the word boxes of a page,
     *                                                    the plain text beside the layout), so that it is not kept
     *
     * @throws TextExtractionFailedException when a poppler step fails or the budget is used up
     * @throws NoTextException               when the PDF holds too little text
     */
    public function convert(string $pdf, int $pageCount, TimeBudget $budget, ?\Closure $onIncompleteReading = null): Document
    {
        $facts = $this->convertAndCollectTheFacts($pdf, $pageCount, $budget, $onIncompleteReading);
        $this->reportTheReadingIfAnyoneListens($facts, $pageCount, $budget);

        return $facts->document->document;
    }

    /**
     * Converts as convert() describes and collects what the reading report needs: the path, the fallback cause, the
     * plain text, the scan pages that got it and the list of removed text.
     *
     * @param (\Closure(): void)|null $onIncompleteReading
     *
     * @throws TextExtractionFailedException when a poppler step fails or the budget is used up
     * @throws NoTextException               when the PDF holds too little text
     */
    private function convertAndCollectTheFacts(string $pdf, int $pageCount, TimeBudget $budget, ?\Closure $onIncompleteReading): ConversionFacts
    {
        $budget->ensureTimeLeftFor('reading the layout');
        $layout = $this->readLayout($pdf, $budget, $onIncompleteReading);

        if ($layout === null) {
            return $this->reflowThePlainText($pdf, $budget, null, FallbackCause::LayoutNotRead);
        }

        // The images are listed before pdftotext, so that a slow pdftotext cannot cost the figure hints. The images of
        // scan pages are dropped with their content, so the emptying comes after both.
        $images = $this->imagesOf($pdf, $budget);
        $layout = $layout->withImages($images ?? []);
        $plainText = $this->plainTextBesideTheLayout($pdf, $budget, $onIncompleteReading);
        [$layout, $scanPages] = $this->withoutTheScanPages($layout, $plainText);
        // After the emptying: the text of a scan page comes from pdftotext, so its word boxes do not matter.
        $this->reportMissingWordBoxes($layout->wordBoxShortfalls, $onIncompleteReading);
        $this->reportPagesNotTurned($layout);
        $document = $this->structure($this->withVectorRegions($layout, $pdf, $pageCount, isImageListRead: $images !== null));

        if ($document instanceof FallbackCause) {
            return $this->reflowThePlainText($pdf, $budget, $plainText, $document);
        }

        [$document, $pagesThatGotThePlainText] = $this->withTheScanPages($document, $scanPages);

        return ConversionFacts::ofTheLayout($document, $plainText, $pagesThatGotThePlainText);
    }

    /**
     * Hands the reading report to the reading reporter and its sentences to the problem reporter, when either is set.
     * The check never changes the document: a fault of the check, or of the report built from it, is
     * UncheckedCause::CheckFailed, and a reading reporter that throws is reported to the problem reporter.
     * The problem reporter itself is not guarded, as everywhere in the conversion.
     */
    private function reportTheReadingIfAnyoneListens(ConversionFacts $facts, int $pageCount, TimeBudget $budget): void
    {
        if ($this->settings->readingReporter === null && $this->settings->problemReporter === null) {
            return;
        }

        $outcome = $this->readingCheck->check($facts->plainText, $facts->document->document, $facts->document->removedTexts, $budget->remainingSeconds());

        try {
            $report = $facts->reportWith($outcome, $pageCount);
        } catch (\Throwable $error) {
            // The report must never cost the document: its fault is reported as a failed check.
            $outcome = WordCheckOutcome::failed($error);
            $report = $facts->reportOfAFailedCheck($pageCount);
        }

        $this->handToTheReadingReporter($report);

        foreach (ReportSentences::of($report, $outcome) as $sentence) {
            $this->report($sentence);
        }
    }

    private function handToTheReadingReporter(ReadingReport $report): void
    {
        if ($this->settings->readingReporter === null) {
            return;
        }

        try {
            ($this->settings->readingReporter)($report);
        } catch (\Throwable $error) {
            // A fault of the project's reporter must not cost the document; the problem reporter hears of it.
            $this->report(sprintf('The reading reporter failed: %s: %s', $error::class, $error->getMessage()));
        }
    }

    /**
     * The layout of the PDF, or null when it cannot be read (reported; the plain text path has to be used).
     *
     * @param (\Closure(): void)|null $onIncompleteReading
     */
    private function readLayout(string $pdf, TimeBudget $budget, ?\Closure $onIncompleteReading): ?PdfLayout
    {
        try {
            $layout = $this->extractor->extractLayout($pdf, $budget);
        } catch (TextExtractionFailedException $error) {
            $this->report(sprintf('The layout could not be read, using the plain text: %s', $error->getMessage()));

            return null;
        }

        if ($layout->ruledLinesShortfall !== null) {
            $this->report(sprintf('The drawn rules could not be read, tables are not cut at them: %s', $layout->ruledLinesShortfall->reason));

            if (!$layout->ruledLinesShortfall->isSameOnEveryReading && $onIncompleteReading !== null) {
                $onIncompleteReading();
            }
        }

        return $layout;
    }

    /**
     * Reports the pages whose word boxes are missing in one sentence. The document is kept only when every one of them is
     * missing on every reading.
     *
     * @param array<int, WordBoxShortfall> $shortfalls by page index
     * @param (\Closure(): void)|null      $onIncompleteReading
     */
    private function reportMissingWordBoxes(array $shortfalls, ?\Closure $onIncompleteReading): void
    {
        if ($shortfalls === []) {
            return;
        }

        $this->report(ReportSentences::sentenceOfTheMissingWordBoxes($shortfalls));

        $mayBeReadNextTime = array_any($shortfalls, static fn(WordBoxShortfall $shortfall): bool => !$shortfall->isSameOnEveryReading);

        if ($mayBeReadNextTime && $onIncompleteReading !== null) {
            $onIncompleteReading();
        }
    }

    /**
     * Reports the pages set sideways that could not be turned in one sentence. A scan page is not named: its text comes
     * from pdftotext. Such a fault lies in our own code and is the same on every reading, so the document may be kept;
     * because it is cached, a later fix of such a fault must raise CacheKey::FORMAT_VERSION.
     */
    private function reportPagesNotTurned(PdfLayout $layout): void
    {
        $reasonsByPageIndex = array_diff_key($layout->pagesNotTurned, array_flip($layout->emptiedPageIndexes));

        if ($reasonsByPageIndex !== []) {
            $this->report(ReportSentences::sentenceOfThePagesNotTurned($reasonsByPageIndex));
        }
    }

    /**
     * The text of pdftotext beside a layout that could be read, to find the pages whose text layer the layout missed.
     * When it cannot be read or no time is left for it, the conversion goes on without scan pages; the reason is
     * reported, and the document is not kept unless the failure is the same on every reading (the output limit).
     *
     * @param (\Closure(): void)|null $onIncompleteReading
     */
    private function plainTextBesideTheLayout(string $pdf, TimeBudget $budget, ?\Closure $onIncompleteReading): ?string
    {
        try {
            $budget->ensureTimeLeftFor('extracting the plain text');

            return $this->readablePlainText($pdf, $budget);
        } catch (TextExtractionFailedException $error) {
            $this->report(sprintf('The plain text could not be read, pages whose text layer the layout missed stay empty: %s', $error->getMessage()));

            if ($error->getCode() !== ProcessRunner::TOO_MUCH_OUTPUT_CODE && $onIncompleteReading !== null) {
                $onIncompleteReading();
            }

            return null;
        } catch (\Throwable $error) {
            // An unexpected fault beside the layout must only cost the scan pages, never the structured layout.
            $this->report(sprintf('The plain text could not be read, pages whose text layer the layout missed stay empty: %s: %s', $error::class, $error->getMessage()));

            if ($onIncompleteReading !== null) {
                $onIncompleteReading();
            }

            return null;
        }
    }

    /**
     * The layout without the content of its scan pages, and the scan pages. Finding and emptying are one step: a page
     * gets its plain text only when its content left the layout, so a fault in either costs only the scan pages (the
     * unchanged layout and none; reported), never the document and never a page read twice. Such a fault lies in our
     * own code and is the same on every reading, so the reading is not marked incomplete and the document may be kept;
     * only a failure that another run may not have (pdftotext failing, no time left) keeps it out of the cache. Because
     * the document is cached, a later fix of such a fault must raise CacheKey::FORMAT_VERSION.
     *
     * @return array{PdfLayout, ScanPages}
     */
    private function withoutTheScanPages(PdfLayout $layout, ?string $plainText): array
    {
        if ($plainText === null) {
            return [$layout, ScanPages::none()];
        }

        try {
            return $this->scanPageReading->withoutTheScanPages($layout, $plainText);
        } catch (\Throwable $error) {
            $this->report(sprintf('The scan pages could not be found, they stay empty: %s: %s', $error::class, $error->getMessage()));

            return [$layout, ScanPages::none()];
        }
    }

    /**
     * The layout with its vector graphics, the places of its images and its drawn grids, unless it holds too little text to
     * have any worth a hint. The places are left out when the list of images could not be read: without it a logo on every
     * page and the scan behind a text would get a figure hint, and a graphic beside them would lose its own. The grids are
     * left out when the time ended before the last page, so that a document is never read half with and half without them;
     * a page that was tried and failed only has none itself.
     */
    private function withVectorRegions(PdfLayout $layout, string $pdf, int $pageCount, bool $isImageListRead): PdfLayout
    {
        if (!$this->layoutHasEnoughText($layout)) {
            return $layout;
        }

        // If the structuring after this throws, the time of this scan is wasted: the plain text has no graphic hints.
        $scan = $this->scanVectorRegions($pdf, $pageCount);

        return $layout
            ->withVectorRegions($scan->regions)
            ->withPlacedImages($isImageListRead ? $scan->placedImages : [])
            ->withDrawnGrids(self::hasTriedEveryPage($scan) ? $scan->drawnGrids : []);
    }

    /**
     * The document that follows the structure of the PDF, or why the plain text path has to be used: the layout could
     * not be structured (reported), or it holds too little text to trust (a scan: the plain path reads its text layer,
     * or refuses it with NoTextException when it has none; also a layout that has too little text left once its scan
     * pages are taken out).
     */
    private function structure(PdfLayout $layout): DocumentWithRemovedTexts|FallbackCause
    {
        try {
            $structured = $this->structurer->structureWithRemovedTexts($layout);
        } catch (\Throwable $error) {
            // A fault in one stage must never cost the reader the document: the plain path still works.
            $this->report(sprintf('Structuring failed, using the plain text: %s: %s', $error::class, $error->getMessage()));

            return FallbackCause::StructuringFailed;
        }

        $blockTexts = array_map(static fn(TextBlock $block): string => $block->readableText(), $structured->document->blocks);

        return $this->hasEnoughText(implode(' ', $blockTexts)) ? $structured : FallbackCause::TooLittleTextInTheLayout;
    }

    /**
     * The structured document with the plain text of its scan pages, and the pages that got it. A fault there costs
     * only the scan pages, never the document of the layout and its list of removed text; it is reported, and no page
     * got the plain text. It lies in our own code and is the same on every reading, so the reading is not marked
     * incomplete and the document may be kept. Because the document is cached, a later fix of such a fault must raise
     * CacheKey::FORMAT_VERSION.
     *
     * @return array{DocumentWithRemovedTexts, list<int>}
     */
    private function withTheScanPages(DocumentWithRemovedTexts $document, ScanPages $scanPages): array
    {
        try {
            return [$this->scanPageReading->withTheScanPages($document, $scanPages), $scanPages->pdfPages()];
        } catch (\Throwable $error) {
            $this->report(sprintf('The plain text of the scan pages could not be put in, they stay empty: %s: %s', $error::class, $error->getMessage()));

            return [$document, []];
        }
    }

    /**
     * The document reflowed from the plain text: the text read beside the layout, else extracted now.
     *
     * @throws TextExtractionFailedException when pdftotext fails or the budget is used up
     * @throws NoTextException               when the text is too short
     */
    private function reflowThePlainText(string $pdf, TimeBudget $budget, ?string $plainText, FallbackCause $cause): ConversionFacts
    {
        if ($plainText === null) {
            $budget->ensureTimeLeftFor('extracting the plain text');
            $plainText = $this->readablePlainText($pdf, $budget);
        }

        if (!$this->hasEnoughText($plainText)) {
            throw new NoTextException();
        }

        $reflowed = $this->reflower->reflowWithRemovedTexts($plainText);

        $document = new DocumentWithRemovedTexts($this->spanBuilder->document($reflowed->document), $reflowed->removedTexts);

        return ConversionFacts::ofThePlainText($document, $plainText, $cause);
    }

    /**
     * The images of the PDF for the figure hints. When no time is left for pdfimages or listing fails in any way, the
     * document goes on without hints; the reason is reported.
     *
     * @return list<PdfImage>|null null when the list could not be read; an empty list says that the PDF has no images
     */
    private function imagesOf(string $pdf, TimeBudget $budget): ?array
    {
        try {
            $budget->ensureTimeLeftFor('listing the images');

            return $this->extractor->extractImages($pdf, $budget);
        } catch (TextExtractionFailedException $error) {
            $this->report(sprintf('Images could not be listed, no figure hints: %s', $error->getMessage()));

            return null;
        } catch (\Throwable $error) {
            // An unexpected fault while listing the images must only cost the hints, never the structured layout.
            $this->report(sprintf('Images could not be listed, no figure hints: %s: %s', $error::class, $error->getMessage()));

            return null;
        }
    }

    /**
     * The vector graphics of the PDF for the graphic hints and the places of its images, found within a budget of their
     * own. Pages that were not scanned or failed are reported once; any failure only costs these findings (an empty scan
     * when the whole scan fails).
     */
    private function scanVectorRegions(string $pdf, int $pageCount): VectorRegionScan
    {
        try {
            $scan = $this->extractor->extractVectorRegions($pdf, $pageCount, TimeBudget::startingNow($this->settings->vectorBudgetSeconds, $this->settings->clock));
        } catch (\Throwable $error) {
            $this->report(sprintf('Vector graphics could not be detected: %s: %s', $error::class, $error->getMessage()));

            return new VectorRegionScan([], $pageCount, 0);
        }

        if (!$scan->isComplete()) {
            // The start of the sentence stays as it is: projects may look for it.
            $consequence = self::hasTriedEveryPage($scan) ? '' : '; no table is read from a drawn grid';
            $this->report(sprintf('Vector graphics partly detected: %s%s', $scan->shortfall(), $consequence));
        }

        return $scan;
    }

    private static function hasTriedEveryPage(VectorRegionScan $scan): bool
    {
        return $scan->scannedPageCount >= $scan->pageCount;
    }

    /**
     * A layout without text (a scan) has no labels to take out of the text: the search for graphics would only cost time.
     */
    private function layoutHasEnoughText(PdfLayout $layout): bool
    {
        $lineTexts = [];
        foreach ($layout->pages as $page) {
            foreach ($page->lines as $line) {
                $lineTexts[] = $line->text;
            }
        }

        return $this->hasEnoughText(implode(' ', $lineTexts));
    }

    /**
     * The text of pdftotext as valid UTF-8: an invalid byte becomes a question mark, so that every pattern of the count,
     * the reflow, the scan pages and the check of the words reads the same text (a pattern with `/u` fails on such a byte).
     *
     * @throws TextExtractionFailedException when pdftotext fails or the budget is used up
     */
    private function readablePlainText(string $pdf, TimeBudget $budget): string
    {
        return mb_scrub($this->extractor->extractText($pdf, $budget), 'UTF-8');
    }

    /**
     * Less text than this is no document worth showing (a scan with a stray page number); whitespace does not count.
     */
    private function hasEnoughText(string $text): bool
    {
        return mb_strlen((string) preg_replace('/[\s\f]+/u', '', $text)) >= self::MIN_TEXT_CHARACTERS;
    }

    private function report(string $message): void
    {
        if ($this->settings->problemReporter !== null) {
            ($this->settings->problemReporter)($message);
        }
    }
}
