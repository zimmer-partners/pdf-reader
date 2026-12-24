<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Corpus\WordMeasure;
use PdfReader\Document\Document;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\RotatedLabelReader;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PHPUnit\Framework\TestCase;

final class WordMeasureTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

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

    private string $textPath;

    protected function setUp(): void
    {
        $this->textPath = sys_get_temp_dir() . '/pdfreader-word-measure-' . bin2hex(random_bytes(4)) . '.txt';
    }

    protected function tearDown(): void
    {
        if (is_file($this->textPath)) {
            unlink($this->textPath);
        }
    }

    public function testMeasuresTheLayoutPathAndGivesItsDocument(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $reading = $this->readingOf($layout);
        file_put_contents($this->textPath, $this->plainTextOf($layout));

        $measure = (new WordMeasure())->ofDocument($this->textPath, $layout, Profile::standard(), $reading);

        self::assertSame('layout', $this->wordsOf($measure)['path']);
        self::assertSame($reading['document'], $measure['document']);
    }

    public function testTakesThePlainPathWhenTheLayoutHoldsTooLittleText(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read(self::STAMP_LAYOUT);
        file_put_contents($this->textPath, "Annexe 1\nDer Grosse Rat des Kantons tagt heute im Rathaus.\f");

        $measure = (new WordMeasure())->ofDocument($this->textPath, $layout, Profile::standard(), $this->readingOf($layout));

        self::assertSame(['plain', 11, 0], [$this->wordsOf($measure)['path'], $this->wordsOf($measure)['words'], $this->wordsOf($measure)['lost']]);
        self::assertStringContainsString('Rathaus', $this->textOf($measure['document']), 'the document of the plain path');
    }

    public function testTakesThePlainPathWhenTheLayoutCouldNotBeStructured(): void
    {
        file_put_contents($this->textPath, "Der Grosse Rat des Kantons tagt heute.\fUnd morgen wieder im Rathaus.\f");

        $measure = (new WordMeasure())->ofDocument($this->textPath, null, Profile::standard(), null);

        self::assertSame(['plain', 12, 0], [$this->wordsOf($measure)['path'], $this->wordsOf($measure)['words'], $this->wordsOf($measure)['lost']]);
        self::assertStringContainsString('morgen', $this->textOf($measure['document']));
    }

    public function testHasNoDocumentWhenThereIsTooLittleText(): void
    {
        file_put_contents($this->textPath, "Seite 1\f");

        $measure = (new WordMeasure())->ofDocument($this->textPath, null, Profile::standard(), null);

        self::assertSame('no-text', $this->wordsOf($measure)['path']);
        self::assertNull($measure['document']);
    }

    public function testReadsAPlainTextWithAnInvalidByteOnThePlainPathAsPdfConverterDoes(): void
    {
        file_put_contents($this->textPath, "Der Grosse Rat des Kantons \xFF tagt heute im Rathaus.\f");

        $measure = (new WordMeasure())->ofDocument($this->textPath, null, Profile::standard(), null);

        self::assertSame('plain', $this->wordsOf($measure)['path']);
        self::assertNotNull($measure['document']);
    }

    public function testKeepsTheLayoutPathOfAGoodLayoutWhenThePlainTextHasAnInvalidByte(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $reading = $this->readingOf($layout);
        file_put_contents($this->textPath, $this->plainTextOf($layout) . "\xFF\f");

        $measure = (new WordMeasure())->ofDocument($this->textPath, $layout, Profile::standard(), $reading);

        self::assertSame('layout', $this->wordsOf($measure)['path']);
        self::assertSame($reading['document'], $measure['document']);
    }

    /**
     * The nine words of the hint beside the form are no words of the layout: the step of the reader brings them back.
     */
    public function testAReadRotatedLabelIsLostInTheReadingAndComesBackWithItsStage(): void
    {
        $layout = $this->layoutOfAPageWithARotatedLabel();
        $profile = Profile::standard();

        $words = $this->wordsOf((new WordMeasure())->ofDocument($this->textPath, $layout, $profile, $this->readingOf($layout, $profile)));
        $steps = array_column($words['steps'], null, 'name');

        self::assertTrue($words['stagesTraced']);
        self::assertSame(['name' => 'reading', 'lost' => 9, 'surplus' => 0, 'onPurpose' => 0, 'withReason' => 0], $steps['reading']);
        self::assertSame(['name' => 'RotatedLabelReader', 'lost' => 0, 'surplus' => 9, 'onPurpose' => 0, 'withReason' => 0], $steps['RotatedLabelReader']);
        self::assertSame(0, $words['lost']);
        self::assertArrayNotHasKey('rotated', $words['lossWithReason']);
    }

    public function testCountsTheRotatedLinesThatNoStageTookAsLostWithTheirReason(): void
    {
        $layout = $this->layoutOfAPageWithARotatedLabel();
        $profileWithoutTheReader = Profile::standard()->withoutStage(RotatedLabelReader::class);

        $words = $this->wordsOf((new WordMeasure())->ofDocument($this->textPath, $layout, $profileWithoutTheReader, $this->readingOf($layout, $profileWithoutTheReader)));
        $entries = [
            ['reason' => 'rotated', 'isLoss' => true, 'text' => 'Print or type.'],
            ['reason' => 'rotated', 'isLoss' => true, 'text' => 'See Specific Instructions on page 3.'],
        ];

        self::assertTrue($words['stagesTraced']);
        self::assertSame(['UnreadRotatedText', 'end'], array_slice(array_column($words['steps'], 'name'), -2));
        self::assertSame([0, 9], [$words['lost'], $words['lossWithReason']['rotated'] ?? 0]);
        self::assertSame($entries, array_values(array_filter($words['removedTextsByPage'][1], static fn(array $entry): bool => $entry['reason'] === 'rotated')));
    }

    public function testAStageThatFailsWhenRunFromOutsideCostsTheStepsOfTheStagesOnly(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $reading = $this->readingOf($layout);
        file_put_contents($this->textPath, $this->plainTextOf($layout));
        $failing = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                throw new \RuntimeException('The stage fails.');
            }
        };
        $profile = Profile::standard()->withStageInsertedAfter(ParagraphBuilder::class, $failing);

        $words = $this->wordsOf((new WordMeasure())->ofDocument($this->textPath, $layout, $profile, $reading));

        self::assertFalse($words['stagesTraced']);
        self::assertSame(['reading', 'end'], array_column($words['steps'], 'name'));
        self::assertSame($words['words'], $words['found'] + $words['joined'] + $words['split'] + $words['lost'] + $words['onPurpose'] + array_sum($words['lossWithReason']));
    }

    public function testAStageThatFailsWhenRunFromOutsideIsMeasuredAgainWithTwoStates(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        file_put_contents($this->textPath, $this->plainTextOf($layout));
        $failing = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                throw new \RuntimeException('The stage fails.');
            }
        };
        $calls = [];
        $recordingFormatter = static function (string $path, WordBag $source, iterable $states, array $records, bool $stagesTraced) use (&$calls): string {
            $names = [];

            foreach ($states as $state) {
                $names[] = $state['name'];
            }

            $calls[] = ['names' => $names, 'stagesTraced' => $stagesTraced];

            return 'words of call ' . count($calls);
        };

        $measure = (new WordMeasure($recordingFormatter))->ofDocument($this->textPath, $layout, Profile::standard()->withStageInsertedAfter(ParagraphBuilder::class, $failing), $this->readingOf($layout));

        self::assertCount(2, $calls);
        self::assertTrue($calls[0]['stagesTraced']);
        self::assertSame(['names' => ['reading', 'end'], 'stagesTraced' => false], $calls[1]);
        self::assertSame('words of call 2', $measure['words']);
    }

    public function testGivesTheDocumentOfThePlainPathItsLinkSpansAsPdfConverterDoes(): void
    {
        file_put_contents($this->textPath, "Alle Unterlagen stehen auf https://www.grosserrat.bs.ch bereit.\f");

        $document = (new WordMeasure())->ofDocument($this->textPath, null, Profile::standard(), null)['document'];

        self::assertInstanceOf(Document::class, $document);
        self::assertSame(['url'], array_map(static fn($span): string => $span->kind->value, $document->blocks[0]->spans));
    }

    public function testAMeasureThatFailsKeepsTheDocumentOfThePlainPath(): void
    {
        file_put_contents($this->textPath, "Der Grosse Rat des Kantons tagt heute im Rathaus.\f");
        $failingFormatter = static fn(): string => throw new \RuntimeException('The measure fails.');

        $measure = (new WordMeasure($failingFormatter))->ofDocument($this->textPath, null, Profile::standard(), null);

        self::assertSame(['path' => 'failed', 'error' => 'RuntimeException: The measure fails.'], $this->wordsOf($measure));
        self::assertStringContainsString('Rathaus', $this->textOf($measure['document']), 'the path is chosen before the words are measured');
    }

    public function testMeasuresNothingWithoutTheRecordedTextAndKeepsTheLayoutDocument(): void
    {
        $layout = (new PopplerXmlLayoutReader())->read((string) file_get_contents(self::FIXTURES . '/layout/motion-23.5123.01.xml'));
        $reading = $this->readingOf($layout);

        $measure = (new WordMeasure())->ofDocument($this->textPath, $layout, Profile::standard(), $reading);

        self::assertNull($measure['words']);
        self::assertSame($reading['document'], $measure['document']);
    }

    /** @return array{structured: Document, document: Document, removed: null} */
    private function readingOf(PdfLayout $layout, ?Profile $profile = null): array
    {
        $document = DocumentStructurer::forProfile($profile ?? Profile::standard())->structure($layout);

        return ['structured' => $document, 'document' => $document, 'removed' => null];
    }

    /**
     * The first page of w9, and its text written to the text file, the rotated lines first.
     */
    private function layoutOfAPageWithARotatedLabel(): PdfLayout
    {
        $page = self::FIXTURES . '/word-boxes/w9-page-1';
        $boxes = new WordBoxScan(new WordBoxReader()->readPages((string) file_get_contents($page . '.bbox.xhtml'), 0), []);
        $layout = new PopplerXmlLayoutReader()->read((string) file_get_contents($page . '.xml'), null, static fn(): WordBoxScan => $boxes);
        file_put_contents($this->textPath, implode("\n", RotatedWord::textsOfLines($layout->rotatedWords[0])) . "\n" . $this->plainTextOf($layout));

        return $layout;
    }

    private function plainTextOf(PdfLayout $layout): string
    {
        $text = '';

        foreach ($layout->pages as $page) {
            $text .= implode("\n", array_map(static fn($line): string => $line->text, $page->lines)) . "\f";
        }

        return $text;
    }

    /**
     * @param array{words: ?string, document: ?object, error: ?\Throwable} $measure
     *
     * @return array<string, mixed>
     */
    private function wordsOf(array $measure): array
    {
        $words = json_decode((string) $measure['words'], true);
        self::assertIsArray($words);

        return $words;
    }

    private function textOf(?object $document): string
    {
        self::assertInstanceOf(Document::class, $document);

        return implode(' ', array_map(static fn($block): string => $block->text, $document->blocks));
    }
}
