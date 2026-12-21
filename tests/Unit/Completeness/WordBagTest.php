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

    public function testAMergedBagHoldsTheWordsAndPagesOfBoth(): void
    {
        $merged = WordBag::fromPages([1 => ['a', 'b']])->mergedWith(WordBag::fromPages([1 => ['a'], 2 => ['a', 'c']]));

        self::assertSame(5, $merged->total());
        self::assertSame(3, $merged->countOf('a'));
        self::assertSame([1 => 2, 2 => 1], $merged->pagesOf('a'));
        self::assertSame([2 => 1], $merged->pagesOf('c'));
    }

    public function testMergingWithAnEmptyBagKeepsTheBag(): void
    {
        $bag = WordBag::fromPages([1 => ['a', '2024']]);

        $merged = $bag->mergedWith(WordBag::fromPages([]));

        self::assertSame($bag->counts(), $merged->counts());
        self::assertSame([1 => 1], $merged->pagesOf('2024'));
    }

    public function testABagIsBuiltFromCountsByPage(): void
    {
        $bag = WordBag::fromCountsByPage([2 => ['a' => 2, 2024 => 1], 1 => ['a' => 1, 'b' => 0]]);

        self::assertSame(4, $bag->total());
        self::assertSame([1 => 1, 2 => 2], $bag->pagesOf('a'));
        self::assertSame(1, $bag->countOf('2024'));
        self::assertSame(0, $bag->countOf('b'));
    }

    public function testABagHoldsTheWordsOfItsLongBlocksByTheirStartAndLastPage(): void
    {
        $bag = WordBag::fromTexts([3 => 'Lang Text'])->withWordsOfLongBlocks([3 => [6 => ['Lang' => 1, 'Text' => 1]]]);

        self::assertSame([3 => [6 => ['Lang' => 1, 'Text' => 1]]], $bag->wordsOfLongBlocks());
        self::assertSame([], WordBag::fromTexts([3 => 'Lang'])->wordsOfLongBlocks());
    }

    public function testAMergedBagKeepsTheWordsOfTheLongBlocksOfBoth(): void
    {
        $bag = WordBag::fromTexts([3 => 'Lang 2024'])->withWordsOfLongBlocks([3 => [6 => ['Lang' => 1, 2024 => 1]]]);
        $other = WordBag::fromTexts([3 => 'Lang'])->withWordsOfLongBlocks([3 => [6 => ['Lang' => 1], 5 => ['Lang' => 1]]]);

        self::assertSame([3 => [6 => ['Lang' => 2, 2024 => 1], 5 => ['Lang' => 1]]], $bag->mergedWith($other)->wordsOfLongBlocks());
        self::assertSame([3 => [6 => ['Lang' => 1, 2024 => 1]]], $bag->mergedWith(WordBag::fromPages([1 => ['a']]))->wordsOfLongBlocks());
    }
}
