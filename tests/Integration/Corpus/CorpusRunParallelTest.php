<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusRun;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\SourceTree;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Snapshots with several processes, made by small workers from a store without real recordings. Where the order of two
 * workers matters, one waits for a file or a log line of the other and not for a time.
 */
final class CorpusRunParallelTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../..';

    /**
     * Stands before the code of every worker: the documents it sees, a log beside the worker, and a way to wait for
     * another worker (at most ten seconds).
     */
    private const WORKER_START = <<<'PHP'
        <?php
        [, $source, $corpus, $output] = $argv;
        $ids = array_map(static fn(string $file): string => basename(dirname($file)), glob($corpus . '/poppler/*/layout.xml'));

        function writeLog(string $line): void
        {
            file_put_contents(__DIR__ . '/log.txt', $line . "\n", FILE_APPEND | LOCK_EX);
        }

        function waitUntil(Closure $isReached): void
        {
            for ($attempt = 0; $attempt < 1000 && !$isReached(); $attempt++) {
                usleep(10_000);
            }
        }

        PHP;
    private const WRITE_DOCUMENTS = <<<'PHP'

        foreach ($ids as $id) {
            file_put_contents($output . '/' . $id . '.txt', "TITLE: $id\n[PARAGRAPH] " . file_get_contents("$corpus/poppler/$id/layout.xml") . "\n");
        }

        PHP;

    private string $root;
    private CorpusStore $store;

    protected function setUp(): void
    {
        exec('command -v git 2>/dev/null', $output, $status);
        if ($status !== 0 || !is_dir(self::REPOSITORY . '/.git')) {
            self::markTestSkipped('git is not installed, or this is not a git checkout');
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-parallel-' . bin2hex(random_bytes(4));
        $this->store = new CorpusStore($this->root . '/store');

        foreach (['a', 'b2', 'b10'] as $id) {
            $this->store->writeFile($this->store->layoutPath($id), '<pdf2xml/>');
        }
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testWritesTheSameFilesAsOneProcess(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS);
        $filesOfOneProcess = $this->filesOfSnapshot($this->corpusRun(1)->snapshot('HEAD'));

        $filesOfThreeProcesses = $this->filesOfSnapshot($this->corpusRun(3)->snapshot('HEAD'));

        self::assertSame(['a.txt', 'b10.txt', 'b2.txt', 'meta.json', 'summary.tsv'], array_keys($filesOfOneProcess));
        self::assertSame($filesOfOneProcess, $filesOfThreeProcesses);
    }

    public function testGivesEveryWorkerOneDocumentAndOneProcessTheStore(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . "writeLog(implode(',', \$ids));");
        $this->corpusRun(3)->snapshot('HEAD');
        self::assertEqualsCanonicalizing(['a', 'b2', 'b10'], $this->takeLog());

        $this->useWorker(self::WRITE_DOCUMENTS . "writeLog(implode(',', \$ids) . ' in ' . \$corpus);");
        $this->corpusRun(1)->snapshot('HEAD');
        self::assertSame(['a,b10,b2 in ' . $this->store->root], $this->takeLog());
    }

    public function testShowsTheMessagesPerStateInTheOrderOfTheIds(): void
    {
        $sameCommit = $this->fullCommitId();
        // The queue starts with the last id, so its order is not the one of the messages.
        $this->store->writeFile($this->store->layoutPath('b10'), '<pdf2xml>' . str_repeat('x', 100) . '</pdf2xml>');
        $this->useWorker(<<<'PHP'
            if ($ids === ['a']) {
                waitUntil(fn(): bool => is_file("$output/b2.txt") && is_file("$output/b10.txt"));
            }
            echo $ids[0], ': seen';
            PHP . self::WRITE_DOCUMENTS);

        self::assertSame([['HEAD', "a: seen\nb2: seen\nb10: seen\n"]], $this->messagesOf(['HEAD'], 3));
        self::assertSame(
            [[$sameCommit, "a: seen\nb2: seen\nb10: seen\n"], ['HEAD', "a: seen\nb2: seen\nb10: seen\n"]],
            $this->messagesOf([$sameCommit, 'HEAD'], 6),
        );
    }

    public function testAddsNoLineBreakForAWorkerWithoutAMessage(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . "echo \$ids === ['b2'] ? \"b2: seen\\n\" : '';");

        self::assertSame([['HEAD', "b2: seen\n"]], $this->messagesOf(['HEAD'], 3));
    }

    public function testPassesOnTheMessagesOfOneProcessUnchanged(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . "echo 'seen';");

        self::assertSame([['HEAD', 'seen']], $this->messagesOf(['HEAD'], 1));
    }

    public function testStartsTheLargestDocumentFirst(): void
    {
        $this->store->writeFile($this->store->layoutPath('b10'), '<pdf2xml>' . str_repeat('x', 200) . '</pdf2xml>');
        $this->store->writeFile($this->store->layoutPath('b2'), '<pdf2xml>' . str_repeat('x', 100) . '</pdf2xml>');
        // The two that start together wait for each other, so that only the queue decides what the log says.
        $this->useWorker(self::WRITE_DOCUMENTS . <<<'PHP'
            $hasLogged = static fn(string $id): bool => str_contains((string) @file_get_contents(__DIR__ . '/log.txt'), "$id\n");
            if ($ids === ['b2']) {
                waitUntil(fn(): bool => $hasLogged('b10'));
            }
            writeLog($ids[0]);
            if ($ids === ['b10']) {
                waitUntil(fn(): bool => $hasLogged('b2'));
            }
            PHP);

        $this->corpusRun(2)->snapshot('HEAD');

        self::assertSame(['b10', 'b2', 'a'], $this->takeLog());
    }

    public function testOneProcessFinishesAStateBeforeItUnpacksTheNext(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . <<<'PHP'
            foreach (@file(__DIR__ . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [] as $earlierSource) {
                echo is_dir($earlierSource) ? 'the earlier source is still there' : 'the earlier source is gone';
            }
            writeLog($source);
            PHP);

        self::assertSame([['HEAD', 'the earlier source is gone']], $this->messagesOf([$this->fullCommitId(), 'HEAD'], 1));
    }

    public function testRefusesAWrongSecondStateBeforeAnyWorkerStarts(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . "writeLog('started');");

        foreach ([1, 3] as $maxProcesses) {
            try {
                $this->corpusRun($maxProcesses)->snapshots(['HEAD', 'no-such-state']);
                self::fail('A state that does not exist was accepted');
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('no-such-state', $error->getMessage());
            }

            self::assertSame([], $this->takeLog());
        }
    }

    public function testMakesASnapshotOfTwoEqualStatesOnce(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS . 'writeLog($ids[0]); echo $ids[0], ": seen";');
        $messages = [];

        $names = $this->corpusRun(3)->snapshots(['HEAD', 'HEAD'], static function (string $ref, string $text) use (&$messages): void {
            $messages[] = [$ref, $text];
        });

        self::assertCount(2, $names);
        self::assertSame($names[0], $names[1]);
        self::assertEqualsCanonicalizing(['a', 'b2', 'b10'], $this->takeLog());
        self::assertSame(array_fill(0, 2, ['HEAD', "a: seen\nb2: seen\nb10: seen\n"]), $messages);
    }

    public function testAFailingWorkerLeavesNothingBehind(): void
    {
        $this->useWorker("if (\$ids === ['b2']) { fwrite(STDERR, 'broken'); exit(3); }\n" . self::WRITE_DOCUMENTS);
        $recordings = $this->filesBelow($this->store->root . '/poppler');

        $output = $this->runWithATemporaryFolderOfItsOwn();

        self::assertStringContainsString('failed: HEAD: b2 exited with 3: broken', $output);
        self::assertSame([], $this->entriesOf($this->root . '/temporary'));
        self::assertSame($recordings, $this->filesBelow($this->store->root . '/poppler'));
    }

    public function testASuccessfulRunLeavesNothingBehind(): void
    {
        $this->useWorker(self::WRITE_DOCUMENTS);
        $recordings = $this->filesBelow($this->store->root . '/poppler');

        $output = $this->runWithATemporaryFolderOfItsOwn();

        self::assertStringContainsString('done', $output);
        self::assertSame([], $this->entriesOf($this->root . '/temporary'));
        self::assertSame($recordings, $this->filesBelow($this->store->root . '/poppler'));
    }

    public function testNamesTheDocumentThatWasNotWrittenAfterTheMessages(): void
    {
        $this->useWorker("echo \$ids[0], ': seen';\nif (\$ids === ['b2']) { exit(0); }\n" . self::WRITE_DOCUMENTS);
        $messages = [];

        try {
            $this->corpusRun(3)->snapshots(['HEAD'], static function (string $ref, string $text) use (&$messages): void {
                $messages[] = $text;
            });
            self::fail('A document is missing.');
        } catch (\RuntimeException $error) {
            self::assertSame('The worker did not write b2 (2 of 3 documents written).', $error->getMessage());
        }

        self::assertSame(["a: seen\nb2: seen\nb10: seen\n"], $messages);
    }

    public function testRefusesANumberOfProcessesBelowOne(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->corpusRun(0);
    }

    private function useWorker(string $code): void
    {
        file_put_contents($this->root . '/worker.php', self::WORKER_START . $code);
    }

    private function corpusRun(int $maxProcesses): CorpusRun
    {
        return new CorpusRun($this->store, new SourceTree(new ProcessRunner(), self::REPOSITORY), $this->root . '/worker.php', maxProcesses: $maxProcesses);
    }

    /**
     * @param list<string> $refs
     *
     * @return list<array{string, string}> state and messages, in the order they were shown
     */
    private function messagesOf(array $refs, int $maxProcesses): array
    {
        $messages = [];
        $this->corpusRun($maxProcesses)->snapshots($refs, static function (string $ref, string $text) use (&$messages): void {
            $messages[] = [$ref, $text];
        });

        return $messages;
    }

    /**
     * Other runs of the tool on this machine use the common temporary folder, so what this one leaves behind can only be
     * told in a folder of its own; PHP takes it as a setting at the start.
     */
    private function runWithATemporaryFolderOfItsOwn(): string
    {
        mkdir($this->root . '/temporary', 0700);
        file_put_contents($this->root . '/run.php', <<<'PHP'
            <?php
            [, $autoload, $repository, $store, $worker] = $argv;
            require $autoload;
            $sources = new PdfReader\Corpus\SourceTree(new PdfReader\Poppler\ProcessRunner(), $repository);
            $run = new PdfReader\Corpus\CorpusRun(new PdfReader\Corpus\CorpusStore($store), $sources, $worker, maxProcesses: 3);
            try {
                $run->snapshot('HEAD');
                echo 'done';
            } catch (RuntimeException $error) {
                echo 'failed: ', $error->getMessage();
            }
            PHP);

        return (new ProcessRunner())->run(
            [PHP_BINARY, '-d', 'sys_temp_dir=' . $this->root . '/temporary', $this->root . '/run.php', self::REPOSITORY . '/vendor/autoload.php', self::REPOSITORY, $this->store->root, $this->root . '/worker.php'],
            '',
            60,
            10_000,
        );
    }

    /**
     * A second name for the state HEAD: another snapshot of the same commit.
     */
    private function fullCommitId(): string
    {
        return trim((new ProcessRunner())->run(['git', '-C', self::REPOSITORY, 'rev-parse', 'HEAD'], '', 20, 1000));
    }

    /**
     * @return list<string> the lines the workers have logged since the last call
     */
    private function takeLog(): array
    {
        $lines = @file($this->root . '/log.txt', FILE_IGNORE_NEW_LINES) ?: [];
        @unlink($this->root . '/log.txt');

        return $lines;
    }

    /**
     * @return array<string, string> file name => content, the date of the run left out
     */
    private function filesOfSnapshot(string $name): array
    {
        $files = $this->filesBelow($this->store->snapshotDirectory($name));
        $meta = json_decode($files['meta.json'], true);
        unset($meta['date']);
        $files['meta.json'] = (string) json_encode($meta);

        return $files;
    }

    /**
     * @return array<string, string> path below the folder => content
     */
    private function filesBelow(string $directory): array
    {
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($directory) + 1)] = (string) file_get_contents($file->getPathname());
        }

        ksort($files, SORT_STRING);

        return $files;
    }

    /**
     * @return list<string>
     */
    private function entriesOf(string $directory): array
    {
        return array_values(array_diff(scandir($directory) ?: [], ['.', '..']));
    }
}
