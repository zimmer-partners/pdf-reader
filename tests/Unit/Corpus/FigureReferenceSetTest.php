<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FigureReferenceSet;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FigureReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-figures-' . bin2hex(random_bytes(6)) . '.tsv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testParsesAPageWithFiguresAndAPageWithout(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t3\tcollage\t1\t4\tfour photographs that touch\n"
            . "\n"
            . "doc-b\t12\tdecoration\t0\t0\ttwo signatures\n");

        $references = FigureReferenceSet::fromFile($this->file);

        self::assertCount(2, $references);
        self::assertSame(['doc-a', 3, 'collage', 1, 4, 'four photographs that touch'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->case,
            $references[0]->figures, $references[0]->pictures, $references[0]->note,
        ]);
        self::assertSame(['doc-b', 12, 0, 0], [
            $references[1]->documentId, $references[1]->pdfPage, $references[1]->figures, $references[1]->pictures,
        ]);
    }

    public function testKnowsTheCasesOfThePages(): void
    {
        self::assertSame(
            ['picture', 'pieces', 'collage', 'full-page', 'mixed', 'background', 'decoration', 'scan'],
            FigureReferenceSet::CASES,
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t3\tpicture\t1\tnote\n", 'needs 6 fields'];
        yield 'a tab in the note' => ["doc\t3\tpicture\t1\t1\tnote\tmore\n", 'needs 6 fields'];
        yield 'no document id' => ["do c\t3\tpicture\t1\t1\tnote\n", 'is no document id'];
        yield 'page zero' => ["doc\t0\tpicture\t1\t1\tnote\n", 'the page must be a whole number above 0'];
        yield 'a page with a letter behind its number' => ["doc\t3a\tpicture\t1\t1\tnote\n", 'the page must be a whole number above 0'];
        yield 'unknown case' => ["doc\t3\tdiagram\t1\t1\tnote\n", '"diagram" is no case'];
        yield 'figures no number' => ["doc\t3\tpicture\tone\t1\tnote\n", 'the figures must be a whole number'];
        yield 'pictures negative' => ["doc\t3\tpicture\t1\t-1\tnote\n", 'the pictures must be a whole number'];
        yield 'a page twice' => ["doc\t3\tpicture\t1\t1\tnote\ndoc\t3\tscan\t0\t0\tnote\n", 'page 3 of "doc" stands twice'];
    }

    #[DataProvider('malformedLines')]
    public function testAMalformedLineIsRefused(string $content, string $message): void
    {
        file_put_contents($this->file, $content);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        FigureReferenceSet::fromFile($this->file);
    }

    public function testAByteOrderMarkAndWindowsLineEndsAreNoPartOfTheContent(): void
    {
        file_put_contents($this->file, "\xEF\xBB\xBFdoc-a\t3\tscan\t0\t0\tfirst\r\n\r\ndoc-b\t4\tscan\t0\t0\tsecond\r\n");

        $references = FigureReferenceSet::fromFile($this->file);

        self::assertSame(['doc-a', 'doc-b'], array_column($references, 'documentId'));
        self::assertSame(['first', 'second'], array_column($references, 'note'));
    }

    public function testTheNumberOfALineCountsCommentsAndEmptyLines(): void
    {
        file_put_contents($this->file, "# header\n\ndoc\t0\tscan\t0\t0\tnote\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Line 3 of the reference of figures');

        FigureReferenceSet::fromFile($this->file);
    }

    public function testAMissingFileIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of figures cannot be read at');

        FigureReferenceSet::fromFile($this->file);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function committedReferences(): iterable
    {
        $corpus = __DIR__ . '/../../Corpus';

        yield 'library' => [$corpus . '/figures.tsv', $corpus . '/manifest.tsv', 50];
        yield 'general' => [$corpus . '/general/figures.tsv', $corpus . '/general/manifest.tsv', 100];
    }

    #[DataProvider('committedReferences')]
    public function testACommittedReferenceLoadsAndBelongsToItsManifest(string $file, string $manifestFile, int $leastPages): void
    {
        $references = FigureReferenceSet::fromFile($file);
        $manifest = Manifest::fromFile($manifestFile);

        self::assertGreaterThanOrEqual($leastPages, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testTheReferenceOfBsDocsLoads(): void
    {
        self::assertGreaterThanOrEqual(170, count(FigureReferenceSet::fromFile(__DIR__ . '/../../Corpus/figures-bsdocs.tsv')));
    }
}
