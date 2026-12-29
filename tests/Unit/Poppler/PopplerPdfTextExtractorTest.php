<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridFinder;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegion;
use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Tests\Support\RecordedPagesProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Which pages the extractor draws, with a process runner that answers with recorded pages: the layout asks for the rules
 * of the pages 2 and 5 of a document of six pages.
 */
final class PopplerPdfTextExtractorTest extends TestCase
{
    private const PDF = '%PDF-1.4 one';
    private const OTHER_PDF_OF_THE_SAME_LENGTH = '%PDF-1.4 two';
    private const PAGE_COUNT = 6;

    /** The drawings of the pages 1 to 6; those of 2 and 5 hold a grid, a graphic and the place of an image. */
    private const DRAWINGS = [
        1 => 'made-up-organigram-tree.svg',
        2 => 'gr-24.1391.01-page-9.svg',
        3 => 'gr-25.1220.01-page-4.svg',
        4 => 'ag-zofingen-er-page-15.svg',
        5 => 'gr-24.1391.01-page-9.svg',
        6 => 'newsletter-nhcf-page-7.svg',
    ];

    private float $now = 0.0;

    public function testDrawsOnlyThePagesThatTheLayoutDidNotDraw(): void
    {
        $runner = $this->runner();
        $extractor = $this->extractor($runner);

        $extractor->extractLayout(self::PDF);
        self::assertSame([2, 5], $runner->drawnPages);

        $scan = $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));

        self::assertSame([2, 5, 1, 3, 4, 6], $runner->drawnPages);
        self::assertEquals($this->extractor($this->runner())->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30)), $scan);
    }

    public function testDrawsEveryPageOnceWithoutALayoutBefore(): void
    {
        $runner = $this->runner();

        $scan = $this->extractor($runner)->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));

        self::assertSame([1, 2, 3, 4, 5, 6], $runner->drawnPages);
        self::assertTrue($scan->isComplete());
        self::assertSame([0, 1, 2, 4, 5], self::pageIndexesOf($scan->regions));
        self::assertSame([1, 2, 3, 4, 5], self::pageIndexesOf($scan->placedImages));
        self::assertSame([0, 1, 3, 4], self::pageIndexesOf($scan->drawnGrids));
    }

    public function testADifferentPdfNeverGetsTheDrawingsOfTheOneBefore(): void
    {
        $runner = $this->runner([self::OTHER_PDF_OF_THE_SAME_LENGTH => array_fill(1, self::PAGE_COUNT, 'made-up-plan-with-marks.svg')]);
        $extractor = $this->extractor($runner);
        $extractor->extractLayout(self::PDF);
        $runner->drawnPages = [];

        $scan = $extractor->extractVectorRegions(self::OTHER_PDF_OF_THE_SAME_LENGTH, self::PAGE_COUNT, TimeBudget::startingNow(30));

        self::assertSame([1, 2, 3, 4, 5, 6], $runner->drawnPages);
        self::assertSame([], $scan->drawnGrids);

        $extractor->extractLayout(self::OTHER_PDF_OF_THE_SAME_LENGTH);
        $extractor->extractLayout(self::PDF);

        self::assertSame([1, 2, 3, 4, 5, 6, 2, 5, 2, 5], $runner->drawnPages, 'only the PDF read last is kept, in the first pass too');
    }

    public function testAPageWithTooManyRuledLinesKeepsItsDrawing(): void
    {
        $pdf = self::OTHER_PDF_OF_THE_SAME_LENGTH;
        $pageOfManyLines = 'ratschlag-25.0711.01-page-11.svg';
        $lineCount = count((new SvgDrawingReader())->readRuledLines(self::drawing($pageOfManyLines))->lines);
        $runner = $this->runner([$pdf => [1 => self::DRAWINGS[1], 2 => $pageOfManyLines]]);
        $extractor = $this->extractor($runner, new SvgDrawingReader(maxDrawnPathsPerPage: $lineCount - 1));

        $layout = $extractor->extractLayout($pdf);
        $scan = $extractor->extractVectorRegions($pdf, 2, TimeBudget::startingNow(30));

        self::assertEquals(RulesShortfall::onEveryReading('page 2: The SVG of the page has more than ' . ($lineCount - 1) . ' ruled lines'), $layout->ruledLinesShortfall);
        self::assertSame([2, 1], $runner->drawnPages);
        self::assertSame([], $scan->failedPages);
        self::assertContains(1, self::pageIndexesOf($scan->regions));
    }

    public function testAFaultInTheSearchForGridsAppearsInTheSecondPassAndNotInTheLayout(): void
    {
        $brokenGridFinder = (new \ReflectionClass(DrawnGridFinder::class))->newInstanceWithoutConstructor();
        $extractor = $this->extractor($this->runner(), new SvgDrawingReader(gridFinder: $brokenGridFinder));

        self::assertEquals($this->extractor($this->runner())->extractLayout(self::PDF), $extractor->extractLayout(self::PDF));

        $this->expectException(\Error::class);

        $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));
    }

    public function testDrawsAPageAgainThatFailedOnlyInTheReadingOfTheRules(): void
    {
        $runner = $this->runner();
        $runner->pagesThatFailOnce = [5];
        $extractor = $this->extractor($runner);

        $layout = $extractor->extractLayout(self::PDF);
        $scan = $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));

        self::assertEquals(RulesShortfall::ofThisReading('page 5: pdftocairo failed'), $layout->ruledLinesShortfall);
        self::assertSame([2, 5, 1, 3, 4, 5, 6], $runner->drawnPages);
        self::assertTrue($scan->isComplete());
        self::assertContains(4, self::pageIndexesOf($scan->drawnGrids));
    }

    public function testDrawsThePagesThatTheTimeForTheRulesDidNotReach(): void
    {
        $runner = $this->runner();
        $runner->afterDrawing = fn(): float => $this->now += 1.0;
        $extractor = $this->extractor($runner);

        $layout = $extractor->extractLayout(self::PDF, TimeBudget::startingNow(1, fn(): float => $this->now));
        $scan = $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));

        self::assertEquals(RulesShortfall::ofThisReading('the time for the drawn rules is used up before page 5'), $layout->ruledLinesShortfall);
        self::assertSame([2, 1, 3, 4, 5, 6], $runner->drawnPages);
        self::assertTrue($scan->isComplete());
    }

    public function testAPageThatIsDrawnAlreadyCostsNoTime(): void
    {
        $runner = $this->runner();
        $runner->afterDrawing = fn(): float => $this->now += 1.0;
        $extractor = $this->extractor($runner);
        $extractor->extractLayout(self::PDF);

        // Three seconds are enough for the pages 1, 3 and 4; page 5 is there, page 6 is not.
        $scan = $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(3, fn(): float => $this->now));

        self::assertSame([2, 5, 1, 3, 4], $runner->drawnPages);
        self::assertSame(5, $scan->scannedPageCount);
        self::assertSame([], $scan->failedPages);
        self::assertContains(4, self::pageIndexesOf($scan->drawnGrids));
    }

    public function testLetsGoOfTheDrawingsAfterTheSecondPass(): void
    {
        $runner = $this->runner();
        $extractor = $this->extractor($runner);
        $extractor->extractLayout(self::PDF);
        $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));
        $runner->drawnPages = [];

        $extractor->extractLayout(self::PDF);

        self::assertSame([2, 5], $runner->drawnPages, 'nothing is kept once both passes are through');
    }

    public function testLetsGoOfTheDrawingsWhenTheSecondPassMeetsAFault(): void
    {
        $runner = $this->runner();
        $extractor = $this->extractor($runner);
        $extractor->extractLayout(self::PDF);
        $runner->afterDrawing = static fn() => throw new \LogicException('a fault');

        try {
            $extractor->extractVectorRegions(self::PDF, self::PAGE_COUNT, TimeBudget::startingNow(30));
            self::fail('The fault is not passed on');
        } catch (\LogicException) {
            $runner->afterDrawing = null;
            $runner->drawnPages = [];
        }

        $extractor->extractLayout(self::PDF);

        self::assertSame([2, 5], $runner->drawnPages);
    }

    public function testReadingTheLayoutOfTheSamePdfAgainDrawsNothing(): void
    {
        $runner = $this->runner();
        $extractor = $this->extractor($runner);

        $first = $extractor->extractLayout(self::PDF);
        $second = $extractor->extractLayout(self::PDF);

        self::assertSame([2, 5], $runner->drawnPages);
        self::assertEquals($first, $second);
    }

    /**
     * @param array<string, array<int, string>> $drawingsOfOtherPdfs the names of the drawings by page, by the bytes of the PDF
     */
    private function runner(array $drawingsOfOtherPdfs = []): RecordedPagesProcessRunner
    {
        $drawingsByPdf = array_map(
            static fn(array $names): array => array_map(self::drawing(...), $names),
            [self::PDF => self::DRAWINGS] + $drawingsOfOtherPdfs,
        );

        return new RecordedPagesProcessRunner(self::layoutThatAsksForThePages2And5(), $drawingsByPdf);
    }

    private function extractor(RecordedPagesProcessRunner $runner, SvgDrawingReader $drawingReader = new SvgDrawingReader()): PopplerPdfTextExtractor
    {
        return new PopplerPdfTextExtractor(processRunner: $runner, drawingReader: $drawingReader);
    }

    private static function drawing(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $name);
    }

    /**
     * The recorded page of a synopsis, whose columns make the reader ask for its rules, as the pages 2 and 5; the others
     * are empty.
     */
    private static function layoutThatAsksForThePages2And5(): string
    {
        $recorded = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-24.1692.01-p17.xml');
        $start = (int) strpos($recorded, '<page ');
        $page = substr($recorded, $start, (int) strpos($recorded, '</page>') + strlen('</page>') - $start);
        $pages = '';

        for ($number = 1; $number <= self::PAGE_COUNT; ++$number) {
            $pages .= in_array($number, [2, 5], true)
                ? str_replace('<page number="17"', sprintf('<page number="%d"', $number), $page)
                : sprintf('<page number="%d" position="absolute" top="0" left="0" height="1261" width="892"></page>', $number);
        }

        return substr($recorded, 0, $start) . $pages . '</pdf2xml>';
    }

    /**
     * @param list<VectorRegion|PlacedImage|DrawnGrid> $findings
     *
     * @return list<int> every page once
     */
    private static function pageIndexesOf(array $findings): array
    {
        return array_values(array_unique(array_map(static fn(VectorRegion|PlacedImage|DrawnGrid $finding): int => $finding->pageIndex, $findings)));
    }
}
