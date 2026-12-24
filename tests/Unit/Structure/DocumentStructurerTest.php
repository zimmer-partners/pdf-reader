<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\FrameEdge;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RunningRowMark;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFrames;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Profile\Conventions;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class DocumentStructurerTest extends TestCase
{
    public function testRunsTheStagesInOrderAndCollectsTheBlocks(): void
    {
        $log = new \ArrayObject();
        $structurer = new DocumentStructurer([
            $this->stage($log, 'first', static fn(StructureDraft $draft): StructureDraft => $draft),
            $this->stage($log, 'second', static fn(StructureDraft $draft): StructureDraft => $draft
                ->withItems([FlowItem::ofBlock(TextBlock::paragraph('Ein Absatz.'), 0)])
                ->withTitle('Ein Titel')),
        ]);

        $result = $structurer->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]));

        self::assertSame(['first', 'second'], $log->getArrayCopy());
        self::assertSame('Ein Titel', $result->title);
        self::assertEquals([TextBlock::paragraph('Ein Absatz.')->onPage(1, null)], $result->blocks);
    }

    public function testTheDraftHoldsOneItemPerLineWithItsPage(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([
            LayoutBuilder::page(LayoutBuilder::bodyLines(['a', 'b'])),
            LayoutBuilder::page(LayoutBuilder::bodyLines(['c']), 1000.0),
        ]));

        self::assertCount(3, $draft->items);
        self::assertSame(1, $draft->items[2]->pageIndex);
        self::assertSame(1000.0, $draft->items[2]->pageHeight);
        self::assertSame('c', $draft->items[2]->line?->text);
    }

    public function testTheDraftKeepsTheImagesOfTheLayoutThroughEveryChange(): void
    {
        $image = new PdfImage(17, 600, 400, 172, 173, 65);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['a']))])->withImages([$image]));

        self::assertSame([$image], $draft->images);
        self::assertSame([$image], $draft->withItems([])->images);
        self::assertSame([$image], $draft->withTitle('Titel')->images);
    }

    public function testTheDraftKeepsTheVectorRegionsOfTheLayoutThroughEveryChange(): void
    {
        $region = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['a']))])->withVectorRegions([$region]));

        self::assertSame([$region], $draft->vectorRegions);
        self::assertSame([$region], $draft->withItems([])->vectorRegions);
        self::assertSame([$region], $draft->withTitle('Titel')->vectorRegions);
    }

    public function testTheStandardChainDoesNotSplitAParagraphWithTheHintOfAGraphicWithoutText(): void
    {
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page([...LayoutBuilder::bodyLines(['Der Satz geht auf der nächsten Seite weiter und'], 900.0)]),
            LayoutBuilder::page([...LayoutBuilder::bodyLines(['endet hier mit einem Punkt.'], 140.0)]),
        ])->withVectorRegions([new VectorRegion(0, 1000.0, 100.0, 1200.0, 800.0, 20, LayoutBuilder::PAGE_HEIGHT)]);

        $blocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;

        self::assertSame([BlockKind::Paragraph, BlockKind::GraphicHint], array_map(static fn(TextBlock $block): BlockKind => $block->kind, $blocks));
        self::assertSame('Der Satz geht auf der nächsten Seite weiter und endet hier mit einem Punkt.', $blocks[0]->text);
    }

    public function testTheDraftKeepsTheGraphicsWithoutTextThroughEveryChange(): void
    {
        $region = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['a']))]))->withGraphicsWithoutText([$region]);

        self::assertSame([$region], $draft->withItems([])->graphicsWithoutText);
        self::assertSame([$region], $draft->withTitle('Titel')->graphicsWithoutText);
    }

    public function testTheStandardChainHintsAtTheFiguresAfterTheTextOfTheirPage(): void
    {
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page(LayoutBuilder::bodyLines(['Der Erdbebensimulator steht im Neubau des Museums.'])),
            LayoutBuilder::page(LayoutBuilder::bodyLines(['Die Ausstellung zeigt drei Bereiche.'])),
        ])->withImages([new PdfImage(1, 600, 400, 150, 150, 65), new PdfImage(1, 600, 300, 150, 150, 57)]);

        $blocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;

        self::assertSame([BlockKind::Paragraph, BlockKind::FigureHint, BlockKind::Paragraph], array_map(static fn(TextBlock $block): BlockKind => $block->kind, $blocks));
        self::assertSame(1, $blocks[1]->pdfPage);
        self::assertSame(2, $blocks[1]->count);
    }

    public function testTheResultHoldsPlainTextWithSpansInsteadOfMarkers(): void
    {
        $structurer = new DocumentStructurer([
            $this->stage(new \ArrayObject(), 'blocks', static fn(StructureDraft $draft): StructureDraft => $draft
                ->withItems([FlowItem::ofBlock(TextBlock::paragraph('Siehe www.bs.ch' . FootnoteMarker::encode(1) . ' weiter.'), 0)])),
        ]);

        $block = $structurer->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]))->blocks[0];

        self::assertSame('Siehe www.bs.ch weiter.', $block->text);
        self::assertSame(
            [InlineSpanKind::Url, InlineSpanKind::Footnote],
            array_map(static fn(InlineSpan $span): InlineSpanKind => $span->kind, $block->spans),
        );
    }

    public function testTheSpansUseTheReferencePatternOfTheProfile(): void
    {
        $conventions = new Conventions(referencePattern: '\d{2}\.\d{4}\.\d{2}', referenceUrlTemplate: '/read/{number}');
        $structurer = new DocumentStructurer(
            [$this->stage(new \ArrayObject(), 'blocks', static fn(StructureDraft $draft): StructureDraft => $draft
                ->withItems([FlowItem::ofBlock(TextBlock::paragraph('Der Antrag 23.5123.01 wird behandelt.'), 0)]))],
            new InlineSpanBuilder($conventions),
        );

        $block = $structurer->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]))->blocks[0];

        self::assertSame(InlineSpanKind::Reference, $block->spans[0]->kind);
        self::assertSame('/read/23.5123.01', $block->spans[0]->target);
    }

    public function testATableOfTheResultCarriesItsSemantics(): void
    {
        $table = TextBlock::table([
            new TableRow([new TableCell('Posten'), new TableCell('2025')], header: true),
            new TableRow([new TableCell('Ertrag'), new TableCell('1’200', CellAlignment::Right)]),
            new TableRow([new TableCell('Aufwand'), new TableCell('900', CellAlignment::Right)]),
        ]);
        $structurer = new DocumentStructurer(
            [$this->stage(new \ArrayObject(), 'blocks', static fn(StructureDraft $draft): StructureDraft => $draft->withItems([FlowItem::ofBlock($table, 0)]))],
        );

        $block = $structurer->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]))->blocks[0];

        self::assertSame(0, $block->rowHeaderColumn);
        self::assertSame([ColumnKind::Text, ColumnKind::Amount], $block->columnKinds);
        self::assertSame(1200, $block->rows[1]->cells[1]->value?->number);
    }

    public function testLinesLeftOverByTheStagesAreNotPartOfTheResult(): void
    {
        $result = (new DocumentStructurer([]))->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]));

        self::assertSame([], $result->blocks);
    }

    public function testStructuresWithTheEntriesOfTheLayoutFollowedByThoseOfTheStages(): void
    {
        $pageNumber = LayoutBuilder::line('2', 1201.0, left: 94.0, right: 110.0, height: 13.0);
        $marks = [[new RunningRowMark(1201.0, 1214.0, FrameEdge::Bottom, true)]];
        $entryOfTheReader = new RemovedText(1, 'Schatten', RemovalReason::DrawnTwice);
        $layout = new PdfLayout(
            [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Der Bericht steht auf dieser Seite.'], 300.0), $pageNumber])],
            textFrames: TextFrames::ofPages([null], [], $marks),
            removedTexts: [$entryOfTheReader],
        );
        $structurer = new DocumentStructurer([new PageNumberRemover()]);

        $result = $structurer->structureWithRemovedTexts($layout);

        self::assertEquals($structurer->structure($layout), $result->document);
        self::assertEquals([$entryOfTheReader, new RemovedText(1, '2', RemovalReason::PageNumber)], $result->removedTexts);
    }

    public function testListsTheRotatedLinesThatNoStageTookAfterTheEntriesOfTheStages(): void
    {
        $words = [
            new RotatedWord('Seitlicher', 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, 0, null),
            new RotatedWord('Vermerk', 40.0, 230.0, 52.0, 266.0, TextDirection::QuarterTurnLeft, 0, null),
        ];
        $layout = new PdfLayout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Der Bericht steht auf dieser Seite.']))], rotatedWords: [$words]);
        $entryOfAStage = new RemovedText(1, '2', RemovalReason::PageNumber);
        $stage = $this->stage(new \ArrayObject(), 'removes', static fn(StructureDraft $draft): StructureDraft => $draft->withAddedRemovedTexts([$entryOfAStage]));
        $entryOfTheLabel = new RemovedText(1, 'Seitlicher Vermerk', RemovalReason::Rotated);

        self::assertEquals([$entryOfTheLabel], new DocumentStructurer([])->structureWithRemovedTexts($layout)->removedTexts);
        self::assertEquals([$entryOfAStage, $entryOfTheLabel], new DocumentStructurer([$stage])->structureWithRemovedTexts($layout)->removedTexts);
    }

    /**
     * @param \Closure(StructureDraft): StructureDraft $change
     */
    private function stage(\ArrayObject $log, string $name, \Closure $change): StructureStage
    {
        return new class ($log, $name, $change) implements StructureStage {
            public function __construct(private readonly \ArrayObject $log, private readonly string $name, private readonly \Closure $change) {}

            public function apply(StructureDraft $draft): StructureDraft
            {
                $this->log->append($this->name);

                return ($this->change)($draft);
            }
        };
    }

    public function testEveryBlockKnowsTheTwoPagesItStartsOn(): void
    {
        $scheme = new PageNumberingScheme([], [new PageNumbers([], [7], 0), new PageNumbers([], [8], 0)]);
        $layout = new PdfLayout([
            LayoutBuilder::page(LayoutBuilder::bodyLines(['Der Erdbebensimulator steht im Neubau des Museums.'])),
            LayoutBuilder::page(LayoutBuilder::bodyLines(['Die Ausstellung zeigt drei Bereiche.'])),
        ], pageNumberingScheme: $scheme);

        $blocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;

        self::assertSame('7', DocumentStructurer::forProfile(Profile::standard())->structure($layout->withImages([new PdfImage(1, 600, 400, 150, 150, 65), new PdfImage(1, 600, 300, 150, 150, 57)]))->blocks[1]->printedPage, 'a hint gets the number of its page');
        self::assertSame([[1, '7'], [2, '8']], array_map(static fn(TextBlock $block): array => [$block->pdfPage, $block->printedPage], $blocks));
    }
}
