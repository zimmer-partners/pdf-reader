<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Document\BlockKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Profile\Conventions;
use PdfReader\Layout\PdfImage;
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
        self::assertEquals([TextBlock::paragraph('Ein Absatz.')], $result->blocks);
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

    public function testLinesLeftOverByTheStagesAreNotPartOfTheResult(): void
    {
        $result = (new DocumentStructurer([]))->structure(LayoutBuilder::layout([LayoutBuilder::page(LayoutBuilder::bodyLines(['Zeile']))]));

        self::assertSame([], $result->blocks);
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
}
