<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\WordSplitter;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\DrawnGridRows;
use PdfReader\Structure\DrawnGridRule;
use PdfReader\Structure\DrawnGridText;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Structure\StructureDraft;

/**
 * What the stage of the drawn grids would make of a grid that a table of today touches, and what the tables of today hold
 * of its text.
 *
 * The new reading gets the lines of the layout, before any stage. So its cells also hold text in the grid that a stage of
 * today takes out before the tables are read (a running header, a margin gloss); such words count as words that no table of
 * today holds, but do not make the grid half a table. The mark of a footnote is written as its printed number on both
 * sides. Every grid is read as if it were alone on its page.
 *
 * The worker of the corpus comparison loads this file against git states, like GridMeasure.
 *
 * @phpstan-import-type WouldBe from TouchedGrid
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TouchedGridMeasure
{
    /** @var StructureDraft with the regions that are judged as graphics */
    private object $draftOfTheLayout;

    /** @var DrawnGridRule */
    private object $rule;

    /** @var array<int, non-empty-list<LayoutLine>> by page index */
    private array $linesOfTheLayout;

    /** @var array<int, non-empty-list<LayoutLine>> by page index */
    private array $linesInNoTable;

    /** @var array<int, string> the printed marker of a note by its number in the document */
    private array $markerByNumber;

    /**
     * @param StructureDraft $draftOfTheLayout before any stage
     * @param StructureDraft $draftWithTables  as the stage of the drawn grids gets it
     */
    public function __construct(object $draftOfTheLayout, object $draftWithTables)
    {
        $this->draftOfTheLayout = GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged($draftOfTheLayout, new AmountText());
        $this->rule = new DrawnGridRule();
        $this->linesOfTheLayout = self::collectLinesByPage($draftOfTheLayout->items);
        $this->linesInNoTable = self::collectLinesByPage($draftWithTables->items);
        $this->markerByNumber = DocumentWords::collectPrintedMarkersByNumber(array_values(array_filter(array_map(static fn(object $item): ?object => $item->block, $draftWithTables->items))));
    }

    /**
     * @param DrawnGrid       $grid   in the positions of the lines
     * @param list<TextBlock> $tables the tables of today that stand over a cell of the grid
     *
     * @return array{isHalfATable: bool, wouldBe?: WouldBe, wouldBeRefusal?: string} whether text of the grid stands in no
     *         table, and the table of the grid or why its rule leaves it (a case of DrawnGridRefusal)
     */
    public function describeGrid(object $grid, array $tables): array
    {
        $isHalfATable = $this->findLinesOfTheGrid($grid, $this->linesInNoTable) !== [];
        $refusal = $this->rule->refusal($grid, $this->draftOfTheLayout);

        if ($refusal !== null) {
            return ['isHalfATable' => $isHalfATable, 'wouldBeRefusal' => $refusal->name];
        }

        $rows = DrawnGridRows::of($grid, $this->findLinesOfTheGrid($grid, $this->linesOfTheLayout)) ?? throw new \LogicException('A grid that the rule lets pass has text in its cells.');

        return ['isHalfATable' => $isHalfATable, 'wouldBe' => [...GridMeasure::describeTable($rows), ...$this->compareWords($rows, $tables)]];
    }

    /**
     * @param non-empty-list<TableRow> $rows   of the table of the grid
     * @param list<TextBlock>          $tables of today
     *
     * @return array{sameWords: bool, wordsOnlyInTheGrid: list<string>, wordsOnlyInTheTables: list<string>}
     */
    private function compareWords(array $rows, array $tables): array
    {
        $wordsOfTheGrid = WordSplitter::wordsOf(DocumentWords::textOfBlock(TextBlock::table($rows)));
        $textsOfTheTables = array_map(fn(object $table): string => DocumentWords::textOfBlock($table, $this->markerByNumber), $tables);
        $wordsOfTheTables = WordSplitter::wordsOf(implode("\n", $textsOfTheTables));
        $onlyInTheGrid = self::listWordsMissingIn($wordsOfTheTables, $wordsOfTheGrid);
        $onlyInTheTables = self::listWordsMissingIn($wordsOfTheGrid, $wordsOfTheTables);

        return [
            'sameWords' => $onlyInTheGrid === [] && $onlyInTheTables === [],
            'wordsOnlyInTheGrid' => $onlyInTheGrid,
            'wordsOnlyInTheTables' => $onlyInTheTables,
        ];
    }

    /**
     * @param list<string> $words
     * @param list<string> $expectedWords
     *
     * @return list<string> the expected words that are not there, each as often as it is missing
     */
    private static function listWordsMissingIn(array $words, array $expectedWords): array
    {
        $countByWord = array_count_values($words);
        $missingWords = [];

        foreach ($expectedWords as $word) {
            $countByWord[$word] = ($countByWord[$word] ?? 0) - 1;

            if ($countByWord[$word] < 0) {
                $missingWords[] = $word;
            }
        }

        return $missingWords;
    }

    /**
     * @param DrawnGrid                               $grid
     * @param array<int, non-empty-list<LayoutLine>> $linesByPage
     *
     * @return list<LayoutLine> those with a piece of text in a cell of the grid
     */
    private function findLinesOfTheGrid(object $grid, array $linesByPage): array
    {
        $text = new DrawnGridText($grid);

        return array_values(array_filter($linesByPage[$grid->pageIndex] ?? [], static fn(object $line): bool => $text->partByCell($line)['cells'] !== []));
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, non-empty-list<LayoutLine>> by page index
     */
    private static function collectLinesByPage(array $items): array
    {
        $linesByPage = [];

        foreach ($items as $item) {
            if ($item->line !== null) {
                $linesByPage[$item->pageIndex][] = $item->line;
            }
        }

        return $linesByPage;
    }
}
