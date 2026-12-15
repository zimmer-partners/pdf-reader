<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\TableLine;
use PHPUnit\Framework\TestCase;

final class TableLineTest extends TestCase
{
    public function testAGapOfAtLeastTwelvePixelsAndOnePointTwoLineHeightsSeparatesTwoSegments(): void
    {
        // Line height 15: the column gap is max(12, 18) = 18.
        $line = LayoutBuilder::lineWithRuns([['Hardware', 207.0, 270.0], ['Ersatz', 274.0, 320.0], ['220’000', 763.0, 815.0]], 532.0);

        $segments = TableLine::segmentsOf($line);

        self::assertEquals([
            new LayoutRun('Hardware Ersatz', 207.0, 320.0),
            new LayoutRun('220’000', 763.0, 815.0),
        ], $segments);
    }

    public function testAGapJustBelowTheColumnGapKeepsOneSegment(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Auftragsvergabe', 102.0, 200.0], ['und', 217.9, 240.0]], 1019.0);

        self::assertCount(1, TableLine::segmentsOf($line));
        self::assertFalse(TableLine::isTabular($line));
    }

    public function testTwoNumbersInNarrowColumnsAreTwoSegments(): void
    {
        $line = LayoutBuilder::lineWithRuns([['25.4', 100.0, 122.0], ['23.6', 128.0, 150.0]], 50.0, height: 16.0);

        self::assertEquals([new LayoutRun('25.4', 100.0, 122.0), new LayoutRun('23.6', 128.0, 150.0)], TableLine::segmentsOf($line));
    }

    public function testTheDashOfAnEmptyCellAndTheNumberBesideItAreTwoSegments(): void
    {
        // Geschäftsbericht of the BVB, page 22: "—" in the column of the assets under construction, the total beside it.
        $line = LayoutBuilder::lineWithRuns([['—', 699.0, 706.0], ['–813 554 977', 717.0, 798.0], ['—', 810.0, 823.0]], 50.0, height: 15.0);

        self::assertCount(3, TableLine::segmentsOf($line));
    }

    public function testTwoNumbersDrawnOverEachOtherAreTwoSegments(): void
    {
        // Budget of Zurich, page 11: a hidden layer puts another amount over the one of the row.
        $line = LayoutBuilder::lineWithRuns([['–1 824 668 782', 730.0, 845.0], ['971 677 030', 750.0, 845.0]], 207.0, height: 16.0);

        self::assertCount(2, TableLine::segmentsOf($line));
    }

    public function testAWordAndANumberWithANarrowGapStayOneSegment(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Kapitel', 100.0, 122.0], ['4', 128.0, 150.0]], 50.0, height: 16.0);

        self::assertCount(1, TableLine::segmentsOf($line));
    }

    public function testTwoNumbersThatAlmostTouchStayOneSegment(): void
    {
        $line = LayoutBuilder::lineWithRuns([['20', 100.0, 116.0], ['300', 119.0, 143.0]], 50.0, height: 16.0);

        self::assertCount(1, TableLine::segmentsOf($line));
    }

    public function testASegmentIsBoldOrItalicOnlyWhenAllItsRunsAre(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Total', 99.0, 140.0, true], ['Kosten', 144.0, 200.0, false, true]], 300.0);

        $segment = TableLine::segmentsOf($line)[0];

        self::assertFalse($segment->bold);
        self::assertFalse($segment->italic);
    }

    public function testALineWithAColumnGapIsTabular(): void
    {
        self::assertTrue(TableLine::isTabular(LayoutBuilder::lineWithRuns([['11. Juni 1979', 106.0, 210.0], ['Versuchsweise Einführung', 243.0, 778.0]], 191.0)));
    }

    public function testALineThatStartsWithAListMarkerIsNeverTabular(): void
    {
        // 24.5111.02, page 1: the number at the left edge, the question at a tab stop.
        $line = LayoutBuilder::lineWithRuns([['1.', 136.0, 153.0], ['Auf welcher Grundlage basiert die Ausserbetriebnahme?', 168.0, 717.0]], 695.0);

        self::assertFalse(TableLine::isTabular($line));
    }

    public function testARowWithALoneOInItsFirstCellAndSeveralMoreCellsIsTabular(): void
    {
        // A column of "o" marks in a table (a legend, a check list) next to the label and a figure: three cells.
        $row = LayoutBuilder::lineWithRuns([['o', 102.0, 113.0], ['Erdbebenübungen für Schulen', 150.0, 420.0], ['120’000', 700.0, 780.0]], 300.0);

        self::assertTrue(TableLine::isTabular($row));
    }

    public function testALineWithALoneOAndOneTextAtATabStopIsABulletAndNeverTabular(): void
    {
        // 26.5406.01: the second bullet of Word, "o" at 106 and the text at 159.
        $line = LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['h) die Informatikkommission (IK).', 159.0, 360.0]], 940.0);

        self::assertFalse(TableLine::isTabular($line));
    }

    public function testALineThatStartsWithALetterAndADotIsNeverTabular(): void
    {
        // 26.5439.01: "a." at x 149, the question at x 181.
        $line = LayoutBuilder::lineWithRuns([['a.', 149.0, 164.0], ['Wie hoch ist das Nettowachstum der Baumanzahl? (Bitte aufschlüsseln nach Quartieren)', 181.0, 716.0]], 337.0);

        self::assertFalse(TableLine::isTabular($line));
    }

    public function testALineWithoutRunsIsOneSegment(): void
    {
        $line = LayoutBuilder::line('Ein normaler Satz.', 200.0);

        self::assertEquals([new LayoutRun('Ein normaler Satz.', 94.0, 694.0)], TableLine::segmentsOf($line));
        self::assertFalse(TableLine::isTabular($line));
    }

    public function testARowLineWithTwoSegmentsIsATabularRowAndAContinuationIsNot(): void
    {
        $tabular = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Phasen', 102.0, 154.0], ['von', 484.0, 512.0]], 991.0), 0, 1262.0);
        $single = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['59 von damals 111 LSA', 243.0, 423.0]], 210.0), 0, 1262.0);

        self::assertTrue(TableLine::row(3, $tabular)->isTabularRow());
        self::assertSame(3, TableLine::row(3, $tabular)->position);
        self::assertFalse(TableLine::row(4, $single)->isTabularRow());
        self::assertTrue(TableLine::continuation(4, $single)->isContinuation);
    }

    public function testSegmentsKeepTheStyleOfTheirPartsWhenRunsAreMerged(): void
    {
        $line = LayoutBuilder::lineWithRuns([
            ['Das', 100.0, 130.0, true],
            ['neue Intranet', 134.0, 220.0, false, false, false, [new EmphasisPart('neue ', false), new EmphasisPart('Intranet', true)]],
        ], 300.0);

        $segment = TableLine::segmentsOf($line)[0];

        self::assertSame('Das neue Intranet', $segment->text);
        self::assertEquals([new EmphasisPart('Das', true), new EmphasisPart(' neue ', false), new EmphasisPart('Intranet', true)], $segment->parts);
    }

    public function testMergedRunsOfOneStyleHaveNoParts(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Das', 100.0, 130.0, true], ['neue', 134.0, 170.0, true]], 300.0);

        self::assertSame([], TableLine::segmentsOf($line)[0]->parts);
    }
}
