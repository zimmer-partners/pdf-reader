<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;

/**
 * Turns the remaining lines into paragraphs. The layout tells where a paragraph ends: a blank line is a gap of about
 * two line pitches; a smaller gap that is still clearly more than a line pitch ends a paragraph when the line before it
 * ends a sentence or is clearly short (a title line such as "B. Begründung"), but not between two full lines of one
 * sentence (a note in the margin can shift a line by a few pixels); a list marker starts a new paragraph (a number only
 * after a sentence end or colon, or when indented); a clearly short line that ends a sentence ends its paragraph. A
 * paragraph that stops without a sentence end at the foot of a page continues on the next page, but only into a line set
 * like it (the size and weight of its last or of its first line: a note in the margin in a smaller size may come last on
 * a page), not into a heading or the column headings of a table. Any bold line cut into columns far apart (column headings,
 * but also a bold row of a table or a title beside its number) also ends at a blank line measured by its own height: such a
 * line often stands alone and gives no line pitch. Where a quote starts or
 * ends (QuoteDetector marks its lines) a paragraph ends, too; the lines of a quote make quoted paragraphs. A line that
 * begins with a raised small number (the clause of a law) starts a paragraph, unless a word is hyphenated before it.
 *
 * Where tables of text cells took most of the lines of a page (a synopsis), its line pitch and usual width are measured
 * with those lines, too: the few lines left above it would otherwise be measured against each other. The lines of
 * explaining lists are running text and always count, however few they are; so do those of the footnotes (the lines
 * that the notes took), which count like the lines left in the draft. They also count in the usual width of a page: on a page with few text
 * lines and wide notes, narrower text lines can look short (no case in the corpora).
 */
final class ParagraphBuilder implements StructureStage
{
    private const BULLET_START_PATTERN = '/^(?:[a-z]\)|[•–-])\s+\S/u';
    private const NUMERAL_START_PATTERN = '/^\d{1,2}[.)]\s+\S/u';
    private const SHORT_LINE_SHARE_OF_USUAL_WIDTH = 0.85;
    private const USUAL_WIDTH_PERCENTILE = 0.9;
    private const COLUMN_GAP_IN_FONT_SIZES = 3.0;
    private const HYPHENATED_END_PATTERN = '/\p{L}-$/u';

    public function __construct(private readonly LineJoiner $lineJoiner) {}

    public function apply(StructureDraft $draft): StructureDraft
    {
        $takenLines = [...$this->findTakenLinesOfPagesThatAreMostlyTables($draft), ...$draft->linesOfExplainingLists];
        $pitches = LinePitches::of($draft, $takenLines, $draft->linesOfFootnotes);
        $usualWidths = $this->usualLineWidthPerPage($draft, [...$takenLines, ...$draft->linesOfFootnotes]);

        $items = [];
        $paragraph = null;
        $paragraphPage = 0;
        $paragraphPrintedPage = null;
        $paragraphLeft = 0.0;
        $paragraphStyleKey = '';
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
                && ($previous->quoted !== $item->quoted || $this->startsNewParagraph($previous, $item, $paragraphLeft, $paragraphStyleKey, $pitches, $usualWidths))) {
                $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);
            }

            if ($paragraph === null) {
                $paragraph = $item->line->text;
                $paragraphPage = $item->pageIndex;
                $paragraphPrintedPage = $item->printedPage;
                $paragraphLeft = $item->line->left;
                $paragraphStyleKey = $item->line->styleKey();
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
    private function startsNewParagraph(FlowItem $previous, FlowItem $current, float $paragraphLeft, string $paragraphStyleKey, LinePitches $pitches, array $usualWidths): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        $endsSentence = SentenceEnd::isAt($before->text);

        if (preg_match(self::BULLET_START_PATTERN, $line->text) === 1) {
            return true;
        }

        // A hyphenated word goes on, whatever stands raised in front of its rest.
        if ($current->beginsWithRaisedNumber && preg_match(self::HYPHENATED_END_PATTERN, $before->text) !== 1) {
            return true;
        }

        // "12. März 2025" at the start of a line is a wrapped date, a numbered item follows a sentence end or is indented.
        if (preg_match(self::NUMERAL_START_PATTERN, $line->text) === 1 && ($endsSentence || $line->left !== $paragraphLeft)) {
            return true;
        }

        if ($previous->pageIndex !== $current->pageIndex) {
            return $endsSentence || !in_array($line->styleKey(), [$before->styleKey(), $paragraphStyleKey], true);
        }

        if ($pitches->isABlankLineApart($previous, $current)
            || ($this->isRowOfColumnHeadings($before) && $pitches->isABlankLineApartByLineHeight($previous, $current))) {
            return true;
        }

        $usualWidth = $usualWidths[$current->pageIndex] ?? 0.0;
        $isShort = $usualWidth > 0.0 && $before->width() < self::SHORT_LINE_SHARE_OF_USUAL_WIDTH * $usualWidth;

        if ($pitches->isMoreThanALineApart($previous, $current) && ($endsSentence || $isShort)) {
            return true;
        }

        return $endsSentence && $isShort;
    }

    private function isRowOfColumnHeadings(LayoutLine $line): bool
    {
        return $line->bold && $line->largestGapBetweenRuns() > self::COLUMN_GAP_IN_FONT_SIZES * $line->fontSize;
    }

    /**
     * @return list<FlowItem> the lines that tables of text cells took, of the pages where they took more lines than are left
     */
    private function findTakenLinesOfPagesThatAreMostlyTables(StructureDraft $draft): array
    {
        $lines = array_filter($draft->items, static fn(FlowItem $item): bool => $item->line !== null);
        $left = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $lines));
        $taken = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $draft->linesOfTextCellTables));

        return array_values(array_filter($draft->linesOfTextCellTables, static fn(FlowItem $item): bool => $taken[$item->pageIndex] > ($left[$item->pageIndex] ?? 0)));
    }

    /**
     * @param list<FlowItem> $takenLines
     *
     * @return array<int, float> page index => the width of a typical full line
     */
    private function usualLineWidthPerPage(StructureDraft $draft, array $takenLines): array
    {
        $widths = [];
        foreach ([...$draft->items, ...$takenLines] as $item) {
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
