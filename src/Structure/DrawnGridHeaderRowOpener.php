<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableRow;

/**
 * Lets the other stages that make tables see the header row of a table in a drawn grid that is set like a heading
 * (HeadingsInDrawnGrids). A heading ends the tables of these stages. With its lines in the flow they may read a table with
 * its header row, but also less than without them: with the row of a total below, a table may fit no longer and keep only
 * its first rows (21.0412.01, page 119).
 *
 * So the stages read the document both ways first. The headings of a page are opened only where that changes nothing but
 * this: a table has further rows above those that it has anyway, all of them lines of the headings. On every other page the
 * stages see what they would see without the drawn grids, and DrawnGridHeadingOpener opens the headings after them.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class DrawnGridHeaderRowOpener implements OrderedStage
{
    /**
     * @param list<StructureStage> $tableStages those of the profile that make tables without the drawn grids, in their order; a
     *                                          profile with others needs this stage with them
     */
    public function __construct(private readonly array $tableStages) {}

    /**
     * Until the table stages a line in a cell is what it would be without the grid: it counts for the style of the headings,
     * the table of contents links to it, and a quote ends at it.
     */
    public function runsAfter(): array
    {
        return [HeadingDetector::class, TableOfContentsDetector::class, FootnoteExtractor::class, QuoteDetector::class];
    }

    public function runsBefore(): array
    {
        return [AmountGridTableDetector::class, TextCellTableDetector::class, GroupedAmountListDetector::class, TableDetector::class];
    }

    public function apply(StructureDraft $draft): StructureDraft
    {
        $headings = HeadingsInDrawnGrids::of($draft);

        if ($headings->count() === 0) {
            return $draft;
        }

        $pagesWithTheHeadings = $this->readPages($draft);

        do {
            $openedDraft = $headings->open();
            $changedPages = self::findPagesThatChangeOtherwise($pagesWithTheHeadings, $this->readPages($openedDraft));

            if ($changedPages === []) {
                return $openedDraft;
            }

            $countBefore = $headings->count();
            $headings = $headings->withoutThoseOnPages($changedPages);
        } while ($headings->count() < $countBefore && $headings->count() > 0);

        // No heading is left, or a page changes through the headings of another one, and nothing tells of which.
        return $draft;
    }

    /**
     * @return array<int, array{tables: list<list<TableRow>>, rest: list<FlowItem>}> by page index what the table stages make
     *         of the draft: the rows of each table, and the items that are neither a table nor a heading nor a line of one
     */
    private function readPages(StructureDraft $draft): array
    {
        foreach ($this->tableStages as $stage) {
            $draft = $stage->apply($draft);
        }

        $pages = [];

        foreach ($draft->items as $item) {
            $pages[$item->pageIndex] ??= ['tables' => [], 'rest' => []];

            if ($item->block?->kind === BlockKind::Table) {
                $pages[$item->pageIndex]['tables'][] = $item->block->rows;
            } elseif (!$item->isHeading() && $item->headingOfTheLine === null) {
                $pages[$item->pageIndex]['rest'][] = $item;
            }
        }

        return $pages;
    }

    /**
     * @param array<int, array{tables: list<list<TableRow>>, rest: list<FlowItem>}> $before see readPages()
     * @param array<int, array{tables: list<list<TableRow>>, rest: list<FlowItem>}> $after
     *
     * @return array<int, true> the pages, as keys, with another change than further rows above those of a table
     */
    private static function findPagesThatChangeOtherwise(array $before, array $after): array
    {
        $changedPages = [];

        foreach ($before as $pageIndex => ['tables' => $tables, 'rest' => $rest]) {
            // A page is empty when the table of the page before has taken it.
            $tablesAfter = $after[$pageIndex]['tables'] ?? [];
            $isOtherwiseTheSame = $rest == ($after[$pageIndex]['rest'] ?? [])
                && count($tables) === count($tablesAfter)
                && array_all($tables, static fn(array $rows, int $table): bool => array_slice($tablesAfter[$table], -count($rows)) == $rows);

            if (!$isOtherwiseTheSame) {
                $changedPages[$pageIndex] = true;
            }
        }

        return $changedPages;
    }
}
