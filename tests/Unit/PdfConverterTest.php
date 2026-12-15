<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\PdfConverter;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Tests\Support\FakePdfTextExtractor;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class PdfConverterTest extends TestCase
{
    private const PLAIN_TEXT = "Ein Titel\n\nDies ist ein Absatz mit genug Text, damit er als Dokument gilt.\n";

    /** @var list<string> */
    private array $problems = [];

    private float $now = 0.0;

    public function testStructuresTheLayoutWithTheStagesOfTheProfileAndTakesItsTitle(): void
    {
        $layout = $this->motionLayout();
        $expected = DocumentStructurer::forProfile(Profile::standard())->structure($layout);
        $extractor = new FakePdfTextExtractor(layout: $layout);

        $document = $this->convert($extractor);

        self::assertSame($expected->toArray(), $document->toArray());
        self::assertNotNull($document->title);
        self::assertSame(['extractLayout', 'extractImages', 'extractVectorRegions'], $extractor->calls);
        self::assertSame([], $this->problems);
    }

    public function testPassesTheImagesToTheStructurerSoThatAFigureHintAppears(): void
    {
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout(), images: [new PdfImage(1, 600, 400, 150, 150, 65)]);

        $document = $this->convert($extractor);

        $kinds = array_map(static fn($block): BlockKind => $block->kind, $document->blocks);
        self::assertContains(BlockKind::FigureHint, $kinds);
    }

    public function testDoesNotSearchForVectorGraphicsInALayoutWithoutText(): void
    {
        $scanLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('1', 100.0)])]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $scanLayout);

        $this->convert($extractor);

        self::assertSame(['extractLayout', 'extractImages', 'extractText'], $extractor->calls);
    }

    public function testFallsBackToThePlainTextAndReportsAnUnreadableLayout(): void
    {
        $extractor = new FakePdfTextExtractor(
            rawText: self::PLAIN_TEXT,
            failures: ['extractLayout' => new TextExtractionFailedException('pdftohtml failed')],
        );

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['extractLayout', 'extractText'], $extractor->calls);
        self::assertSame(['The layout could not be read, using the plain text: pdftohtml failed'], $this->problems);
    }

    public function testTheConventionsOfTheProfileReachThePlainTextPath(): void
    {
        $text = self::PLAIN_TEXT . "Page 1 of 2\n";
        $failure = ['extractLayout' => new TextExtractionFailedException('pdftohtml failed')];
        $english = Profile::standard(new Conventions(pageWord: 'Page', pageOfWords: ['of']));

        $cleaned = $this->convert(new FakePdfTextExtractor(rawText: $text, failures: $failure), $english);
        $kept = $this->convert(new FakePdfTextExtractor(rawText: $text, failures: $failure));

        self::assertStringNotContainsString('Page 1 of 2', implode(' ', array_map(static fn($block): string => $block->text, $cleaned->blocks)));
        self::assertStringContainsString('Page 1 of 2', implode(' ', array_map(static fn($block): string => $block->text, $kept->blocks)));
    }

    public function testThePlainTextPathBuildsTheSpans(): void
    {
        $text = self::PLAIN_TEXT . "\nWeitere Angaben stehen auf https://www.bs.ch im Netz.\n";
        $failure = ['extractLayout' => new TextExtractionFailedException('pdftohtml failed')];

        $document = $this->convert(new FakePdfTextExtractor(rawText: $text, failures: $failure));

        $kinds = [];
        foreach ($document->blocks as $block) {
            foreach ($block->spans as $span) {
                $kinds[] = $span->kind;
            }
        }

        self::assertSame([InlineSpanKind::Url], $kinds);
    }

    public function testFallsBackToThePlainTextAndReportsAStructurerThatThrows(): void
    {
        $failingStage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                throw new \LogicException('stage broke');
            }
        };
        $profile = new Profile('failing', '1', [$failingStage]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $this->motionLayout());

        $document = $this->convert($extractor, $profile);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['Structuring failed, using the plain text: LogicException: stage broke'], $this->problems);
    }

    public function testFallsBackToThePlainTextWhenTheLayoutHoldsTooLittleText(): void
    {
        $scanLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('1', 100.0)])]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $scanLayout);

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame([], $this->problems);
    }

    public function testATableCountsAsTextOfTheLayout(): void
    {
        $rows = [];
        foreach ([['Auftragsvergabe', 'Oktober 2025'], ['Entwurfsplanung', 'Januar 2026'], ['Ausführungsplanung', 'Juni 2026']] as $index => [$phase, $start]) {
            $rows[] = LayoutBuilder::lineWithRuns([[$phase, 102.0, 250.0], [$start, 484.0, 570.0]], 200.0 + $index * LayoutBuilder::LINE_PITCH);
        }
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: LayoutBuilder::layout([LayoutBuilder::page($rows)]));

        $document = $this->convert($extractor);

        self::assertSame(BlockKind::Table, $document->blocks[0]->kind);
        self::assertNotContains('extractText', $extractor->calls, 'the document is built from the layout, not the plain text');
        self::assertSame([], $this->problems);
    }

    public function testFallsBackQuietlyWhenTheLayoutHoldsTooLittleTextApartFromSpaces(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['a b c d e f g h i j k l m'], 140.0))]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $layout);

        $document = $this->convert($extractor);

        self::assertContains('extractText', $extractor->calls, 'spaces do not count as text, so the plain text is used');
        self::assertSame('Ein Titel', $document->blocks[0]->text);
        self::assertSame([], $this->problems);
    }

    public function testFallsBackQuietlyWhenTheLayoutHasNoText(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: new PdfLayout([]));

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['extractLayout', 'extractImages', 'extractText'], $extractor->calls);
        self::assertSame([], $this->problems);
    }

    public function testRefusesAPlainTextWithTooLittleText(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: "1\n\f2\n", failures: ['extractLayout' => new TextExtractionFailedException('no layout')]);

        $this->expectException(NoTextException::class);

        $this->convert($extractor);
    }

    public function testLetsAFailingPlainTextExtractionPropagate(): void
    {
        $extractor = new FakePdfTextExtractor(failures: [
            'extractLayout' => new TextExtractionFailedException('no layout'),
            'extractText' => new TextExtractionFailedException('no text'),
        ]);

        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('no text');

        $this->convert($extractor);
    }

    public function testGoesOnWithoutFigureHintsWhenTheImageListFails(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            failures: ['extractImages' => new TextExtractionFailedException('pdfimages failed')],
        );

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['Images could not be listed, no figure hints: pdfimages failed'], $this->problems);
    }

    public function testGoesOnWithoutFigureHintsWhenTheImageListThrowsSomethingUnexpected(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            failures: ['extractImages' => new \RuntimeException('odd')],
        );

        $this->convert($extractor);

        self::assertSame(['Images could not be listed, no figure hints: RuntimeException: odd'], $this->problems);
    }

    public function testGoesOnWithoutGraphicHintsWhenTheVectorScanThrows(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            failures: ['extractVectorRegions' => new \RuntimeException('svg broke')],
        );

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['Vector graphics could not be detected: RuntimeException: svg broke'], $this->problems);
    }

    public function testReportsAnIncompleteVectorScanOnce(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            vectorRegionScan: new VectorRegionScan([], 2, 1),
        );

        $this->convert($extractor);

        self::assertSame(['Vector graphics partly detected: 1 of 2 pages not scanned within the time budget'], $this->problems);
    }

    public function testReportsThatTheDrawnRulesCouldNotBeRead(): void
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: new PdfLayout($layout->pages, $layout->outline, ruledLinesShortfall: RulesShortfall::ofThisReading('page 2: pdftocairo failed')));

        $this->convert($extractor);

        self::assertSame(['The drawn rules could not be read, tables are not cut at them: page 2: pdftocairo failed'], $this->problems);
    }

    public function testStartsNoStepWhenTheBudgetIsUsedUp(): void
    {
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout());
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);
        $this->now = 46.0;

        try {
            (new PdfConverter(Profile::standard(), $extractor, $this->settings()))->convert('pdf', 2, $budget);
            self::fail('A used-up budget must stop the conversion.');
        } catch (TextExtractionFailedException) {
            self::assertSame([], $extractor->calls);
        }
    }

    public function testStartsNoPlainTextStepWhenTheLayoutStepUsedUpTheBudget(): void
    {
        $extractor = new FakePdfTextExtractor(
            rawText: self::PLAIN_TEXT,
            failures: ['extractLayout' => new TextExtractionFailedException('no layout')],
            afterCall: function (): void {
                $this->now = 46.0;
            },
        );

        try {
            $this->convert($extractor);
            self::fail('A used-up budget must stop the conversion.');
        } catch (TextExtractionFailedException) {
            self::assertSame(['extractLayout'], $extractor->calls);
        }
    }

    public function testListsNoImagesWhenTheLayoutStepUsedUpTheBudget(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            afterCall: function (): void {
                $this->now = 46.0;
            },
        );

        $this->convert($extractor);

        self::assertSame(['extractLayout', 'extractVectorRegions'], $extractor->calls);
        self::assertStringContainsString('Images could not be listed', $this->problems[0]);
    }

    public function testGivesTheConversionBudgetToEveryPopplerStepOfTheLayoutPath(): void
    {
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout());
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);

        (new PdfConverter(Profile::standard(), $extractor, $this->settings()))->convert('pdf', 2, $budget);

        self::assertSame($budget, $extractor->budgetOfCall('extractLayout'));
        self::assertSame($budget, $extractor->budgetOfCall('extractImages'));
    }

    public function testGivesTheConversionBudgetToThePlainTextStep(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, failures: ['extractLayout' => new TextExtractionFailedException('no layout')]);
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);

        (new PdfConverter(Profile::standard(), $extractor, $this->settings()))->convert('pdf', 2, $budget);

        self::assertSame($budget, $extractor->budgetOfCall('extractLayout'));
        self::assertSame($budget, $extractor->budgetOfCall('extractText'));
    }

    public function testSearchesVectorGraphicsWithABudgetOfItsOwnOnTheClockOfTheSettings(): void
    {
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout());
        $this->now = 1000.0;
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);
        $settings = new ReaderSettings(vectorBudgetSeconds: 7, clock: fn(): float => $this->now);

        (new PdfConverter(Profile::standard(), $extractor, $settings))->convert('pdf', 2, $budget);
        $vectorBudget = $extractor->budgetOfCall('extractVectorRegions');
        $this->now = 1003.0;

        self::assertNotNull($vectorBudget);
        self::assertNotSame($budget, $vectorBudget);
        self::assertSame(4, $vectorBudget->remainingSeconds());
    }

    private function convert(FakePdfTextExtractor $extractor, ?Profile $profile = null): Document
    {
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);
        $converter = new PdfConverter($profile ?? Profile::standard(), $extractor, $this->settings());

        return $converter->convert('pdf bytes', 2, $budget);
    }

    private function settings(): ReaderSettings
    {
        return new ReaderSettings(
            problemReporter: function (string $message): void {
                $this->problems[] = $message;
            },
            clock: fn(): float => $this->now,
        );
    }

    private function motionLayout(): PdfLayout
    {
        $xml = file_get_contents(__DIR__ . '/../fixtures/layout/motion-23.5123.01.xml');
        self::assertNotFalse($xml);

        return (new PopplerXmlLayoutReader())->read($xml);
    }
}
