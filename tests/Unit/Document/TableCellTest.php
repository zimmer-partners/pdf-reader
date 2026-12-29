<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use InvalidArgumentException;
use PdfReader\Document\CellValue;
use PdfReader\Document\TableCell;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TableCellTest extends TestCase
{
    public function testKeepsBothSpansInTheRoundTrip(): void
    {
        $cell = new TableCell('Phase', colspan: 2, rowspan: 3);

        $data = $cell->toArray();

        self::assertSame(2, $data['colspan']);
        self::assertSame(3, $data['rowspan']);
        self::assertEquals($cell, TableCell::fromArray($data));
    }

    public function testWritesNoSpanForACellOfOneRowAndOneColumn(): void
    {
        self::assertSame(
            ['text' => 'Phase', 'alignment' => 'left', 'bold' => false, 'italic' => false, 'indent' => 0, 'spans' => []],
            (new TableCell('Phase'))->toArray(),
        );
    }

    public function testReadsRawDataWithoutRowspan(): void
    {
        $data = (new TableCell('Phase'))->toArray();

        self::assertArrayNotHasKey('rowspan', $data);
        self::assertSame(1, TableCell::fromArray($data)?->rowspan);
    }

    public function testRefusesARowspanUnderOne(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The rowspan of a cell must be 1 or more.');

        new TableCell('Phase', rowspan: 0);
    }

    #[DataProvider('provideRowspansThatAreNoCount')]
    public function testRefusesRawDataWithARowspanThatIsNoCount(mixed $rowspan): void
    {
        self::assertNull(TableCell::fromArray([...(new TableCell('Phase'))->toArray(), 'rowspan' => $rowspan]));
    }

    /** @return iterable<string, array{mixed}> */
    public static function provideRowspansThatAreNoCount(): iterable
    {
        yield 'zero' => [0];
        yield 'negative' => [-1];
        yield 'a text' => ['2'];
        yield 'a fraction' => [1.5];
    }

    public function testKeepsTheRowspanWithOtherSemantics(): void
    {
        $cell = (new TableCell('5', rowspan: 2))->withSemantics(3, new CellValue(5, null));

        self::assertSame(2, $cell->rowspan);
        self::assertSame(3, $cell->colspan);
    }
}
