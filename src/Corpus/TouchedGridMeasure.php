<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\WordSplitter;
use PdfReader\Document\BlockKind;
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
    /** Why a grid has no table although its rule lets it pass: no line has text in a cell. */
    private const string NO_TEXT = 'NoText';

    /** @var StructureDraft with the regions that are judged as graphics */
    private object $draftOfTheLayout;

    /** @var DrawnGridRule */
    private object $rule;

    /** @var array<int, non-empty-list<LayoutLine>> by page index */
    private array $linesOfTheLayout;

    /** @var array<int, non-empty-list<LayoutLine>> by page index */
    private array $linesInNoTable;

    /** @var array<int, string> the letters and digits of the tables of today, by page index */
    private array $signsOfTheTables;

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
        $this->signsOfTheTables = $this->collectSignsOfTheTables($draftWithTables->items);
    }

    /**
     * @param DrawnGrid       $grid   in the positions of the lines
     * @param list<TextBlock> $tables the tables of today that stand over a cell of the grid
     *
     * @return array{isHalfATable: bool, tableCount: int, hasTextInTheTableOfThePageBefore?: true, wouldBe?: WouldBe, wouldBeRefusal?: string}
     *         whether text of the grid stands in no table, how many tables stand over it, whether the table of the page
     *         before holds text of it (a cell that goes on over the page), and the table of the grid or why there is none
     *         (a case of DrawnGridRefusal or "NoText")
     */
    public function describeGrid(object $grid, array $tables): array
    {
        $isHalfATable = $this->findLinesOfTheGrid($grid, $this->linesInNoTable) !== [];
        $description = ['isHalfATable' => $isHalfATable, 'tableCount' => count($tables)];
        $lines = $this->findLinesOfTheGrid($grid, $this->linesOfTheLayout);

        if (!$isHalfATable && $this->hasTextInTheTableOfThePageBefore($grid, $lines)) {
            $description['hasTextInTheTableOfThePageBefore'] = true;
        }

        $refusal = $this->rule->refusal($grid, $this->draftOfTheLayout);

        if ($refusal !== null) {
            return [...$description, 'wouldBeRefusal' => $refusal->name];
        }

        $rows = DrawnGridRows::of($grid, $lines);

        if ($rows === null) {
            return [...$description, 'wouldBeRefusal' => self::NO_TEXT];
        }

        return [...$description, 'wouldBe' => [...GridMeasure::describeTable($rows), ...$this->compareWords($rows, $tables)]];
    }

    /**
     * Whether a piece of text in a cell stands in a table of the page before and in none of its own page. Spaces and
     * hyphens do not count: a table of today writes a word parted at the end of a line, or set with gaps, as one.
     *
     * @param DrawnGrid        $grid
     * @param list<LayoutLine> $lines with text in its cells
     */
    private function hasTextInTheTableOfThePageBefore(object $grid, array $lines): bool
    {
        $before = $this->signsOfTheTables[$grid->pageIndex - 1] ?? '';
        $here = $this->signsOfTheTables[$grid->pageIndex] ?? '';
        $text = new DrawnGridText($grid);

        return array_any($lines, static fn(object $line): bool => array_any($text->partByCell($line)['cells'], static function (array $runs) use ($before, $here): bool {
            $signs = self::keepLettersAndDigits(implode('', array_column($runs, 'text')));

            return $signs !== '' && !str_contains($here, $signs) && str_contains($before, $signs);
        }));
    }

    private static function keepLettersAndDigits(string $text): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', $text) ?? $text;
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<int, string> by page index, the tables parted by line breaks
     */
    private function collectSignsOfTheTables(array $items): array
    {
        $signsByPage = [];

        foreach ($items as $item) {
            if ($item->block?->kind === BlockKind::Table) {
                $signs = self::keepLettersAndDigits(DocumentWords::textOfBlock($item->block, $this->markerByNumber));
                $signsByPage[$item->pageIndex] = ($signsByPage[$item->pageIndex] ?? '') . $signs . "\n";
            }
        }

        return $signsByPage;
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
