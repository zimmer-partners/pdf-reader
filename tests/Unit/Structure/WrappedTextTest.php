<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\WrappedText;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testSingleWordsUnderEachOtherInAColumnAreRows(): void
    {
        self::assertFalse($this->isWrapped('arxiv-resnet', 12, 1, 1));
    }

    public function testBreaksWithoutRoomInAnyCellStandInWrappedText(): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', 131, 0, 7));
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function provideParagraphsWithAnIndentedFirstLine(): iterable
    {
        yield 'p46, "(2) Ab dem 1. ..."' => [46, 14];
        yield 'p131, "nuar 2021 in Kraft." beside "ten am 1. Januar ..."' => [131, 6];
        yield 'p131, 1 July 2021' => [131, 8];
        yield 'p131, January 2024' => [131, 12];
    }

    /**
     * The first line is indented: shorter than the others, but it ends where they end.
     */
    #[DataProvider('provideParagraphsWithAnIndentedFirstLine')]
    public function testAnIndentIsNoRoomForTheNextWord(int $page, int $drawnRow): void
    {
        self::assertTrue($this->isWrapped('bt-drs-19-25160', $page, 0, $drawnRow));
    }

    /**
     * Numbers that end at the same place, the longest one under the others.
     */
    public function testLinesThatEndTogetherHaveTheirRoomOnTheLeft(): void
    {
        self::assertFalse($this->isWrapped('thinkpython', 224, 0, 1));
    }

    public function testCentredLinesHaveRoomOnBothSides(): void
    {
        self::assertFalse($this->isWrapped('arxiv-resnet', 8, 0, 2));
    }

    /**
     * Two short titles, then a paragraph: as many breaks with room as without are not enough.
     */
    public function testTitlesAboveAParagraphAreNoRows(): void
    {
        self::assertTrue($this->isWrapped('gr-23.5237.03-synopse', 14, 1, 1));
    }

    private function isWrapped(string $document, int $page, int $grid, int $drawnRow): bool
    {
        $linesByRow = DrawnPageFixture::linesByDrawnRow($document, $page, $grid);

        return WrappedText::isWrapped($linesByRow[$drawnRow], WrappedText::measureColumns($linesByRow));
    }
}
