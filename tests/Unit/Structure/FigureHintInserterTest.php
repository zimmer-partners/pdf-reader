<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FigureFilter;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\StructureDraft;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class FigureHintInserterTest extends TestCase
{
    public function testPutsTheHintAfterTheLastBlockThatStartsOnThePage(): void
    {
        $result = $this->insert([
            $this->paragraph('Seite 1', 0),
            $this->paragraph('Seite 2, erster Absatz', 1),
            $this->paragraph('Seite 2, zweiter Absatz', 1),
            $this->paragraph('Seite 3', 2),
        ], [$this->figure(2)]);

        self::assertSame(['Seite 1', 'Seite 2, erster Absatz', 'Seite 2, zweiter Absatz', 'figures on page 2: 1', 'Seite 3'], $this->describe($result));
    }

    public function testAParagraphThatGoesOnFromThePageBeforeIsNotSplit(): void
    {
        // The paragraph starts on page 1 and ends on page 2, where the figure is; no block starts on page 2.
        $result = $this->insert([
            $this->paragraph('Ein Absatz über zwei Seiten', 0),
            $this->paragraph('Seite 3', 2),
        ], [$this->figure(2)]);

        self::assertSame(['Ein Absatz über zwei Seiten', 'figures on page 2: 1', 'Seite 3'], $this->describe($result));
    }

    public function testAPageWithoutBlocksGetsItsHintAfterTheBlocksOfThePagesBefore(): void
    {
        $result = $this->insert([
            $this->paragraph('Seite 1', 0),
            $this->paragraph('Seite 5', 4),
        ], [$this->figure(3), $this->figure(3, 2), $this->figure(4, 3)]);

        self::assertSame(['Seite 1', 'figures on page 3: 2', 'figures on page 4: 1', 'Seite 5'], $this->describe($result));
    }

    public function testAFigureBeforeTheFirstBlockComesFirst(): void
    {
        $result = $this->insert([$this->paragraph('Seite 2', 1)], [$this->figure(1)]);

        self::assertSame(['figures on page 1: 1', 'Seite 2'], $this->describe($result));
    }

    public function testTheHintsComeBeforeTheFootnotesAtTheEnd(): void
    {
        $result = $this->insert([
            $this->paragraph('Seite 1', 0),
            $this->paragraph('Seite 2', 1),
            FlowItem::ofBlock(TextBlock::footnote(1, '1', 'Eine Quelle auf Seite 2.'), 1),
        ], [$this->figure(2)]);

        self::assertSame(['Seite 1', 'Seite 2', 'figures on page 2: 1', 'Eine Quelle auf Seite 2.'], $this->describe($result));
    }

    public function testTheHintKnowsItsPage(): void
    {
        $result = $this->insert([$this->paragraph('Seite 1', 0)], [$this->figure(1)]);

        self::assertSame(BlockKind::FigureHint, $result->items[1]->block?->kind);
        self::assertSame(0, $result->items[1]->pageIndex);
    }

    public function testADraftWithoutFiguresStaysAsItIs(): void
    {
        $draft = new StructureDraft([$this->paragraph('Seite 1', 0)], [], images: [new PdfImage(1, 50, 50, 150, 150, 1)]);

        self::assertSame($draft, (new FigureHintInserter(new FigureFilter()))->apply($draft));
    }

    public function testAWideImageThatStandsAloneGetsItsHint(): void
    {
        $inserter = new FigureHintInserter(new FigureFilter());
        $items = [$this->paragraph('Seite 9', 8)];
        $wideImage = new PdfImage(9, 940, 180, 150, 150, 25);
        $withPlace = new StructureDraft($items, [], images: [$wideImage], placedImages: [new PlacedImage(8, 940, 180, 999.0, 93.0, 1134.0, 798.0, 893.0, 1263.0)]);
        $withoutPlace = new StructureDraft($items, [], images: [$wideImage]);

        self::assertSame(['Seite 9', 'figures on page 9: 1'], $this->describe($inserter->apply($withPlace)));
        self::assertSame($withoutPlace, $inserter->apply($withoutPlace));
    }

    public function testThreeStripsThatTouchGetOneFigureHint(): void
    {
        $strips = array_map(static fn(float $top): PlacedImage => new PlacedImage(0, 600, 100, $top, 100.0, $top + 50.0, 400.0, 918.0, 1188.0), [100.0, 150.0, 200.0]);
        $draft = new StructureDraft([$this->paragraph('Seite 1', 0)], [], placedImages: $strips);

        self::assertSame(['Seite 1', 'figures on page 1: 1'], $this->describe((new FigureHintInserter(new FigureFilter()))->apply($draft)));
    }

    public function testAListThatGoesOnOnTheNextPageIsNotSplit(): void
    {
        $result = $this->insert([
            $this->paragraph('Seite 1', 0),
            $this->listItem('Punkt A', 0),
            $this->listItem('Punkt B', 1),
            $this->listItem('Punkt C', 1),
            $this->paragraph('Seite 2', 1),
        ], [$this->figure(1)]);

        self::assertSame(['Seite 1', 'Punkt A', 'Punkt B', 'Punkt C', 'figures on page 1: 1', 'Seite 2'], $this->describe($result));
    }

    public function testAHintAfterAParagraphStaysBeforeAListThatFollows(): void
    {
        $result = $this->insert([$this->paragraph('Seite 1', 0), $this->listItem('Punkt A', 1)], [$this->figure(1)]);

        self::assertSame(['Seite 1', 'figures on page 1: 1', 'Punkt A'], $this->describe($result));
    }

    public function testTheScannedPagesOfALayoutGetNoHints(): void
    {
        $pages = array_fill(0, 3, new LayoutPage(1262.0, [], 892.0));
        $scan = [new PdfImage(1, 2480, 3508, 300, 300, 11), new PdfImage(2, 2480, 3508, 300, 300, 12), new PdfImage(3, 2480, 3508, 300, 300, 13)];
        $inserter = new FigureHintInserter(new FigureFilter());

        self::assertSame([], $this->describe($inserter->apply(StructureDraft::fromLayout(new PdfLayout($pages, [], $scan)))));
        self::assertSame(['figures on page 2: 1'], $this->describe($inserter->apply(StructureDraft::fromLayout(new PdfLayout($pages, [], [$this->figure(2)])))));
    }

    public function testAGraphicWithoutTextComesAfterTheParagraphThatGoesOnOverThePageBreak(): void
    {
        $result = $this->insertGraphics([
            $this->paragraph('Ein Absatz, der auf Seite 1 beginnt und auf Seite 2 endet', 0),
            $this->paragraph('Seite 3', 2),
        ], [$this->graphic(0), $this->graphic(0)]);

        self::assertSame(['Ein Absatz, der auf Seite 1 beginnt und auf Seite 2 endet', 'graphic 1 ×2', 'Seite 3'], $this->describe($result));
    }

    public function testAGraphicComesAfterTheWholeListAndBeforeTheFigureOfThePage(): void
    {
        $draft = new StructureDraft(
            [$this->paragraph('Seite 1', 0), $this->listItem('Punkt A', 0), $this->listItem('Punkt B', 1), $this->paragraph('Seite 2', 1)],
            [],
            images: [$this->figure(1)],
            graphicsWithoutText: [$this->graphic(0)],
        );

        self::assertSame(['Seite 1', 'Punkt A', 'Punkt B', 'graphic 1 ×1', 'figures on page 1: 1', 'Seite 2'], $this->describe((new FigureHintInserter(new FigureFilter()))->apply($draft)));
    }

    public function testAGraphicOnAPageWithoutBlocksComesAfterThePagesBeforeAndBeforeTheFootnotes(): void
    {
        $result = $this->insertGraphics([
            $this->paragraph('Seite 1', 0),
            $this->paragraph('Seite 4', 3),
            FlowItem::ofBlock(TextBlock::footnote(1, '1', 'Eine Quelle.'), 0),
        ], [$this->graphic(2), $this->graphic(4)]);

        self::assertSame(['Seite 1', 'graphic 3 ×1', 'Seite 4', 'graphic 5 ×1', 'Eine Quelle.'], $this->describe($result));
    }

    public function testAGraphicBeforeTheFirstBlockComesFirst(): void
    {
        $result = $this->insertGraphics([$this->paragraph('Seite 2', 1)], [$this->graphic(0)]);

        self::assertSame(['graphic 1 ×1', 'Seite 2'], $this->describe($result));
    }

    public function testAGraphicHintNextToTheHintOfALabelledGraphicOfThePageBecomesOne(): void
    {
        $labelled = FlowItem::ofBlock(TextBlock::graphicHint(1, 1), 0, 1262.0, new FlowBounds(100.0, 100.0, 200.0, 200.0));
        $result = $this->insertGraphics([$this->paragraph('Seite 1', 0), $labelled], [$this->graphic(0)]);

        self::assertSame(['Seite 1', 'graphic 1 ×2'], $this->describe($result));
    }

    /**
     * @param list<FlowItem>     $items
     * @param list<VectorRegion> $graphics
     */
    private function insertGraphics(array $items, array $graphics): StructureDraft
    {
        return (new FigureHintInserter(new FigureFilter()))->apply(new StructureDraft($items, [], graphicsWithoutText: $graphics));
    }

    private function graphic(int $pageIndex): VectorRegion
    {
        return new VectorRegion($pageIndex, 400.0, 165.0, 800.0, 682.0, 20, 1262.0);
    }

    /**
     * @param list<FlowItem> $items
     * @param list<PdfImage> $images
     */
    private function insert(array $items, array $images): StructureDraft
    {
        return (new FigureHintInserter(new FigureFilter()))->apply(new StructureDraft($items, [], images: $images));
    }

    private function listItem(string $text, int $pageIndex): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::listItem('•', 1, $text), $pageIndex);
    }

    private function paragraph(string $text, int $pageIndex): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::paragraph($text), $pageIndex);
    }

    /**
     * A photo of 4 by 2.7 inches on the page (from 1).
     */
    private function figure(int $page, int $objectId = 1): PdfImage
    {
        return new PdfImage($page, 600, 400, 150, 150, $objectId);
    }

    /**
     * @return list<string>
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(
            static fn(FlowItem $item): string => match ($item->block?->kind) {
                BlockKind::FigureHint => sprintf('figures on page %d: %d', $item->block->pdfPage ?? 0, $item->block->count ?? 0),
                BlockKind::GraphicHint => sprintf('graphic %d ×%d', $item->block->pdfPage ?? 0, $item->block->count ?? 0),
                default => (string) $item->block?->text,
            },
            $draft->items,
        );
    }
}
