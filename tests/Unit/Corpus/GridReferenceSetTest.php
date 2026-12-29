<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridReferenceSet;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GridReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-grids-' . bin2hex(random_bytes(6)) . '.tsv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testParsesAGridWithCountsAndAGridWithout(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t3\t85 175.5 459 330\ttable\t11\t~3\tresult of a vote\n"
            . "\n"
            . "doc-a\t3\t85 390 459 544\tchart\t-\t-\t\n");

        $references = GridReferenceSet::fromFile($this->file);

        self::assertCount(2, $references);
        self::assertSame(['doc-a', 3, [85.0, 175.5, 459.0, 330.0], 'table', 11, 3, 'result of a vote'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->boxInPoints,
            $references[0]->verdict, $references[0]->rows, $references[0]->columns, $references[0]->note,
        ]);
        self::assertSame(['chart', null, null], [$references[1]->verdict, $references[1]->rows, $references[1]->columns]);
    }

    public function testKnowsTheVerdicts(): void
    {
        self::assertSame(
            ['table', 'table-part', 'table-graphic', 'form', 'chart', 'diagram', 'box', 'boxes', 'furniture', 'picture', 'other'],
            GridReferenceSet::VERDICTS,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t3\t1 2 3 4\ttable\t1\tnote\n", 'needs 7 fields'];
        yield 'a tab in the note' => ["doc\t3\t1 2 3 4\ttable\t1\t1\tnote\tmore\n", 'needs 7 fields'];
        yield 'no document id' => ["do c\t3\t1 2 3 4\ttable\t1\t1\tnote\n", 'is no document id'];
        yield 'page zero' => ["doc\t0\t1 2 3 4\ttable\t1\t1\tnote\n", 'the page must be a whole number above 0'];
        yield 'a page with a letter behind its number' => ["doc\t3a\t1 2 3 4\ttable\t1\t1\tnote\n", 'the page must be a whole number above 0'];
        yield 'a box of three' => ["doc\t3\t1 2 3\ttable\t1\t1\tnote\n", 'the box needs four numbers'];
        yield 'a box with a letter' => ["doc\t3\t1 2 3 x\ttable\t1\t1\tnote\n", 'the box needs four numbers'];
        yield 'a box turned over sideways' => ["doc\t3\t3 2 1 4\ttable\t1\t1\tnote\n", 'the box is turned over'];
        yield 'a box turned over upwards' => ["doc\t3\t1 4 3 2\ttable\t1\t1\tnote\n", 'the box is turned over'];
        yield 'unknown verdict' => ["doc\t3\t1 2 3 4\tgrid\t1\t1\tnote\n", '"grid" is no verdict'];
        yield 'rows no number' => ["doc\t3\t1 2 3 4\ttable\tone\t1\tnote\n", 'the rows must be a whole number'];
        yield 'columns negative' => ["doc\t3\t1 2 3 4\ttable\t1\t-1\tnote\n", 'the columns must be a whole number'];
        yield 'a grid twice' => ["doc\t3\t1 2 3 4\ttable\t1\t1\tnote\ndoc\t3\t1 2 3 4\tchart\t-\t-\tnote\n", 'stands twice'];
    }

    #[DataProvider('malformedLines')]
    public function testAMalformedLineIsRefused(string $content, string $message): void
    {
        file_put_contents($this->file, $content);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        GridReferenceSet::fromFile($this->file);
    }

    public function testAByteOrderMarkAndWindowsLineEndsAreNoPartOfTheContent(): void
    {
        file_put_contents($this->file, "\xEF\xBB\xBFdoc-a\t3\t1 2 3 4\tbox\t-\t-\tfirst\r\n\r\ndoc-b\t4\t1 2 3 4\tbox\t-\t-\tsecond\r\n");

        $references = GridReferenceSet::fromFile($this->file);

        self::assertSame(['doc-a', 'doc-b'], array_column($references, 'documentId'));
        self::assertSame(['first', 'second'], array_column($references, 'note'));
    }

    public function testTheNumberOfALineCountsCommentsAndEmptyLines(): void
    {
        file_put_contents($this->file, "# header\n\ndoc\t0\t1 2 3 4\ttable\t1\t1\tnote\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Line 3 of the reference of drawn grids');

        GridReferenceSet::fromFile($this->file);
    }

    public function testAMissingFileIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of drawn grids cannot be read at');

        GridReferenceSet::fromFile($this->file);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function committedReferences(): iterable
    {
        $corpus = __DIR__ . '/../../Corpus';

        yield 'library' => [$corpus . '/grids.tsv', $corpus . '/manifest.tsv', 160];
        yield 'general' => [$corpus . '/general/grids.tsv', $corpus . '/general/manifest.tsv', 230];
    }

    #[DataProvider('committedReferences')]
    public function testACommittedReferenceLoadsAndBelongsToItsManifest(string $file, string $manifestFile, int $leastGrids): void
    {
        $references = GridReferenceSet::fromFile($file);
        $manifest = Manifest::fromFile($manifestFile);

        self::assertGreaterThanOrEqual($leastGrids, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testTheReferenceOfBsDocsLoads(): void
    {
        self::assertGreaterThanOrEqual(140, count(GridReferenceSet::fromFile(__DIR__ . '/../../Corpus/grids-bsdocs.tsv')));
    }
}
