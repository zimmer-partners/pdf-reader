<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageFrame;
use PdfReader\Layout\TextFrames;
use PHPUnit\Framework\TestCase;

final class TextFramesTest extends TestCase
{
    public function testALineAboveTheTopEdgeIsInTheHeaderZoneAndALineBelowTheTextIsInTheFooterZone(): void
    {
        $frames = TextFrames::ofPages([$this->frame()]);

        self::assertTrue($frames->isInHeaderZone(0, 44.0, 12.0));
        self::assertFalse($frames->isInFooterZone(0, 44.0, 12.0));
        self::assertTrue($frames->isInFooterZone(0, 1144.0, 12.0));
        self::assertFalse($frames->isInHeaderZone(0, 1144.0, 12.0));
    }

    public function testALineInsideTheFrameIsInNeitherZone(): void
    {
        $frames = TextFrames::ofPages([$this->frame()]);

        self::assertFalse($frames->isInHeaderZone(0, 494.0, 12.0));
        self::assertFalse($frames->isInFooterZone(0, 494.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 494.0, 12.0));
    }

    public function testTheCenterOfTheLineDecidesNotItsTop(): void
    {
        $frames = TextFrames::ofPages([$this->frame()]);

        self::assertFalse($frames->isInHeaderZone(0, 90.0, 40.0));
        self::assertTrue($frames->isInHeaderZone(0, 70.0, 40.0));
    }

    public function testTheFootnoteAreaIsKnownOnlyForAFrameMeasuredOnThePageItself(): void
    {
        $frame = $this->frame();

        $withOwnFrame = TextFrames::ofPages([$frame], [$frame]);
        $withDocumentFrameOnly = TextFrames::ofPages([$frame], [null]);

        self::assertTrue($withOwnFrame->isInFootnoteArea(0, 1044.0, 12.0));
        self::assertFalse($withOwnFrame->isInFootnoteArea(0, 994.0, 12.0));
        self::assertFalse($withDocumentFrameOnly->isInFootnoteArea(0, 1044.0, 12.0));
        self::assertFalse(TextFrames::ofPages([$frame])->isInFootnoteArea(0, 1044.0, 12.0));
    }

    public function testTheFrameMeasuredOnThePageItselfIsKeptApartFromTheFrameThatApplies(): void
    {
        $document = new PageFrame(top: 90.0, bodyBottom: 1000.0, textBottom: 1000.0, left: 50.0, right: 800.0, bodyLineHeight: 18.0);
        $own = $this->frame();
        $frames = TextFrames::ofPages([$document, $document], [$own, null]);

        self::assertSame($own, $frames->measuredFrameOfPage(0));
        self::assertNull($frames->measuredFrameOfPage(1));
        self::assertNull($frames->measuredFrameOfPage(7));
        self::assertSame($document, $frames->frameOfPage(1));
    }

    public function testAPageWithoutAFrameAnswersFalseToEveryQuestion(): void
    {
        $frames = TextFrames::ofPages([null, $this->frame()], [$this->frame(), $this->frame()]);

        self::assertFalse($frames->hasFrame(0));
        self::assertFalse($frames->isInHeaderZone(0, 10.0, 12.0));
        self::assertFalse($frames->isInFooterZone(0, 1200.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 1044.0, 12.0));
        self::assertTrue($frames->hasFrame(1));
    }

    public function testAnUnknownPageIndexHasNoFrame(): void
    {
        $frames = TextFrames::ofPages([$this->frame()]);

        self::assertFalse($frames->hasFrame(5));
        self::assertFalse($frames->isInHeaderZone(5, 10.0, 12.0));
        self::assertFalse($frames->isInFooterZone(5, 1200.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(5, 1044.0, 12.0));
    }

    private function frame(): PageFrame
    {
        return new PageFrame(top: 100.0, bodyBottom: 1000.0, textBottom: 1100.0, left: 100.0, right: 800.0, bodyLineHeight: 18.0);
    }
}
