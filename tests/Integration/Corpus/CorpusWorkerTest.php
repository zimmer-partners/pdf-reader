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
        $columns = json_decode((string) file_get_contents($this->root . '/out/23.5123.01.columns.json'), true);
        self::assertSame([1, 2], array_column($columns['pages'], 'page'));
        self::assertSame(1, $columns['pages'][0]['splitterColumns']);
    }

    public function testStructuresWithMeasuredColumnsWhenTheFourthArgumentSaysSo(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('budget'), $this->wrapped('bs-budget-2027-p103'));

        $this->runWorker($this->root . '/store', $this->root . '/splitter');
        $this->runWorker($this->root . '/store', $this->root . '/measured', 'measured');

        $splitter = file($this->root . '/splitter/budget.txt', FILE_IGNORE_NEW_LINES) ?: [];
        $measured = file($this->root . '/measured/budget.txt', FILE_IGNORE_NEW_LINES) ?: [];
        self::assertNotSame($splitter, $measured, 'the table is read differently when the columns are measured');
        self::assertFileEquals($this->root . '/splitter/budget.columns.json', $this->root . '/measured/budget.columns.json');
    }

    public function testRefusesAnUnknownColumnReading(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' a b c both 2>&1', $output, $status);

        self::assertSame(2, $status);
        self::assertStringContainsString('splitter|measured', implode("\n", $output));
    }

    public function testFailsForAGitStateWithoutColumnReadingWhenMeasuredIsAsked(): void
    {
        mkdir($this->root . '/old/src', 0700, true);

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg($this->root . '/old') . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' measured 2>&1', $output, $status);

        self::assertSame(1, $status);
        self::assertStringContainsString('no column reading', implode("\n", $output));
    }

    public function testWritesNoPageFileWithTheStandardReading(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('budget'), $this->pageFixture('bs-budget-2027-p1-p16'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertFileDoesNotExist($this->root . '/out/budget.pages.json');
    }

    public function testWritesThePageNumbersAndTheLinesLeftWhenTheFifthArgumentIsScheme(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));

        $this->runWorker($this->root . '/store', $this->root . '/out', 'splitter', 'numbering-scheme');

        $pages = json_decode((string) file_get_contents($this->root . '/out/fkom.pages.json'), true);
        self::assertSame(range(1, 7), array_column($pages['pages'], 'page'));
        self::assertSame([[70], [71], [72], [1]], array_slice(array_column($pages['pages'], 'numbers'), 0, 4), 'the count restarts on the fourth page');
        self::assertSame([['zone' => 'header', 'text' => 'Anhang II: Änderungen Investitionsübersichtsliste']], $pages['pages'][0]['linesLeft']);
        self::assertSame([], $pages['pages'][1]['linesLeft'], 'the page numbers are gone');
    }

    public function testRefusesAnUnknownPageNumberReading(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' a b c splitter both 2>&1', $output, $status);

        self::assertSame(2, $status);
        self::assertStringContainsString('pattern|numbering-scheme', implode("\n", $output));
    }

    public function testFailsForAGitStateWithoutPageNumberReadingWhenSchemeIsAsked(): void
    {
        mkdir($this->root . '/old/src', 0700, true);

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg($this->root . '/old') . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' splitter numbering-scheme 2>&1', $output, $status);

        self::assertSame(1, $status);
        self::assertStringContainsString('no page number reading', implode("\n", $output));
    }

    private function pageFixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/layout/pages/' . $name . '.xml');
    }

    private function wrapped(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/layout/columns/' . $name . '.xml');
    }

    public function testWritesAFailedLineForADocumentThatCannotBeStructured(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertStringStartsWith('FAILED: ', (string) file_get_contents($this->root . '/out/broken.txt'));
        self::assertFileDoesNotExist($this->root . '/out/broken.tables.json');
        self::assertFileDoesNotExist($this->root . '/out/broken.columns.json');
    }

    public function testRefusesAWrongNumberOfArguments(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' one 2>&1', $output, $status);

        self::assertSame(2, $status);
        self::assertStringContainsString('Usage', implode("\n", $output));
    }

    private function runWorker(string $storeRoot, string $outputDirectory, ?string $columns = null, ?string $pages = null): void
    {
        (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', self::REPOSITORY, $storeRoot, $outputDirectory, ...($columns === null ? [] : [$columns]), ...($pages === null ? [] : [$pages])], '', 60, 100_000);
    }
}
