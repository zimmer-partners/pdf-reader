<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;

/**
 * Reads the rotated text beside the upright text of a page: a label that belongs to no graphic and to no row of labels
 * (RotatedLabelJudge) becomes a margin note, every other one is listed as lost.
 *
 * A note stands before the item that lies at the height of the upper edge of its label or begins right below it, the
 * horizontally nearest one when there are several; without such an item before the first item of the page below that
 * height, else after the last item of the page. It never stands inside a paragraph (ParagraphStarts, the definition
 * ParagraphBuilder uses): where a place lies in one, the note goes before the paragraph, over a page break too. No upright
 * line changes.
 *
 * Runs after every table stage, when the tables have their box, after VectorFigureStage, when the graphics are decided, and
 * after QuoteDetector; before the stages that turn lines into lists and paragraphs.
 *
 * @internal Not part of the public API.
 */
final class RotatedLabelReader implements OrderedStage
{
    /**
     * An item that begins this little below the upper edge of a label still stands at its height: a turned word and the line
     * beside it rarely share their upper edge. Measured on the 39 labels read in the corpora (task 9Bc.theta): from 0.2 letter
     * heights on the two axis titles of arxiv-resnet p8 go to their own axis, from 0.9 on the turned heads of
     * de-kindergeld-form p1 to their table head; from 2.1 on two labels go to a wrong place. The bound lies in the middle of
     * the gap between 0.9 and 2.0.
     */
    private const MAX_START_BELOW_THE_UPPER_EDGE_IN_LETTER_HEIGHTS = 1.5;

    private readonly RotatedLabelJudge $judge;

    public function __construct(LineJoiner $lineJoiner)
    {
        $this->judge = new RotatedLabelJudge($lineJoiner);
    }

    /**
     * Before the tables are taken, a note between two lines would tear a table; before the graphics are decided, the
     * decoration of a table would count as one. The starts of the paragraphs are measured with the lines that the explaining
     * lists took and with the marks of the quotes, as ParagraphBuilder measures them.
     */
    public function runsAfter(): array
    {
        return [QuoteDetector::class, ExplainingListDetector::class, VectorFigureStage::class];
    }

    public function runsBefore(): array
    {
        return [ListDetector::class, ParagraphBuilder::class];
    }

    /**
     * @internal also for measuring what the stage reads and leaves out
     *
     * @return list<array{RotatedLabel, RotatedLabelVerdict}> every rotated label of the draft, page by page
     */
    public function judge(StructureDraft $draft): array
    {
        return $this->judge->judge($draft);
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        if ($draft->rotatedWords === []) {
            return $draft;
        }

        $labelsToRead = [];
        $removedTexts = [];

        foreach ($this->judge($draft) as [$label, $verdict]) {
            if ($verdict === RotatedLabelVerdict::Read) {
                $labelsToRead[] = $label;
            } else {
                array_push($removedTexts, ...self::listLinesOf($label));
            }
        }

        return $draft
            ->withItems(MarginNotePlacing::insert($draft->items, self::placeNotes($draft, $labelsToRead)))
            ->withAddedRemovedTexts($removedTexts)
            ->withRotatedWords([]);
    }

    /**
     * @return list<RemovedText>
     */
    private static function listLinesOf(RotatedLabel $label): array
    {
        $entries = array_map(
            static fn(string $textOfALine): ?RemovedText => RemovedText::tryToList($label->pageIndex + 1, $textOfALine, RemovalReason::Rotated),
            $label->textsOfLines,
        );

        return array_values(array_filter($entries));
    }

    /**
     * @param list<RotatedLabel> $labels page by page
     *
     * @return array<int, list<FlowItem>> position in the flow (the end of it included) => the notes that stand before it
     */
    private static function placeNotes(StructureDraft $draft, array $labels): array
    {
        $starts = $labels === [] ? [] : ParagraphStarts::ofDraft($draft);
        $labelsByPosition = [];

        foreach ($labels as $label) {
            $position = self::findPositionBesideOrBelow($draft->items, $label) ?? self::findEndOfPage($draft->items, $label->pageIndex);
            $isInAParagraph = isset($draft->items[$position]) && $draft->items[$position]->line !== null;
            $labelsByPosition[$isInAParagraph ? MarginNotePlacing::findParagraphStart($position, $starts) : $position][] = $label;
        }

        $notesBefore = [];

        foreach ($labelsByPosition as $position => $labelsAtOnePlace) {
            foreach (self::sortRowByRow($labelsAtOnePlace) as $label) {
                $notesBefore[$position][] = self::buildNote($draft, $label, $draft->items[$position] ?? null);
            }
        }

        return $notesBefore;
    }

    /**
     * @param list<FlowItem> $items
     */
    private static function findPositionBesideOrBelow(array $items, RotatedLabel $label): ?int
    {
        $nearest = null;
        $smallestDistance = INF;
        $firstBelow = null;
        $lowestTop = $label->top + self::MAX_START_BELOW_THE_UPPER_EDGE_IN_LETTER_HEIGHTS * $label->letterHeight;

        foreach ($items as $position => $item) {
            $bounds = $item->pageIndex === $label->pageIndex ? $item->bounds() : null;

            if ($bounds === null) {
                continue;
            }

            if ($bounds->top > $lowestTop) {
                $firstBelow ??= $position;
                continue;
            }

            $distance = $label->sidewaysGapTo($bounds->left, $bounds->right);

            if ($bounds->bottom >= $label->top && $distance < $smallestDistance) {
                $nearest = $position;
                $smallestDistance = $distance;
            }
        }

        return $nearest ?? $firstBelow;
    }

    /**
     * The position after the last item of the page; for a page without items the one after the pages before it, where the
     * first later page begins. The footnotes at the end of the flow are no items of their page.
     *
     * @param list<FlowItem> $items
     */
    private static function findEndOfPage(array $items, int $pageIndex): int
    {
        $lastPosition = array_find_key(
            array_reverse($items, true),
            static fn(FlowItem $item): bool => $item->pageIndex <= $pageIndex && $item->block?->kind !== BlockKind::Footnote,
        );

        return $lastPosition === null ? 0 : $lastPosition + 1;
    }

    /**
     * Top to bottom, and the labels of one row left to right: RotatedLabelFinder sorts by the upper edge alone, so of two
     * labels turned left that start at the same height the longer one comes first.
     *
     * @param list<RotatedLabel> $labels page by page, each page from top to bottom
     *
     * @return list<RotatedLabel>
     */
    private static function sortRowByRow(array $labels): array
    {
        $sorted = [];

        while ($labels !== []) {
            $first = $labels[0];
            $isInTheRow = static fn(RotatedLabel $label): bool => $label->pageIndex === $first->pageIndex && $label->startsOrEndsAtTheHeightOf($first);
            $row = array_filter($labels, $isInTheRow);
            $labels = array_values(array_filter($labels, static fn(RotatedLabel $label): bool => !$isInTheRow($label)));

            usort($row, static fn(RotatedLabel $a, RotatedLabel $b): int => $a->left <=> $b->left);
            array_push($sorted, ...$row);
        }

        return $sorted;
    }

    /**
     * The note stands on the page of its label, or on an earlier one when the paragraph it goes before begins there, so the
     * order of the pages holds.
     *
     * @param FlowItem|null $itemBelow the item the note goes before, null at the end of the flow
     */
    private static function buildNote(StructureDraft $draft, RotatedLabel $label, ?FlowItem $itemBelow): FlowItem
    {
        if ($itemBelow?->line !== null && $itemBelow->pageIndex <= $label->pageIndex) {
            return MarginNotePlacing::noteAt($itemBelow, $label->text);
        }

        $printedPage = $draft->pageNumberingScheme?->numbersOfPage($label->pageIndex)->printedPageAt(($label->left + $label->right) / 2);

        return FlowItem::ofBlock(TextBlock::custom(TextBlock::MARGIN_NOTE, $label->text), $label->pageIndex, printedPage: $printedPage);
    }
}
