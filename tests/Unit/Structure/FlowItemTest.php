<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class FlowItemTest extends TestCase
{
    public function testALineHasTheBoxOfTheLine(): void
    {
        $item = FlowItem::ofLine(LayoutBuilder::line('Lenkungsausschuss', 457.0, left: 452.0, right: 527.0, height: 7.0), 10, 1262.0);

        self::assertEquals(new FlowBounds(457.0, 452.0, 464.0, 527.0), $item->bounds());
    }

    public function testALineCanBeMarkedAsPartOfAQuote(): void
    {
        $item = FlowItem::ofLine(LayoutBuilder::line('«Ein Zitat»', 457.0), 3, 1262.0);
        $quoted = $item->asQuoted();

        self::assertFalse($item->quoted);
        self::assertTrue($quoted->quoted);
        self::assertSame($item->line, $quoted->line);
        self::assertSame(3, $quoted->pageIndex);
        self::assertSame(1262.0, $quoted->pageHeight);
    }

    public function testAGraphicHintCanBeMarkedAsAPartOfAFigure(): void
    {
        $line = LayoutBuilder::line('Text', 100.0);
        $hint = FlowItem::ofBlock(TextBlock::graphicHint(4, 1), 3, 1262.0, new FlowBounds(100.0, 100.0, 200.0, 200.0));
        $marked = $hint->asPartOfAFigure();

        self::assertFalse($hint->isPartOfAFigure);
        self::assertSame(['isPartOfAFigure' => true] + get_object_vars($hint), ['isPartOfAFigure' => true] + get_object_vars($marked), 'nothing else changes');
        self::assertSame($hint->bounds(), $marked->bounds());
        self::assertTrue($marked->isPartOfAFigure);
        self::assertTrue($marked->asQuoted()->isPartOfAFigure);
        self::assertFalse(FlowItem::ofLine($line, 3, 1262.0)->isPartOfAFigure);
        self::assertFalse($marked->withRewrittenLine($line)->isPartOfAFigure, 'a line is no hint, FigureHintInserter would drop its text');
    }

    public function testOnlyAGraphicHintCanBeAPartOfAFigure(): void
    {
        $others = [
            'a line' => FlowItem::ofLine(LayoutBuilder::line('Text', 100.0), 3, 1262.0),
            'a paragraph' => FlowItem::ofBlock(TextBlock::paragraph('Text'), 3),
            'a figure hint' => FlowItem::ofBlock(TextBlock::figureHint(4, 1), 3),
        ];

        foreach ($others as $name => $item) {
            try {
                $item->asPartOfAFigure();
                self::fail($name . ' was marked');
            } catch (\LogicException $error) {
                self::assertSame('Only a graphic hint can be a part of a figure.', $error->getMessage(), $name);
            }
        }
    }

    public function testABlockHasTheBoxItWasGiven(): void
    {
        $bounds = new FlowBounds(991.0, 102.0, 1134.0, 769.0);

        self::assertSame($bounds, FlowItem::ofBlock(TextBlock::paragraph('Tabelle'), 10, 1262.0, $bounds)->bounds());
    }

    public function testABlockWithoutABoxHasNone(): void
    {
        self::assertNull(FlowItem::ofBlock(TextBlock::paragraph('Absatz'), 0)->bounds());
    }

    public function testTheBoxAroundLinesReachesFromTheFirstTopToTheLastBottom(): void
    {
        $bounds = FlowBounds::around([
            LayoutBuilder::line('Phasen von bis', 991.0, left: 102.0, right: 688.0, height: 13.0),
            LayoutBuilder::line('Betrieb Simulator Oktober 2029', 1121.0, left: 102.0, right: 570.0, height: 13.0),
            LayoutBuilder::line('Ausführung Oktober 2027 September 2029', 1095.0, left: 100.0, right: 769.0, height: 13.0),
        ]);

        self::assertEquals(new FlowBounds(991.0, 100.0, 1134.0, 769.0), $bounds);
    }

    public function testKnowsItsArea(): void
    {
        self::assertEqualsWithDelta(200.0, (new FlowBounds(10.0, 20.0, 20.0, 40.0))->area(), 0.001);
    }

    public function testAnItemHasNoPrintedPageUnlessItIsGiven(): void
    {
        self::assertNull(FlowItem::ofLine(LayoutBuilder::line('Text', 100.0), 3, 1262.0)->printedPage);
        self::assertNull(FlowItem::ofBlock(TextBlock::paragraph('Text'), 3)->printedPage);
    }

    public function testALineAndABlockKeepTheirPrintedPage(): void
    {
        $line = FlowItem::ofLine(LayoutBuilder::line('«Zitat»', 100.0), 3, 1262.0, 5);

        self::assertSame(5, $line->printedPage);
        self::assertSame(5, $line->asQuoted()->printedPage);
        self::assertSame(7, FlowItem::ofBlock(TextBlock::paragraph('Text'), 3, 0.0, null, 7)->printedPage);
    }

    public function testTheRestOfATableLineStaysOneAndHasTheRaisedNumberOfItsOwnText(): void
    {
        $line = FlowItem::ofLine(LayoutBuilder::line("\u{E000}1\u{E001} Text", 100.0), 0, 1262.0);
        $rest = $line->asRestOfATableLine(LayoutBuilder::line('Text', 100.0));

        self::assertTrue($line->beginsWithRaisedNumber);
        self::assertFalse($line->isRestOfATableLine);
        self::assertFalse($rest->beginsWithRaisedNumber);
        self::assertSame([true, true, true], [$rest->isRestOfATableLine, $rest->asQuoted()->isRestOfATableLine, $rest->withRewrittenLine(LayoutBuilder::line('Neu', 100.0))->isRestOfATableLine]);
    }

    public function testALineOfAHeadingStaysOneUnlessATableTookAPartOfIt(): void
    {
        $line = FlowItem::ofLine(LayoutBuilder::line('Jahr Betrag', 100.0), 2, 1262.0, 5);
        $heading = FlowItem::ofBlock(TextBlock::heading('Jahr Betrag', 1, null), 2, 1262.0, new FlowBounds(100.0, 90.0, 115.0, 300.0), 5)->withLinesOfTheHeading([$line]);
        $lineOfTheHeading = $line->asLineOfTheHeading($heading);

        self::assertSame([$line], $heading->linesOfTheHeading);
        self::assertEquals(new FlowBounds(100.0, 90.0, 115.0, 300.0), $heading->bounds());
        self::assertSame([5, 5], [$heading->printedPage, $lineOfTheHeading->printedPage]);
        self::assertSame($heading, $lineOfTheHeading->withRewrittenLine(LayoutBuilder::line('Jahr', 100.0))->headingOfTheLine);
        self::assertNull($lineOfTheHeading->asRestOfATableLine(LayoutBuilder::line('Jahr', 100.0))->headingOfTheLine);
    }
}
