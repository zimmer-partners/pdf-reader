<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\RotatedLabelReader;
use PdfReader\Structure\RotatedLabelVerdict;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Made-up pages that pin one guard of the verdicts each. The body text runs from 94 to 694; a label has letters 10 high and
 * stands, unless a test moves it, at 300 to 310 inside the body, from 250 down to 350.
 */
final class RotatedLabelGuardsTest extends TestCase
{
    public function testALabelWithAtLeastHalfOfItsBoxInsideAGraphicStaysOut(): void
    {
        $holdingMost = self::region(top: 290.0, left: 280.0, bottom: 500.0, right: 600.0, rasterOnly: true);
        $holdingHalf = self::region(top: 300.0, left: 280.0, bottom: 500.0, right: 600.0, rasterOnly: true);

        self::assertSame([RotatedLabelVerdict::InsideAGraphic], self::verdicts([self::word('Umsatz')], [$holdingMost]));
        self::assertSame([RotatedLabelVerdict::InsideAGraphic], self::verdicts([self::word('Umsatz')], [$holdingHalf]));
    }

    public function testALabelWithLessThanHalfOfItsBoxInsideAGraphicIsNotInsideIt(): void
    {
        $photo = self::region(top: 310.0, left: 280.0, bottom: 500.0, right: 600.0, rasterOnly: true);

        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [$photo]));
    }

    public function testTheSharesInsideTwoGraphicsAreNotAdded(): void
    {
        $above = self::region(top: 100.0, left: 280.0, bottom: 290.0, right: 600.0, rasterOnly: true);
        $below = self::region(top: 310.0, left: 280.0, bottom: 500.0, right: 600.0, rasterOnly: true);

        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [$above, $below]));
    }

    public function testAGraphicOfAnotherPageCountsForNothing(): void
    {
        $chart = self::region(top: 200.0, left: 280.0, bottom: 500.0, right: 600.0, pageIndex: 1);

        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [$chart]));
    }

    public function testALabelWithoutALetterStaysOut(): void
    {
        self::assertSame([RotatedLabelVerdict::WithoutALetter], self::verdicts([self::word('12 345.6 %')]));
    }

    public function testAStackOfThreeLinesStaysOut(): void
    {
        $lines = [
            self::word('Entwicklung', 0, left: 300.0),
            self::word('der Kosten', 1, left: 312.0),
            self::word('pro Jahr', 2, left: 324.0),
        ];

        self::assertSame([RotatedLabelVerdict::InARowOfLabels], self::verdicts($lines));
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts(array_slice($lines, 0, 2)));
    }

    /**
     * @param list<RotatedLabelVerdict> $expected
     */
    #[DataProvider('provideTwoLabels')]
    public function testTwoLabelsNearEachOtherThatStartOrEndAtTheSameHeightAreARow(RotatedWord $first, RotatedWord $second, array $expected): void
    {
        self::assertSame($expected, self::verdicts([$first, $second]));
    }

    /**
     * @return iterable<string, array{RotatedWord, RotatedWord, list<RotatedLabelVerdict>}>
     */
    public static function provideTwoLabels(): iterable
    {
        $row = [RotatedLabelVerdict::InARowOfLabels, RotatedLabelVerdict::InARowOfLabels];
        $apart = [RotatedLabelVerdict::Read, RotatedLabelVerdict::Read];
        $first = self::word('Umfang', 0);

        yield 'the same lower edge, 6 letter heights apart' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0), $row];
        yield 'the same lower edge, 40 letter heights apart' => [$first, self::word('Kosten', 1, left: 710.0, top: 280.0), $apart];
        yield 'the same upper edge' => [$first, self::word('Kosten', 1, left: 370.0, bottom: 320.0), $row];
        yield 'no common edge' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0, bottom: 320.0), $apart];
        yield 'edges half a letter height apart' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0, bottom: 355.0), $row];
        yield 'edges more than half a letter height apart' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0, bottom: 356.0), $apart];
        yield 'the common edge is measured in the smaller letters' => [$first, self::word('Kosten', 1, left: 320.0, top: 280.0, bottom: 354.0, width: 4.0), $apart];
        yield 'as far apart as a row allows' => [$first, self::word('Kosten', 1, left: 430.0, top: 280.0), $row];
        yield 'further apart than a row allows' => [$first, self::word('Kosten', 1, left: 431.0, top: 280.0), $apart];
        yield 'the distance is measured in the smaller letters' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0, width: 4.0), $apart];
        yield 'turned the other way' => [$first, self::word('Kosten', 1, left: 370.0, top: 280.0, direction: TextDirection::QuarterTurnRight), $row];
    }

    public function testALabelBesideALabelThatStaysOutForAnotherReasonIsPartOfItsRow(): void
    {
        self::assertSame(
            [RotatedLabelVerdict::InARowOfLabels, RotatedLabelVerdict::WithoutALetter],
            self::verdicts([self::word('Umfang', 0), self::word('2026', 1, left: 340.0)]),
        );
    }

    public function testALabelInsideTheBodyBesideAVectorGraphicStaysOut(): void
    {
        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Umsatz')], [self::region(left: 340.0)]));
        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Umsatz')], [self::region(left: 360.0)]), 'the bound itself');
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [self::region(left: 361.0)]), 'just beyond the bound');
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [self::region(left: 400.0)]));
    }

    public function testTheDistanceToAGraphicIsMeasuredAlongThePageToo(): void
    {
        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Umsatz')], [self::region(top: 390.0, left: 280.0)]));
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [self::region(top: 440.0, left: 280.0)]));
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Umsatz')], [self::region(top: 390.0, left: 350.0)]), 'from corner to corner');
    }

    public function testALabelInTheMarginBesideAVectorGraphicIsRead(): void
    {
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Überblick', left: 40.0)], [self::region(left: 60.0)]));
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Überblick', left: 700.0)], [self::region(left: 400.0, right: 690.0)]));
    }

    public function testALabelThatReachesIntoTheBodyIsNotInTheMargin(): void
    {
        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Überblick', left: 85.0)], [self::region(left: 105.0)]));
        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Überblick', left: 693.0)], [self::region(left: 400.0, right: 683.0)]));
    }

    public function testAnOutermostLineDoesNotMoveTheMargin(): void
    {
        $lines = [...LayoutBuilder::bodyLines(array_fill(0, 24, 'Ein Satz Text.'), 300.0), LayoutBuilder::line('Kopfzeile', 60.0, left: 20.0, right: 800.0)];

        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Überblick', left: 40.0)], [self::region(left: 60.0)], self::items($lines)));
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Überblick', left: 700.0)], [self::region(left: 400.0, right: 690.0)], self::items($lines)));
    }

    public function testAPageWithoutItemsHasNoMargin(): void
    {
        $textOfAnotherPage = [FlowItem::ofLine(LayoutBuilder::line('Text', 200.0), 1, LayoutBuilder::PAGE_HEIGHT)];

        self::assertSame([RotatedLabelVerdict::BesideAGraphic], self::verdicts([self::word('Umsatz', left: 40.0)], [self::region(left: 60.0)], $textOfAnotherPage));
    }

    public function testALabelBesideARasterImageIsRead(): void
    {
        self::assertSame([RotatedLabelVerdict::Read], self::verdicts([self::word('Foto: Keystone')], [self::region(left: 320.0, rasterOnly: true)]));
    }

    /**
     * @param list<VectorRegion> $graphics
     */
    #[DataProvider('provideGraphicsBesideAPhotoCredit')]
    public function testALabelIsTheCreditOfARasterImageThatStandsNearerThanTheVectorGraphic(array $graphics, RotatedLabelVerdict $expected): void
    {
        self::assertSame([$expected], self::verdicts([self::word('Foto: Keystone')], $graphics));
    }

    /**
     * The label stands from 300 to 310; every vector graphic is near enough to take it.
     *
     * @return iterable<string, array{list<VectorRegion>, RotatedLabelVerdict}>
     */
    public static function provideGraphicsBesideAPhotoCredit(): iterable
    {
        $tintedColumn = self::region(left: 340.0);
        $touchingPhoto = self::region(left: 100.0, right: 300.0, rasterOnly: true);

        yield 'the raster image nearer' => [[$tintedColumn, $touchingPhoto], RotatedLabelVerdict::Read];
        yield 'the vector graphic nearer' => [[$tintedColumn, self::region(left: 100.0, right: 260.0, rasterOnly: true)], RotatedLabelVerdict::BesideAGraphic];
        yield 'both equally near' => [[$tintedColumn, self::region(left: 100.0, right: 270.0, rasterOnly: true)], RotatedLabelVerdict::BesideAGraphic];
        yield 'a second vector graphic nearer than the raster image' => [[$tintedColumn, self::region(left: 100.0, right: 290.0, rasterOnly: true), self::region(left: 315.0)], RotatedLabelVerdict::BesideAGraphic];
        yield 'no raster image' => [[$tintedColumn], RotatedLabelVerdict::BesideAGraphic];
        yield 'the raster image on another page' => [[$tintedColumn, self::region(left: 100.0, right: 300.0, pageIndex: 1, rasterOnly: true)], RotatedLabelVerdict::BesideAGraphic];
    }

    public function testTheDecorationOfATableIsNoGraphic(): void
    {
        $rows = [new TableRow([new TableCell('Phase'), new TableCell('Termin')]), new TableRow([new TableCell('Planung'), new TableCell('Januar')])];
        $table = FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(200.0, 320.0, 400.0, 694.0));
        $draft = new StructureDraft([...self::bodyItems(), $table], [], vectorRegions: [self::region(top: 200.0, left: 320.0, bottom: 400.0, right: 694.0)], rotatedWords: [[self::word('Termine')]]);

        self::assertSame([RotatedLabelVerdict::Read], self::verdictsOf((new VectorFigureStage())->apply($draft)));
    }

    public function testADraftWithoutAcceptedGraphicsReadsTheLabel(): void
    {
        $draft = new StructureDraft(self::bodyItems(), [], vectorRegions: [self::region(left: 320.0)], rotatedWords: [[self::word('Umsatz')]]);

        self::assertSame([RotatedLabelVerdict::Read], self::verdictsOf($draft));
    }

    /**
     * @param list<RotatedWord> $words
     */
    #[DataProvider('provideLabelsWithSeveralReasons')]
    public function testTheFirstReasonThatHoldsIsTheVerdict(array $words, VectorRegion $region, RotatedLabelVerdict $expected): void
    {
        self::assertSame($expected, self::verdicts($words, [$region])[0]);
    }

    /**
     * @return iterable<string, array{list<RotatedWord>, VectorRegion, RotatedLabelVerdict}>
     */
    public static function provideLabelsWithSeveralReasons(): iterable
    {
        $around = self::region(top: 200.0, left: 280.0, bottom: 500.0, right: 600.0);

        yield 'digits inside a graphic' => [[self::word('2026')], $around, RotatedLabelVerdict::InsideAGraphic];
        yield 'digits in a row' => [[self::word('2026', 0), self::word('2027', 1, left: 340.0)], self::region(left: 360.0), RotatedLabelVerdict::WithoutALetter];
        yield 'a row beside a graphic' => [[self::word('Januar', 0), self::word('Februar', 1, left: 340.0)], self::region(left: 320.0, top: 351.0), RotatedLabelVerdict::InARowOfLabels];
    }

    public function testJudgesTheLabelsPageByPage(): void
    {
        $draft = new StructureDraft(self::bodyItems(), [], rotatedWords: [2 => [self::word('hinten')], 0 => [self::word('vorn')]]);

        $judged = self::reader()->judge($draft);

        self::assertSame([[0, 'vorn'], [2, 'hinten']], array_map(static fn(array $labelAndVerdict): array => [$labelAndVerdict[0]->pageIndex, $labelAndVerdict[0]->text], $judged));
    }

    /**
     * @param list<RotatedWord>  $words    of the first page
     * @param list<VectorRegion> $graphics
     * @param list<FlowItem>|null $items   the body text of the first page when null
     *
     * @return list<RotatedLabelVerdict>
     */
    private static function verdicts(array $words, array $graphics = [], ?array $items = null): array
    {
        self::assertNotSame([], $words);

        return self::verdictsOf(new StructureDraft($items ?? self::bodyItems(), [], rotatedWords: [$words], acceptedGraphics: $graphics));
    }

    /**
     * @return list<RotatedLabelVerdict> from the leftmost label to the rightmost
     */
    private static function verdictsOf(StructureDraft $draft): array
    {
        $judged = self::reader()->judge($draft);
        usort($judged, static fn(array $first, array $second): int => $first[0]->left <=> $second[0]->left);

        return array_map(static fn(array $labelAndVerdict): RotatedLabelVerdict => $labelAndVerdict[1], $judged);
    }

    private static function reader(): RotatedLabelReader
    {
        return new RotatedLabelReader(new LineJoiner());
    }

    /**
     * @return list<FlowItem>
     */
    private static function bodyItems(): array
    {
        return self::items(LayoutBuilder::bodyLines(array_fill(0, 10, 'Ein Satz Text, der von Rand zu Rand geht.')));
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<FlowItem>
     */
    private static function items(array $lines): array
    {
        return array_map(static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT), $lines);
    }

    private static function region(float $top = 200.0, float $left = 340.0, float $bottom = 600.0, float $right = 650.0, int $pageIndex = 0, bool $rasterOnly = false): VectorRegion
    {
        return new VectorRegion($pageIndex, $top, $left, $bottom, $right, 20, LayoutBuilder::PAGE_HEIGHT, $rasterOnly);
    }

    private static function word(
        string $text,
        int $lineIndex = 0,
        float $left = 300.0,
        float $top = 250.0,
        float $bottom = 350.0,
        float $width = 10.0,
        TextDirection $direction = TextDirection::QuarterTurnLeft,
    ): RotatedWord {
        return new RotatedWord($text, $left, $top, $left + $width, $bottom, $direction, $lineIndex, null);
    }
}
