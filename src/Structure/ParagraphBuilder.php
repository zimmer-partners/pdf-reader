<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;

/**
 * Turns the remaining lines into paragraphs. The layout tells where a paragraph ends: a blank line is a gap of about
 * two line pitches; a smaller gap that is still clearly more than a line pitch ends a paragraph when the line before it
 * ends a sentence or is clearly short (a title line such as "B. Begründung"), but not between two full lines of one
 * sentence (a note in the margin can shift a line by a few pixels); a list marker starts a new paragraph (a number only
 * after a sentence end or colon, or when indented); a clearly short line that ends a sentence ends its paragraph. A
 * paragraph that stops without a sentence end at the foot of a page continues on the next page. Where a quote starts or
 * ends (QuoteDetector marks its lines) a paragraph ends, too; the lines of a quote make quoted paragraphs.
 */
final class ParagraphBuilder implements StructureStage
{
    private const BULLET_START_PATTERN = '/^(?:[a-z]\)|[•–-])\s+\S/u';
    private const NUMERAL_START_PATTERN = '/^\d{1,2}[.)]\s+\S/u';
    private const SHORT_LINE_SHARE_OF_USUAL_WIDTH = 0.85;
    private const USUAL_WIDTH_PERCENTILE = 0.9;

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $pitches = LinePitches::of($draft);
        $usualWidths = $this->usualLineWidthPerPage($draft);

        $items = [];
        $paragraph = null;
        $paragraphPage = 0;
        $paragraphPrintedPage = null;
        $paragraphLeft = 0.0;
        $paragraphIsQuoted = false;
        $previous = null;

        foreach ($draft->items as $item) {
            if ($item->line === null) {
                $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);
                $items[] = $item;
                $previous = null;
                continue;
            }

            if ($paragraph !== null && $previous !== null
                && ($previous->quoted !== $item->quoted || $this->startsNewParagraph($previous, $item, $paragraphLeft, $pitches, $usualWidths))) {
                $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);
            }

            if ($paragraph === null) {
                $paragraph = $item->line->text;
                $paragraphPage = $item->pageIndex;
                $paragraphPrintedPage = $item->printedPage;
                $paragraphLeft = $item->line->left;
                $paragraphIsQuoted = $item->quoted;
            } else {
                $paragraph = $this->lineJoiner->join($paragraph, $item->line->text);
            }

            $previous = $item;
        }

        $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);

        return $draft->withItems($items);
    }

    /**
     * @param list<FlowItem> $items
     */
    private function closeParagraph(array &$items, ?string &$paragraph, int $pageIndex, ?int $printedPage, bool $isQuoted): void
    {
        if ($paragraph !== null) {
            $block = TextBlock::paragraph($paragraph);
            $items[] = FlowItem::ofBlock($isQuoted ? $block->asQuote() : $block, $pageIndex, printedPage: $printedPage);
        }

        $paragraph = null;
    }

    /**
     * @param array<int, float> $usualWidths
     */
    private function startsNewParagraph(FlowItem $previous, FlowItem $current, float $paragraphLeft, LinePitches $pitches, array $usualWidths): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        $endsSentence = SentenceEnd::isAt($before->text);

        if (preg_match(self::BULLET_START_PATTERN, $line->text) === 1) {
            return true;
        }

        // "12. März 2025" at the start of a line is a wrapped date, a numbered item follows a sentence end or is indented.
        if (preg_match(self::NUMERAL_START_PATTERN, $line->text) === 1 && ($endsSentence || $line->left !== $paragraphLeft)) {
            return true;
        }

        if ($previous->pageIndex !== $current->pageIndex) {
            return $endsSentence;
        }

        if ($pitches->isABlankLineApart($previous, $current)) {
            return true;
        }

        $usualWidth = $usualWidths[$current->pageIndex] ?? 0.0;
        $isShort = $usualWidth > 0.0 && $before->width() < self::SHORT_LINE_SHARE_OF_USUAL_WIDTH * $usualWidth;

        if ($pitches->isMoreThanALineApart($previous, $current) && ($endsSentence || $isShort)) {
            return true;
        }

        return $endsSentence && $isShort;
    }

    /**
     * @return array<int, float> page index => the width of a typical full line
     */
    private function usualLineWidthPerPage(StructureDraft $draft): array
    {
        $widths = [];
        foreach ($draft->items as $item) {
            if ($item->line !== null) {
                $widths[$item->pageIndex][] = $item->line->width();
            }
        }

        $usual = [];
        foreach ($widths as $pageIndex => $pageWidths) {
            sort($pageWidths);
            $usual[$pageIndex] = $pageWidths[(int) floor(self::USUAL_WIDTH_PERCENTILE * (count($pageWidths) - 1))];
        }

        return $usual;
    }
}
