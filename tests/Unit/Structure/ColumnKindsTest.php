<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Structure\ColumnKinds;
use PHPUnit\Framework\TestCase;

final class ColumnKindsTest extends TestCase
{
    /** @param list<string> $texts */
    private static function row(array $texts, bool $header = false): TableRow
    {
        return new TableRow(array_map(static fn(string $text): TableCell => new TableCell($text), $texts), $header);
    }

    public function testAColumnOfAmountsWithADashForNoAmountIsAmount(): void
    {
        $kinds = ColumnKinds::of([
            self::row(['', 'Betrag'], true),
            self::row(['Ertrag', '1’200']),
            self::row(['Aufwand', '(3’400)']),
            self::row(['Total', '–']),
        ]);

        self::assertSame([ColumnKind::Text, ColumnKind::Amount], $kinds);
    }

    public function testAColumnWithOnlyDashesIsText(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', '–']), self::row(['b', '-'])]));
    }

    public function testPercentagesArePercent(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Percent], ColumnKinds::of([self::row(['a', '12,3 %']), self::row(['b', '8.1%'])]));
    }

    public function testYearsAreYearsButNotNextToOtherAmounts(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Year], ColumnKinds::of([self::row(['a', '2024']), self::row(['b', '2025'])]));
        self::assertSame([ColumnKind::Text, ColumnKind::Amount], ColumnKinds::of([self::row(['a', '2024']), self::row(['b', '1 234'])]));
    }

    public function testTheLastColumnOfNotesBesideAnAmountColumnIsReference(): void
    {
        $rows = [self::row(['', 'Budget', ''], true), self::row(['Ertrag', '1’200', '3']), self::row(['Aufwand', '400', '2, 3'])];

        self::assertSame([ColumnKind::Text, ColumnKind::Amount, ColumnKind::Reference], ColumnKinds::of($rows));
        // A label over the column (a year) makes it a column of amounts; so does a table without a header row.
        self::assertSame(
            [ColumnKind::Text, ColumnKind::Amount, ColumnKind::Amount],
            ColumnKinds::of([self::row(['', 'Budget', '2030'], true), self::row(['Ertrag', '1’200', '3']), self::row(['Aufwand', '400', '25'])]),
        );
        self::assertSame(
            [ColumnKind::Text, ColumnKind::Amount, ColumnKind::Amount],
            ColumnKinds::of([self::row(['Ertrag', '1’200', '3']), self::row(['Aufwand', '400', '2'])]),
        );
        self::assertSame(
            [ColumnKind::Text, ColumnKind::Text, ColumnKind::Text],
            ColumnKinds::of([self::row(['Ertrag', 'offen', '3']), self::row(['Aufwand', 'offen', '2, 3'])]),
        );
    }

    public function testTheFirstColumnOfCodesBesideWordsIsAccount(): void
    {
        $kinds = ColumnKinds::of([self::row(['30', 'Personalaufwand', '7.1']), self::row(['31', 'Sachaufwand', '3.2']), self::row(['', 'Total', '10.3'])]);

        self::assertSame([ColumnKind::Account, ColumnKind::Text, ColumnKind::Amount], $kinds);
    }

    public function testAColumnOfOneFilledCellIsText(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', '5']), self::row(['b', ''])]));
    }

    public function testHeaderRowsNeverCount(): void
    {
        $kinds = ColumnKinds::of([
            new TableRow([new TableCell('Name'), new TableCell('Betrag')], true),
            new TableRow([new TableCell('a'), new TableCell('5', CellAlignment::Right)]),
            new TableRow([new TableCell('b'), new TableCell('6', CellAlignment::Right)]),
        ]);

        self::assertSame([ColumnKind::Text, ColumnKind::Amount], $kinds);
    }

    public function testAReferenceColumnIsAcceptedUnderATabLetterAndRefusedUnderAYear(): void
    {
        $body = [self::row(['Ertrag', '1’200', '3']), self::row(['Aufwand', '400', '2'])];

        self::assertSame([ColumnKind::Text, ColumnKind::Amount, ColumnKind::Reference], ColumnKinds::of([self::row(['', 'Budget', 'B'], true), ...$body]));
        self::assertSame([ColumnKind::Text, ColumnKind::Amount, ColumnKind::Amount], ColumnKinds::of([self::row(['', 'Budget', '2030'], true), ...$body]));
    }

    public function testCodesBesideNumbersAreNoAccountColumn(): void
    {
        $kinds = ColumnKinds::of([self::row(['30', '1’200']), self::row(['31', '400'])]);

        self::assertNotContains(ColumnKind::Account, $kinds);
    }

    public function testOneDigitTotalsDoNotBreakTheAccountColumn(): void
    {
        $kinds = ColumnKinds::of([self::row(['30', 'Personal', '7.1']), self::row(['31', 'Sach', '3.2']), self::row(['5', 'Investitionen', '1.0'])]);

        self::assertSame(ColumnKind::Account, $kinds[0]);
        // Only one-digit numbers are a list, no accounts.
        self::assertSame(ColumnKind::Text, ColumnKinds::of([self::row(['1', 'Ziel', '7.1']), self::row(['2', 'Mass', '3.2'])])[0]);
    }

    public function testTheNumberColumnOfAListBesideWordsIsText(): void
    {
        $kinds = ColumnKinds::of([self::row(['1', 'Erster Punkt']), self::row(['2', 'Zweiter Punkt']), self::row(['3', 'Dritter Punkt'])]);

        self::assertSame([ColumnKind::Text, ColumnKind::Text], $kinds);
    }

    public function testProjectCodesAreTextButRealAmountsStayAmounts(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', '617025020076']), self::row(['b', '617025020077'])]));
        self::assertSame([ColumnKind::Text, ColumnKind::Amount], ColumnKinds::of([self::row(['a', '1’617’025']), self::row(['b', '617’025'])]));
        self::assertSame([ColumnKind::Text, ColumnKind::Amount], ColumnKinds::of([self::row(['a', '1.5']), self::row(['b', '12'])]));
    }

    public function testAMarkerCellKeepsAPercentColumnPercentAndGetsNoValue(): void
    {
        $rows = [self::row(['a', '12,3 %']), self::row(['b', '&gt;100%']), self::row(['c', '<-100.0%']), self::row(['d', '8.1%'])];

        self::assertSame([ColumnKind::Text, ColumnKind::Percent], ColumnKinds::of($rows));

        $block = (new \PdfReader\Structure\TableSemantics())->block(\PdfReader\Document\TextBlock::table($rows));
        self::assertNull($block->rows[1]->cells[1]->value);
        self::assertNotNull($block->rows[0]->cells[1]->value);
    }

    public function testAMarkerCellKeepsAnAmountColumnAmountButNeverCountsAsFilled(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Amount], ColumnKinds::of([self::row(['a', '1’200']), self::row(['b', 'n.a.']), self::row(['c', '300'])]));
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', '1’200']), self::row(['b', 'k.A.']), self::row(['c', 'x'])]));
    }

    public function testAColumnOfOnlyMarkersIsText(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', 'n.a.']), self::row(['b', 'n.v.']), self::row(['c', 'X'])]));
    }

    public function testARealWordStillMakesTheColumnText(): void
    {
        self::assertSame([ColumnKind::Text, ColumnKind::Text], ColumnKinds::of([self::row(['a', '1’200']), self::row(['b', 'offen']), self::row(['c', '300'])]));
    }
}
