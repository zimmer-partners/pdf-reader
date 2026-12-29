<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\WrappedText;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\TestCase;

/**
 * Cells with as many lines side by side on real pages (tests/fixtures/SOURCES.md): rows or wrapped text.
 */
final class WrappedTextTest extends TestCase
{
    public function testABreakWithRoomInOneColumnOnlyStandsBetweenRows(): void
    {
        self::assertFalse($this->isWrapped('thinkpython', 225, 0, 1));
    }

    public function testSingleWordsUnderEachOtherInSeveralColumnsAreRows(): void
    {
        self::assertFalse($this->isWrapped('arxiv-resnet', 12, 1, 1));
    }

    public function testBreaksWithoutRoomInAnyCellStandInWrappedText(): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', 131, 0, 7));
    }

    /**
     * The same paragraph in both cells, indented under a number: every line has room up to the longest line of its column.
     */
    public function testBreaksWithRoomInEveryCellTellNothing(): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', 88, 0, 1));
    }

    /**
     * "Code / postal / (sans / Cedex)" beside titles of several words in as many lines.
     */
    public function testSingleWordsInOneColumnAreNoRows(): void
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow('jorf-20230930-p000', 141, 5);
        $titles = array_filter($linesByRow[0], static fn(array $lines): bool => count($lines) === 4);

        self::assertContains('postal', array_merge(...array_map(static fn(array $lines): array => array_column($lines, 'text'), $titles)));
        self::assertTrue(WrappedText::fills($titles, WrappedText::measureLongestLines($linesByRow)));
    }

    private function isWrapped(string $document, int $page, int $grid, int $drawnRow): bool
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow($document, $page, $grid);

        return WrappedText::fills($linesByRow[$drawnRow], WrappedText::measureLongestLines($linesByRow));
    }
}
