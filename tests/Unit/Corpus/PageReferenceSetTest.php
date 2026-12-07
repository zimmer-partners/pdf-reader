<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\PageReference;
use PdfReader\Corpus\PageReferenceSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-pages-' . bin2hex(random_bytes(6)) . '.tsv';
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
        $references = PageReferenceSet::fromFile($corpus . '/pages.tsv');
        $manifest = Manifest::fromFile($corpus . '/manifest.tsv');

        self::assertNotSame([], $references);

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testParsesNumbersNoNumberAndSpreads(): void
    {
        file_put_contents($this->file, "# document id\tPDF page\texpected\tnote\n"
            . "doc-a\t3\t5\toffset 2\n"
            . "\n"
            . "doc-a\t4\t-\tonly a picture\n"
            . "doc-b\t7\t12+13\tspread\n");

        $references = PageReferenceSet::fromFile($this->file);

        self::assertCount(3, $references);
        self::assertSame([PageReference::NUMBER, [5], '5', 3, 'offset 2'], [$references[0]->kind, $references[0]->numbers, $references[0]->label, $references[0]->pdfPage, $references[0]->note]);
        self::assertSame([PageReference::NONE, [], '-'], [$references[1]->kind, $references[1]->numbers, $references[1]->label]);
        self::assertSame([PageReference::SPREAD, [12, 13], '12+13'], [$references[2]->kind, $references[2]->numbers, $references[2]->label]);
    }

    public function testAHalfWithoutNumberInASpreadIsADash(): void
    {
        file_put_contents($this->file, "doc\t5\t-+1\tn\ndoc\t6\t2+-\tn\ndoc\t7\t-+-\tn\n");

        $references = PageReferenceSet::fromFile($this->file);

        self::assertSame([PageReference::SPREAD, [null, 1], '-+1'], [$references[0]->kind, $references[0]->numbers, $references[0]->label]);
        self::assertSame([PageReference::SPREAD, [2, null], '2+-'], [$references[1]->kind, $references[1]->numbers, $references[1]->label]);
        self::assertSame([PageReference::SPREAD, [null, null], '-+-'], [$references[2]->kind, $references[2]->numbers, $references[2]->label]);
    }

    public function testAMissingFileIsNamedInTheError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of pages cannot be read at "' . $this->file . '"');

        PageReferenceSet::fromFile($this->file);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t1\t2", 'Line 1 '];
        yield 'bad document id' => ["../x\t1\t2\tn", 'is no document id'];
        yield 'bad page' => ["doc\tx\t2\tn", 'page must be'];
        yield 'zero is no number' => ["doc\t1\t0\tn", '"0" is not'];
        yield 'text' => ["doc\t1\tiv\tn", '"iv" is not'];
        yield 'spread half with zero' => ["doc\t1\t0+5\tn", '"0+5" is not'];
        yield 'three halves' => ["doc\t1\t1+2+3\tn", '"1+2+3" is not'];
    }

    #[DataProvider('malformedLines')]
    public function testNamesTheMalformedLine(string $line, string $message): void
    {
        file_put_contents($this->file, $line . "\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        PageReferenceSet::fromFile($this->file);
    }
}
