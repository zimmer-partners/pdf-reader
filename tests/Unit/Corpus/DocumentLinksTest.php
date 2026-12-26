<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\DocumentLinks;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

final class DocumentLinksTest extends TestCase
{
    private string $root;
    private DocumentLinks $links;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-links-' . bin2hex(random_bytes(4));
        $store = new CorpusStore($this->root);

        foreach (['a', 'b'] as $id) {
            $store->writeFile($store->layoutPath($id), 'layout of ' . $id);
            $store->writeFile($store->svgPath($id, 1), 'drawing of ' . $id);
        }

        $store->writeFile($store->pdfPath('b'), 'pdf of b');
        $this->links = new DocumentLinks($store);
    }

    protected function tearDown(): void
    {
        $this->links->remove();
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testShowsAStoreWithOneDocument(): void
    {
        $view = new CorpusStore($this->links->rootFor('b'));

        self::assertSame(['b'], $view->recordedIds());
        self::assertStringEqualsFile($view->layoutPath('b'), 'layout of b');
        self::assertStringEqualsFile($view->svgPages('b')[1], 'drawing of b');
        self::assertStringEqualsFile($view->pdfPath('b'), 'pdf of b');
    }

    public function testShowsADocumentWhosePdfIsNotInTheStore(): void
    {
        $view = new CorpusStore($this->links->rootFor('a'));

        self::assertSame(['a'], $view->recordedIds());
        self::assertFalse(is_link($view->pdfPath('a')));
    }

    public function testTwoStatesShareTheLinksOfADocument(): void
    {
        self::assertSame($this->links->rootFor('b'), $this->links->rootFor('b'));
        self::assertNotSame($this->links->rootFor('b'), $this->links->rootFor('a'));
    }

    public function testWorksForAStoreWithARelativePath(): void
    {
        $previous = (string) getcwd();
        chdir(dirname($this->root));
        $links = new DocumentLinks(new CorpusStore(basename($this->root)));

        try {
            $view = new CorpusStore($links->rootFor('b'));

            self::assertStringEqualsFile($view->layoutPath('b'), 'layout of b');
            self::assertStringEqualsFile($view->pdfPath('b'), 'pdf of b');
        } finally {
            chdir($previous);
            $links->remove();
        }
    }

    public function testRemovesTheLinksAndLeavesTheRecordings(): void
    {
        $roots = [$this->links->rootFor('a'), $this->links->rootFor('b')];
        $store = new CorpusStore($this->root);

        $this->links->remove();

        foreach ($roots as $root) {
            self::assertDirectoryDoesNotExist($root);
            self::assertDirectoryDoesNotExist(dirname($root));
        }

        self::assertSame(['a', 'b'], $store->recordedIds());
        self::assertStringEqualsFile($store->svgPath('b', 1), 'drawing of b');
        self::assertStringEqualsFile($store->pdfPath('b'), 'pdf of b');
    }

    public function testMakesNewLinksAfterTheRemoval(): void
    {
        $this->links->rootFor('b');
        $this->links->remove();

        self::assertSame(['b'], (new CorpusStore($this->links->rootFor('b')))->recordedIds());
    }

    public function testNamesTheWayOutWhenALinkCannotBeMade(): void
    {
        // The folder of the next document can be told from this one; something stands where its link has to be.
        $folderOfB = dirname($this->links->rootFor('a')) . '/b';
        mkdir($folderOfB . '/poppler/b', 0700, true);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/File exists.*--jobs 1/');

        $this->links->rootFor('b');
    }

    public function testRefusesADocumentThatIsNotRecorded(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('it does not exist');

        $this->links->rootFor('missing');
    }

    public function testNamesTheWayOutWherePhpMayNotMakeLinks(): void
    {
        // A function can only be switched off when PHP starts.
        $script = $this->root . '/links.php';
        file_put_contents($script, <<<'PHP'
            <?php
            require $argv[1];
            $links = new PdfReader\Corpus\DocumentLinks(new PdfReader\Corpus\CorpusStore($argv[2]));
            try {
                $links->rootFor('b');
            } catch (RuntimeException $error) {
                echo $error->getMessage();
            } finally {
                $links->remove();
            }
            PHP);

        $output = (new ProcessRunner())->run([PHP_BINARY, '-d', 'disable_functions=symlink', $script, __DIR__ . '/../../../vendor/autoload.php', $this->root], '', 30, 10_000);

        self::assertStringContainsString('symlink() is not available', $output);
        self::assertStringContainsString('--jobs 1', $output);
    }
}
