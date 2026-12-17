<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\AmountPages;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which pages have enough amounts to have their rules read, at the limit of the count. The texts are those of the
 * Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft (page 406).
 */
final class AmountPagesTest extends TestCase
{
    public function testTenAmountsAreAPageOfAmounts(): void
    {
        self::assertTrue(AmountPages::isOn($this->pageOf(array_fill(0, 10, '0.194'))));
    }

    public function testNineAmountsAreNot(): void
    {
        self::assertFalse(AmountPages::isOn($this->pageOf(array_fill(0, 9, '0.194'))));
    }

    public function testEachAmountOfAJoinedTextCounts(): void
    {
        self::assertTrue(AmountPages::isOn($this->pageOf(array_fill(0, 5, '0.194 0.168'))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideValueTexts(): iterable
    {
        yield 'negative amount' => ['-6.301'];
        yield 'amount with a thousands separator' => ['15\'873.139'];
        yield 'percentage' => ['45%'];
    }

    #[DataProvider('provideValueTexts')]
    public function testCountsSignedGroupedAndPercentValues(string $text): void
    {
        self::assertTrue(AmountPages::isOn($this->pageOf(array_fill(0, 10, $text))));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideTextsThatAreNoValues(): iterable
    {
        yield 'words' => ['Besondere Kantonale Behörde'];
        yield 'number of a business' => ['2016-166'];
        yield 'footnote marker alone' => [FootnoteMarker::encode(1)];
    }

    #[DataProvider('provideTextsThatAreNoValues')]
    public function testCountsNoTextWithoutAValue(string $text): void
    {
        self::assertFalse(AmountPages::isOn($this->pageOf(array_fill(0, 10, $text))));
    }

    /**
     * @param list<string> $texts one fragment each, one below the other
     */
    private function pageOf(array $texts): PageFragments
    {
        $fragments = [];

        foreach ($texts as $index => $text) {
            $top = 100.0 + 20.0 * $index;
            $fragments[] = new TextFragment($text, false, false, $top, 100.0, 140.0, 14.0, 11.0, false);
        }

        return new PageFragments(1262.0, 892.0, $fragments);
    }
}
