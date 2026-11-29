<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\SourceTree;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Works on a small repository made for the test. Skipped where git is not installed.
 */
final class SourceTreeTest extends TestCase
{
    private string $repository;
    private ProcessRunner $runner;
    private SourceTree $sources;

    protected function setUp(): void
    {
        exec('command -v git 2>/dev/null', $output, $status);
        if ($status !== 0) {
            self::markTestSkipped('git is not installed');
        }

        $this->runner = new ProcessRunner();
        $this->repository = sys_get_temp_dir() . '/pdfreader-git-' . bin2hex(random_bytes(4));
        mkdir($this->repository . '/src', 0700, true);

        $this->git(['init', '-q']);
        file_put_contents($this->repository . '/src/A.php', 'one');
        $this->commit('one');
        $this->git(['tag', '1.0.0']);
        file_put_contents($this->repository . '/src/A.php', 'two');
        $this->commit('two');

        $this->sources = new SourceTree($this->runner, $this->repository);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->repository));
    }

    public function testFindsTheLatestTagAndResolvesAGitState(): void
    {
        self::assertSame('1.0.0', $this->sources->latestTag());
        self::assertMatchesRegularExpression('/^[0-9a-f]{7}$/', $this->sources->resolve('1.0.0'));
        self::assertNotSame($this->sources->resolve('1.0.0'), $this->sources->resolve('HEAD'));
    }

    public function testRefusesAnUnknownGitState(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->sources->resolve('gibt-es-nicht');
    }

    public function testUnpacksTheSourceOfAGitStateAndRemovesItAgain(): void
    {
        $old = $this->sources->unpack('1.0.0');
        $new = $this->sources->unpack('HEAD');

        try {
            self::assertSame('one', file_get_contents($old . '/src/A.php'));
            self::assertSame('two', file_get_contents($new . '/src/A.php'));
        } finally {
            $this->sources->remove($old);
            $this->sources->remove($new);
        }

        self::assertDirectoryDoesNotExist($old);
        self::assertDirectoryDoesNotExist($new);
    }

    public function testRemovingADirectoryThatIsGoneIsNoError(): void
    {
        $this->sources->remove(sys_get_temp_dir() . '/pdfreader-corpus-gone');

        self::addToAssertionCount(1);
    }

    public function testWillNotRemoveADirectoryItDidNotMake(): void
    {
        $this->expectException(\LogicException::class);

        $this->sources->remove($this->repository);
    }

    public function testWillNotRemoveADirectoryWithTheRightNameOutsideTheTemporaryDirectory(): void
    {
        $lookAlike = $this->repository . '/pdfreader-corpus-x';
        mkdir($lookAlike, 0700);

        try {
            $this->sources->remove($lookAlike);
            self::fail('Removed a directory outside the temporary directory');
        } catch (\LogicException) {
            self::assertDirectoryExists($lookAlike);
        }
    }

    public function testNamesADirectoryThatIsNoGitRepository(): void
    {
        $directory = sys_get_temp_dir() . '/pdfreader-no-git-' . bin2hex(random_bytes(4));
        mkdir($directory, 0700);

        try {
            foreach ([fn() => (new SourceTree($this->runner, $directory))->latestTag(), fn() => (new SourceTree($this->runner, $directory))->resolve('HEAD')] as $call) {
                try {
                    $call();
                    self::fail('A directory without a repository was accepted');
                } catch (\InvalidArgumentException $error) {
                    self::assertStringContainsString('is no git repository', $error->getMessage());
                }
            }
        } finally {
            rmdir($directory);
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function git(array $arguments): void
    {
        $this->runner->run(['git', '-C', $this->repository, ...$arguments], '', 20, 10_000);
    }

    private function commit(string $message): void
    {
        $this->git(['add', '-A']);
        $this->git(['-c', 'user.email=test@example.org', '-c', 'user.name=Test', '-c', 'commit.gpgsign=false', 'commit', '-q', '-m', $message]);
    }
}
