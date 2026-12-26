<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusCommand;
use PdfReader\Corpus\CorpusStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * `run` with the library worker: two snapshots of the same git state of this repository, made from a recorded layout.
 */
final class CorpusCommandRunTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        exec('command -v git 2>/dev/null', $output, $status);

        if ($status !== 0 || !is_dir(__DIR__ . '/../../../.git')) {
            self::markTestSkipped('git or a git checkout is missing');
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-command-run-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testComparesTwoGitStatesAndShowsTheLastRun(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('motion'), (string) file_get_contents(__DIR__ . '/../../fixtures/layout/motion-23.5123.01.xml'));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--store', $this->root, '--project', __DIR__ . '/../../..']);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('1 documents', $output);
        self::assertStringContainsString('unchanged: 1 documents', $output);
        self::assertStringContainsString('guardrails: ok', $output);
        self::assertStringNotContainsString('messages of the worker', $output, 'a worker without messages');

        [$showStatus, $showOutput] = $this->command(['show', 'motion', '--store', $this->root]);

        self::assertSame(0, $showStatus);
        self::assertStringContainsString('motion: 0 changed lines', $showOutput);
    }

    public function testNamesThePagesReadWithoutRecordedWordBoxesForEachState(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('skript'), (string) file_get_contents(__DIR__ . '/../../fixtures/word-boxes/de-skript-ulm-page-7.xml'));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--store', $this->root, '--project', __DIR__ . '/../../..']);

        self::assertSame(0, $status, $output);
        self::assertSame(2, substr_count($output, "messages of the worker for HEAD:\nskript: read without the word boxes of page 1 (no word boxes are recorded, see fetch)\n"), $output);
    }

    public function testShowsWhatAWorkerOfAProjectPrintsAndGoesOn(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\necho '100 % done';\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n[PARAGRAPH] x\\n\");\n");

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--store', $this->root, '--project', __DIR__ . '/../../..', '--worker', $this->root . '/worker.php']);

        self::assertSame(0, $status, $output);
        self::assertSame(2, substr_count($output, "messages of the worker for HEAD:\n100 % done\n"), $output);
        self::assertStringContainsString('unchanged: 1 documents', $output);
    }

    public function testRunsWithOneProcess(): void
    {
        $this->writeLayouts(['one', 'two']);
        $log = $this->root . '/stores.log';
        $this->writeWorker(sprintf('file_put_contents(%s, $argv[2] . "\n", FILE_APPEND);', var_export($log, true)));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--jobs', '1', '--store', $this->root, '--project', __DIR__ . '/../../..', '--worker', $this->root . '/worker.php']);

        self::assertSame(0, $status, $output);
        self::assertSame($this->root . "\n", file_get_contents($log), 'one worker, which gets the store itself');
    }

    /**
     * @return array<string, array{list<string>, int}>
     */
    public static function provideNumbersOfProcesses(): array
    {
        return [
            'the default' => [[], 4],
            'two' => [['--jobs', '2'], 2],
        ];
    }

    /**
     * Every worker notes its start and its end in one file. The first ones go on only when the expected number has
     * started, so a busy machine makes the test slower but does not make it fail; the pause leaves time to one too many.
     *
     * @param list<string> $jobs
     */
    #[DataProvider('provideNumbersOfProcesses')]
    public function testRunsNoMoreProcessesThanAllowedAndAsManyAsAllowed(array $jobs, int $expectedProcesses): void
    {
        $this->writeLayouts(['one', 'two', 'three', 'four', 'five', 'six']);
        $log = $this->root . '/changes.log';
        $this->writeWorker(sprintf(<<<'PHP'
            $log = %s;
            file_put_contents($log, '+', FILE_APPEND);
            for ($attempt = 0; $attempt < 1000 && substr_count(file_get_contents($log), '+') < %d; $attempt++) {
                usleep(10_000);
            }
            usleep(150_000);
            file_put_contents($log, '-', FILE_APPEND);
            PHP, var_export($log, true), $expectedProcesses));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', ...$jobs, '--store', $this->root, '--project', __DIR__ . '/../../..', '--worker', $this->root . '/worker.php']);

        self::assertSame(0, $status, $output);
        self::assertSame($expectedProcesses, self::largestNumberOfProcessesAtOnce((string) file_get_contents($log)));
    }

    /**
     * @param string $changes "+" for every start and "-" for every end, in the order in which they happened
     */
    private static function largestNumberOfProcessesAtOnce(string $changes): int
    {
        $running = 0;
        $largest = 0;

        foreach (str_split($changes) as $change) {
            $running += $change === '+' ? 1 : -1;
            $largest = max($largest, $running);
        }

        return $largest;
    }

    /**
     * @param list<string> $ids
     */
    private function writeLayouts(array $ids): void
    {
        $store = new CorpusStore($this->root);

        foreach ($ids as $id) {
            $store->writeFile($store->layoutPath($id), '<pdf2xml/>');
        }
    }

    /**
     * A worker that runs the given code and then writes one paragraph for every document of the store it gets.
     */
    private function writeWorker(string $code): void
    {
        file_put_contents($this->root . '/worker.php', "<?php\n" . $code . "\n" . <<<'PHP'
            foreach (glob($argv[2] . '/poppler/*') as $document) {
                file_put_contents($argv[3] . '/' . basename($document) . '.txt', "TITLE: (none)\n[PARAGRAPH] x\n");
            }
            PHP);
    }

    /**
     * @param list<string> $arguments
     *
     * @return array{int, string}
     */
    private function command(array $arguments): array
    {
        $output = fopen('php://memory', 'w+');
        $errors = fopen('php://memory', 'w+');
        $status = (new CorpusCommand($output, $errors))->run($arguments);
        rewind($output);
        rewind($errors);

        return [$status, stream_get_contents($output) . stream_get_contents($errors)];
    }
}
