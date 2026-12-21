<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\RecordedPdfTextExtractor;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Poppler\TimeBudget;
use PHPUnit\Framework\TestCase;

final class RecordedPdfTextExtractorTest extends TestCase
{
    private const ID = 'anfrage-24.5111.02';

    private const LAYOUT_FIXTURE = __DIR__ . '/../../fixtures/layout/anfrage-24.5111.02-pages-1-2.xml';

    private const DRAWING_FIXTURE = __DIR__ . '/../../fixtures/svg/anfrage-24.5111.02-page-2.svg';

    private string $root;

    private CorpusStore $store;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdf-reader-recorded-' . bin2hex(random_bytes(6));
        $this->store = new CorpusStore($this->root);
        $this->store->writeFile($this->store->layoutPath(self::ID), (string) file_get_contents(self::LAYOUT_FIXTURE));
        $this->store->writeFile($this->store->metaPath(self::ID), json_encode(['poppler' => '26.10.0', 'pages' => 2], JSON_THROW_ON_ERROR));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->store->recordingDirectory(self::ID) . '/*') ?: [] as $file) {
            unlink($file);
        }

        foreach ([$this->store->recordingDirectory(self::ID), $this->root . '/poppler', $this->root] as $directory) {
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testCountsThePagesThatTheMetaFileNames(): void
    {
        self::assertSame(2, $this->extractor()->pageCount('ignored'));
    }

    public function testReadsTheRecordedLayoutAsTheLayoutReaderDoes(): void
    {
        $expected = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::LAYOUT_FIXTURE));

        self::assertEquals($expected->pages, $this->extractor()->extractLayout('ignored')->pages);
    }

    public function testServesTheRecordedPlainText(): void
    {
        $this->store->writeFile($this->store->textPath(self::ID), "Seite eins\fSeite zwei");

        self::assertSame("Seite eins\fSeite zwei", $this->extractor()->extractText('ignored'));
    }

    public function testFailsAsPdftotextFailedWhenTheStoreNamesTheFailure(): void
    {
        $this->store->writeFile($this->store->metaPath(self::ID), json_encode(['pages' => 2, 'textFailed' => 'pdftotext timed out'], JSON_THROW_ON_ERROR));

        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('pdftotext timed out');

        $this->extractor()->extractText('ignored');
    }

    public function testFailsWhenNoPlainTextIsRecorded(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->extractor()->extractText('ignored');
    }

    public function testListsNoImagesWithoutARecordedList(): void
    {
        self::assertSame([], $this->extractor()->extractImages('ignored'));
    }

    public function testFindsTheVectorRegionsOfTheRecordedDrawings(): void
    {
        $this->store->writeFile($this->store->svgPath(self::ID, 2), (string) file_get_contents(self::DRAWING_FIXTURE));

        $scan = $this->extractor()->extractVectorRegions('ignored', 2, TimeBudget::startingNow(5));

        self::assertTrue($scan->isComplete());
        self::assertEquals((new SvgDrawingReader())->read((string) file_get_contents(self::DRAWING_FIXTURE), 1), $scan->regions);
    }

    private function extractor(): RecordedPdfTextExtractor
    {
        return new RecordedPdfTextExtractor($this->store, self::ID);
    }
}
