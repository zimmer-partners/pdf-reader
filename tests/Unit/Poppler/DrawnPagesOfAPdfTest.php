<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Poppler\DrawnPagesOfAPdf;
use PHPUnit\Framework\TestCase;

final class DrawnPagesOfAPdfTest extends TestCase
{
    private const RATSCHLAG_PAGE = __DIR__ . '/../../fixtures/svg/ratschlag-25.0711.01-page-11.svg';
    private const ONE_LINE_LESS_THAN_THE_PAGE_HAS = 90;

    public function testKnowsItsPdfByItsBytes(): void
    {
        $drawnPages = DrawnPagesOfAPdf::of('%PDF-1.4 one');

        self::assertTrue($drawnPages->isOf('%PDF-1.4 one'));
        self::assertFalse($drawnPages->isOf('%PDF-1.4 two'), 'another PDF of the same length');
        self::assertFalse($drawnPages->isOf('%PDF-1.4 one '), 'a longer PDF');
    }

    public function testGivesWhatWasReadFromAPageAndNothingOfTheOthers(): void
    {
        $read = (new SvgDrawingReader())->readPage((string) file_get_contents(self::RATSCHLAG_PAGE), 10);
        $drawnPages = DrawnPagesOfAPdf::of('%PDF-');

        $drawnPages->remember(10, $read);

        self::assertSame($read['rules'], $drawnPages->rulesOf(10));
        self::assertSame($read['drawing'], $drawnPages->drawingOf(10));
        self::assertNull($drawnPages->rulesOf(9));
        self::assertNull($drawnPages->drawingOf(9));
    }

    public function testSaysAgainWhyAPageHasNoRulesAndKeepsItsDrawing(): void
    {
        $read = (new SvgDrawingReader(maxDrawnPathsPerPage: self::ONE_LINE_LESS_THAN_THE_PAGE_HAS))->readPage((string) file_get_contents(self::RATSCHLAG_PAGE), 10);
        $drawnPages = DrawnPagesOfAPdf::of('%PDF-');

        $drawnPages->remember(10, $read);

        self::assertInstanceOf(TextExtractionFailedException::class, $read['rules']);
        self::assertInstanceOf(TextExtractionFailedException::class, $drawnPages->rulesOf(10));
        self::assertSame($read['rules']->getMessage(), $drawnPages->rulesOf(10)->getMessage());
        self::assertSame($read['drawing'], $drawnPages->drawingOf(10));
    }

    /**
     * The trace of an exception holds the arguments of the calls (`zend.exception_ignore_args` is off by default), and one
     * of them is the SVG.
     */
    public function testKeepsNoExceptionBecauseItsTraceHoldsTheDrawing(): void
    {
        $read = (new SvgDrawingReader(maxDrawnPathsPerPage: self::ONE_LINE_LESS_THAN_THE_PAGE_HAS))->readPage((string) file_get_contents(self::RATSCHLAG_PAGE), 10);
        self::assertInstanceOf(TextExtractionFailedException::class, $read['rules']);
        $exception = \WeakReference::create($read['rules']);
        $drawnPages = DrawnPagesOfAPdf::of('%PDF-');

        $drawnPages->remember(10, $read);
        unset($read);

        self::assertNull($exception->get());
    }
}
