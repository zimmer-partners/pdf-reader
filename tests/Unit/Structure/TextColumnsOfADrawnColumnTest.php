<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\TextColumnsOfADrawnColumn;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The columns that the text shows inside one drawn column of real pages (tests/fixtures/SOURCES.md), compared with the pages
 * by eye. What a table makes of them is tested with the grids (DrawnGridRowsTest).
 */
final class TextColumnsOfADrawnColumnTest extends TestCase
{
    public function testAnAmountAndItsPercentageAreTwoColumns(): void
    {
        $edges = $this->edgesOf('bs-budget-2027', 313, 0, 4);

        self::assertCount(1, $edges);
        self::assertBetween(606.0, 647.0, $edges[0]);
    }

    /**
     * Below one of the labels no number stands.
     */
    public function testALabelAndItsNumberAreTwoColumns(): void
    {
        foreach ([1, 3] as $table) {
            $edges = $this->edgesOf('ag-zofingen-er', 7, $table, 0);

            self::assertCount(1, $edges);
            self::assertBetween(408.0, 503.0, $edges[0]);
        }
    }

    /**
     * The label and the seven numbers of two rows, as if no line down were drawn between them.
     */
    public function testALabelAndSeveralNumbersAreAColumnEach(): void
    {
        $lines = DrawnPageFixture::layout('gr-26.1574.01', 10)->pages[0]->lines;
        $linesOfRows = array_filter($lines, static fn(LayoutLine $line): bool => str_starts_with($line->text, 'Netz Neu und Ersatz'));

        self::assertCount(7, TextColumnsOfADrawnColumn::edges(array_map(static fn(LayoutLine $line): array => [$line], $linesOfRows)));
    }

    /**
     * The longest label ends a line height before its unit.
     */
    public function testALabelThatAlmostReachesItsUnitIsAColumn(): void
    {
        self::assertCount(1, $this->edgesOf('bs-budget-2027', 287, 0, 0));
    }

    /**
     * The last row has a name and no code, so its cell stands on the right side only.
     */
    public function testACodeAndANameAreTwoColumnsWhereTheTotalHasNoCode(): void
    {
        self::assertCount(1, $this->edgesOf('bs-budget-2027', 338, 0, 0));
    }

    /**
     * @return iterable<string, array{string, int, int, int}>
     */
    public static function provideColumnsThatAreOneColumn(): iterable
    {
        yield 'wrapped text of a synopsis' => ['gr-23.5237.03', 13, 1, 0];
        yield 'words in italics between those of a sentence' => ['bt-drs-19-25160', 131, 0, 0];
        yield 'words in bold between those of a sentence' => ['bt-drs-19-25160', 131, 0, 1];
        yield 'an amount and its currency' => ['bt-drs-19-25160', 8, 1, 3];
        yield 'a code before the label of the row of totals only' => ['bs-budget-2027', 313, 0, 0];
        yield 'a factor beside one of the lines of a cell' => ['arxiv-resnet', 5, 0, 2];
        yield 'a numbered list whose items wrap below their text' => ['bt-drs-19-25160', 16, 0, 0];
        yield 'a numbered list with items that reach over the gap of the others' => ['bt-drs-19-25160', 16, 0, 1];
        yield 'a value and its spread in brackets' => ['arxiv-resnet', 7, 0, 3];
        yield 'words of a header and rows of numbers written as one piece' => ['arxiv-resnet', 11, 1, 4];
    }

    #[DataProvider('provideColumnsThatAreOneColumn')]
    public function testAColumnStaysWhole(string $document, int $page, int $grid, int $column): void
    {
        $linesOfCells = DrawnPageFixture::linesOfDrawnColumn($document, $page, $grid, $column);

        self::assertGreaterThan(1, count(array_merge(...$linesOfCells)));
        self::assertSame([], TextColumnsOfADrawnColumn::edges($linesOfCells));
    }

    private static function assertBetween(float $from, float $to, float $position): void
    {
        self::assertGreaterThan($from, $position);
        self::assertLessThan($to, $position);
    }

    /**
     * @return list<float>
     */
    private function edgesOf(string $document, int $page, int $grid, int $column): array
    {
        return TextColumnsOfADrawnColumn::edges(DrawnPageFixture::linesOfDrawnColumn($document, $page, $grid, $column));
    }
}
