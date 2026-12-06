<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ColumnReference;
use PdfReader\Corpus\ColumnReferenceSet;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColumnReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-columns-' . bin2hex(random_bytes(6)) . '.tsv';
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
        $references = ColumnReferenceSet::fromFile($corpus . '/columns.tsv');
        $manifest = Manifest::fromFile($corpus . '/manifest.tsv');

        self::assertNotSame([], $references);

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testParsesColumnsTablesAndSpreads(): void
    {
        file_put_contents($this->file, "# document id\tPDF page\texpected\tnote\n"
            . "doc-a\t2\t3\ta note\n"
            . "\n"
            . "doc-a\t3\ttable\t\n"
            . "doc-b\t5\tspread 1+table\tsplit\n");

        $references = ColumnReferenceSet::fromFile($this->file);

        self::assertCount(3, $references);
        self::assertSame([ColumnReference::COLUMNS, 3, 'a note', 2], [$references[0]->kind, $references[0]->count, $references[0]->note, $references[0]->pdfPage]);
        self::assertSame(ColumnReference::TABLE, $references[1]->kind);
        self::assertSame(ColumnReference::SPREAD, $references[2]->kind);
        self::assertSame([1, 'table'], $references[2]->halves);
        self::assertSame('spread 1+table', $references[2]->label);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t1\t2", 'Line 2 '];
        yield 'bad document id' => ["../x\t1\t2\tn", 'is no document id'];
        yield 'bad page' => ["doc\tx\t2\tn", 'page must be'];
        yield 'mixed is not allowed' => ["doc\t1\tmixed\tn", '"mixed" is not'];
        yield 'unclear is not allowed' => ["doc\t1\tunclear\tn", '"unclear" is not'];
        yield 'zero columns' => ["doc\t1\t0\tn", '"0" is not'];
        yield 'broken spread' => ["doc\t1\tspread 2\tn", '"spread 2" is not'];
    }

    #[DataProvider('malformedLines')]
    public function testRejectsAMalformedLineWithItsNumber(string $line, string $message): void
    {
        file_put_contents($this->file, "# header\n" . $line . "\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ColumnReferenceSet::fromFile($this->file);
    }

    public function testRejectsAMissingFile(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ColumnReferenceSet::fromFile($this->file);
    }
}
