<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;

/**
 * Reads the regions of text cells that the column analysis found (a synopsis: two or three columns of
 * paragraphs that start on the same rows) as tables: one table per region (the regions of the halves of a double-page spread are skipped), so never over a page break. TextCellRows
 * cuts the lines of the region into rows and cells; TextCellRegionFinder decides which regions are tables. A refused
 * region stays as it is, its lines go on to the following stages.
 *
 * The bold line right above the region is its title row when its runs start at the edges of the columns of the region (the
 * titles of the columns "Geltendes Recht", "Version Ratschlag", "Antrag" lie above a band whose left column is empty on
 * the page: the title then names that column, too). The first row of the table is its header row when every cell is
 * short (at most 80 characters, no line break inside the cell), has no sentence end and is bold or stands above a bullet
 * list in every one of its cells.
 *
 * Without regions (a draft built by hand) the draft stays as it is. Runs after FootnoteExtractor and PageNumberRemover
 * (page notes and numbers are gone, markers in cells are numbered) and before TableDetector, which only sees the lines
 * of the regions that are no text cells. A table keeps the box of its lines (FlowItem::bounds()).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class TextCellTableDetector implements OrderedStage
{
    private const MAX_HEADER_CELL_LENGTH_IN_CHARACTERS = 80;

    public function __construct(private readonly TextCellRegionFinder $finder) {}

    /**
     * Reads the regions of text cells before TableDetector sees their lines.
     */
    public function runsAfter(): array
    {
        return [PageNumberRemover::class, HeadingDetector::class, FootnoteExtractor::class];
    }

    public function runsBefore(): array
    {
        return [TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $tablesByFirstPosition = [];

        foreach ($this->finder->find($draft) as $found) {
            $first = $draft->items[$found['first']];
            $table = FlowItem::ofBlock(TextBlock::table($this->buildRows($found['cells'])), $first->pageIndex, $first->pageHeight, FlowBounds::around($found['lines']), $first->printedPage);
            $tablesByFirstPosition[$found['first']] = [$found['last'], $table];
        }

        return $tablesByFirstPosition === [] ? $draft : $draft
            ->withItems($this->replaceByTables($draft->items, $tablesByFirstPosition))
            ->withLinesOfTextCellTables($this->collectReplacedLines($draft->items, $tablesByFirstPosition));
    }

    /**
     * @param list<FlowItem>                   $items
     * @param array<int, array{int, FlowItem}> $tablesByFirstPosition
     *
     * @return list<FlowItem> the lines that the tables replace, in flow order
     */
    private function collectReplacedLines(array $items, array $tablesByFirstPosition): array
    {
        ksort($tablesByFirstPosition);
        $lines = [];

        foreach ($tablesByFirstPosition as $first => [$last]) {
            array_push($lines, ...array_slice($items, $first, $last - $first + 1));
        }

        return $lines;
    }

    /**
     * @param non-empty-list<non-empty-list<TableCell>> $cells
     *
     * @return non-empty-list<TableRow>
     */
    private function buildRows(array $cells): array
    {
        $isHeader = $this->isHeaderRow($cells[0], $cells[1] ?? []);
        $rows = [];

        foreach ($cells as $index => $rowCells) {
            $rows[] = new TableRow($rowCells, $isHeader && $index === 0);
        }

        return $rows;
    }

    /**
     * @param non-empty-list<TableCell> $cells    of the first row
     * @param list<TableCell>           $nextRow  the cells below them
     */
    private function isHeaderRow(array $cells, array $nextRow): bool
    {
        $filled = array_filter($cells, static fn(TableCell $cell): bool => !$cell->isEmpty());
        $standsOverLists = $nextRow !== [] && array_all($nextRow, static fn(TableCell $cell): bool => str_starts_with($cell->text, ListMarker::BULLET . ' '));

        foreach ($filled as $cell) {
            if ((!$cell->bold && !$standsOverLists) || mb_strlen($cell->text) > self::MAX_HEADER_CELL_LENGTH_IN_CHARACTERS || str_contains($cell->text, "\n") || SentenceEnd::isAt($cell->text)) {
                return false;
            }
        }

        return $filled !== [];
    }

    /**
     * @param list<FlowItem>                        $items
     * @param array<int, array{int, FlowItem}> $tablesByFirstPosition
     *
     * @return list<FlowItem>
     */
    private function replaceByTables(array $items, array $tablesByFirstPosition): array
    {
        $kept = [];
        $skipUntil = -1;

        foreach ($items as $position => $item) {
            if ($position <= $skipUntil) {
                continue;
            }

            if (isset($tablesByFirstPosition[$position])) {
                [$skipUntil, $table] = $tablesByFirstPosition[$position];
                $kept[] = $table;
                continue;
            }

            $kept[] = $item;
        }

        return $kept;
    }
}
