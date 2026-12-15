<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Structure\RowHeaderColumn;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RowHeaderColumnTest extends TestCase
{
    public function testTheFirstColumnOfATableOfAmountsLabelsTheRows(): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell('Hardware', indent: 1), new TableCell('1’533’000', CellAlignment::Right)]),
            new TableRow([new TableCell('Zwischentotal I'), new TableCell('3’743’000', CellAlignment::Right)]),
        ]));
    }

    public function testTheColumnAfterAColumnOfAccountNumbersLabelsTheRows(): void
    {
        self::assertSame(1, RowHeaderColumn::of([
            new TableRow([new TableCell('30'), new TableCell('Personalaufwand'), new TableCell('7.1', CellAlignment::Right)]),
            new TableRow([new TableCell(''), new TableCell('Total Aufwand'), new TableCell('7.1', CellAlignment::Right)]),
        ]));
    }

    public function testTheColumnAfterAColumnOfIndicatorCodesLabelsTheRows(): void
    {
        self::assertSame(1, RowHeaderColumn::of([
            new TableRow([new TableCell('A1'), new TableCell('Betreute Mitarbeitende'), new TableCell('7', CellAlignment::Right)]),
        ]));
    }

    public function testAColumnOfNumbersBeforeAmountsIsStillTheLabelColumn(): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell('2025'), new TableCell('7.1', CellAlignment::Right)]),
        ]));
    }

    public function testATableOfTwoTextColumnsHasItsLabelsInTheFirst(): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell('11. Juni 1979'), new TableCell('Versuchsweise Einführung')]),
            new TableRow([new TableCell('Juli 1995'), new TableCell('')]),
        ]));
    }

    public function testHeaderRowsAreIgnored(): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell('• Kopf'), new TableCell('Neue Regelung')], header: true),
            new TableRow([new TableCell('Massnahmen'), new TableCell('Text')]),
        ]));
    }

    #[DataProvider('cellsOfRunningText')]
    public function testATableWhoseFirstColumnHoldsRunningTextHasNone(string $runningText): void
    {
        self::assertNull(RowHeaderColumn::of([
            new TableRow([new TableCell('Geltendes Recht'), new TableCell('Neue Regelung')], header: true),
            new TableRow([new TableCell('§ 1 Zweck'), new TableCell('§ 1 Zweck')]),
            new TableRow([new TableCell($runningText), new TableCell('unverändert')]),
        ]));
    }

    /** @return array<string, array{string}> */
    public static function cellsOfRunningText(): array
    {
        return [
            'a list item' => ['• Die Resonanz war gering'],
            'a long sentence' => [str_repeat('Wort ', 16) . 'Ende.'],
            'a long text cut off before its end' => [str_repeat('Wort ', 27)],
        ];
    }

    public function testATableOfAmountsKeepsItsLabelsWhenOneCellIsRunningText(): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell('Gerichte'), new TableCell('293.8', CellAlignment::Right), new TableCell('312.7', CellAlignment::Right)]),
            new TableRow([new TableCell(str_repeat('Wort ', 27)), new TableCell(''), new TableCell('Die Leitung wird verstärkt.')]),
        ]));
    }

    #[DataProvider('amountsWithAUnit')]
    public function testAnAmountWithAUnitMakesATableOfAmounts(string $amount): void
    {
        self::assertSame(0, RowHeaderColumn::of([
            new TableRow([new TableCell(str_repeat('Wort ', 16) . 'Ende.'), new TableCell($amount), new TableCell($amount)]),
        ]));
    }

    /** @return array<string, array{string}> */
    public static function amountsWithAUnit(): array
    {
        return [
            'francs' => ["10'000 CHF"],
            'millions of francs' => ['8.0 Mio. CHF'],
            'full-time equivalents' => ['+3.0 FTE'],
            'a second amount in parentheses' => ['18\'000 CHF (-0.1575 FTE)'],
            'several lines, one of them a dash' => ["• +5.1 FTE\n-0.9 FTE\n-"],
        ];
    }

    public function testACellThatNamesAnAmountAmongWordsIsNoAmount(): void
    {
        self::assertNull(RowHeaderColumn::of([
            new TableRow([new TableCell(str_repeat('Wort ', 16) . 'Ende.'), new TableCell("• Total 6.0 Mio. CHF\nPartner: offen"), new TableCell("-\n-")]),
        ]));
    }

    public function testTheCurrencyWordsOfTheConventionsMakeATableOfAmounts(): void
    {
        $rows = [
            new TableRow([new TableCell('Aufwand. Er ist dies ein sehr langer Text, der einen ganzen Satz bildet und deshalb nach achtzig Zeichen endet.'), new TableCell('12 Euro', CellAlignment::Right)]),
            new TableRow([new TableCell('Ertrag'), new TableCell('30 Euro', CellAlignment::Right)]),
        ];

        self::assertNull(RowHeaderColumn::of($rows));
        self::assertSame(0, RowHeaderColumn::of($rows, new \PdfReader\Profile\Conventions(currencyWords: ['Euro'])));
    }
}
