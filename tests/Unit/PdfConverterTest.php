<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\VectorRegion;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\PdfConverter;
use PdfReader\Poppler\ProcessRunner;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Completeness\ScanPages;
use PdfReader\Report\FallbackCause;
use PdfReader\Report\ReadingCheck;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;
use PdfReader\Report\UncheckedCause;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PdfReader\Structure\PlainTextOfScanPages;
use PdfReader\Structure\ScanPageReading;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Tests\Support\FakePdfTextExtractor;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PdfConverterTest extends TestCase
{
    private const PLAIN_TEXT = "Ein Titel\n\nDies ist ein Absatz mit genug Text, damit er als Dokument gilt.\n";

    private const FIRST_PAGE_TEXT = "Der erste Absatz steht auf der ersten Seite und hat einen Satz,\nder über zwei Zeilen geht und hier mit einem Punkt endet.\n";

    private const SCAN_PAGE_TEXT = "Die zweite Seite ist ein Scan, ihr Text steht nur in der\nunsichtbaren Schicht der Texterkennung.\n";

    private const SCAN_WITHOUT_ITS_LAST_PAGE = 'Vector graphics partly detected: 1 of 2 pages not scanned within the time budget; no table is read from a drawn grid';

    /** @var list<string> */
    private array $problems = [];

    /** @var list<ReadingReport> */
    private array $reports = [];

    private float $now = 0.0;

    public function testStructuresTheLayoutWithTheStagesOfTheProfileAndTakesItsTitle(): void
    {
        $layout = $this->motionLayout();
        $expected = DocumentStructurer::forProfile(Profile::standard())->structure($layout);
        $extractor = new FakePdfTextExtractor(layout: $layout);

        $document = $this->convert($extractor);

        self::assertSame($expected->toArray(), $document->toArray());
        self::assertNotNull($document->title);
        self::assertSame(['extractLayout', 'extractImages', 'extractText', 'extractVectorRegions'], $extractor->calls);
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
        self::assertSame(['The layout holds too little text, the document was read from the plain text.'], $this->problems);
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
        self::assertNotContains('Ein Titel', self::textsOf($document->blocks), 'the document is built from the layout, not the plain text');
        self::assertNotContains('The layout holds too little text, the document was read from the plain text.', $this->problems);
    }

    public function testFallsBackWhenTheLayoutHoldsTooLittleTextApartFromSpaces(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['a b c d e f g h i j k l m'], 140.0))]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $layout);

        $document = $this->convert($extractor);

        self::assertContains('extractText', $extractor->calls, 'spaces do not count as text, so the plain text is used');
        self::assertSame('Ein Titel', $document->blocks[0]->text);
        self::assertSame(['The layout holds too little text, the document was read from the plain text.'], $this->problems);
    }

    public function testFallsBackWhenTheLayoutHasNoText(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: new PdfLayout([]));

        $document = $this->convert($extractor);

        self::assertNotSame([], $document->blocks);
        self::assertSame(['extractLayout', 'extractImages', 'extractText'], $extractor->calls);
        self::assertSame(['The layout holds too little text, the document was read from the plain text.'], $this->problems);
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

    /**
     * @return iterable<string, array{array<string, \Throwable>, bool}> the failures of the extractor, and whether the layout
     *                                                                  step uses up the budget
     */
    public static function provideWaysToEndWithoutAListOfImages(): iterable
    {
        yield 'pdfimages fails' => [['extractImages' => new TextExtractionFailedException('pdfimages failed')], false];
        yield 'an extractor throws something else' => [['extractImages' => new \RuntimeException('odd')], false];
        yield 'no time is left' => [[], true];
    }

    /**
     * @param array<string, \Throwable> $failures
     */
    #[DataProvider('provideWaysToEndWithoutAListOfImages')]
    public function testAPlacedImageGivesNoFigureHintWhenTheImageListCannotBeRead(array $failures, bool $layoutUsesUpTheBudget): void
    {
        $graphic = new VectorRegion(0, 409.0, 100.0, 700.0, 500.0, 20, 1263.0);
        $logoOnTheGraphic = new PlacedImage(0, 300, 240, 200.0, 100.0, 400.0, 400.0, 892.5, 1263.0);
        $extractorFor = fn(PlacedImage ...$placedImages): FakePdfTextExtractor => new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            vectorRegionScan: VectorRegionScan::complete([$graphic], 2, array_values($placedImages)),
            failures: $failures,
            afterCall: function () use ($layoutUsesUpTheBudget): void {
                $this->now = $layoutUsesUpTheBudget ? 46.0 : 0.0;
            },
        );

        $withoutPlaces = $this->convert($extractorFor());
        $this->now = 0.0;
        $withPlaces = $this->convert($extractorFor($logoOnTheGraphic));

        self::assertStringContainsString('Images could not be listed, no figure hints', $this->problems[0]);
        self::assertContains(BlockKind::GraphicHint, array_column($withPlaces->blocks, 'kind'), 'the graphic keeps its own hint');
        self::assertEquals($withoutPlaces, $withPlaces);
    }

    public function testAPlacedImageGivesAFigureHintWhenTheImageListIsReadAndEmpty(): void
    {
        $photograph = new PlacedImage(0, 300, 240, 200.0, 100.0, 400.0, 400.0, 892.5, 1263.0);
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            images: [],
            vectorRegionScan: VectorRegionScan::complete([], 2, [$photograph]),
        );

        self::assertContains(BlockKind::FigureHint, array_column($this->convert($extractor)->blocks, 'kind'));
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

        self::assertSame([self::SCAN_WITHOUT_ITS_LAST_PAGE], $this->problems);
    }

    public function testHandsThePlacedImagesOfAnIncompleteScanToTheStages(): void
    {
        $image = new PlacedImage(0, 941, 189, 200.0, 100.0, 390.0, 780.0, 893.0, 1263.0);
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            vectorRegionScan: new VectorRegionScan([], 2, 1, placedImages: [$image]),
        );

        self::assertSame([[$image]], $this->placedImagesSeenByAStage($extractor));
        self::assertSame([self::SCAN_WITHOUT_ITS_LAST_PAGE], $this->problems);
    }

    public function testTheStagesSeeNoPlacedImagesWhenTheVectorScanThrows(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            failures: ['extractVectorRegions' => new \RuntimeException('svg broke')],
        );

        self::assertSame([[]], $this->placedImagesSeenByAStage($extractor));
        self::assertSame(['Vector graphics could not be detected: RuntimeException: svg broke'], $this->problems);
    }

    public function testReportsThatTheDrawnRulesCouldNotBeRead(): void
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: new PdfLayout($layout->pages, $layout->outline, ruledLinesShortfall: RulesShortfall::ofThisReading('page 2: pdftocairo failed')));

        $this->convert($extractor);

        self::assertSame(['The drawn rules could not be read, tables are not cut at them: page 2: pdftocairo failed'], $this->problems);
    }

    public function testReportsThePagesWithoutWordBoxesInOneSentence(): void
    {
        $timedOut = WordBoxShortfall::ofThisReading('pdftotext timed out after 60 seconds');

        $this->convert(new FakePdfTextExtractor(layout: self::withWordBoxShortfalls($this->motionLayout(), [1 => $timedOut, 3 => $timedOut, 4 => $timedOut, 5 => $timedOut])));

        self::assertSame(['The word boxes are missing and the place of rotated text is not known on pages 2 and 4 to 6 (pdftotext timed out after 60 seconds)'], $this->problems);
    }

    public function testNamesThePagesWithoutWordBoxesPerReason(): void
    {
        $tooLong = WordBoxShortfall::onEveryReading('pdftotext wrote too much');
        $timedOut = WordBoxShortfall::ofThisReading('pdftotext timed out after 60 seconds');

        $this->convert(new FakePdfTextExtractor(layout: self::withWordBoxShortfalls($this->motionLayout(), [0 => $tooLong, 1 => $timedOut, 2 => $timedOut, 7 => $tooLong])));

        self::assertSame(['The word boxes are missing and the place of rotated text is not known on pages 1 and 8 (pdftotext wrote too much); pages 2 and 3 (pdftotext timed out after 60 seconds)'], $this->problems);
    }

    public function testReportsNothingWhenNoWordBoxesAreMissing(): void
    {
        $this->convert(new FakePdfTextExtractor(layout: self::withWordBoxShortfalls($this->motionLayout(), [])));

        self::assertSame([], $this->problems);
    }

    public function testReportsWordBoxesMissingOnEveryReadingAndKeepsTheDocument(): void
    {
        $layout = self::withWordBoxShortfalls($this->motionLayout(), [0 => WordBoxShortfall::onEveryReading('pdftotext wrote too much')]);
        $incompleteReadings = 0;

        $this->convert(new FakePdfTextExtractor(layout: $layout), onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertSame(['The word boxes are missing and the place of rotated text is not known on page 1 (pdftotext wrote too much)'], $this->problems);
        self::assertSame(0, $incompleteReadings, 'another reading gets no word boxes either');
    }

    public function testLeavesTheScanPagesOutOfTheMissingWordBoxes(): void
    {
        $layout = self::withWordBoxShortfalls(self::layoutWithAnEmptySecondPage(), [
            0 => WordBoxShortfall::ofThisReading('pdftotext failed'),
            1 => WordBoxShortfall::ofThisReading('pdftotext failed'),
        ]);
        $incompleteReadings = 0;

        $this->convert(
            new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: $layout),
            onIncompleteReading: static function () use (&$incompleteReadings): void {
                ++$incompleteReadings;
            },
        );

        self::assertSame([
            'The word boxes are missing and the place of rotated text is not known on page 1 (pdftotext failed)',
            'Page 2 had no text layer the layout could read; it got the plain text.',
        ], $this->problems, 'the text of the scan page comes from pdftotext anyway');
        self::assertSame(1, $incompleteReadings);
    }

    public function testReportsAndCountsMissingWordBoxesAlsoWhenTheDocumentTakesThePlainPath(): void
    {
        $thinLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('Annexe 1', 100.0)])]);
        $layout = self::withWordBoxShortfalls($thinLayout, [0 => WordBoxShortfall::ofThisReading('pdftotext failed')]);
        $incompleteReadings = 0;

        $this->convert(
            new FakePdfTextExtractor(rawText: "Annexe 1\nDieser Text hat genug Buchstaben.\n", layout: $layout),
            onIncompleteReading: static function () use (&$incompleteReadings): void {
                ++$incompleteReadings;
            },
        );

        self::assertSame(ReadingPath::PlainText, $this->onlyReport()->path);
        self::assertSame('The word boxes are missing and the place of rotated text is not known on page 1 (pdftotext failed)', $this->problems[0]);
        self::assertSame(1, $incompleteReadings);
    }

    public function testReportsThePagesThatCouldNotBeTurnedAndKeepsTheDocument(): void
    {
        $layout = self::withPagesNotTurned($this->motionLayout(), [0 => 'unexpected TypeError']);
        $incompleteReadings = 0;

        $document = $this->convert(new FakePdfTextExtractor(layout: $layout), onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertEquals($this->convert(new FakePdfTextExtractor(layout: $this->motionLayout())), $document);
        self::assertSame(['The text is set sideways and could not be turned, so it is missing on page 1 (unexpected TypeError)'], $this->problems);
        self::assertSame(0, $incompleteReadings, 'the fault is the same on every reading');
    }

    public function testReportsNothingWhenEveryPageCouldBeTurned(): void
    {
        $this->convert(new FakePdfTextExtractor(layout: self::withPagesNotTurned($this->motionLayout(), [])));

        self::assertSame([], $this->problems);
    }

    public function testLeavesTheScanPagesOutOfThePagesThatCouldNotBeTurned(): void
    {
        $layout = self::withPagesNotTurned(self::layoutWithAnEmptySecondPage(), [0 => 'unexpected TypeError', 1 => 'unexpected TypeError']);

        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: $layout));

        self::assertSame([
            'The text is set sideways and could not be turned, so it is missing on page 1 (unexpected TypeError)',
            'Page 2 had no text layer the layout could read; it got the plain text.',
        ], $this->problems, 'the text of the scan page comes from pdftotext anyway');
    }

    public function testSaysNothingOfPagesNotTurnedWhenAllOfThemAreScanPages(): void
    {
        $layout = self::withPagesNotTurned(self::layoutWithAnEmptySecondPage(), [1 => 'unexpected TypeError']);

        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: $layout));

        self::assertSame(['Page 2 had no text layer the layout could read; it got the plain text.'], $this->problems);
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

        self::assertSame(['extractLayout', 'extractVectorRegions'], $extractor->calls, 'neither the plain text nor the images are started');
        self::assertCount(2, $this->problems);
        self::assertStringContainsString('Images could not be listed', $this->problems[0]);
        self::assertStringContainsString('The plain text could not be read', $this->problems[1]);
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

    public function testGivesAScanPageThePlainTextOfItsPage(): void
    {
        $layout = self::layoutWithAnEmptySecondPage();
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: $layout);

        $document = $this->convert($extractor);

        $layoutBlocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;
        self::assertSame(
            [...self::textsOf($layoutBlocks), 'Die zweite Seite ist ein Scan, ihr Text steht nur in der unsichtbaren Schicht der Texterkennung.'],
            self::textsOf($document->blocks),
        );
        self::assertSame(2, $document->blocks[array_key_last($document->blocks)]->pdfPage);
        self::assertSame(['extractLayout', 'extractImages', 'extractText', 'extractVectorRegions'], $extractor->calls);
        self::assertSame(['Page 2 had no text layer the layout could read; it got the plain text.'], $this->problems);
    }

    public function testAddsNothingWhenThePlainTextHoldsNoMoreThanTheLayout(): void
    {
        $layout = self::layoutWithAnEmptySecondPage();
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f", layout: $layout);

        $document = $this->convert($extractor);

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
    }

    public function testTheConventionsOfTheProfileReachTheScanPages(): void
    {
        $text = self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT . "\nPage 2 of 2\n";
        $english = Profile::standard(new Conventions(pageWord: 'Page', pageOfWords: ['of']));

        $document = $this->convert(new FakePdfTextExtractor(rawText: $text, layout: self::layoutWithAnEmptySecondPage()), $english);

        self::assertStringNotContainsString('Page 2 of 2', implode(' ', self::textsOf($document->blocks)));
    }

    public function testTakesThePlainPathAsAWholeWhenOnlyStampsStandBesideTheScans(): void
    {
        $stamp = static fn(): LayoutPage => LayoutBuilder::page([LayoutBuilder::line('Annexe 1', 100.0)]);
        $plainText = implode("\f", [
            "Annexe 1\nDer Gemeinderat hat an seiner Sitzung die folgenden Geschäfte behandelt und beschlossen.\n",
            "Annexe 1\nDie Rechnung des vergangenen Jahres wurde ohne Gegenstimme genehmigt und verdankt.\n",
            "Annexe 1\nDie nächste Sitzung findet nach den Sommerferien im Saal des Gemeindehauses statt.\n",
        ]);
        $extractor = new FakePdfTextExtractor(rawText: $plainText, layout: LayoutBuilder::layout([$stamp(), $stamp(), $stamp()]));

        $document = $this->convert($extractor);

        self::assertStringContainsString('Gemeindehauses', implode(' ', self::textsOf($document->blocks)));
        self::assertSame([null], array_values(array_unique(array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $document->blocks))));
        self::assertSame(['extractLayout', 'extractImages', 'extractText'], $extractor->calls, 'the text is extracted once, and a layout of scans is not searched for graphics');
    }

    public function testBuildsTheLayoutDocumentAndReportsWhenThePlainTextBesideItFails(): void
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: $layout, failures: ['extractText' => new TextExtractionFailedException('pdftotext failed')]);

        $document = $this->convert($extractor);

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertSame(['The plain text could not be read, pages whose text layer the layout missed stay empty: pdftotext failed'], $this->problems);
    }

    public function testExtractsThePlainTextOnceOnThePlainPath(): void
    {
        $scanLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('1', 100.0)])]);
        $extractor = new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $scanLayout);

        $document = $this->convert($extractor);

        self::assertSame('Ein Titel', $document->blocks[0]->text);
        self::assertSame(1, count(array_keys($extractor->calls, 'extractText', true)));
    }

    public function testDoesNotKeepTheDocumentWhenThePlainTextBesideTheLayoutFails(): void
    {
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout(), failures: ['extractText' => new TextExtractionFailedException('pdftotext failed')]);
        $incompleteReadings = 0;

        $this->convert($extractor, onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertSame(1, $incompleteReadings, 'another run may read the plain text and the scan pages');
    }

    public function testKeepsTheDocumentWhenThePlainTextBesideTheLayoutIsTooLongOnEveryReading(): void
    {
        $tooMuch = new TextExtractionFailedException('pdftotext wrote more than 1 bytes', ProcessRunner::TOO_MUCH_OUTPUT_CODE);
        $extractor = new FakePdfTextExtractor(layout: $this->motionLayout(), failures: ['extractText' => $tooMuch]);
        $incompleteReadings = 0;

        $this->convert($extractor, onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertSame(0, $incompleteReadings, 'the output limit is hit on every reading');
        self::assertCount(1, $this->problems);
    }

    public function testDoesNotKeepTheDocumentWhenNoTimeIsLeftForThePlainTextBesideTheLayout(): void
    {
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            afterCall: function (string $method): void {
                if ($method === 'extractImages') {
                    $this->now = 46.0;
                }
            },
        );
        $incompleteReadings = 0;

        $this->convert($extractor, onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertNotContains('extractText', $extractor->calls);
        self::assertSame(1, $incompleteReadings);
    }

    public function testKeepsTheDocumentWhenThePlainTextBesideTheLayoutIsRead(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: self::layoutWithAnEmptySecondPage());
        $incompleteReadings = 0;

        $this->convert($extractor, onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertSame(0, $incompleteReadings);
    }

    public function testBuildsTheLayoutDocumentWhenThePlainTextBesideItThrowsSomethingUnexpected(): void
    {
        $layout = $this->motionLayout();
        $extractor = new FakePdfTextExtractor(layout: $layout, failures: ['extractText' => new \RuntimeException('odd')]);
        $incompleteReadings = 0;

        $document = $this->convert($extractor, onIncompleteReading: static function () use (&$incompleteReadings): void {
            ++$incompleteReadings;
        });

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertSame(['The plain text could not be read, pages whose text layer the layout missed stay empty: RuntimeException: odd'], $this->problems);
        self::assertSame(1, $incompleteReadings);
    }

    public function testTakesTheStampOffAScanPageAndGivesItThePlainTextOnce(): void
    {
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page(LayoutBuilder::bodyLines([
                'Der erste Absatz steht auf der ersten Seite und hat einen Satz,',
                'der über zwei Zeilen geht und hier mit einem Punkt endet.',
            ])),
            LayoutBuilder::page([LayoutBuilder::line('Annexe 1', 100.0)]),
        ]);
        $scanText = "Annexe 1\n\nDer Gemeinderat hat an seiner Sitzung die folgenden Geschäfte behandelt und einstimmig beschlossen.\n";
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . $scanText, layout: $layout);

        $document = $this->convert($extractor);

        $texts = self::textsOf($document->blocks);
        $scanBlocks = array_values(array_filter($document->blocks, static fn(TextBlock $block): bool => str_contains($block->text, 'Gemeinderat')));
        self::assertCount(1, $scanBlocks, 'the paragraph of the scan page stands once');
        self::assertSame(2, $scanBlocks[0]->pdfPage);
        self::assertSame(1, substr_count(implode("\n", $texts), 'Annexe 1'), 'the stamp of the layout is gone, only the plain text names it');
    }

    public function testKeepsTheLayoutDocumentAndReportsWhenFindingTheScanPagesThrows(): void
    {
        $layout = self::layoutWithAnEmptySecondPage();
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: $layout);
        $incompleteReadings = 0;

        $document = $this->convert(
            $extractor,
            onIncompleteReading: static function () use (&$incompleteReadings): void {
                ++$incompleteReadings;
            },
            scanPageReading: self::scanPageReadingThatThrowsIn('withoutTheScanPages'),
        );

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray(), 'the scan page stays empty');
        self::assertSame([
            'The scan pages could not be found, they stay empty: RuntimeException: odd',
            '16 words of the plain text are missing from the document (16 without a known reason), most on page 2.',
        ], $this->problems, 'the words of the scan page are missing');
        self::assertSame(0, $incompleteReadings, 'a fault of the own code is the same on every reading, so the document is kept');
    }

    public function testKeepsTheLayoutDocumentAndReportsWhenPuttingInTheScanPagesThrows(): void
    {
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page(LayoutBuilder::bodyLines([
                'Der erste Absatz steht auf der ersten Seite und hat einen Satz,',
                'der über zwei Zeilen geht und hier mit einem Punkt endet.',
            ])),
            LayoutBuilder::page([LayoutBuilder::line('Annexe 1', 100.0)]),
        ]);
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . "Annexe 1\n\n" . self::SCAN_PAGE_TEXT, layout: $layout);
        $incompleteReadings = 0;

        $document = $this->convert(
            $extractor,
            onIncompleteReading: static function () use (&$incompleteReadings): void {
                ++$incompleteReadings;
            },
            scanPageReading: self::scanPageReadingThatThrowsIn('withTheScanPages'),
        );

        self::assertSame(
            DocumentStructurer::forProfile(Profile::standard())->structure($layout->withoutTheContentOfPages([2]))->toArray(),
            $document->toArray(),
            'the document of the emptied layout: the scan page stays empty, its stamp is gone',
        );
        self::assertStringNotContainsString('Annexe 1', implode(' ', self::textsOf($document->blocks)));
        self::assertSame([
            'The plain text of the scan pages could not be put in, they stay empty: RuntimeException: odd',
            '18 words of the plain text are missing from the document (18 without a known reason), most on page 2.',
        ], $this->problems, 'the words of the scan page and its stamp are missing');
        self::assertSame(0, $incompleteReadings, 'a fault of the own code is the same on every reading, so the document is kept');
    }

    public function testFailsWhenThePlainTextFailsBesideAThinLayoutAndAgainOnThePlainPath(): void
    {
        $scanLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('1', 100.0)])]);
        $extractor = new FakePdfTextExtractor(layout: $scanLayout, failures: ['extractText' => new TextExtractionFailedException('pdftotext failed')]);

        try {
            $this->convert($extractor);
            self::fail('Without a layout worth keeping and without plain text there is no document.');
        } catch (TextExtractionFailedException $error) {
            self::assertSame('pdftotext failed', $error->getMessage());
            self::assertSame(2, count(array_keys($extractor->calls, 'extractText', true)));
        }
    }

    /**
     * @param array<int, WordBoxShortfall> $shortfalls by page index
     */
    private static function withWordBoxShortfalls(PdfLayout $layout, array $shortfalls): PdfLayout
    {
        return new PdfLayout($layout->pages, $layout->outline, wordBoxShortfalls: $shortfalls);
    }

    /**
     * @param array<int, string> $reasons by page index
     */
    private static function withPagesNotTurned(PdfLayout $layout, array $reasons): PdfLayout
    {
        return new PdfLayout($layout->pages, $layout->outline, pagesNotTurned: $reasons);
    }

    private static function layoutWithAnEmptySecondPage(): PdfLayout
    {
        return LayoutBuilder::layout([
            LayoutBuilder::page(LayoutBuilder::bodyLines([
                'Der erste Absatz steht auf der ersten Seite und hat einen Satz,',
                'der über zwei Zeilen geht und hier mit einem Punkt endet.',
            ])),
            LayoutBuilder::page([]),
        ]);
    }

    /**
     * @param list<TextBlock> $blocks
     *
     * @return list<string>
     */
    private static function textsOf(array $blocks): array
    {
        return array_map(static fn(TextBlock $block): string => $block->text, $blocks);
    }

    /**
     * The scan page reading of the standard profile, except that the given step throws.
     */
    private static function scanPageReadingThatThrowsIn(string $failingStep): ScanPageReading
    {
        return new readonly class ($failingStep, PlainTextOfScanPages::forConventions(new Conventions())) implements ScanPageReading {
            public function __construct(private string $failingStep, private ScanPageReading $reading) {}

            public function withoutTheScanPages(PdfLayout $layout, string $plainText): array
            {
                if ($this->failingStep === 'withoutTheScanPages') {
                    throw new \RuntimeException('odd');
                }

                return $this->reading->withoutTheScanPages($layout, $plainText);
            }

            public function withTheScanPages(DocumentWithRemovedTexts $document, ScanPages $scanPages): DocumentWithRemovedTexts
            {
                if ($this->failingStep === 'withTheScanPages') {
                    throw new \RuntimeException('odd');
                }

                return $this->reading->withTheScanPages($document, $scanPages);
            }
        };
    }

    public function testReportsALayoutDocumentWithTheCheckOfItsWords(): void
    {
        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: self::layoutWithAnEmptySecondPage()));

        $report = $this->onlyReport();
        self::assertSame(ReadingPath::Layout, $report->path);
        self::assertNull($report->fallbackCause);
        self::assertSame([], $report->plainTextPages);
        self::assertSame(2, $report->pageCount);
        self::assertNull($report->uncheckedCause);
        self::assertSame(23, $report->wordCheck?->words);
        self::assertSame(0, $report->wordCheck->lost());
    }

    public function testReadsAPlainTextWithAnInvalidByteOnThePlainPath(): void
    {
        $extractor = new FakePdfTextExtractor(
            rawText: "Ein Titel\n\nDies ist ein Absatz \xFF mit genug Text, damit er als Dokument gilt.\n",
            failures: ['extractLayout' => new TextExtractionFailedException('pdftohtml failed')],
        );

        $document = $this->convert($extractor);

        self::assertSame(['Ein Titel', 'Dies ist ein Absatz ? mit genug Text, damit er als Dokument gilt.'], self::textsOf($document->blocks));
        self::assertSame(ReadingPath::PlainText, $this->onlyReport()->path);
    }

    public function testGivesAScanPageThePlainTextEvenWhenThePlainTextHasAnInvalidByte(): void
    {
        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT . "\xFF", layout: self::layoutWithAnEmptySecondPage()));

        $report = $this->onlyReport();
        self::assertSame(ReadingPath::Layout, $report->path);
        self::assertSame([2], $report->plainTextPages);
        self::assertNull($report->uncheckedCause);
        self::assertSame(0, $report->wordCheck?->lost());
    }

    public function testReportsTheScanPagesAsReadFromThePlainTextWithoutALoss(): void
    {
        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: self::layoutWithAnEmptySecondPage()));

        $report = $this->onlyReport();
        self::assertSame([2], $report->plainTextPages);
        self::assertSame([ReadingPath::Layout, ReadingPath::PlainText], [$report->pathOfPage(1), $report->pathOfPage(2)]);
        self::assertSame(0, $report->wordCheck?->lost());
    }

    public function testReportsAThinLayoutAsReadFromThePlainText(): void
    {
        $scanLayout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('1', 100.0)])]);

        $this->convert(new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $scanLayout));

        $report = $this->onlyReport();
        self::assertSame(ReadingPath::PlainText, $report->path);
        self::assertSame(FallbackCause::TooLittleTextInTheLayout, $report->fallbackCause);
        self::assertSame([1, 2], $report->plainTextPages);
        self::assertSame(0, $report->wordCheck?->lost());
    }

    public function testReportsALayoutThatCannotBeRead(): void
    {
        $this->convert(new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, failures: ['extractLayout' => new TextExtractionFailedException('pdftohtml failed')]));

        self::assertSame(FallbackCause::LayoutNotRead, $this->onlyReport()->fallbackCause);
        self::assertSame(['The layout could not be read, using the plain text: pdftohtml failed'], $this->problems, 'no second sentence');
    }

    public function testReportsAStructurerThatThrows(): void
    {
        $failingStage = new class implements StructureStage {
            public function apply(StructureDraft $draft): StructureDraft
            {
                throw new \LogicException('stage broke');
            }
        };

        $this->convert(new FakePdfTextExtractor(rawText: self::PLAIN_TEXT, layout: $this->motionLayout()), new Profile('failing', '1', [$failingStage]));

        self::assertSame(FallbackCause::StructuringFailed, $this->onlyReport()->fallbackCause);
    }

    public function testReportsThePlainTextThatCouldNotBeReadBesideTheLayoutWithoutASecondSentence(): void
    {
        $this->convert(new FakePdfTextExtractor(layout: $this->motionLayout(), failures: ['extractText' => new TextExtractionFailedException('pdftotext failed')]));

        self::assertSame(UncheckedCause::PlainTextNotRead, $this->onlyReport()->uncheckedCause);
        self::assertCount(1, $this->problems);
    }

    public function testReportsNoTimeLeftForTheCheck(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $this->motionLayout(), afterCall: function (string $method): void {
            if ($method === 'extractVectorRegions') {
                $this->now = 45.0;
            }
        });

        $this->convert($extractor);

        self::assertSame(UncheckedCause::NoTimeLeft, $this->onlyReport()->uncheckedCause);
    }

    public function testReportsAFailedCheckAndKeepsTheDocument(): void
    {
        $layout = $this->motionLayout();
        $failingCheck = new ReadingCheck(accountOfTheWords: static fn(): never => throw new \RuntimeException('odd'));

        $document = $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $layout), readingCheck: $failingCheck);

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertSame(UncheckedCause::CheckFailed, $this->onlyReport()->uncheckedCause);
        self::assertSame(['The words could not be checked: RuntimeException: odd'], $this->problems);
    }

    public function testSkipsTheCheckWhenTooLittleMemoryIsLeftAndKeepsTheDocument(): void
    {
        $layout = $this->motionLayout();
        $check = new ReadingCheck(memoryLimitInBytes: static fn(): int => 1024 * 1024, memoryInUseInBytes: static fn(): int => 1024 * 1024);

        $document = $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $layout), readingCheck: $check);

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertSame(UncheckedCause::NotEnoughMemory, $this->onlyReport()->uncheckedCause);
        self::assertSame(['The words were not checked: too little memory left (needs about 5 MB).'], $this->problems);
    }

    public function testAFaultOfTheMemoryGuardIsAFailedCheckAndKeepsTheDocument(): void
    {
        $layout = $this->motionLayout();
        $check = new ReadingCheck(memoryInUseInBytes: static fn(): never => throw new \RuntimeException('no memory figure'));

        $document = $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $layout), readingCheck: $check);

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertSame(UncheckedCause::CheckFailed, $this->onlyReport()->uncheckedCause);
        self::assertSame(['The words could not be checked: RuntimeException: no memory figure'], $this->problems);
    }

    public function testAReportThatCannotBeBuiltIsAFailedCheckWithoutItsFaultyPages(): void
    {
        $extractor = new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . "\f" . self::SCAN_PAGE_TEXT, layout: self::layoutWithAnEmptySecondPage());
        $converter = new PdfConverter(Profile::standard(), $extractor, $this->settings());

        $document = $converter->convert('pdf bytes', 1, TimeBudget::startingNow(45, fn(): float => $this->now));

        self::assertNotSame([], $document->blocks);
        $report = $this->onlyReport();
        self::assertSame(UncheckedCause::CheckFailed, $report->uncheckedCause);
        self::assertSame([], $report->plainTextPages, 'scan page 2 lies beyond the one page of the PDF');
        self::assertCount(1, $this->problems);
        self::assertStringStartsWith('The words could not be checked: InvalidArgumentException: ', $this->problems[0]);
    }

    public function testAReadingReporterThatThrowsCostsNotTheDocument(): void
    {
        $layout = $this->motionLayout();
        $settings = new ReaderSettings(
            problemReporter: function (string $message): void {
                $this->problems[] = $message;
            },
            readingReporter: static fn(ReadingReport $report): never => throw new \LogicException('reporter broke'),
        );
        $converter = new PdfConverter(Profile::standard(), new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $layout), $settings);

        $document = $converter->convert('pdf bytes', 2, TimeBudget::startingNow(45));

        self::assertSame(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->toArray(), $document->toArray());
        self::assertContains('The reading reporter failed: LogicException: reporter broke', $this->problems);
    }

    public function testAProblemReporterThatThrowsStillEndsTheConversion(): void
    {
        $settings = new ReaderSettings(
            problemReporter: static fn(string $message): never => throw new \LogicException('problem reporter broke'),
        );
        $converter = new PdfConverter(Profile::standard(), new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . 'Ein Wort mehr', layout: self::layoutWithAnEmptySecondPage()), $settings);

        $this->expectExceptionMessage('problem reporter broke');

        $converter->convert('pdf bytes', 2, TimeBudget::startingNow(45));
    }

    public function testReportsTheLostWordsToTheProblemReporter(): void
    {
        $this->convert(new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT . 'Ein Wort mehr', layout: self::layoutWithAnEmptySecondPage()));

        self::assertSame(['3 words of the plain text are missing from the document (3 without a known reason), most on page 1.'], $this->problems);
        self::assertSame(['Ein', 'Wort', 'mehr'], $this->onlyReport()->wordCheck?->pagesWithLoss[0]->examples, 'ties in byte order');
    }

    public function testChecksNothingWithoutAReporter(): void
    {
        $intlQuestions = 0;
        $check = new ReadingCheck(isIntlLoaded: static function () use (&$intlQuestions): bool {
            ++$intlQuestions;

            return true;
        });
        $converter = new PdfConverter(Profile::standard(), new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $this->motionLayout()), new ReaderSettings(), null, $check);

        $converter->convert('pdf bytes', 2, TimeBudget::startingNow(45, fn(): float => $this->now));

        self::assertSame(0, $intlQuestions);
    }

    public function testChecksForTheProblemReporterAlone(): void
    {
        $intlQuestions = 0;
        $check = new ReadingCheck(isIntlLoaded: static function () use (&$intlQuestions): bool {
            ++$intlQuestions;

            return false;
        });
        $settings = new ReaderSettings(problemReporter: static fn(string $message): null => null);
        $converter = new PdfConverter(Profile::standard(), new FakePdfTextExtractor(rawText: self::FIRST_PAGE_TEXT, layout: $this->motionLayout()), $settings, null, $check);

        $converter->convert('pdf bytes', 2, TimeBudget::startingNow(45, fn(): float => $this->now));

        self::assertSame(1, $intlQuestions);
    }

    public function testUsesNoGridWhenNotEveryPageWasTried(): void
    {
        $grids = [self::drawnGridOnPage(0)];
        $scanOf = static fn(int $scannedPageCount): VectorRegionScan => new VectorRegionScan([], 2, $scannedPageCount, drawnGrids: $grids);

        self::assertSame([[]], $this->drawnGridsSeenByAStage(new FakePdfTextExtractor(layout: $this->motionLayout(), vectorRegionScan: $scanOf(1))));
        self::assertSame([$grids], $this->drawnGridsSeenByAStage(new FakePdfTextExtractor(layout: $this->motionLayout(), vectorRegionScan: $scanOf(2))));
    }

    public function testAPageThatFailedHasNoGridAndTheOthersKeepTheirs(): void
    {
        $grids = [self::drawnGridOnPage(0)];
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            vectorRegionScan: new VectorRegionScan([], 2, 2, failedPages: [2], firstFailure: 'too large', drawnGrids: $grids),
        );

        self::assertSame([$grids], $this->drawnGridsSeenByAStage($extractor));
        self::assertSame(['Vector graphics partly detected: page 2 failed (too large)'], $this->problems);
    }

    /**
     * @param array<string, \Throwable> $failures
     */
    #[DataProvider('provideWaysToEndWithoutAListOfImages')]
    public function testUsesTheGridsAlsoWhenTheImageListCannotBeRead(array $failures, bool $layoutUsesUpTheBudget): void
    {
        $grids = [self::drawnGridOnPage(0)];
        $extractor = new FakePdfTextExtractor(
            layout: $this->motionLayout(),
            vectorRegionScan: VectorRegionScan::complete([], 2, drawnGrids: $grids),
            failures: $failures,
            afterCall: function () use ($layoutUsesUpTheBudget): void {
                $this->now = $layoutUsesUpTheBudget ? 46.0 : 0.0;
            },
        );

        self::assertSame([$grids], $this->drawnGridsSeenByAStage($extractor));
        self::assertStringContainsString('Images could not be listed', $this->problems[0]);
    }

    private static function drawnGridOnPage(int $pageIndex): DrawnGrid
    {
        return new DrawnGrid($pageIndex, [100.0, 400.0], [200.0, 300.0], [new DrawnGridCell(0, 0, 1, 1, true)], false, false, 892.5, 1263.0);
    }

    /**
     * @return list<list<DrawnGrid>> the drawn grids of the draft, one entry for each call of the stage
     */
    private function drawnGridsSeenByAStage(FakePdfTextExtractor $extractor): array
    {
        $recordingStage = new class implements StructureStage {
            /** @var list<list<DrawnGrid>> */
            public array $drawnGridsOfTheCalls = [];

            public function apply(StructureDraft $draft): StructureDraft
            {
                $this->drawnGridsOfTheCalls[] = $draft->drawnGrids;

                return $draft;
            }
        };

        $this->convert($extractor, new Profile('recording', '1', [$recordingStage, ...Profile::standard()->stages]));

        return $recordingStage->drawnGridsOfTheCalls;
    }

    /**
     * @return list<list<PlacedImage>> the placed images of the draft, one entry for each call of the stage
     */
    private function placedImagesSeenByAStage(FakePdfTextExtractor $extractor): array
    {
        $recordingStage = new class implements StructureStage {
            /** @var list<list<PlacedImage>> */
            public array $placedImagesOfTheCalls = [];

            public function apply(StructureDraft $draft): StructureDraft
            {
                $this->placedImagesOfTheCalls[] = $draft->placedImages;

                return $draft;
            }
        };

        $this->convert($extractor, new Profile('recording', '1', [$recordingStage, ...Profile::standard()->stages]));

        return $recordingStage->placedImagesOfTheCalls;
    }

    private function onlyReport(): ReadingReport
    {
        self::assertCount(1, $this->reports);

        return $this->reports[0];
    }

    /**
     * @param (\Closure(): void)|null $onIncompleteReading
     */
    private function convert(
        FakePdfTextExtractor $extractor,
        ?Profile $profile = null,
        ?\Closure $onIncompleteReading = null,
        ?ScanPageReading $scanPageReading = null,
        ?ReadingCheck $readingCheck = null,
    ): Document {
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);
        $converter = new PdfConverter($profile ?? Profile::standard(), $extractor, $this->settings(), $scanPageReading, $readingCheck);

        return $converter->convert('pdf bytes', 2, $budget, $onIncompleteReading);
    }

    private function settings(): ReaderSettings
    {
        return new ReaderSettings(
            problemReporter: function (string $message): void {
                $this->problems[] = $message;
            },
            clock: fn(): float => $this->now,
            readingReporter: function (ReadingReport $report): void {
                $this->reports[] = $report;
            },
        );
    }

    private function motionLayout(): PdfLayout
    {
        $xml = file_get_contents(__DIR__ . '/../fixtures/layout/motion-23.5123.01.xml');
        self::assertNotFalse($xml);

        return (new PopplerXmlLayoutReader())->read($xml);
    }
}
