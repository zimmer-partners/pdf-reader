<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\BodyEdges;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LinePitches;
use PdfReader\Structure\ParagraphStarts;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StyleChangeStarts;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class StyleChangeStartsTest extends TestCase
{
    private const BODY = 'Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und weitergeht.';

    public function testALineUnderALeadInOrAHeadingStartsAParagraph(): void
    {
        $items = $this->items([
            ['Überschrift', 14.0, true, 94.0],
            [self::BODY, 11.0, false, 94.0],
            [self::BODY, 11.0, false, 94.0],
            ['Einleitung:', 11.0, true, 94.0],
            [self::BODY, 11.0, false, 94.0],
        ]);

        self::assertSame([1 => true, 4 => true], StyleChangeStarts::find($items, [0 => new BodyEdges(94.0, 694.0)]));
    }

    public function testALineThatIsLargerOrBolderThanTheOneBeforeStartsNothingHere(): void
    {
        $items = $this->items([[self::BODY, 11.0, false, 94.0], ['Überschrift', 14.0, true, 94.0], [self::BODY, 11.0, false, 94.0], [self::BODY, 11.0, false, 94.0]]);

        self::assertSame([2 => true], StyleChangeStarts::find($items, [0 => new BodyEdges(94.0, 694.0)]));
    }

    public function testALineSmallerThanTheBodyIsNoStartAndNeitherIsOneAfterAHyphenatedWord(): void
    {
        $items = $this->items([
            [self::BODY, 11.0, false, 94.0],
            [self::BODY, 11.0, false, 94.0],
            ['Lead-in', 14.0, true, 94.0],
            ['www.bs.ch/link', 8.0, false, 94.0],
            ['Ein Wort wird getren-', 11.0, true, 94.0],
            ['nt gesetzt', 11.0, false, 94.0],
            ['Titel', 14.0, true, 94.0],
            [self::BODY, 11.0, false, 94.0],
        ]);

        self::assertSame([7 => true], StyleChangeStarts::find($items, [0 => new BodyEdges(94.0, 694.0)]));
    }

    public function testALineOutsideTheEdgesOfTheBodyAndALineOnAPageWithoutEdgesStartNothing(): void
    {
        $items = $this->items([['Überschrift', 14.0, true, 94.0], [self::BODY, 11.0, false, 20.0, 400.0], [self::BODY, 11.0, false, 94.0]]);

        self::assertSame([], StyleChangeStarts::find($items, [0 => new BodyEdges(94.0, 694.0)]));
        self::assertSame([1 => true], StyleChangeStarts::find($items, [0 => new BodyEdges(20.0, 700.0)]));
        self::assertSame([], StyleChangeStarts::find($items, []));
    }

    public function testAStartThatIsForcedMeasuresTheParagraphFromItsOwnLeftEdge(): void
    {
        $items = $this->items([
            ['HAUPTEREIGNISSE Lebensmittel', 11.0, true, 77.0],
            ['Die vom Grossen Rat am', 11.0, false, 285.0],
            ['12. Februar 2025 beschlossene Ausweitung', 11.0, false, 285.0],
        ]);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page(array_map(static fn(FlowItem $item) => $item->line, $items))]));
        $pitches = LinePitches::of($draft);
        $widths = ParagraphStarts::findUsualLineWidthPerPage($draft->items);

        self::assertSame([0 => true, 1 => true], ParagraphStarts::find($draft->items, $pitches, $widths, [1 => true]));
        self::assertArrayNotHasKey(2, ParagraphStarts::find($draft->items, $pitches, $widths, [1 => true]));
        self::assertArrayHasKey(2, ParagraphStarts::find($draft->items, $pitches, $widths));
    }

    /**
     * @param list<array{0: string, 1: float, 2: bool, 3: float, 4?: float}> $lines text, font size, bold, left, right
     *
     * @return list<FlowItem>
     */
    private function items(array $lines): array
    {
        $items = [];
        foreach ($lines as $index => $line) {
            $items[] = FlowItem::ofLine(LayoutBuilder::line($line[0], 200.0 + $index * 19.0, $line[1], $line[2], $line[3], $line[4] ?? $line[3] + 600.0), 0, LayoutBuilder::PAGE_HEIGHT);
        }

        return $items;
    }
}
