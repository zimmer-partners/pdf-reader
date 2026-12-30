<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageSize;
use PdfReader\Layout\PageTurn;
use PdfReader\Layout\PdfImage;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PlacedImage;
use PdfReader\Layout\Region;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextFrames;
use PdfReader\Layout\VectorRegion;

/**
 * The document while the stages work on it: all items in reading order, the bookmarks of the PDF, the title, the
 * number of pages (pages without text count, too; 0 when the draft was not built from a layout), the images of the
 * PDF with the sizes of its pages (for the figure hints), the areas of its vector graphics and those of them that have
 * no text and wait for their hint (FigureHintInserter places it once the paragraphs exist). The page numbering scheme of
 * the layout (null for a layout that was built by hand) is there for the stages that remove page numbers; the column regions
 * of the layout (empty for a layout that was built by hand) are there for the stages that read tables of text cells. The
 * lines that those tables, the explaining lists and the footnotes took are kept: they still tell how the page is set, which
 * ParagraphBuilder measures. The texts that the reader and the stages left out are listed with their reason (RemovedText);
 * a stage that drops text adds its entries.
 */
final readonly class StructureDraft
{
    /**
     * @param list<FlowItem>     $items
     * @param list<OutlineEntry> $outline
     * @param list<PdfImage>     $images
     * @param list<PageSize>     $pageSizes by page index; empty when the draft was not built from a layout
     * @param list<VectorRegion> $vectorRegions
     * @param list<VectorRegion> $graphicsWithoutText
     * @param list<list<Region>> $columnRegions by page index; empty for a draft without column analysis (built by hand)
     * @param list<FlowItem>     $linesOfTextCellTables the line items that the tables of text cells replaced, in flow order
     * @param list<FlowItem>     $linesOfExplainingLists the line items that explaining lists replaced, in flow order
     * @param list<FlowItem>     $linesOfFootnotes the line items of the notes that FootnoteExtractor took (the first line and the continuation lines), in flow order
     * @param list<RemovedText>  $removedTexts the texts the reader and the stages left out, in the order they were left out
     * @param list<int>          $emptiedPageIndexes the scan pages whose content was taken out of the layout, by page index
     *                                               (PdfLayout::$emptiedPageIndexes), read through emptiedPages(): no
     *                                               paragraph (ParagraphStarts, from ParagraphBuilder and
     *                                               MarginGlossExtractor), list item (ListDetector), quote (QuoteDetector),
     *                                               table of contents (PrintedTableOfContents, from TableOfContentsDetector
     *                                               and HeadingDetector) or two-column table in the margin
     *                                               (MarginGlossFinder) goes on over them; their images are no
     *                                               figures (FigureFilter)
     * @param array<int, non-empty-list<RotatedWord>> $rotatedWords the words that run up or down on the upright pages
     *                                                              (PdfLayout::rotatedWordsOfUprightPages()) and that no
     *                                                              stage took yet, by page index; no item holds them, and
     *                                                              UnreadRotatedText lists those left after the last stage
     * @param list<VectorRegion> $acceptedGraphics the regions that VectorFigureStage took as graphics, with and without text and
     *                                             raster images too; empty before that stage
     * @param ?list<VectorRegion> $regionsJudgedAsGraphics the regions that the first asking stage judged as graphics by their
     *                                                     text (GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged()); null
     *                                                     as long as no stage has asked, an empty list when it found none
     * @param list<PlacedImage>  $placedImages the images as the drawings of the pages place them, in positions of the
     *                                         sheet (PdfLayout::$placedImages)
     * @param list<int>          $lineCountsByPage the number of lines of each layout page, by page index; empty for a draft
     *                                             built by hand, which counts as no lines. The lines have become blocks when
     *                                             FigureFilter asks whether text stands on a picture that fills its page
     * @param array<int, PageTurn> $pageTurns how the pages whose text is set sideways were turned upright, by page index
     *                                        (PdfLayout::$pageTurns). The regions stand in the positions of the turned
     *                                        page, the placed images in those of the sheet; FigureFilter compares them
     * @param list<VectorRegion> $graphicsInFigures the graphics that a picture touches (FigureFilter::graphicsInFigures()):
     *                                              they end up without a graphic hint, counted in the figure hint of their
     *                                              page; empty before VectorFigureStage
     * @param list<DrawnGrid>    $drawnGrids the grids that the drawings of the pages show, in positions of the sheet
     *                                       (PdfLayout::$drawnGrids)
     * @param list<FlowItem>     $openedHeadings the headings whose lines the table stages see (HeadingsInDrawnGrids); empty
     *                                           before DrawnGridHeaderRowOpener and after DrawnGridHeadingRestorer
     * @param list<FlowItem>     $linesOfMarginNotes the lines of the notes that MarginGlossExtractor took, each without the text beside it, note by note
     *
     * @internal the parameters and the properties $pageNumberingScheme, $textFrames and $columnRegions expose an @internal
     *           type, and $linesOfTextCellTables, $linesOfExplainingLists, $linesOfFootnotes and $linesOfMarginNotes serve single stages, and $removedTexts
     *           and $rotatedWords expose an @internal type, $emptiedPageIndexes serves the stages named above,
     *           $acceptedGraphics serves RotatedLabelReader and $regionsJudgedAsGraphics serves the stages that ask
     *           GraphicRegionFilter, $placedImages, $pageTurns and $drawnGrids expose an @internal type and $lineCountsByPage and
     *           $graphicsInFigures serve FigureFilter, and $openedHeadings serves DrawnGridHeadingRestorer: they are not covered by semantic versioning
     */
    public function __construct(
        public array $items,
        public array $outline,
        public ?string $title = null,
        public int $pageCount = 0,
        public array $images = [],
        public array $pageSizes = [],
        public array $vectorRegions = [],
        public array $graphicsWithoutText = [],
        public ?PageNumberingScheme $pageNumberingScheme = null,
        public ?TextFrames $textFrames = null,
        public array $columnRegions = [],
        public array $linesOfTextCellTables = [],
        public array $linesOfExplainingLists = [],
        public array $linesOfFootnotes = [],
        public array $removedTexts = [],
        public array $emptiedPageIndexes = [],
        public array $rotatedWords = [],
        public array $acceptedGraphics = [],
        public ?array $regionsJudgedAsGraphics = null,
        public array $placedImages = [],
        public array $lineCountsByPage = [],
        public array $pageTurns = [],
        public array $graphicsInFigures = [],
        public array $drawnGrids = [],
        public array $openedHeadings = [],
        public array $linesOfMarginNotes = [],
    ) {}

    public static function fromLayout(PdfLayout $layout): self
    {
        $items = [];

        foreach ($layout->pages as $pageIndex => $page) {
            $numbers = $layout->pageNumberingScheme?->numbersOfPage($pageIndex);

            foreach ($page->lines as $line) {
                $items[] = FlowItem::ofLine($line, $pageIndex, $page->height, $numbers?->printedPageAt(($line->left + $line->right) / 2));
            }
        }

        $pageSizes = array_map(static fn(LayoutPage $page): PageSize => $page->size(), $layout->pages);

        return new self(
            items: $items,
            outline: $layout->outline,
            pageCount: count($layout->pages),
            images: $layout->images,
            pageSizes: $pageSizes,
            vectorRegions: $layout->vectorRegions,
            pageNumberingScheme: $layout->pageNumberingScheme,
            textFrames: $layout->textFrames,
            columnRegions: $layout->columnRegions,
            removedTexts: $layout->removedTexts,
            emptiedPageIndexes: $layout->emptiedPageIndexes,
            rotatedWords: $layout->rotatedWordsOfUprightPages(),
            placedImages: $layout->placedImages,
            lineCountsByPage: array_map(static fn(LayoutPage $page): int => count($page->lines), $layout->pages),
            pageTurns: $layout->pageTurns,
            drawnGrids: $layout->drawnGrids,
        );
    }

    /**
     * The scan pages whose content was taken out of the layout, which no paragraph, list item or quote goes on over.
     */
    public function emptiedPages(): EmptiedPages
    {
        return new EmptiedPages($this->emptiedPageIndexes);
    }

    /**
     * @param array<int, FlowItem> $items a stage may pass an array with holes (after an unset); the draft keeps a list
     */
    public function withItems(array $items): self
    {
        return $this->copyWithChangedValues(['items' => array_values($items)]);
    }

    /**
     * The flow without the tables of the drawn grids: their lines stand in it as they were. The stages after them measure a
     * page with it (line pitch, usual width, body size), so the text around such a table is read as without it.
     *
     * @internal not covered by semantic versioning
     *
     * @return list<FlowItem>
     */
    public function itemsBeforeTheDrawnTables(): array
    {
        $items = [];

        foreach ($this->items as $item) {
            if ($item->isRestOfATableLine) {
                continue;
            }

            foreach ($item->block?->kind === BlockKind::Table && $item->linesOfTheBlock !== [] ? $item->linesOfTheBlock : [$item] as $before) {
                $lineOrHeading = $before->headingOfTheLine ?? $before;

                if ($lineOrHeading !== ($items[count($items) - 1] ?? null)) {
                    $items[] = $lineOrHeading;
                }
            }
        }

        return $items;
    }

    public function withTitle(?string $title): self
    {
        return $this->copyWithChangedValues(['title' => $title]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<FlowItem> $linesOfTextCellTables
     */
    public function withLinesOfTextCellTables(array $linesOfTextCellTables): self
    {
        return $this->copyWithChangedValues(['linesOfTextCellTables' => $linesOfTextCellTables]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<FlowItem> $linesOfExplainingLists
     */
    public function withLinesOfExplainingLists(array $linesOfExplainingLists): self
    {
        return $this->copyWithChangedValues(['linesOfExplainingLists' => $linesOfExplainingLists]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<FlowItem> $linesOfFootnotes
     */
    public function withLinesOfFootnotes(array $linesOfFootnotes): self
    {
        return $this->copyWithChangedValues(['linesOfFootnotes' => $linesOfFootnotes]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<FlowItem> $linesOfMarginNotes
     */
    public function withLinesOfMarginNotes(array $linesOfMarginNotes): self
    {
        return $this->copyWithChangedValues(['linesOfMarginNotes' => $linesOfMarginNotes]);
    }

    /**
     * @param list<VectorRegion> $graphicsWithoutText
     */
    public function withGraphicsWithoutText(array $graphicsWithoutText): self
    {
        return $this->copyWithChangedValues(['graphicsWithoutText' => $graphicsWithoutText]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<RemovedText> $removedTexts texts a stage left out, appended after those of the draft
     */
    public function withAddedRemovedTexts(array $removedTexts): self
    {
        return $this->copyWithChangedValues(['removedTexts' => [...$this->removedTexts, ...$removedTexts]]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param array<int, non-empty-list<RotatedWord>> $rotatedWords those that are still not read, by page index
     */
    public function withRotatedWords(array $rotatedWords): self
    {
        return $this->copyWithChangedValues(['rotatedWords' => $rotatedWords]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<VectorRegion> $acceptedGraphics
     */
    public function withAcceptedGraphics(array $acceptedGraphics): self
    {
        return $this->copyWithChangedValues(['acceptedGraphics' => $acceptedGraphics]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<VectorRegion> $regionsJudgedAsGraphics empty when no region of the draft is a graphic
     */
    public function withRegionsJudgedAsGraphics(array $regionsJudgedAsGraphics): self
    {
        return $this->copyWithChangedValues(['regionsJudgedAsGraphics' => $regionsJudgedAsGraphics]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<VectorRegion> $graphics those that are one figure with a picture
     */
    public function withGraphicsInFigures(array $graphics): self
    {
        return $this->copyWithChangedValues(['graphicsInFigures' => $graphics]);
    }

    /**
     * @internal not covered by semantic versioning
     *
     * @param list<FlowItem> $headings
     */
    public function withOpenedHeadings(array $headings): self
    {
        return $this->copyWithChangedValues(['openedHeadings' => $headings]);
    }

    /**
     * Every property is a promoted constructor parameter, so the names of both agree.
     *
     * @param array<string, mixed> $changedValues the new values by property name; the other properties are copied
     */
    private function copyWithChangedValues(array $changedValues): self
    {
        return new self(...[...get_object_vars($this), ...$changedValues]);
    }
}
