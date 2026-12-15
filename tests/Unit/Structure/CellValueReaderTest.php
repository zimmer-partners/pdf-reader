<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\CellValue;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\CellValueReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CellValueReaderTest extends TestCase
{
    /** @param array{int|float, ?string}|null $expected */
    #[DataProvider('cells')]
    public function testReadsTheValueOfACell(string $text, ?array $expected): void
    {
        $value = (new CellValueReader())->read($text);

        if ($expected === null) {
            self::assertNull($value);

            return;
        }

        self::assertNotNull($value);
        self::assertSame($expected[0], $value->number);
        self::assertSame($expected[1], $value->unit);
    }

    /** @return array<string, array{string, array{int|float, ?string}|null}> */
    public static function cells(): array
    {
        return [
            'thousands with a right quote' => ['302’000', [302000, null]],
            'two kinds of separators' => ['5\'811’000', [5811000, null]],
            'decimal after groups' => ['1\'234.5', [1234.5, null]],
            'a group of three' => ['1.234', [1234, null]],
            'a decimal' => ['8.1', [8.1, null]],
            'a group never starts with 0' => ['0.500', [0.5, null]],
            'decimal comma' => ['1,5', [1.5, null]],
            'sign and space separator' => ['-45 587', [-45587, null]],
            'minus sign' => ['−15', [-15, null]],
            'plus sign' => ['+3', [3, null]],
            'percent with space' => ['12,3 %', [12.3, '%']],
            'percent' => ['8.1%', [8.1, '%']],
            'currency in front' => ['CHF 1’200', [1200, 'CHF']],
            'million word' => ['0.5 Mio.', [0.5, 'Mio.']],
            'million and currency' => ['5 Mio. Fr.', [5, 'Mio. Fr.']],
            'swiss dash' => ['150’000.-', [150000, null]],
            'brackets are a former value' => ['(1’418’780)', null],
            'dash' => ['–', null],
            'empty' => ['', null],
            'a year' => ['2023', [2023, null]],
            'a word' => ['Total', null],
            'several amounts' => ['70 270.5 400', null],
        ];
    }

    public function testBracketsAreNegativeWhenTheConventionsSayIt(): void
    {
        $reader = new CellValueReader(new Conventions(bracketedAmountsAreNegative: true));

        self::assertEquals(new CellValue(-1.5), $reader->read('(1,5)'));
        self::assertEquals(new CellValue(-1418780), $reader->read('(1’418’780)'));
    }

    public function testAPointIsADecimalSignWhenTheTableSaysSo(): void
    {
        $reader = new CellValueReader();

        self::assertSame(5259, $reader->read('5.259')?->number);
        self::assertSame(5.259, $reader->read('5.259', pointIsDecimal: true)?->number);
        self::assertTrue(CellValueReader::hasDecimalPoint('0.356'));
        self::assertTrue(CellValueReader::hasDecimalPoint('14.8'));
        self::assertFalse(CellValueReader::hasDecimalPoint('5.259'));
        self::assertFalse(CellValueReader::hasDecimalPoint('1.234.567'));
    }

    public function testAFinalPointAfterAnotherSeparatorIsTheDecimalPart(): void
    {
        $reader = new CellValueReader();

        self::assertSame(1234.567, $reader->read("1’234.567")?->number);
        self::assertSame(1234.567, $reader->read('1 234.567')?->number);
        self::assertSame(1234567, $reader->read('1.234.567')?->number);
        self::assertTrue(CellValueReader::hasDecimalPoint("1’234.56"));
        self::assertFalse(CellValueReader::hasDecimalPoint('1.234.567'));
    }
}
