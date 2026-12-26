<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\GraphicRegionFilter;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Whether the text of a region stands on the background shapes the region is made of. One region in the middle of page 1
 * (400 to 700 from the top, 90 to 700 from the left); positions in pdftohtml pixels.
 */
final class GraphicRegionFilterBackgroundsTest extends TestCase
{
    private const WHOLE_REGION = ['top' => 400.0, 'left' => 90.0, 'bottom' => 700.0, 'right' => 700.0];

    public function testTextOnAPanelStandsOnABackground(): void
    {
        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], $this->threeLinesInTheRegion()));
    }

    public function testARegionWithoutBackgroundBoxesNeverStandsUnderText(): void
    {
        self::assertFalse($this->standsUnderText([], $this->threeLinesInTheRegion()));
    }

    public function testARegionJoinedByConnectorsNeverStandsUnderText(): void
    {
        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], $this->threeLinesInTheRegion()));
        self::assertFalse($this->standsUnderText([self::WHOLE_REGION], $this->threeLinesInTheRegion(), isJoinedByConnectors: true));
    }

    public function testLabelsBesideTheBarsOfAChartDoNotStandOnThem(): void
    {
        $bars = array_map(
            static fn(float $left): array => ['top' => 450.0, 'left' => $left, 'bottom' => 650.0, 'right' => $left + 40.0],
            [150.0, 250.0, 350.0, 450.0],
        );
        // Left of the first bar and under the bars; each label reaches a little into a bar, as on a real chart.
        $labels = [
            $this->line('40', 460.0, 130.0, 160.0),
            $this->line('–15', 600.0, 130.0, 160.0),
            $this->line('Sicherheit Bildung', 645.0, 150.0, 290.0),
        ];

        self::assertFalse($this->standsUnderText($bars, $labels));
    }

    public function testMostOfTheTextMustStandOnTheBackgrounds(): void
    {
        $upperHalf = [['bottom' => 550.0] + self::WHOLE_REGION];

        self::assertFalse($this->standsUnderText($upperHalf, [$this->line(str_repeat('a', 85), 450.0), $this->line(str_repeat('b', 15), 600.0)]));
        self::assertTrue($this->standsUnderText($upperHalf, [$this->line(str_repeat('a', 95), 450.0), $this->line(str_repeat('b', 5), 600.0)]));
    }

    public function testALineAcrossTwoTintedCellsStandsOnBoth(): void
    {
        $cells = [['right' => 395.0] + self::WHOLE_REGION, ['left' => 395.0] + self::WHOLE_REGION];

        self::assertTrue($this->standsUnderText($cells, [$this->line('Geltendes Recht Neues Recht', 500.0, 100.0, 690.0)]));
    }

    public function testCellsDrawnTwiceAreCountedOnce(): void
    {
        $cell = ['left' => 100.0, 'right' => 300.0] + self::WHOLE_REGION;

        self::assertFalse($this->standsUnderText([$cell, $cell, $cell, $cell], [$this->line('Geltendes Recht', 500.0, 100.0, 600.0)]));
    }

    /**
     * Backgrounds under a line that lies 500 to 520 from the top and 100 to 600 from the left.
     *
     * @return iterable<string, array{list<array{top: float, left: float, bottom: float, right: float}>, bool}>
     */
    public static function overlappingBackgrounds(): iterable
    {
        $box = static fn(float $top, float $left, float $bottom, float $right): array => ['top' => $top, 'left' => $left, 'bottom' => $bottom, 'right' => $right];

        yield 'side by side, together 60 % of the line' => [[$box(400.0, 100.0, 700.0, 350.0), $box(400.0, 250.0, 700.0, 400.0)], false];
        yield 'side by side, together 80 % of the line' => [[$box(400.0, 100.0, 700.0, 350.0), $box(400.0, 250.0, 700.0, 500.0)], true];
        yield 'one above the other, together 60 % of the line' => [[$box(400.0, 90.0, 510.0, 700.0), $box(504.0, 90.0, 512.0, 700.0)], false];
        yield 'one above the other, together all of the line' => [[$box(400.0, 90.0, 512.0, 700.0), $box(508.0, 90.0, 700.0, 700.0)], true];
        yield 'one inside the other, 60 % of the line' => [[$box(400.0, 100.0, 700.0, 400.0), $box(505.0, 150.0, 515.0, 350.0)], false];
        yield 'apart in height, together 60 % of the line' => [[$box(400.0, 90.0, 506.0, 700.0), $box(514.0, 90.0, 700.0, 700.0)], false];
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    #[DataProvider('overlappingBackgrounds')]
    public function testBackgroundsThatOverlapCoverTheirUnion(array $backgroundBoxes, bool $isCovered): void
    {
        self::assertSame($isCovered, $this->standsUnderText($backgroundBoxes, [$this->line('Geltendes Recht', 500.0, 100.0, 600.0, height: 20.0)]));
    }

    public function testAHeadingMadeOfTheLinesOfTheRegionIsItsText(): void
    {
        $heading = TextBlock::heading('Be a Rockefeller', 1, null);

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [$this->block($heading, new FlowBounds(500.0, 100.0, 520.0, 400.0))]));
        self::assertFalse(
            $this->standsUnderText([self::WHOLE_REGION], [$this->block($heading, new FlowBounds(390.0, 100.0, 410.0, 400.0))]),
            'half of the heading lies above the region, which holds no text then',
        );
    }

    public function testATableInsideTheRegionIsItsText(): void
    {
        $table = TextBlock::table([new TableRow([new TableCell('Phase'), new TableCell('Machbarkeitsstudie')])]);

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [$this->block($table, new FlowBounds(450.0, 100.0, 600.0, 690.0))]));
    }

    public function testABlockHalfOutsideTheRegionDoesNotCount(): void
    {
        $longHeading = $this->block(TextBlock::heading(str_repeat('Fliesstext ', 20), 1, null), new FlowBounds(390.0, 100.0, 410.0, 400.0));

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [...$this->threeLinesInTheRegion(), $longHeading]));
    }

    public function testALineOutsideTheRegionDoesNotCount(): void
    {
        $longLine = $this->line(str_repeat('Fliesstext ', 20), 300.0);

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [...$this->threeLinesInTheRegion(), $longLine]));
    }

    public function testTextOfAnotherPageDoesNotCount(): void
    {
        $lineOfTheNextPage = FlowItem::ofLine(LayoutBuilder::line('Text der nächsten Seite', 500.0), 1, LayoutBuilder::PAGE_HEIGHT);

        self::assertFalse($this->standsUnderText([self::WHOLE_REGION], [$lineOfTheNextPage]));
    }

    public function testARegionWithoutTextDoesNotStandUnderText(): void
    {
        self::assertFalse($this->standsUnderText([self::WHOLE_REGION], [
            $this->line('Text über dem Bild', 300.0),
            $this->line('Text unter dem Bild', 800.0),
            $this->block(TextBlock::heading('Ohne Ort', 1, null), null),
        ]));
    }

    public function testALineWithoutHeightIsDecidedByItsCentre(): void
    {
        $leftHalf = [['right' => 395.0] + self::WHOLE_REGION];

        self::assertTrue($this->standsUnderText($leftHalf, [$this->line('Nullzeile', 500.0, 100.0, 300.0, height: 0.0)]));
        self::assertFalse($this->standsUnderText($leftHalf, [$this->line('Nullzeile', 500.0, 500.0, 600.0, height: 0.0)]));
    }

    public function testABlockWithoutHeightIsHeldByItsCentre(): void
    {
        $heading = $this->block(TextBlock::heading('Be a Rockefeller', 1, null), new FlowBounds(500.0, 100.0, 500.0, 400.0));

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [$heading]));
    }

    public function testABlockWithoutHeightOutsideTheRegionDoesNotCount(): void
    {
        $longHeading = $this->block(TextBlock::heading(str_repeat('Fliesstext ', 20), 1, null), new FlowBounds(300.0, 100.0, 300.0, 400.0));

        self::assertTrue($this->standsUnderText([self::WHOLE_REGION], [...$this->threeLinesInTheRegion(), $longHeading]));
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     * @param list<FlowItem>                                                    $items
     */
    private function standsUnderText(array $backgroundBoxes, array $items, bool $isJoinedByConnectors = false): bool
    {
        return GraphicRegionFilter::standsUnderText($this->region($backgroundBoxes, $isJoinedByConnectors), $items, LayoutBuilder::BODY_SIZE);
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    private function region(array $backgroundBoxes, bool $isJoinedByConnectors = false): VectorRegion
    {
        return new VectorRegion(0, 400.0, 90.0, 700.0, 700.0, 4, LayoutBuilder::PAGE_HEIGHT, backgroundBoxes: $backgroundBoxes, isJoinedByConnectors: $isJoinedByConnectors);
    }

    /**
     * @return list<FlowItem>
     */
    private function threeLinesInTheRegion(): array
    {
        return [$this->line('Giving with purpose', 450.0), $this->line('You do not have to', 500.0), $this->line('be a Rockefeller', 550.0)];
    }

    private function line(string $text, float $top, float $left = 100.0, float $right = 600.0, float $height = 15.0): FlowItem
    {
        return FlowItem::ofLine(LayoutBuilder::line($text, $top, left: $left, right: $right, height: $height), 0, LayoutBuilder::PAGE_HEIGHT);
    }

    private function block(TextBlock $block, ?FlowBounds $bounds): FlowItem
    {
        return FlowItem::ofBlock($block, 0, LayoutBuilder::PAGE_HEIGHT, $bounds);
    }
}
