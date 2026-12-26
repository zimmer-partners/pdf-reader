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

    public function testKeepsTheStatesApart(): void
    {
        $repository = $this->repositoryWithTwoStates();
        $this->useWorker(<<<'PHP'
            $state = file_get_contents($source . '/src/state.txt');
            foreach ($ids as $id) {
                file_put_contents("$output/$id.txt", "TITLE: $state\n");
                echo "$id: $state\n";
            }
            PHP);

        [$filesOfOneProcess, $messagesOfOneProcess] = $this->snapshotsOfOldAndNew($repository, 1);
        [$filesOfThreeProcesses, $messagesOfThreeProcesses] = $this->snapshotsOfOldAndNew($repository, 3);

        foreach (['old' => 'text of old', 'new' => 'text of new'] as $ref => $text) {
            foreach (['a', 'b2', 'b10'] as $id) {
                self::assertSame("TITLE: $text\n", $filesOfThreeProcesses[$ref][$id . '.txt']);
            }
        }

        self::assertSame(
            [['old', "a: text of old\nb2: text of old\nb10: text of old\n"], ['new', "a: text of new\nb2: text of new\nb10: text of new\n"]],
            $messagesOfThreeProcesses,
        );
        self::assertSame($filesOfOneProcess, $filesOfThreeProcesses);
        // One worker sees the documents in alphabetical order, so only its lines can be compared.
        self::assertSame($this->linesPerState($messagesOfOneProcess), $this->linesPerState($messagesOfThreeProcesses));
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

    public function testShowsTheMessagesOfAllStatesWhenADocumentOfTheFirstIsMissing(): void
    {
        $this->useWorker(<<<'PHP'
            $state = file_get_contents($source . '/src/state.txt');
            echo $ids[0], ': ', $state;
            if ($ids === ['b2'] && $state === 'text of old') {
                exit(0);
            }
            PHP . self::WRITE_DOCUMENTS);
        $refsWithMessages = [];

        try {
            $this->corpusRun(3, $this->repositoryWithTwoStates())->snapshots(['old', 'new'], static function (string $ref) use (&$refsWithMessages): void {
                $refsWithMessages[] = $ref;
            });
            self::fail('A document is missing.');
        } catch (\RuntimeException $error) {
            self::assertStringContainsString('did not write b2', $error->getMessage());
        }

        self::assertSame(['old', 'new'], $refsWithMessages);
    }

    public function testRemovesTheLinksAlsoWhenASourceCannotBeRemoved(): void
    {
        // The folder of the source becomes a link, which the tool refuses to remove.
        $this->useWorker(<<<'PHP'
            if ($ids === ['a']) {
                rename($source, __DIR__ . '/moved');
                symlink(__DIR__ . '/moved', $source);
                writeLog(basename($source));
            }
            PHP . self::WRITE_DOCUMENTS);

        $output = $this->runWithATemporaryFolderOfItsOwn();

        self::assertStringContainsString('failed: Only directories made by create() are removed', $output);
        self::assertSame($this->takeLog(), $this->entriesOf($this->root . '/temporary'));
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

    private function corpusRun(int $maxProcesses, string $repository = self::REPOSITORY): CorpusRun
    {
        return new CorpusRun($this->store, new SourceTree(new ProcessRunner(), $repository), $this->root . '/worker.php', maxProcesses: $maxProcesses);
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
            } catch (Throwable $error) {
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
     * @return string the root of a repository whose tags "old" and "new" differ in src/state.txt
     */
    private function repositoryWithTwoStates(): string
    {
        $repository = $this->root . '/repository';
        mkdir($repository . '/src', 0700, true);
        $this->git($repository, ['init', '-q']);

        foreach (['old', 'new'] as $tag) {
            file_put_contents($repository . '/src/state.txt', 'text of ' . $tag);
            $this->git($repository, ['add', '-A']);
            $this->git($repository, ['-c', 'user.email=test@example.org', '-c', 'user.name=Test', '-c', 'commit.gpgsign=false', 'commit', '-q', '-m', $tag]);
            $this->git($repository, ['-c', 'tag.gpgsign=false', 'tag', $tag]);
        }

        return $repository;
    }

    /**
     * @param list<string> $arguments
     */
    private function git(string $repository, array $arguments): void
    {
        (new ProcessRunner())->run(['git', '-C', $repository, ...$arguments], '', 20, 10_000);
    }

    /**
     * @return array{array<string, array<string, string>>, list<array{string, string}>} the files per state, and the
     *                                                                                 messages in the order shown
     */
    private function snapshotsOfOldAndNew(string $repository, int $maxProcesses): array
    {
        $messages = [];
        $names = $this->corpusRun($maxProcesses, $repository)->snapshots(['old', 'new'], static function (string $ref, string $text) use (&$messages): void {
            $messages[] = [$ref, $text];
        });

        return [['old' => $this->filesOfSnapshot($names[0]), 'new' => $this->filesOfSnapshot($names[1])], $messages];
    }

    /**
     * @param list<array{string, string}> $messages
     *
     * @return array<string, list<string>> state => its lines, sorted
     */
    private function linesPerState(array $messages): array
    {
        $lines = [];

        foreach ($messages as [$ref, $text]) {
            $lines[$ref] = explode("\n", trim($text));
            sort($lines[$ref]);
        }

        return $lines;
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
