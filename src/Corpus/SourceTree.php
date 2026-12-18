<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\ProcessRunner;

/**
 * The source of a git state (a tag, a branch, a commit) in a temporary directory, made with `git archive`: only `src/`,
 * which is all the structuring needs. The working tree is not touched, and uncommitted changes are not part of a state.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SourceTree
{
    private const DIRECTORY_PREFIX = 'pdfreader-corpus-';
    private const GIT_TIMEOUT_SECONDS = 60;

    public function __construct(
        private readonly ProcessRunner $runner,
        private readonly string $repositoryRoot,
    ) {}

    /**
     * @return string the short commit id of the git state
     *
     * @throws \InvalidArgumentException when there is no such state
     */
    public function resolve(string $ref): string
    {
        $this->assertRepository();

        try {
            return trim($this->git(['rev-parse', '--short=7', '--verify', $ref . '^{commit}']));
        } catch (TextExtractionFailedException) {
            throw new \InvalidArgumentException(sprintf('"%s" is no git state of this repository', $ref));
        }
    }

    /**
     * @throws \InvalidArgumentException when the repository has no tag
     */
    public function latestTag(): string
    {
        $this->assertRepository();

        try {
            return trim($this->git(['describe', '--tags', '--abbrev=0']));
        } catch (TextExtractionFailedException) {
            throw new \InvalidArgumentException('The repository has no tag; name the base state.');
        }
    }

    /**
     * @param list<string> $furtherPaths files of the state (relative to the repository root) that are unpacked beside
     *                                   `src/`, for example the bootstrap file of a project profile
     *
     * @return string the temporary directory that holds `src/` of the state; remove it with remove()
     */
    public function unpack(string $ref, array $furtherPaths = []): string
    {
        $directory = self::temporaryDirectory() . '/' . self::DIRECTORY_PREFIX . bin2hex(random_bytes(6));
        $archive = $directory . '.tar';
        mkdir($directory, 0700);

        try {
            $this->git(['archive', '--format=tar', '--output=' . $archive, $ref, 'src', ...$furtherPaths]);
            $this->runner->run(['tar', '-xf', $archive, '-C', $directory], '', self::GIT_TIMEOUT_SECONDS, 10_000);
        } catch (\Throwable $error) {
            $this->remove($directory);
            throw $error;
        } finally {
            @unlink($archive);
        }

        return $directory;
    }

    /**
     * @throws \LogicException for a directory that unpack() did not make
     */
    public function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        if (realpath(dirname($directory)) !== self::temporaryDirectory() || !str_starts_with(basename($directory), self::DIRECTORY_PREFIX)) {
            throw new \LogicException('Only directories made by unpack() are removed');
        }

        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }

    private static function temporaryDirectory(): string
    {
        return realpath(sys_get_temp_dir()) ?: sys_get_temp_dir();
    }

    /**
     * @throws \InvalidArgumentException when the directory is no git repository
     */
    private function assertRepository(): void
    {
        try {
            $this->git(['rev-parse', '--git-dir']);
        } catch (TextExtractionFailedException) {
            throw new \InvalidArgumentException(sprintf('"%s" is no git repository', $this->repositoryRoot));
        }
    }

    /**
     * @param list<string> $arguments
     */
    private function git(array $arguments): string
    {
        return $this->runner->run(['git', '-C', $this->repositoryRoot, ...$arguments], '', self::GIT_TIMEOUT_SECONDS, 100_000);
    }
}
