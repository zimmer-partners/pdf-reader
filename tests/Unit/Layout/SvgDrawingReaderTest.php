<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\DrawingBox;
use PdfReader\Layout\PageDrawing;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PaintedShape;
use PdfReader\Layout\PaintedShapeKind;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Recorded pages (pdftocairo 26.10, glyphs stripped by bin/record-svg-fixture.php) and small synthetic SVGs in the shape
 * pdftocairo writes. SVG units are points, the regions are pdftohtml pixels (× 1.5).
 */
final class SvgDrawingReaderTest extends TestCase
{
    private const PAGE_WIDTH_PIXELS = 595.2 * 1.5;
    private const PAGE_HEIGHT_PIXELS = 841.92 * 1.5;

    public function testFindsTheOrganigramOfTheRatschlagAsOneGraphic(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('ratschlag-25.0711.01-page-11.svg'), 10);

        self::assertCount(1, $regions);
        self::assertSame(10, $regions[0]->pageIndex);
        self::assertEqualsWithDelta(445.0, $regions[0]->top, 2.0, 'from the box of the Lenkungsausschuss');
        self::assertEqualsWithDelta(804.0, $regions[0]->bottom, 2.0, 'to the boxes of the Szenografie');
        self::assertEqualsWithDelta(165.0, $regions[0]->left, 2.0);
        self::assertEqualsWithDelta(682.0, $regions[0]->right, 2.0);
        self::assertSame(20, $regions[0]->pathCount, 'the boxes without the white backgrounds, rules and connectors');
        self::assertEqualsWithDelta(self::PAGE_HEIGHT_PIXELS, $regions[0]->pageHeight, 0.01);
    }

    public function testTheRulesOfTheCostTableAreNoGraphic(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->fixture('ratschlag-25.0711.01-page-12.svg'), 11));
    }

    public function testTheBordersOfTheChronologyAreNoGraphic(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->fixture('anfrage-24.5111.02-page-2.svg'), 1));
    }

    public function testTheColumnRuleAndHairlinesOfAPlanningReportJoinNoIcons(): void
    {
        // Page 52 of a planning report: a hairline column rule (1 x 582 pt) and 250 pt hairlines between six icons of
        // 43 pt used to chain everything into one region over the whole right column.
        self::assertSame([], (new SvgDrawingReader())->read($this->fixture('planning-report-page-52-column-rule.svg'), 51));
    }

    public function testAnImageIsARasterRegionOfItsOwn(): void
    {
        // 25.1827.01, page 28: the plan with its labels is a raster image of 505 x 294 pixels drawn at half size.
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 304.0, 462.0, 0.5),
            $this->imageDefinition('source-7', 505, 294),
        ), 27);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame(1, $regions[0]->pathCount);
        self::assertEqualsWithDelta(462.0 * 1.5, $regions[0]->top, 0.01);
        self::assertEqualsWithDelta(304.0 * 1.5, $regions[0]->left, 0.01);
        self::assertEqualsWithDelta((462.0 + 147.0) * 1.5, $regions[0]->bottom, 0.01);
        self::assertEqualsWithDelta((304.0 + 252.5) * 1.5, $regions[0]->right, 0.01);
    }

    public function testAClippedGroupThePagePlacesWithUseIsARasterRegionToo(): void
    {
        // 25.1827.01, page 28: the plan on the left is a transparency group of 257 x 292 pt cut to its frame.
        $defs = '<clipPath id="clip-2"><rect x="0" y="0" width="257" height="292"/></clipPath>'
            . '<g id="source-25" clip-path="url(#clip-2)">' . $this->box(0, 0, 100, 100) . '</g>';

        $regions = (new SvgDrawingReader())->read($this->svg('<g mask="url(#mask-1)"><use xlink:href="#source-25" transform="matrix(1, 0, 0, 1, 35, 462)"/></g>', $defs), 27);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertEqualsWithDelta(462.0 * 1.5, $regions[0]->top, 0.01);
        self::assertEqualsWithDelta(35.0 * 1.5, $regions[0]->left, 0.01);
        self::assertEqualsWithDelta((462.0 + 292.0) * 1.5, $regions[0]->bottom, 0.01);
        self::assertEqualsWithDelta((35.0 + 257.0) * 1.5, $regions[0]->right, 0.01);
    }

    public function testAnImageInsideAMaskedGroupIsFoundToo(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            '<g mask="url(#mask-0)">' . $this->imageUse('source-7', 100.0, 100.0, 0.5) . '</g>',
            $this->imageDefinition('source-7', 400, 300),
        ), 0);

        self::assertCount(1, $regions);
    }

    public function testASmallImageIsNoRegion(): void
    {
        // An icon of 40 x 40 pt.
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100.0, 100.0, 0.2),
            $this->imageDefinition('source-7', 200, 200),
        ), 0));
    }

    public function testAnImageThatCoversThePageIsABackgroundAndNoRegion(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 0.0, 0.0, 1.0),
            $this->imageDefinition('source-7', 596, 842),
        ), 0));
    }

    public function testAReferenceThatIsNoImageIsIgnored(): void
    {
        // The glyphs of the text are referenced with <use> too.
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            '<use xlink:href="#glyph-0-0" x="35.9" y="803.8"/>',
            '<g id="glyph-0-0"><path d="M 0 0 L 100 0 L 100 100 Z"/></g>',
        ), 0));
    }

    public function testImagesAndDrawnShapesTogetherAreNoRasterRegion(): void
    {
        $outlinedBoxes = implode('', array_map(
            fn(int $left): string => '<path fill="none" stroke-width="1" stroke="rgb(0%, 0%, 0%)" d="' . $this->rectangleData($left, 252, 30, 30) . '"/>',
            [100, 135, 170, 205],
        ));

        $regions = $this->readImageWith($outlinedBoxes);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->rasterOnly);
        self::assertSame(5, $regions[0]->pathCount);
    }

    public function testFourBoxesCloseTogetherAreAGraphic(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->box(100, 100, 40, 40) . $this->box(144, 100, 40, 40) . $this->box(100, 144, 40, 40) . $this->box(144, 144, 40, 40),
        ), 2);

        self::assertEquals([new VectorRegion(2, 150.0, 150.0, 276.0, 276.0, 4, self::PAGE_HEIGHT_PIXELS)], $this->withoutBackgroundBoxes($regions));
    }

    public function testThreeBoxesAreNoGraphic(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            $this->box(100, 100, 60, 80) . $this->box(164, 100, 60, 80) . $this->box(228, 100, 60, 80),
        ), 0));
    }

    public function testAGroupSmallerThanAnInchIsNoGraphic(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            $this->box(100, 100, 30, 30) . $this->box(134, 100, 30, 30) . $this->box(100, 134, 30, 30) . $this->box(134, 134, 30, 30),
        ), 0), '64 pt wide and high');
    }

    public function testBoxesFurtherApartThanSixPointsFormGroupsOfTheirOwn(): void
    {
        $upper = $this->box(100, 100, 40, 40) . $this->box(144, 100, 40, 40) . $this->box(100, 144, 40, 40) . $this->box(144, 144, 40, 40);
        $lower = $this->box(100, 400, 40, 40) . $this->box(144, 400, 40, 40) . $this->box(100, 444, 40, 40) . $this->box(144, 444, 40, 40);

        $regions = (new SvgDrawingReader())->read($this->svg($lower . $upper), 0);

        self::assertCount(2, $regions);
        self::assertEqualsWithDelta(150.0, $regions[0]->top, 0.001, 'from top to bottom');
        self::assertEqualsWithDelta(600.0, $regions[1]->top, 0.001);
    }

    public function testThinFilledRulesAreIgnored(): void
    {
        $grid = '';
        for ($row = 0; $row < 8; ++$row) {
            $grid .= $this->box(60, 100 + $row * 18, 470, 1.44);
        }
        $grid .= $this->box(60, 100, 1.44, 126) . $this->box(300, 100, 1.44, 126) . $this->box(530, 100, 1.44, 126);

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($grid), 0));
    }

    public function testTheBordersOfTableRowsDrawnAsOneFilledPathEachAreNoGraphic(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->svg($this->fourRowBorders()), 0));
    }

    public function testTheBordersOfTableRowsPaintedThroughTheStyleAttributeAreNoGraphicEither(): void
    {
        $rows = $this->fourRowBorders(paint: 'style="fill:rgb(0%,0%,0%);fill-opacity:1;stroke:none;"');

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($rows), 0));
    }

    public function testAPathOfBordersWithOneThickPartStaysAShape(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourRowBorders($this->rectangleData(150, 110, 10, 10))), 0);

        self::assertCount(1, $regions);
        self::assertSame(4, $regions[0]->pathCount);
    }

    public function testThinRectanglesWithAStrokeStayAShape(): void
    {
        $rows = $this->fourRowBorders(paint: 'fill="rgb(0%, 0%, 0%)" fill-opacity="1" stroke="rgb(100%, 100%, 100%)" stroke-width="0.5"');

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($rows), 0));
    }

    public function testThinRectanglesBesideACurvedPartStayAShape(): void
    {
        $rows = $this->fourRowBorders('M 150 110 C 160 110 170 120 170 130 L 150 130 Z M 150 110 ');

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($rows), 0));
    }

    public function testThinRectanglesBesideAPartOfVeryManyPointsStayAShape(): void
    {
        $zigzag = implode(' ', array_map(static fn(int $index): string => 'L ' . ($index % 2 === 0 ? '150 110' : '170 130'), range(1, 1001)));
        $rows = $this->fourRowBorders('M 150 110 ' . $zigzag . ' Z M 150 110 ');

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($rows), 0));
    }

    public function testRectanglesThatAreThinOnlyBeforeTheirTransformStayAShape(): void
    {
        $paint = 'fill="rgb(0%, 0%, 0%)" transform="matrix(6, 0, 0, 6, 0, 0)"';
        $rows = implode('', array_map(fn(int $row): string => $this->rowBorders(10, 10 + 10 * $row, 40, 10, paint: $paint), range(0, 3)));

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($rows), 0), 'borders of 0.48 pt are drawn 2.88 pt thick');
    }

    public function testOneThinRectangleWithAStrayPointStaysAShape(): void
    {
        $paths = '';

        foreach (range(0, 3) as $row) {
            $paths .= '<path fill="rgb(0%, 0%, 0%)" d="' . $this->rectangleData(100, 100 + 40 * $row, 0.48, 40) . 'M 300 140 "/>';
        }

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($paths), 0));
    }

    public function testTheRowBordersOfARealTableAreNoGraphicAndStayRules(): void
    {
        $svg = $this->fixture('gr-26.1326.01-page-11.svg');
        $rules = (new SvgDrawingReader())->readRuledLines($svg);

        self::assertSame([], (new SvgDrawingReader())->read($svg, 10));
        self::assertSame([], $rules->graphics);
        self::assertCount(54, $rules->lines);
    }

    public function testThinStrokedLinesConnectTheBoxesOfAGraphicWithoutCountingAsShapes(): void
    {
        $leftPair = $this->box(100, 100, 50, 40) . $this->box(100, 144, 50, 40);
        $rightPair = $this->box(250, 100, 50, 40) . $this->box(250, 144, 50, 40);
        $connector = '<path fill="none" stroke-width="1.92" stroke="rgb(8.6%, 22%, 38.4%)" d="M 150 115 L 250 115 "/>';

        $regions = (new SvgDrawingReader())->read($this->svg($leftPair . $connector . $rightPair), 0);

        self::assertCount(1, $regions);
        self::assertSame(4, $regions[0]->pathCount);
        self::assertEqualsWithDelta(150.0, $regions[0]->left, 0.001);
        self::assertEqualsWithDelta(450.0, $regions[0]->right, 0.001);
    }

    public function testAColumnRuleNextToIconsIsNoConnectorAndDoesNotStretchTheRegion(): void
    {
        $columnRule = $this->strokedLine(94, 50, 94, 700);

        $regions = (new SvgDrawingReader())->read($this->svg($columnRule . $this->fourBoxes(100, 100)), 0);

        self::assertEquals([new VectorRegion(0, 150.0, 150.0, 276.0, 276.0, 4, self::PAGE_HEIGHT_PIXELS)], $this->withoutBackgroundBoxes($regions));
    }

    public function testALongHairlineDoesNotJoinTheShapesItTouches(): void
    {
        $leftPair = $this->box(100, 100, 50, 40) . $this->box(100, 144, 50, 40);
        $rightPair = $this->box(400, 100, 50, 40) . $this->box(400, 144, 50, 40);

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($leftPair . $this->strokedLine(150, 115, 400, 115) . $rightPair), 0), '250 pt are no connector');
    }

    public function testAConnectorThatTouchesOnlyOneShapeIsIgnored(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 230, 120)), 0);

        self::assertCount(1, $regions);
        self::assertEqualsWithDelta(184 * 1.5, $regions[0]->right, 0.001, 'the stub does not widen the region');
        self::assertSame(4, $regions[0]->pathCount);
    }

    public function testFramesBackgroundsAndFaintShadesAreIgnored(): void
    {
        $frame = $this->box(10, 10, 575, 820);
        $whiteBoxes = str_replace('rgb(20%, 40%, 60%)', 'rgb(100%, 100%, 100%)', $this->fourBoxes(100, 100));
        $cellShadings = str_replace('rgb(20%, 40%, 60%)', 'rgb(94.898987%, 94.898987%, 94.898987%)', $this->fourBoxes(100, 300));
        $faintBoxes = str_replace('fill-opacity="1"', 'fill-opacity="0.100006"', $this->fourBoxes(100, 500));

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($frame . $whiteBoxes . $cellShadings . $faintBoxes), 0));
    }

    public function testWhiteBoxesWithABlackOutlineAreDrawn(): void
    {
        $outlined = str_replace(
            'fill="rgb(20%, 40%, 60%)"',
            'fill="rgb(100%, 100%, 100%)" stroke-width="0.48" stroke="rgb(0%, 0%, 0%)"',
            $this->fourBoxes(100, 100),
        );

        self::assertCount(1, (new SvgDrawingReader())->read($this->svg($outlined), 0));
    }

    public function testTheStrokeWidensTheBox(): void
    {
        $thick = str_replace('fill="rgb(20%, 40%, 60%)"', 'fill="none" stroke-width="4" stroke="rgb(0%, 0%, 0%)"', $this->fourBoxes(100, 100));

        $regions = (new SvgDrawingReader())->read($this->svg($thick), 0);

        self::assertEqualsWithDelta((100 - 2) * 1.5, $regions[0]->left, 0.001);
        self::assertEqualsWithDelta((100 + 84 + 2) * 1.5, $regions[0]->right, 0.001);
    }

    public function testTheControlPointsOfACurveCount(): void
    {
        $curve = '<path fill="rgb(0%, 0%, 0%)" d="M 100 300 C 100 200 200 200 200 300 Z "/>';

        $regions = (new SvgDrawingReader())->read($this->svg($curve . $this->box(100, 304, 100, 40) . $this->box(204, 200, 40, 40) . $this->box(204, 260, 40, 40)), 0);

        self::assertEqualsWithDelta(200.0 * 1.5, $regions[0]->top, 0.001);
    }

    public function testFollowsTheMatrixOfAPathLikeTheFlippedCoordinatesOfPdftocairo(): void
    {
        // y' = -y + 841.92: the boxes from y 600 to 684 in PDF coordinates lie from 157.92 to 241.92 on the page.
        $flipped = '';
        foreach ([[100, 600], [144, 600], [100, 644], [144, 644]] as [$x, $y]) {
            $flipped .= '<path fill="rgb(0%, 0%, 0%)" d="M ' . $x . ' ' . $y . ' L ' . ($x + 40) . ' ' . $y . ' L ' . ($x + 40) . ' ' . ($y + 40) . ' L ' . $x . ' ' . ($y + 40) . ' Z " transform="matrix(1, 0, 0, -1, 0, 841.92)"/>';
        }

        $regions = (new SvgDrawingReader())->read($this->svg($flipped), 0);

        self::assertEqualsWithDelta((841.92 - 684) * 1.5, $regions[0]->top, 0.001);
        self::assertEqualsWithDelta((841.92 - 600) * 1.5, $regions[0]->bottom, 0.001);
    }

    public function testSkipsPathsItCannotPlace(): void
    {
        $inTransformedGroup = '<g transform="translate(10, 10)">' . $this->box(100, 100, 40, 40) . '</g>';
        $relativeCommands = '<path fill="rgb(0%, 0%, 0%)" d="m 144 100 l 40 0 l 0 40 l -40 0 z "/>';
        $otherTransform = '<path fill="rgb(0%, 0%, 0%)" d="M 100 144 L 140 144 L 140 184 L 100 184 Z " transform="rotate(45)"/>';

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($inTransformedGroup . $relativeCommands . $otherTransform . $this->box(144, 144, 40, 40)), 0), 'only one box is left');
    }

    public function testAClipPathCutsTheBoxDown(): void
    {
        $defs = '<clipPath id="clip-0"><path clip-rule="nonzero" d="M 100 100 L 200 100 L 200 200 L 100 200 Z M 100 100 "/></clipPath>';
        $mapTiles = '<g clip-path="url(#clip-0)">'
            . $this->box(-700, -700, 2000, 2000) . $this->box(0, 0, 400, 400) . $this->box(50, 50, 300, 300) . $this->box(120, 120, 20, 20)
            . '</g>';

        $regions = (new SvgDrawingReader())->read($this->svg($mapTiles, $defs), 0);

        self::assertEquals([new VectorRegion(0, 150.0, 150.0, 300.0, 300.0, 4, self::PAGE_HEIGHT_PIXELS)], $this->withoutBackgroundBoxes($regions));
    }

    public function testAClipPathInANestedGroupOfTheDefinitionsIsFound(): void
    {
        $defs = '<g><g id="clips"><clipPath id="clip-0"><path clip-rule="nonzero" d="M 100 100 L 200 100 L 200 200 L 100 200 Z M 100 100 "/></clipPath></g></g>';
        $mapTiles = '<g clip-path="url(#clip-0)">'
            . $this->box(-700, -700, 2000, 2000) . $this->box(0, 0, 400, 400) . $this->box(50, 50, 300, 300) . $this->box(120, 120, 20, 20)
            . '</g>';

        $regions = (new SvgDrawingReader())->read($this->svg($mapTiles, $defs), 0);

        self::assertEquals([new VectorRegion(0, 150.0, 150.0, 300.0, 300.0, 4, self::PAGE_HEIGHT_PIXELS)], $this->withoutBackgroundBoxes($regions));
    }

    public function testTheRegionIsThePointsTimesOnePointFiveOnALandscapePage(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(123.25, 77.5), '', '0 0 842 595'), 3);

        self::assertEquals([new VectorRegion(3, 116.25, 184.875, 242.25, 310.875, 4, 892.5)], $this->withoutBackgroundBoxes($regions));
    }

    public function testTheRegionIsThePointsTimesOnePointFiveOnAPageOfOddSize(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(123.25, 77.5), '', '0 0 500.5 700.25'), 0);

        self::assertEquals([new VectorRegion(0, 116.25, 184.875, 242.25, 310.875, 4, 1050.375)], $this->withoutBackgroundBoxes($regions));
    }

    public function testANestedSvgDoesNotChangeThePageSize(): void
    {
        $nested = '<svg viewBox="0 0 10 10">' . $this->box(1, 1, 2, 2) . '</svg>';

        $regions = (new SvgDrawingReader())->read($this->svg($nested . $this->fourBoxes(100, 100)), 0);

        self::assertEqualsWithDelta(self::PAGE_HEIGHT_PIXELS, $regions[0]->pageHeight, 0.01);
        self::assertSame(150.0, $regions[0]->top);
    }

    public function testARegionOfNothingButFilledRectanglesCarriesTheirBoxes(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100)), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->rasterOnly);
        self::assertEqualsCanonicalizing($this->pixelBoxesOfFourBoxes(100, 100), $regions[0]->backgroundBoxes);
    }

    public function testOneTriangleAmongTheRectanglesEndsIt(): void
    {
        $triangle = '<path fill="rgb(20%, 40%, 60%)" fill-opacity="1" d="M 188 100 L 228 100 L 188 140 Z M 188 100 "/>';

        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $triangle), 0);

        self::assertCount(1, $regions);
        self::assertSame(5, $regions[0]->pathCount);
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    public function testAnOutlinedBoxAmongTheRectanglesEndsIt(): void
    {
        $outlinedBox = '<path fill="none" stroke-width="1" stroke="rgb(0%, 0%, 0%)" d="' . $this->rectangleData(188, 100, 40, 40) . '"/>';

        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $outlinedBox), 0);

        self::assertCount(1, $regions);
        self::assertSame(5, $regions[0]->pathCount);
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    public function testAConnectorBetweenTheRectanglesDoesNotEndIt(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 284, 120) . $this->fourBoxes(284, 100),
        ), 0);

        self::assertCount(1, $regions);
        self::assertEqualsCanonicalizing(
            [...$this->pixelBoxesOfFourBoxes(100, 100), ...$this->pixelBoxesOfFourBoxes(284, 100)],
            $regions[0]->backgroundBoxes,
        );
    }

    public function testBoxesThatHangTogetherOnlyThroughAConnectorAreMarked(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 284, 120) . $this->fourBoxes(284, 100),
        ), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->isJoinedByConnectors);
        self::assertSame([8], $this->backgroundCounts($regions));
    }

    public function testAConnectorBetweenBoxesThatLieCloseAnywayDoesNotMark(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $this->strokedLine(120, 120, 164, 120)), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->isJoinedByConnectors);
    }

    public function testOneBridgingConnectorAmongOthersMarksTheGroup(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 284, 120) . $this->fourBoxes(284, 100)
            . $this->strokedLine(120, 120, 164, 120),
        ), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->isJoinedByConnectors);
    }

    public function testAConnectorAcrossThreeShapesOfTwoGroupsBridges(): void
    {
        // The line starts on the left box of the upper pair, crosses the right one and ends on the other group.
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(138, 120, 284, 120) . $this->fourBoxes(284, 100),
        ), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->isJoinedByConnectors);
    }

    public function testAConnectorThatTouchesOneShapeMarksNothing(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 230, 120)), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->isJoinedByConnectors);
    }

    public function testAGroupWithoutAConnectorIsNotMarked(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100)), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->isJoinedByConnectors);
    }

    public function testABridgingConnectorMarksNoOtherGroupOfThePage(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 284, 120) . $this->fourBoxes(284, 100)
            . $this->fourBoxes(100, 400),
        ), 0);

        self::assertSame([true, false], array_column($regions, 'isJoinedByConnectors'));
    }

    public function testTheRulesOfATintedPageBridgeNothing(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('gr-26.0720.01-bvb-gb-page-18.svg'), 0);

        self::assertSame([4], $this->backgroundCounts($regions));
        self::assertFalse($regions[0]->isJoinedByConnectors);
    }

    public function testATableWithTintedBandsKeepsItsBoxesAndIsMarked(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('bs-budget-2027-page-17.svg'), 0);

        self::assertSame([11], $this->backgroundCounts($regions));
        self::assertTrue($regions[0]->isJoinedByConnectors);
    }

    /**
     * A made-up page: seven filled boxes as a tree with six connectors.
     */
    public function testAnOrganigramOfFilledBoxesIsMarked(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('made-up-organigram-tree.svg'), 0);

        self::assertSame([7], array_column($regions, 'pathCount'));
        self::assertSame([7], $this->backgroundCounts($regions));
        self::assertTrue($regions[0]->isJoinedByConnectors);
    }

    public function testImagesAndFilledPanelsTogetherAreBackgrounds(): void
    {
        // A page of a magazine: a photograph of 200 x 150 pt under two panels, and a second one of 100 x 150 pt beside it.
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100, 100, 0.5) . $this->box(110, 110, 80, 20) . $this->box(110, 200, 120, 40)
            . $this->imageUse('source-8', 302, 100, 0.5),
            $this->imageDefinition('source-7', 400, 300) . $this->imageDefinition('source-8', 200, 300),
        ), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->rasterOnly);
        self::assertEqualsCanonicalizing([
            $this->pixelBox(100, 100, 200, 150),
            $this->pixelBox(110, 110, 80, 20),
            $this->pixelBox(110, 200, 120, 40),
            $this->pixelBox(302, 100, 100, 150),
        ], $regions[0]->backgroundBoxes);
    }

    public function testARegionOfNothingButImagesCarriesNoBoxes(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 304.0, 462.0, 0.5),
            $this->imageDefinition('source-7', 505, 294),
        ), 27);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    public function testAnImageWithThreeSmallMarksIsReadLikeTheImageAlone(): void
    {
        $regions = $this->readImageWith($this->box(110, 110, 6, 6) . $this->box(150, 160, 6, 6) . $this->box(200, 200, 6, 6));

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame([], $regions[0]->backgroundBoxes);
        self::assertSame(4, $regions[0]->pathCount);
    }

    public function testAnImageWithOneMarkIsARegion(): void
    {
        $regions = $this->readImageWith($this->box(110, 110, 6, 6));

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame(2, $regions[0]->pathCount);
    }

    public function testAShapeOfAnInchInOneDirectionIsNoMark(): void
    {
        $twoMarks = $this->box(110, 110, 6, 6) . $this->box(150, 110, 6, 6);

        $withAWideShape = $this->readImageWith($twoMarks . $this->box(110, 130, 72, 6));
        $withAHighShape = $this->readImageWith($twoMarks . $this->box(110, 130, 6, 72));
        $withAShapeUnderAnInch = $this->readImageWith($twoMarks . $this->box(110, 130, 71.9, 71.9));

        self::assertSame([false], array_column($withAWideShape, 'rasterOnly'));
        self::assertSame([4], $this->backgroundCounts($withAWideShape));
        self::assertSame([false], array_column($withAHighShape, 'rasterOnly'));
        self::assertSame([4], $this->backgroundCounts($withAHighShape));
        self::assertSame([true], array_column($withAShapeUnderAnInch, 'rasterOnly'));
    }

    public function testAMarkBesideAShapeThatIsNoBackgroundIsADrawing(): void
    {
        $outlinedBox = '<path fill="none" stroke-width="1" stroke="rgb(0%, 0%, 0%)" d="' . $this->rectangleData(110, 130, 40, 40) . '"/>';

        $regions = $this->readImageWith($this->box(110, 110, 6, 6) . $this->box(150, 110, 6, 6) . $outlinedBox);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->rasterOnly);
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    public function testFourFilledBoxesUnderAnInchBelowAnImageAreMarks(): void
    {
        // The reach of the rule: a mark may be much larger than the swatch of a legend.
        $regions = $this->readImageWith($this->box(100, 252, 30, 30) . $this->box(135, 252, 30, 30) . $this->box(170, 252, 30, 30) . $this->box(205, 252, 30, 30));

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame(5, $regions[0]->pathCount);
    }

    public function testAShapeIsMeasuredByItsVisiblePartToBeAMark(): void
    {
        // A panel of 300 x 200 pt, of which the clip path shows 60 x 40 pt.
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100, 100, 0.5) . '<g clip-path="url(#clip-0)">' . $this->box(110, 110, 300, 200) . '</g>',
            $this->imageDefinition('source-7', 400, 300) . '<clipPath id="clip-0"><rect x="110" y="110" width="60" height="40"/></clipPath>',
        ), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame(2, $regions[0]->pathCount);
    }

    public function testAPictogramInATintedCellLeavesTheTableABackground(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->tintedCells() . $this->imageUse('source-7', 102, 102, 0.5),
            $this->imageDefinition('source-7', 28, 28),
        ), 0);

        self::assertSame([49], $this->backgroundCounts($regions));
        self::assertFalse($regions[0]->rasterOnly);
    }

    public function testTwoLogosAtTheEndsOfATableDoNotCountAsOneLargeImage(): void
    {
        // Each logo is 14 x 14 pt; a box around both would be as large as the table.
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->tintedCells() . $this->imageUse('source-7', 102, 102, 0.5) . $this->imageUse('source-7', 330, 322, 0.5),
            $this->imageDefinition('source-7', 28, 28),
        ), 0);

        self::assertSame([50], $this->backgroundCounts($regions));
        self::assertFalse($regions[0]->rasterOnly);
    }

    public function testASmallPortraitOnABoxOfAnOrganigramLeavesItsBoxesAndItsMark(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->fourBoxes(100, 100) . $this->strokedLine(184, 120, 284, 120) . $this->fourBoxes(284, 100) . $this->imageUse('source-7', 105, 105, 0.5),
            $this->imageDefinition('source-7', 60, 60),
        ), 0);

        self::assertSame([9], $this->backgroundCounts($regions));
        self::assertFalse($regions[0]->rasterOnly);
        self::assertTrue($regions[0]->isJoinedByConnectors);
    }

    public function testAMarkMakesNoRegionOfAnImageUnderAnInchInOneDirection(): void
    {
        // Image and mark together are 75 pt wide or high, the image alone is 60 pt.
        $highImage = $this->imageUse('source-7', 100, 100, 0.5) . $this->box(166, 110, 9, 9);
        $wideImage = $this->imageUse('source-8', 100, 100, 0.5) . $this->box(110, 166, 9, 9);
        $definitions = $this->imageDefinition('source-7', 120, 300) . $this->imageDefinition('source-8', 300, 120);

        self::assertSame([], (new SvgDrawingReader())->read($this->svg($highImage, $definitions), 0));
        self::assertSame([], (new SvgDrawingReader())->read($this->svg($wideImage, $definitions), 0));
    }

    public function testAnImageOfExactlyAnInchWithAMarkIsARegion(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100, 100, 0.5) . $this->box(110, 110, 6, 6),
            $this->imageDefinition('source-7', 144, 144),
        ), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
    }

    public function testASmallImageWithMarksIsNoRegion(): void
    {
        // The image is 60 x 150 pt, so the group is under an inch wide.
        self::assertSame([], (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100, 100, 0.5) . $this->box(110, 110, 6, 6) . $this->box(130, 160, 6, 6) . $this->box(140, 200, 6, 6),
            $this->imageDefinition('source-7', 120, 300),
        ), 0));
    }

    public function testAnImageWithMarksJoinedByAConnectorKeepsBothFacts(): void
    {
        // The second mark lies 50 pt beside the image; only the line from the image to the mark joins them.
        $regions = $this->readImageWith($this->box(110, 110, 6, 6) . $this->strokedLine(300, 150, 350, 150) . $this->box(350, 147, 6, 6));

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertTrue($regions[0]->isJoinedByConnectors);
        self::assertSame(3, $regions[0]->pathCount);
    }

    public function testAPanelUnderAnInchHighBesideImagesStaysABackground(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('ch-efk-whistleblowing-page-1.svg'), 0);

        self::assertCount(1, $regions);
        self::assertFalse($regions[0]->rasterOnly);
        self::assertSame([4], $this->backgroundCounts($regions));
    }

    /**
     * A made-up page: a plan as an image with three filled squares of 6 pt on it.
     */
    public function testAPlanWithThreeMarksIsReadLikeThePlanAlone(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('made-up-plan-with-marks.svg'), 0);

        self::assertCount(1, $regions);
        self::assertTrue($regions[0]->rasterOnly);
        self::assertSame([], $regions[0]->backgroundBoxes);
        self::assertSame(4, $regions[0]->pathCount);
    }

    public function testABackgroundCutByAClipPathHandsOnWhatCanBeSeen(): void
    {
        $regions = (new SvgDrawingReader())->read($this->svg(
            '<g clip-path="url(#clip-0)">' . $this->box(188, 100, 80, 40) . '</g>' . $this->fourBoxes(100, 100),
            '<clipPath id="clip-0"><rect x="188" y="100" width="40" height="40"/></clipPath>',
        ), 0);

        self::assertCount(1, $regions);
        self::assertEqualsCanonicalizing(
            [...$this->pixelBoxesOfFourBoxes(100, 100), $this->pixelBox(188, 100, 40, 40)],
            $regions[0]->backgroundBoxes,
        );
    }

    public function testABackgroundPaintedThroughTheStyleAttributeIsOne(): void
    {
        $styled = str_replace(
            'fill="rgb(20%, 40%, 60%)" fill-opacity="1"',
            'style="fill:rgb(20%,40%,60%);fill-opacity:1;stroke:none;"',
            $this->fourBoxes(100, 100),
        );

        $regions = (new SvgDrawingReader())->read($this->svg($styled), 0);

        self::assertCount(1, $regions);
        self::assertEqualsCanonicalizing($this->pixelBoxesOfFourBoxes(100, 100), $regions[0]->backgroundBoxes);
    }

    public function testASquareUnderASlantedMatrixIsNoBackground(): void
    {
        // A square of 40 pt that stands on its corner: the box around it is twice as large as the square.
        $diamond = '<path fill="rgb(20%, 40%, 60%)" d="' . $this->rectangleData(0, 0, 40, 40) . '" transform="matrix(0.707107, 0.707107, -0.707107, 0.707107, 216, 100)"/>';

        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $diamond), 0);

        self::assertCount(1, $regions);
        self::assertSame(5, $regions[0]->pathCount);
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    /**
     * @return iterable<string, array{string}> a matrix that places a rectangle of 20 x 10 pt at the origin on the square
     *         of 40 pt whose upper left corner is at 188, 100
     */
    public static function provideMatricesThatKeepARectangleUpright(): iterable
    {
        yield 'scaled and moved' => ['matrix(2, 0, 0, 4, 188, 100)'];
        yield 'flipped as pdftocairo does' => ['matrix(2, 0, 0, -4, 188, 140)'];
        yield 'a quarter turn' => ['matrix(0, 2, -4, 0, 228, 100)'];
    }

    #[DataProvider('provideMatricesThatKeepARectangleUpright')]
    public function testARectangleThatItsMatrixKeepsUprightIsABackground(string $matrix): void
    {
        $placed = '<path fill="rgb(20%, 40%, 60%)" d="' . $this->rectangleData(0, 0, 20, 10) . '" transform="' . $matrix . '"/>';

        $regions = (new SvgDrawingReader())->read($this->svg($this->fourBoxes(100, 100) . $placed), 0);

        self::assertCount(1, $regions);
        self::assertEqualsCanonicalizing(
            [...$this->pixelBoxesOfFourBoxes(100, 100), $this->pixelBox(188, 100, 40, 40)],
            $regions[0]->backgroundBoxes,
        );
    }

    public function testTheTintedCellsOfARealTableAreBackgrounds(): void
    {
        $svg = $this->fixture('gr-24.1391.01-page-8.svg');

        $regions = (new SvgDrawingReader())->read($svg, 0);

        self::assertSame([14, 20], array_column($regions, 'pathCount'));
        self::assertSame([14, 20], $this->backgroundCounts($regions));
        self::assertEquals($regions, (new SvgDrawingReader())->readRuledLines($svg)->graphics);
    }

    public function testTheBarsOfAChartOfNothingButRectanglesAreBackgroundsToo(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('bl-afp-2027-2030-page-18.svg'), 17);

        self::assertSame([26, 26, 19], array_column($regions, 'pathCount'));
        self::assertSame([26, 26, 19], $this->backgroundCounts($regions));
    }

    public function testTheBoxesOfAnOrganigramAreNoBackgrounds(): void
    {
        $regions = (new SvgDrawingReader())->read($this->fixture('ratschlag-25.0711.01-page-11.svg'), 10);

        self::assertSame([20], array_column($regions, 'pathCount'));
        self::assertSame([], $regions[0]->backgroundBoxes);
    }

    public function testTheGlyphsInTheDefinitionsAreNoDrawing(): void
    {
        $glyphs = '<g><g id="glyph-0-0">' . $this->fourBoxes(100, 100) . '</g></g>';

        self::assertSame([], (new SvgDrawingReader())->read($this->svg('<use xlink:href="#glyph-0-0" x="10" y="10"/>', $glyphs), 0));
    }

    /**
     * Older cairo versions (poppler 20.11 on the host) write the paint into the style attribute and the glyphs as
     * <symbol> elements.
     */
    public function testReadsThePaintFromTheStyleAttributeOfOlderCairo(): void
    {
        $styled = static fn(string $boxes, string $style): string => (string) preg_replace('/fill-rule="evenodd" fill="[^"]+" fill-opacity="1"/', 'style="' . $style . '"', $boxes);
        $glyphs = '<g><symbol overflow="visible" id="glyph0-1">' . $this->fourBoxes(300, 600) . '</symbol></g>';
        $organigram = $styled($this->box(100, 100, 50, 40) . $this->box(100, 144, 50, 40) . $this->box(250, 100, 50, 40) . $this->box(250, 144, 50, 40), 'fill-rule:evenodd;fill:rgb(100%,100%,100%);fill-opacity:1;stroke-width:0.48;stroke:rgb(0%,0%,0%);stroke-opacity:1;')
            . '<path style="fill:none;stroke-width:1.92;stroke-linecap:butt;stroke:rgb(8.6%,22%,38.4%);stroke-opacity:1;" d="M 150 120 L 250 120 "/>';
        $whiteBackground = $styled($this->fourBoxes(100, 400), 'fill-rule:nonzero;fill:rgb(100%,100%,100%);fill-opacity:1;');

        $regions = (new SvgDrawingReader())->read($this->svg($organigram . $whiteBackground, $glyphs), 0);

        self::assertCount(1, $regions, 'the outlined boxes with their connector; the white boxes and the glyphs are no drawing');
        self::assertSame(4, $regions[0]->pathCount);
        self::assertEqualsWithDelta((100 - 0.24) * 1.5, $regions[0]->left, 0.001, 'the stroke width comes from the style, too');
    }

    public function testRefusesADamagedSvg(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new SvgDrawingReader())->read(substr($this->svg($this->fourBoxes(100, 100)), 0, 300), 0);
    }

    public function testRefusesAnSvgWithoutPageSize(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new SvgDrawingReader())->read('<svg xmlns="http://www.w3.org/2000/svg">' . $this->fourBoxes(100, 100) . '</svg>', 0);
    }

    public function testRefusesAnEmptyAnswer(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new SvgDrawingReader())->read('', 0);
    }

    public function testRefusesAnSvgWithItsOwnEntityDefinitions(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<!DOCTYPE svg [<!ENTITY box "' . htmlspecialchars($this->box(100, 100, 40, 40)) . '">]>'
            . '<svg xmlns="http://www.w3.org/2000/svg" width="595.2pt" height="841.92pt" viewBox="0 0 595.2 841.92">'
            . '&box;&box;&box;&box;</svg>';

        (new SvgDrawingReader())->read($svg, 0);
    }

    public function testRefusesAnSvgThatNestsGroupsWithoutEnd(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $depth = 5000;
        (new SvgDrawingReader())->read($this->svg(str_repeat('<g>', $depth) . $this->fourBoxes(100, 100) . str_repeat('</g>', $depth)), 0);
    }

    public function testRefusesAPageWithMorePathsThanItCanGroupInReasonableTime(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        // Wide boxes overlap horizontally, the worst case for the grouping sweep.
        (new SvgDrawingReader())->read($this->svg(str_repeat($this->box(10, 10, 500, 5), 5001)), 0);
    }

    public function testRefusesAPathWithMoreDataThanItReadsWithinItsMemory(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $endlessPath = '<path fill="rgb(0%, 0%, 0%)" d="M ' . str_repeat('100 100 L ', 400000) . '100 100 Z "/>';
        (new SvgDrawingReader())->read($this->svg($endlessPath . $this->fourBoxes(100, 100)), 0);
    }

    public function testRefusesAPageWithMorePathsThanItsOwnLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('more than 3 painted paths');

        (new SvgDrawingReader(maxDrawnPathsPerPage: 3))->read($this->svg($this->fourBoxes(100, 100)), 0);
    }

    public function testRefusesAPathWithMoreDataThanItsOwnLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('more than 10 bytes of data');

        (new SvgDrawingReader(maxPathDataBytes: 10))->read($this->svg($this->fourBoxes(100, 100)), 0);
    }

    private function fourBoxes(float $left, float $top): string
    {
        return $this->box($left, $top, 40, 40) . $this->box($left + 44, $top, 40, 40)
            . $this->box($left, $top + 44, 40, 40) . $this->box($left + 44, $top + 44, 40, 40);
    }

    /**
     * A table of twelve rows of four tinted cells of 60 x 18 pt, 2 pt apart, its upper left corner at 100, 100.
     */
    private function tintedCells(): string
    {
        $cells = '';

        foreach (range(0, 11) as $row) {
            foreach (range(0, 3) as $column) {
                $cells .= $this->box(100 + 62 * $column, 100 + 20 * $row, 60, 18);
            }
        }

        return $cells;
    }

    /**
     * The regions of a page with an image of 200 x 150 pt, its upper left corner at 100, 100, and the given shapes.
     *
     * @return list<VectorRegion>
     */
    private function readImageWith(string $shapes): array
    {
        return (new SvgDrawingReader())->read($this->svg(
            $this->imageUse('source-7', 100, 100, 0.5) . $shapes,
            $this->imageDefinition('source-7', 400, 300),
        ), 0);
    }

    /**
     * A filled rectangle as pdftocairo writes it, in page points.
     */
    private function box(float $left, float $top, float $width, float $height): string
    {
        $right = $left + $width;
        $bottom = $top + $height;

        return sprintf('<path fill-rule="evenodd" fill="rgb(20%%, 40%%, 60%%)" fill-opacity="1" d="M %1$s %2$s L %3$s %2$s L %3$s %4$s L %1$s %4$s Z M %1$s %2$s "/>', $left, $top, $right, $bottom);
    }

    /**
     * The regions as they are placed on the page, for a test that asks for nothing else.
     *
     * @param list<VectorRegion> $regions
     *
     * @return list<VectorRegion>
     */
    private function withoutBackgroundBoxes(array $regions): array
    {
        return array_map(static fn(VectorRegion $region): VectorRegion => new VectorRegion(
            $region->pageIndex,
            $region->top,
            $region->left,
            $region->bottom,
            $region->right,
            $region->pathCount,
            $region->pageHeight,
            $region->rasterOnly,
        ), $regions);
    }

    /**
     * @param list<VectorRegion> $regions
     *
     * @return list<int>
     */
    private function backgroundCounts(array $regions): array
    {
        return array_map(static fn(VectorRegion $region): int => count($region->backgroundBoxes), $regions);
    }

    /**
     * The boxes of fourBoxes() as a region carries them.
     *
     * @return list<array{top: float, left: float, bottom: float, right: float}>
     */
    private function pixelBoxesOfFourBoxes(float $left, float $top): array
    {
        return [
            $this->pixelBox($left, $top, 40, 40),
            $this->pixelBox($left + 44, $top, 40, 40),
            $this->pixelBox($left, $top + 44, 40, 40),
            $this->pixelBox($left + 44, $top + 44, 40, 40),
        ];
    }

    /**
     * A box given in page points as a region carries it, in pixels.
     *
     * @return array{top: float, left: float, bottom: float, right: float}
     */
    private function pixelBox(float $left, float $top, float $width, float $height): array
    {
        return ['top' => $top * 1.5, 'left' => $left * 1.5, 'bottom' => ($top + $height) * 1.5, 'right' => ($left + $width) * 1.5];
    }

    /**
     * The borders of four table rows under each other, together 200 by 160 pt.
     */
    private function fourRowBorders(string $more = '', string $paint = 'fill="rgb(0%, 0%, 0%)" fill-opacity="1"'): string
    {
        return implode('', array_map(fn(int $row): string => $this->rowBorders(100, 100 + 40 * $row, 200, 40, $more, $paint), range(0, 3)));
    }

    /**
     * The borders of the cells of one table row as 26.1326.01 draws them: one path of thin rectangles (0.48 pt), the left
     * and the right border of a row $width wide and $height high, and whatever $more adds to the path data.
     */
    private function rowBorders(float $left, float $top, float $width, float $height, string $more = '', string $paint = 'fill="rgb(0%, 0%, 0%)" fill-opacity="1"'): string
    {
        $borders = $this->rectangleData($left, $top, 0.48, $height) . $this->rectangleData($left + $width - 0.48, $top, 0.48, $height);

        return '<path ' . $paint . ' d="' . $borders . $more . '"/>';
    }

    /**
     * A filled rectangle in the path data of pdftocairo, with the lone move-to it writes after the Z.
     */
    private function rectangleData(float $left, float $top, float $width, float $height): string
    {
        [$right, $bottom] = [$left + $width, $top + $height];

        return "M {$left} {$top} L {$right} {$top} L {$right} {$bottom} L {$left} {$bottom} Z M {$left} {$top} ";
    }

    /**
     * A stroked line without fill as pdftocairo writes it (a connector or a rule).
     */
    private function strokedLine(float $fromX, float $fromY, float $toX, float $toY): string
    {
        return sprintf('<path fill="none" stroke-width="1" stroke="rgb(0%%, 0%%, 0%%)" d="M %s %s L %s %s "/>', $fromX, $fromY, $toX, $toY);
    }

    private function imageDefinition(string $id, int $width, int $height): string
    {
        return sprintf('<image id="%s" x="0" y="0" width="%d" height="%d" xlink:href="data:image/png;base64,AAAA"/>', $id, $width, $height);
    }

    private function imageUse(string $id, float $left, float $top, float $scale): string
    {
        return sprintf('<use xlink:href="#%s" transform="matrix(%s, 0, 0, %s, %s, %s)"/>', $id, $scale, $scale, $left, $top);
    }

    public function testReadsTheGridOfAComparisonBoxFromItsThinFilledRules(): void
    {
        // 24.1692.01, page 17: the box "Gesetz über Wahlen ... | neu" with a border around every cell.
        $rules = (new SvgDrawingReader())->readRuledLines($this->fixture('gr-24.1692.01-page-17.svg'));
        $vertical = array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => !$line->isHorizontal));
        $horizontal = array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => $line->isHorizontal));

        self::assertEqualsWithDelta(841.0 * 1.5, $rules->pageHeight, 0.01);
        self::assertSame(
            [94.0, 450.0, 807.0],
            $this->roundedPositions($vertical),
            'the left border, the rule between the columns and the right border',
        );
        self::assertSame([177.0, 216.0, 284.0, 310.0, 358.0, 377.0], $this->roundedPositions($horizontal), 'the borders of the three rows; 284 and 310 are an underline and a strike through words of the right cell');
    }

    public function testTheRulesOfAPageAreNoGraphicBecauseOfTheGrid(): void
    {
        self::assertSame([], (new SvgDrawingReader())->read($this->fixture('gr-24.1692.01-page-17.svg'), 16));
    }

    public function testStrokedSegmentsAreRuledLines(): void
    {
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<path fill="none" stroke="rgb(0%, 0%, 0%)" stroke-width="1" d="M 10 20 L 110 20 L 110 80 Z"/>',
        ))->lines;

        self::assertCount(2, $lines, 'the slanted closing segment is no line');
        self::assertTrue($lines[0]->isHorizontal);
        self::assertEqualsWithDelta(30.0, $lines[0]->position, 0.01);
        self::assertEqualsWithDelta(14.25, $lines[0]->start, 0.01);
        self::assertEqualsWithDelta(165.75, $lines[0]->end, 0.01);
        self::assertFalse($lines[1]->isHorizontal);
        self::assertEqualsWithDelta(165.0, $lines[1]->position, 0.01);
    }

    public function testAWhiteOrTintedStrokeAroundAVisibleFillIsNoRule(): void
    {
        foreach (['rgb(100%,100%,100%)', 'rgb(95%,95%,95%)'] as $stroke) {
            $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
                '<path fill="rgb(20%,20%,20%)" stroke="' . $stroke . '" stroke-width="1" d="M 10 10 L 200 10 L 200 100 L 10 100 Z"/>',
            ))->lines;

            self::assertSame([], $lines, $stroke);
        }
    }

    public function testAThinFillWithAWhiteStrokeStaysARule(): void
    {
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<path fill="rgb(0%,0%,0%)" stroke="rgb(100%,100%,100%)" stroke-width="1" d="M 10 10 L 200 10 L 200 10.5 L 10 10.5 Z"/>',
        ))->lines;

        self::assertCount(1, $lines);
    }

    public function testASubpathOfVeryManyPointsIsNoRule(): void
    {
        $points = implode(' ', array_map(static fn(int $index): string => 'L ' . ($index % 2 === 0 ? 10 : 200) . ' 10', range(1, 2000)));
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<path fill="none" stroke="rgb(0%,0%,0%)" stroke-width="1" d="M 10 10 ' . $points . '"/>'
            . '<path fill="none" stroke="rgb(0%,0%,0%)" stroke-width="1" d="M 10 50 L 200 50"/>',
        ))->lines;

        self::assertCount(1, $lines);
    }

    public function testAPathWithAnUnknownCommandDrawsNoRule(): void
    {
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<path fill="none" stroke="rgb(0%,0%,0%)" stroke-width="1" d="M 10 10 L 200 10 M 10 50 H 200"/>',
        ))->lines;

        self::assertSame([], $lines);
    }

    public function testTheRulesComeWithTheGraphicsOfThePage(): void
    {
        $rules = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<path fill="rgb(0%,0%,0%)" d="M 10 10 L 90 10 L 90 90 L 10 90 Z"/><path fill="rgb(0%,0%,0%)" d="M 92 10 L 170 10 L 170 90 L 92 90 Z"/>'
            . '<path fill="rgb(0%,0%,0%)" d="M 10 92 L 90 92 L 90 170 L 10 170 Z"/><path fill="rgb(0%,0%,0%)" d="M 92 92 L 170 92 L 170 170 L 92 170 Z"/>',
        ));

        self::assertCount(1, $rules->graphics);
        self::assertSame([15.0, 15.0, 255.0, 255.0], [$rules->graphics[0]->top, $rules->graphics[0]->left, $rules->graphics[0]->bottom, $rules->graphics[0]->right]);
    }

    public function testAThickFilledShapeAndAThickStrokeAreNoRuledLines(): void
    {
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            $this->box(10, 10, 110, 30)
            . '<path fill="none" stroke="rgb(0%, 0%, 0%)" stroke-width="8" d="M 10 100 L 200 100"/>',
        ))->lines;

        self::assertSame([], $lines);
    }

    public function testWhiteAndVeryLightAndTransparentPaintIsNoRuledLine(): void
    {
        $thin = static fn(string $paint): string => '<path ' . $paint . ' d="M 10 10 L 200 10 L 200 10.5 L 10 10.5 Z"/>';
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            $thin('fill="rgb(100%, 100%, 100%)"')
            . $thin('fill="rgb(95%, 95%, 95%)"')
            . $thin('fill="rgb(0%, 0%, 0%)" fill-opacity="0.1"'),
        ))->lines;

        self::assertSame([], $lines);
    }

    public function testReadsTheRulesOfAnOlderCairoThatWritesThePaintIntoTheStyle(): void
    {
        // The drawing of 24.1692.01 page 17 as an older cairo (poppler 20.11) writes it: the same properties in style="…".
        $modern = $this->fixture('gr-24.1692.01-page-17.svg');
        $older = (string) preg_replace('/fill="([^"]*)" fill-opacity="([^"]*)"/', 'style="fill:$1;fill-opacity:$2;"', $modern);

        self::assertNotSame($modern, $older);
        self::assertEquals((new SvgDrawingReader())->readRuledLines($modern), (new SvgDrawingReader())->readRuledLines($older));
    }

    public function testRuledLinesKeepToTheClipPathsOfTheirGroups(): void
    {
        $lines = (new SvgDrawingReader())->readRuledLines($this->svg(
            '<g clip-path="url(#clip-1)"><path fill="rgb(0%, 0%, 0%)" d="M 0 10 L 200 10 L 200 10.5 L 0 10.5 Z"/></g>',
            '<clipPath id="clip-1"><rect x="0" y="0" width="100" height="50"/></clipPath>',
        ))->lines;

        self::assertEqualsWithDelta(150.0, $lines[0]->end, 0.01);
    }

    public function testRefusesAPageWithMoreRuledLinesThanTheLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new SvgDrawingReader(maxDrawnPathsPerPage: 3))->readRuledLines($this->svg(
            '<path fill="none" stroke="black" d="M 10 10 L 200 10 L 200 100 L 10 100 Z"/>',
        ));
    }

    public function testReadsThePlaceOfAnImage(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->svg($this->imageUse('source-7', 62.0, 666.0, 0.5), $this->imageDefinition('source-7', 940, 180)), 8);

        self::assertEquals([new PlacedImage(8, 940, 180, 999.0, 93.0, 1134.0, 798.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)], $drawing->placedImages);
    }

    public function testAPlacedImageKnowsTheSizeOfItsSheet(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing(
            $this->svg($this->imageUse('source-7', 100.0, 200.0, 1.0), $this->imageDefinition('source-7', 100, 50), '0 0 612 792'),
            0,
        );

        self::assertSame([918.0, 1188.0], [$drawing->placedImages[0]->sheetWidth, $drawing->placedImages[0]->sheetHeight]);
    }

    public function testReadsThePlacedImagesOfRecordedPages(): void
    {
        $reader = new SvgDrawingReader();

        // The flow diagram has a soft mask of its own size in the definitions; only the image itself is placed.
        $diagram = $reader->readDrawing($this->fixture('gr-24.1391.01-page-9.svg'), 8)->placedImages;
        self::assertSame([[941, 189]], $this->pixelSizes($diagram));
        self::assertSame(8, $diagram[0]->pageIndex);
        self::assertEqualsWithDelta(93.5, $diagram[0]->left, 0.1);
        self::assertEqualsWithDelta(999.2, $diagram[0]->top, 0.1);
        self::assertEqualsWithDelta(769.5, $diagram[0]->right, 0.1);
        self::assertEqualsWithDelta(1135.1, $diagram[0]->bottom, 0.1);

        $tableAsPicture = $reader->readDrawing($this->fixture('gr-25.1220.01-page-4.svg'), 3)->placedImages;
        self::assertSame([[1104, 186]], $this->pixelSizes($tableAsPicture));

        $strips = $reader->readDrawing($this->fixture('newsletter-nhcf-page-7.svg'), 6)->placedImages;
        self::assertCount(10, $strips);
        self::assertSame([2268, 490], $this->pixelSizes($strips)[0]);

        // Only the picture of the title page is placed. The soft shadows of its panel (956 x 228 and 956 x 224) are in the
        // list of pdfimages, but the drawing holds no image of their size.
        $titlePage = $reader->readDrawing($this->fixture('ch-efk-whistleblowing-page-1.svg'), 0)->placedImages;
        self::assertSame([[879, 1246]], $this->pixelSizes($titlePage));
    }

    public function testAPlacedImageIsItsVisiblePart(): void
    {
        $definition = $this->imageDefinition('source-7', 400, 200);
        $clipPath = '<clipPath id="clip-1"><rect x="100" y="0" width="100" height="800"/></clipPath>';
        $reader = new SvgDrawingReader();

        $clipped = $reader->readDrawing($this->svg('<g clip-path="url(#clip-1)">' . $this->imageUse('source-7', 100.0, 300.0, 0.5) . '</g>', $clipPath . $definition), 0);
        $acrossTheEdge = $reader->readDrawing($this->svg($this->imageUse('source-7', -50.0, 300.0, 0.5), $definition), 0);

        self::assertEquals([new PlacedImage(0, 400, 200, 450.0, 150.0, 600.0, 300.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)], $clipped->placedImages);
        self::assertEquals([new PlacedImage(0, 400, 200, 450.0, 0.0, 600.0, 225.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)], $acrossTheEdge->placedImages);
    }

    public function testAnImageOutsideThePageOrItsClipPathIsNotPlaced(): void
    {
        $definitions = '<clipPath id="clip-1"><rect x="0" y="0" width="50" height="50"/></clipPath>' . $this->imageDefinition('source-7', 400, 200);

        $drawing = (new SvgDrawingReader())->readDrawing($this->svg(
            $this->imageUse('source-7', 700.0, 300.0, 0.5)
            . '<g clip-path="url(#clip-1)">' . $this->imageUse('source-7', 100.0, 300.0, 0.5) . '</g>',
            $definitions,
        ), 0);

        self::assertSame([], $drawing->placedImages);
    }

    public function testTheSoftMaskOfAnImageIsNotPlaced(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->svg(
            '',
            $this->imageDefinition('source-7', 400, 200) . '<mask id="mask-0"><g>' . $this->imageUse('source-7', 100.0, 300.0, 0.5) . '</g></mask>',
        ), 0);

        self::assertSame([], $drawing->placedImages);
    }

    public function testAnImageUnderATransformTheReaderDoesNotFollowIsNotPlaced(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->svg(
            '<g transform="matrix(1, 0, 0, 1, 10, 10)">' . $this->imageUse('source-7', 100.0, 300.0, 0.5) . '</g>'
            . '<use xlink:href="#source-7" transform="translate(100, 300)"/>',
            $this->imageDefinition('source-7', 400, 200),
        ), 0);

        self::assertSame([], $drawing->placedImages);
    }

    public function testAClippedGroupIsNoPlacedImage(): void
    {
        $definitions = '<clipPath id="clip-2"><rect x="0" y="0" width="257" height="292"/></clipPath>'
            . '<g id="source-25" clip-path="url(#clip-2)">' . $this->box(0, 0, 100, 100) . '</g>';

        $drawing = (new SvgDrawingReader())->readDrawing($this->svg('<g mask="url(#mask-1)"><use xlink:href="#source-25" transform="matrix(1, 0, 0, 1, 35, 462)"/></g>', $definitions), 27);

        self::assertCount(1, $drawing->regions);
        self::assertSame([], $drawing->placedImages);
    }

    public function testAnImageInsideAPlacedGroupOfTheDefinitionsIsPlaced(): void
    {
        $drawing = $this->readGroupedImage('<g id="source-9">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>');

        self::assertEquals([$this->placedImageOnALetterPage(330.0, 165.0, 405.0, 315.0)], $drawing->placedImages);
        self::assertSame([], $drawing->regions, 'an image in a group without a clip path adds no graphic');
    }

    public function testTheMatrixThatPlacesTheGroupScalesTheImage(): void
    {
        $drawing = $this->readGroupedImage(
            '<g id="source-9">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>',
            $this->imageUse('source-9', 0.0, 0.0, 2.0),
        );

        self::assertEquals([$this->placedImageOnALetterPage(60.0, 30.0, 210.0, 330.0)], $drawing->placedImages);
    }

    public function testAnImageInAPlacedGroupIsCutToTheClipsOfItsGroups(): void
    {
        // The rectangle of the placed group reaches from 10, 20 to 60, 70 in the units of the group.
        $clipPaths = '<clipPath id="clip-1"><rect x="10" y="20" width="50" height="50"/></clipPath>'
            . '<clipPath id="clip-2"><rect x="0" y="0" width="612" height="45"/></clipPath>'
            . '<clipPath id="clip-3"><rect x="300" y="300" width="50" height="50"/></clipPath>';
        $image = $this->imageUse('source-7', 10.0, 20.0, 1.0);

        $clipped = $this->readGroupedImage($clipPaths . '<g id="source-9" clip-path="url(#clip-1)">' . $image . '</g>');
        $clippedTwice = $this->readGroupedImage($clipPaths . '<g id="source-9" clip-path="url(#clip-1)"><g clip-path="url(#clip-2)">' . $image . '</g></g>');
        $clippedAway = $this->readGroupedImage($clipPaths . '<g id="source-9" clip-path="url(#clip-1)"><g clip-path="url(#clip-3)">' . $image . '</g></g>');

        self::assertEquals([$this->placedImageOnALetterPage(330.0, 165.0, 405.0, 240.0)], $clipped->placedImages);
        self::assertEquals([$this->placedImageOnALetterPage(330.0, 165.0, 367.5, 240.0)], $clippedTwice->placedImages);
        self::assertSame([], $clippedAway->placedImages);
    }

    public function testAnImageDefinedAfterTheGroupThatUsesItIsPlaced(): void
    {
        $definitions = '<g id="source-9">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>' . $this->imageDefinition('source-7', 100, 50);

        $drawing = (new SvgDrawingReader())->readDrawing($this->svg($this->imageUse('source-9', 100.0, 200.0, 1.0), $definitions, '0 0 612 792'), 0);

        self::assertEquals([$this->placedImageOnALetterPage(330.0, 165.0, 405.0, 315.0)], $drawing->placedImages);
    }

    public function testAnImageInAPlacedGroupIsCutToTheClipPathsOfThePage(): void
    {
        $drawing = $this->readGroupedImage(
            '<clipPath id="clip-1"><rect x="0" y="0" width="150" height="792"/></clipPath>'
            . '<g id="source-9">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>',
            '<g clip-path="url(#clip-1)">' . $this->imageUse('source-9', 100.0, 200.0, 1.0) . '</g>'
            . $this->imageUse('source-9', 552.0, 200.0, 1.0),
        );

        self::assertEquals([
            $this->placedImageOnALetterPage(330.0, 165.0, 405.0, 225.0),
            $this->placedImageOnALetterPage(330.0, 843.0, 405.0, 918.0),
        ], $drawing->placedImages, 'the clip path of a group of the page, then the edge of the page');
    }

    public function testAGroupPlacedTwiceGivesItsImagesTwice(): void
    {
        $drawing = $this->readGroupedImage(
            '<g id="source-9">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>',
            $this->imageUse('source-9', 100.0, 200.0, 1.0) . $this->imageUse('source-9', 0.0, 0.0, 2.0),
        );

        self::assertEquals([
            $this->placedImageOnALetterPage(330.0, 165.0, 405.0, 315.0),
            $this->placedImageOnALetterPage(60.0, 30.0, 210.0, 330.0),
        ], $drawing->placedImages);
    }

    public function testAGroupThatThePageDoesNotPlaceGivesNone(): void
    {
        $groups = '<g id="source-8">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>'
            . '<g id="source-9">' . $this->box(0, 0, 10, 10) . '</g>';

        self::assertSame([], $this->readGroupedImage($groups)->placedImages);
    }

    public function testAReferenceToNothingPlacesNoGroupWithoutAnId(): void
    {
        $groups = '<g>' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>';

        self::assertSame([], $this->readGroupedImage($groups, '<use transform="matrix(1, 0, 0, 1, 100, 200)"/>')->placedImages);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}> the definitions and what the page draws, when it is not the plain use of the group
     */
    public static function provideImagesDrawnThroughAFilter(): iterable
    {
        yield 'the use of the image' => ['<g id="source-9"><use xlink:href="#source-7" filter="url(#filter-0)"/></g>'];
        yield 'the use of the group' => ['<g id="source-9"><use xlink:href="#source-7"/></g>', '<use xlink:href="#source-9" filter="url(#filter-0)"/>'];
        yield 'an image in a mask' => ['<g id="source-9"><mask id="mask-0"><g><use xlink:href="#source-7"/></g></mask></g>'];
    }

    #[DataProvider('provideImagesDrawnThroughAFilter')]
    public function testAnImageDrawnThroughAFilterIsNotPlaced(string $groups, string $body = '<use xlink:href="#source-9"/>'): void
    {
        self::assertSame([], $this->readGroupedImage($groups, $body)->placedImages);
    }

    /**
     * @return iterable<string, array{0: string, 1?: string}> the definitions and what the page draws, when it is not the plain use of the group
     */
    public static function provideGroupedImagesUnderATransformTheReaderDoesNotFollow(): iterable
    {
        yield 'the use of the image' => ['<g id="source-9"><use xlink:href="#source-7" transform="rotate(10)"/></g>'];
        yield 'the use of the group' => ['<g id="source-9"><use xlink:href="#source-7"/></g>', '<use xlink:href="#source-9" transform="rotate(10)"/>'];
        yield 'a group between them' => ['<g id="source-9"><g transform="matrix(1, 0, 0, 1, 10, 10)"><use xlink:href="#source-7"/></g></g>'];
        yield 'the placed group itself' => ['<g id="source-9" transform="matrix(1, 0, 0, 1, 10, 10)"><use xlink:href="#source-7"/></g>'];
        yield 'a group of the page' => ['<g id="source-9"><use xlink:href="#source-7"/></g>', '<g transform="matrix(1, 0, 0, 1, 10, 10)"><use xlink:href="#source-9"/></g>'];
    }

    #[DataProvider('provideGroupedImagesUnderATransformTheReaderDoesNotFollow')]
    public function testAnImageInAGroupUnderATransformTheReaderDoesNotFollowIsNotPlaced(string $groups, string $body = '<use xlink:href="#source-9"/>'): void
    {
        self::assertSame([], $this->readGroupedImage($groups, $body)->placedImages);
    }

    public function testAnImageOfAGroupInsideAnotherOneBelongsToBoth(): void
    {
        $groups = '<g id="source-9"><g id="source-8">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g></g>';
        $expected = [$this->placedImageOnALetterPage(330.0, 165.0, 405.0, 315.0)];

        self::assertEquals($expected, $this->readGroupedImage($groups)->placedImages);
        self::assertEquals($expected, $this->readGroupedImage($groups, $this->imageUse('source-8', 100.0, 200.0, 1.0))->placedImages);
    }

    public function testAnImageBehindAGroupIsNoPartOfIt(): void
    {
        $groups = '<g id="source-9"><g id="source-8">' . $this->box(0, 0, 10, 10) . '</g>' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>';

        self::assertSame([], $this->readGroupedImage($groups, '<use xlink:href="#source-8"/>')->placedImages);
    }

    public function testAnImageInAClippedGroupIsPlacedAndTheGroupStaysOneRegion(): void
    {
        $clipPath = '<clipPath id="clip-2"><rect x="0" y="0" width="257" height="292"/></clipPath>';
        $image = $this->imageDefinition('source-7', 100, 50);
        $page = '<g mask="url(#mask-1)"><use xlink:href="#source-25" transform="matrix(1, 0, 0, 1, 35, 462)"/></g>';
        $read = fn(string $groupContent): PageDrawing => (new SvgDrawingReader())->readDrawing(
            $this->svg($page, $clipPath . $image . '<g id="source-25" clip-path="url(#clip-2)">' . $groupContent . '</g>'),
            27,
        );

        $withImage = $read($this->box(0, 0, 100, 100) . $this->imageUse('source-7', 10.0, 20.0, 1.0));

        self::assertCount(1, $withImage->regions);
        self::assertEquals($read($this->box(0, 0, 100, 100))->regions, $withImage->regions);
        self::assertEquals([new PlacedImage(27, 100, 50, 723.0, 67.5, 798.0, 217.5, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)], $withImage->placedImages);
    }

    public function testReadsTheShadowsOfARecordedSlide(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->fixture('slides-cs231n-page-3.svg'), 2);
        $sizes = $this->pixelSizes($drawing->placedImages);

        self::assertCount(13, $sizes, 'every one stands in a placed group');
        self::assertContains([727, 46], $sizes);
        $shadow = array_values(array_filter($drawing->placedImages, static fn(PlacedImage $image): bool => $image->widthPixels === 506));
        self::assertCount(1, $shadow);
        self::assertEqualsWithDelta(new PlacedImage(2, 506, 410, 79.3, 141.2, 694.3, 900.2, 1080.0, 810.0), $shadow[0], 1.0);
        self::assertEqualsWithDelta([new VectorRegion(2, 52.7, 107.5, 714.6, 927.5, 23, 810.0)], $drawing->regions, 0.1);
    }

    public function testAPageThatPlacesMoreImagesThroughGroupsThanTheLimitGivesNoneOfThem(): void
    {
        $twoImages = '<g id="source-9">' . str_repeat($this->imageUse('source-7', 10.0, 20.0, 1.0), 2) . '</g>';
        $direct = $this->imageUse('source-7', 300.0, 300.0, 1.0);
        $body = static fn(int $places): string => str_repeat('<use xlink:href="#source-9"/>', $places) . $direct;
        $reader = new SvgDrawingReader(maxDrawnPathsPerPage: 4);

        self::assertCount(5, $this->readGroupedImage($twoImages, $body(2), $reader)->placedImages);
        self::assertEquals([$this->placedImageOnALetterPage(450.0, 450.0, 525.0, 600.0)], $this->readGroupedImage($twoImages, $body(3), $reader)->placedImages, 'the image placed directly stays');
        self::assertCount(1, $this->readGroupedImage($twoImages, $body(6), $reader)->placedImages, 'no later place gives one again');
    }

    public function testAPageWhoseGroupsUseMoreImagesThanTheLimitGivesNoneOfThem(): void
    {
        $nestedGroups = fn(int $uses): string => '<g id="source-8"><g id="source-9">' . str_repeat($this->imageUse('source-7', 10.0, 20.0, 1.0), $uses) . '</g></g>';
        $reader = new SvgDrawingReader(maxDrawnPathsPerPage: 4);

        self::assertCount(2, $this->readGroupedImage($nestedGroups(2), reader: $reader)->placedImages, 'two uses in two groups');
        self::assertSame([], $this->readGroupedImage($nestedGroups(3), reader: $reader)->placedImages);
    }

    public function testTheGlyphsInAPlacedGroupDoNotCostItsImages(): void
    {
        $group = '<g id="source-9">' . str_repeat('<use xlink:href="#glyph-0-0" x="35.9" y="80.8"/>', 5) . '<use xlink:href="#source-7"/></g>';

        $drawing = $this->readGroupedImage($group, reader: new SvgDrawingReader(maxDrawnPathsPerPage: 4));

        self::assertCount(1, $drawing->placedImages);
    }

    public function testTooManyImagesInGroupsCostThePageNeitherItsGraphicsNorItsRules(): void
    {
        $svg = $this->svg(
            str_repeat('<use xlink:href="#source-9"/>', 6) . $this->fourBoxes(100, 100) . $this->box(100, 400, 200, 0.5),
            $this->imageDefinition('source-7', 100, 50) . '<g id="source-9"><use xlink:href="#source-7"/></g>',
        );
        $reader = new SvgDrawingReader(maxDrawnPathsPerPage: 5);

        self::assertCount(1, $reader->read($svg, 0));
        self::assertEquals($reader->read($svg, 0), $reader->readRuledLines($svg)->graphics);
        self::assertCount(1, $reader->readRuledLines($svg)->lines);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideAreasPlacedDirectly(): iterable
    {
        yield 'an image' => ['source-7'];
        yield 'a clipped group' => ['source-8'];
    }

    #[DataProvider('provideAreasPlacedDirectly')]
    public function testAPageWithMorePathsAndImagesThanTheLimitIsReadWithoutItsImages(string $placedId): void
    {
        $definitions = $this->imageDefinition('source-7', 100, 50)
            . '<clipPath id="clip-1"><rect x="0" y="0" width="100" height="50"/></clipPath>'
            . '<g id="source-8" clip-path="url(#clip-1)">' . $this->box(0, 0, 100, 50) . '</g>'
            . '<g id="source-9"><use xlink:href="#source-7"/></g>';
        $paths = $this->fourBoxes(100, 100);
        $areaBelow = $this->imageUse($placedId, 100.0, 188.0, 1.0);
        $placedGroup = '<use xlink:href="#source-9"/>';
        $graphicsOfThePaths = (new SvgDrawingReader())->read($this->svg($paths), 0);
        $drawingOf = fn(string $body, int $limit): PageDrawing => (new SvgDrawingReader(maxDrawnPathsPerPage: $limit))->readDrawing($this->svg($body, $definitions), 0);

        self::assertNotEquals($graphicsOfThePaths, $drawingOf($paths . $areaBelow, 5)->regions, 'as many as the limit');

        foreach (['paths first' => $paths . $placedGroup . str_repeat($areaBelow, 2), 'images first' => str_repeat($areaBelow, 7) . $placedGroup . $paths] as $order => $body) {
            $drawing = $drawingOf($body, 5);

            self::assertEquals($graphicsOfThePaths, $drawing->regions, $order);
            self::assertCount(1, $drawing->placedImages, $order . ': the image in a group stays');
        }
    }

    public function testGlyphsAndGroupsInAPlacedGroupAreNoPlacedImagesAndDoNotCountForTheLimit(): void
    {
        $groups = '<clipPath id="clip-1"><rect x="0" y="0" width="200" height="200"/></clipPath>'
            . '<g id="glyph-0-0">' . $this->box(0, 0, 5, 5) . '</g>'
            . '<g id="source-8" clip-path="url(#clip-1)">' . $this->imageUse('source-7', 10.0, 20.0, 1.0) . '</g>'
            . '<g id="source-9">' . str_repeat('<use xlink:href="#glyph-0-0" x="35.9" y="80.8"/>', 5) . '<use xlink:href="#source-8"/></g>';

        $drawing = $this->readGroupedImage($groups, reader: new SvgDrawingReader(maxDrawnPathsPerPage: 4));

        self::assertSame([], $drawing->placedImages, 'a group placed inside another group of the definitions is not followed');
    }

    public function testAGroupIsSearchedForImagesOnlyAtItsFirstPlace(): void
    {
        $group = '<g id="source-9"><use xlink:href="#source-8"/><use xlink:href="#source-7"/></g>';
        $place = '<use xlink:href="#source-9"/>';

        $drawing = $this->readGroupedImage($group, $place . '<defs>' . $this->imageDefinition('source-8', 30, 30) . '</defs>' . $place);

        self::assertSame([[100, 50], [100, 50]], $this->pixelSizes($drawing->placedImages), 'an image defined after the first place stays out');
    }

    public function testPlacesOfAGroupUnderAFilterOrATransformThatIsNoMatrixDoNotCountForTheLimit(): void
    {
        $body = str_repeat('<use xlink:href="#source-9" filter="url(#filter-0)"/><use xlink:href="#source-9" transform="rotate(10)"/>', 5)
            . '<use xlink:href="#source-9"/>';

        $drawing = $this->readGroupedImage('<g id="source-9"><use xlink:href="#source-7"/></g>', $body, new SvgDrawingReader(maxDrawnPathsPerPage: 4));

        self::assertCount(1, $drawing->placedImages, 'the one place that can be followed');
    }

    public function testImagesPlacedDirectlyDoNotCountForTheLimitOfThoseInGroups(): void
    {
        $body = str_repeat($this->imageUse('source-7', 10.0, 20.0, 1.0), 5) . '<use xlink:href="#source-9"/>';

        $drawing = $this->readGroupedImage('<g id="source-9"><use xlink:href="#source-7"/></g>', $body, new SvgDrawingReader(maxDrawnPathsPerPage: 5));

        self::assertCount(6, $drawing->placedImages);
    }

    /**
     * A letter page (612 x 792 pt) whose definitions hold an image of 100 x 50 pixels and the given groups.
     */
    private function readGroupedImage(string $groups, ?string $body = null, SvgDrawingReader $reader = new SvgDrawingReader()): PageDrawing
    {
        $body ??= $this->imageUse('source-9', 100.0, 200.0, 1.0);

        return $reader->readDrawing($this->svg($body, $this->imageDefinition('source-7', 100, 50) . $groups, '0 0 612 792'), 0);
    }

    private function placedImageOnALetterPage(float $top, float $left, float $bottom, float $right): PlacedImage
    {
        return new PlacedImage(0, 100, 50, $top, $left, $bottom, $right, 918.0, 1188.0);
    }

    public function testEveryPlaceOfAnImageIsListed(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->svg(
            $this->imageUse('source-7', 100.0, 500.0, 0.5) . $this->imageUse('source-7', 100.0, 200.0, 0.5),
            $this->imageDefinition('source-7', 400, 200),
        ), 0);

        self::assertEquals(
            [new PlacedImage(0, 400, 200, 750.0, 150.0, 900.0, 450.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS), new PlacedImage(0, 400, 200, 300.0, 150.0, 450.0, 450.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)],
            $drawing->placedImages,
            'in the order of the drawing, not from top to bottom',
        );
    }

    public function testASmallImageIsPlacedToo(): void
    {
        $drawing = (new SvgDrawingReader())->readDrawing($this->svg($this->imageUse('source-7', 100.0, 100.0, 0.5), $this->imageDefinition('source-7', 20, 20)), 0);

        self::assertSame([], $drawing->regions);
        self::assertEquals([new PlacedImage(0, 20, 20, 150.0, 150.0, 165.0, 165.0, self::PAGE_WIDTH_PIXELS, self::PAGE_HEIGHT_PIXELS)], $drawing->placedImages);
    }

    public function testTheRegionsOfADrawingAreThoseOfRead(): void
    {
        $reader = new SvgDrawingReader();

        foreach (['gr-24.1391.01-page-9.svg', 'gr-25.1220.01-page-4.svg', 'newsletter-nhcf-page-7.svg', 'ch-efk-whistleblowing-page-1.svg'] as $name) {
            $svg = $this->fixture($name);
            $regions = $reader->read($svg, 5);

            self::assertNotSame([], $regions, $name);
            self::assertEquals($regions, $reader->readDrawing($svg, 5)->regions, $name);
        }
    }

    /**
     * @return iterable<string, array{0: string, 1: string}> more definitions and what the page draws with them
     */
    public static function provideAdditionsThatDrawNothing(): iterable
    {
        $unusedClipPath = '<clipPath id="clip-9"><rect x="0" y="0" width="20" height="20"/></clipPath>';
        $slanted = '<use xlink:href="#source-9" transform="matrix(0.7, 0.7, -0.7, 0.7, 300, 400)"/>';

        yield 'an image without an id and a use without a reference' => ['<image width="200" height="200"/>', '<use transform="matrix(1, 0, 0, 1, 100, 400)"/>'];
        yield 'a clipped group without an id and a use without a reference' => ['<g clip-path="url(#clip-0)"/>', '<use transform="matrix(1, 0, 0, 1, 0, 300)"/>'];
        yield 'a clipped path of the definitions' => ['<path id="source-9" clip-path="url(#clip-0)" d="M 0 0 L 100 0 L 100 100 Z"/>', '<use xlink:href="#source-9" transform="matrix(1, 0, 0, 1, 0, 300)"/>'];
        yield 'an empty clipped group of the page' => [$unusedClipPath, '<g clip-path="url(#clip-9)"/>'];
        yield 'an empty group of the definitions before another one with an image' => ['<g id="source-9"/><g><use xlink:href="#source-5"/></g>', '<use xlink:href="#source-9"/>'];
        yield 'an image in a placed group outside the page' => ['<g id="source-9"><use xlink:href="#source-5"/></g>', '<use xlink:href="#source-9" transform="matrix(1, 0, 0, 1, 700, 300)"/>'];
        yield 'an image without a width' => ['<image id="source-9" height="200"/>', $slanted];
        yield 'an image without a height' => ['<image id="source-9" width="200"/>', $slanted];
    }

    #[DataProvider('provideAdditionsThatDrawNothing')]
    public function testWhatDrawsNothingLeavesTheDrawingOfARecordedPageAsItIs(string $definitions, string $body): void
    {
        $reader = new SvgDrawingReader();
        $recorded = $reader->readDrawing($this->fixture('gr-25.1220.01-page-4.svg'), 3);

        self::assertCount(1, $recorded->regions);
        self::assertCount(1, $recorded->placedImages);
        self::assertEquals($recorded, $reader->readDrawing($this->recordedPageWith($definitions, $body), 3));
    }

    public function testAnEmptyClipPathDoesNotHideTheDefinitionBehindIt(): void
    {
        $svg = $this->recordedPageWith('<clipPath id="clip-9"/>' . $this->imageDefinition('source-9', 100, 50), $this->imageUse('source-9', 100.0, 400.0, 1.0));

        self::assertSame([[100, 50], [1104, 186]], $this->pixelSizes((new SvgDrawingReader())->readDrawing($svg, 3)->placedImages));
    }

    public function testAClipPathTheReaderCannotReadCutsNothing(): void
    {
        $reader = new SvgDrawingReader();
        $clipped = '<g clip-path="url(#clip-9)">' . $this->fourBoxes(100, 400) . '</g>';

        $regions = $reader->read($this->recordedPageWith('<clipPath id="clip-9"><path d="M 0 0 h 50 v 50 Z"/></clipPath>', $clipped), 3);

        self::assertCount(2, $regions);
        self::assertEquals($reader->read($this->recordedPageWith('', $this->fourBoxes(100, 400)), 3), $regions);
    }

    public function testAGraphicEndsAtTheEdgeOfThePage(): void
    {
        $regions = (new SvgDrawingReader())->read($this->recordedPageWith('', $this->fourBoxes(-10, 400)), 3);

        self::assertCount(2, $regions);
        self::assertSame(0.0, $regions[1]->left);
        self::assertSame(600.0, $regions[1]->top);
    }

    public function testDefinitionsBehindTooManyPlacedImagesDoNotBringThemBack(): void
    {
        $group = '<g id="source-9">' . str_repeat('<use xlink:href="#source-5"/>', 2) . '</g>';
        $laterDefinitions = '<defs><g id="source-10"><use xlink:href="#source-5"/></g></defs>';
        $reader = new SvgDrawingReader(maxDrawnPathsPerPage: 4);

        $drawing = $reader->readDrawing($this->recordedPageWith($group, str_repeat('<use xlink:href="#source-9"/>', 3) . $laterDefinitions), 3);

        self::assertEquals($reader->readDrawing($this->fixture('gr-25.1220.01-page-4.svg'), 3), $drawing);
    }

    public function testTooManyRuledLinesCostOnlyTheRules(): void
    {
        $svg = $this->fixture('ratschlag-25.0711.01-page-11.svg');
        $rules = (new SvgDrawingReader())->readRuledLines($svg);
        $lineCount = count($rules->lines);
        $readerOfOneLineLess = new SvgDrawingReader(maxDrawnPathsPerPage: $lineCount - 1);

        self::assertEquals($rules, (new SvgDrawingReader(maxDrawnPathsPerPage: $lineCount))->readRuledLines($svg), 'as many as the limit');
        self::assertCount(1, $readerOfOneLineLess->read($svg, 0), 'the graphics do not ask for the lines');

        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('more than ' . ($lineCount - 1) . ' ruled lines');

        $readerOfOneLineLess->readRuledLines($svg);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideEveryFixture(): iterable
    {
        foreach (glob(__DIR__ . '/../../fixtures/svg/*.svg') ?: [] as $file) {
            yield basename($file, '.svg') => [basename($file)];
        }
    }

    #[DataProvider('provideEveryFixture')]
    public function testOneReadingOfAPageGivesItsRulesAndItsDrawing(string $name): void
    {
        $reader = new SvgDrawingReader();
        $svg = $this->fixture($name);

        $page = $reader->readPage($svg, 6);

        self::assertEquals($reader->readRuledLines($svg), $page['rules']);
        self::assertEquals($reader->readDrawing($svg, 6), $page['drawing']);
    }

    public function testAPageWithTooManyRuledLinesStillGivesItsDrawing(): void
    {
        $svg = $this->fixture('ratschlag-25.0711.01-page-11.svg');
        $lineCount = count((new SvgDrawingReader())->readRuledLines($svg)->lines);
        $reader = new SvgDrawingReader(maxDrawnPathsPerPage: $lineCount - 1);

        $page = $reader->readPage($svg, 10);

        self::assertInstanceOf(TextExtractionFailedException::class, $page['rules']);
        self::assertSame('The SVG of the page has more than ' . ($lineCount - 1) . ' ruled lines', $page['rules']->getMessage());
        self::assertCount(1, $page['drawing']->regions);
        self::assertEquals($reader->readDrawing($svg, 10), $page['drawing']);
        self::assertInstanceOf(PageRules::class, (new SvgDrawingReader(maxDrawnPathsPerPage: $lineCount))->readPage($svg, 10)['rules'], 'as many as the limit');
    }

    public function testAPageThatCannotBeReadGivesNeitherRulesNorADrawing(): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('The SVG of the page is damaged');

        (new SvgDrawingReader())->readPage(substr($this->fixture('gr-24.1692.01-page-17.svg'), 0, -20), 16);
    }

    /**
     * @return iterable<string, array{string}> a path of four pieces that are no rules, then one that is a rule
     */
    public static function providePathsWithARuleBehindFourOtherPieces(): iterable
    {
        yield 'filled' => ['<path fill="black" d="' . str_repeat('M 10 10 L 50 10 L 50 50 L 10 50 Z ', 4) . 'M 100 400 L 300 400 L 300 401 L 100 401 Z"/>'];
        yield 'stroked' => ['<path fill="none" stroke="black" stroke-width="1" d="' . str_repeat('M 10 10 L 11 10 ', 4) . 'M 100 400 L 300 400"/>'];
    }

    #[DataProvider('providePathsWithARuleBehindFourOtherPieces')]
    public function testThePiecesOfAPathAreReadUpToTheLimit(string $path): void
    {
        $svg = $this->recordedPageWith('', $path);
        $linesOfTheRecordedPage = (new SvgDrawingReader())->readRuledLines($this->fixture('gr-25.1220.01-page-4.svg'))->lines;

        self::assertCount(count($linesOfTheRecordedPage) + 1, (new SvgDrawingReader(maxDrawnPathsPerPage: 4))->readRuledLines($svg)->lines);
        self::assertEquals($linesOfTheRecordedPage, (new SvgDrawingReader(maxDrawnPathsPerPage: 3))->readRuledLines($svg)->lines);
    }

    public function testAThickStrokeBehindANarrowClipPathIsNoRule(): void
    {
        // What can be seen of the stroke of 6 pt is 2 pt thick, thin enough for a rule by itself.
        $clipPath = '<clipPath id="clip-9"><rect x="100" y="399" width="200" height="2"/></clipPath>';
        $stroke = static fn(int $width): string => '<g clip-path="url(#clip-9)"><path fill="none" stroke="black" stroke-width="' . $width . '" d="M 100 400 L 300 400"/></g>';

        self::assertCount(2, $this->readRulesOfTheRecordedPageWith($clipPath, $stroke(2)));
        self::assertCount(1, $this->readRulesOfTheRecordedPageWith($clipPath, $stroke(6)));
    }

    public function testAStrokeWhoseThicknessIsNoNumberIsNoRule(): void
    {
        // An infinite width times the scale 0 of the matrix.
        $stroke = '<path fill="none" stroke="black" stroke-width="1e999" transform="matrix(1, 0, 0, 0, 0, 400)" d="M 100 400 L 300 400"/>';

        self::assertCount(1, $this->readRulesOfTheRecordedPageWith('', $stroke));
    }

    public function testASlantedStrokeIsNoRule(): void
    {
        // The box of the slanted line is 2 pt high, thin enough for a rule by itself.
        $strokeTo = static fn(string $end): string => '<path fill="none" stroke="black" stroke-width="0.5" d="M 100 400 L ' . $end . '"/>';

        self::assertCount(2, $this->readRulesOfTheRecordedPageWith('', $strokeTo('300 400.9')));
        self::assertCount(1, $this->readRulesOfTheRecordedPageWith('', $strokeTo('300 401.5')));
    }

    /**
     * @return list<RuledLine> with the one line of the recorded page itself
     */
    private function readRulesOfTheRecordedPageWith(string $definitions, string $body): array
    {
        return (new SvgDrawingReader())->readRuledLines($this->recordedPageWith($definitions, $body))->lines;
    }

    /**
     * @return iterable<string, array{string, string}> the SVG and what the reader says of it
     */
    public static function provideUnreadableSvgs(): iterable
    {
        $recorded = (string) file_get_contents(__DIR__ . '/../../fixtures/svg/gr-25.1220.01-page-4.svg');
        $withViewBox = static fn(string $viewBox): string => str_replace('viewBox="0 0 595.2 841.92"', $viewBox, $recorded);

        yield 'nothing' => ['', 'The SVG of the page is empty'];
        yield 'white space' => [" \n", 'The SVG of the page is empty'];
        yield 'a DOCTYPE without entities' => [str_replace('<svg ', '<!DOCTYPE svg><svg ', $recorded), 'The SVG of the page has a DOCTYPE or entities of its own'];
        yield 'an entity nobody defined' => [str_replace('</svg>', '&box;</svg>', $recorded), 'The SVG of the page is damaged'];
        yield 'a cut end' => [substr($recorded, 0, -20), 'The SVG of the page is damaged'];
        yield 'no size' => [$withViewBox(''), 'The SVG of the page has no size'];
        yield 'no width' => [$withViewBox('viewBox="0 0 0 841.92"'), 'The SVG of the page has no size'];
        yield 'no height' => [$withViewBox('viewBox="0 0 595.2 0"'), 'The SVG of the page has no size'];
    }

    #[DataProvider('provideUnreadableSvgs')]
    public function testSaysWhyItRefusesAnSvg(string $svg, string $message): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage($message);

        (new SvgDrawingReader())->readDrawing($svg, 3);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function provideErrorModesOfLibxml(): iterable
    {
        yield 'errors as warnings' => [false];
        yield 'errors collected' => [true];
    }

    #[DataProvider('provideErrorModesOfLibxml')]
    public function testADamagedSvgLeavesNoTraceInLibxml(bool $collectsErrors): void
    {
        $modeOfTheTestRun = libxml_use_internal_errors($collectsErrors);

        try {
            try {
                (new SvgDrawingReader())->read(substr($this->fixture('gr-25.1220.01-page-4.svg'), 0, -20), 3);
                self::fail('The damaged SVG was read.');
            } catch (TextExtractionFailedException) {
                // Expected: the state it leaves behind is what counts here.
            }

            self::assertSame([], libxml_get_errors());
            self::assertSame($collectsErrors, libxml_use_internal_errors());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($modeOfTheTestRun);
        }
    }

    public function testATintAndTheLinesPaintedOverItAreShapesInTheirOrder(): void
    {
        $shapes = $this->paintedShapesOf('bl-afp-2027-2030-page-211.svg');

        $tint = array_find_key($shapes, static fn(PaintedShape $shape): bool => $shape->kind === PaintedShapeKind::Fill && $shape->colour === '#bec4c7');
        self::assertNotNull($tint, 'the tint of the column "B 2027"');
        self::assertEqualsWithDelta([356.4, 67.4, 399.4, 165.3], $this->sidesOf($shapes[$tint]), 0.1);

        $borderOnTheTint = array_find_key($shapes, fn(PaintedShape $shape): bool => $shape->kind === PaintedShapeKind::Line
            && abs($shape->box->left - 356.4) < 1.0 && $shape->box->width() < 2.5 && $shape->box->top < 165.0);
        self::assertNotNull($borderOnTheTint, 'the left border of the column');
        self::assertLessThan($borderOnTheTint, $tint);
    }

    public function testWhiteLinesAreShapesToo(): void
    {
        $linesFromTheTopOfTheHeader = array_filter(
            $this->paintedShapesOf('gr-26.1574.01-page-10.svg'),
            static fn(PaintedShape $shape): bool => $shape->kind === PaintedShapeKind::Line && $shape->colour === '#ffffff' && round($shape->box->top) === 274.0,
        );

        self::assertSame(
            [283.0, 338.0, 367.0, 396.0, 426.0, 455.0, 511.0],
            array_values(array_map(static fn(PaintedShape $line): float => round($line->box->left), $linesFromTheTopOfTheHeader)),
        );
    }

    /**
     * @return iterable<string, array{string, list<string>}> what a page paints, and its shapes: kind, colour and sides
     */
    public static function providePaintedPaths(): iterable
    {
        $rectangle = 'd="M 100 400 L 300 400 L 300 500 L 100 500 Z M 100 400"';

        yield 'a white rectangle' => ['<path fill="white" ' . $rectangle . '/>', ['Fill #ffffff 100 400 300 500']];
        yield 'a rectangle without a fill of its own is black' => ['<path ' . $rectangle . '/>', ['Fill #000000 100 400 300 500']];
        yield 'a transparent colour as it looks on paper' => ['<path fill="rgb(0%, 50%, 100%)" fill-opacity="0.5" ' . $rectangle . '/>', ['Fill #80bfff 100 400 300 500']];
        yield 'nearly transparent' => ['<path fill="black" fill-opacity="0.2" ' . $rectangle . '/>', []];
        yield 'a pattern' => ['<path fill="url(#pattern-0)" ' . $rectangle . '/>', []];
        yield 'a fill and the stroke on it' => ['<path fill="white" stroke="black" stroke-width="2" d="M 100 400 L 300 400 L 300 500 L 100 500"/>', ['Fill #ffffff 100 400 300 500', 'Line #000000 99 399 301 401', 'Line #000000 299 399 301 501', 'Line #000000 99 499 301 501']];
        yield 'a filled line' => ['<path fill="black" d="M 100 400 L 300 400 L 300 402 L 100 402 Z"/>', ['Line #000000 100 400 300 402']];
        yield 'a filled shape as thin as a line' => ['<path fill="black" d="M 100 400 L 300 400 L 300 402 Z"/>', ['Line #000000 100 400 300 402']];
        yield 'a filled spot too small for a line' => ['<path fill="black" d="M 100 400 L 102 400 L 102 402 L 100 402 Z"/>', []];
        yield 'every rectangle of a path' => ['<path fill="red" style="fill:#ff0000" d="M 100 400 L 200 400 L 200 500 L 100 500 Z M 300 400 L 400 400 L 400 500 L 300 500 Z"/>', ['Fill #ff0000 100 400 200 500', 'Fill #ff0000 300 400 400 500']];
        yield 'a rectangle of curves that run straight' => ['<path fill="white" d="M 100 400 C 100 400 150 400 300 400 C 300 400 300 450 300 500 C 300 500 100 500 100 500 C 100 450 100 400 100 400 Z"/>', ['Fill #ffffff 100 400 300 500']];
        yield 'a frame as one path with a hole' => ['<path fill="black" fill-rule="evenodd" d="M 100 400 L 300 400 L 300 500 L 100 500 Z M 101 401 L 299 401 L 299 499 L 101 499 Z"/>', ['Line #000000 100 400 300 401', 'Line #000000 100 499 300 500', 'Line #000000 100 401 101 499', 'Line #000000 299 401 300 499']];
        yield 'a frame as one path with a hole, the rule in the style attribute' => ['<path style="fill:black;fill-rule:evenodd" d="M 100 400 L 300 400 L 300 500 L 100 500 Z M 101 401 L 299 401 L 299 499 L 101 499 Z"/>', ['Line #000000 100 400 300 401', 'Line #000000 100 499 300 500', 'Line #000000 100 401 101 499', 'Line #000000 299 401 300 499']];
        yield 'a frame whose inner rectangle runs the other way round' => ['<path fill="black" d="M 100 400 L 300 400 L 300 500 L 100 500 Z M 101 401 L 101 499 L 299 499 L 299 401 Z"/>', ['Line #000000 100 400 300 401', 'Line #000000 100 499 300 500', 'Line #000000 100 401 101 499', 'Line #000000 299 401 300 499']];
        yield 'a rectangle in another that runs the same way round' => ['<path fill="black" d="M 100 400 L 300 400 L 300 500 L 100 500 Z M 110 410 L 290 410 L 290 490 L 110 490 Z"/>', ['Fill #000000 100 400 300 500', 'Fill #000000 110 410 290 490']];
        yield 'a rectangle in the hole of another' => ['<path fill="black" fill-rule="evenodd" d="M 150 430 L 200 430 L 200 450 L 150 450 Z M 100 400 L 300 400 L 300 500 L 100 500 Z M 101 401 L 299 401 L 299 499 L 101 499 Z"/>', ['Line #000000 100 400 300 401', 'Line #000000 100 499 300 500', 'Line #000000 100 401 101 499', 'Line #000000 299 401 300 499', 'Fill #000000 150 430 200 450']];
        yield 'a hole beside a rectangle of the same path' => ['<path fill="black" fill-rule="evenodd" d="M 100 400 L 200 400 L 200 500 L 100 500 Z M 200 400 L 300 400 L 300 500 L 200 500 Z M 200 400 L 300 400 L 300 500 L 200 500 Z"/>', ['Fill #000000 100 400 200 500']];
        yield 'a rectangle element' => ['<rect x="100" y="400" width="200" height="100" fill="black"/>', ['Fill #000000 100 400 300 500']];
        yield 'a rectangle element, moved' => ['<rect x="100" y="400" width="200" height="100" fill="black" transform="matrix(1, 0, 0, 1, 10, 20)"/>', ['Fill #000000 110 420 310 520']];
        yield 'a rectangle element, slanted' => ['<rect x="100" y="400" width="200" height="100" fill="black" transform="matrix(1, 0.5, 0, 1, 0, 0)"/>', []];
        yield 'a rectangle element under a transform that is no matrix' => ['<rect x="100" y="400" width="200" height="100" fill="black" transform="scale(2)"/>', []];
        yield 'a rectangle element without a height' => ['<rect x="100" y="400" width="200" height="0" fill="black"/>', []];
        yield 'a rectangle element of a pattern' => ['<rect x="100" y="400" width="200" height="100" fill="url(#pattern-1)"/>', []];
        yield 'a rectangle element cut to a rectangle and to the page' => [self::clipped('<path d="M 100 400 L 900 400 L 900 500 L 100 500 Z M 100 400 "/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), ['Fill #000000 100 400 595 500']];
        yield 'a rectangle element cut to a rectangle element' => [self::clipped('<rect x="100" y="400" width="200" height="100"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), ['Fill #000000 100 400 300 500']];
        yield 'a rectangle element cut to a triangle' => [self::clipped('<path d="M 100 400 L 300 400 L 300 500 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to two rectangles' => [self::clipped('<path d="M 100 400 L 200 400 L 200 500 L 100 500 Z M 250 400 L 300 400 L 300 500 L 250 500 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to two rectangles in two paths' => [self::clipped('<path d="M 100 400 L 200 400 L 200 500 L 100 500 Z"/><path d="M 250 400 L 300 400 L 300 500 L 250 500 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to a circle' => [self::clipped('<path d="M 100 400 C 100 300 200 300 200 400 C 200 500 100 500 100 400 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to a rectangle and a circle' => [self::clipped('<path d="M 100 400 L 200 400 L 200 500 L 100 500 Z M 300 400 C 300 300 400 300 400 400 C 400 500 300 500 300 400 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to a slanted rectangle' => [self::clipped('<path transform="matrix(1, 0.5, 0, 1, 0, 0)" d="M 100 400 L 200 400 L 200 500 L 100 500 Z"/>', '<rect x="-50" y="-50" width="900" height="1000" fill="black"/>'), []];
        yield 'a rectangle element cut to a clip path that is not there' => ['<g clip-path="url(#nowhere)"><rect x="100" y="400" width="200" height="100" fill="black"/></g>', []];
        yield 'a rectangle element seen through a mask' => ['<g mask="url(#mask-0)"><rect x="100" y="400" width="200" height="100" fill="black"/></g>', []];
        yield 'a stroke of curves that run straight' => ['<path fill="none" stroke="black" stroke-width="2" d="M 100 400 C 100 400 150 400 300 400"/>', ['Line #000000 99 399 301 401']];
        yield 'a rectangle with round corners' => ['<path fill="white" d="M 105 400 L 295 400 C 298 400 300 402 300 405 L 300 495 C 300 498 298 500 295 500 L 105 500 C 102 500 100 498 100 495 L 100 405 C 100 402 102 400 105 400 Z"/>', []];
        yield 'a triangle' => ['<path fill="black" d="M 100 400 L 300 400 L 300 500 Z"/>', []];
        yield 'a rectangle under a slanted matrix' => ['<path fill="black" transform="matrix(0.9, 0.1, -0.1, 0.9, 0, 0)" ' . $rectangle . '/>', []];
        yield 'a rectangle under a quarter turn' => ['<path fill="black" transform="matrix(0, 1, 1, 0, 0, 0)" ' . $rectangle . '/>', ['Fill #000000 400 100 500 300']];
        yield 'a transform that is no matrix' => ['<path fill="black" transform="rotate(90)" ' . $rectangle . '/>', []];
        yield 'in a group with a transform' => ['<g transform="matrix(1, 0, 0, 1, 0, 0)"><path fill="black" ' . $rectangle . '/></g>', []];
        yield 'behind a clip path' => ['<g clip-path="url(#clip-9)"><path fill="black" ' . $rectangle . '/></g>', ['Fill #000000 100 450 150 500']];
        yield 'partly outside the page' => ['<path fill="black" d="M 500 800 L 700 800 L 700 900 L 500 900 Z"/>', ['Fill #000000 500 800 595 842']];
    }

    /**
     * @param list<string> $expectedShapes
     */
    #[DataProvider('providePaintedPaths')]
    public function testReadsThePaintedShapesOfAPath(string $path, array $expectedShapes): void
    {
        $clipPath = '<clipPath id="clip-9"><rect x="0" y="450" width="150" height="100"/></clipPath>';

        $shapes = (new SvgDrawingReader())->readDrawnShapes($this->svg($path, $clipPath), 0)->paintedShapes;

        self::assertSame($expectedShapes, array_map(
            fn(PaintedShape $shape): string => implode(' ', [$shape->kind->name, $shape->colour, ...array_map(round(...), $this->sidesOf($shape))]),
            $shapes,
        ));
    }

    public function testAPathWithMorePiecesThanTheLimitLeavesThePageWithoutPaintedShapes(): void
    {
        // The pieces above the page paint nothing, but whether one behind the limit does is not known.
        $pieces = 'd="M 100 400 L 300 400' . str_repeat(' M 100 -400 L 300 -400', 4) . '"/>';

        foreach (['<path stroke="black" stroke-width="1" fill="none" ', '<path fill="black" '] as $path) {
            $svg = $this->svg($path . $pieces . '<rect x="100" y="500" width="200" height="100" fill="black"/>');

            self::assertCount(str_contains($path, 'stroke') ? 2 : 1, (new SvgDrawingReader(maxDrawnPathsPerPage: 5))->readDrawnShapes($svg, 0)->paintedShapes, $path);
            self::assertSame([], (new SvgDrawingReader(maxDrawnPathsPerPage: 4))->readDrawnShapes($svg, 0)->paintedShapes, $path);
        }
    }

    public function testAPathWithMoreHolesThanTheLimitLeavesThePageWithoutPaintedShapes(): void
    {
        $rectangle = 'M 100 -300 L 300 -300 L 300 -200 L 100 -200 Z';
        $holes = implode('', array_map(static fn(int $left): string => sprintf(' M %1$d -290 L %2$d -290 L %2$d -210 L %1$d -210 Z', $left, $left + 5), [110, 130, 150]));
        $onThePage = '<rect x="100" y="500" width="200" height="100" fill="black"/>';
        $shapeCountOf = fn(string $path, int $limit): int => count((new SvgDrawingReader(maxDrawnPathsPerPage: $limit))
            ->readDrawnShapes($this->svg('<path fill="black" fill-rule="evenodd" d="' . $path . '"/>' . $onThePage), 0)->paintedShapes);

        // Three holes leave six pieces; three times the same rectangle leaves one.
        self::assertSame([1, 0], [$shapeCountOf($rectangle . $holes, 6), $shapeCountOf($rectangle . $holes, 5)]);
        self::assertSame([1, 0], [$shapeCountOf(str_repeat($rectangle, 3), 3), $shapeCountOf(str_repeat($rectangle, 3), 2)]);
    }

    public function testTheRectanglesOfAllPathsCountForTheLimitEvenIfTheirHolesLeaveNothing(): void
    {
        // Twice the same rectangle in an even-odd path paints nothing.
        $path = '<path fill="black" fill-rule="evenodd" d="' . str_repeat('M 100 400 L 300 400 L 300 500 L 100 500 Z ', 2) . '"/>';
        $svg = $this->svg(str_repeat($path, 3) . '<rect x="100" y="500" width="200" height="100" fill="black"/>');

        self::assertCount(1, (new SvgDrawingReader(maxDrawnPathsPerPage: 6))->readDrawnShapes($svg, 0)->paintedShapes);
        self::assertSame([], (new SvgDrawingReader(maxDrawnPathsPerPage: 5))->readDrawnShapes($svg, 0)->paintedShapes);
    }

    public function testTheTintedGroundOfAPageIsAPaintedShape(): void
    {
        $shapes = (new SvgDrawingReader())->readDrawnShapes((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bs-budget-2027-page-13.svg'), 0)->paintedShapes;

        self::assertSame(['Fill', '#9cb3c3'], [$shapes[0]->kind->name, $shapes[0]->colour]);
        self::assertEqualsWithDelta([0.0, 0.46, 594.55, 841.32], [$shapes[0]->box->left, $shapes[0]->box->top, $shapes[0]->box->right, $shapes[0]->box->bottom], 0.01);
    }

    public function testAPageWithMorePaintedShapesThanTheLimitHasNone(): void
    {
        // Thin white lines count for no other limit.
        $svg = $this->svg('<path fill="white" d="' . str_repeat('M 100 400 L 300 400 L 300 401 L 100 401 Z ', 4) . '"/><path fill="white" d="M 100 500 L 300 500 L 300 501 L 100 501 Z"/>');

        self::assertCount(5, (new SvgDrawingReader(maxDrawnPathsPerPage: 5))->readDrawnShapes($svg, 0)->paintedShapes);
        self::assertSame([], (new SvgDrawingReader(maxDrawnPathsPerPage: 4))->readDrawnShapes($svg, 0)->paintedShapes);
        self::assertSame([], (new SvgDrawingReader(maxDrawnPathsPerPage: 3))->readDrawnShapes($svg, 0)->paintedShapes);

        $withAnImage = str_replace(['<defs>', '</svg>'], ['<defs>' . $this->imageDefinition('source-7', 400, 300), $this->imageUse('source-7', 100.0, 100.0, 0.5) . '</svg>'], $svg);

        self::assertCount(6, (new SvgDrawingReader(maxDrawnPathsPerPage: 6))->readDrawnShapes($withAnImage, 0)->paintedShapes);
        self::assertSame([], (new SvgDrawingReader(maxDrawnPathsPerPage: 4))->readDrawnShapes($withAnImage, 0)->paintedShapes);
    }

    public function testReadDrawingGivesTheDrawnGridsInPixels(): void
    {
        $grids = (new SvgDrawingReader())->readDrawing((string) file_get_contents(__DIR__ . '/../../fixtures/svg/ag-zofingen-er-page-15.svg'), 14)->grids;

        self::assertCount(1, $grids);
        self::assertSame(14, $grids[0]->pageIndex);
        $pixels = SvgDrawingReader::PIXELS_PER_POINT;
        self::assertEqualsWithDelta([85.0 * $pixels, 102.0 * $pixels, 556.0 * $pixels, 766.0 * $pixels], [$grids[0]->left(), $grids[0]->top(), $grids[0]->right(), $grids[0]->bottom()], $pixels);
        self::assertEqualsWithDelta([595.0 * $pixels, 842.0 * $pixels], [$grids[0]->sheetWidth, $grids[0]->sheetHeight], $pixels);
    }

    public function testPlacedImagesAreShapesWithoutAColour(): void
    {
        $shapes = [
            ...$this->paintedShapesOf('gr-24.1391.01-page-9.svg'),
            ...$this->paintedShapesOf('slides-cs231n-page-3.svg'),
        ];
        $images = array_filter($shapes, static fn(PaintedShape $shape): bool => $shape->kind === PaintedShapeKind::Image);

        self::assertCount(1 + count((new SvgDrawingReader())->readDrawing($this->fixture('slides-cs231n-page-3.svg'), 0)->placedImages), $images, 'the images inside placed groups too');
        self::assertSame([null], array_values(array_unique(array_map(static fn(PaintedShape $image): ?string => $image->colour, $images))));
    }

    /**
     * @return iterable<string, array{string, int, int, string}> the graphics, the rules and a checksum of both, of the
     *                                                           commit d4527b5, before the reader saw painted shapes
     */
    public static function provideReadingsOfTheRecordedPages(): iterable
    {
        yield 'ag-zofingen-er-page-15' => ['ag-zofingen-er-page-15.svg', 0, 360, '12d0af16'];
        yield 'anfrage-24.5111.02-page-2' => ['anfrage-24.5111.02-page-2.svg', 0, 43, '54b16a2e'];
        yield 'arxiv-attention-page-1' => ['arxiv-attention-page-1.svg', 0, 2, '7193f1a6'];
        yield 'bl-afp-2027-2030-page-11' => ['bl-afp-2027-2030-page-11.svg', 0, 0, '8ab64efa'];
        yield 'bl-afp-2027-2030-page-137' => ['bl-afp-2027-2030-page-137.svg', 0, 117, 'b6655aff'];
        yield 'bl-afp-2027-2030-page-18' => ['bl-afp-2027-2030-page-18.svg', 3, 22, 'fccccb05'];
        yield 'bl-afp-2027-2030-page-211' => ['bl-afp-2027-2030-page-211.svg', 0, 118, '9edfb9cc'];
        yield 'bl-afp-2027-2030-page-405' => ['bl-afp-2027-2030-page-405.svg', 0, 44, 'd45470d8'];
        yield 'bl-afp-2027-2030-page-406' => ['bl-afp-2027-2030-page-406.svg', 0, 43, '86d72979'];
        yield 'bl-afp-2027-2030-page-76' => ['bl-afp-2027-2030-page-76.svg', 1, 36, '3964c48d'];
        yield 'bl-afp-2027-2030-page-8' => ['bl-afp-2027-2030-page-8.svg', 0, 467, '12a8c660'];
        yield 'bs-budget-2027-page-17' => ['bs-budget-2027-page-17.svg', 1, 36, '009b0445'];
        yield 'bs-budget-2027-page-313' => ['bs-budget-2027-page-313.svg', 2, 107, '442be9af'];
        yield 'bs-fkom-budget-2027-page-43' => ['bs-fkom-budget-2027-page-43.svg', 0, 62, '0878c413'];
        yield 'bs-fkom-budget-2027-page-9' => ['bs-fkom-budget-2027-page-9.svg', 0, 199, '9bab65e7'];
        yield 'ch-efk-whistleblowing-page-1' => ['ch-efk-whistleblowing-page-1.svg', 1, 20, '40684748'];
        yield 'ch-sz-stipendium-form-page-3' => ['ch-sz-stipendium-form-page-3.svg', 1, 371, 'e4f01d68'];
        yield 'de-karlsruhe-ns-page-1' => ['de-karlsruhe-ns-page-1.svg', 0, 50, '62392454'];
        yield 'de-skript-ulm-page-42' => ['de-skript-ulm-page-42.svg', 2, 12, '77ff1bc3'];
        yield 'gr-23.5237.03-page-16' => ['gr-23.5237.03-page-16.svg', 0, 12, '2d4d3f94'];
        yield 'gr-23.5237.03-page-17' => ['gr-23.5237.03-page-17.svg', 0, 27, '4957c802'];
        yield 'gr-23.5237.03-synopse-page-11' => ['gr-23.5237.03-synopse-page-11.svg', 0, 37, '6485e790'];
        yield 'gr-23.5237.03-synopse-page-12' => ['gr-23.5237.03-synopse-page-12.svg', 0, 26, 'b9359597'];
        yield 'gr-23.5237.03-synopse-page-24' => ['gr-23.5237.03-synopse-page-24.svg', 1, 62, 'e10a5f6b'];
        yield 'gr-24.1391.01-page-13' => ['gr-24.1391.01-page-13.svg', 0, 22, 'b0a18114'];
        yield 'gr-24.1391.01-page-8' => ['gr-24.1391.01-page-8.svg', 2, 74, '392353f7'];
        yield 'gr-24.1391.01-page-9' => ['gr-24.1391.01-page-9.svg', 2, 48, '8e69e8d3'];
        yield 'gr-24.1692.01-page-17' => ['gr-24.1692.01-page-17.svg', 0, 19, 'e3c4c542'];
        yield 'gr-24.1692.01-page-29' => ['gr-24.1692.01-page-29.svg', 0, 31, 'dba660e8'];
        yield 'gr-24.1692.01-page-30' => ['gr-24.1692.01-page-30.svg', 0, 30, 'e777c77f'];
        yield 'gr-24.1692.01-page-31' => ['gr-24.1692.01-page-31.svg', 0, 10, '3ff6660d'];
        yield 'gr-24.1692.01-page-38' => ['gr-24.1692.01-page-38.svg', 0, 81, '582ba559'];
        yield 'gr-25.0711.01-page-17' => ['gr-25.0711.01-page-17.svg', 3, 65, '46cd4bc4'];
        yield 'gr-25.0711.01-page-18' => ['gr-25.0711.01-page-18.svg', 0, 18, '5aff8a8b'];
        yield 'gr-25.1220.01-page-4' => ['gr-25.1220.01-page-4.svg', 1, 1, 'a09afba7'];
        yield 'gr-25.2044.01-page-6' => ['gr-25.2044.01-page-6.svg', 1, 10, '041ac19a'];
        yield 'gr-26.0645.01-page-42' => ['gr-26.0645.01-page-42.svg', 0, 5, '3ec749e2'];
        yield 'gr-26.0645.01-page-47' => ['gr-26.0645.01-page-47.svg', 0, 1, '97274309'];
        yield 'gr-26.0720.01-bvb-gb-page-14' => ['gr-26.0720.01-bvb-gb-page-14.svg', 0, 1, 'bf5c4c1d'];
        yield 'gr-26.0720.01-bvb-gb-page-18' => ['gr-26.0720.01-bvb-gb-page-18.svg', 1, 49, '273185c1'];
        yield 'gr-26.1326.01-page-11' => ['gr-26.1326.01-page-11.svg', 0, 54, 'ec4e61ec'];
        yield 'gr-26.1326.01-page-12' => ['gr-26.1326.01-page-12.svg', 0, 19, 'fbdb8424'];
        yield 'gr-26.1574.01-page-10' => ['gr-26.1574.01-page-10.svg', 1, 327, '0df822ea'];
        yield 'gr-26.5190.01-page-24' => ['gr-26.5190.01-page-24.svg', 1, 14, 'c687d377'];
        yield 'gr-26.5225.02-page-2' => ['gr-26.5225.02-page-2.svg', 0, 49, '10181baf'];
        yield 'gr-26.5225.02-page-3' => ['gr-26.5225.02-page-3.svg', 0, 75, 'eeafc4fb'];
        yield 'gr-26.5225.02-page-4' => ['gr-26.5225.02-page-4.svg', 0, 10, 'b6e4896a'];
        yield 'gr-26.5225.02-page-5' => ['gr-26.5225.02-page-5.svg', 0, 38, '31a5fc71'];
        yield 'made-up-organigram-rows' => ['made-up-organigram-rows.svg', 1, 9, 'ec1f4c1f'];
        yield 'made-up-organigram-tree' => ['made-up-organigram-tree.svg', 1, 6, 'bbdf90d8'];
        yield 'made-up-plan-with-marks' => ['made-up-plan-with-marks.svg', 1, 0, '72ed487f'];
        yield 'newsletter-nhcf-page-4' => ['newsletter-nhcf-page-4.svg', 1, 1, '65c8c2c6'];
        yield 'newsletter-nhcf-page-7' => ['newsletter-nhcf-page-7.svg', 1, 1, '93497019'];
        yield 'newsletter-nhcf-page-8' => ['newsletter-nhcf-page-8.svg', 1, 0, 'd450e20a'];
        yield 'planning-report-page-52-column-rule' => ['planning-report-page-52-column-rule.svg', 0, 7, 'eecd164c'];
        yield 'ratschlag-25.0711.01-page-11' => ['ratschlag-25.0711.01-page-11.svg', 1, 91, '536b8237'];
        yield 'ratschlag-25.0711.01-page-12' => ['ratschlag-25.0711.01-page-12.svg', 0, 33, 'cb911da9'];
        yield 'slides-cs231n-page-3' => ['slides-cs231n-page-3.svg', 1, 4, 'afc4e1d1'];
        yield 'thinkpython-page-225' => ['thinkpython-page-225.svg', 0, 31, 'f0593284'];
        yield 'w9-page-1' => ['w9-page-1.svg', 0, 153, '49526ba6'];
        yield 'zp-lebenslauf-page-4' => ['zp-lebenslauf-page-4.svg', 0, 14, '1275637d'];
    }

    #[DataProvider('provideReadingsOfTheRecordedPages')]
    public function testTheGraphicsAndTheRulesOfTheRecordedPagesStayAsTheyAre(string $name, int $graphicCount, int $ruleCount, string $checksum): void
    {
        $graphics = (new SvgDrawingReader())->readDrawing($this->fixture($name), 0)->regions;
        $rules = (new SvgDrawingReader())->readRuledLines($this->fixture($name))->lines;

        self::assertCount($graphicCount, $graphics);
        self::assertCount($ruleCount, $rules);
        self::assertSame($checksum, hash('crc32b', (string) json_encode($this->withRoundedNumbers([$graphics, $rules]))));
    }

    /**
     * @return iterable<string, array{string, list<array{float, float, float, float}>}> the path and the boxes of its light slanted lines
     */
    public static function provideLightSlantedLines(): iterable
    {
        $stroke = static fn(string $colour, string $path, string $more = ''): string => sprintf('<path fill="none" stroke-width="1" stroke="%s" %s d="%s"/>', $colour, $more, $path);
        $light = 'rgb(91%, 91%, 91%)';

        yield 'one line' => [$stroke($light, 'M 10 20 L 50 60'), [[10.0, 20.0, 50.0, 60.0]]];
        yield 'two lines in one path' => [$stroke($light, 'M 10 20 L 50 60 M 100 20 L 80 60'), [[10.0, 20.0, 50.0, 60.0], [80.0, 20.0, 100.0, 60.0]]];
        yield 'a line that turns' => [$stroke($light, 'M 10 20 L 50 20 L 60 60'), [[10.0, 20.0, 60.0, 60.0]]];
        yield 'placed by a matrix' => [$stroke($light, 'M 10 20 L 50 60', 'transform="matrix(1, 0, 0, 1, 5, 7)"'), [[15.0, 27.0, 55.0, 67.0]]];
        yield 'cut to its clip path' => [self::clipped('<path d="M 0 0 L 30 0 L 30 100 L 0 100 Z"/>', $stroke($light, 'M 10 20 L 50 60')), [[10.0, 20.0, 30.0, 60.0]]];
        yield 'outside its clip path' => [self::clipped('<path d="M 60 0 L 90 0 L 90 100 L 60 100 Z"/>', $stroke($light, 'M 10 20 L 50 60')), []];
        yield 'cut to the page' => [$stroke($light, 'M 580 820 L 620 860'), [[580.0, 820.0, 595.2, 841.92]]];
        yield 'outside the page' => [$stroke($light, 'M 600 20 L 620 60'), []];
        yield 'a frame' => [$stroke($light, 'M 10 20 L 50 20 L 50 60 L 10 60 Z'), []];
        yield 'white' => [$stroke('rgb(100%, 100%, 100%)', 'M 10 20 L 50 60'), []];
        yield 'nearly transparent' => [$stroke($light, 'M 10 20 L 50 60', 'stroke-opacity="0.1"'), []];
        yield 'dark, one of the boxes' => [$stroke('rgb(50%, 50%, 50%)', 'M 10 20 L 50 60'), []];
    }

    /**
     * @param list<array{float, float, float, float}> $expected
     */
    #[DataProvider('provideLightSlantedLines')]
    public function testReadsTheLightSlantedLinesThatAreNoPartOfAGraphic(string $path, array $expected): void
    {
        $shapes = (new SvgDrawingReader())->readDrawnShapes($this->svg($path), 0);

        self::assertSame($expected, array_map(static fn(DrawingBox $box): array => [$box->left, $box->top, $box->right, $box->bottom], $shapes->lightSlantedLines));
        self::assertCount(str_contains($path, '50%') ? 1 : 0, $shapes->boxes);
    }

    public function testKeepsNoMoreLightSlantedLinesThanTheLimit(): void
    {
        $lines = str_repeat('<path fill="none" stroke="rgb(91%, 91%, 91%)" d="M 10 20 L 50 60 M 100 20 L 80 60"/>', 3);

        self::assertCount(5, (new SvgDrawingReader(maxDrawnPathsPerPage: 5))->readDrawnShapes($this->svg($lines), 0)->lightSlantedLines);
    }

    /**
     * @return list<PaintedShape>
     */
    private function paintedShapesOf(string $fixture): array
    {
        return (new SvgDrawingReader())->readDrawnShapes($this->fixture($fixture), 0)->paintedShapes;
    }

    /**
     * @return array{float, float, float, float} left, top, right and bottom
     */
    private function sidesOf(PaintedShape $shape): array
    {
        return [$shape->box->left, $shape->box->top, $shape->box->right, $shape->box->bottom];
    }

    /**
     * The value with every number to one decimal and every object as an array of its public properties.
     */
    private function withRoundedNumbers(mixed $value): mixed
    {
        return match (true) {
            is_float($value) => round($value, 1) + 0.0,
            is_array($value) => array_map($this->withRoundedNumbers(...), $value),
            is_object($value) => array_map($this->withRoundedNumbers(...), get_object_vars($value)),
            default => $value,
        };
    }

    /**
     * Page 4 of 25.1220.01 (a table as a picture, cut to clip-0 and placed as source-5) with more definitions and with
     * something drawn before everything else.
     */
    private function recordedPageWith(string $definitions, string $body): string
    {
        return str_replace('</defs>', $definitions . '</defs>' . $body, $this->fixture('gr-25.1220.01-page-4.svg'));
    }

    /**
     * @param list<PlacedImage> $images
     *
     * @return list<array{int, int}> width and height of every image in pixels
     */
    private function pixelSizes(array $images): array
    {
        return array_map(static fn(PlacedImage $image): array => [$image->widthPixels, $image->heightPixels], $images);
    }

    /**
     * @param list<RuledLine> $lines
     *
     * @return list<float> the positions of the lines, rounded to whole pixels, ascending and each once
     */
    private function roundedPositions(array $lines): array
    {
        $positions = array_values(array_unique(array_map(static fn(RuledLine $line): float => round($line->position), $lines)));
        sort($positions);

        return $positions;
    }

    private static function clipped(string $clipPath, string $body): string
    {
        return '<defs><clipPath id="clip-8">' . $clipPath . '</clipPath></defs><g clip-path="url(#clip-8)">' . $body . '</g>';
    }

    private function svg(string $body, string $defs = '', string $viewBox = '0 0 595.2 841.92'): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="595.2pt" height="841.92pt" viewBox="' . $viewBox . '">'
            . '<defs>' . $defs . '</defs>' . $body . '</svg>';
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $name);
    }
}
