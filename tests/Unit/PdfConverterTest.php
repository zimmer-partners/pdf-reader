<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\PdfConverter;
use PdfReader\Poppler\ProcessRunner;
use PdfReader\Poppler\TimeBudget;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\ReaderSettings;
use PdfReader\Completeness\ScanPages;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PdfReader\Structure\PlainTextOfScanPages;
use PdfReader\Structure\ScanPageReading;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Tests\Support\FakePdfTextExtractor;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class PdfConverterTest extends TestCase
{
    private const PLAIN_TEXT = "Ein Titel\n\nDies ist ein Absatz mit genug Text, damit er als Dokument gilt.\n";

    private const FIRST_PAGE_TEXT = "Der erste Absatz steht auf der ersten Seite und hat einen Satz,\nder über zwei Zeilen geht und hier mit einem Punkt endet.\n";

    private const SCAN_PAGE_TEXT = "Die zweite Seite ist ein Scan, ihr Text steht nur in der\nunsichtbaren Schicht der Texterkennung.\n";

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
        self::assertNotContains('Ein Titel', self::textsOf($document->blocks), 'the document is built from the layout, not the plain text');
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
        self::assertSame([], $this->problems);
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
        self::assertSame(['The scan pages could not be found, they stay empty: RuntimeException: odd'], $this->problems);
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
        self::assertSame(['The plain text of the scan pages could not be put in, they stay empty: RuntimeException: odd'], $this->problems);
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

    /**
     * @param (\Closure(): void)|null $onIncompleteReading
     */
    private function convert(FakePdfTextExtractor $extractor, ?Profile $profile = null, ?\Closure $onIncompleteReading = null, ?ScanPageReading $scanPageReading = null): Document
    {
        $budget = TimeBudget::startingNow(45, fn(): float => $this->now);
        $converter = new PdfConverter($profile ?? Profile::standard(), $extractor, $this->settings(), $scanPageReading);

        return $converter->convert('pdf bytes', 2, $budget, $onIncompleteReading);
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
