<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Structure\TableSemantics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableSemanticsTest extends TestCase
{
    /** @param list<string> $texts */
    private static function row(array $texts, bool $header = false): TableRow
    {
        return new TableRow(array_map(static fn(string $text): TableCell => new TableCell($text, CellAlignment::Left), $texts), $header);
    }

    public function testAnAmountTableGetsItsRowHeaderColumnKindsAndValues(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            self::row(['', '2024', '2025'], true),
            self::row(['Ertrag', '1’200', '1’300']),
            self::row(['Total', '–', '5']),
        ]));

        self::assertSame(0, $block->rowHeaderColumn);
        self::assertSame([ColumnKind::Text, ColumnKind::Amount, ColumnKind::Amount], $block->columnKinds);
        self::assertSame(1200, $block->rows[1]->cells[1]->value?->number);
        self::assertSame(1300, $block->rows[1]->cells[2]->value?->number);
        self::assertNull($block->rows[2]->cells[1]->value);
        self::assertSame(5, $block->rows[2]->cells[2]->value?->number);
        self::assertNull($block->rows[0]->cells[1]->value);
        self::assertNull($block->rows[1]->cells[0]->value);
    }

    public function testASpanningHeaderLabelGetsAColspan(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            self::row(['Rechnung', '', 'Budget', ''], true),
            self::row(['2024', '2025', '2024', '2025'], true),
            self::row(['1', '2', '3', '4']),
        ]));

        self::assertSame(2, $block->rows[0]->cells[0]->colspan);
        self::assertSame(1, $block->rows[0]->cells[1]->colspan);
        self::assertSame(2, $block->rows[0]->cells[2]->colspan);
        self::assertSame(1, $block->rows[1]->cells[0]->colspan);
        self::assertCount(4, $block->rows[0]->cells);
    }

    public function testNoColspanWhereTheNextHeaderRowIsEmptyOverTheCoveredColumn(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            self::row(['Rechnung', '', 'Budget'], true),
            self::row(['2024', '', '2024'], true),
            self::row(['1', '2', '3']),
        ]));

        self::assertSame(1, $block->rows[0]->cells[0]->colspan);
    }

    public function testATableOfTextHasNoValuesAndTheFirstColumnLabels(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([self::row(['Massnahme', 'Beschreibung']), self::row(['Eins', 'Zwei'])]));

        self::assertSame(0, $block->rowHeaderColumn);
        self::assertSame([ColumnKind::Text, ColumnKind::Text], $block->columnKinds);
        self::assertNull($block->rows[0]->cells[0]->value);
    }

    public function testOtherBlocksStayAsTheyAre(): void
    {
        $paragraph = TextBlock::paragraph('Text');

        self::assertSame($paragraph, (new TableSemantics())->block($paragraph));
        self::assertSame(BlockKind::Paragraph, (new TableSemantics())->document(new Document(null, [$paragraph]))->blocks[0]->kind);
    }

    public function testSpansOfCellsAreKept(): void
    {
        $span = new InlineSpan(4, 4, InlineSpanKind::Footnote, '1');
        $block = (new TableSemantics())->block(TextBlock::table([new TableRow([new TableCell('Text', spans: [$span])])]));

        self::assertSame([$span], $block->rows[0]->cells[0]->spans);
    }

    public function testRunningTwiceGivesTheSameTable(): void
    {
        $semantics = new TableSemantics();
        $once = $semantics->block(TextBlock::table([
            self::row(['Rechnung', ''], true),
            self::row(['2024', '2025'], true),
            self::row(['Ertrag', '1’200']),
            self::row(['Total', '5']),
        ]));

        self::assertEquals($once, $semantics->block($once));
    }

    public function testAPointThatCanOnlyBeDecimalMakesAllPointsOfTheTableDecimal(): void
    {
        $block = TextBlock::table([
            new TableRow([new TableCell(''), new TableCell('2025'), new TableCell('Abw.')], true),
            new TableRow([new TableCell('Personal'), new TableCell('5.259'), new TableCell('0.356')]),
            new TableRow([new TableCell('Sach'), new TableCell('2.977'), new TableCell('0.322')]),
        ]);

        $table = (new TableSemantics())->block($block);

        self::assertSame(5.259, $table->rows[1]->cells[1]->value?->number);
    }

    public function testTheDecimalPointIsDecidedForTheWholeDocument(): void
    {
        $withEvidence = TextBlock::table([
            self::row(['', '2025'], true),
            self::row(['Personal', '0.356']),
            self::row(['Sach', '1.200']),
        ]);
        $allThree = TextBlock::table([
            self::row(['', '2025'], true),
            self::row(['Personal', '244.418']),
            self::row(['Sach', '123.456']),
        ]);

        $document = (new TableSemantics())->document(new Document('t', [$withEvidence, $allThree]));

        self::assertSame(244.418, $document->blocks[1]->rows[1]->cells[1]->value?->number);
        self::assertSame(244418, (new TableSemantics())->block($allThree)->rows[1]->cells[1]->value?->number);
    }

    public function testTheDecimalEvidenceIgnoresHeaderRowsAndColumnsWithoutValues(): void
    {
        $noEvidence = TextBlock::table([
            self::row(['Name', '0.5'], true),
            self::row(['Version 0.5', '5.259']),
            self::row(['Version 0.6', '2.977']),
        ]);
        $other = TextBlock::table([self::row(['', '2025'], true), self::row(['a', '244.418']), self::row(['b', '1.000'])]);

        $document = (new TableSemantics())->document(new Document('t', [$noEvidence, $other]));

        self::assertSame(5259, $document->blocks[0]->rows[1]->cells[1]->value?->number);
        self::assertSame(244418, $document->blocks[1]->rows[1]->cells[1]->value?->number);
    }

    public function testTheSpanCoversTheLongestRunTheNextHeaderRowLabels(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            self::row(['Ausblick', '', '', ''], true),
            self::row(['2028', '2029', '2030', ''], true),
            self::row(['1', '2', '3', '4']),
        ]));

        self::assertSame(3, $block->rows[0]->cells[0]->colspan);
        self::assertSame(1, $block->rows[0]->cells[3]->colspan);
    }

    public function testSpansOfBodyRowsAreKept(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            self::row(['Phase', '2028', '2029'], true),
            new TableRow([new TableCell('Abschnitt', colspan: 3), new TableCell(''), new TableCell('')]),
            new TableRow([new TableCell('Bau', rowspan: 2), new TableCell('1'), new TableCell('2')]),
            self::row(['', '3', '4']),
        ]));

        self::assertSame(3, $block->rows[1]->cells[0]->colspan);
        self::assertSame(2, $block->rows[2]->cells[0]->rowspan);
        self::assertSame(1, $block->rows[2]->cells[1]->value?->number);
    }

    public function testAHeaderLabelIsNotSpreadOverACellThatARowspanCovers(): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            new TableRow([new TableCell('Ansatz'), new TableCell('Total', rowspan: 2)], true),
            self::row(['Ausblick', ''], true),
            self::row(['2028', '2029'], true),
            self::row(['1', '2']),
        ]));

        self::assertSame(1, $block->rows[1]->cells[0]->colspan);
        self::assertSame(2, $block->rows[0]->cells[1]->rowspan);
    }

    #[DataProvider('provideEmptyCellsWithASpan')]
    public function testAHeaderLabelIsNotSpreadOverAnEmptyCellWithASpan(TableCell $emptyCell, string $below): void
    {
        $block = (new TableSemantics())->block(TextBlock::table([
            new TableRow([new TableCell('Ausblick'), $emptyCell, new TableCell('')], true),
            self::row(['2028', $below, '2030'], true),
            self::row(['2', '3', '4'], true),
        ]));

        self::assertSame(1, $block->rows[0]->cells[0]->colspan);
        self::assertSame($emptyCell->colspan, $block->rows[0]->cells[1]->colspan);
    }

    /** @return iterable<string, array{TableCell, string}> */
    public static function provideEmptyCellsWithASpan(): iterable
    {
        yield 'a colspan' => [new TableCell('', colspan: 2), '2029'];
        yield 'a rowspan' => [new TableCell('', rowspan: 2), ''];
    }
}
