<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Structure\AmountText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AmountTextTest extends TestCase
{
    #[DataProvider('amounts')]
    public function testRecognisesNumbersAndAmounts(string $text): void
    {
        self::assertTrue(AmountText::isAmount($text));
    }

    /** @return array<string, array{string}> */
    public static function amounts(): array
    {
        return [
            'typographic apostrophe' => ['302’000'],
            'two kinds of apostrophe' => ["5'811’000"],
            'acute accent' => ['7’500´000'],
            'opening quote' => ['400‘000'],
            'thousands with dots' => ['1.087.000'],
            'percent' => ['8.1%'],
            'currency in front' => ['CHF 1’200'],
            'negative' => ['-15'],
            'millions' => ['-3,37 Mio.'],
            'plain number' => ['24'],
            'with a footnote marker' => ["300'000" . FootnoteMarker::encode(7)],
            'francs with a dash' => ['150’000.-'],
            'francs with an en dash' => ['150’000.–'],
            'in parentheses' => ['(1’418’780)'],
            'millions of francs' => ['5 Mio. Fr.'],
            // A plain year is a number like any other: a column of years is right-aligned like a column of amounts.
            'a plain year' => ['2023'],
        ];
    }

    #[DataProvider('noAmounts')]
    public function testDatesAndWordsAreNoAmounts(string $text): void
    {
        self::assertFalse(AmountText::isAmount($text));
    }

    /** @return array<string, array{string}> */
    public static function noAmounts(): array
    {
        return [
            'date with dots' => ['07.06.2023'],
            'date with a month' => ['11. Juni 1979'],
            'month and year' => ['Oktober 2025'],
            'label with a number' => ['MWST 8.1%'],
            'unbalanced parenthesis' => ['(1’418’780'],
            'date in parentheses' => ['(07.06.2023)'],
            'dash without amount' => ['.-'],
            'word' => ['Hardware'],
            'empty' => [''],
        ];
    }

    public function testRecognisesTheCellsOfSeveralColumnsInOnePiece(): void
    {
        self::assertTrue(AmountText::isSeveralAmounts('70 270 400 400'));
        self::assertTrue(AmountText::isSeveralAmounts('400  400'));
        self::assertFalse(AmountText::isSeveralAmounts('400'));
        self::assertFalse(AmountText::isSeveralAmounts('0.5 Mio.'));
        self::assertFalse(AmountText::isSeveralAmounts('Juni 2026'));
    }
}
