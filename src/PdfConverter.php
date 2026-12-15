<?php

declare(strict_types=1);

namespace PdfReader;

use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegion;
use PdfReader\Poppler\PdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\TextReflower;

/**
 * Converts the bytes of a PDF into a Document: the layout is read and structured (headings, tables, graphic hints,
 * lists, paragraphs, figure hints); when the layout cannot be read or structured, or holds too little text, the plain
 * text is extracted and reflowed instead. Without the list of images the document has no figure hints, without the
 * vector graphics no graphic hints.
 *
 * All poppler steps of one conversion share a time budget: no step gets more than is left, and when nothing is left
 * the conversion fails without starting the next step. The search for vector graphics has a budget of its own (see
 * ReaderSettings) and never fails the conversion. Details that cost only a hint or the structure are reported to the
 * problem reporter of the settings.
 *
 * @internal moved from the web view of bs-docs; use PdfReader
 */
final class PdfConverter
{
    private const MIN_TEXT_CHARACTERS = 20;

    private readonly DocumentStructurer $structurer;

    private readonly TextReflower $reflower;

    private readonly InlineSpanBuilder $spanBuilder;

    public function __construct(
        Profile $profile,
        private readonly PdfTextExtractor $extractor,
        private readonly ReaderSettings $settings,
    ) {
        $this->structurer = DocumentStructurer::forProfile($profile);
        $this->reflower = new TextReflower(conventions: $profile->conventions);
        $this->spanBuilder = new InlineSpanBuilder($profile->conventions);
    }

    /**
     * Reads and structures the layout, or else the plain text, within what is left of the budget.
     *
     * @param (\Closure(): void)|null $onIncompleteReading called when the document lacks a part of the reading that another
     *                                                    run may get (the drawn rules), so that it is not kept
     *
     * @throws TextExtractionFailedException when a poppler step fails or the budget is used up
     * @throws NoTextException               when the PDF holds too little text
     */
    public function convert(string $pdf, int $pageCount, TimeBudget $budget, ?\Closure $onIncompleteReading = null): Document
    {
        $budget->ensureTimeLeftFor('reading the layout');
        $reflowed = $this->structureWithLayout($pdf, $pageCount, $budget, $onIncompleteReading);

        if ($reflowed === null) {
            $budget->ensureTimeLeftFor('extracting the plain text');
            $rawText = $this->extractor->extractText($pdf, $budget);

            if (!$this->hasEnoughText($rawText)) {
                throw new NoTextException();
            }

            $reflowed = $this->spanBuilder->document($this->reflower->reflow($rawText));
        }

        return $reflowed;
    }

    /**
     * The document that follows the structure of the PDF, or null when the plain text path has to be used: the layout
     * could not be read or structured (both reported), or it holds too little text to trust (a scan, which the plain
     * path then refuses with NoTextException).
     *
     * @param (\Closure(): void)|null $onIncompleteReading
     */
    private function structureWithLayout(string $pdf, int $pageCount, TimeBudget $budget, ?\Closure $onIncompleteReading): ?Document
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

        $layout = $layout->withImages($this->imagesOf($pdf, $budget));

        if ($this->layoutHasEnoughText($layout)) {
            // If the structuring below throws, the time of this scan is wasted: the plain text has no graphic hints.
            $layout = $layout->withVectorRegions($this->vectorRegionsOf($pdf, $pageCount));
        }

        try {
            $reflowed = $this->structurer->structure($layout);
        } catch (\Throwable $error) {
            // A fault in one stage must never cost the reader the document: the plain path still works.
            $this->report(sprintf('Structuring failed, using the plain text: %s: %s', $error::class, $error->getMessage()));

            return null;
        }

        $blockTexts = array_map(static fn(TextBlock $block): string => $block->readableText(), $reflowed->blocks);

        return $this->hasEnoughText(implode(' ', $blockTexts)) ? $reflowed : null;
    }

    /**
     * The images of the PDF for the figure hints. When no time is left for pdfimages or listing fails in any way, the
     * document goes on without hints; the reason is reported.
     *
     * @return list<PdfImage>
     */
    private function imagesOf(string $pdf, TimeBudget $budget): array
    {
        try {
            $budget->ensureTimeLeftFor('listing the images');

            return $this->extractor->extractImages($pdf, $budget);
        } catch (TextExtractionFailedException $error) {
            $this->report(sprintf('Images could not be listed, no figure hints: %s', $error->getMessage()));

            return [];
        } catch (\Throwable $error) {
            // An unexpected fault while listing the images must only cost the hints, never the structured layout.
            $this->report(sprintf('Images could not be listed, no figure hints: %s: %s', $error::class, $error->getMessage()));

            return [];
        }
    }

    /**
     * The vector graphics of the PDF for the graphic hints, found within a budget of their own. Pages that were not
     * scanned or failed are reported once; any failure only costs the graphic hints.
     *
     * @return list<VectorRegion>
     */
    private function vectorRegionsOf(string $pdf, int $pageCount): array
    {
        try {
            $scan = $this->extractor->extractVectorRegions($pdf, $pageCount, TimeBudget::startingNow($this->settings->vectorBudgetSeconds, $this->settings->clock));
        } catch (\Throwable $error) {
            $this->report(sprintf('Vector graphics could not be detected: %s: %s', $error::class, $error->getMessage()));

            return [];
        }

        if (!$scan->isComplete()) {
            $this->report(sprintf('Vector graphics partly detected: %s', $scan->shortfall()));
        }

        return $scan->regions;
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
