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

        [$showStatus, $showOutput] = $this->command(['show', 'motion', '--store', $this->root]);

        self::assertSame(0, $showStatus);
        self::assertStringContainsString('motion: 0 changed lines', $showOutput);
    }

    public function testComparesTheStandardReadingWithMeasuredColumnsOfTheSameGitState(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('motion'), (string) file_get_contents(__DIR__ . '/../../fixtures/layout/motion-23.5123.01.xml'));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--columns', 'measured', '--store', $this->root, '--project', __DIR__ . '/../../..']);

        self::assertSame(0, $status, $output);
        self::assertStringContainsString('(columns measured)', $output);
        $names = $store->snapshotNames();
        self::assertCount(2, $names);
        self::assertCount(1, array_filter($names, static fn(string $name): bool => str_contains($name, '-measured')));
        $last = file($this->root . '/last-run.txt', FILE_IGNORE_NEW_LINES) ?: [];
        self::assertStringEndsNotWith('-measured', $last[0]);
        self::assertStringEndsWith('-measured-numbering-scheme', $last[1]);
    }

    public function testBaseFollowsTheHeadReadingOfPageNumbersUnlessBasePagesNamesAnother(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('motion'), (string) file_get_contents(__DIR__ . '/../../fixtures/layout/motion-23.5123.01.xml'));

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--store', $this->root, '--project', __DIR__ . '/../../..']);
        self::assertSame(0, $status, $output);
        $last = file($this->root . '/last-run.txt', FILE_IGNORE_NEW_LINES) ?: [];
        self::assertStringEndsWith('-numbering-scheme', $last[0]);
        self::assertStringEndsWith('-numbering-scheme', $last[1]);

        [$status, $output] = $this->command(['run', 'HEAD', 'HEAD', '--base-pages', 'pattern', '--store', $this->root, '--project', __DIR__ . '/../../..']);
        self::assertSame(0, $status, $output);
        $last = file($this->root . '/last-run.txt', FILE_IGNORE_NEW_LINES) ?: [];
        self::assertStringEndsNotWith('-numbering-scheme', $last[0]);
        self::assertStringEndsWith('-numbering-scheme', $last[1]);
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
