<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusRun;
use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\SourceTree;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * `run --profile --bootstrap` for a project that installs the library through Composer: its git repository holds no
 * classes of the library in `src/` (vendor/ is not committed), so the worker must use the library that runs it. Needs
 * git, no poppler.
 */
final class CorpusRunProjectWithoutLibrarySourceTest extends TestCase
{
    private const LIBRARY = __DIR__ . '/../../..';
    private const FIXTURES = __DIR__ . '/../../fixtures';

    private string $root;

    protected function setUp(): void
    {
        exec('command -v git 2>/dev/null', $output, $status);

        if ($status !== 0) {
            self::markTestSkipped('git is missing');
        }

        $this->root = sys_get_temp_dir() . '/pdfreader-run-project-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/project/src', 0700, true);
        mkdir($this->root . '/project/tools', 0700);
        copy(self::FIXTURES . '/corpus-profile/src/NoTitleProfile.php', $this->root . '/project/src/NoTitleProfile.php');
        // The bootstrap file is unpacked in tools/, so the project's src/ is one level up.
        file_put_contents($this->root . '/project/tools/bootstrap.php', str_replace("__DIR__ . '/src/'", "dirname(__DIR__) . '/src/'", (string) file_get_contents(self::FIXTURES . '/corpus-profile/bootstrap.php')));
        exec(sprintf('cd %1$s && git init -q && git add -A && git -c user.name=t -c user.email=t@example.com commit -q -m project', escapeshellarg($this->root . '/project')), $gitOutput, $gitStatus);
        self::assertSame(0, $gitStatus, implode("\n", $gitOutput));

        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testStructuresWithTheProfileOfAProjectThatHasNoLibraryClassesInItsSource(): void
    {
        self::assertFileDoesNotExist($this->root . '/project/src/Profile/Profile.php');

        $name = $this->snapshotWith('tools/bootstrap.php');

        $text = (string) file_get_contents((new CorpusStore($this->root . '/store'))->snapshotDirectory($name) . '/23.5123.01.txt');
        self::assertStringStartsWith('TITLE: (none)', $text, 'the profile of the project removed the title stage');
    }

    public function testTheSnapshotNameTellsTheBootstrapSoAnotherBootstrapDoesNotOverwriteIt(): void
    {
        $name = $this->snapshotWith('tools/bootstrap.php');

        self::assertMatchesRegularExpression('/^HEAD-[0-9a-f]{7}-profile-FixtureProject-NoTitleProfile-bootstrap-tools-bootstrap$/', $name);
    }

    private function snapshotWith(string $bootstrap): string
    {
        $runner = new ProcessRunner();

        return (new CorpusRun(new CorpusStore($this->root . '/store'), new SourceTree($runner, $this->root . '/project'), $runner, self::LIBRARY . '/bin/corpus-structure', 'FixtureProject\\NoTitleProfile', $bootstrap))->snapshot('HEAD');
    }
}
