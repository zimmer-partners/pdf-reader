<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FrameReferenceSet;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FrameReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-frames-' . bin2hex(random_bytes(6)) . '.tsv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testTheCommittedReferenceLoadsAndBelongsToTheManifest(): void
    {
        $corpus = __DIR__ . '/../../Corpus';
        $references = FrameReferenceSet::fromFile($corpus . '/frames.tsv');
        $manifest = Manifest::fromFile($corpus . '/manifest.tsv');

        self::assertGreaterThanOrEqual(35, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testParsesAFrameAndThreeFlags(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t3\t104-905\ty\ty\tn\ttext page\n"
            . "\n"
            . "doc-a\t4\t-\tn\tn\tn\tcover\n");

        $references = FrameReferenceSet::fromFile($this->file);

        self::assertCount(2, $references);
        self::assertSame(['doc-a', 3, 104, 905, true, true, false, '104-905 y y n', 'text page'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->top, $references[0]->bottom,
            $references[0]->hasHeader, $references[0]->hasFooter, $references[0]->hasFootnotes, $references[0]->label, $references[0]->note,
        ]);
        self::assertNull($references[1]->top);
        self::assertNull($references[1]->bottom);
        self::assertSame('- n n n', $references[1]->label);
    }

    public function testAPageWithLittleBodyTextHasNoFrameButMayHaveAHeaderAndAFooter(): void
    {
        file_put_contents($this->file, "doc\t1\t-\ty\ty\tn\tletter page\n");

        $references = FrameReferenceSet::fromFile($this->file);

        self::assertNull($references[0]->top);
        self::assertTrue($references[0]->hasHeader);
        self::assertTrue($references[0]->hasFooter);
        self::assertSame('- y y n', $references[0]->label);
    }

    public function testAMissingFileIsNamedInTheError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of frames cannot be read at "' . $this->file . '"');

        FrameReferenceSet::fromFile($this->file);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t1\t100-900\ty\ty\tn", 'needs 7 fields'];
        yield 'bad document id' => ["../x\t1\t100-900\ty\ty\tn\tn", 'is no document id'];
        yield 'bad page' => ["doc\tx\t100-900\ty\ty\tn\tn", 'page must be'];
        yield 'bad frame' => ["doc\t1\t100\ty\ty\tn\tn", '"100" is not a frame'];
        yield 'frame upside down' => ["doc\t1\t900-100\ty\ty\tn\tn", 'top must be above the bottom'];
        yield 'frame over a thousand' => ["doc\t1\t100-1001\ty\ty\tn\tn", 'is not a frame'];
        yield 'bad flag' => ["doc\t1\t100-900\tyes\ty\tn\tn", '"yes" is not y or n'];
    }

    #[DataProvider('malformedLines')]
    public function testNamesTheMalformedLine(string $line, string $message): void
    {
        file_put_contents($this->file, $line . "\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        FrameReferenceSet::fromFile($this->file);
    }
}
