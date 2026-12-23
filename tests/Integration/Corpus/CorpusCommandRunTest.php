<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusCommand;
use PdfReader\Corpus\CorpusStore;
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
