<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Tools;

use PdfReader\Tools\LargeFileFinder;
use PHPUnit\Framework\TestCase;

final class LargeFileFinderTest extends TestCase
{
    private string $baseDirectory;

    protected function setUp(): void
    {
        $this->baseDirectory = sys_get_temp_dir() . '/pdf-reader-large-file-finder-' . getmypid();
        mkdir($this->baseDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->baseDirectory . '/*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->baseDirectory);
    }

    public function testReportsOnlyFilesLargerThanTheLimit(): void
    {
        file_put_contents($this->baseDirectory . '/small.pdf', str_repeat('a', 10));
        file_put_contents($this->baseDirectory . '/large.pdf', str_repeat('a', 2000));

        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame(['large.pdf'], $finder->findFilesOverTheLimit(['small.pdf', 'large.pdf']));
    }

    public function testAcceptsAFileExactlyAtTheLimit(): void
    {
        file_put_contents($this->baseDirectory . '/exact.pdf', str_repeat('a', 1000));

        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame([], $finder->findFilesOverTheLimit(['exact.pdf']));
    }

    public function testSkipsATrackedFileThatIsDeletedInTheWorkingDirectory(): void
    {
        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame([], $finder->findFilesOverTheLimit(['gone.pdf']));
    }

    public function testUsesAboutOneMegabyteAsTheDefaultLimit(): void
    {
        self::assertSame(1_000_000, LargeFileFinder::DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES);
    }
}
