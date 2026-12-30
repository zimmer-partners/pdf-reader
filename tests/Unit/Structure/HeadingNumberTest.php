<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\HeadingNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HeadingNumberTest extends TestCase
{
    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function providePairsOfNumbers(): iterable
    {
        yield 'the first section of a chapter' => ['2', '2.1', true];
        yield 'the next section' => ['2.1', '2.2', true];
        yield 'numbers, not letters' => ['2.9', '2.10', true];
        yield 'the next chapter after a sub-section' => ['2.3.4', '3', true];
        yield 'the next section after a sub-section' => ['2.3.4', '2.4', true];
        yield 'the same number' => ['2.1', '2.1', false];
        yield 'a number left out' => ['2.1', '2.3', false];
        yield 'the second section right after the chapter' => ['2', '2.2', false];
        yield 'a level left out' => ['2', '2.1.1', false];
        yield 'the section before' => ['2.2', '2.1', false];
        yield 'the section of another chapter' => ['1.1', '2.2', false];
        yield 'the first section of another chapter' => ['1', '2.1', false];
    }

    #[DataProvider('providePairsOfNumbers')]
    public function testTheNextNumberInAnOutline(string $number, string $next, bool $isNext): void
    {
        self::assertSame($isNext, HeadingNumber::parse($number . ' Titel')?->isFollowedBy(HeadingNumber::parse($next . ' Titel') ?? self::fail('no number')));
    }
}
