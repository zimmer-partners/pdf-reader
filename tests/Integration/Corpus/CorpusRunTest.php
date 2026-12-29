<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusRun;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\PopplerRecorder;
use PdfReader\Corpus\SnapshotSummary;
use PdfReader\Corpus\SourceTree;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * The whole way for one real PDF: poppler, the worker with the source of a git state, the summary. Skipped where poppler
 * or git is not installed, or where the repository has no commit.
 */
final class CorpusRunTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../..';
    private const MOTION_PDF = __DIR__ . '/../../fixtures/pdf/motion-23.5123.01.pdf';

    private string $root;

    protected function setUp(): void
    {
        foreach (['git', 'pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo'] as $program) {
            exec('command -v ' . $program . ' 2>/dev/null', $output, $status);
            if ($status !== 0) {
                self::markTestSkipped($program . ' is not installed');
            }
        }

        if (!is_dir(self::REPOSITORY . '/.git')) {
            self::markTestSkipped('not a git checkout');
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-run-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/pdf', 0700, true);
        copy(self::MOTION_PDF, $this->root . '/pdf/23.5123.01.pdf');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testRefusesAnEmptyCorpus(): void
    {
        $runner = new ProcessRunner();
        $run = new CorpusRun(new CorpusStore($this->root), new SourceTree($runner, self::REPOSITORY), self::REPOSITORY . '/bin/corpus-structure');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fetch');

        $run->snapshot('HEAD');
    }

    public function testNamesTheDocumentTheWorkerDidNotWrite(): void
    {
        $store = new CorpusStore($this->root);
        $runner = new ProcessRunner();
        (new PopplerRecorder($runner, $store))->record('23.5123.01');
        file_put_contents($this->root . '/worker.php', "<?php // a worker that stops without writing anything\n");
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('23.5123.01');

        $run->snapshot('HEAD');
    }

    public function testHandsOnTheMessagesOfAWorkerThatDidNotWriteEveryDocument(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\necho \"doc: skipped\\n\";\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $messages = [];

        try {
            $run->snapshot('HEAD', static function (string $text) use (&$messages): void {
                $messages[] = $text;
            });
            self::fail('The document is missing.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('The worker did not write doc', $error->getMessage());
        }

        self::assertSame(["doc: skipped\n"], $messages);
    }

    public function testStructuresTheRecordedDocumentsWithAGitStateAndWritesTheSummary(): void
    {
        $store = new CorpusStore($this->root);
        $runner = new ProcessRunner();
        (new PopplerRecorder($runner, $store))->record('23.5123.01');
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), self::REPOSITORY . '/bin/corpus-structure');

        $name = $run->snapshot('HEAD');

        $directory = $store->snapshotDirectory($name);
        $lines = file($directory . '/23.5123.01.txt', FILE_IGNORE_NEW_LINES) ?: [];
        self::assertStringStartsWith('TITLE: Motion betreffend Schaffung einer Fachstelle', $lines[0]);
        self::assertContains(true, array_map(static fn(string $line): bool => str_starts_with($line, '[PARAGRAPH] '), $lines));

        $summary = SnapshotSummary::load($directory);
        self::assertSame(['23.5123.01'], array_keys($summary->documents));
        self::assertGreaterThan(5, $summary->documents['23.5123.01']->count('paragraphs'));
        self::assertMatchesRegularExpression('/^HEAD@[0-9a-f]{7}$/', $summary->meta['label']);
        self::assertSame(PopplerRecorder::popplerVersion(), $summary->meta['poppler']);
        self::assertSame([$name], $store->snapshotNames());
    }

    public function testAWorkerWhoseNameLooksLikeAnOptionIsStillRunAsAScript(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/-v.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n[PARAGRAPH] x\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), '-v.php');
        $previous = getcwd();
        chdir($this->root);

        try {
            $name = $run->snapshot('HEAD');
        } finally {
            chdir((string) $previous);
        }

        self::assertFileExists($store->snapshotDirectory($name) . '/doc.txt');
    }

    public function testRemovesTheColumnFilesOfAnOlderRunOfTheSameSnapshot(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $name = $run->snapshot('HEAD');
        file_put_contents($store->snapshotDirectory($name) . '/doc.columns.json', '{}');

        $run->snapshot('HEAD');

        self::assertFileDoesNotExist($store->snapshotDirectory($name) . '/doc.columns.json');
    }

    public function testRemovesThePageFilesOfAnOlderRunOfTheSameSnapshot(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $name = $run->snapshot('HEAD');
        file_put_contents($store->snapshotDirectory($name) . '/doc.pages.json', '{}');

        $run->snapshot('HEAD');

        self::assertFileDoesNotExist($store->snapshotDirectory($name) . '/doc.pages.json');
    }

    public function testRemovesTheFrameFilesOfAnOlderRunOfTheSameSnapshot(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $name = $run->snapshot('HEAD');
        file_put_contents($store->snapshotDirectory($name) . '/doc.frames.json', '{}');

        $run->snapshot('HEAD');

        self::assertFileDoesNotExist($store->snapshotDirectory($name) . '/doc.frames.json');
    }

    public function testRemovesTheGridFilesOfAnOlderRunOfTheSameSnapshot(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $name = $run->snapshot('HEAD');
        file_put_contents($store->snapshotDirectory($name) . '/doc.grids.json', '{}');

        $run->snapshot('HEAD');

        self::assertFileDoesNotExist($store->snapshotDirectory($name) . '/doc.grids.json');
    }

    public function testRemovesTheWordFilesOfAnOlderRunOfTheSameSnapshot(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', "<?php\nfile_put_contents(\$argv[3] . '/doc.txt', \"TITLE: (none)\\n\");\n");
        $runner = new ProcessRunner();
        $run = new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $this->root . '/worker.php');
        $name = $run->snapshot('HEAD');
        file_put_contents($store->snapshotDirectory($name) . '/doc.words.json', '{}');

        $run->snapshot('HEAD');

        self::assertFileDoesNotExist($store->snapshotDirectory($name) . '/doc.words.json');
    }
}
