<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TemporaryDirectory;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

final class TemporaryDirectoryTest extends TestCase
{
    /** A folder that is not the tool's: what stands in it must survive every test. */
    private string $foreign;

    protected function setUp(): void
    {
        $this->foreign = sys_get_temp_dir() . '/pdfreader-foreign-' . bin2hex(random_bytes(4));
        mkdir($this->foreign, 0700);
        file_put_contents($this->foreign . '/recording.xml', 'recorded');
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->foreign));
    }

    public function testMakesANewEmptyFolderEveryTimeAndRemovesItWithItsContent(): void
    {
        $first = TemporaryDirectory::create();
        $second = TemporaryDirectory::create();

        self::assertNotSame($first, $second);
        self::assertSame(['.', '..'], scandir($first));

        mkdir($first . '/below', 0700);
        file_put_contents($first . '/below/file.txt', 'x');
        TemporaryDirectory::remove($first);
        TemporaryDirectory::remove($second);

        self::assertDirectoryDoesNotExist($first);
        self::assertDirectoryDoesNotExist($second);
    }

    public function testNamesAFolderThatCannotBeMade(): void
    {
        // PHP takes the temporary folder as a setting at the start; this one does not exist.
        $script = $this->foreign . '/create.php';
        file_put_contents($script, <<<'PHP'
            <?php
            require $argv[1];
            try {
                PdfReader\Corpus\TemporaryDirectory::create();
            } catch (RuntimeException $error) {
                echo $error->getMessage();
            }
            PHP);

        $output = (new ProcessRunner())->run([PHP_BINARY, '-d', 'sys_temp_dir=' . $this->foreign . '/missing', $script, __DIR__ . '/../../../vendor/autoload.php'], '', 30, 10_000);

        self::assertStringStartsWith('Cannot make the temporary folder', $output);
        self::assertStringContainsString('No such file or directory', $output);
    }

    public function testRemovingAFolderThatIsGoneIsNoError(): void
    {
        $directory = TemporaryDirectory::create();
        TemporaryDirectory::remove($directory);

        TemporaryDirectory::remove($directory);

        self::assertDirectoryDoesNotExist($directory);
    }

    public function testRemovesALinkAndLeavesWhatItPointsTo(): void
    {
        $directory = TemporaryDirectory::create();
        mkdir($directory . '/below', 0700);
        symlink($this->foreign, $directory . '/below/folder');
        symlink($this->foreign . '/recording.xml', $directory . '/file.xml');

        TemporaryDirectory::remove($directory);

        self::assertDirectoryDoesNotExist($directory);
        self::assertStringEqualsFile($this->foreign . '/recording.xml', 'recorded');
    }

    public function testWillNotRemoveALinkThatHasTheNameOfItsFolders(): void
    {
        $directory = TemporaryDirectory::create();
        rmdir($directory);
        symlink($this->foreign, $directory);

        try {
            foreach ([$directory, $directory . '/'] as $path) {
                try {
                    TemporaryDirectory::remove($path);
                    self::fail('Followed a link to a foreign folder');
                } catch (\LogicException) {
                    self::assertStringEqualsFile($this->foreign . '/recording.xml', 'recorded');
                }
            }
        } finally {
            unlink($directory);
        }
    }

    public function testWillNotRemoveAForeignFolder(): void
    {
        $lookAlikeElsewhere = $this->foreign . '/pdfreader-corpus-x';
        mkdir($lookAlikeElsewhere, 0700);

        foreach ([$this->foreign, $lookAlikeElsewhere] as $foreignDirectory) {
            try {
                TemporaryDirectory::remove($foreignDirectory);
                self::fail('Removed a foreign folder');
            } catch (\LogicException) {
                self::assertDirectoryExists($foreignDirectory);
            }
        }
    }
}
