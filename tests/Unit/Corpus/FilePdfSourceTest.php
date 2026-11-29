<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FilePdfSource;
use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;
use PHPUnit\Framework\TestCase;

final class FilePdfSourceTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdfreader-filesource-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/docs', 0700, true);
        file_put_contents($this->directory . '/docs/a.pdf', "%PDF-1.4\nbody");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testSupportsLocationsWithoutAUrlScheme(): void
    {
        $source = new FilePdfSource();

        self::assertTrue($source->supports('docs/a.pdf'));
        self::assertTrue($source->supports('/abs/a.pdf'));
        self::assertFalse($source->supports('https://x.ch/a.pdf'));
        self::assertFalse($source->supports('http://x.ch/a.pdf'));
        self::assertFalse($source->supports('file://x'));
    }

    public function testLoadsAFileByItsAbsolutePath(): void
    {
        self::assertSame("%PDF-1.4\nbody", (new FilePdfSource())->loadPdf($this->directory . '/docs/a.pdf'));
    }

    public function testResolvesARelativeLocationAgainstTheBaseDirectory(): void
    {
        self::assertSame("%PDF-1.4\nbody", (new FilePdfSource($this->directory))->loadPdf('docs/a.pdf'));
    }

    public function testAMissingFileAndADirectoryAreRefused(): void
    {
        $source = new FilePdfSource($this->directory);

        foreach (['docs/missing.pdf', 'docs'] as $location) {
            try {
                $source->loadPdf($location);
                self::fail('Loaded ' . $location);
            } catch (PdfSourceException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheMessageForAMissingRelativeFileShowsTheResolvedPath(): void
    {
        try {
            (new FilePdfSource($this->directory))->loadPdf('docs/missing.pdf');
            self::fail('Loaded a missing file');
        } catch (PdfSourceException $error) {
            self::assertStringContainsString($this->directory . '/docs/missing.pdf', $error->getMessage());
        }
    }

    public function testAFileOverTheSizeLimitIsRefused(): void
    {
        $this->expectException(PdfTooLargeException::class);

        (new FilePdfSource($this->directory, 5))->loadPdf('docs/a.pdf');
    }
}
