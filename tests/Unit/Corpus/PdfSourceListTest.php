<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FilePdfSource;
use PdfReader\Corpus\LazyUrlPdfSource;
use PdfReader\Corpus\PdfSourceList;
use PdfReader\Corpus\UrlPdfSource;
use PdfReader\Tests\Support\FakePdfSource;
use PHPUnit\Framework\TestCase;

final class PdfSourceListTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdfreader-sourcelist-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0700, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testTheDefaultSourcesLoadFilesFirstAndAddressesSecond(): void
    {
        file_put_contents($this->directory . '/a.pdf', '%PDF-1.4 a');
        $sources = PdfSourceList::defaults($this->directory);

        self::assertCount(2, $sources);
        self::assertInstanceOf(FilePdfSource::class, $sources[0]);
        self::assertTrue($sources[0]->supports('a.pdf'));
        self::assertFalse($sources[0]->supports('https://example.org/a.pdf'));
        self::assertTrue($sources[1]->supports('https://example.org/a.pdf'));
        self::assertFalse($sources[1]->supports('a.pdf'));
        self::assertSame('%PDF-1.4 a', $sources[0]->loadPdf('a.pdf'), 'relative to the base directory');
    }

    public function testTheUrlSourceIsOnlyBuiltWhenALocationNeedsIt(): void
    {
        // Asking what it supports must not build it: a corpus of files works without curl.
        $built = 0;
        $lazy = new LazyUrlPdfSource(static function () use (&$built): UrlPdfSource {
            ++$built;

            return new UrlPdfSource(1, 1000, 0);
        });

        self::assertTrue($lazy->supports('https://example.org/a.pdf'));
        self::assertFalse($lazy->supports('docs/a.pdf'));
        self::assertSame(0, $built);

        try {
            $lazy->loadPdf('http://127.0.0.1:1/a.pdf');
        } catch (\RuntimeException) {
            // refused connection: not what this test is about
        }

        self::assertSame(1, $built);
    }

    public function testReadsSourcesFromAPhpFile(): void
    {
        file_put_contents($this->directory . '/sources.php', "<?php\nreturn [new \\PdfReader\\Tests\\Support\\FakePdfSource(['x' => '%PDF-1.4'])];\n");

        $sources = PdfSourceList::fromFile($this->directory . '/sources.php');

        self::assertCount(1, $sources);
        self::assertInstanceOf(FakePdfSource::class, $sources[0]);
    }

    public function testRefusesASourcesFileThatIsMissingOrReturnsSomethingElse(): void
    {
        file_put_contents($this->directory . '/wrong.php', "<?php\nreturn ['not a source'];\n");
        file_put_contents($this->directory . '/nothing.php', "<?php\n");

        foreach ([$this->directory . '/missing.php', $this->directory . '/wrong.php', $this->directory . '/nothing.php'] as $file) {
            try {
                PdfSourceList::fromFile($file);
                self::fail('Accepted ' . basename($file));
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('sources', $error->getMessage());
            }
        }
    }
}
