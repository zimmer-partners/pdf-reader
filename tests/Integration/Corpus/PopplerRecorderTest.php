<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\PopplerRecorder;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real poppler programs. Skipped where poppler is not installed.
 */
final class PopplerRecorderTest extends TestCase
{
    private const VECTOR_BOXES_PDF = __DIR__ . '/../../fixtures/pdf/vector-boxes.pdf';

    private string $root;

    protected function setUp(): void
    {
        foreach (PopplerRecorder::PROGRAMS as $program) {
            exec('command -v ' . $program . ' 2>/dev/null', $output, $status);
            if ($status !== 0) {
                self::markTestSkipped($program . ' is not installed');
            }
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-recorder-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/pdf', 0700, true);
        copy(self::VECTOR_BOXES_PDF, $this->root . '/pdf/26.5151.02.pdf');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testRecordsTheLayoutTheImagesAndTheDrawingsOfEveryPage(): void
    {
        $store = new CorpusStore($this->root);

        $result = (new PopplerRecorder(new ProcessRunner(), $store))->record('26.5151.02');

        self::assertSame(PopplerRecorder::RECORDED, $result);
        self::assertStringContainsString('<pdf2xml', (string) file_get_contents($store->layoutPath('26.5151.02')));
        self::assertFileExists($store->imagesPath('26.5151.02'));
        self::assertSame([1, 2], array_keys($store->svgPages('26.5151.02')));
        $meta = json_decode((string) file_get_contents($store->metaPath('26.5151.02')), true);
        self::assertSame(2, $meta['pages']);
        self::assertMatchesRegularExpression('/^\d+\.\d+/', $meta['poppler']);
        self::assertSame(['26.5151.02'], $store->recordedIds());
    }

    public function testRecordsWithItsLimits(): void
    {
        $store = new CorpusStore($this->root);

        $this->expectException(TextExtractionFailedException::class);

        (new PopplerRecorder(new ProcessRunner(), $store, 60, new PopplerLimits(pdfimagesMaxOutputBytes: 10)))->record('26.5151.02');
    }

    public function testEveryProgramGetsItsOwnLimitsAndTheMetaFileNamesThem(): void
    {
        $store = new CorpusStore($this->root);
        $runner = new class extends ProcessRunner {
            /** @var list<array{string, int, int}> */
            public array $calls = [];

            public function run(array $command, string $input, int $timeoutSeconds, int $maxOutputBytes): string
            {
                $this->calls[] = [$command[0], $timeoutSeconds, $maxOutputBytes];

                return $command[0] === 'pdfinfo' ? "Pages:          1\n" : '<pdf2xml/>';
            }
        };
        $limits = new PopplerLimits(
            pdfinfoTimeoutSeconds: 11,
            pdfinfoMaxOutputBytes: 1_101,
            pdftohtmlTimeoutSeconds: 22,
            pdftohtmlMaxOutputBytes: 2_202,
            pdfimagesTimeoutSeconds: 33,
            pdfimagesMaxOutputBytes: 3_303,
            pdftocairoPageTimeoutSeconds: 44,
            pdftocairoPageMaxOutputBytes: 4_404,
        );

        (new PopplerRecorder($runner, $store, 60, $limits))->record('26.5151.02');

        self::assertSame(
            [['pdfinfo', 11, 1_101], ['pdftohtml', 22, 2_202], ['pdfimages', 33, 3_303], ['pdftocairo', 44, 4_404], ['pdftotext', $limits->pdftotextTimeoutSeconds, $limits->pdftotextMaxOutputBytes]],
            $runner->calls,
        );
        $meta = json_decode((string) file_get_contents($store->metaPath('26.5151.02')), true);
        self::assertSame($limits->toArray(), $meta['limits']);
    }

    public function testRecordsTheLayoutWithSixtySecondsByDefault(): void
    {
        self::assertSame(60, PopplerRecorder::defaultLimits()->pdftohtmlTimeoutSeconds);
        self::assertSame(1_000_000, PopplerRecorder::defaultLimits()->pdfimagesMaxOutputBytes);
    }

    public function testASkippedDocumentHasNoLayoutButAMetaFile(): void
    {
        $store = new CorpusStore($this->root);

        $result = (new PopplerRecorder(new ProcessRunner(), $store, 1))->record('26.5151.02');

        self::assertSame(PopplerRecorder::SKIPPED, $result);
        self::assertSame([], $store->recordedIds());
        $meta = json_decode((string) file_get_contents($store->metaPath('26.5151.02')), true);
        self::assertSame('2 pages, more than 1', $meta['skipped']);
        self::assertSame(1, $meta['maxPages']);
        self::assertFalse($store->isRecorded('26.5151.02', 5), 'a higher limit records it');
        self::assertTrue($store->isRecorded('26.5151.02', 1));
    }

    public function testNamesThePopplerVersion(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+/', PopplerRecorder::popplerVersion());
    }

    public function testRecordsThePlainTextWithOneFormFeedPerPage(): void
    {
        $store = new CorpusStore($this->root);

        (new PopplerRecorder(new ProcessRunner(), $store))->record('26.5151.02');

        self::assertSame(2, substr_count((string) file_get_contents($store->textPath('26.5151.02')), "\f"));
    }

    public function testAFailingPdftotextLeavesTheTextOutAndNamesItInTheMetaFile(): void
    {
        $store = new CorpusStore($this->root);
        mkdir(\dirname($store->textPath('26.5151.02')), 0700, true);
        file_put_contents($store->textPath('26.5151.02'), "stale\f");

        $result = (new PopplerRecorder($this->runnerFailingOn('pdftotext'), $store))->record('26.5151.02');

        self::assertSame(PopplerRecorder::RECORDED, $result);
        self::assertFileExists($store->layoutPath('26.5151.02'));
        self::assertFileDoesNotExist($store->textPath('26.5151.02'));
        $meta = json_decode((string) file_get_contents($store->metaPath('26.5151.02')), true);
        self::assertSame('pdftotext broke', $meta['textFailed']);
    }

    public function testATextAddedLaterNamesItsPopplerVersionInTheMetaFile(): void
    {
        $store = new CorpusStore($this->root);
        mkdir(\dirname($store->metaPath('26.5151.02')), 0700, true);
        file_put_contents($store->metaPath('26.5151.02'), json_encode(['poppler' => '20.11.0', 'pages' => 2]));

        (new PopplerRecorder(new ProcessRunner(), $store))->recordText('26.5151.02');

        $meta = json_decode((string) file_get_contents($store->metaPath('26.5151.02')), true);
        self::assertSame('20.11.0', $meta['poppler']);
        self::assertSame(2, $meta['pages']);
        self::assertSame(PopplerRecorder::popplerVersion(), $meta['textPoppler']);
    }

    public function testATextAddedLaterRemovesAnOldFailureFromTheMetaFile(): void
    {
        $store = new CorpusStore($this->root);
        mkdir(\dirname($store->metaPath('26.5151.02')), 0700, true);
        file_put_contents($store->metaPath('26.5151.02'), json_encode(['poppler' => '20.11.0', 'textFailed' => 'pdftotext broke']));

        (new PopplerRecorder(new ProcessRunner(), $store))->recordText('26.5151.02');

        self::assertNull($store->textFailureOf('26.5151.02'));
        self::assertFileExists($store->textPath('26.5151.02'));
    }

    public function testATextThatFailsLaterIsNamedInTheMetaFile(): void
    {
        $store = new CorpusStore($this->root);
        mkdir(\dirname($store->metaPath('26.5151.02')), 0700, true);
        file_put_contents($store->metaPath('26.5151.02'), json_encode(['poppler' => '20.11.0', 'pages' => 2]));

        try {
            (new PopplerRecorder($this->runnerFailingOn('pdftotext'), $store))->recordText('26.5151.02');
            self::fail('the failure of pdftotext is thrown');
        } catch (TextExtractionFailedException $error) {
            self::assertSame('pdftotext broke', $error->getMessage());
        }

        self::assertSame('pdftotext broke', $store->textFailureOf('26.5151.02'));
    }

    public function testATextAddedLaterLeavesAMissingOrUnreadableMetaFileAlone(): void
    {
        $store = new CorpusStore($this->root);
        $recorder = new PopplerRecorder(new ProcessRunner(), $store);

        $recorder->recordText('26.5151.02');
        self::assertFileDoesNotExist($store->metaPath('26.5151.02'));

        file_put_contents($store->metaPath('26.5151.02'), 'no json');
        $recorder->recordText('26.5151.02');
        self::assertSame('no json', file_get_contents($store->metaPath('26.5151.02')));
    }

    private function runnerFailingOn(string $failingProgram): ProcessRunner
    {
        return new class ($failingProgram) extends ProcessRunner {
            public function __construct(private readonly string $failingProgram) {}

            public function run(array $command, string $input, int $timeoutSeconds, int $maxOutputBytes): string
            {
                if ($command[0] === $this->failingProgram) {
                    throw new TextExtractionFailedException($this->failingProgram . ' broke');
                }

                return parent::run($command, $input, $timeoutSeconds, $maxOutputBytes);
            }
        };
    }
}
