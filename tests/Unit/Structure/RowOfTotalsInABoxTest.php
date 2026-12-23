<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Tests\Support\MadeUpTableWithABoxBelow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A row of totals in a drawn box of its own below a table, read by the layout reader and the standard profile. What the
 * drawing must show is tested in AmountGridFinderTest.
 */
final class RowOfTotalsInABoxTest extends TestCase
{
    private const int ROWS_OF_THE_TABLE = 4;

    public function testTheRowOfTotalsIsTheLastRowWithEveryValueUnderItsColumn(): void
    {
        $blocks = $this->structure(MadeUpTableWithABoxBelow::withOneLine(['Omega', '13930.75', '', '15060.50']));

        self::assertCount(1, $blocks);
        self::assertCount(self::ROWS_OF_THE_TABLE + 1, $blocks[0]->rows);
        self::assertSame(['Omega', '13930.75', '', '15060.50'], self::textsOf($blocks[0]->rows[self::ROWS_OF_THE_TABLE]));
    }

    #[DataProvider('pagesWhoseTableEndsAboveTheLine')]
    public function testALineBelowTheTableIsNoRowOfItOtherwise(MadeUpTableWithABoxBelow $page): void
    {
        $blocks = $this->structure($page);

        self::assertSame(BlockKind::Table, $blocks[0]->kind);
        self::assertCount(self::ROWS_OF_THE_TABLE, $blocks[0]->rows);
        self::assertGreaterThan(1, count($blocks), 'the line stays in the document');
    }

    /**
     * @return iterable<string, array{MadeUpTableWithABoxBelow}>
     */
    public static function pagesWhoseTableEndsAboveTheLine(): iterable
    {
        $totals = ['Omega', '13930.75', '14486.50', '15060.50'];
        $lineTop = MadeUpTableWithABoxBelow::LINE_TOP;
        $columnRules = MadeUpTableWithABoxBelow::COLUMN_RULES;

        yield 'no box' => [new MadeUpTableWithABoxBelow([[$lineTop, $totals]], [])];
        yield 'a box further below' => [MadeUpTableWithABoxBelow::withOneLine($totals, distance: 40.0)];
        yield 'a second table with a row of years of its own' => [new MadeUpTableWithABoxBelow(
            [[$lineTop, ['', '2026', '2027', '2028']], [$lineTop + 25.0, $totals]],
            MadeUpTableWithABoxBelow::box($columnRules, bottom: $lineTop + 50.0),
        )];
        yield 'another line between the table and the box' => [new MadeUpTableWithABoxBelow([[246.0, ['Sigma', '', '', '']], [$lineTop, $totals]], MadeUpTableWithABoxBelow::box($columnRules))];
    }

    /**
     * @return list<TextBlock>
     */
    private function structure(MadeUpTableWithABoxBelow $page): array
    {
        $layout = new PopplerXmlLayoutReader()->read($page->xml(), /** @return array<int, PageRules> */ static fn(): array => [0 => $page->rules()]);

        return DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;
    }

    /**
     * @return list<string>
     */
    private static function textsOf(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);
    }
}
