<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\FetchResult;
use PdfReader\Corpus\ManifestEntry;
use PdfReader\Corpus\PdfFetcher;
use PdfReader\Corpus\PdfSource;
use PdfReader\Exception\PdfSourceException;
use PdfReader\Tests\Support\FakePdfSource;
use PHPUnit\Framework\TestCase;

final class PdfFetcherTest extends TestCase
{
    private const LOCATION = 'https://example.org/documents/a.pdf';
    private const BODY = "%PDF-1.4\nein Dokument";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-fetch-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testLoadsAMissingPdfAndStoresIt(): void
    {
        $source = new FakePdfSource([self::LOCATION => self::BODY]);
        $result = $this->fetcher($source)->fetch(new ManifestEntry('26.5151.02', self::LOCATION));

        self::assertSame(FetchResult::DOWNLOADED, $result->status);
        self::assertSame(hash('sha256', self::BODY), $result->sha256);
        self::assertSame(self::BODY, file_get_contents($this->root . '/pdf/26.5151.02.pdf'));
        self::assertSame(1, $source->loads);
        self::assertTrue($result->isUsable());
    }

    public function testSkipsAPdfThatIsThereAndMatchesTheManifest(): void
    {
        $this->storePdf();
        $source = new FakePdfSource([]);

        $result = $this->fetcher($source)->fetch(new ManifestEntry('26.5151.02', self::LOCATION, hash('sha256', self::BODY)));

        self::assertSame(FetchResult::PRESENT, $result->status);
        self::assertSame(0, $source->loads);
    }

    public function testAnEmptyHashInTheManifestTakesTheHashOfTheStoredPdf(): void
    {
        $this->storePdf();

        $result = $this->fetcher(new FakePdfSource([]))->fetch(new ManifestEntry('26.5151.02', self::LOCATION));

        self::assertSame(FetchResult::PRESENT, $result->status);
        self::assertSame(hash('sha256', self::BODY), $result->sha256);
    }

    public function testAStoredFileThatIsNoPdfIsReportedAndKept(): void
    {
        // An error page that was saved instead of the document (found when the corpus was first made).
        $this->storePdf('<!DOCTYPE html><html>Fehler</html>');

        $result = $this->fetcher(new FakePdfSource([]))->fetch(new ManifestEntry('26.5151.02', self::LOCATION));

        self::assertSame(FetchResult::FAILED, $result->status);
        self::assertSame('the stored file is no PDF', $result->detail);
        self::assertFalse($result->isUsable());
    }

    public function testAStoredPdfThatDiffersFromTheManifestIsReportedAndKept(): void
    {
        $this->storePdf();

        $result = $this->fetcher(new FakePdfSource([]))->fetch(new ManifestEntry('26.5151.02', self::LOCATION, str_repeat('0', 64)));

        self::assertSame(FetchResult::REPLACED, $result->status);
        self::assertFalse($result->isUsable());
        self::assertSame(self::BODY, file_get_contents($this->root . '/pdf/26.5151.02.pdf'));
    }

    public function testALoadedPdfThatDiffersFromTheManifestIsReportedAndNotStored(): void
    {
        $result = $this->fetcher(new FakePdfSource([self::LOCATION => self::BODY]))->fetch(new ManifestEntry('26.5151.02', self::LOCATION, str_repeat('0', 64)));

        self::assertSame(FetchResult::REPLACED, $result->status);
        self::assertFileDoesNotExist($this->root . '/pdf/26.5151.02.pdf');
    }

    public function testReportsAnAnswerThatIsNoPdfATooLargeOneAndAFailedLoad(): void
    {
        $entry = new ManifestEntry('26.5151.02', self::LOCATION);

        self::assertSame(FetchResult::FAILED, $this->fetcher(new FakePdfSource([self::LOCATION => '<html>Fehler</html>']))->fetch($entry)->status);
        self::assertSame(FetchResult::FAILED, $this->fetcher(new FakePdfSource([]))->fetch($entry)->status);
        self::assertSame(FetchResult::TOO_LARGE, $this->fetcher(new FakePdfSource([self::LOCATION => FakePdfSource::tooLarge()]))->fetch($entry)->status);
        self::assertSame(FetchResult::FAILED, $this->fetcher(new FakePdfSource([self::LOCATION => new PdfSourceException('weg')]))->fetch($entry)->status);
        self::assertFileDoesNotExist($this->root . '/pdf/26.5151.02.pdf');
    }

    public function testTheFirstSourceThatSupportsTheLocationLoadsIt(): void
    {
        $first = new class implements PdfSource {
            public function supports(string $location): bool
            {
                return false;
            }

            public function loadPdf(string $location): string
            {
                throw new \LogicException('Not asked');
            }
        };
        $second = new FakePdfSource([self::LOCATION => self::BODY]);
        $third = new FakePdfSource([self::LOCATION => "%PDF-1.4\nthird"]);

        $result = (new PdfFetcher([$first, $second, $third], new CorpusStore($this->root)))->fetch(new ManifestEntry('26.5151.02', self::LOCATION));

        self::assertSame(FetchResult::DOWNLOADED, $result->status);
        self::assertSame(self::BODY, file_get_contents($this->root . '/pdf/26.5151.02.pdf'));
        self::assertSame(0, $third->loads);
    }

    public function testALocationNoSourceSupportsFails(): void
    {
        $result = (new PdfFetcher([], new CorpusStore($this->root)))->fetch(new ManifestEntry('26.5151.02', self::LOCATION));

        self::assertSame(FetchResult::FAILED, $result->status);
        self::assertSame('no source loads this location', $result->detail);
    }

    private function fetcher(PdfSource $source): PdfFetcher
    {
        return new PdfFetcher([$source], new CorpusStore($this->root));
    }

    private function storePdf(string $content = self::BODY): void
    {
        mkdir($this->root . '/pdf', 0700, true);
        file_put_contents($this->root . '/pdf/26.5151.02.pdf', $content);
    }
}
