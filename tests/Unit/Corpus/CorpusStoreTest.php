<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\CorpusStore;
use PHPUnit\Framework\TestCase;

final class CorpusStoreTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-store-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testBuildsThePathsOfADocument(): void
    {
        $store = new CorpusStore($this->root);

        self::assertSame($this->root . '/pdf/26.5151.02.pdf', $store->pdfPath('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02', $store->recordingDirectory('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02/layout.xml', $store->layoutPath('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02/images.txt', $store->imagesPath('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02/meta.json', $store->metaPath('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02/text.txt', $store->textPath('26.5151.02'));
        self::assertSame($this->root . '/poppler/26.5151.02/page-3.svg', $store->svgPath('26.5151.02', 3));
        self::assertSame($this->root . '/poppler/26.5151.02/words-3.xhtml', $store->wordBoxesPath('26.5151.02', 3));
        self::assertSame($this->root . '/snapshots/2.6.2-abc1234', $store->snapshotDirectory('2.6.2-abc1234'));
    }

    public function testRefusesNamesThatCouldLeaveTheDirectory(): void
    {
        $store = new CorpusStore($this->root);

        foreach ([fn() => $store->pdfPath('../x'), fn() => $store->layoutPath('26.5151.02/../..'), fn() => $store->snapshotDirectory('../x'), fn() => $store->snapshotDirectory('')] as $call) {
            try {
                $call();
                self::fail('A bad name was accepted');
            } catch (\InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testListsTheRecordedDocumentsAndTheirDrawings(): void
    {
        $store = new CorpusStore($this->root);
        $store->makeDirectory($store->recordingDirectory('26.5151.02'));
        $store->makeDirectory($store->recordingDirectory('22.5123.03'));
        file_put_contents($store->layoutPath('26.5151.02'), '<pdf2xml/>');
        file_put_contents($store->svgPath('26.5151.02', 2), '<svg/>');
        file_put_contents($store->svgPath('26.5151.02', 10), '<svg/>');
        file_put_contents($store->metaPath('22.5123.03'), '{}');

        self::assertSame(['26.5151.02'], $store->recordedIds(), 'only documents with a layout count');
        self::assertSame([2 => $store->svgPath('26.5151.02', 2), 10 => $store->svgPath('26.5151.02', 10)], $store->svgPages('26.5151.02'));
    }

    public function testListsThePagesWithRecordedWordBoxesInPageOrder(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->wordBoxesPath('26.5151.02', 10), '<html/>');
        $store->writeFile($store->wordBoxesPath('26.5151.02', 2), '<html/>');
        $store->writeFile($store->svgPath('26.5151.02', 3), '<svg/>');

        self::assertSame([2 => $store->wordBoxesPath('26.5151.02', 2), 10 => $store->wordBoxesPath('26.5151.02', 10)], $store->wordBoxesPages('26.5151.02'));
    }

    public function testKnowsWhetherTheWordBoxesOfARecordingWereRecorded(): void
    {
        $store = new CorpusStore($this->root);
        $store->writeFile($store->metaPath('a'), (string) json_encode(['pages' => 2, 'wordBoxes' => true]));
        $store->writeFile($store->metaPath('b'), (string) json_encode(['pages' => 2]));

        self::assertTrue($store->hasRecordedWordBoxes('a'));
        self::assertFalse($store->hasRecordedWordBoxes('b'));
        self::assertFalse($store->hasRecordedWordBoxes('c'), 'no meta file');
    }

    public function testWritesAFileInOneStepAndMakesTheDirectory(): void
    {
        $store = new CorpusStore($this->root);
        $path = $this->root . '/poppler/26.5151.02/layout.xml';

        $store->writeFile($path, '<pdf2xml/>');

        self::assertSame('<pdf2xml/>', file_get_contents($path));
        self::assertSame([$path], glob($this->root . '/poppler/26.5151.02/*'), 'no temporary file is left');
    }

    public function testADocumentIsRecordedWithALayoutOrWhenSkippedAtAtLeastTheGivenPageLimit(): void
    {
        $store = new CorpusStore($this->root);
        $store->makeDirectory($store->recordingDirectory('26.5151.02'));
        $store->makeDirectory($store->recordingDirectory('22.5123.03'));
        $store->makeDirectory($store->recordingDirectory('23.5123.03'));
        file_put_contents($store->layoutPath('26.5151.02'), '<pdf2xml/>');
        file_put_contents($store->metaPath('22.5123.03'), json_encode(['skipped' => '70 pages, more than 60', 'maxPages' => 60]));
        file_put_contents($store->metaPath('23.5123.03'), json_encode(['pages' => 3]));

        self::assertTrue($store->isRecorded('26.5151.02', 60));
        self::assertTrue($store->isRecorded('22.5123.03', 60), 'skipped at the same limit: nothing to do');
        self::assertFalse($store->isRecorded('22.5123.03', 100), 'a higher limit tries it again');
        self::assertFalse($store->isRecorded('23.5123.03', 60), 'meta without a layout: the recording was interrupted');
        self::assertFalse($store->isRecorded('24.5311.02', 60));
    }

    public function testNamesTheFailureOfTheTextOfARecording(): void
    {
        $store = new CorpusStore($this->root);
        $store->makeDirectory($store->recordingDirectory('a'));
        $store->makeDirectory($store->recordingDirectory('b'));
        file_put_contents($store->metaPath('a'), json_encode(['pages' => 2, 'textFailed' => 'pdftotext broke']));
        file_put_contents($store->metaPath('b'), json_encode(['pages' => 2]));

        self::assertSame('pdftotext broke', $store->textFailureOf('a'));
        self::assertNull($store->textFailureOf('b'));
        self::assertNull($store->textFailureOf('c'), 'no meta file');
    }

    public function testTellsADocumentIdFromOtherText(): void
    {
        foreach (['26.5151.02', 'contract_1', 'a-b.c', str_repeat('a', 80)] as $id) {
            self::assertTrue(CorpusStore::isDocumentId($id), $id);
        }

        foreach (['a/b', '..', 'a..b', '.hidden', '', str_repeat('a', 81), '../../x', 'a b', "a\n", 'Contract', 'A1', 'contract_Å'] as $id) {
            self::assertFalse(CorpusStore::isDocumentId($id), $id);
        }
    }

    public function testListsTheRecordedIdsInNaturalOrderAndIgnoresFoldersThatAreNoIds(): void
    {
        $store = new CorpusStore($this->root);

        foreach (['doc10', 'doc2', '.hidden'] as $id) {
            mkdir($this->root . '/poppler/' . $id, 0700, true);
            file_put_contents($this->root . '/poppler/' . $id . '/layout.xml', '<pdf2xml/>');
        }

        self::assertSame(['doc2', 'doc10'], $store->recordedIds());
    }

    public function testListsTheSnapshots(): void
    {
        $store = new CorpusStore($this->root);
        $store->makeDirectory($store->snapshotDirectory('b-1'));
        $store->makeDirectory($store->snapshotDirectory('a-1'));

        self::assertSame(['a-1', 'b-1'], $store->snapshotNames());
        self::assertSame([], (new CorpusStore($this->root . '/none'))->snapshotNames());
    }
}
