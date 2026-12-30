<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\WrappedText;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Cells with as many lines side by side on real pages (tests/fixtures/SOURCES.md): rows or wrapped text.
 */
final class WrappedTextTest extends TestCase
{
    public function testABreakWithRoomInOneColumnOnlyStandsBetweenRows(): void
    {
        self::assertFalse($this->isWrapped('thinkpython', 225, 0, 1));
    }

    public function testSingleWordsUnderEachOtherInAColumnAreRows(): void
    {
        self::assertFalse($this->isWrapped('arxiv-resnet', 12, 1, 1));
    }

    public function testAmountsUnderEachOtherInSeveralCellsAreRows(): void
    {
        // An amount and its share stand in one drawn cell: "11'992'568 50.6". The last two rows show it as well as all four.
        $linesByRow = DrawnPageFixture::linesByDrawnRow('gr-410694', 75, 1);
        $columns = WrappedText::measureColumns($linesByRow);
        self::assertSame([4, 4, 4], array_values(array_map(count(...), $linesByRow[1])));

        self::assertFalse(WrappedText::isWrapped($linesByRow[1], $columns));
        self::assertFalse(WrappedText::isWrapped($linesByRow[3], $columns));
    }

    /**
     * @return iterable<string, array{list<non-empty-list<string>>, bool}> the lines of cells side by side, all of one width
     */
    public static function provideCellsWithAsManyLines(): iterable
    {
        yield 'two cells of amounts' => [[['Fonds A', 'Fonds B'], ['190 0.8', '199 0.8'], ['783 2.9', '234 0.9']], false];
        yield 'a dash for no amount' => [[['Fonds A', 'Fonds B'], ['190 0.8', '-'], ['783 2.9', '- -']], false];
        yield 'one cell of amounts' => [[['Fonds A', 'Fonds B'], ['190 0.8', '199 0.8'], ['ein Text', 'mehr Text']], true];
        yield 'the former amounts in brackets below' => [[['Fonds A', 'und Fonds B'], ['190 0.8', '(199 0.8)'], ['783 2.9', '(234 0.9)']], true];
        yield 'a sign that is a line of its own' => [[['Karte A', 'Karte B'], ['×', '32 32'], ['×', '16 16']], true];
        yield 'ranges that go on in the next line' => [[['Turnhalle', 'Schulhaus'], ['01.01.2026 –', '31.12.2026'], ['2027–', '2028']], true];
        yield 'a dash after a point' => [[['Fonds A', 'Fonds B'], ['100.–', '200.–'], ['300.–', '400.–']], false];
        yield 'amounts with the minus behind' => [[['Steuern', 'Personal'], ['1\'234.50-', '567.00'], ['1\'200.00-', '550.00']], false];
        yield 'a dash after the last number' => [[['Fonds A', 'Fonds B'], ['100', '200 –'], ['300', '400 –']], false];
        yield 'dashes alone' => [[['Fonds A', 'Fonds B'], ['- -', '- -'], ['- -', '- -']], true];
    }

    /**
     * @param list<non-empty-list<string>> $cells
     */
    #[DataProvider('provideCellsWithAsManyLines')]
    public function testOnlyAmountsInSeveralCellsMakeRowsWhereTheBreaksTellNothing(array $cells, bool $isWrapped): void
    {
        $linesOfCells = array_map(static fn(array $texts, int $column): array => array_map(
            static fn(string $text, int $index): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 100.0 * $column, 100.0 * $column + 80.0]], 100.0 + 20.0 * $index),
            $texts,
            array_keys($texts),
        ), $cells, array_keys($cells));

        self::assertSame($isWrapped, WrappedText::isWrapped($linesOfCells, WrappedText::measureColumns([$linesOfCells])));
    }

    public function testBreaksWithoutRoomInAnyCellStandInWrappedText(): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', 131, 0, 7));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideParagraphsWithAnIndentedFirstLine(): iterable
    {
        yield 'p46, "(2) Ab dem 1. ..."' => [46, 14];
        yield 'p131, "nuar 2021 in Kraft." beside "ten am 1. Januar ..."' => [131, 6];
        yield 'p131, 1 July 2021' => [131, 8];
        yield 'p131, January 2024' => [131, 12];
    }

    /**
     * The next word would find room beside the first line, but in both cells.
     */
    #[DataProvider('provideParagraphsWithAnIndentedFirstLine')]
    public function testAnIndentInBothCellsMakesNoRows(int $page, int $drawnRow): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', $page, 0, $drawnRow));
    }

    /**
     * Numbers that end at the same place, the longest one under the others.
     */
    public function testLinesThatEndTogetherHaveTheirRoomOnTheLeft(): void
    {
        self::assertFalse($this->isWrapped('thinkpython', 224, 0, 1));
    }

    public function testCentredLinesHaveRoomOnBothSides(): void
    {
        self::assertFalse($this->isWrapped('arxiv-resnet', 8, 0, 2));
    }

    /**
     * The last two rows of the group: "-" and "0.5%" beside a label with two amounts. The column of the last amounts holds
     * lines of other widths too, so its lines neither end together nor are they centred.
     */
    public function testTheRoomOnTheLeftCountsInEveryColumn(): void
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow('bs-budget-2027', 13, 0);
        $lastRows = array_map(static fn(array $lines): array => array_slice($lines, -2), $linesByRow[8]);

        self::assertSame(['-', '0.5%'], array_column(array_last($lastRows), 'text'));
        self::assertFalse(WrappedText::isWrapped($lastRows, WrappedText::measureColumns($linesByRow)));
    }

    /**
     * "Inform professionals to repair" is wrapped before "repair", and stands on one line in the next row, the longest of
     * its column: the room beside "Inform professionals to" holds the word, but not the space before it.
     */
    public function testTheNextWordNeedsRoomForItsSpaceToo(): void
    {
        self::assertTrue($this->isWrapped('manual-midea', 15, 0, 2));
    }

    /**
     * Two short titles above a paragraph, the same in both cells. Where the paragraph is a line shorter, the breaks below the
     * titles are more than those inside it; the titles alone show nothing.
     */
    public function testTitlesThatEndInEveryCellAreNoRows(): void
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow('gr-23.5237.03-synopse', 14, 1);
        $columns = WrappedText::measureColumns($linesByRow);
        self::assertSame([5, 5], array_values(array_map(count(...), $linesByRow[1])));

        foreach ([5, 4, 2] as $lineCount) {
            $firstLines = array_map(static fn(array $lines): array => array_slice($lines, 0, $lineCount), $linesByRow[1]);
            self::assertTrue(WrappedText::isWrapped($firstLines, $columns), $lineCount . ' lines');
        }
    }

    private function isWrapped(string $document, int $page, int $grid, int $drawnRow): bool
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow($document, $page, $grid);

        return WrappedText::isWrapped($linesByRow[$drawnRow], WrappedText::measureColumns($linesByRow));
    }
}
