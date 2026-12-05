<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runs bin/corpus-structure on a recorded layout (no poppler needed) with the source of this checkout.
 */
final class CorpusWorkerTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../..';
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-worker-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testWritesOneLinePerBlockForARecordedDocument(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertFileEquals(self::FIXTURES . '/corpus/worker-motion-23.5123.01.txt', $this->root . '/out/23.5123.01.txt');
        self::assertJson((string) file_get_contents($this->root . '/out/23.5123.01.tables.json'));
    }

    public function testWritesAFailedLineForADocumentThatCannotBeStructured(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertStringStartsWith('FAILED: ', (string) file_get_contents($this->root . '/out/broken.txt'));
        self::assertFileDoesNotExist($this->root . '/out/broken.tables.json');
    }

    public function testRefusesAWrongNumberOfArguments(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' one 2>&1', $output, $status);

        self::assertSame(2, $status);
        self::assertStringContainsString('Usage', implode("\n", $output));
    }

    private function runWorker(string $storeRoot, string $outputDirectory): void
    {
        (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', self::REPOSITORY, $storeRoot, $outputDirectory], '', 60, 100_000);
    }
}
