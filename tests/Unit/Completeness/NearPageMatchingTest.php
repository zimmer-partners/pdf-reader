<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\NearPageMatching;
use PHPUnit\Framework\TestCase;

final class NearPageMatchingTest extends TestCase
{
    public function testMatchesOnTheOwnPageFirst(): void
    {
        self::assertSame(['found' => 2, 'missing' => [], 'open' => [1 => 1]], NearPageMatching::match([1 => 1, 2 => 1], [1 => 2, 2 => 1]));
    }

    public function testMatchesOnANeighbour(): void
    {
        self::assertSame(['found' => 1, 'missing' => [], 'open' => []], NearPageMatching::match([3 => 1], [2 => 1]));
    }

    public function testDoesNotMatchTwoPagesAway(): void
    {
        self::assertSame(['found' => 0, 'missing' => [1 => 1], 'open' => [3 => 1]], NearPageMatching::match([1 => 1], [3 => 1]));
    }

    public function testMovesTheWordOfANeighbourToThePageBeyondIt(): void
    {
        // Page 2 holds its own word, page 3 needs one: page 2 takes the one open on page 1, page 3 the one of page 2.
        self::assertSame(['found' => 2, 'missing' => [], 'open' => []], NearPageMatching::match([2 => 1, 3 => 1], [1 => 1, 2 => 1]));
    }

    public function testTakesTheRightNeighbourWhenTheOtherOneIsNeededElsewhere(): void
    {
        // The "adéquat" of a long document: page 94 needs 2 (one on 94), page 96 needs 2 (one on 96, one on 95); page
        // 94 must take the one that page 93 frees by taking page 92's, not the one on 95.
        $matching = NearPageMatching::match([93 => 6, 94 => 2, 96 => 2], [92 => 1, 93 => 6, 94 => 1, 95 => 1, 96 => 1]);

        self::assertSame(['found' => 10, 'missing' => [], 'open' => []], $matching);
    }

    public function testShiftsTheWordsOfARunOfPagesWhenThatMatchesMore(): void
    {
        // Page 4 needs one more, the only open one is on page 1: each of pages 2 to 4 takes the one of the page before.
        self::assertSame(['found' => 4, 'missing' => [], 'open' => []], NearPageMatching::match([2 => 1, 3 => 1, 4 => 2], [1 => 1, 2 => 1, 3 => 1, 4 => 1]));
    }

    public function testAShortageWithoutAnOpenWordStaysOnItsPage(): void
    {
        // Page 3 holds one word fewer (glued to its neighbour): no other page takes the shortage.
        self::assertSame(['found' => 4, 'missing' => [3 => 1], 'open' => []], NearPageMatching::match([2 => 1, 3 => 2, 4 => 1, 5 => 1], [2 => 1, 3 => 1, 4 => 1, 5 => 1]));
    }

    public function testPagesThatAreNoNeighboursExchangeNothing(): void
    {
        self::assertSame(['found' => 2, 'missing' => [5 => 1], 'open' => [1 => 1]], NearPageMatching::match([1 => 1, 5 => 2], [1 => 2, 5 => 1]));
    }
}
