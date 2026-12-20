<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\WordBag;
use PHPUnit\Framework\TestCase;

final class WordBagTest extends TestCase
{
    public function testCountsAWordAcrossPages(): void
    {
        $bag = WordBag::fromPages([1 => ['a', 'b', 'a'], 2 => ['a']]);

        self::assertSame(3, $bag->countOf('a'));
        self::assertSame(4, $bag->total());
        self::assertSame([1 => 2, 2 => 1], $bag->pagesOf('a'));
    }

    public function testAnAbsentWordHasNoCountAndNoPages(): void
    {
        $bag = WordBag::fromPages([1 => ['a']]);

        self::assertSame(0, $bag->countOf('x'));
        self::assertSame([], $bag->pagesOf('x'));
    }

    public function testTextsAreSplitIntoWordsPerPageWithCaseKept(): void
    {
        $bag = WordBag::fromTexts([1 => 'Der Rat', 3 => 'der Rat']);

        self::assertSame(['Der' => 1, 'Rat' => 2, 'der' => 1], $bag->counts());
        self::assertSame([1 => 1, 3 => 1], $bag->pagesOf('Rat'));
    }

    public function testAWordOfDigitsIsCountedAndFoundAgain(): void
    {
        $bag = WordBag::fromTexts([1 => '2024 und 2024']);

        self::assertSame(2, $bag->countOf('2024'));
        self::assertSame([1 => 2], $bag->pagesOf('2024'));
        self::assertSame('2024', (string) array_key_first($bag->counts()));
    }

    public function testAnEmptyBagHoldsNothing(): void
    {
        $bag = WordBag::fromPages([]);

        self::assertSame(0, $bag->total());
        self::assertSame([], $bag->counts());
    }

    public function testTheUnknownPageIsZero(): void
    {
        self::assertSame([0 => 1], WordBag::fromTexts([0 => 'Rat'])->pagesOf('Rat'));
    }
}
