<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\TextBesideText;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which pages have text on both sides of a gutter, on small made up pages at the limits of the test.
 */
final class TextBesideTextTest extends TestCase
{
    public function testThreeRowsOfWordsOnEachSideOfAGutterAreTextBesideText(): void
    {
        self::assertTrue(TextBesideText::isOn($this->pageOfRows(3, 'zwei Worte', 180.0)));
    }

    public function testTwoRowsAreNot(): void
    {
        self::assertFalse(TextBesideText::isOn($this->pageOfRows(2, 'zwei Worte', 180.0)));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideTextsThatAreNoRunningText(): array
    {
        return ['a number' => ['1’250’000'], 'a single label' => ['Gesamt']];
    }

    #[DataProvider('provideTextsThatAreNoRunningText')]
    public function testARowWithoutTwoWordsOnASideDoesNotCount(string $text): void
    {
        self::assertFalse(TextBesideText::isOn($this->pageOfRows(6, $text, 180.0)));
    }

    public function testSidesNarrowerThanAColumnOfParagraphsAreNot(): void
    {
        self::assertFalse(TextBesideText::isOn($this->pageOfRows(6, 'zwei Worte', 120.0)));
    }

    /**
     * Rows with the same text at the left and at the right of a gutter, both sides of the given width.
     */
    private function pageOfRows(int $rows, string $text, float $width): PageFragments
    {
        $fragments = [];

        for ($row = 0; $row < $rows; ++$row) {
            foreach ([100.0, 100.0 + $width + 20.0] as $left) {
                $fragments[] = new TextFragment($text, false, false, 120.0 + 17.0 * $row, $left, $left + $width, 15.0, 11.0, false, false);
            }
        }

        return new PageFragments(600.0, 892.0, $fragments);
    }
}
