<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\RepeatedLines;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class RepeatedLinesTest extends TestCase
{
    public function testCountsTheLinesAboveAndBelowTheFrameAndNotThoseInsideIt(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::withFrames($this->layout(), top: 150.0, bottom: 1110.0));
        $repeatedLines = RepeatedLines::of($draft);

        self::assertTrue($repeatedLines->includes('Kopf des Berichts'));
        self::assertTrue($repeatedLines->includes('Seite 7'));
        self::assertFalse($repeatedLines->includes('Titel im Text'));
    }

    public function testALineThatTheFrameLeavesInsideIsNotCounted(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::withFrames($this->layout(), top: 40.0, bottom: 1110.0));

        self::assertFalse(RepeatedLines::of($draft)->includes('Kopf des Berichts'));
    }

    public function testCountsNothingWithoutFrames(): void
    {
        $repeatedLines = RepeatedLines::of(StructureDraft::fromLayout($this->layout()));

        self::assertFalse($repeatedLines->includes('Kopf des Berichts'));
        self::assertFalse($repeatedLines->includes('Seite 7'));
    }

    public function testCountsALetterheadOnEveryPageWhereItIsARunningLineEvenOnAPageWithoutFrame(): void
    {
        $pages = array_map(static fn(int $number): \PdfReader\Layout\LayoutPage => LayoutBuilder::page([LayoutBuilder::line('Regierungsrat des Kantons', 91.0), LayoutBuilder::line('Text ' . $number, 300.0)]), [1, 2, 3]);
        $marks = array_fill(0, 3, [new \PdfReader\Layout\RunningRowMark(91.0, 110.0, \PdfReader\Layout\FrameEdge::Top, false)]);
        $layout = new PdfLayout($pages, textFrames: \PdfReader\Layout\TextFrames::ofPages([null, null, null], [], $marks));

        self::assertTrue(RepeatedLines::of(StructureDraft::fromLayout($layout))->includes('Regierungsrat des Kantons'));
    }

    private function layout(): PdfLayout
    {
        $pages = [];

        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = LayoutBuilder::page([
                LayoutBuilder::line('Kopf des Berichts', 40.0),
                LayoutBuilder::line('Titel im Text', 300.0),
                LayoutBuilder::line('Seite ' . $number, 1201.0),
            ]);
        }

        return LayoutBuilder::layout($pages);
    }
}
