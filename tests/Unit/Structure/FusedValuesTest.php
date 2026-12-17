<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\FusedValues;
use PdfReader\Structure\TableLine;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Positions are those of the recorded documents (pdftohtml pixels).
 */
final class FusedValuesTest extends TestCase
{
    /** bl-afp-2027-2030, page 362: the change and its percentage in one text. */
    public function testSplitsAValueAndAPercentageAtTheColumnsOfTheOtherRows(): void
    {
        $lines = [...$this->transferRows(), $this->row([['check-in aprentas', 85.0, 173.0], ['-0.374 -100%', 519.0, 596.0]])];

        $split = $this->split($lines, []);

        self::assertSame(['check-in aprentas', '-0.374', '-100%'], $this->texts($split[2]));
        self::assertSame([[519.0, 550.0], [561.0, 596.0]], array_map(static fn(LayoutRun $run): array => [$run->left, round($run->right)], array_slice($split[2]->segments, 1)));
    }

    /** bs-budget-2027, page 88: an empty cell and five numbers; the text ends 5 pixels right of the last column. */
    public function testSplitsADashAndNumbersThatSpanSixColumns(): void
    {
        $columns = [[526.0, 530.0], [579.0, 584.0], [634.0, 639.0], [689.0, 694.0], [743.0, 749.0], [798.0, 803.0]];
        $cells = array_map(static fn(array $column): array => ['5', ...$column], $columns);
        $lines = [
            $this->row([['-davon in digitaler Datenbank', 77.0, 221.0], ...$cells]),
            $this->row([['Aufnahme neuer Objekte in die Sammlung', 77.0, 275.0], ...$cells]),
            $this->row([['Inventarisierte Objekte', 77.0, 276.0], ['- 11’918’573 11’934’689 11’950’805 11’966’921 11’966’921', 526.0, 808.0]]),
        ];

        $split = $this->split($lines, []);

        self::assertSame(['Inventarisierte Objekte', '-', '11’918’573', '11’934’689', '11’950’805', '11’966’921', '11’966’921'], $this->texts($split[2]));
        self::assertSame([530.0, 584.0, 639.0, 694.0, 749.0, 803.0], array_map(static fn(LayoutRun $run): float => $run->right, array_slice($split[2]->segments, 1)));
    }

    /** bl-afp-2027-2030, page 141: the last value and the reference of the column "B" in one text. */
    public function testSplitsOffAReferenceThatAHeaderLabelStandsOver(): void
    {
        $header = $this->row([['Stellenplan', 726.0, 786.0, true], ['B', 792.0, 800.0, true]]);
        $lines = [$header, ...$this->staffRows(), $this->row([['Unbefristete Stellen', 86.0, 186.0], ['12.6 1', 762.0, 799.0]])];

        $split = $this->split($lines, [$header]);

        self::assertSame(['Unbefristete Stellen', '12.6', '1'], $this->texts($split[3]));
        self::assertSame([799.0, 787.0], [$split[3]->segments[2]->right, $split[3]->segments[1]->right]);
    }

    public function testKeepsTheNumberWithTheValueWhenNoHeaderLabelStandsOverIt(): void
    {
        $header = $this->row([['Stellen', 330.0, 370.0, true], ['Stellenplan', 726.0, 786.0, true]]);
        $lines = [$header, ...$this->staffRows(), $this->row([['Unbefristete Stellen', 86.0, 186.0], ['12.6 1', 762.0, 799.0]])];

        self::assertSame(['Unbefristete Stellen', '12.6 1'], $this->texts($this->split($lines, [$header])[3]));
    }

    /** @return iterable<string, array{string, float, float}> */
    public static function textsThatStayWhole(): iterable
    {
        yield 'a number with a space as thousands separator spans one column' => ['20 300', 560.0, 596.0];
        yield 'more parts than columns' => ['1 2 3', 519.0, 596.0];
        yield 'fewer parts than columns' => ['-0.374 -100%', 450.0, 596.0];
        yield 'the last column does not end where the text ends' => ['-0.374 -100%', 519.0, 620.0];
        yield 'a word beside an amount' => ['-0.374 Franken', 519.0, 596.0];
        yield 'two spaces' => ['-0.374  -100%', 519.0, 596.0];
    }

    #[DataProvider('textsThatStayWhole')]
    public function testKeepsATextWholeThatDoesNotFitTheColumns(string $text, float $left, float $right): void
    {
        $lines = [...$this->transferRows(), $this->row([['check-in aprentas', 85.0, 173.0], [$text, $left, $right]])];

        self::assertSame(['check-in aprentas', $text], $this->texts($this->split($lines, [])[2]));
    }

    public function testAColumnSeenInOneRowOnlyIsNotKnown(): void
    {
        $lines = [$this->transferRows()[0], $this->row([['check-in aprentas', 85.0, 173.0], ['-0.374 -100%', 519.0, 596.0]])];

        self::assertSame(['check-in aprentas', '-0.374 -100%'], $this->texts($this->split($lines, [])[1]));
    }

    /** @return non-empty-list<TableLine> */
    private function transferRows(): array
    {
        return [
            $this->row([['Berufsschau', 85.0, 147.0], ['0.810', 463.0, 494.0], ['0.000', 518.0, 550.0], ['0%', 578.0, 596.0]]),
            $this->row([['Sprachförderung', 85.0, 168.0], ['0.480', 463.0, 494.0], ['0.000', 518.0, 550.0], ['0%', 578.0, 596.0]]),
        ];
    }

    /** @return non-empty-list<TableLine> */
    private function staffRows(): array
    {
        return [
            $this->row([['Ausbildungsstellen', 86.0, 180.0], ['1.0', 768.0, 787.0]]),
            $this->row([['Total', 86.0, 112.0], ['13.6', 762.0, 787.0]]),
        ];
    }

    /**
     * @param non-empty-list<TableLine> $lines
     * @param list<TableLine>           $headerLines
     *
     * @return list<TableLine>
     */
    private function split(array $lines, array $headerLines): array
    {
        return (new FusedValues(new AmountText()))->splitFusedValues($lines, $headerLines);
    }

    /**
     * @return list<string>
     */
    private function texts(TableLine $line): array
    {
        return array_map(static fn(LayoutRun $run): string => $run->text, $line->segments);
    }

    /**
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool}> $runs
     */
    private function row(array $runs): TableLine
    {
        return TableLine::row(0, FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, 200.0), 0, LayoutBuilder::PAGE_HEIGHT));
    }
}
