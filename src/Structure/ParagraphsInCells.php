<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * Says which lines in the cells of a drawn grid start a paragraph of their cell. The signs are those of the text of a page
 * (ParagraphStarts), measured within the table: the distance of the lines in its cells and the width of the lines of a
 * column. Three things are different in a cell:
 *
 * - Where a line begins tells nothing: the lines may be centred or set from the right.
 * - A sentence that ends early on its line ends a paragraph only when the next word would have found room beside it
 *   (TextColumn), because the lines of a narrow column are of all lengths.
 * - A sentence that goes on is not torn by a gap, unless a whole line is left out: in the row of another cell a line may
 *   stand lower than its text.
 *
 * Two codes under each other ("Q2", "2027") are two entries, however close they stand.
 *
 * @internal Helper of DrawnGridRows, not part of the public API.
 */
final readonly class ParagraphsInCells
{
    private const string CAPITAL_LETTER_PATTERN = '/^\p{Lu}/u';
    private const string SMALL_LETTER_PATTERN = '/^\p{Ll}/u';
    /** The lines of all cells are measured together, as if they stood on one page. */
    private const int PAGE = 0;

    private function __construct(private LinePitches $pitches) {}

    /**
     * @param non-empty-array<int, non-empty-list<LayoutLine>> $linesByCell   from top to bottom
     * @param array<int, string>                               $columnsOfCell what cells of the same columns have in common, by cell
     *
     * @return array<int, array<int, true>> by cell, the index of each line that starts a paragraph below another one
     */
    public static function findStarts(array $linesByCell, array $columnsOfCell): array
    {
        $itemsByCell = array_map(static fn(array $lines): array => array_map(self::asItemFromTheLeftEdge(...), $lines), $linesByCell);
        $paragraphs = new self(LinePitches::ofCells(array_values($itemsByCell)));
        $linesByColumn = [];

        foreach ($linesByCell as $cell => $lines) {
            $linesByColumn[$columnsOfCell[$cell]] = [...$linesByColumn[$columnsOfCell[$cell]] ?? [], ...$lines];
        }

        $starts = [];

        foreach ($itemsByCell as $cell => $items) {
            $starts[$cell] = count($items) === 1 ? [] : $paragraphs->findStartsInACell($items, $linesByColumn[$columnsOfCell[$cell]]);
        }

        return $starts;
    }

    private static function asItemFromTheLeftEdge(LayoutLine $line): FlowItem
    {
        return FlowItem::ofLine(new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top, 0.0, $line->width(), $line->height, $line->runs), self::PAGE, 0.0);
    }

    /**
     * @param non-empty-list<FlowItem>   $items
     * @param non-empty-list<LayoutLine> $linesOfTheColumn
     *
     * @return array<int, true>
     */
    private function findStartsInACell(array $items, array $linesOfTheColumn): array
    {
        $usualWidths = ParagraphStarts::findUsualLineWidthPerPage(array_map(self::asItemFromTheLeftEdge(...), $linesOfTheColumn));
        $starts = ParagraphStarts::find($items, $this->pitches, $usualWidths);
        $column = TextColumn::of($linesOfTheColumn);

        return array_filter(
            array_fill_keys(range(1, count($items) - 1), true),
            fn(int $index): bool => $this->startsParagraph($items[$index - 1], $items[$index], isset($starts[$index]), $column),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function startsParagraph(FlowItem $previous, FlowItem $current, bool $hasASignOfThePage, TextColumn $column): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        if (self::isACode($before) && self::isACode($line)) {
            return true;
        }

        if ($this->goesOn($previous, $current)) {
            return false;
        }

        return $line->runs[0]->beginsWithARaisedNumber()
            || (SentenceEnd::isAt($before->text) && preg_match(self::CAPITAL_LETTER_PATTERN, $line->text) === 1 && $column->hasRoomBeside($before, WrappedText::measureFirstWord($line)))
            || ($hasASignOfThePage && ($this->pitches->isABlankLineApart($previous, $current) || ListMarker::parse($line->text) !== null || $column->hasRoomBeside($before, WrappedText::measureFirstWord($line))));
    }

    private static function isACode(LayoutLine $line): bool
    {
        return preg_match(LabelCode::WHOLE_PATTERN, $line->text) === 1;
    }

    private function goesOn(FlowItem $previous, FlowItem $current): bool
    {
        $before = $previous->line->text ?? '';
        $text = $current->line->text ?? '';

        return preg_match(self::SMALL_LETTER_PATTERN, $text) === 1 && ListMarker::parse($text) === null && !SentenceEnd::isAt($before)
            && !$this->pitches->isALeftOutLineApart($previous, $current);
    }
}
