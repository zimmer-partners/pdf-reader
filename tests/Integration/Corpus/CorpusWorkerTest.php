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
    }

    public function testWritesThePageNumbersAndTheLinesLeft(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $pages = json_decode((string) file_get_contents($this->root . '/out/fkom.pages.json'), true);
        self::assertSame(range(1, 7), array_column($pages['pages'], 'page'));
        self::assertSame([[70], [71], [72], [1]], array_slice(array_column($pages['pages'], 'numbers'), 0, 4), 'the count restarts on the fourth page');
        self::assertSame([], $pages['pages'][0]['linesLeft'], 'the heading "Anhang II" stands inside the text frame, so it is no line of a zone');
        self::assertSame([], $pages['pages'][1]['linesLeft'], 'the page numbers are gone');
    }

    public function testRunsAGitStateWithoutPageNumberAnalysisWithItsOwnReading(): void
    {
        mkdir($this->root . '/old/src', 0700, true);

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg($this->root . '/old') . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' 2>&1', $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
    }

    private function pageFixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/layout/pages/' . $name . '.xml');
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

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' a b c measured 2>&1', $fourArgumentOutput, $fourArgumentStatus);

        self::assertSame(2, $fourArgumentStatus, implode("\n", $fourArgumentOutput));
    }

    public function testStructuresWithTheProfileOfAProjectThatItsBootstrapFileMakesLoadable(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));

        $this->runWorker($this->root . '/store', $this->root . '/out', ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php', '--profile', 'FixtureProject\\NoTitleProfile']);
        $this->runWorker($this->root . '/store', $this->root . '/standard');

        $custom = (string) file_get_contents($this->root . '/out/23.5123.01.txt');
        $standard = (string) file_get_contents($this->root . '/standard/23.5123.01.txt');
        self::assertStringStartsWith('TITLE: Motion betreffend', $standard);
        self::assertStringStartsWith('TITLE: (none)', $custom);
        self::assertNotSame($standard, $custom);
    }

    /**
     * @param list<string> $options
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badProfileOptions')]
    public function testRefusesAProfileThatCannotBeLoaded(array $options, string $message): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg(self::REPOSITORY) . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' ' . implode(' ', array_map('escapeshellarg', $options)) . ' 2>&1', $output, $status);

        self::assertSame(2, $status, implode("\n", $output));
        self::assertStringContainsString($message, implode("\n", $output));
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function badProfileOptions(): array
    {
        $bootstrap = ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php'];

        return [
            'unknown class' => [[...$bootstrap, '--profile', 'FixtureProject\\Missing'], 'has no static method profile()'],
            'class without bootstrap' => [['--profile', 'FixtureProject\\NoTitleProfile'], 'has no static method profile()'],
            'wrong return type' => [[...$bootstrap, '--profile', 'FixtureProject\\NotAProfile'], 'must return a PdfReader'],
            'missing bootstrap file' => [['--bootstrap', 'nothing.php'], 'is not part of this git state'],
            'unknown option' => [['--profil', 'X'], 'Usage'],
            'option without value' => [['--profile'], 'Usage'],
            'option twice' => [['--profile', 'A', '--profile', 'B'], 'Usage'],
        ];
    }

    /**
     * @param list<string> $options
     */
    private function runWorker(string $storeRoot, string $outputDirectory, array $options = []): void
    {
        (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', self::REPOSITORY, $storeRoot, $outputDirectory, ...$options], '', 60, 100_000);
    }
}
