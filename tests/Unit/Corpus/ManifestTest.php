<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\ManifestEntry;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase
{
    private const URL_A = 'https://example.org/documents/a.pdf';
    private const URL_B = 'docs/b.pdf';

    public function testReadsEntriesWithAndWithoutAHashAndSkipsCommentsAndBlankLines(): void
    {
        $hash = str_repeat('a', 64);
        $manifest = Manifest::parse("# a comment\n\n26.5151.02\t" . self::URL_A . "\t" . $hash . "\n22.5123.03\t" . self::URL_B . "\t\n");

        self::assertSame(['22.5123.03', '26.5151.02'], array_keys($manifest->entries()));
        self::assertSame($hash, $manifest->find('26.5151.02')?->sha256);
        self::assertSame('', $manifest->find('22.5123.03')?->sha256);
        self::assertNull($manifest->find('24.5311.02'));
        self::assertTrue($manifest->has('22.5123.03'));
    }

    public function testSortsTheIdsNaturally(): void
    {
        $manifest = Manifest::parse("26.5406.01\t" . self::URL_A . "\n26.5151.10\t" . self::URL_B . "\n26.5151.02\t" . self::URL_A . "\n26.5151.03\t" . self::URL_B . "\n");

        self::assertSame(['26.5151.02', '26.5151.03', '26.5151.10', '26.5406.01'], array_keys($manifest->entries()));
    }

    public function testRefusesTheSameIdTwice(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Manifest::parse("26.5151.02\t" . self::URL_A . "\n26.5151.02\t" . self::URL_B . "\n");
    }

    public function testRefusesALocationThatCouldSplitALine(): void
    {
        $manifest = Manifest::empty();

        foreach (["docs/a\tb.pdf", "docs/a\nb.pdf", '', str_repeat('x', 2001)] as $location) {
            try {
                $manifest->with(new ManifestEntry('26.5151.02', $location));
                self::fail('Accepted a location of ' . strlen($location) . ' characters');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testALocationWithNonAsciiLettersSurvivesTheRoundTrip(): void
    {
        // The letters Å, х and ą contain the byte 0x85, which a unicode-unaware line splitter takes for a line break.
        $file = sys_get_temp_dir() . '/pdfreader-manifest-' . bin2hex(random_bytes(4)) . '.tsv';
        $manifest = Manifest::empty()->with(new ManifestEntry('a', 'docs/Århus.pdf'))->with(new ManifestEntry('b', 'docs/хата.pdf'))->with(new ManifestEntry('c', 'docs/ząb.pdf'));

        try {
            $manifest->writeTo($file);

            self::assertEquals($manifest, Manifest::fromFile($file));
            self::assertSame('docs/Århus.pdf', Manifest::fromFile($file)->find('a')?->location);
        } finally {
            @unlink($file);
        }
    }

    public function testReadsWindowsLineEndings(): void
    {
        $manifest = Manifest::parse("a\tdocs/a.pdf\r\nb\tdocs/b.pdf\t" . str_repeat('a', 64) . "\r\n");

        self::assertSame('docs/a.pdf', $manifest->find('a')?->location);
        self::assertSame(str_repeat('a', 64), $manifest->find('b')?->sha256);
    }

    public function testRefusesALocationWithWhiteSpaceAtItsEndsOrNothingElse(): void
    {
        foreach (['   ', ' docs/a.pdf', 'docs/a.pdf '] as $location) {
            try {
                Manifest::empty()->with(new ManifestEntry('a', $location));
                self::fail('Accepted "' . $location . '"');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }

        $this->expectException(\InvalidArgumentException::class);

        Manifest::parse("a\t   \n");
    }

    public function testRefusesAnUppercaseIdWithAClearMessage(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('lowercase');

        Manifest::parse("Contract\t" . self::URL_A . "\n");
    }

    public function testRefusesAnIdThatIsNoFileName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Manifest::parse("a/b\t" . self::URL_A . "\n");
    }

    public function testRefusesABadIdAHashOfTheWrongShapeAndTheWrongColumnCount(): void
    {
        foreach (["bad id\t" . self::URL_A, "26.5151.02\t" . self::URL_A . "\tzz", '26.5151.02', "26.5151.02\ta\tb\tc"] as $line) {
            try {
                Manifest::parse($line . "\n");
                self::fail('Accepted: ' . $line);
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testAddsADocumentOnceAndReplacesItById(): void
    {
        $manifest = Manifest::empty()->with(new ManifestEntry('26.5151.02', self::URL_A))->with(new ManifestEntry('26.5151.02', self::URL_A, str_repeat('b', 64)));

        self::assertCount(1, $manifest->entries());
        self::assertSame(str_repeat('b', 64), $manifest->find('26.5151.02')?->sha256);
    }

    public function testWritesWhatItReads(): void
    {
        $manifest = Manifest::empty()->with(new ManifestEntry('26.5406.01', self::URL_B, str_repeat('c', 64)))->with(new ManifestEntry('22.5123.03', self::URL_A));
        $file = sys_get_temp_dir() . '/pdfreader-manifest-' . bin2hex(random_bytes(4)) . '.tsv';

        try {
            $manifest->writeTo($file);

            self::assertEquals($manifest, Manifest::fromFile($file));
            self::assertStringStartsWith('# ', (string) file_get_contents($file));
        } finally {
            @unlink($file);
        }
    }

    public function testAMissingFileIsAnEmptyManifest(): void
    {
        self::assertSame([], Manifest::fromFile('/nonexistent/manifest.tsv')->entries());
    }
}
