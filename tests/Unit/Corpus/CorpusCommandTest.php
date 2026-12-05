<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusCommand;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\PdfRecorder;
use PdfReader\Corpus\PopplerRecorder;
use PdfReader\Corpus\SnapshotSummary;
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
        self::assertStringContainsString('fetch: 2 recorded, 0 skipped (too many pages), 0 problems; 2 documents in the manifest', $output);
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

    public function testFetchWorksOnNamedDocumentsAndStopsAtTheLimit(): void
    {
        $this->writeManifest("one\tloc-a\ntwo\tloc-b\n");

        $this->runCommand(['fetch', 'two']);
        self::assertSame(['two'], $this->recorder->recordedIds);

        $this->recorder->recordedIds = [];
        $this->runCommand(['fetch', '--limit', '1']);
        self::assertSame(['one'], $this->recorder->recordedIds, 'two was done before; one download counts as the limit');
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
        ];

        foreach ($calls as $option => $arguments) {
            [$status, , $errors] = $this->runCommand($arguments);

            self::assertSame(2, $status, $option);
            self::assertStringContainsString('Unknown option --' . $option, $errors);
        }

        self::assertSame([], $this->recorder->recordedIds, 'nothing ran');
    }

    public function testAnOptionValueThatLooksLikeAnOptionIsRefused(): void
    {
        [$status, , $errors] = $this->runCommand(['fetch', '--manifest', '--store']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--manifest needs a value', $errors);
    }

    public function testTheWorkerMustBeAFile(): void
    {
        [$status, , $errors] = $this->runCommand(['run', 'HEAD', 'HEAD', '--worker', $this->directory . '/nothing.php']);

        self::assertSame(2, $status);
        self::assertStringContainsString('--worker', $errors);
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
