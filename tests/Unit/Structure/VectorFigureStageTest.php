<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FigureFilter;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

/**
 * Positions in pdftohtml pixels; a graphic in the middle of page 1 unless a test needs another one.
 */
final class VectorFigureStageTest extends TestCase
{
    public function testTheLabelsOfAGraphicLeaveTheTextAndAHintTakesTheirPlace(): void
    {
        $result = $this->apply([
            $this->lineItem(LayoutBuilder::line('Das Projekt wird so organisiert:', 400.0)),
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->lineItem($this->label('Co-Projektleitung', 543.0, 456.0)),
            $this->lineItem($this->label('Szenografie', 707.0, 188.0)),
            $this->lineItem(LayoutBuilder::line('5. Termine', 854.0, bold: true)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['Das Projekt wird so organisiert:', 'graphic 1 ×1', '5. Termine'], $this->describe($result));
    }

    public function testTheLabelsOnARasterImageLeaveTheTextWithoutAHint(): void
    {
        // 25.1827.01, page 28: the labels of a plan that is a raster image. The image has its own hint of the figure filter.
        $result = $this->apply([
            $this->lineItem(LayoutBuilder::line('Im Zuge der Entwicklung des Quartiers von', 400.0)),
            $this->lineItem($this->label('Neue Wohnwelt', 457.0, 452.0)),
            $this->lineItem($this->label('kleinteilige, verschach-', 500.0, 300.0)),
            $this->lineItem($this->label('Schulen', 560.0, 600.0)),
            $this->lineItem(LayoutBuilder::line('Analyse der markanten Quartierstrukturen', 820.0)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true)]);

        self::assertSame(['Im Zuge der Entwicklung des Quartiers von', 'Analyse der markanten Quartierstrukturen'], $this->describe($result));
        self::assertSame([], $result->graphicsWithoutText);
    }

    public function testARasterImageWithoutTextGetsNoHintOfItsOwn(): void
    {
        $result = $this->apply([$this->lineItem(LayoutBuilder::line('Text neben dem Bild', 300.0))], [$this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true)]);

        self::assertSame(['Text neben dem Bild'], $this->describe($result));
        self::assertSame([], $result->graphicsWithoutText);
    }

    public function testASentenceOnARasterImageStays(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Neue Wohnwelt', 457.0, 452.0)),
            $this->lineItem(LayoutBuilder::line('Der Plan zeigt, wie sich das Quartier entwickelt hat.', 500.0, left: 300.0, right: 620.0, height: 7.0)),
            $this->lineItem(LayoutBuilder::line('Ein Titel auf dem Foto', 540.0, bold: true, left: 300.0, right: 420.0, height: 7.0)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true)]);

        self::assertSame(['Der Plan zeigt, wie sich das Quartier entwickelt hat.', 'Ein Titel auf dem Foto'], $this->describe($result));
    }

    public function testBodyTextBesideOrOnAnImageStaysEvenWhenItsLinesAreShort(): void
    {
        // 25.0711.01: a bullet of three short lines in the area of a picture box.
        $lines = [];
        foreach (['Der Erdbebensimulator soll Platz für', 'mindestens 12 Personen bieten und', 'barrierefrei zugänglich sein'] as $index => $text) {
            $lines[] = $this->lineItem(LayoutBuilder::line($text, 500.0 + 19.0 * $index, left: 300.0, right: 460.0));
        }
        $lines[] = $this->lineItem(LayoutBuilder::line('Fliesstext der Seite, der weitergeht, ohne Ende in dieser Zeile', 900.0));
        $lines[] = $this->lineItem(LayoutBuilder::line('Noch ein langer Satz des Fliesstextes, der auch weitergeht', 920.0));

        $result = $this->apply($lines, [$this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true)]);

        self::assertCount(5, $result->items);
    }

    public function testATableInsideARasterImageStays(): void
    {
        $result = $this->apply([$this->tableItem(new FlowBounds(500.0, 200.0, 600.0, 600.0))], [$this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true)]);

        self::assertSame(['table'], $this->describe($result));
    }

    public function testALineMostlyOutsideTheGraphicStays(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->lineItem(LayoutBuilder::line('Ein Satz, der quer über die ganze Seite und über die Grafik hinaus läuft.', 500.0, left: 94.0, right: 808.0)),
        ], [$this->region(445.0, 450.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1', 'Ein Satz, der quer über die ganze Seite und über die Grafik hinaus läuft.'], $this->describe($result));
    }

    public function testATableThatFillsTheRegionIsATableAndNoGraphic(): void
    {
        $table = $this->tableItem(new FlowBounds(991.0, 102.0, 1134.0, 769.0));

        $result = $this->apply([$table], [$this->region(985.0, 95.0, 1140.0, 775.0)]);

        self::assertSame(['table'], $this->describe($result), 'the rules and shadings around a table are its decoration');
    }

    public function testAFalseTableInsideTheGraphicLeavesWithItsLabels(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->tableItem(new FlowBounds(668.0, 309.0, 700.0, 663.0)),
            $this->lineItem(LayoutBuilder::line('5. Termine', 854.0, bold: true)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1', '5. Termine'], $this->describe($result));
    }

    public function testATableOnlyPartlyInsideTheGraphicStays(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->tableItem(new FlowBounds(780.0, 102.0, 900.0, 769.0)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1', 'table'], $this->describe($result));
    }

    public function testARegionThatHoldsATableOfValuesIsNoGraphicEvenWhenTheTableCoversOnlyAPartOfIt(): void
    {
        // bl-afp 2027-2030, page 430: a ruled list of investments, whose upper part is read as a table and whose lower
        // part is not. The text of the page must not leave for a hint at a graphic.
        $rows = [];

        // Few rows carry more than the one amount of the first column of amounts.
        foreach (['Ebenrain' => '', 'Hochbauamt' => '-4.94', 'Summe' => '-7.99'] as $label => $amount) {
            $rows[] = new TableRow([new TableCell($label), new TableCell('0.70', CellAlignment::Right), new TableCell($amount, CellAlignment::Right)]);
        }

        $table = FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(445.0, 165.0, 560.0, 682.0));

        $result = $this->apply([$table, $this->lineItem($this->label('Neue Vorhaben', 700.0, 200.0))], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['table', 'Neue Vorhaben'], $this->describe($result));
    }

    public function testTheNumbersOfABarChartReadAsATableLeaveWithTheGraphic(): void
    {
        // gr 26.5190.01, page 26: the axis and the numbers in the bars line up like a table that has no words.
        $rows = [];

        foreach ([['70', '23', '65'], ['60', '17', '30'], ['50', '25', '19'], ['40', '32', '27']] as $numbers) {
            $rows[] = new TableRow(array_map(static fn(string $number): TableCell => new TableCell($number, CellAlignment::Right), $numbers));
        }

        $table = FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(445.0, 165.0, 560.0, 682.0));

        $result = $this->apply([$table, $this->lineItem($this->label('2018 2019', 700.0, 200.0))], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testAFalseTableWithOneColumnOfNumbersInsideAGraphicLeavesWithIt(): void
    {
        $rows = [];

        foreach (['Basel' => '41', 'Riehen' => '12', 'Bettingen' => '3'] as $label => $value) {
            $rows[] = new TableRow([new TableCell($label), new TableCell($value, CellAlignment::Right)]);
        }

        $table = FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(445.0, 165.0, 560.0, 682.0));

        $result = $this->apply([$table, $this->lineItem($this->label('Anteile', 700.0, 200.0))], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testAGraphicWithoutTextLeavesTheFlowAloneAndWaitsForItsHint(): void
    {
        $items = [
            $this->lineItem(LayoutBuilder::line('Über der Grafik.', 300.0)),
            $this->lineItem(LayoutBuilder::line('Unter der Grafik.', 900.0)),
        ];
        $region = $this->region(400.0, 165.0, 800.0, 682.0);

        $result = $this->apply($items, [$region]);

        self::assertSame(['Über der Grafik.', 'Unter der Grafik.'], $this->describe($result), 'FigureHintInserter places the hint after the paragraphs exist');
        self::assertSame([$region], $result->graphicsWithoutText);
    }

    public function testTwoGraphicsSideBySideGiveOneHintWithTheirCount(): void
    {
        $result = $this->apply([
            $this->lineItem(LayoutBuilder::line('Zwei Karten:', 300.0)),
            $this->lineItem($this->label('Karte links', 700.0, 100.0)),
            $this->lineItem($this->label('Karte rechts', 700.0, 500.0)),
            $this->lineItem(LayoutBuilder::line('Nach den Karten.', 900.0)),
        ], [$this->region(612.0, 54.0, 861.0, 435.0), $this->region(612.0, 457.0, 861.0, 838.0)]);

        self::assertSame(['Zwei Karten:', 'graphic 1 ×2', 'Nach den Karten.'], $this->describe($result));
    }

    public function testTwoGraphicsWithTextBetweenThemGiveTwoHints(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Oben', 200.0, 300.0)),
            $this->lineItem(LayoutBuilder::line('Text zwischen den Grafiken.', 500.0)),
            $this->lineItem($this->label('Unten', 800.0, 300.0)),
        ], [$this->region(150.0, 165.0, 400.0, 682.0), $this->region(700.0, 165.0, 950.0, 682.0)]);

        self::assertSame(['graphic 1 ×1', 'Text zwischen den Grafiken.', 'graphic 1 ×1'], $this->describe($result));
    }

    public function testRunningTextAroundAFewShapesIsNoGraphic(): void
    {
        $lines = [];
        for ($index = 0; $index < 30; ++$index) {
            $lines[] = $this->lineItem(LayoutBuilder::line('Fliesstext Zeile ' . $index, 100.0 + 19.0 * $index, left: 100.0, right: 700.0));
        }

        $result = $this->apply($lines, [$this->region(95.0, 90.0, 680.0, 710.0, shapeCount: 4)]);

        self::assertCount(30, $result->items);
        self::assertSame('Fliesstext Zeile 0', $this->describe($result)[0], 'no hint, no line lost');
    }

    public function testMoreThanTwelveLinesPerShapeAreNoGraphic(): void
    {
        $lines = [];
        for ($index = 0; $index < 13; ++$index) {
            $lines[] = $this->lineItem($this->label('Kurz ' . $index, 500.0 + 8.0 * $index, 300.0));
        }

        $result = $this->apply($lines, [$this->region(450.0, 100.0, 900.0, 800.0, shapeCount: 1)]);

        self::assertCount(13, $result->items);
        self::assertSame('Kurz 0', $this->describe($result)[0]);
    }

    public function testAFewLabelsPerBoxStillMakeAGraphic(): void
    {
        $lines = [];
        for ($index = 0; $index < 12; ++$index) {
            $lines[] = $this->lineItem($this->label('Rolle ' . $index, 460.0 + 25.0 * $index, 200.0 + 30.0 * ($index % 3)));
        }

        $result = $this->apply($lines, [$this->region(445.0, 165.0, 804.0, 682.0, shapeCount: 4)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testLabelRowsWithBigGapsBetweenTheirLabelsDoNotCountAsSentences(): void
    {
        // 25.1827.01, page 30: the street names of a map at the same height form wide rows with gaps of hundreds of pixels.
        $items = [];
        for ($index = 0; $index < 14; ++$index) {
            $items[] = $this->lineItem(LayoutBuilder::lineWithRuns([['Erlenstrasse', 100.0, 180.0], ['Amerbachstrasse', 420.0, 520.0], ['Feldbergstrasse', 780.0, 880.0]], 300.0 + 30.0 * $index, 8.0, 7.0));
        }

        $result = $this->apply($items, [$this->region(250.0, 60.0, 900.0, 900.0, shapeCount: 2000)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testSparseRunningTextInALargeRegionIsNoGraphic(): void
    {
        $lines = [];
        for ($index = 0; $index < 36; ++$index) {
            $lines[] = $this->lineItem(LayoutBuilder::line('Ein Satz des Fliesstextes Nummer ' . $index, 120.0 + 25.0 * $index, left: 150.0, right: 900.0));
        }

        $result = $this->apply($lines, [$this->region(100.0, 100.0, 1200.0, 1050.0, shapeCount: 5)]);

        self::assertCount(36, $result->items, 'no hint, no sentence lost');
        self::assertSame('Ein Satz des Fliesstextes Nummer 0', $this->describe($result)[0]);
    }

    public function testALineWithoutHeightInsideTheRegionIsALabel(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->lineItem(LayoutBuilder::line('Nullzeile', 500.0, 8.0, left: 460.0, right: 500.0, height: 0.0)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testARegionInsideAnotherRegionGivesNoSecondHint(): void
    {
        $items = [
            $this->lineItem($this->label('Box eins', 500.0, 200.0)),
            $this->lineItem($this->label('Box zwei', 520.0, 300.0)),
        ];

        $outerFirst = $this->apply($items, [$this->region(450.0, 150.0, 600.0, 500.0), $this->region(480.0, 180.0, 560.0, 400.0)]);
        $innerFirst = $this->apply($items, [$this->region(480.0, 180.0, 560.0, 400.0), $this->region(450.0, 150.0, 600.0, 500.0)]);

        self::assertSame(['graphic 1 ×1'], $this->describe($outerFirst));
        self::assertSame(['graphic 1 ×1'], $this->describe($innerFirst));
    }

    public function testAnEmptyRegionThatOverlapsAGraphicIsPartOfIt(): void
    {
        $result = $this->apply(
            [$this->lineItem($this->label('Box', 500.0, 200.0))],
            [$this->region(450.0, 150.0, 600.0, 500.0), $this->region(550.0, 300.0, 700.0, 600.0)],
        );

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
    }

    public function testJoinedHintsCoverTheBoxesOfAllTheirGraphics(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Karte links', 700.0, 100.0)),
            $this->lineItem($this->label('Karte rechts', 700.0, 500.0)),
        ], [$this->region(612.0, 54.0, 861.0, 435.0), $this->region(600.0, 457.0, 870.0, 838.0)]);

        $bounds = $result->items[0]->bounds();
        self::assertSame([600.0, 54.0, 870.0, 838.0], [$bounds?->top, $bounds?->left, $bounds?->bottom, $bounds?->right]);
    }

    public function testADraftWithoutRegionsStaysAsItIs(): void
    {
        $draft = new StructureDraft([$this->lineItem(LayoutBuilder::line('Text.', 300.0))], []);

        self::assertSame($draft, (new VectorFigureStage())->apply($draft));
    }

    public function testListsTheLabelsAndAFalseTableOfAGraphicInTheOrderOfTheFlow(): void
    {
        $result = $this->apply([
            $this->lineItem(LayoutBuilder::line('Das Projekt wird so organisiert:', 400.0)),
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->tableItem(new FlowBounds(668.0, 309.0, 700.0, 663.0)),
            $this->lineItem($this->label('Szenografie', 707.0, 188.0)),
            $this->lineItem(LayoutBuilder::line('5. Termine', 854.0, bold: true)),
        ], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame(
            ['1 text-of-a-graphic Lenkungsausschuss', '1 text-of-a-graphic Phasen von Entwurfsplanung Januar 2026', '1 text-of-a-graphic Szenografie'],
            $this->removedTexts($result),
        );
    }

    public function testListsTheLabelsOnARasterImage(): void
    {
        $result = $this->apply([
            $this->lineItem(LayoutBuilder::line('Im Zuge der Entwicklung des Quartiers von', 400.0), 2),
            $this->lineItem($this->label('Neue Wohnwelt', 457.0, 452.0), 2),
            $this->lineItem($this->label('Schulen', 560.0, 600.0), 2),
            $this->lineItem(LayoutBuilder::line('Analyse der markanten Quartierstrukturen', 820.0), 2),
        ], [$this->region(445.0, 165.0, 804.0, 682.0, 2, rasterOnly: true)]);

        self::assertSame(['3 text-of-a-graphic Neue Wohnwelt', '3 text-of-a-graphic Schulen'], $this->removedTexts($result));
    }

    public function testListsNothingForAGraphicWithoutText(): void
    {
        $result = $this->apply([$this->lineItem(LayoutBuilder::line('Text neben dem Bild', 300.0))], [$this->region(445.0, 165.0, 804.0, 682.0)]);

        self::assertSame([], $result->removedTexts);
    }

    public function testHandsOnTheRegionsItTookAsGraphics(): void
    {
        $chart = $this->region(100.0, 165.0, 400.0, 682.0);
        $drawingWithoutText = $this->region(450.0, 165.0, 640.0, 682.0);
        $photo = $this->region(700.0, 165.0, 800.0, 682.0, rasterOnly: true);
        $tintedTable = $this->region(991.0, 102.0, 1031.0, 769.0);

        $result = $this->apply([
            $this->lineItem($this->label('Anteil der Kantone', 200.0, 300.0)),
            $this->tableItem(new FlowBounds(991.0, 102.0, 1031.0, 769.0)),
        ], [$tintedTable, $photo, $drawingWithoutText, $chart]);

        self::assertSame([$chart, $drawingWithoutText, $photo], $result->acceptedGraphics);
    }

    public function testHandsOnAGraphicThatChangesNothingInTheFlow(): void
    {
        $photo = $this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true);

        self::assertSame([$photo], $this->apply([$this->lineItem(LayoutBuilder::line('Text neben dem Bild', 300.0))], [$photo])->acceptedGraphics);
    }

    public function testHandsOnAPartOfAGraphicToo(): void
    {
        $graphic = $this->region(450.0, 150.0, 600.0, 500.0);
        $overlappingPart = $this->region(550.0, 300.0, 700.0, 600.0);

        self::assertSame([$graphic, $overlappingPart], $this->apply([$this->lineItem($this->label('Box', 500.0, 200.0))], [$graphic, $overlappingPart])->acceptedGraphics);
    }

    public function testARegionThatHoldsATableOfValuesIsNoAcceptedGraphic(): void
    {
        $rows = array_map(
            static fn(string $label): TableRow => new TableRow([new TableCell($label), new TableCell('0.70', CellAlignment::Right), new TableCell('-4.94', CellAlignment::Right)]),
            ['Ebenrain', 'Hochbauamt', 'Summe'],
        );
        $table = FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, new FlowBounds(445.0, 165.0, 560.0, 682.0));

        self::assertSame([], $this->apply([$table], [$this->region(445.0, 165.0, 804.0, 682.0)])->acceptedGraphics);
    }

    public function testTextOnABackgroundStaysAndGetsNoHint(): void
    {
        $result = $this->apply([
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->lineItem($this->label('Co-Projektleitung', 543.0, 456.0)),
            $this->lineItem($this->label('Szenografie', 707.0, 188.0)),
        ], [$this->regionOfABackground()]);

        self::assertSame(['Lenkungsausschuss', 'Co-Projektleitung', 'Szenografie'], $this->describe($result));
        self::assertSame([], $result->removedTexts);
        self::assertSame([], $result->acceptedGraphics);
        self::assertSame([], $result->graphicsWithoutText);
    }

    public function testHeadingsMadeOfTheLinesOnABackgroundDoNotLeaveAGraphicWithoutText(): void
    {
        // A profile whose first asking stage runs after the headings were made: no line is left in the region. In the standard
        // profile HeadingDetector judges such a region before it makes headings of its lines (newsletter-nhcf, page 8).
        $result = $this->apply([
            $this->headingItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->headingItem($this->label('Co-Projektleitung', 543.0, 456.0)),
            $this->headingItem($this->label('Szenografie', 707.0, 188.0)),
        ], [$this->regionOfABackground()]);

        self::assertSame([], $result->graphicsWithoutText);
        self::assertSame([], $result->acceptedGraphics);
    }

    public function testARegionOfBackgroundsWithoutTextKeepsItsHint(): void
    {
        $region = $this->regionOfABackground();

        $result = $this->apply([$this->lineItem(LayoutBuilder::line('Text neben dem Bild', 300.0))], [$region]);

        self::assertSame([$region], $result->graphicsWithoutText);
    }

    public function testLeavesARegionAloneThatWasJudgedAsText(): void
    {
        $items = $this->threeLabels();

        $result = $this->apply($items, [$this->region(445.0, 165.0, 804.0, 682.0)], []);

        self::assertSame($items, $result->items);
        self::assertSame([], $result->removedTexts);
        self::assertSame([], $result->graphicsWithoutText);
        self::assertSame([], $result->acceptedGraphics);
        self::assertSame([], $result->regionsJudgedAsGraphics);
    }

    public function testTakesARegionThatWasJudgedAsAGraphicAlthoughItsTextStandsOnIt(): void
    {
        $region = $this->regionOfABackground();

        $result = $this->apply($this->threeLabels(), [$region], [$region]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
        self::assertSame(['1 text-of-a-graphic Lenkungsausschuss', '1 text-of-a-graphic Co-Projektleitung', '1 text-of-a-graphic Szenografie'], $this->removedTexts($result));
        self::assertSame([$region], $result->regionsJudgedAsGraphics);
    }

    public function testJudgesItselfWhenNobodyHasAsked(): void
    {
        $region = $this->region(445.0, 165.0, 804.0, 682.0);

        $result = $this->apply($this->threeLabels(), [$region]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
        self::assertSame([$region], $result->regionsJudgedAsGraphics);
    }

    public function testTheHintOfAGraphicWithAPictureOnItIsOnlyAPlaceholder(): void
    {
        $region = $this->region(445.0, 165.0, 804.0, 682.0);
        $items = [$this->lineItem(LayoutBuilder::line('Das Projekt wird so organisiert:', 200.0)), ...$this->threeLabels()];
        $removedLabels = ['1 text-of-a-graphic Lenkungsausschuss', '1 text-of-a-graphic Co-Projektleitung', '1 text-of-a-graphic Szenografie'];

        $touched = $this->apply($items, [$region], placedImages: [$this->photographEndingAt(500.0)]);
        $apart = $this->apply($items, [$region], placedImages: [$this->photographEndingAt(435.9)]);

        self::assertSame(['Das Projekt wird so organisiert:', 'graphic 1 ×1 in a figure'], $this->describe($touched), 'it stands where the labels were');
        self::assertSame($removedLabels, $this->removedTexts($touched));
        self::assertSame([$region], $touched->graphicsInFigures);
        self::assertSame([$region], $touched->acceptedGraphics, 'it is a graphic for the other stages');
        self::assertSame(['Das Projekt wird so organisiert:', 'figures 1 ×1'], $this->describe((new FigureHintInserter(new FigureFilter()))->apply($touched)));

        self::assertSame(['Das Projekt wird so organisiert:', 'graphic 1 ×1'], $this->describe($apart));
        self::assertSame($removedLabels, $this->removedTexts($apart));
        self::assertSame([], $apart->graphicsInFigures);
    }

    public function testAGraphicWithoutTextAndWithAPictureIsNotHandedOnForAHint(): void
    {
        $region = $this->region(445.0, 165.0, 804.0, 682.0);
        $items = [$this->lineItem(LayoutBuilder::line('Text über dem Bild', 200.0))];

        $touched = $this->apply($items, [$region], placedImages: [$this->photographEndingAt(500.0)]);
        $apart = $this->apply($items, [$region], placedImages: [$this->photographEndingAt(435.9)]);

        self::assertSame([[], [$region]], [$touched->graphicsWithoutText, $touched->graphicsInFigures]);
        self::assertSame([[$region], []], [$apart->graphicsWithoutText, $apart->graphicsInFigures]);
    }

    public function testThePlaceholderIsNotJoinedWithTheHintBesideIt(): void
    {
        $withPicture = $this->region(445.0, 165.0, 600.0, 682.0);
        $drawnThroughout = $this->region(700.0, 165.0, 804.0, 682.0);

        $result = $this->apply($this->threeLabels(), [$withPicture, $drawnThroughout], placedImages: [$this->photographEndingAt(500.0)]);

        self::assertSame(['graphic 1 ×1 in a figure', 'graphic 1 ×1'], $this->describe($result));
        self::assertSame([$withPicture], $result->graphicsInFigures);
        self::assertSame([445.0, 700.0], array_map(static fn(FlowItem $item): ?float => $item->bounds()?->top, $result->items));
    }

    public function testTwoPlaceholdersSideBySideBecomeOne(): void
    {
        $regions = [$this->region(445.0, 165.0, 600.0, 682.0), $this->region(700.0, 165.0, 804.0, 682.0)];

        $result = $this->apply($this->threeLabels(), $regions, placedImages: [$this->photographEndingAt(500.0), $this->photographEndingAt(950.0)]);

        self::assertSame(['graphic 1 ×2 in a figure'], $this->describe($result));
    }

    public function testAPictureOnARasterOnlyRegionChangesNothing(): void
    {
        $region = $this->region(445.0, 165.0, 804.0, 682.0, rasterOnly: true);

        $bodyLines = [$this->lineItem(LayoutBuilder::line('Im Zuge der Entwicklung des Quartiers von', 400.0)), $this->lineItem(LayoutBuilder::line('Analyse der markanten Quartierstrukturen', 820.0))];
        $result = $this->apply([...$bodyLines, ...$this->threeLabels()], [$region], placedImages: [$this->photographEndingAt(500.0)]);

        self::assertSame(['Im Zuge der Entwicklung des Quartiers von', 'Analyse der markanten Quartierstrukturen'], $this->describe($result));
        self::assertCount(3, $result->removedTexts);
        self::assertSame([$region], $result->acceptedGraphics);
        self::assertSame([[], []], [$result->graphicsWithoutText, $result->graphicsInFigures]);
    }

    public function testAPartOfAGraphicIsNotAskedAbout(): void
    {
        // The photograph touches only the end of the part that stands out of the graphic.
        $graphic = $this->region(450.0, 150.0, 600.0, 500.0);
        $part = $this->region(480.0, 400.0, 560.0, 525.0);
        $photograph = new PlacedImage(0, 600, 400, 480.0, 534.0, 680.0, 834.0, 892.0, LayoutBuilder::PAGE_HEIGHT);

        $result = $this->apply([$this->lineItem($this->label('Box', 500.0, 200.0))], [$graphic, $part], placedImages: [$photograph]);

        self::assertSame(['graphic 1 ×1'], $this->describe($result));
        self::assertSame([[], []], [$result->graphicsWithoutText, $result->graphicsInFigures]);
    }

    /**
     * @param list<FlowItem>      $items
     * @param list<VectorRegion>  $regions
     * @param ?list<VectorRegion> $regionsJudgedAsGraphics the answer of an earlier stage; null when none has asked
     * @param list<PlacedImage>   $placedImages
     */
    private function apply(array $items, array $regions, ?array $regionsJudgedAsGraphics = null, array $placedImages = []): StructureDraft
    {
        $draft = new StructureDraft($items, [], vectorRegions: $regions, placedImages: $placedImages);

        return (new VectorFigureStage())->apply($regionsJudgedAsGraphics === null ? $draft : $draft->withRegionsJudgedAsGraphics($regionsJudgedAsGraphics));
    }

    /**
     * @return list<FlowItem>
     */
    private function threeLabels(): array
    {
        return [
            $this->lineItem($this->label('Lenkungsausschuss', 457.0, 452.0)),
            $this->lineItem($this->label('Co-Projektleitung', 543.0, 456.0)),
            $this->lineItem($this->label('Szenografie', 707.0, 188.0)),
        ];
    }

    private function lineItem(LayoutLine $line, int $pageIndex = 0): FlowItem
    {
        return FlowItem::ofLine($line, $pageIndex, LayoutBuilder::PAGE_HEIGHT);
    }

    /**
     * A label of the organigram: small, short and 7 high.
     */
    private function label(string $text, float $top, float $left): LayoutLine
    {
        return LayoutBuilder::line($text, $top, 8.0, left: $left, right: $left + 6.0 * mb_strlen($text), height: 7.0);
    }

    /**
     * A photograph over the left side of the organigram, 200 pixels high.
     */
    private function photographEndingAt(float $bottom): PlacedImage
    {
        return new PlacedImage(0, 600, 400, $bottom - 200.0, 165.0, $bottom, 465.0, 892.0, LayoutBuilder::PAGE_HEIGHT);
    }

    private function tableItem(FlowBounds $bounds): FlowItem
    {
        $rows = [new TableRow([new TableCell('Phasen'), new TableCell('von')]), new TableRow([new TableCell('Entwurfsplanung'), new TableCell('Januar 2026')])];

        return FlowItem::ofBlock(TextBlock::table($rows), 0, LayoutBuilder::PAGE_HEIGHT, $bounds);
    }

    /**
     * The heading that HeadingDetector makes of a line: it keeps the box of the line.
     */
    private function headingItem(LayoutLine $line): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::heading($line->text, 1, null), 0, LayoutBuilder::PAGE_HEIGHT, FlowBounds::ofLine($line));
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    private function region(float $top, float $left, float $bottom, float $right, int $pageIndex = 0, int $shapeCount = 20, bool $rasterOnly = false, array $backgroundBoxes = []): VectorRegion
    {
        return new VectorRegion($pageIndex, $top, $left, $bottom, $right, $shapeCount, LayoutBuilder::PAGE_HEIGHT, $rasterOnly, $backgroundBoxes);
    }

    /**
     * The region of the organigram, with one background over all of it.
     */
    private function regionOfABackground(): VectorRegion
    {
        return $this->region(445.0, 165.0, 804.0, 682.0, backgroundBoxes: [['top' => 445.0, 'left' => 165.0, 'bottom' => 804.0, 'right' => 682.0]]);
    }

    /**
     * @return list<string> the text of each line, "graphic <page> ×<count>" for each hint ("in a figure" behind a
     *                      placeholder), "figures <page> ×<count>" for a figure hint and the kind of other blocks
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(static fn(FlowItem $item): string => match (true) {
            $item->line !== null => $item->line->text,
            $item->block?->kind === BlockKind::GraphicHint => sprintf('graphic %d ×%d', $item->block->pdfPage, $item->block->count) . ($item->isPartOfAFigure ? ' in a figure' : ''),
            $item->block?->kind === BlockKind::FigureHint => sprintf('figures %d ×%d', $item->block->pdfPage, $item->block->count),
            default => $item->block?->kind->value ?? '',
        }, $draft->items);
    }

    /**
     * @return list<string> "<page> <reason> <text>" of every entry of the list of removed text
     */
    private function removedTexts(StructureDraft $draft): array
    {
        return array_map(static fn(RemovedText $removed): string => $removed->pdfPage . ' ' . $removed->reason->value . ' ' . $removed->text, $draft->removedTexts);
    }
}
