<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\VectorRegion;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\Profile\Conventions;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real pdftotext, pdfinfo, pdftohtml, pdfimages and pdftocairo. Skipped where poppler is not installed (brew
 * install poppler).
 */
final class PopplerPdfTextExtractorTest extends TestCase
{
    private const MOTION_PDF = __DIR__ . '/../../fixtures/pdf/motion-23.5123.01.pdf';
    /** One page with a side label that runs from the bottom up. */
    private const SIDE_LABEL_PDF = __DIR__ . '/../../fixtures/pdf/w9-page-1.pdf';
    /** Two pages without text: four boxes joined by lines on page 1, three thin rules on page 2. */
    private const VECTOR_BOXES_PDF = __DIR__ . '/../../fixtures/pdf/vector-boxes.pdf';
    /** Page content that places the image of pdfOfPages() 200 by 50 pt large, 50 pt from the left and 100 pt from the top. */
    private const DRAW_THE_IMAGE = "q 200 0 0 50 50 150 cm /Image Do Q\n";

    protected function setUp(): void
    {
        foreach (['pdftotext', 'pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo'] as $program) {
            exec('command -v ' . $program . ' 2>/dev/null', $output, $status);
            if ($status !== 0) {
                self::markTestSkipped($program . ' is not installed');
            }
        }
    }

    public function testBuiltFromTheDefaultLimitsItEqualsTheDefaultExtractor(): void
    {
        self::assertEquals(new PopplerPdfTextExtractor(), PopplerPdfTextExtractor::forLimits(new PopplerLimits()));
    }

    public function testTakesEveryLimitFromPopplerLimits(): void
    {
        $limits = new PopplerLimits(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12);
        $expected = new PopplerPdfTextExtractor(
            timeoutSeconds: 3,
            maxTextBytes: 4,
            maxLayoutBytes: 6,
            layoutTimeoutSeconds: 5,
            maxPageSvgBytes: 10,
            drawingReader: new SvgDrawingReader(11, 12),
            pdfinfoTimeoutSeconds: 1,
            pdfinfoMaxOutputBytes: 2,
            pdfimagesTimeoutSeconds: 7,
            pdfimagesMaxOutputBytes: 8,
            pdftocairoPageTimeoutSeconds: 9,
        );

        self::assertEquals($expected, PopplerPdfTextExtractor::forLimits($limits));
    }

    public function testRefusesAnImageListLargerThanItsLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(pdfimagesMaxOutputBytes: 10))->extractImages($this->motionPdf());
    }

    public function testRefusesAPageCountReportLargerThanItsLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(pdfinfoMaxOutputBytes: 10))->pageCount($this->motionPdf());
    }

    public function testCountsThePagesOfADocument(): void
    {
        self::assertSame(2, (new PopplerPdfTextExtractor())->pageCount($this->motionPdf()));
    }

    public function testExtractsTheTextInUtf8(): void
    {
        $text = (new PopplerPdfTextExtractor())->extractText($this->motionPdf());

        self::assertStringContainsString('Motion betreffend Schaffung einer Fachstelle «Schule und Kultur»', $text);
        self::assertStringContainsString('Zürich', $text);
        self::assertSame(2, substr_count($text, "\f"), 'one form feed per page');
    }

    public function testLeavesNoTemporaryFileBehind(): void
    {
        $before = glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: [];

        (new PopplerPdfTextExtractor())->pageCount($this->motionPdf());

        self::assertSame($before, glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: []);
    }

    public function testRefusesAFileThatIsNoPdf(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor())->pageCount('this is not a pdf');
    }

    public function testRefusesTextOfAFileThatIsNoPdf(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor())->extractText('this is not a pdf');
    }

    public function testStopsWhenTheTimeLimitIsReached(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(timeoutSeconds: 0))->extractText($this->motionPdf());
    }

    public function testReadsTheLayoutOfADocument(): void
    {
        $layout = (new PopplerPdfTextExtractor())->extractLayout($this->motionPdf());

        self::assertCount(2, $layout->pages);
        self::assertStringStartsWith('Motion betreffend Schaffung einer Fachstelle «Schule und Kultur»', $layout->pages[0]->lines[0]->text);
        self::assertGreaterThan(5, $layout->pages[0]->lines[0]->fontSize);
    }

    public function testRefusesAFileThatIsNotAPdfWhenReadingTheLayout(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor())->extractLayout('this is not a pdf');
    }

    public function testLeavesNoTemporaryFileBehindWhenReadingTheLayoutFails(): void
    {
        $before = glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: [];

        try {
            (new PopplerPdfTextExtractor())->extractLayout('this is not a pdf');
            self::fail('Expected an exception');
        } catch (TextExtractionFailedException) {
            // expected
        }

        self::assertSame($before, glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: []);
    }

    public function testReadsTheLayoutWithItsOwnTimeLimit(): void
    {
        $extractor = new PopplerPdfTextExtractor(layoutTimeoutSeconds: 0);

        self::assertStringContainsString('Zürich', $extractor->extractText($this->motionPdf()), 'the plain text keeps its own limit');
        $this->expectException(TextExtractionFailedException::class);

        $extractor->extractLayout($this->motionPdf());
    }

    public function testCountsPagesWithItsOwnTimeLimitForPdfinfo(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(pdfinfoTimeoutSeconds: 0))->pageCount($this->motionPdf());
    }

    public function testListsImagesWithItsOwnTimeLimitForPdfimages(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(pdfimagesTimeoutSeconds: 0))->extractImages($this->motionPdf());
    }

    public function testRefusesALayoutLargerThanItsSizeLimit(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(maxLayoutBytes: 1_000))->extractLayout($this->motionPdf());
    }

    public function testListsNoImagesForADocumentWithoutImages(): void
    {
        self::assertSame([], (new PopplerPdfTextExtractor())->extractImages($this->motionPdf()));
    }

    public function testRefusesAFileThatIsNotAPdfWhenListingTheImages(): void
    {
        $before = glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: [];

        try {
            (new PopplerPdfTextExtractor())->extractImages('this is not a pdf');
            self::fail('Expected an exception');
        } catch (TextExtractionFailedException) {
            // expected
        }

        self::assertSame($before, glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: [], 'the temporary file is gone');
    }

    public function testKeepsTheLayoutWithinThirtySecondsAndTenMegabytesByDefault(): void
    {
        $defaults = [];
        foreach ((new \ReflectionMethod(PopplerPdfTextExtractor::class, '__construct'))->getParameters() as $parameter) {
            if ($parameter->isDefaultValueAvailable()) {
                $defaults[$parameter->getName()] = $parameter->getDefaultValue();
            }
        }

        self::assertSame(30, $defaults['layoutTimeoutSeconds'] ?? null);
        self::assertSame(10_000_000, $defaults['maxLayoutBytes'] ?? null);
    }

    public function testWorksAsBeforeWhileTheTimeBudgetLasts(): void
    {
        $budget = TimeBudget::startingNow(45);
        $extractor = new PopplerPdfTextExtractor();

        self::assertSame(2, $extractor->pageCount($this->motionPdf(), $budget));
        self::assertCount(2, $extractor->extractLayout($this->motionPdf(), $budget)->pages);
        self::assertStringContainsString('Zürich', $extractor->extractText($this->motionPdf(), $budget));
        self::assertSame([], $extractor->extractImages($this->motionPdf(), $budget));
    }

    public function testTheLayoutHoldsTheRotatedWordsOfASideLabel(): void
    {
        $layout = (new PopplerPdfTextExtractor())->extractLayout($this->sideLabelPdf(), TimeBudget::startingNow(45));

        self::assertSame([], $layout->wordBoxShortfalls);
        self::assertSame([0], array_keys($layout->rotatedWords));
        self::assertSame(
            ['Print', 'or', 'type.', 'See', 'Specific', 'Instructions', 'on', 'page', '3.'],
            array_map(static fn(RotatedWord $word): string => $word->text, $layout->rotatedWords[0]),
        );
    }

    public function testABudgetUsedUpBeforeTheWordBoxesCostsOnlyThem(): void
    {
        // The clock is read when the budget starts and for the limit of pdftohtml, before the word boxes need it.
        $budget = TimeBudget::startingNow(45, $this->clockThatJumps(45.0, readingsBefore: 2));
        $layout = (new PopplerPdfTextExtractor())->extractLayout($this->sideLabelPdf(), $budget);

        self::assertEquals(
            [0 => WordBoxShortfall::ofThisReading('The time budget of 45 seconds for the conversion is used up before the word boxes')],
            $layout->wordBoxShortfalls,
        );
        self::assertNotSame([], $layout->pages[0]->lines);
    }

    public function testWordBoxesOverTheLimitOfTheTextAreAShortfallOnEveryReading(): void
    {
        $layout = (new PopplerPdfTextExtractor(maxTextBytes: 1_000))->extractLayout($this->sideLabelPdf());

        self::assertEquals([0 => WordBoxShortfall::onEveryReading('pdftotext wrote more than 1000 bytes')], $layout->wordBoxShortfalls);
        self::assertNotSame([], $layout->pages[0]->lines);
    }

    public function testFindsTheGraphicOfADrawnPage(): void
    {
        $scan = (new PopplerPdfTextExtractor())->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30));

        self::assertTrue($scan->isComplete());
        self::assertSame(2, $scan->scannedPageCount);
        self::assertCount(1, $scan->regions, 'the rules of page 2 are no graphic');
        $backgroundBoxes = $scan->regions[0]->backgroundBoxes;
        self::assertCount(4, $backgroundBoxes, 'the four boxes are filled rectangles');
        self::assertTrue($scan->regions[0]->isJoinedByConnectors, 'only the three connectors join the four boxes');
        self::assertEqualsWithDelta(new VectorRegion(0, 273.2, 149.8, 513.0, 569.3, 4, 1262.8, backgroundBoxes: $backgroundBoxes, isJoinedByConnectors: true), $scan->regions[0], 1.0);
    }

    public function testFindsNoGraphicInTheMotion(): void
    {
        $scan = (new PopplerPdfTextExtractor())->extractVectorRegions($this->motionPdf(), 2, TimeBudget::startingNow(30));

        self::assertTrue($scan->isComplete());
        self::assertSame([], $scan->regions);
    }

    public function testFindsThePlaceOfAnImageOfThePage(): void
    {
        $pdf = self::pdfOfPages([self::DRAW_THE_IMAGE]);

        $images = (new PopplerPdfTextExtractor())->extractImages($pdf);
        $scan = (new PopplerPdfTextExtractor())->extractVectorRegions($pdf, 1, TimeBudget::startingNow(30));

        self::assertTrue($scan->isComplete());
        self::assertCount(1, $images);
        self::assertCount(1, $scan->placedImages);
        self::assertSame([$images[0]->widthPixels, $images[0]->heightPixels], [$scan->placedImages[0]->widthPixels, $scan->placedImages[0]->heightPixels]);
        self::assertEqualsWithDelta(new PlacedImage(0, 8, 2, top: 150.0, left: 75.0, bottom: 225.0, right: 375.0, sheetWidth: 450.0, sheetHeight: 450.0), $scan->placedImages[0], 1.0);
    }

    public function testAPageThatFailsCostsOnlyItsOwnPlacedImages(): void
    {
        $manyRules = str_repeat("10 10 m 90 90 l S\n", 200);
        $pdf = self::pdfOfPages([self::DRAW_THE_IMAGE, self::DRAW_THE_IMAGE . $manyRules, self::DRAW_THE_IMAGE]);

        $scan = (new PopplerPdfTextExtractor(maxPageSvgBytes: 5_000))->extractVectorRegions($pdf, 3, TimeBudget::startingNow(30));

        self::assertSame([2], $scan->failedPages);
        self::assertSame([0, 2], array_map(static fn(PlacedImage $image): int => $image->pageIndex, $scan->placedImages));
    }

    public function testScansNoPageWhenTheBudgetIsUsedUp(): void
    {
        $scan = (new PopplerPdfTextExtractor())->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30, $this->clockThatJumps(30.0)));

        self::assertSame(0, $scan->scannedPageCount);
        self::assertSame([], $scan->regions);
        self::assertSame('2 of 2 pages not scanned within the time budget', $scan->shortfall());
    }

    public function testSkipsAPageWhoseDrawingIsLargerThanTheLimit(): void
    {
        $scan = (new PopplerPdfTextExtractor(maxPageSvgBytes: 1_500))->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30));

        self::assertSame([1], $scan->failedPages, 'the drawing of page 1 has about 2 KB, the one of page 2 less than 1.5 KB');
        self::assertSame(2, $scan->scannedPageCount);
        self::assertSame([], $scan->regions);
        self::assertSame('pdftocairo wrote more than 1500 bytes', $scan->firstFailure);
    }

    public function testSkipsEveryPageWhenPdftocairoFails(): void
    {
        $scan = (new PopplerPdfTextExtractor(pdftocairoProgram: 'false'))->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30));

        self::assertSame([1, 2], $scan->failedPages);
        self::assertSame([], $scan->regions);
    }

    public function testSkipsEveryPageWhenPdftocairoExceedsItsPageTimeLimit(): void
    {
        $extractor = new PopplerPdfTextExtractor(pdftocairoPageTimeoutSeconds: 0);

        $scan = $extractor->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30));

        self::assertSame([1, 2], $scan->failedPages);
        self::assertSame([], $scan->regions);
    }

    public function testReturnsAnEmptyScanInsteadOfThrowingWhenNoTemporaryFileCanBeCreated(): void
    {
        $extractor = new PopplerPdfTextExtractor(temporaryDirectory: sys_get_temp_dir() . '/missing-directory');

        $scan = $extractor->extractVectorRegions($this->vectorBoxesPdf(), 2, TimeBudget::startingNow(30));

        self::assertSame([], $scan->regions);
        self::assertSame(2, $scan->pageCount);
        self::assertSame(0, $scan->scannedPageCount);
        self::assertSame([1, 2], $scan->failedPages);
        self::assertSame('Cannot create a temporary file for poppler', $scan->firstFailure);
        self::assertFalse($scan->isComplete());
    }

    public function testStillThrowsFromTheOtherStepsWhenNoTemporaryFileCanBeCreated(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new PopplerPdfTextExtractor(temporaryDirectory: sys_get_temp_dir() . '/missing-directory'))->pageCount($this->vectorBoxesPdf());
    }

    public function testLeavesNoTemporaryFileBehindWhenScanningForGraphics(): void
    {
        $before = glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: [];

        (new PopplerPdfTextExtractor())->extractVectorRegions('this is not a pdf', 1, TimeBudget::startingNow(30));

        self::assertSame($before, glob(sys_get_temp_dir() . '/pdfreader-pdf*') ?: []);
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function steps(): iterable
    {
        yield 'pdfinfo' => ['pageCount'];
        yield 'pdftohtml' => ['extractLayout'];
        yield 'pdftotext' => ['extractText'];
        yield 'pdfimages' => ['extractImages'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('steps')]
    public function testGivesAStepNoMoreTimeThanTheBudgetHasLeft(string $step): void
    {
        $usedUpBudget = TimeBudget::startingNow(45, $this->clockThatJumps(45.0));

        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('timed out after 0 seconds');

        (new PopplerPdfTextExtractor())->{$step}($this->motionPdf(), $usedUpBudget);
    }

    /**
     * A clock that stands at 0 for its first readings (the first one starts the budget) and has moved on by $seconds
     * afterwards.
     *
     * @return \Closure(): float
     */
    private function clockThatJumps(float $seconds, int $readingsBefore = 1): \Closure
    {
        $readings = 0;

        return static function () use (&$readings, $seconds, $readingsBefore): float {
            return $readings++ < $readingsBefore ? 0.0 : $seconds;
        };
    }

    private function sideLabelPdf(): string
    {
        return (string) file_get_contents(self::SIDE_LABEL_PDF);
    }

    private function motionPdf(): string
    {
        return (string) file_get_contents(self::MOTION_PDF);
    }

    /**
     * A PDF with one page of 300 by 300 pt for each content; every page can place the same image of 8 by 2 pixels.
     *
     * @param non-empty-list<string> $contents
     */
    private static function pdfOfPages(array $contents): string
    {
        $firstPageObject = 4;
        $pageObjects = array_map(static fn(int $index): int => $firstPageObject + 2 * $index, array_keys($contents));
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            sprintf('<< /Type /Pages /Count %d /Kids [%s] >>', count($contents), implode(' ', array_map(static fn(int $number): string => $number . ' 0 R', $pageObjects))),
            "<< /Type /XObject /Subtype /Image /Width 8 /Height 2 /ColorSpace /DeviceGray /BitsPerComponent 8 /Length 16 >>\nstream\n" . str_repeat('@', 16) . "\nendstream",
        ];

        foreach ($contents as $index => $content) {
            $objects[] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] /Resources << /XObject << /Image 3 0 R >> >> /Contents %d 0 R >>', $pageObjects[$index] + 1);
            $objects[] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($content), $content);
        }

        $pdf = "%PDF-1.4\n";
        $crossReferences = "0000000000 65535 f \n";

        foreach ($objects as $index => $object) {
            $crossReferences .= sprintf("%010d 00000 n \n", strlen($pdf));
            $pdf .= sprintf("%d 0 obj\n%s\nendobj\n", $index + 1, $object);
        }

        $size = count($objects) + 1;

        return $pdf . sprintf("xref\n0 %d\n%strailer\n<< /Size %d /Root 1 0 R >>\nstartxref\n%d\n%%%%EOF\n", $size, $crossReferences, $size, strlen($pdf));
    }

    private function vectorBoxesPdf(): string
    {
        return (string) file_get_contents(self::VECTOR_BOXES_PDF);
    }
}
