<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

/**
 * Runs bin/corpus-structure on a recorded layout (no poppler needed) with the source of this checkout.
 */
final class CorpusWorkerTest extends TestCase
{
    private const REPOSITORY = __DIR__ . '/../../..';
    private const FIXTURES = __DIR__ . '/../../fixtures';

    /** A scan whose text layer pdftohtml does not write: the layout holds one stamp. */
    private const STAMP_LAYOUT = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd">
        <pdf2xml producer="poppler" version="26.10.0">
        <page number="1" position="absolute" top="0" left="0" height="1262" width="893">
        	<fontspec id="0" size="17" family="ArialMT" color="#000000"/>
        <text top="83" left="106" width="80" height="15" font="0">Annexe 1</text>
        </page>
        </pdf2xml>
        XML;

    /** A page of text and a second page whose text layer pdftohtml does not write. */
    private const LAYOUT_WITH_AN_EMPTY_SECOND_PAGE = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd">
        <pdf2xml producer="poppler" version="26.10.0">
        <page number="1" position="absolute" top="0" left="0" height="1262" width="893">
        	<fontspec id="0" size="17" family="ArialMT" color="#000000"/>
        <text top="300" left="106" width="500" height="15" font="0">Der Grosse Rat des Kantons tagt heute im Rathaus.</text>
        </page>
        <page number="2" position="absolute" top="0" left="0" height="1262" width="893">
        </page>
        </pdf2xml>
        XML;

    /** A scanned page whose layout holds only a stamp of more than 20 characters: enough text, until the scan page is out. */
    private const LONG_STAMP_LAYOUT = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd">
        <pdf2xml producer="poppler" version="26.10.0">
        <page number="1" position="absolute" top="0" left="0" height="1262" width="893">
        	<fontspec id="0" size="17" family="ArialMT" color="#000000"/>
        <text top="83" left="106" width="400" height="15" font="0">Eingang Staatskanzlei 12.03.2025</text>
        </page>
        </pdf2xml>
        XML;

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-worker-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testWritesOneLinePerBlockForARecordedDocument(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertFileEquals(self::FIXTURES . '/corpus/worker-motion-23.5123.01.txt', $this->root . '/out/23.5123.01.txt');
        self::assertJson((string) file_get_contents($this->root . '/out/23.5123.01.tables.json'));
        $columns = json_decode((string) file_get_contents($this->root . '/out/23.5123.01.columns.json'), true);
        self::assertSame([1, 2], array_column($columns['pages'], 'page'));
    }

    public function testWritesTheDrawnGridsOfADocument(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('grid'), self::LAYOUT_WITH_AN_EMPTY_SECOND_PAGE);
        $store->writeFile($store->svgPath('grid', 1), (string) file_get_contents(self::FIXTURES . '/svg/ag-zofingen-er-page-15.svg'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $grids = json_decode((string) file_get_contents($this->root . '/out/grid.grids.json'), true);
        self::assertSame([[1, 28, 6]], array_map(static fn(array $grid): array => [$grid['page'], $grid['rows'], $grid['columns']], $grids));
    }

    public function testWritesThePageNumbersAndTheLinesLeft(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $pages = json_decode((string) file_get_contents($this->root . '/out/fkom.pages.json'), true);
        self::assertSame(range(1, 7), array_column($pages['pages'], 'page'));
        self::assertSame([[70], [71], [72], [1]], array_slice(array_column($pages['pages'], 'numbers'), 0, 4), 'the count restarts on the fourth page');
        self::assertSame([], $pages['pages'][0]['linesLeft'], 'the heading "Anhang II" stands inside the text frame, so it is no line of a zone');
        self::assertSame([], $pages['pages'][1]['linesLeft'], 'the page numbers are gone');
    }

    public function testRunsAGitStateWithoutPageNumberAnalysisWithItsOwnReading(): void
    {
        mkdir($this->root . '/old/src', 0700, true);

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg($this->root . '/old') . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' 2>&1', $output, $status);

        self::assertSame(0, $status, implode("\n", $output));
    }

    public function testReadsThePagesWithTheirRecordedWordBoxes(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $fixture = self::FIXTURES . '/word-boxes/de-skript-ulm-page-7';

        foreach (['without', 'with'] as $id) {
            $store->writeFile($store->layoutPath($id), (string) file_get_contents($fixture . '.xml'));
        }

        $store->writeFile($store->wordBoxesPath('with', 1), (string) file_get_contents($fixture . '.bbox.xhtml'));

        $messages = $this->runWorkerAndReadItsMessages($this->root . '/store', $this->root . '/out');

        self::assertSame("without: read without the word boxes of page 1 (no word boxes are recorded, see fetch)\n", $messages);
        // The stroke of the "not equal" sign, which poppler writes as "6", has no width: only the word boxes show it upright.
        self::assertStringNotContainsString('6=', str_replace(' ', '', (string) file_get_contents($this->root . '/out/without.txt')));
        self::assertStringContainsString('6=', str_replace(' ', '', (string) file_get_contents($this->root . '/out/with.txt')));
    }

    private function pageFixture(string $name): string
    {
        return (string) file_get_contents(self::FIXTURES . '/layout/pages/' . $name . '.xml');
    }

    public function testWritesAFailedLineForADocumentThatCannotBeStructured(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertStringStartsWith('FAILED: ', (string) file_get_contents($this->root . '/out/broken.txt'));
        self::assertFileDoesNotExist($this->root . '/out/broken.tables.json');
        self::assertFileDoesNotExist($this->root . '/out/broken.columns.json');
    }

    public function testWritesTheWordMeasureOfALayoutWithEveryStage(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));
        $store->writeFile($store->textPath('fkom'), $this->plainTextOfTheLayout($store->layoutPath('fkom')));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $words = $this->wordsOf('fkom');
        $steps = array_column($words['steps'], 'name');
        self::assertSame(['layout', true], [$words['path'], $words['stagesTraced']]);
        self::assertSame(['reading', 'PageNumberRemover'], array_slice($steps, 0, 2));
        self::assertSame('end', $steps[count($steps) - 1]);
        self::assertTrue($words['listed'], 'the state of this checkout lists the text it removes');
        self::assertGreaterThan(0, $words['onPurpose'], 'the page numbers are listed as removed rightly');
        self::assertGreaterThan(0, $words['steps'][1]['onPurpose'], 'PageNumberRemover lists the page numbers');
        self::assertSame($words['words'], $words['found'] + $words['joined'] + $words['split'] + $words['lost'] + $words['onPurpose'] + array_sum($words['lossWithReason']));
    }

    public function testMeasuresNoWordsWithoutTheRecordedText(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertFileExists($this->root . '/out/23.5123.01.txt');
        self::assertFileDoesNotExist($this->root . '/out/23.5123.01.words.json');
    }

    public function testMeasuresTheWordsOfThePlainTextPathWhenTheLayoutCannotBeStructured(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');
        $store->writeFile($store->textPath('broken'), "Der Grosse Rat des Kantons tagt heute.\fUnd morgen wieder im Rathaus.\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $words = $this->wordsOf('broken');
        self::assertSame(['plain', 12, 0], [$words['path'], $words['words'], $words['lost']]);
        self::assertSame(['end'], array_column($words['steps'], 'name'));
    }

    public function testMeasuresThePlainTextPathWhenTheReadLayoutHoldsTooLittleText(): void
    {
        // A scan whose text layer pdftohtml does not write: the layout holds one stamp, pdftotext the whole text.
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('scan'), self::STAMP_LAYOUT);
        $store->writeFile($store->textPath('scan'), "Annexe 1\nDer Grosse Rat des Kantons tagt heute im Rathaus.\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertSame("TITLE: (none)\n[PARAGRAPH] Annexe 1 Der Grosse Rat des Kantons tagt heute im Rathaus.\n", (string) file_get_contents($this->root . '/out/scan.txt'), 'the snapshot shows the reflowed plain text, as PdfConverter reads it');
        self::assertFileDoesNotExist($this->root . '/out/scan.tables.json', 'the plain path has no tables');
        self::assertFileExists($this->root . '/out/scan.columns.json', 'the measures of the layout stay');
        self::assertSame(['plain', 11, 0], [$this->wordsOf('scan')['path'], $this->wordsOf('scan')['words'], $this->wordsOf('scan')['lost']]);
    }

    public function testSkipsTheDrawingsOfALayoutWithTooLittleText(): void
    {
        // As PdfConverter: a layout with too little text gets no vector regions, so its drawings are never read. A damaged
        // drawing shows it: read, it would be reported as a drawing that could not be read.
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('scan'), self::STAMP_LAYOUT);
        $store->writeFile($store->textPath('scan'), "Annexe 1\nDer Grosse Rat des Kantons tagt heute im Rathaus.\f");
        $store->writeFile($store->svgPath('scan', 1), 'this is no drawing');

        $messages = $this->runWorkerAndReadItsMessages($this->root . '/store', $this->root . '/out');

        self::assertStringNotContainsString('the vector graphics could not be detected', $messages, 'the drawing was not read');
        self::assertStringNotContainsString('the layout could not be structured', $messages);
        self::assertSame('plain', $this->wordsOf('scan')['path']);
    }

    public function testSkipsTheDrawingsOfALayoutWithTooLittleTextWithoutItsScanPages(): void
    {
        // The layout holds a stamp of more than 20 characters, pdftotext the text of the page: a scan page, emptied first.
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('scan'), self::LONG_STAMP_LAYOUT);
        $store->writeFile($store->textPath('scan'), str_repeat("Der Grosse Rat des Kantons tagt heute im Rathaus.\n", 12) . "\f");
        $store->writeFile($store->svgPath('scan', 1), 'this is no drawing');

        $messages = $this->runWorkerAndReadItsMessages($this->root . '/store', $this->root . '/out');

        self::assertStringNotContainsString('the vector graphics could not be detected', $messages, 'the drawing was not read');
        self::assertStringNotContainsString('the layout could not be structured', $messages);
        self::assertSame('plain', $this->wordsOf('scan')['path']);
    }

    public function testKeepsTheGraphicsOfALayoutThatHoldsEnoughText(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('ratschlag'), (string) file_get_contents(self::FIXTURES . '/layout/ratschlag-25.0711.01-pages-11-12.xml'));
        $store->writeFile($store->svgPath('ratschlag', 1), (string) file_get_contents(self::FIXTURES . '/svg/ratschlag-25.0711.01-page-11.svg'));
        $store->writeFile($store->svgPath('ratschlag', 2), (string) file_get_contents(self::FIXTURES . '/svg/ratschlag-25.0711.01-page-12.svg'));
        $store->writeFile($store->textPath('ratschlag'), $this->plainTextOfTheLayout($store->layoutPath('ratschlag')));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertStringContainsString('[GRAPHIC-HINT p1 n1]', (string) file_get_contents($this->root . '/out/ratschlag.txt'), 'the organigram of page 11');
        self::assertSame('layout', $this->wordsOf('ratschlag')['path']);
    }

    public function testKeepsTheLayoutWithoutGraphicsWhenADrawingCannotBeRead(): void
    {
        // As PdfConverter: a drawing that cannot be read costs the graphic hints, never the layout.
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('ratschlag'), (string) file_get_contents(self::FIXTURES . '/layout/ratschlag-25.0711.01-pages-11-12.xml'));
        $store->writeFile($store->svgPath('ratschlag', 1), 'this is no drawing');
        $store->writeFile($store->svgPath('ratschlag', 2), (string) file_get_contents(self::FIXTURES . '/svg/ratschlag-25.0711.01-page-12.svg'));
        $store->writeFile($store->textPath('ratschlag'), $this->plainTextOfTheLayout($store->layoutPath('ratschlag')));

        $messages = $this->runWorkerAndReadItsMessages($this->root . '/store', $this->root . '/out');

        self::assertStringContainsString('ratschlag: the vector graphics could not be detected, no graphic hints: PdfReader\\Exception\\TextExtractionFailedException: The SVG of the page is damaged', $messages);
        self::assertStringNotContainsString('GRAPHIC-HINT', (string) file_get_contents($this->root . '/out/ratschlag.txt'));
        self::assertSame('layout', $this->wordsOf('ratschlag')['path']);
    }

    public function testWritesTheReflowedPlainTextWhenTheLayoutCannotBeStructured(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');
        $store->writeFile($store->textPath('broken'), "Der Grosse Rat des Kantons tagt heute im Rathaus.\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertSame("TITLE: (none)\n[PARAGRAPH] Der Grosse Rat des Kantons tagt heute im Rathaus.\n", (string) file_get_contents($this->root . '/out/broken.txt'));
        self::assertFileDoesNotExist($this->root . '/out/broken.tables.json');
    }

    public function testMeasuresTheLayoutPathWhenTheLayoutHoldsEnoughText(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $store->writeFile($store->textPath('23.5123.01'), $this->plainTextOfTheLayout($store->layoutPath('23.5123.01')));

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertSame('layout', $this->wordsOf('23.5123.01')['path']);
    }

    public function testReflowsThePlainTextWithTheConventionsOfTheProfile(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');
        $store->writeFile($store->textPath('broken'), "Der Grosse Rat des Kantons tagt heute.\nPage 2\f");

        $this->runWorker($this->root . '/store', $this->root . '/standard');
        $this->runWorker($this->root . '/store', $this->root . '/out', ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php', '--profile', 'FixtureProject\\EnglishPagesProfile']);

        $standard = json_decode((string) file_get_contents($this->root . '/standard/broken.words.json'), true);
        self::assertIsArray($standard);
        self::assertSame(['plain', 0], [$standard['path'], $standard['lost']], 'the German conventions keep "Page 2"');
        $english = $this->wordsOf('broken');
        self::assertSame(['plain', true, 0, 2], [$english['path'], $english['listed'], $english['lost'], $english['onPurpose']], 'the English page number is listed as removed rightly');
        self::assertSame(['name' => 'end', 'lost' => 0, 'surplus' => 0, 'onPurpose' => 2, 'withReason' => 0], $english['steps'][0]);
    }

    public function testMeasuresNoTextWhenThereIsTooLittle(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('scan'), 'this is no layout');
        $store->writeFile($store->textPath('scan'), "Seite 1\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        $words = $this->wordsOf('scan');
        self::assertSame(['no-text', 2, 2, []], [$words['path'], $words['words'], $words['lost'], $words['steps']]);
    }

    public function testWritesTheErrorOfAMeasureThatFailed(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $store->writeFile($store->textPath('23.5123.01'), "Motion betreffend\f");
        chmod($store->textPath('23.5123.01'), 0000);

        $this->runWorker($this->root . '/store', $this->root . '/out');

        chmod($store->textPath('23.5123.01'), 0600);
        self::assertSame(['path' => 'failed', 'error' => 'RuntimeException: The recorded text of pdftotext cannot be read.'], $this->wordsOf('23.5123.01'));
        self::assertStringStartsWith('TITLE: Motion betreffend', (string) file_get_contents($this->root . '/out/23.5123.01.txt'), 'the other files are written');
    }

    public function testAPlainTextWithAnInvalidByteIsReadOnThePlainPathAsInTheConverter(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');
        $store->writeFile($store->textPath('broken'), "Der Grosse Rat des Kantons \xFF tagt heute.\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertSame('plain', $this->wordsOf('broken')['path']);
        self::assertStringContainsString('Der Grosse Rat des Kantons ? tagt heute.', (string) file_get_contents($this->root . '/out/broken.txt'));
    }

    public function testWritesAFailedLineWhenTheLayoutAndThePlainTextHoldTooLittleText(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('stamp'), self::STAMP_LAYOUT);
        $store->writeFile($store->textPath('stamp'), "Annexe 1\f");

        $this->runWorker($this->root . '/store', $this->root . '/out');

        self::assertSame('no-text', $this->wordsOf('stamp')['path']);
        self::assertSame("FAILED: PdfReader\\Exception\\NoTextException: The PDF holds too little text, it is probably a scan.\n", (string) file_get_contents($this->root . '/out/stamp.txt'), 'PdfConverter refuses the document');
        self::assertFileDoesNotExist($this->root . '/out/stamp.tables.json');
    }

    public function testMarksAMeasureWhoseStagesCannotBeTraced(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));
        $store->writeFile($store->textPath('fkom'), $this->plainTextOfTheLayout($store->layoutPath('fkom')));

        $this->runWorker($this->root . '/store', $this->root . '/out', ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php', '--profile', 'FixtureProject\\UntraceableProfile']);

        $words = $this->wordsOf('fkom');
        self::assertSame(['layout', false], [$words['path'], $words['stagesTraced']]);
        self::assertSame(['reading', 'end'], array_column($words['steps'], 'name'));
        self::assertTrue($words['listed'], 'the reader lists its entries even when the stages are not traced');
    }

    public function testMeasuresTheWordsOfTheStructuredDocumentWhenThePageMeasureFails(): void
    {
        $state = $this->root . '/state';
        mkdir($state, 0700, true);
        exec('cp -R ' . escapeshellarg(self::REPOSITORY . '/src') . ' ' . escapeshellarg($state . '/src'));
        // A state whose page numbering fails when the page measure asks for it, and only then.
        $schemeFile = $state . '/src/Layout/PageNumberingScheme.php';
        file_put_contents($schemeFile, str_replace(
            "public function numbersOfPage(int \$pageIndex): PageNumbers\n    {\n",
            "public function numbersOfPage(int \$pageIndex): PageNumbers\n    {\n        if (in_array('measurePages', array_column(debug_backtrace(), 'function'), true)) {\n            throw new \\LogicException('The page measure fails.');\n        }\n\n",
            (string) file_get_contents($schemeFile),
        ));
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('fkom'), $this->pageFixture('bs-fkom-budget-2027-p70-p76'));
        $store->writeFile($store->textPath('fkom'), $this->plainTextOfTheLayout($store->layoutPath('fkom')));

        (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', $state, $this->root . '/store', $this->root . '/out'], '', 60, 100_000);

        self::assertStringContainsString('The page measure fails', (string) file_get_contents($schemeFile), 'the state is patched');
        self::assertFileDoesNotExist($this->root . '/out/fkom.pages.json');
        self::assertStringStartsNotWith('FAILED', (string) file_get_contents($this->root . '/out/fkom.txt'));
        self::assertSame(['layout', true], [$this->wordsOf('fkom')['path'], $this->wordsOf('fkom')['stagesTraced']]);
    }

    public function testNamesTheErrorOfTheLayoutWhenThePlainTextPathTakesOver(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('broken'), 'this is no layout');
        $store->writeFile($store->textPath('broken'), "Der Grosse Rat des Kantons tagt heute im Rathaus.\f");

        $messages = $this->runWorkerAndReadItsMessages($this->root . '/store', $this->root . '/out');

        self::assertStringContainsString('broken: the layout could not be structured, the plain text path takes over: PdfReader\\Exception\\TextExtractionFailedException', $messages);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function failingScanPageSteps(): iterable
    {
        yield 'finding the scan pages' => ['/src/Completeness/ScanPages.php', "public static function find(PdfLayout \$layout, string \$plainText): self\n    {\n", 'ScanPages fail.'];
        yield 'inserting their text' => ['/src/Structure/ScanPageInsertion.php', "public function insertInto(Document \$document, ScanPages \$scanPages): DocumentWithRemovedTexts\n    {\n", 'The insertion fails.'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('failingScanPageSteps')]
    public function testKeepsTheDocumentOfTheLayoutWhenItsScanPagesFail(string $file, string $opening, string $message): void
    {
        $state = $this->root . '/state';
        mkdir($state, 0700, true);
        exec('cp -R ' . escapeshellarg(self::REPOSITORY . '/src') . ' ' . escapeshellarg($state . '/src'));
        $source = (string) file_get_contents($state . $file);
        file_put_contents($state . $file, str_replace($opening, $opening . "        throw new \\LogicException('" . $message . "');\n", $source));
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('scan'), self::LAYOUT_WITH_AN_EMPTY_SECOND_PAGE);
        $store->writeFile($store->textPath('scan'), "Der Grosse Rat des Kantons tagt heute im Rathaus.\fDie zweite Seite ist ein Scan mit vielen Worten darauf.\f");

        $messages = (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', $state, $this->root . '/store', $this->root . '/out'], '', 60, 100_000);

        self::assertStringContainsString($message, (string) file_get_contents($state . $file), 'the state is patched');
        self::assertMatchesRegularExpression('/^scan: the .*scan pages could not be .*they stay empty: LogicException: ' . preg_quote($message, '/') . '$/D', rtrim($messages));
        self::assertSame("TITLE: (none)\n[PARAGRAPH] Der Grosse Rat des Kantons tagt heute im Rathaus.\n", (string) file_get_contents($this->root . '/out/scan.txt'), 'the layout document without the scan page, as PdfConverter delivers it');
        self::assertSame('layout', $this->wordsOf('scan')['path']);
    }

    /** @return array<string, mixed> */
    private function wordsOf(string $id): array
    {
        $words = json_decode((string) file_get_contents($this->root . '/out/' . $id . '.words.json'), true);
        self::assertIsArray($words);

        return $words;
    }

    /** The texts of the lines of a recorded layout, one page per form feed: a stand-in for the output of pdftotext. */
    private function plainTextOfTheLayout(string $layoutPath): string
    {
        $layout = (new \PdfReader\Layout\PopplerXmlLayoutReader())->read((string) file_get_contents($layoutPath));
        $text = '';

        foreach ($layout->pages as $page) {
            $text .= implode("\n", array_map(static fn($line): string => $line->text, $page->lines)) . "\f";
        }

        return $text;
    }

    public function testRefusesAWrongNumberOfArguments(): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' one 2>&1', $output, $status);

        self::assertSame(2, $status);
        self::assertStringContainsString('Usage', implode("\n", $output));

        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' a b c measured 2>&1', $fourArgumentOutput, $fourArgumentStatus);

        self::assertSame(2, $fourArgumentStatus, implode("\n", $fourArgumentOutput));
    }

    public function testStructuresWithTheProfileOfAProjectThatItsBootstrapFileMakesLoadable(): void
    {
        $store = new CorpusStore($this->root . '/store');
        $store->writeFile($store->layoutPath('23.5123.01'), (string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));

        $this->runWorker($this->root . '/store', $this->root . '/out', ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php', '--profile', 'FixtureProject\\NoTitleProfile']);
        $this->runWorker($this->root . '/store', $this->root . '/standard');

        $custom = (string) file_get_contents($this->root . '/out/23.5123.01.txt');
        $standard = (string) file_get_contents($this->root . '/standard/23.5123.01.txt');
        self::assertStringStartsWith('TITLE: Motion betreffend', $standard);
        self::assertStringStartsWith('TITLE: (none)', $custom);
        self::assertNotSame($standard, $custom);
    }

    /**
     * @param list<string> $options
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('badProfileOptions')]
    public function testRefusesAProfileThatCannotBeLoaded(array $options, string $message): void
    {
        exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(self::REPOSITORY . '/bin/corpus-structure') . ' ' . escapeshellarg(self::REPOSITORY) . ' ' . escapeshellarg($this->root . '/store') . ' ' . escapeshellarg($this->root . '/out') . ' ' . implode(' ', array_map('escapeshellarg', $options)) . ' 2>&1', $output, $status);

        self::assertSame(2, $status, implode("\n", $output));
        self::assertStringContainsString($message, implode("\n", $output));
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function badProfileOptions(): array
    {
        $bootstrap = ['--bootstrap', 'tests/fixtures/corpus-profile/bootstrap.php'];

        return [
            'unknown class' => [[...$bootstrap, '--profile', 'FixtureProject\\Missing'], 'has no static method profile()'],
            'class without bootstrap' => [['--profile', 'FixtureProject\\NoTitleProfile'], 'has no static method profile()'],
            'wrong return type' => [[...$bootstrap, '--profile', 'FixtureProject\\NotAProfile'], 'must return a PdfReader'],
            'missing bootstrap file' => [['--bootstrap', 'nothing.php'], 'is not part of this git state'],
            'unknown option' => [['--profil', 'X'], 'Usage'],
            'option without value' => [['--profile'], 'Usage'],
            'option twice' => [['--profile', 'A', '--profile', 'B'], 'Usage'],
        ];
    }

    /**
     * @param list<string> $options
     */
    private function runWorker(string $storeRoot, string $outputDirectory, array $options = []): void
    {
        (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', self::REPOSITORY, $storeRoot, $outputDirectory, ...$options], '', 60, 100_000);
    }

    /** Runs the worker with the source of this checkout and returns the messages it printed, the ones `run` shows. */
    private function runWorkerAndReadItsMessages(string $storeRoot, string $outputDirectory): string
    {
        return (new ProcessRunner())->run([PHP_BINARY, self::REPOSITORY . '/bin/corpus-structure', self::REPOSITORY, $storeRoot, $outputDirectory], '', 60, 100_000);
    }
}
