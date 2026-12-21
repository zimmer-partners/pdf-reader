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
 * paragraph that stops without a sentence end at the foot of a page (or of a column) continues on the next page (or at
 * the top of the next column), but only into a line set like it (the size and weight of its last or of its first line: a
 * note in the margin in a smaller size may come last on a page), not into a heading or the column headings of a table.
 * Any bold line cut into columns far apart (column headings, but also a bold row of a table or a title beside its number)
 * also ends at a blank line measured by its own height: such a line often stands alone and gives no line pitch. Where a
 * quote starts or ends (QuoteDetector marks its lines) a paragraph ends, too; the lines of a quote make quoted
 * paragraphs. A line that begins with a raised small number (the clause of a law) starts a paragraph, unless a word is
 * hyphenated before it.
 *
 * Where tables of text cells took most of the lines of a page (a synopsis), its line pitch and usual width are measured
 * with those lines, too: the few lines left above it would otherwise be measured against each other. The lines of
 * explaining lists are running text and always count, however few they are; so do those of the footnotes (the lines
 * that the notes took), which count like the lines left in the draft. They also count in the usual width of a page: on a
 * page with few text lines and wide notes, narrower text lines can look short (no case in the corpora).
 */
final class ParagraphBuilder implements OrderedStage
{
    public function __construct(private readonly LineJoiner $lineJoiner) {}

    /**
     * Turns every line that is left into a paragraph, so it runs after all stages that read lines.
     */
    public function runsAfter(): array
    {
        return [MarginGlossExtractor::class, QuoteDetector::class, TableDetector::class, ExplainingListDetector::class, VectorFigureStage::class, ListDetector::class];
    }

    public function runsBefore(): array
    {
        return [];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $takenLines = [...$this->findTakenLinesOfPagesThatAreMostlyTables($draft), ...$draft->linesOfExplainingLists];
        $pitches = LinePitches::of($draft, $takenLines, $draft->linesOfFootnotes);
        $usualWidths = ParagraphStarts::findUsualLineWidthPerPage([...$draft->items, ...$takenLines, ...$draft->linesOfFootnotes]);
        $starts = ParagraphStarts::find($draft->items, $pitches, $usualWidths, emptiedPages: $draft->emptiedPages());

        $items = [];
        $paragraph = null;
        $paragraphPage = 0;
        $paragraphPrintedPage = null;
        $paragraphIsQuoted = false;

        foreach ($draft->items as $position => $item) {
            if ($item->line === null) {
                $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);
                $items[] = $item;
                continue;
            }

            if (isset($starts[$position])) {
                $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);
            }

            if ($paragraph === null) {
                $paragraph = $item->line->text;
                $paragraphPage = $item->pageIndex;
                $paragraphPrintedPage = $item->printedPage;
                $paragraphIsQuoted = $item->quoted;
            } else {
                $paragraph = $this->lineJoiner->join($paragraph, $item->line->text);
            }
        }

        $this->closeParagraph($items, $paragraph, $paragraphPage, $paragraphPrintedPage, $paragraphIsQuoted);

        return $draft->withItems($items);
    }

    /**
     * @param list<FlowItem> $items
     * @param-out null       $paragraph the paragraph is written out and the text for the next one starts empty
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
     * @return list<FlowItem> the lines that tables of text cells took, of the pages where they took more lines than are left
     */
    private function findTakenLinesOfPagesThatAreMostlyTables(StructureDraft $draft): array
    {
        $lines = array_filter($draft->items, static fn(FlowItem $item): bool => $item->line !== null);
        $left = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $lines));
        $taken = array_count_values(array_map(static fn(FlowItem $item): int => $item->pageIndex, $draft->linesOfTextCellTables));

        return array_values(array_filter($draft->linesOfTextCellTables, static fn(FlowItem $item): bool => $taken[$item->pageIndex] > ($left[$item->pageIndex] ?? 0)));
    }
}
