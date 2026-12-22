<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LossReferenceSet;
use PdfReader\Corpus\Manifest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LossReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-losses-' . bin2hex(random_bytes(6)) . '.tsv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testParsesAPageThatMustBeReadAndAPageWithLabels(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t30\tsideways-page\t0\t0\ta table set sideways\n"
            . "\n"
            . "doc-b\t3\tdiagram\t27\t2\tlabels of a diagram\n");

        $references = LossReferenceSet::fromFile($this->file);

        self::assertCount(2, $references);
        self::assertSame(['doc-a', 30, 'sideways-page', 0, 0, 'a table set sideways'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->case,
            $references[0]->wordsOut, $references[0]->wordsLost, $references[0]->note,
        ]);
        self::assertSame([27, 2], [$references[1]->wordsOut, $references[1]->wordsLost]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t3\tdiagram\t27\t0\n", 'needs 6 fields'];
        yield 'a tab in the note' => ["doc\t3\tdiagram\t27\t0\tnote\tmore\n", 'needs 6 fields'];
        yield 'no document id' => ["do c\t3\tdiagram\t27\t0\tnote\n", 'is no document id'];
        yield 'page zero' => ["doc\t0\tdiagram\t27\t0\tnote\n", 'the page must be a whole number above 0'];
        yield 'a page of letters' => ["doc\tx\tdiagram\t27\t0\tnote\n", 'the page must be a whole number above 0'];
        yield 'a page with a letter behind its number' => ["doc\t3a\tdiagram\t27\t0\tnote\n", 'the page must be a whole number above 0'];
        yield 'unknown case' => ["doc\t3\tpicture\t27\t0\tnote\n", '"picture" is no case'];
        yield 'words out no number' => ["doc\t3\tdiagram\tmany\t0\tnote\n", 'the words out must be a whole number'];
        yield 'words out with a unit' => ["doc\t3\tdiagram\t27x\t0\tnote\n", 'the words out must be a whole number'];
        yield 'words lost negative' => ["doc\t3\tdiagram\t27\t-1\tnote\n", 'the words lost must be a whole number'];
        yield 'a page twice' => ["doc\t3\tdiagram\t27\t0\tnote\ndoc\t3\tform\t0\t0\tnote\n", 'page 3 of "doc" stands twice'];
    }

    #[DataProvider('malformedLines')]
    public function testAMalformedLineIsRefusedWithItsNumber(string $content, string $message): void
    {
        file_put_contents($this->file, $content);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        LossReferenceSet::fromFile($this->file);
    }

    public function testAByteOrderMarkAndWindowsLineEndsAreNoPartOfTheContent(): void
    {
        file_put_contents($this->file, "\xEF\xBB\xBFdoc-a\t3\tform\t0\t0\tfirst\r\n\r\ndoc-b\t4\tform\t0\t0\tsecond\r\n");

        $references = LossReferenceSet::fromFile($this->file);

        self::assertSame(['doc-a', 'doc-b'], array_column($references, 'documentId'));
        self::assertSame(['first', 'second'], array_column($references, 'note'));
    }

    public function testTheNumberOfALineCountsCommentsAndEmptyLines(): void
    {
        file_put_contents($this->file, "# header\n\ndoc\t0\tform\t0\t0\tnote\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Line 3 of the reference of losses');

        LossReferenceSet::fromFile($this->file);
    }

    public function testAMissingFileIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of losses cannot be read at');

        LossReferenceSet::fromFile($this->file);
    }

    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function committedReferences(): iterable
    {
        $corpus = __DIR__ . '/../../Corpus';

        yield 'library' => [$corpus . '/losses.tsv', $corpus . '/manifest.tsv', 12];
        yield 'general' => [$corpus . '/general/losses.tsv', $corpus . '/general/manifest.tsv', 25];
    }

    #[DataProvider('committedReferences')]
    public function testACommittedReferenceLoadsAndBelongsToItsManifest(string $file, string $manifestFile, int $leastPages): void
    {
        $references = LossReferenceSet::fromFile($file);
        $manifest = Manifest::fromFile($manifestFile);

        self::assertGreaterThanOrEqual($leastPages, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testTheReferenceOfBsDocsLoads(): void
    {
        self::assertGreaterThanOrEqual(8, count(LossReferenceSet::fromFile(__DIR__ . '/../../Corpus/losses-bsdocs.tsv')));
    }
}
