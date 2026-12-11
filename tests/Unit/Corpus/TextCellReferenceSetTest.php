<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\TextCellReferenceSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TextCellReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-textcells-' . bin2hex(random_bytes(6)) . '.tsv';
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
        $references = TextCellReferenceSet::fromFile($corpus . '/textcells.tsv');
        $manifest = Manifest::fromFile($corpus . '/manifest.tsv');

        self::assertGreaterThanOrEqual(8, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');

            if ($reference->rowCount !== null) {
                self::assertCount($reference->rowCount, $reference->rows);
            }
        }
    }

    public function testParsesRowsAndCellsWithEmptyCells(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t25\t3\t2\tGeltendes Recht | Version // - | 4bis Wurde der // 5 Für die | -\tnote\n");

        $references = TextCellReferenceSet::fromFile($this->file);

        self::assertCount(1, $references);
        self::assertSame(['doc-a', 25, 3, 2, '3x2', 'note'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->rowCount, $references[0]->columnCount, $references[0]->label, $references[0]->note,
        ]);
        self::assertSame([['Geltendes Recht', 'Version'], ['', '4bis Wurde der'], ['5 Für die', '']], $references[0]->rows);
    }

    public function testAPageWithoutATableHasAnchorsInsteadOfRows(): void
    {
        file_put_contents($this->file, "doc\t4\t-\t-\tViele hier // ANHANG: PROJEKTE\tflowing text\n");

        $references = TextCellReferenceSet::fromFile($this->file);

        self::assertNull($references[0]->rowCount);
        self::assertNull($references[0]->columnCount);
        self::assertSame('no table', $references[0]->label);
        self::assertSame(['Viele hier', 'ANHANG: PROJEKTE'], $references[0]->anchors());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t1\t2\t2\ta | b // c | d", 'needs 6 fields'];
        yield 'bad document id' => ["../x\t1\t2\t2\ta | b // c | d\tn", 'is no document id'];
        yield 'bad page' => ["doc\tx\t2\t2\ta | b // c | d\tn", 'page must be'];
        yield 'bad row count' => ["doc\t1\t0\t2\ta | b\tn", 'rows must be'];
        yield 'rows without columns' => ["doc\t1\t2\t-\ta | b // c | d\tn", 'rows and columns'];
        yield 'row count differs from the cells' => ["doc\t1\t3\t2\ta | b // c | d\tn", 'says 3 rows but has 2'];
        yield 'column count differs from a row' => ["doc\t1\t2\t2\ta | b // c\tn", 'says 2 columns but row 2 has 1'];
        yield 'empty anchors' => ["doc\t1\t-\t-\t \tn", 'needs at least one anchor'];
    }

    #[DataProvider('malformedLines')]
    public function testNamesTheMalformedLine(string $line, string $message): void
    {
        file_put_contents($this->file, $line . "\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        TextCellReferenceSet::fromFile($this->file);
    }

    public function testAMissingFileIsNamedInTheError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of text cell tables cannot be read at "' . $this->file . '"');

        TextCellReferenceSet::fromFile($this->file);
    }
}
