<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration;

use PdfReader\Cache\FileParseCache;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Exception\TooManyPagesException;
use PdfReader\PdfReader;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\JsonRenderer;
use PdfReader\Render\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

/**
 * Runs the facade with the real poppler programs.
 */
final class PdfReaderIntegrationTest extends TestCase
{
    private const MOTION_PDF = __DIR__ . '/../fixtures/pdf/motion-23.5123.01.pdf';
    private const ONE_DAY_IN_SECONDS = 86_400;
    private const CACHE_SIZE_LIMIT_IN_BYTES = 10_000_000;

    private string $cacheDirectory;

    protected function setUp(): void
    {
        foreach (['pdftotext', 'pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo'] as $program) {
            exec('command -v ' . $program . ' 2>/dev/null', $output, $status);
            if ($status !== 0) {
                self::markTestSkipped($program . ' is not installed');
            }
        }

        $this->cacheDirectory = sys_get_temp_dir() . '/pdf-reader-facade-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->cacheDirectory . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->cacheDirectory);
    }

    public function testParsesARealPdfAndAnswersTheSecondCallFromTheCache(): void
    {
        $cache = new FileParseCache($this->cacheDirectory, self::ONE_DAY_IN_SECONDS, self::CACHE_SIZE_LIMIT_IN_BYTES);
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(), $cache);

        $document = $reader->parsePdfFile(self::MOTION_PDF);
        $entriesAfterFirstCall = glob($this->cacheDirectory . '/*') ?: [];
        $opened = $reader->openPdf((string) file_get_contents(self::MOTION_PDF));

        self::assertNotSame([], $document->blocks);
        self::assertCount(1, $entriesAfterFirstCall);
        self::assertTrue($opened->isCached());
        self::assertSame($document->toArray(), $opened->parseDocument()->toArray());
        self::assertCount(1, glob($this->cacheDirectory . '/*') ?: []);
    }

    public function testRendersARealDocumentWithEveryRenderer(): void
    {
        $reader = new PdfReader(Profile::standard());
        $document = $reader->parsePdfFile(self::MOTION_PDF);

        self::assertNotSame('', $reader->renderDocument($document, new JsonRenderer()));
        self::assertNotSame('', $reader->renderDocument($document, new HtmlRenderer()));
        self::assertNotSame('', $reader->renderDocument($document, new MarkdownRenderer()));
    }

    public function testRefusesAPdfWithMorePagesThanTheLimit(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(maxPages: 1));

        $this->expectException(TooManyPagesException::class);

        $reader->parsePdfFile(self::MOTION_PDF);
    }

    public function testReadsWithTheLimitsOfItsSettingsWhenNoExtractorIsGiven(): void
    {
        $reader = new PdfReader(Profile::standard(), new ReaderSettings(popplerLimits: new PopplerLimits(pdfinfoMaxOutputBytes: 10)));

        $this->expectException(TextExtractionFailedException::class);

        $reader->openPdf((string) file_get_contents(self::MOTION_PDF));
    }
}
