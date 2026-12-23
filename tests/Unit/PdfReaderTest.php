<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PdfReader\Cache\CacheKey;
use PdfReader\Document\Document;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\PdfFileNotReadableException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Exception\TooManyPagesException;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\PdfReader;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\JsonRenderer;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;
use PdfReader\Tests\Support\ArrayParseCache;
use PdfReader\Tests\Support\FakePdfTextExtractor;
use PHPUnit\Framework\TestCase;

final class PdfReaderTest extends TestCase
{
    private const PDF = 'pdf bytes';

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
    }

    /**
     * Only proves that the constructor accepts no extractor; that the built extractor uses the limits of the settings
     * is checked by PdfReaderIntegrationTest::testReadsWithTheLimitsOfItsSettingsWhenNoExtractorIsGiven.
     */
    public function testBuildsItsOwnExtractorWhenNoneIsGiven(): void
    {
        self::assertInstanceOf(PdfReader::class, new PdfReader(Profile::standard(), extractor: null));
    }

    public function testBuildsItsOwnExtractorWithTheConventionsOfTheProfile(): void
    {
        $extractorOf = static fn(PdfReader $reader): mixed => new \ReflectionProperty($reader, 'extractor')->getValue($reader);
        $conventions = new Conventions(thousandsSeparators: [',']);

        $reader = new PdfReader(Profile::standard($conventions));

        self::assertEquals(PopplerPdfTextExtractor::forLimits(new PopplerLimits(), $conventions), $extractorOf($reader));
        self::assertNotEquals(PopplerPdfTextExtractor::forLimits(new PopplerLimits()), $extractorOf($reader));
    }

    public function testParsesAPdfAndStoresTheDocumentUnderTheKeyOfItsBytes(): void
    {
        $cache = new ArrayParseCache();
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $this->extractor());

        $document = $reader->parsePdf(self::PDF);

        $key = CacheKey::forPdfAndProfile(self::PDF, Profile::standard());
        self::assertSame([$key->value], array_keys($cache->documents));
        self::assertSame($document->toArray(), $cache->documents[$key->value]->toArray());
    }

    public function testDoesNotStoreADocumentWhoseDrawnRulesWereNotReadInTime(): void
    {
        $cache = new ArrayParseCache();

        $document = $this->parseWithRulesShortfall(RulesShortfall::ofThisReading('page 1: pdftocairo timed out after 5 seconds'), $cache);

        self::assertNotSame([], $document->blocks, 'the document is answered');
        self::assertSame([], $cache->documents, 'the next reading may get the rules');
    }

    public function testStoresADocumentWhoseDrawnRulesCanNeverBeRead(): void
    {
        $cache = new ArrayParseCache();

        $this->parseWithRulesShortfall(RulesShortfall::onEveryReading('page 1: the drawing is too large'), $cache);

        self::assertCount(1, $cache->documents);
    }

    public function testDoesNotStoreADocumentWithAPageWhoseWordBoxesAnotherReadingMayGet(): void
    {
        $cache = new ArrayParseCache();

        $document = $this->parseWithWordBoxShortfalls([
            0 => WordBoxShortfall::onEveryReading('pdftotext wrote too much'),
            1 => WordBoxShortfall::ofThisReading('pdftotext timed out after 60 seconds'),
        ], $cache);

        self::assertNotSame([], $document->blocks, 'the document is answered');
        self::assertSame([], $cache->documents, 'the next reading may get the word boxes');
    }

    public function testStoresADocumentWhoseMissingWordBoxesCanNeverBeRead(): void
    {
        $cache = new ArrayParseCache();

        $this->parseWithWordBoxShortfalls([0 => WordBoxShortfall::onEveryReading('pdftotext wrote too much')], $cache);

        self::assertCount(1, $cache->documents);
    }

    public function testStoresADocumentWithAPageThatCouldNotBeTurned(): void
    {
        $cache = new ArrayParseCache();
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: new PdfLayout($layout->pages, $layout->outline, pagesNotTurned: [0 => 'unexpected TypeError']));

        (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor))->parsePdf(self::PDF);

        self::assertCount(1, $cache->documents, 'the fault is the same on every reading');
    }

    public function testDoesNotStoreADocumentWhosePlainTextBesideTheLayoutFailed(): void
    {
        $cache = new ArrayParseCache();
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout(), failures: ['extractText' => new TextExtractionFailedException('pdftotext timed out')]);

        $document = (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor))->parsePdf(self::PDF);

        self::assertNotSame([], $document->blocks, 'the document of the layout is answered');
        self::assertSame([], $cache->documents, 'the next reading may get the scan pages');
    }

    private function parseWithRulesShortfall(RulesShortfall $shortfall, ArrayParseCache $cache): Document
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: new PdfLayout($layout->pages, $layout->outline, ruledLinesShortfall: $shortfall));

        return (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor))->parsePdf(self::PDF);
    }

    /**
     * @param array<int, WordBoxShortfall> $shortfalls by page index
     */
    private function parseWithWordBoxShortfalls(array $shortfalls, ArrayParseCache $cache): Document
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: new PdfLayout($layout->pages, $layout->outline, wordBoxShortfalls: $shortfalls));

        return (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor))->parsePdf(self::PDF);
    }

    public function testAnswersTheSecondCallWithTheSameBytesFromTheCacheWithoutAnyExtractorCall(): void
    {
        $cache = new ArrayParseCache();
        $first = (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $this->extractor()))->parsePdf(self::PDF);
        $secondExtractor = $this->extractor();
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $secondExtractor);

        $opened = $reader->openPdf(self::PDF);

        self::assertTrue($opened->isCached());
        self::assertNull($opened->pageCount);
        self::assertSame($first->toArray(), $opened->parseDocument()->toArray());
        self::assertSame([], $secondExtractor->calls);
    }

    public function testReportsTheReadingOfAConversionOnce(): void
    {
        $reports = [];
        $settings = new ReaderSettings(readingReporter: static function (ReadingReport $report) use (&$reports): void {
            $reports[] = $report;
        });

        (new PdfReader(Profile::standard(), $settings, new ArrayParseCache(), $this->extractor()))->parsePdf(self::PDF);

        self::assertCount(1, $reports);
        self::assertSame(ReadingPath::Layout, $reports[0]->path);
    }

    public function testCachesTheDocumentWhenTheReadingReporterThrows(): void
    {
        $cache = new ArrayParseCache();
        $settings = new ReaderSettings(readingReporter: static fn(ReadingReport $report): never => throw new \LogicException('reporter broke'));

        $document = (new PdfReader(Profile::standard(), $settings, $cache, $this->extractor()))->parsePdf(self::PDF);
        $opened = (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $this->extractor()))->openPdf(self::PDF);

        self::assertTrue($opened->isCached());
        self::assertSame($document->toArray(), $opened->parseDocument()->toArray());
    }

    public function testGivesNoReportForADocumentOfTheCache(): void
    {
        $cache = new ArrayParseCache();
        (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $this->extractor()))->parsePdf(self::PDF);
        $reports = [];
        $settings = new ReaderSettings(readingReporter: static function (ReadingReport $report) use (&$reports): void {
            $reports[] = $report;
        });

        (new PdfReader(Profile::standard(), $settings, $cache, $this->extractor()))->parsePdf(self::PDF);

        self::assertSame([], $reports);
    }

    public function testGivesNoReportForAPdfWithoutText(): void
    {
        $reports = [];
        $settings = new ReaderSettings(readingReporter: static function (ReadingReport $report) use (&$reports): void {
            $reports[] = $report;
        });
        $extractor = new FakePdfTextExtractor(rawText: '1', failures: ['extractLayout' => new TextExtractionFailedException('no layout')]);

        try {
            (new PdfReader(Profile::standard(), $settings, null, $extractor))->parsePdf(self::PDF);
            self::fail('A PDF without text must be refused.');
        } catch (NoTextException) {
            self::assertSame([], $reports);
        }
    }

    public function testAnotherProfileVersionDoesNotSeeTheEntry(): void
    {
        $cache = new ArrayParseCache();
        (new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $this->extractor()))->parsePdf(self::PDF);
        $otherProfile = Profile::standard()->withIdentity('standard', '99');
        $extractor = $this->extractor();

        $opened = (new PdfReader($otherProfile, new ReaderSettings(), $cache, $extractor))->openPdf(self::PDF);

        self::assertFalse($opened->isCached());
        self::assertSame(2, $opened->pageCount);
    }

    public function testRefusesMoreThanTheMaximumOfPagesAndCachesNothing(): void
    {
        $cache = new ArrayParseCache();
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(maxPages: 1), $cache, $this->extractor(pageCount: 2));

        try {
            $reader->openPdf(self::PDF);
            self::fail('Too many pages must be refused.');
        } catch (TooManyPagesException $exception) {
            self::assertSame(2, $exception->pageCount);
            self::assertSame(1, $exception->maxPages);
            self::assertSame([], $cache->documents);
        }
    }

    public function testAcceptsExactlyTheMaximumOfPages(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(maxPages: 2), null, $this->extractor(pageCount: 2));

        self::assertSame(2, $reader->openPdf(self::PDF)->pageCount);
    }

    public function testLetsAPdfWithoutTextPropagateAndCachesNothing(): void
    {
        $cache = new ArrayParseCache();
        $extractor = new FakePdfTextExtractor(rawText: '1', failures: ['extractLayout' => new TextExtractionFailedException('no layout')]);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor);

        try {
            $reader->parsePdf(self::PDF);
            self::fail('A PDF without text must be refused.');
        } catch (NoTextException) {
            self::assertSame([], $cache->documents);
        }
    }

    public function testLetsAFailingPopplerStepPropagateAndCachesNothing(): void
    {
        $cache = new ArrayParseCache();
        $extractor = new FakePdfTextExtractor(failures: [
            'extractLayout' => new TextExtractionFailedException('no layout'),
            'extractText' => new TextExtractionFailedException('no text'),
        ]);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), $cache, $extractor);

        try {
            $reader->parsePdf(self::PDF);
            self::fail('A failing poppler step must propagate.');
        } catch (TextExtractionFailedException) {
            self::assertSame([], $cache->documents);
        }
    }

    public function testLetsAFailingPageCountPropagate(): void
    {
        $extractor = new FakePdfTextExtractor(failures: ['pageCount' => new TextExtractionFailedException('no pdfinfo')]);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $extractor);

        $this->expectException(TextExtractionFailedException::class);

        $reader->openPdf(self::PDF);
    }

    public function testConvertsOnlyOnceWhenTheOpenedPdfIsParsedTwice(): void
    {
        $extractor = $this->extractor();
        $opened = (new PdfReader(Profile::standard(), new ReaderSettings(), null, $extractor))->openPdf(self::PDF);

        $first = $opened->parseDocument();
        $second = $opened->parseDocument();

        self::assertSame($first, $second);
        self::assertSame(1, count(array_keys($extractor->calls, 'extractLayout', true)));
    }

    public function testGivesTheBudgetStartedInOpenPdfToEveryStepOfTheConversion(): void
    {
        $extractor = $this->extractor();
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $extractor);

        $reader->parsePdf(self::PDF);

        $budget = $extractor->budgetOfCall('pageCount');
        self::assertNotNull($budget);
        self::assertSame($budget, $extractor->budgetOfCall('extractLayout'));
        self::assertSame($budget, $extractor->budgetOfCall('extractImages'));
    }

    public function testStartsTheConversionBudgetWithTheSecondsAndTheClockOfTheSettings(): void
    {
        $now = 500.0;
        $extractor = $this->extractor();
        $settings = new ReaderSettings(conversionBudgetSeconds: 9, clock: function () use (&$now): float {
            return $now;
        });

        (new PdfReader(Profile::standard(), $settings, null, $extractor))->openPdf(self::PDF);
        $now = 502.0;

        self::assertSame(7, $extractor->budgetOfCall('pageCount')?->remainingSeconds());
    }

    public function testReleasesTheBytesOfThePdfAfterTheConversion(): void
    {
        $opened = (new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor()))->openPdf(self::PDF);

        $opened->parseDocument();

        self::assertNull((new \ReflectionProperty($opened, 'conversion'))->getValue($opened));
    }

    public function testStaysNotCachedAfterTheConversion(): void
    {
        $opened = (new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor()))->openPdf(self::PDF);

        $opened->parseDocument();

        self::assertFalse($opened->isCached());
    }

    public function testStartsNoConversionBeforeTheOpenedPdfIsParsed(): void
    {
        $extractor = $this->extractor();

        (new PdfReader(Profile::standard(), new ReaderSettings(), null, $extractor))->openPdf(self::PDF);

        self::assertSame(['pageCount'], $extractor->calls);
    }

    public function testWorksWithoutACache(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor());

        $opened = $reader->openPdf(self::PDF);

        self::assertFalse($opened->isCached());
        self::assertNotSame([], $opened->parseDocument()->blocks);
    }

    public function testParsesAFileLikeItsBytes(): void
    {
        $file = $this->createFileWithContent(self::PDF);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor());

        self::assertSame($reader->parsePdf(self::PDF)->toArray(), $reader->parsePdfFile($file)->toArray());
    }

    public function testRefusesAMissingFileWithoutNamingItsPath(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor());
        $path = sys_get_temp_dir() . '/pdf-reader-missing-' . uniqid();

        try {
            $reader->parsePdfFile($path);
            self::fail('A missing file must be refused.');
        } catch (PdfFileNotReadableException $exception) {
            self::assertStringNotContainsString($path, $exception->getMessage());
        }
    }

    public function testRefusesAFileLargerThanTheLimitWithoutNamingItsPath(): void
    {
        $file = $this->createFileWithContent(self::PDF);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(maxPdfBytes: 3), null, $this->extractor());

        try {
            $reader->parsePdfFile($file);
            self::fail('A file over the limit must be refused.');
        } catch (PdfFileNotReadableException $exception) {
            self::assertStringNotContainsString($file, $exception->getMessage());
            self::assertStringContainsString('3 bytes', $exception->getMessage());
        }
    }

    public function testRefusesADirectoryAsFile(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor());

        $this->expectException(PdfFileNotReadableException::class);

        $reader->parsePdfFile(sys_get_temp_dir());
    }

    public function testRefusesAFileLargerThanTheLimitAndAcceptsOneOfExactlyTheLimit(): void
    {
        $file = $this->createFileWithContent(self::PDF);
        $extractor = $this->extractor();

        $accepting = new PdfReader(Profile::standard(), new ReaderSettings(maxPdfBytes: strlen(self::PDF)), null, $extractor);
        self::assertNotSame([], $accepting->parsePdfFile($file)->blocks);

        $refusing = new PdfReader(Profile::standard(), new ReaderSettings(maxPdfBytes: strlen(self::PDF) - 1), null, $extractor);
        $this->expectException(PdfFileNotReadableException::class);
        $refusing->parsePdfFile($file);
    }

    public function testRendersADocumentWithTheGivenRenderer(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), null, $this->extractor());
        $document = new Document('Titel', []);

        self::assertSame((new JsonRenderer())->renderDocument($document), $reader->renderDocument($document, new JsonRenderer()));
        self::assertSame((new HtmlRenderer())->renderDocument($document), $reader->renderDocument($document, new HtmlRenderer()));
    }

    private function extractor(int $pageCount = 2): FakePdfTextExtractor
    {
        return new FakePdfTextExtractor(pageCount: $pageCount, layout: $this->motionLayout());
    }

    private function motionLayout(): PdfLayout
    {
        $xml = file_get_contents(__DIR__ . '/../fixtures/layout/motion-23.5123.01.xml');
        self::assertNotFalse($xml);

        return (new PopplerXmlLayoutReader())->read($xml);
    }

    private function createFileWithContent(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'pdf-reader-facade-');
        self::assertNotFalse($file);
        file_put_contents($file, $content);
        $this->temporaryFiles[] = $file;

        return $file;
    }
}
