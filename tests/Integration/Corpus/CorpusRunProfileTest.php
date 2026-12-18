<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusRun;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\SourceTree;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * What `run --profile --bootstrap` hands to the worker, proved with a worker that only records its arguments and the
 * files of the unpacked state. Needs git and a commit of this repository, no poppler.
 */
final class CorpusRunProfileTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../..';

    private string $root;

    protected function setUp(): void
    {
        exec('command -v git 2>/dev/null', $output, $status);

        if ($status !== 0 || !is_dir(self::REPOSITORY . '/.git')) {
            self::markTestSkipped('git or a git checkout is missing');
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-run-profile-' . bin2hex(random_bytes(4));
        $store = new CorpusStore($this->root);
        $store->writeFile($store->layoutPath('doc'), '<pdf2xml/>');
        file_put_contents($this->root . '/worker.php', <<<'PHP'
            <?php
            // argv: script, source root, store, output directory, options
            file_put_contents($argv[3] . '/arguments.json', json_encode(array_slice($argv, 4)));
            file_put_contents($argv[3] . '/bootstrap-present.txt', is_file($argv[1] . '/composer.json') ? 'yes' : 'no');
            file_put_contents($argv[3] . '/doc.txt', "TITLE: (none)\n[PARAGRAPH] x\n");
            PHP);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testWithoutOptionsTheWorkerGetsNoFurtherArgumentsAndTheNameIsUnchanged(): void
    {
        $store = new CorpusStore($this->root);

        $name = $this->snapshotWith(null, null, $store);

        self::assertMatchesRegularExpression('/^HEAD-[0-9a-f]{7}$/', $name);
        self::assertSame([], json_decode((string) file_get_contents($store->snapshotDirectory($name) . '/arguments.json'), true));
        self::assertSame('no', file_get_contents($store->snapshotDirectory($name) . '/bootstrap-present.txt'));
    }

    public function testPassesTheProfileAndTheBootstrapFileAndUnpacksTheFile(): void
    {
        $store = new CorpusStore($this->root);

        $name = $this->snapshotWith('Project\\MyProfile', 'composer.json', $store);

        $directory = $store->snapshotDirectory($name);
        self::assertMatchesRegularExpression('/^HEAD-[0-9a-f]{7}-profile-Project-MyProfile-bootstrap-composer.json$/', $name);
        self::assertSame(['--profile', 'Project\\MyProfile', '--bootstrap', 'composer.json'], json_decode((string) file_get_contents($directory . '/arguments.json'), true));
        self::assertSame('yes', file_get_contents($directory . '/bootstrap-present.txt'));
        self::assertSame('Project\\MyProfile', json_decode((string) file_get_contents($directory . '/meta.json'), true)['profile']);
    }

    /**
     * @return array<string, array{?string, ?string}>
     */
    public static function badOptions(): array
    {
        return [
            'class with a space' => ['My Profile', null],
            'class with a dash' => ['--worker', null],
            'class with a dot' => ['A.B', null],
            'absolute bootstrap' => [null, '/etc/passwd'],
            'bootstrap upwards' => [null, '../x.php'],
            'bootstrap upwards inside' => [null, 'a/../../x.php'],
            'bootstrap like an option' => [null, '-x.php'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('badOptions')]
    public function testRefusesAProfileOrBootstrapThatIsNoClassNameOrRepositoryPath(?string $profile, ?string $bootstrap): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->snapshotWith($profile, $bootstrap, new CorpusStore($this->root));
    }

    private function snapshotWith(?string $profile, ?string $bootstrap, CorpusStore $store): string
    {
        $runner = new ProcessRunner();

        return (new CorpusRun($store, new SourceTree($runner, self::REPOSITORY), $runner, $this->root . '/worker.php', $profile, $bootstrap))->snapshot('HEAD');
    }
}
