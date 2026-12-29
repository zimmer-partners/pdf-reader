<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusCommand;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\PdfRecorder;
use PdfReader\Corpus\PopplerRecorder;
use PdfReader\Corpus\SnapshotSummary;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\Tests\Support\StubPdfRecorder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CorpusCommandTest extends TestCase
{
    private const PDF_A = "%PDF-1.4\ndocument a";
    private const PDF_B = "%PDF-1.4\ndocument b";

    private string $directory;
    private StubPdfRecorder $recorder;
    private ?PdfRecorder $replacementRecorder = null;
    /** @var list<int> */
    private array $maxPagesAsked = [];
    /** @var list<PopplerLimits> */
    private array $limitsAsked = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdfreader-command-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0700, true);
        $this->recorder = new StubPdfRecorder();
        $this->maxPagesAsked = [];
        $this->limitsAsked = [];
        file_put_contents($this->directory . '/sources.php', "<?php\nreturn [new \\PdfReader\\Tests\\Support\\FakePdfSource(['loc-a' => \"%PDF-1.4\\ndocument a\", 'loc-b' => \"%PDF-1.4\\ndocument b\", 'loc-bad' => 'no pdf'])];\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testAnUnknownOrMissingCommandPrintsTheUsageAndExitsWith2(): void
    {
        foreach ([['frobnicate'], []] as $arguments) {
            [$status, , $errors] = $this->runCommand($arguments);

            self::assertSame(2, $status);
            self::assertStringContainsString('Commands: fetch', $errors);
        }
    }

    public function testFetchLoadsMissingPdfsRecordsThemAndWritesTheHashesIntoTheManifest(): void
    {
        $this->writeManifest("one\tloc-a\n" . "two\tloc-b\n");

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertStringContainsString('downloaded one', $output);
        self::assertStringContainsString('downloaded two', $output);
        self::assertStringContainsString('fetch: 2 recorded, 0 texts added, 0 searched for pages that need word boxes, 0 skipped (too many pages), 0 problems; 2 documents in the manifest', $output);
        self::assertSame(['one', 'two'], $this->recorder->recordedIds);
        self::assertSame(self::PDF_A, file_get_contents($this->directory . '/store/pdf/one.pdf'));
        $manifest = Manifest::fromFile($this->directory . '/manifest.tsv');
        self::assertSame(hash('sha256', self::PDF_A), $manifest->find('one')?->sha256);
        self::assertSame(hash('sha256', self::PDF_B), $manifest->find('two')?->sha256);
    }

    public function testASecondFetchDownloadsAndRecordsNothing(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->runCommand(['fetch']);
        // The stub recorded without writing a layout, so the document counts as not recorded: write what the real one does.
        mkdir($this->directory . '/store/poppler/one', 0700, true);
        file_put_contents($this->directory . '/store/poppler/one/layout.xml', '<pdf2xml/>');
        $this->recorder->recordedIds = [];

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertStringNotContainsString('downloaded', $output);
        self::assertSame([], $this->recorder->recordedIds);
    }

    public function testFetchOfANewDocumentLeavesTheTextToTheRecordingItself(): void
    {
        $this->writeManifest("one\tloc-a\n");

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertSame(['one'], $this->recorder->recordedIds);
        self::assertSame([], $this->recorder->textIds, 'record() of the real recorder writes the text itself');
        self::assertStringContainsString('fetch: 1 recorded, 0 texts added,', $output);
    }

    public function testFetchAddsTheTextOfARecordedDocumentWithoutOne(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertSame([], $this->recorder->recordedIds);
        self::assertSame(['one'], $this->recorder->textIds);
        self::assertStringContainsString('fetch: 0 recorded, 1 texts added, 1 searched for pages that need word boxes, 0 skipped (too many pages), 0 problems', $output);
    }

    public function testASecondFetchAddsNoText(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/poppler/one/text.txt', "page\f");

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertSame([], $this->recorder->textIds);
        self::assertStringContainsString('0 texts added', $output);
    }

    public function testATextThatCannotBeRecordedIsAProblem(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        $this->recorder->textFailure = new TextExtractionFailedException('pdftotext broke');

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(1, $status);
        self::assertStringContainsString('failed     one pdftotext broke', $output);
        self::assertStringContainsString('0 texts added, 1 searched for pages that need word boxes, 0 skipped (too many pages), 1 problems', $output);
    }

    public function testARecordingWhoseTextFailedIsNamedAndAProblem(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->recorder->store = new CorpusStore($this->directory . '/store');
        $this->recorder->textFailureWhenRecorded = 'pdftotext broke';

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(1, $status);
        self::assertStringContainsString('text failed one pdftotext broke', $output);
        self::assertStringContainsString('fetch: 1 recorded, 0 texts added, 0 searched for pages that need word boxes, 0 skipped (too many pages), 1 problems', $output);
    }

    public function testATextThatFailedBeforeIsNotTriedAgain(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/poppler/one/meta.json', json_encode(['textFailed' => 'pdftotext broke']));

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status, $output);
        self::assertSame([], $this->recorder->textIds);
        self::assertStringContainsString('0 texts added', $output);
    }

    public function testFetchRecordsTheWordBoxesOfANewDocument(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->recorder->store = new CorpusStore($this->directory . '/store');
        $this->recorder->writesLayouts = true;

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertSame(['one'], $this->recorder->wordBoxesIds);
        self::assertStringContainsString('fetch: 1 recorded, 0 texts added, 0 searched for pages that need word boxes,', $output);
    }

    public function testFetchAddsTheWordBoxesOfADocumentRecordedBefore(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/poppler/one/text.txt', "page\f");

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(0, $status);
        self::assertSame([], $this->recorder->recordedIds);
        self::assertSame(['one'], $this->recorder->wordBoxesIds);
        self::assertStringContainsString('fetch: 0 recorded, 0 texts added, 1 searched for pages that need word boxes,', $output);
    }

    public function testASecondFetchAddsNoWordBoxes(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/poppler/one/meta.json', json_encode(['wordBoxes' => true]));

        $this->runCommand(['fetch']);

        self::assertSame([], $this->recorder->wordBoxesIds);
    }

    public function testFetchRecordsNoWordBoxesOfASkippedDocument(): void
    {
        $this->writeManifest("one\tloc-a\n");
        // The stub writes no layout, as the recorder does for a document of too many pages.
        $this->runCommand(['fetch']);

        self::assertSame([], $this->recorder->wordBoxesIds);
    }

    public function testWordBoxesThatCannotBeRecordedAreAProblem(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->writeRecordedLayout('one');
        $this->recorder->wordBoxesFailure = new TextExtractionFailedException('no word boxes of page 3: pdftotext broke');

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(1, $status);
        self::assertStringContainsString('failed     one no word boxes of page 3: pdftotext broke', $output);
        self::assertStringContainsString('0 searched for pages that need word boxes, 0 skipped (too many pages), 1 problems', $output);
    }

    public function testWordBoxesAddedCountTowardTheLimit(): void
    {
        $this->writeManifest("one\tloc-a\ntwo\tloc-b\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/poppler/one/text.txt', "page\f");

        $this->runCommand(['fetch', '--limit', '1']);

        self::assertSame(['one'], $this->recorder->wordBoxesIds);
        self::assertSame([], $this->recorder->recordedIds);
    }

    public function testFetchAcceptsTheLimitsOfPdftotext(): void
    {
        $this->writeManifest("one\tloc-a\n");
        file_put_contents($this->directory . '/limits.json', '{"pdftotextTimeoutSeconds": 90}');

        [$status] = $this->runCommand(['fetch', '--limits', $this->directory . '/limits.json']);

        self::assertSame(0, $status);
        self::assertSame(90, $this->limitsAsked[0]->pdftotextTimeoutSeconds);
    }

    public function testFetchWorksOnNamedDocumentsAndStopsAtTheLimit(): void
    {
        $this->writeManifest("one\tloc-a\ntwo\tloc-b\n");

        $this->runCommand(['fetch', 'two']);
        self::assertSame(['two'], $this->recorder->recordedIds);

        $this->recorder->recordedIds = [];
        $this->runCommand(['fetch', '--limit', '1']);
        self::assertSame(['one'], $this->recorder->recordedIds, 'two was done before; one download counts as the limit');
    }

    public function testATextAddedCountsTowardTheLimit(): void
    {
        $this->writeManifest("one\tloc-a\ntwo\tloc-b\n");
        $this->writeRecordedLayout('one');
        file_put_contents($this->directory . '/store/pdf/two.pdf', self::PDF_B);
        mkdir($this->directory . '/store/poppler/two', 0700, true);
        file_put_contents($this->directory . '/store/poppler/two/layout.xml', '<pdf2xml/>');

        [, $output] = $this->runCommand(['fetch', '--limit', '1']);

        self::assertSame(['one'], $this->recorder->textIds);
        self::assertStringContainsString('1 texts added', $output);
    }

    public function testFetchExitsWith1AndNamesADocumentThatCannotBeLoaded(): void
    {
        $this->writeManifest("one\tloc-a\nbroken\tloc-bad\nlost\tloc-unknown\n");

        [$status, $output] = $this->runCommand(['fetch']);

        self::assertSame(1, $status);
        self::assertStringContainsString('failed     broken', $output);
        self::assertStringContainsString('failed     lost', $output);
        self::assertStringContainsString('2 problems', $output);
        self::assertSame(['one'], $this->recorder->recordedIds);
    }

    public function testMaxPagesIsPassedToTheRecorderAndCappedAt1000(): void
    {
        $this->writeManifest("one\tloc-a\n");

        $this->runCommand(['fetch']);
        $this->runCommand(['fetch', '--max-pages', '500']);
        $this->runCommand(['fetch', '--max-pages', '5000']);
        $this->runCommand(['fetch', '--max-pages', '30']);

        self::assertSame([60, 500, 1000, 30], $this->maxPagesAsked);
    }

    public function testFetchRecordsWithTheLimitsOfAFile(): void
    {
        $this->writeManifest("one\tloc-a\n");
        file_put_contents($this->directory . '/limits.json', '{"pdfimagesMaxOutputBytes": 4000000}');

        [$status] = $this->runCommand(['fetch', '--limits', $this->directory . '/limits.json']);

        self::assertSame(0, $status);
        self::assertSame(4_000_000, $this->limitsAsked[0]->pdfimagesMaxOutputBytes);
        self::assertSame(60, $this->limitsAsked[0]->pdftohtmlTimeoutSeconds, 'the other limits stay those of the recorder');
    }

    public function testFetchRecordsWithTheDefaultLimitsOfTheRecorderWithoutAFile(): void
    {
        $this->writeManifest("one\tloc-a\n");

        $this->runCommand(['fetch']);

        self::assertEquals(PopplerRecorder::defaultLimits(), $this->limitsAsked[0]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideBadLimitFiles(): array
    {
        return [
            'no JSON' => ['{', 'is no JSON object'],
            'a list' => ['[1, 2]', 'is no JSON object'],
            'unknown limit' => ['{"imagesBytes": 5}', 'There is no limit imagesBytes'],
            'text value' => ['{"pdfinfoTimeoutSeconds": "5"}', 'pdfinfoTimeoutSeconds must be a whole number'],
            'zero' => ['{"pdfinfoTimeoutSeconds": 0}', 'pdfinfoTimeoutSeconds must be positive'],
            'drawing limit' => ['{"maxDrawnPathsPerPage": 9000}', 'The corpus cannot use the limit maxDrawnPathsPerPage'],
            'path data limit' => ['{"maxPathDataBytes": 9000}', 'The corpus cannot use the limit maxPathDataBytes'],
        ];
    }

    #[DataProvider('provideBadLimitFiles')]
    public function testABadLimitFileIsABadCall(string $content, string $message): void
    {
        $this->writeManifest("one\tloc-a\n");
        file_put_contents($this->directory . '/limits.json', $content);

        [$status, , $errors] = $this->runCommand(['fetch', '--limits', $this->directory . '/limits.json']);

        self::assertSame(2, $status);
        self::assertStringContainsString($message, $errors);
    }

    public function testAMissingLimitFileIsABadCall(): void
    {
        [$status, , $errors] = $this->runCommand(['fetch', '--limits', $this->directory . '/missing.json']);

        self::assertSame(2, $status);
        self::assertStringContainsString('cannot be read', $errors);
    }

    public function testAddWritesTheManifestLineAndFetchesOnlyThatDocument(): void
    {
        $this->writeManifest("one\tloc-a\n");

        [$status, $output] = $this->runCommand(['add', 'two', 'loc-b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('added two loc-b', $output);
        self::assertSame('loc-b', Manifest::fromFile($this->directory . '/manifest.tsv')->find('two')?->location);
        self::assertSame(['two'], $this->recorder->recordedIds);
        self::assertFileDoesNotExist($this->directory . '/store/pdf/one.pdf');
    }

    public function testAddLeavesTheManifestAloneWhenThePdfCannotBeLoaded(): void
    {
        $this->writeManifest("one\tloc-a\n");

        [$status, $output] = $this->runCommand(['add', 'broken', 'loc-bad']);

        self::assertSame(1, $status);
        self::assertStringContainsString('failed     broken', $output);
        self::assertSame("one\tloc-a\n", file_get_contents($this->directory . '/manifest.tsv'));
        self::assertSame([], $this->recorder->recordedIds);
    }

    public function testAddRefusesAnIdThatIsListedWithAnotherLocationButAcceptsTheSameOne(): void
    {
        $this->writeManifest("one\tloc-a\n");

        [$status, , $errors] = $this->runCommand(['add', 'one', 'loc-b']);

        self::assertSame(2, $status);
        self::assertStringContainsString('remove', $errors);
        self::assertSame('loc-a', Manifest::fromFile($this->directory . '/manifest.tsv')->find('one')?->location);

        [$again] = $this->runCommand(['add', 'one', 'loc-a']);

        self::assertSame(0, $again);
    }

    public function testFetchKeepsTheHashesGatheredSoFarWhenItStopsWithAnException(): void
    {
        $this->writeManifest("one\tloc-a\ntwo\tloc-b\n");
        $this->replacementRecorder = new class implements PdfRecorder {
            public function record(string $id): string
            {
                throw new \LogicException('recorder broke');
            }

            public function recordText(string $id): void {}

            public function recordWordBoxes(string $id): void {}
        };

        try {
            $this->runCommand(['fetch']);
            self::fail('The exception was swallowed');
        } catch (\LogicException) {
            self::addToAssertionCount(1);
        }

        self::assertSame(hash('sha256', self::PDF_A), Manifest::fromFile($this->directory . '/manifest.tsv')->find('one')?->sha256);
    }

    public function testAnOptionThatTheCommandDoesNotKnowIsRefusedByName(): void
    {
        $this->writeManifest("one\tloc-a\n");
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        $calls = [
            'limt' => ['fetch', '--limt', '5'],
            'limit' => ['diff', 'a', 'a', '--limit', '1'],
            'accept' => ['show', 'doc', 'a', 'a', '--accept', 'tables:doc'],
            'max-pages' => ['run', '--max-pages', '3'],
            'tables-max-pages' => ['tables', 'a', '--max-pages', '3'],
        ];

        foreach ($calls as $option => $arguments) {
            [$status, , $errors] = $this->runCommand($arguments);

            self::assertSame(2, $status, $option);
            self::assertStringContainsString('Unknown option --' . str_replace('tables-', '', $option), $errors);
        }

        self::assertSame([], $this->recorder->recordedIds, 'nothing ran');
    }

    public function testAnOptionValueThatLooksLikeAnOptionIsRefused(): void
    {
        [$status, , $errors] = $this->runCommand(['fetch', '--manifest', '--store']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--manifest needs a value', $errors);
    }

    public function testOnlyPagesKnowsThePagesOption(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--pages', 'tests/Corpus/pages.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --pages', $errors);
    }

    public function testPagesMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotPages('one', 'doc', [['numbers' => [3], 'linesLeft' => [['zone' => 'footer', 'text' => 'Fusszeile']]], ['numbers' => [], 'linesLeft' => []]]);
        file_put_contents($this->directory . '/pages.tsv', "# header\ndoc\t1\t3\tnote\ndoc\t2\t7\twrong\ndoc\t3\t-\tmissing page\n");

        [$status, $output] = $this->runCommand(['pages', 'one', '--pages', $this->directory . '/pages.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/3', $output);
        self::assertStringContainsString('header/footer lines left: 1 (doc 1)', $output);
    }

    public function testFramesMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.frames.json', json_encode(['pages' => [
            ['page' => 1, 'frame' => ['top' => 100, 'bottom' => 900], 'header' => true, 'footer' => false, 'footnotes' => false],
        ]]));
        file_put_contents($this->directory . '/frames.tsv', "# header\ndoc\t1\t100-900\ty\tn\tn\tnote\ndoc\t2\t-\tn\tn\tn\tmissing page\n");

        [$status, $output] = $this->runCommand(['frames', 'one', '--frames', $this->directory . '/frames.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/2', $output);
    }

    public function testFramesWithoutFrameFilesIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/frames.tsv', "doc\t1\t-\tn\tn\tn\tnote\n");

        [$status, , $errors] = $this->runCommand(['frames', 'one', '--frames', $this->directory . '/frames.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('has no frame files', $errors);
    }

    public function testOnlyFramesKnowsTheFramesOption(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--frames', 'tests/Corpus/frames.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --frames', $errors);
    }

    public function testCellsMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.tables.json', json_encode([['rows' => [
            ['header' => true, 'cells' => ['Geltendes Recht', 'Version Ratschlag']],
        ]]]));
        file_put_contents($this->directory . '/textcells.tsv', "# header\ndoc\t1\t1\t2\tGeltendes Recht | Version Ratschlag\tnote\ndoc\t2\t-\t-\tViele hier\tcounter case\n");

        [$status, $output] = $this->runCommand(['cells', 'one', '--cells', $this->directory . '/textcells.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 2/2', $output);
    }

    public function testCellsWithoutTableFilesIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/textcells.tsv', "doc\t1\t-\t-\tViele hier\tnote\n");

        [$status, , $errors] = $this->runCommand(['cells', 'one', '--cells', $this->directory . '/textcells.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('has no table files', $errors);
    }

    public function testOnlyCellsKnowsTheCellsOption(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--cells', 'tests/Corpus/textcells.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --cells', $errors);
    }

    public function testLossesMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.words.json', WordScoreTest::json([
            'listed' => true,
            'lossWithReasonByPage' => ['3' => ['rotated' => 27]],
            'lostCountByPage' => [],
        ]));
        file_put_contents($this->directory . '/reference.tsv', "# header\ndoc\t3\tdiagram\t27\t0\tlabels\ndoc\t4\tpanel-text\t0\t0\tread\nother\t1\tpanel-text\t0\t0\tno file\n");

        [$status, $output] = $this->runCommand(['losses', 'one', '--losses', $this->directory . '/reference.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 2/2; panel-text 1/1, diagram 1/1; not measured: 1 (other 1)', $output);
    }

    public function testLossesTakesTheReferenceBesideTheManifestByDefault(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.words.json', WordScoreTest::json(['listed' => true, 'lossWithReasonByPage' => [], 'lostCountByPage' => []]));
        file_put_contents($this->directory . '/losses.tsv', "doc\t1\tpanel-text\t0\t0\tread\n");

        [$status, $output] = $this->runCommand(['losses', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/1; panel-text 1/1', $output);
    }

    public function testLossesWithoutANameTakesTheHeadOfTheLastRun(): void
    {
        $this->makeSnapshot('base', ['doc' => ['x']]);
        $this->makeSnapshot('head', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('base') . '/doc.words.json', WordScoreTest::json(['listed' => true, 'lossWithReasonByPage' => ['1' => ['rotated' => 5]], 'lostCountByPage' => []]));
        file_put_contents($store->snapshotDirectory('head') . '/doc.words.json', WordScoreTest::json(['listed' => true, 'lossWithReasonByPage' => [], 'lostCountByPage' => []]));
        file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
        file_put_contents($this->directory . '/losses.tsv', "doc\t1\tpanel-text\t0\t0\tread\n");

        [$status, $output] = $this->runCommand(['losses']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/1; panel-text 1/1', $output);
    }

    public function testLossesWithoutAReferenceFileIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);

        [$status, , $errors] = $this->runCommand(['losses', 'one']);

        self::assertSame(2, $status);
        self::assertStringContainsString('the reference of losses cannot be read at', $errors);
    }

    public function testLossesTakesAtMostOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['losses', 'one', 'two']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot: "losses [A]".', $errors);
    }

    public function testOnlyLossesKnowsTheLossesOption(): void
    {
        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--losses', 'tests/Corpus/losses.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --losses', $errors);
    }

    public function testFiguresMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['[FIGURE-HINT p3 n2]']]);
        file_put_contents($this->directory . '/reference.tsv', "# header\ndoc\t3\tpicture\t2\t2\t\ndoc\t4\tscan\t0\t0\t\nother\t1\tpicture\t1\t1\tno file\n");

        [$status, $output] = $this->runCommand(['figures', 'one', '--figures', $this->directory . '/reference.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: pages 2, presence right 2, count right 2', $output);
        self::assertStringContainsString('not measured', $output);
    }

    public function testFiguresTakesTheReferenceBesideTheManifestByDefault(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/figures.tsv', "doc\t1\tpicture\t1\t1\t\n");

        [$status, $output] = $this->runCommand(['figures', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: pages 1, presence right 0', $output);
    }

    public function testFiguresWithoutANameTakesTheHeadOfTheLastRun(): void
    {
        $this->makeSnapshot('base', ['doc' => ['x']]);
        $this->makeSnapshot('head', ['doc' => ['[FIGURE-HINT p1 n1]']]);
        file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
        file_put_contents($this->directory . '/figures.tsv', "doc\t1\tpicture\t1\t1\t\n");

        [$status, $output] = $this->runCommand(['figures']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: pages 1, presence right 1, count right 1', $output);
    }

    public function testFiguresWithoutAReferenceFileIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);

        [$status, , $errors] = $this->runCommand(['figures', 'one']);

        self::assertSame(2, $status);
        self::assertStringContainsString('the reference of figures cannot be read at', $errors);
    }

    public function testFiguresTakesAtMostOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['figures', 'one', 'two']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot: "figures [A]".', $errors);
    }

    public function testOnlyFiguresKnowsTheFiguresOption(): void
    {
        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--figures', 'tests/Corpus/figures.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --figures', $errors);
    }

    public function testGridsMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotGrids('one', 'doc', [['page' => 3, 'box' => [1, 2, 3, 4], 'tableOfToday' => null]]);
        file_put_contents($this->directory . '/reference.tsv', "# header\ndoc\t3\t1 2 3 4\tchart\t-\t-\t\ndoc\t4\t1 2 3 4\tchart\t-\t-\t\n");

        [$status, $output] = $this->runCommand(['grids', 'one', '--grids', $this->directory . '/reference.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: grids 2, found 1', $output);
    }

    public function testGridsTakesTheReferenceBesideTheManifestByDefault(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotGrids('one', 'doc', []);
        file_put_contents($this->directory . '/grids.tsv', "doc\t1\t1 2 3 4\tbox\t-\t-\t\n");

        [$status, $output] = $this->runCommand(['grids', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: grids 1, found 0', $output);
    }

    public function testGridsWithoutANameTakesTheHeadOfTheLastRun(): void
    {
        $this->makeSnapshot('base', ['doc' => ['x']]);
        $this->makeSnapshot('head', ['doc' => ['x']]);
        $this->writeSnapshotGrids('head', 'doc', [['page' => 1, 'box' => [1, 2, 3, 4], 'tableOfToday' => null]]);
        file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
        file_put_contents($this->directory . '/grids.tsv', "doc\t1\t1 2 3 4\tbox\t-\t-\t\n");

        [$status, $output] = $this->runCommand(['grids']);

        self::assertSame(0, $status);
        self::assertStringContainsString('all: grids 1, found 1', $output);
    }

    public function testGridsComparesTheTouchedGridsOnRequest(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotGrids('one', 'doc', [[
            'page' => 3, 'box' => [1, 2, 3, 4], 'tableOfToday' => ['stage' => 'TableDetector', 'rows' => 3, 'columns' => 2],
            'isHalfATable' => true, 'tableCount' => 1, 'wouldBeRefusal' => 'HoldsAGraphic',
        ]]);
        file_put_contents($this->directory . '/grids.tsv', "doc\t3\t1 2 3 4\ttable\t3\t2\t\n");

        [$status, $output] = $this->runCommand(['grids', '--touched', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('left, right today', $output);
        self::assertStringNotContainsString('summary:', $output);
        self::assertStringNotContainsString('without the comparison', $output);
    }

    public function testGridsSaysOfHowManyDocumentsTheComparisonIsMissing(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotGrids('one', 'doc', [['page' => 3, 'box' => [1, 2, 3, 4], 'tableOfToday' => ['stage' => 'TableDetector', 'rows' => 3, 'columns' => 2]]]);
        file_put_contents($this->directory . '/grids.tsv', "doc\t3\t1 2 3 4\ttable\t3\t2\t\n");

        [$status, $output] = $this->runCommand(['grids', '--touched', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('1 document without the comparison (run the corpus from a checkout whose worker writes it): doc', $output);
    }

    public function testGridsTakesAtMostOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['grids', 'one', 'two']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot: "grids [A]".', $errors);
    }

    public function testOnlyGridsKnowsTheGridsOption(): void
    {
        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--grids', 'tests/Corpus/grids.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --grids', $errors);
    }

    public function testPagesWithoutPageFilesIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/pages.tsv', "doc\t1\t3\tnote\n");

        [$status, , $errors] = $this->runCommand(['pages', 'one', '--pages', $this->directory . '/pages.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('has no page files', $errors);
    }

    public function testPagesWithAMissingReferenceFileIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);

        [$status, , $errors] = $this->runCommand(['pages', 'one', '--pages', $this->directory . '/nope.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('the reference of pages cannot be read at', $errors);
    }

    public function testPagesRefusesMoreThanOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['pages', 'a', 'b']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot: "pages [A]"', $errors);
    }

    public function testOnlyColumnsKnowsTheColumnsOption(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--columns', 'measured']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --columns', $errors);
    }

    public function testTheWorkerMustBeAFile(): void
    {
        [$status, , $errors] = $this->runCommand(['run', 'HEAD', 'HEAD', '--worker', $this->directory . '/nothing.php']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--worker', $errors);
    }

    public function testRunRefusesAProfileThatIsNoClassNameAndOtherCommandsDoNotKnowTheOption(): void
    {
        [$status, , $errors] = $this->runCommand(['run', 'HEAD', 'HEAD', '--profile', 'My Profile']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--profile', $errors);

        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--bootstrap', 'x.php']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --bootstrap', $errors);
    }

    /**
     * @return array<string, array{list<string>}>
     */
    public static function provideBadNumbersOfJobs(): array
    {
        return [
            'none' => [['--jobs', '0']],
            'one more than allowed' => [['--jobs', '33']],
            'negative' => [['--jobs', '-1']],
            'negative after an equals sign' => [['--jobs=-1']],
            'a word' => [['--jobs', 'two']],
            'a fraction' => [['--jobs', '2.5']],
            'empty' => [['--jobs=']],
            'more digits than an integer holds' => [['--jobs', str_repeat('9', 40)]],
            // 2^64 + 4: must not come out as 4 through an overflow.
            'an integer that overflows to an allowed number' => [['--jobs', '18446744073709551620']],
        ];
    }

    /**
     * The worker and the project do not exist either: the number is checked before both, so this test needs no git.
     *
     * @param list<string> $jobs
     */
    #[DataProvider('provideBadNumbersOfJobs')]
    public function testABadNumberOfJobsIsABadCallBeforeAnythingElseIsLookedAt(array $jobs): void
    {
        $missing = $this->directory . '/nothing';

        [$status, $output, $errors] = $this->runCommand(['run', 'HEAD', 'HEAD', ...$jobs, '--worker', $missing, '--project', $missing]);

        self::assertSame(2, $status);
        self::assertSame('', $output);
        self::assertStringContainsString('Option --jobs needs a whole number from 1 to 32', $errors);
    }

    public function testTheSmallestAndTheLargestNumberOfJobsAreAccepted(): void
    {
        foreach (['1', '32'] as $jobs) {
            [, , $errors] = $this->runCommand(['run', 'HEAD', 'HEAD', '--jobs', $jobs, '--worker', $this->directory . '/nothing.php']);

            self::assertStringContainsString('--worker', $errors, 'the next check after the number of jobs');
            self::assertStringNotContainsString('--jobs', $errors);
        }
    }

    public function testOnlyRunKnowsTheJobsOption(): void
    {
        [$status, , $errors] = $this->runCommand(['diff', 'a', 'b', '--jobs', '2']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --jobs', $errors);
    }

    public function testAddRefusesABadIdAndAMissingLocation(): void
    {
        foreach ([['add', '../x', 'loc-a'], ['add', 'two'], ['add']] as $arguments) {
            [$status, , $errors] = $this->runCommand($arguments);

            self::assertSame(2, $status, implode(' ', $arguments));
            self::assertNotSame('', $errors);
        }

        self::assertFileDoesNotExist($this->directory . '/manifest.tsv');
    }

    public function testDiffReportsACleanComparisonWithExitCode0(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[TABLE 2x2] x y z w']]);
        $this->makeSnapshot('b', ['doc' => ['[TABLE 2x2] x y z w']]);

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('guardrails: ok', $output);
    }

    public function testDiffExitsWith1OnAViolationAndAcceptsItOnRequest(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[TABLE 2x2] x y z w']]);
        $this->makeSnapshot('b', ['doc' => ['[PARAGRAPH] x y z w']]);

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);
        self::assertSame(1, $status);
        self::assertStringContainsString('tables doc: tables 1 -> 0', $output);

        [$accepted] = $this->runCommand(['diff', 'a', 'b', '--accept', 'tables:doc']);
        self::assertSame(0, $accepted);
    }

    public function testDiffTakesSnapshotDirectoriesAndRefusesBadCalls(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        [$status] = $this->runCommand(['diff', $this->directory . '/store/snapshots/a', $this->directory . '/store/snapshots/a']);
        self::assertSame(0, $status);

        foreach ([['diff', 'a'], ['diff', 'a', 'nope'], ['diff', 'a', 'a', '--accept', 'tables'], ['diff', 'a', 'a', '--accept', 'colour:doc'], ['diff', 'a', 'a', '--accept', 'tables:../x']] as $arguments) {
            [$status] = $this->runCommand($arguments);
            self::assertSame(2, $status, implode(' ', $arguments));
        }
    }

    public function testShowPrintsTheChangedLinesOfOneDocument(): void
    {
        $this->makeSnapshot('a', ['doc' => ['TITLE: t', '[PARAGRAPH] old']]);
        $this->makeSnapshot('b', ['doc' => ['TITLE: t', '[PARAGRAPH] new']]);

        [$status, $output] = $this->runCommand(['show', 'doc', 'a', 'b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('doc: 2 changed lines between a and b', $output);
        self::assertStringContainsString('old', $output);
        self::assertStringContainsString('new', $output);
    }

    public function testShowRefusesAMissingDocumentAnUnknownIdAndAMissingRun(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);

        foreach ([['show'], ['show', '../x', 'a', 'a'], ['show', 'other', 'a', 'a'], ['show', 'doc']] as $arguments) {
            [$status] = $this->runCommand($arguments);
            self::assertSame(2, $status, implode(' ', $arguments));
        }
    }

    public function testRunRefusesAnEmptyCorpusWithExitCode2(): void
    {
        [$status, , $errors] = $this->runCommand(['run', 'HEAD', 'HEAD']);

        self::assertSame(2, $status);
        self::assertStringContainsString('fetch', $errors);
    }

    public function testASourcesFileThatDoesNotExistStopsTheToolWithExitCode2(): void
    {
        $this->writeManifest("one\tloc-a\n");

        [$status, , $errors] = $this->runCommand(['fetch', '--sources', $this->directory . '/missing.php'], withSourcesFile: false);

        self::assertSame(2, $status);
        self::assertStringContainsString('sources', $errors);
    }

    public function testWithoutASourcesFileAFileLocationIsLoadedRelativeToTheManifest(): void
    {
        file_put_contents($this->directory . '/doc.pdf', self::PDF_A);
        $this->writeManifest("one\tdoc.pdf\n");

        [$status] = $this->runCommand(['fetch'], withSourcesFile: false);

        self::assertSame(0, $status);
        self::assertSame(self::PDF_A, file_get_contents($this->directory . '/store/pdf/one.pdf'));
    }

    public function testACorpusOfFilesNeedsNoCurlButAnAddressDoes(): void
    {
        file_put_contents($this->directory . '/doc.pdf', self::PDF_A);
        $this->writeManifest("one\tdoc.pdf\n");

        [$status, $output] = $this->runCommand(['fetch'], withSourcesFile: false);

        self::assertSame(0, $status, 'a file location builds no URL source');
        self::assertStringContainsString('0 problems', $output);

        if (!function_exists('curl_init')) {
            $this->writeManifest("one\tdoc.pdf\ntwo\thttps://127.0.0.1:1/x.pdf\n");
            [$status, , $errors] = $this->runCommand(['fetch'], withSourcesFile: false);

            self::assertSame(2, $status);
            self::assertStringContainsString('curl', $errors);
        }
    }

    public function testTablesMeasuresANamedSnapshot(): void
    {
        $this->makeSnapshot('one', ['doc' => ['[TABLE 2x3] x']]);
        $this->writeSnapshotTables('one', 'doc', [[['A', '1’000.5', '2'], ['B', '3', '4']]]);
        $this->writeReference('t1', 'doc', "A,1’000.5,2\nB,3,4\n");

        [$status, $output] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: 1/1 found, 1/1 shapes, exact rows 2/2 (100.0 %), 0 missing numbers', $output);
    }

    public function testTablesTakesTheHeadOfTheLastRunWithoutAName(): void
    {
        $this->makeSnapshot('base', ['doc' => ['x']]);
        $this->makeSnapshot('head', ['doc' => ['x']]);
        $this->writeSnapshotTables('head', 'doc', [[['A', '1']]]);
        file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
        $this->writeReference('t1', 'doc', "A,1\n");

        [, $output] = $this->runCommand(['tables', '--tables', $this->directory . '/tables']);

        self::assertStringContainsString('1/1 found', $output);
    }

    public function testTablesComparesTwoSnapshots(): void
    {
        $this->makeSnapshot('base', ['doc' => ['x'], 'other' => ['y']]);
        $this->makeSnapshot('head', ['doc' => ['x'], 'other' => ['y']]);
        $this->writeSnapshotTables('base', 'other', [[['Q']]]);
        $this->writeSnapshotTables('head', 'doc', [[['A', '1']]]);
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, $output] = $this->runCommand(['tables', 'base', 'head', '--tables', $this->directory . '/tables']);

        self::assertSame(0, $status);
        self::assertStringContainsString('exact rows 0/1 -> 1/1', $output);
        self::assertStringContainsString('summary base: 0/1 found', $output);
        self::assertStringContainsString('summary head: 1/1 found', $output);
    }

    public function testTablesCountsADocumentWithoutTableFileAsWithoutTables(): void
    {
        $this->makeSnapshot('one', ['doc' => ['A 1'], 'other' => ['y']]);
        $this->writeSnapshotTables('one', 'other', [[['Q']]]);
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, $output] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(0, $status);
        self::assertStringContainsString('0/1 found', $output);
        self::assertStringContainsString('0 missing numbers', $output);
    }

    public function testTablesWithoutARunIsABadCall(): void
    {
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, , $errors] = $this->runCommand(['tables', '--tables', $this->directory . '/tables']);

        self::assertSame(2, $status);
        self::assertStringContainsString('There is no run yet', $errors);
    }

    public function testTablesRefusesMoreThanTwoSnapshots(): void
    {
        [$status, , $errors] = $this->runCommand(['tables', 'a', 'b', 'c']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most two snapshots', $errors);
    }

    public function testColumnsMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $this->writeSnapshotColumns('one', 'doc', [['regions' => [['kind' => 'text-columns', 'half' => null, 'columns' => [[0, 5], [6, 10]]]]]]);
        file_put_contents($this->directory . '/columns.tsv', "# header\ndoc\t1\t2\tnote\ndoc\t2\t1\tmissing page\n");

        [$status, $output] = $this->runCommand(['columns', 'one', '--columns', $this->directory . '/columns.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/2', $output);
    }

    public function testColumnsWithoutColumnFilesIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/columns.tsv', "doc\t1\t2\tnote\n");

        [$status, , $errors] = $this->runCommand(['columns', 'one', '--columns', $this->directory . '/columns.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('has no column files', $errors);
    }

    public function testColumnsWithAMissingReferenceFileIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);

        [$status, , $errors] = $this->runCommand(['columns', 'one', '--columns', $this->directory . '/nope.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('cannot be read', $errors);
    }

    public function testColumnsRefusesMoreThanOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['columns', 'a', 'b']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot', $errors);
    }

    public function testTablesRefusesATableFileThatIsNoTableList(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/store/snapshots/one/doc.tables.json', '{"a": 1}');
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, , $errors] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(2, $status);
        self::assertStringContainsString('doc.tables.json is no table list', $errors);
    }

    public function testTablesRefusesASnapshotWithoutAnyTableFile(): void
    {
        $this->makeSnapshot('one', ['doc' => ['A 1']]);
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, , $errors] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(2, $status);
        self::assertStringContainsString('snapshot one has no table files; make it with a worker that writes them', $errors);
    }

    public function testTablesRefusesADocumentThatIsNotInTheSnapshot(): void
    {
        $this->makeSnapshot('one', ['other' => ['y']]);
        $this->writeSnapshotTables('one', 'other', [[['Q']]]);
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, , $errors] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(2, $status);
        self::assertStringContainsString('document doc of table t1 is not in snapshot one', $errors);
    }

    public function testTablesRefusesATableFileWithACellThatIsNoString(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        file_put_contents($this->directory . '/store/snapshots/one/doc.tables.json', '[{"rows":[{"header":false,"cells":["A",1]}]}]');
        $this->writeReference('t1', 'doc', "A,1\n");

        [$status, , $errors] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

        self::assertSame(2, $status);
        self::assertStringContainsString('doc.tables.json is no table list', $errors);
    }

    public function testWordsPrintsALinePerMeasuredDocumentOfANamedSnapshot(): void
    {
        $this->makeSnapshot('one', ['a' => ['[PARAGRAPH] x'], 'b' => ['[PARAGRAPH] y']]);
        $this->writeSnapshotWords('one', 'a');

        [$status, $output] = $this->runCommand(['words', 'one']);

        self::assertSame(0, $status);
        self::assertMatchesRegularExpression('/^a\s+L\s+200\s+5\s+2\.5/m', $output);
        self::assertStringContainsString('not measured (no text of pdftotext; run fetch): b', $output);
    }

    public function testWordsNamesADocumentWithTheTextOfPdftotextButNoWordMeasureWithoutAdvisingFetch(): void
    {
        $this->makeSnapshot('one', ['a' => ['[PARAGRAPH] x'], 'b' => ['[PARAGRAPH] y']]);
        $this->writeSnapshotWords('one', 'a');
        mkdir($this->directory . '/store/poppler/b', 0700, true);
        file_put_contents($this->directory . '/store/poppler/b/text.txt', "y\f");

        [$status, $output] = $this->runCommand(['words', 'one']);
        [$documentStatus, , $errors] = $this->runCommand(['words', 'one', '--document', 'b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('not measured (no word measure in this snapshot: written by an older worker or a project worker without the measure): b', $output);
        self::assertStringNotContainsString('run fetch', $output);
        self::assertSame(2, $documentStatus);
        self::assertStringContainsString('no word measure', $errors);
        self::assertStringNotContainsString('run fetch', $errors);
    }

    public function testWordsNamesTheFailureOfPdftotextAndHowFetchCanTryItAgain(): void
    {
        $this->makeSnapshot('one', ['a' => ['[PARAGRAPH] x'], 'b' => ['[PARAGRAPH] y']]);
        $this->writeSnapshotWords('one', 'a');
        $store = new CorpusStore($this->directory . '/store');
        $store->writeFile($store->metaPath('b'), json_encode(['pages' => 1, 'textFailed' => 'pdftotext timed out'], JSON_THROW_ON_ERROR));

        [$status, $output] = $this->runCommand(['words', 'one']);
        [$documentStatus, , $errors] = $this->runCommand(['words', 'one', '--document', 'b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('not measured (pdftotext failed: pdftotext timed out; fetch does not try it again until textFailed is deleted from its meta.json): b', $output);
        self::assertStringNotContainsString('run fetch', $output);
        self::assertSame(2, $documentStatus);
        self::assertStringContainsString('pdftotext failed: pdftotext timed out', $errors);
    }

    public function testWordsNamesAWordsFileThatIsNoReadableJson(): void
    {
        $this->makeSnapshot('one', ['a' => ['[PARAGRAPH] x'], 'b' => ['[PARAGRAPH] y']]);
        $this->writeSnapshotWords('one', 'a');
        $store = new CorpusStore($this->directory . '/store');
        $store->writeFile($store->textPath('b'), "y\f");
        file_put_contents($store->snapshotDirectory('one') . '/b.words.json', '{broken');

        [$status, $output] = $this->runCommand(['words', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('not measured (words file unreadable: b.words.json is no readable word measure): b', $output);
        self::assertStringNotContainsString('older worker', $output);
    }

    public function testWordsNamesAWordsFileOfValidJsonThatHoldsNoWordMeasure(): void
    {
        $this->makeSnapshot('one', ['a' => ['[PARAGRAPH] x'], 'b' => ['[PARAGRAPH] y']]);
        $this->writeSnapshotWords('one', 'a');
        $store = new CorpusStore($this->directory . '/store');
        $store->writeFile($store->textPath('b'), "y\f");
        file_put_contents($store->snapshotDirectory('one') . '/b.words.json', '{}');

        [$status, $output] = $this->runCommand(['words', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('not measured (words file unreadable: b.words.json is no readable word measure): b', $output);
        self::assertStringNotContainsString('older worker', $output);
    }

    public function testWordsTakesTheHeadOfTheLastRunAndTheCatalogueBesideTheManifest(): void
    {
        $this->makeSnapshot('base', ['a' => ['x']]);
        $this->makeSnapshot('head', ['a' => ['x']]);
        $this->writeSnapshotWords('head', 'a');
        file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
        file_put_contents($this->directory . '/documents.tsv', "a\tlaw\tde\tA law\n");

        [$status, $output] = $this->runCommand(['words']);

        self::assertSame(0, $status);
        self::assertMatchesRegularExpression('/^a\s+law\s+L\s+200/m', $output);
        self::assertMatchesRegularExpression('/^law \(1\)\s+200/m', $output);
    }

    public function testWordsNamesTheDocumentsOfTheManifestThatAreNotRecordedOrSkipped(): void
    {
        $this->writeManifest("a\tloc-a\nmissing\tloc-b\nlong\tloc-b\n");
        $this->makeSnapshot('one', ['a' => ['x']]);
        $this->writeSnapshotWords('one', 'a');
        $this->writeRecordedLayout('a');
        mkdir($this->directory . '/store/poppler/long', 0700, true);
        file_put_contents($this->directory . '/store/poppler/long/meta.json', json_encode(['skipped' => '900 pages, more than 60', 'maxPages' => 60]));

        [, $output] = $this->runCommand(['words', 'one']);

        self::assertStringContainsString('unavailable (not loaded or not recorded): missing', $output);
        self::assertStringContainsString('skipped (more pages than the page limit): long', $output);
    }

    public function testWordsComparesTwoSnapshots(): void
    {
        $this->makeSnapshot('one', ['a' => ['x']]);
        $this->makeSnapshot('two', ['a' => ['x']]);
        $this->writeSnapshotWords('one', 'a');
        $this->writeSnapshotWords('two', 'a', ['lost' => 8]);

        [$status, $output] = $this->runCommand(['words', 'one', 'two']);

        self::assertSame(0, $status);
        self::assertStringContainsString('a  lost 5 -> 8', $output);
        self::assertStringContainsString('0 of 1 documents unchanged', $output);
    }

    public function testWordsShowsOneDocument(): void
    {
        $this->makeSnapshot('one', ['a' => ['x']]);
        $this->writeSnapshotWords('one', 'a');

        [$status, $output] = $this->runCommand(['words', 'one', '--document', 'a']);

        self::assertSame(0, $status);
        self::assertStringContainsString('a: layout path', $output);
        self::assertStringContainsString('VectorFigureStage', $output);
    }

    public function testWordsRefusesADocumentWithTwoSnapshotsAnUnknownOrUnmeasuredDocumentAndThreeSnapshots(): void
    {
        $this->makeSnapshot('one', ['a' => ['x'], 'b' => ['y']]);
        $this->makeSnapshot('two', ['a' => ['x']]);
        $this->writeSnapshotWords('one', 'a');
        $this->writeSnapshotWords('two', 'a');

        $calls = [
            ['words', 'one', 'two', '--document', 'a'],
            ['words', 'one', '--document', 'nope'],
            ['words', 'one', '--document', 'b'],
            ['words', 'one', '--document', '../a'],
            ['words', 'one', 'two', 'one'],
        ];

        foreach ($calls as $arguments) {
            [$status, , $errors] = $this->runCommand($arguments);
            self::assertSame(2, $status, implode(' ', $arguments));
            self::assertNotSame('', $errors);
        }
    }

    public function testOnlyWordsKnowsTheDocumentOption(): void
    {
        $this->makeSnapshot('one', ['a' => ['x']]);

        [$status, , $errors] = $this->runCommand(['tables', 'one', '--document', 'a']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --document', $errors);
    }

    public function testDiffExitsWith1WhenADocumentLosesMoreWordsAndAcceptsItOnRequest(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);
        $this->makeSnapshot('b', ['doc' => ['[PARAGRAPH] x']]);
        $this->writeSnapshotWords('a', 'doc');
        $this->writeSnapshotWords('b', 'doc', ['lost' => 9]);

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);
        self::assertSame(1, $status);
        self::assertStringContainsString('words doc: lost words 5 -> 9 (worst step: VectorFigureStage)', $output);

        [$accepted, $acceptedOutput] = $this->runCommand(['diff', 'a', 'b', '--accept', 'words:doc']);
        self::assertSame(0, $accepted);
        self::assertStringContainsString('guardrails: ok (1 accepted)', $acceptedOutput);
    }

    public function testDiffExitsWith1WhenTheHeadHasNoWordMeasureOfAMeasuredDocument(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);
        $this->makeSnapshot('b', ['doc' => ['[PARAGRAPH] x']]);
        $this->writeSnapshotWords('a', 'doc');

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);
        self::assertSame(1, $status);
        self::assertStringContainsString('words doc: no word measure in the head snapshot', $output);

        [$accepted] = $this->runCommand(['diff', 'a', 'b', '--accept', 'words:doc']);
        self::assertSame(0, $accepted);
    }

    public function testDiffNamesADocumentWhoseReadingPathChanged(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);
        $this->makeSnapshot('b', ['doc' => ['[PARAGRAPH] x']]);
        $this->writeSnapshotWords('a', 'doc');
        $this->writeSnapshotWords('b', 'doc', ['path' => 'plain']);

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);

        self::assertSame(0, $status);
        self::assertStringContainsString('reading path changed: doc: layout -> plain', $output);
    }

    public function testDiffNamesADocumentWhoseStagesWereNotTracedAndRaisesNoViolationForIt(): void
    {
        $this->makeSnapshot('a', ['doc' => ['[PARAGRAPH] x']]);
        $this->makeSnapshot('b', ['doc' => ['[PARAGRAPH] x']]);
        $this->writeSnapshotWords('a', 'doc');
        $this->writeSnapshotWords('b', 'doc', ['lost' => 90, 'stagesTraced' => false]);

        [$status, $output] = $this->runCommand(['diff', 'a', 'b']);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('not compared: doc (stages not traced)', $output);
    }

    public function testTheCorpusOptionReadsTheManifestOfTheNamedCorpusAndWritesItsOwnStore(): void
    {
        mkdir($this->directory . '/tests/Corpus/general', 0700, true);
        file_put_contents($this->directory . '/tests/Corpus/general/manifest.tsv', "one\tloc-a\n");
        $workingDirectory = getcwd();
        chdir($this->directory);

        try {
            [$status, $output] = $this->runCommandWithOnly(['fetch', '--corpus', 'general', '--sources', $this->directory . '/sources.php']);
        } finally {
            chdir((string) $workingDirectory);
        }

        self::assertSame(0, $status, $output);
        self::assertSame(self::PDF_A, file_get_contents($this->directory . '/var/corpus-general/pdf/one.pdf'));
        self::assertSame(hash('sha256', self::PDF_A), Manifest::fromFile($this->directory . '/tests/Corpus/general/manifest.tsv')->find('one')?->sha256);
    }

    public function testTheCorpusOptionRefusesAManifestOrStoreBesideItABadNameAndAMissingCorpus(): void
    {
        $calls = [
            [['fetch', '--corpus', 'general', '--store', 'x'], '--store'],
            [['fetch', '--corpus', 'general', '--manifest', 'x.tsv'], '--manifest'],
            [['fetch', '--corpus', '../general'], 'no corpus name'],
            [['fetch', '--corpus', 'nowhere-' . bin2hex(random_bytes(4))], 'no manifest'],
        ];

        foreach ($calls as [$arguments, $message]) {
            [$status, , $errors] = $this->runCommandWithOnly($arguments);
            self::assertSame(2, $status, implode(' ', $arguments));
            self::assertStringContainsString($message, $errors);
        }
    }

    public function testAddWithBadLimitsChangesNothing(): void
    {
        $this->writeManifest("one\tloc-a\n");
        file_put_contents($this->directory . '/bad.json', '[1, 2]');

        [$status, , $errors] = $this->runCommand(['add', 'two', 'loc-b', '--limits', $this->directory . '/bad.json']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--limits', $errors);
        self::assertSame("one\tloc-a\n", file_get_contents($this->directory . '/manifest.tsv'));
        self::assertFileDoesNotExist($this->directory . '/store/pdf/two.pdf');
        self::assertSame([], $this->recorder->recordedIds);
    }

    /** What the real recorder leaves: the PDF and its layout (written last). */
    private function writeRecordedLayout(string $id): void
    {
        mkdir($this->directory . '/store/pdf', 0700, true);
        file_put_contents($this->directory . '/store/pdf/' . $id . '.pdf', self::PDF_A);
        mkdir($this->directory . '/store/poppler/' . $id, 0700, true);
        file_put_contents($this->directory . '/store/poppler/' . $id . '/layout.xml', '<pdf2xml/>');
    }

    private function writeManifest(string $content): void
    {
        file_put_contents($this->directory . '/manifest.tsv', $content);
    }

    /**
     * @param array<string, list<string>> $documents id => block lines
     */
    private function makeSnapshot(string $name, array $documents): void
    {
        $store = new CorpusStore($this->directory . '/store');
        $directory = $store->snapshotDirectory($name);
        $store->makeDirectory($directory);

        foreach ($documents as $id => $lines) {
            file_put_contents($directory . '/' . $id . '.txt', implode("\n", $lines) . "\n");
        }

        SnapshotSummary::fromSnapshotDirectory($directory)->withMeta(['label' => $name, 'poppler' => '1'])->save($directory);
    }

    /**
     * @param list<array<string, mixed>> $grids
     */
    private function writeSnapshotGrids(string $name, string $id, array $grids): void
    {
        $store = new CorpusStore($this->directory . '/store');

        file_put_contents($store->snapshotDirectory($name) . '/' . $id . '.grids.json', json_encode($grids, JSON_THROW_ON_ERROR));
    }

    /**
     * @param list<list<list<string>>> $tables the tables of the document, each a grid of cell texts
     */
    private function writeSnapshotTables(string $name, string $id, array $tables): void
    {
        $store = new CorpusStore($this->directory . '/store');
        $json = array_map(
            static fn(array $grid): array => ['rows' => array_map(static fn(array $cells): array => ['header' => false, 'cells' => $cells], $grid)],
            $tables,
        );

        file_put_contents($store->snapshotDirectory($name) . '/' . $id . '.tables.json', json_encode($json, JSON_UNESCAPED_UNICODE) . "\n");
    }

    /**
     * @param list<array<string, mixed>> $pages entries without the page number; numbered from 1
     */
    private function writeSnapshotColumns(string $name, string $id, array $pages): void
    {
        $store = new CorpusStore($this->directory . '/store');
        $numbered = [];

        foreach ($pages as $index => $page) {
            $numbered[] = ['page' => $index + 1, ...$page];
        }

        file_put_contents($store->snapshotDirectory($name) . '/' . $id . '.columns.json', json_encode(['pages' => $numbered]) . "\n");
    }

    /**
     * @param list<array<string, mixed>> $pages entries without the page number; numbered from 1
     */
    private function writeSnapshotPages(string $name, string $id, array $pages): void
    {
        $store = new CorpusStore($this->directory . '/store');
        $numbered = [];

        foreach ($pages as $index => $page) {
            $numbered[] = ['page' => $index + 1, ...$page];
        }

        file_put_contents($store->snapshotDirectory($name) . '/' . $id . '.pages.json', json_encode(['pages' => $numbered]) . "\n");
    }

    /**
     * @param array<string, mixed> $changes fields of the words file that differ from WordScoreTest::json()
     */
    private function writeSnapshotWords(string $name, string $id, array $changes = []): void
    {
        $store = new CorpusStore($this->directory . '/store');

        file_put_contents($store->snapshotDirectory($name) . '/' . $id . '.words.json', WordScoreTest::json($changes));
    }

    /**
     * Adds one reference table to the directory `tables` of the test: a line of its index and its CSV file.
     */
    private function writeReference(string $tableId, string $documentId, string $csv): void
    {
        $directory = $this->directory . '/tables';

        if (!is_dir($directory)) {
            mkdir($directory, 0700, true);
        }

        file_put_contents($directory . '/index.tsv', implode("\t", [$tableId, $documentId, '1', '0', 'a test table']) . "\n", FILE_APPEND);
        file_put_contents($directory . '/' . $tableId . '.csv', $csv);
    }

    /**
     * Runs the command with the given arguments only: no manifest, store or sources of the test directory.
     *
     * @param list<string> $arguments
     *
     * @return array{int, string, string} exit code, standard output, error output
     */
    private function runCommandWithOnly(array $arguments): array
    {
        $output = fopen('php://memory', 'w+');
        $errors = fopen('php://memory', 'w+');
        $status = (new CorpusCommand($output, $errors, fn(): PdfRecorder => $this->recorder))->run($arguments);
        rewind($output);
        rewind($errors);

        return [$status, (string) stream_get_contents($output), (string) stream_get_contents($errors)];
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string, string} exit code, standard output, error output
     */
    private function runCommand(array $arguments, bool $withSourcesFile = true): array
    {
        $output = fopen('php://memory', 'w+');
        $errors = fopen('php://memory', 'w+');
        $options = ['--manifest', $this->directory . '/manifest.tsv', '--store', $this->directory . '/store'];

        if ($withSourcesFile) {
            $options = [...$options, '--sources', $this->directory . '/sources.php'];
        }

        $recorderFactory = function (int $maxPages, CorpusStore $store, PopplerLimits $limits): PdfRecorder {
            $this->maxPagesAsked[] = $maxPages;
            $this->limitsAsked[] = $limits;

            return $this->replacementRecorder ?? $this->recorder;
        };
        $status = (new CorpusCommand($output, $errors, $recorderFactory))->run([...$arguments, ...$options]);
        rewind($output);
        rewind($errors);

        return [$status, (string) stream_get_contents($output), (string) stream_get_contents($errors)];
    }
}
