<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\MeasuredRows;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class MeasuredRowsTest extends TestCase
{
    public function testAHeadlineCrossingTheGutterOfASpreadDoesNotMoveTheRightPageIntoTheLeftHalf(): void
    {
        $fragments = [$this->fragment('Headline across', 20, 100, 700)];

        for ($line = 0; $line < 20; ++$line) {
            $fragments[] = $this->fragment("Left text line {$line}", 50 + $line * 15, 50, 450);
            $fragments[] = $this->fragment("R{$line}", 50 + $line * 15, 550, 600);
        }

        $pages = [$this->portraitPage(), $this->portraitPage(), new PageFragments(1000.0, 700.0, $fragments)];

        $rows = MeasuredRows::of($pages[2], new ColumnAnalysis()->analyse($pages)[2]);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertSame(['Headline across', 'Left text line 0', 'Left text line 1'], array_slice($texts, 0, 3));
        self::assertSame(21, array_search('R0', $texts, true), 'the right page follows the whole left page');
        self::assertCount(41, $texts);
    }

    public function testATallHeadingDirectlyAboveAColumnBandDoesNotTakeTheFirstRowOfTheBand(): void
    {
        $pages = [$this->pageWithBand(true), $this->pageWithBand(false), $this->pageWithBand(false)];

        $rows = MeasuredRows::of($pages[0], new ColumnAnalysis()->analyse($pages)[0]);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertSame('Big heading', $texts[0]);
        self::assertSame('left column running text words 0', $texts[1]);
        self::assertSame('left column running text words 24', $texts[25]);
        self::assertSame('right column running text more 0', $texts[26]);
    }

    private function pageWithBand(bool $withHeading): PageFragments
    {
        $fragments = $withHeading ? [$this->fragment('Big heading', 100, 50, 400, 40, 30.0)] : [];

        for ($line = 0; $line < 25; ++$line) {
            $fragments[] = $this->fragment("left column running text words {$line}", 128 + $line * 15, 50, 280);
            $fragments[] = $this->fragment("right column running text more {$line}", 128 + $line * 15, 310, 540);
        }

        return new PageFragments(600.0, 900.0, $fragments);
    }

    private function portraitPage(): PageFragments
    {
        return new PageFragments(500.0, 700.0, [$this->fragment('x', 50, 50, 450)]);
    }

    private function fragment(string $text, int $top, int $left, int $right, int $height = 12, float $fontSize = 10.0): TextFragment
    {
        return new TextFragment($text, false, false, (float) $top, (float) $left, (float) $right, (float) $height, $fontSize, false);
    }
}
