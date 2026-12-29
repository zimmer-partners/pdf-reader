<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LinePitches;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class LinePitchesTest extends TestCase
{
    public function testTheBlankLinesDoNotCountForThePitch(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 200.0),
            LayoutBuilder::line('b', 219.0),
            LayoutBuilder::line('c', 238.0),
            LayoutBuilder::line('d', 276.0), // a blank line before
            LayoutBuilder::line('e', 295.0),
        ])]));

        self::assertSame(19.0, LinePitches::of($draft)->pitchFor($draft->items[4]));
    }

    public function testTheRestOfATableLineTellsNoPitch(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a cell', 200.0),
            LayoutBuilder::line('the cell beside it', 212.0),
            LayoutBuilder::line('its second line', 224.0),
            LayoutBuilder::line('c', 243.0),
            LayoutBuilder::line('d', 262.0),
        ])]));
        $rests = array_map(static fn(FlowItem $item): FlowItem => $item->asRestOfATableLine($item->line ?? throw new \LogicException()), array_slice($draft->items, 0, 3));

        self::assertSame(12.0, LinePitches::of($draft)->pitchFor($draft->items[4]));
        self::assertSame(19.0, LinePitches::of($draft->withItems([...$rests, ...array_slice($draft->items, 3)]))->pitchFor($draft->items[4]));
    }

    public function testFootnoteLinesCountLikeTheLinesOfTheDraftAtTheirPlaceInTheFlow(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 200.0, size: 9.0, height: 12.0),
            LayoutBuilder::line('b', 223.0, size: 9.0, height: 12.0),
        ])]));
        $notes = array_map(
            static fn(float $top): FlowItem => FlowItem::ofLine(LayoutBuilder::line('n', $top, size: 9.0, height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT),
            [1115.0, 1126.0, 1137.0],
        );

        self::assertSame(23.0, LinePitches::of($draft)->pitchFor($draft->items[1]));
        self::assertSame(11.0, LinePitches::of($draft, [], $notes)->pitchFor($draft->items[1]));
    }

    public function testAFootnoteLineBetweenTwoLinesOfTheDraftIsMeasuredBetweenThem(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 200.0, size: 9.0, height: 12.0),
            LayoutBuilder::line('b', 222.0, size: 9.0, height: 12.0),
        ])]));
        $note = FlowItem::ofLine(LayoutBuilder::line('n', 211.0, size: 9.0, height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT);

        // Appended after the draft the note would only be 11 above its last line and give no distance: the pitch stays 22.
        self::assertSame(11.0, LinePitches::of($draft, [], [$note])->pitchFor($draft->items[1]));
    }

    public function testABlockItemOnThePageOfTheNotesKeepsThemAwayFromTheLinesBeforeAndAfterIt(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofLine(LayoutBuilder::line('a', 200.0, size: 9.0, height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofBlock(TextBlock::paragraph('Ein Block'), 0),
            FlowItem::ofLine(LayoutBuilder::line('b', 222.0, size: 9.0, height: 12.0), 1, LayoutBuilder::PAGE_HEIGHT),
        ], []);
        $notes = array_map(
            static fn(float $top): FlowItem => FlowItem::ofLine(LayoutBuilder::line('n', $top, size: 9.0, height: 12.0), 0, LayoutBuilder::PAGE_HEIGHT),
            [211.0, 240.0],
        );
        $pitches = LinePitches::of($draft, [], $notes);

        // The block ends the run of line "a", the notes follow it as one run (29 apart) and are not measured against the line of the next page.
        self::assertSame(29.0, $pitches->pitchFor($notes[1]));
        self::assertEqualsWithDelta(12.0 * 1.27, $pitches->pitchFor($draft->items[2]), 0.001);
    }

    public function testEveryFontSizeHasItsOwnPitch(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 200.0),
            LayoutBuilder::line('b', 219.0),
            LayoutBuilder::line('klein a', 1100.0, size: 8.0, height: 10.0),
            LayoutBuilder::line('klein b', 1112.0, size: 8.0, height: 10.0),
        ])]));
        $pitches = LinePitches::of($draft);

        self::assertSame(19.0, $pitches->pitchFor($draft->items[1]));
        self::assertSame(12.0, $pitches->pitchFor($draft->items[3]));
    }

    public function testALineWithoutNeighboursGetsAMultipleOfItsHeight(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('allein', 200.0, height: 10.0)])]));

        self::assertEqualsWithDelta(12.7, LinePitches::of($draft)->pitchFor($draft->items[0]), 0.001);
    }

    public function testADistanceClearlyOverThePitchIsMoreThanALineApart(): void
    {
        // 26.5406.01: the lines are 15 to 16 apart, the paragraphs 20. Less than a blank line, but clearly more than a line.
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 194.0, height: 13.0),
            LayoutBuilder::line('b', 209.0, height: 13.0),
            LayoutBuilder::line('c', 225.0, height: 13.0),
            LayoutBuilder::line('d', 240.0, height: 13.0),
            LayoutBuilder::line('e', 260.0, height: 13.0),
        ])]));
        $pitches = LinePitches::of($draft);

        self::assertFalse($pitches->isMoreThanALineApart($draft->items[1], $draft->items[2]));
        self::assertTrue($pitches->isMoreThanALineApart($draft->items[3], $draft->items[4]));
    }

    public function testABlankLineIsMoreThanOneAndAThirdPitchesBetweenTheTops(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 200.0),
            LayoutBuilder::line('b', 219.0),
            LayoutBuilder::line('c', 238.0),
            LayoutBuilder::line('d', 257.0),
            LayoutBuilder::line('e', 276.0), // five lines a pitch of 19 apart
            LayoutBuilder::line('f', 302.0), // 26 below e: 1.37 pitches, a paragraph gap but no blank line
            LayoutBuilder::line('g', 329.0), // 27 below f: 1.42 pitches
            LayoutBuilder::line('h', 367.0), // 38 below g: two pitches
        ])]));
        $pitches = LinePitches::of($draft);

        self::assertSame(19.0, $pitches->pitchFor($draft->items[5]));
        self::assertFalse($pitches->isABlankLineApart($draft->items[0], $draft->items[1]));
        self::assertFalse($pitches->isABlankLineApart($draft->items[4], $draft->items[5]));
        self::assertTrue($pitches->isABlankLineApart($draft->items[5], $draft->items[6]));
        self::assertTrue($pitches->isABlankLineApart($draft->items[6], $draft->items[7]));
    }

    public function testAHigherLineIsNotFurtherApart(): void
    {
        // A dash from another font makes its line 3 higher: the top stands earlier, the line below seems further away.
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('a', 838.0),
            LayoutBuilder::line('b', 857.0),
            LayoutBuilder::line('c', 876.0),
            LayoutBuilder::line('d – e', 892.0, height: 18.0),
            LayoutBuilder::line('f', 914.0),
        ])]));
        $pitches = LinePitches::of($draft);

        self::assertFalse($pitches->isMoreThanALineApart($draft->items[2], $draft->items[3]));
        self::assertFalse($pitches->isMoreThanALineApart($draft->items[3], $draft->items[4]));
    }
}
