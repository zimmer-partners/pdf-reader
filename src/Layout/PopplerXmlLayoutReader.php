<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;

/**
 * Reads the XML of `pdftohtml -xml` into a PdfLayout.
 *
 * pdftohtml delivers fragments, not lines: the pieces of one visible line (a heading number and its title, a title and
 * a right-aligned number) have tops that differ by a few pixels. They are joined to one line here.
 *
 * A raised small number is a footnote marker ("Studien¹", or the number in front of the footnote itself): it is written
 * as a FootnoteMarker placeholder, glued to the text before it. Only sizes relative to the row count, because poppler
 * versions report different absolute sizes.
 *
 * @internal Used by PopplerPdfTextExtractor, not part of the public API.
 */
final class PopplerXmlLayoutReader
{
    /** A footnote marker is lower than this share of the height that carries most characters of its row (8 beside 10 pixels is one). */
    private const MARKER_HEIGHT_SHARE = 0.85;

    /** A raised "2" or "3" right behind a length symbol is the exponent of a unit (m2, km3), however small and high it is set. */
    private const EXPONENT_TEXT_PATTERN = '/^[23]$/';

    /** The length symbols that carry an exponent, as a word of their own (the end of "Gremium" is no unit). */
    private const UNIT_SYMBOL_PATTERN = '/(?<!\p{L})(?:km|cm|dm|mm|m)$/u';

    /** Text that starts in the outer tenth of the page and runs over its right edge is a tab at the edge, cut off by the page. */
    private const float MIN_SHARE_OF_THE_WIDTH_FOR_A_TAB_AT_THE_EDGE = 0.9;

    /** Text this high (pixels at zoom 1.5, about 3 points) or lower is the lettering of a drawing, nobody reads it. */
    public const float MAX_UNREADABLE_HEIGHT = 5.0;

    /** The same text at most this far to the side and up or down is drawn twice, not written twice. */
    private const MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS = 2.0;

    /** The text of a raised fragment that is a footnote marker: one number, or a list of them ("2, 3" for two notes). */
    private const MARKER_TEXT_PATTERN = '/^\d{1,3}(?:, \d{1,3})*$/';

    /** A raised list names at most this many notes (the corpora hold two); more is a row of other numbers. */
    private const MAX_NOTES_IN_A_MARKER_LIST = 3;

    /**
     * @param Conventions $conventions what an amount is (the thousands separators of the profile) and how a page number
     *                                 is written; the column analysis and the page number analysis use them
     * @param SheetTurner $sheetTurner @internal turns the pages set sideways; only a test gives another one
     */
    public function __construct(
        private readonly Conventions $conventions = new Conventions(),
        private readonly SheetTurner $sheetTurner = new SidewaysPageTurner(),
    ) {}

    /**
     * The columns of every page and of the whole document are measured (ColumnAnalysis) before the lines are built.
     * The pages that have candidate columns (a gutter in a region of text columns or an
     * unclear one, or a region of text cells), text side by side (TextBesideText) or many amounts (AmountPages) can have
     * their drawn rules read; a page of a double-page spread only for candidate columns:
     * $readRules gets their page indexes, once, and only when there is at least one; and once more for the pages after a
     * drawn grid that it did not get, whose box at the top may go on the grid.
     *
     * $readWordBoxes gets the indexes of the pages whose rotated text needs the word boxes of pdftotext (RotatedTextPages),
     * once, and only when there is at least one. A page without word boxes is read as it is without this closure.
     *
     * A page whose text is set sideways on its sheet is turned upright before anything is measured (SidewaysPageTurner).
     * Both closures answer in positions of the sheet all the same.
     *
     * @param (\Closure(non-empty-list<int>): (array<int, PageRules>|RulesShortfall))|null $readRules the rules by page index, or
     *                                                                                  why there are none (all or nothing)
     * @param (\Closure(non-empty-list<int>): WordBoxScan)|null $readWordBoxes the word boxes of the pages with the given
     *                                                                         indexes
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    public function read(string $xml, ?\Closure $readRules = null, ?\Closure $readWordBoxes = null): PdfLayout
    {
        [$drawnPages, $outline] = $this->readDocument($xml);
        $sheetPages = array_map(static fn(DrawnPage $drawnPage): PageFragments => $drawnPage->page, $drawnPages);
        $furniture = MarginFurniture::find($sheetPages);
        $wordBoxes = $this->readWordBoxesOf($sheetPages, $furniture, $readWordBoxes);
        [$narrowTexts, $matchingShortfalls] = $this->findNarrowTexts($drawnPages, $wordBoxes->boxesByPageIndex);
        $wordBoxShortfalls = $wordBoxes->shortfallsByPageIndex + $matchingShortfalls;
        $sheets = $this->selectReadableFragments($drawnPages, $narrowTexts);
        $pagesWithFurniture = array_map($this->turnSheetIfSetSideways(...), $drawnPages, $sheets, array_keys($drawnPages));
        $readablePages = $this->leaveOutMarginFurniture($pagesWithFurniture, $drawnPages, $narrowTexts, $furniture);
        $fragmentPages = array_map(static fn(ReadablePage $page): PageFragments => $page->page, $readablePages);
        $removedTexts = array_merge(...array_map(static fn(ReadablePage $page): array => $page->removedTexts(), $readablePages));
        $rotatedWords = array_filter(array_map(static fn(ReadablePage $page): array => $page->rotatedWords, $readablePages));
        $pageTurns = array_filter(array_map(static fn(ReadablePage $page): ?PageTurn => $page->turn, $readablePages));
        $pagesNotTurned = array_filter(array_map(static fn(ReadablePage $page): ?string => $page->reasonNotTurned, $readablePages));
        // The analyses below need the memory.
        unset($drawnPages, $sheetPages, $furniture, $wordBoxes, $narrowTexts, $sheets, $pagesWithFurniture, $readablePages);
        $regionsOfPages = new ColumnAnalysis($this->conventions)->analyse($fragmentPages);
        $shortfall = null;
        $rulesOfPages = [];
        $candidatePages = $this->findPagesThatNeedRules($fragmentPages, $regionsOfPages);

        if ($readRules !== null && $candidatePages !== []) {
            $rules = $this->readRulesOf($candidatePages, $readRules, $pageTurns);
            $shortfall = $rules instanceof RulesShortfall ? $rules : null;
            $rulesOfPages = is_array($rules) ? $rules : [];
            $refinedRegions = $this->refineByRules($fragmentPages, $regionsOfPages, $rulesOfPages);
            $followingPages = $this->findUndrawnPagesAfterGrids($refinedRegions, $rulesOfPages);

            if ($shortfall === null && $followingPages !== []) {
                $rules = $this->readRulesOf($followingPages, $readRules, $pageTurns);
                $shortfall = $rules instanceof RulesShortfall ? $rules : null;
                $rulesOfPages = is_array($rules) ? $rulesOfPages + $rules : [];
            }

            // All or nothing: a document is never read half with and half without the rules.
            $regionsOfPages = $shortfall === null ? $this->markContinuedGrids($fragmentPages, $refinedRegions, $rulesOfPages) : $regionsOfPages;
        }

        $pages = [];
        $pagesOfLines = $this->cutAtGridRules($fragmentPages, $regionsOfPages, $rulesOfPages);
        $marginLabelIds = PageMarginLabels::findIdsOfRecurringLabels($fragmentPages);

        foreach ($pagesOfLines as $index => $page) {
            $regions = $regionsOfPages[$index] ?? [];
            $rows = MeasuredRows::of($page, $regions, $marginLabelIds);
            $lines = array_map(fn(array $row): LayoutLine => $this->lineOfRow($row, $this->findCellRegionAt($row, $regions)), $rows);
            $pages[] = new LayoutPage($page->height, $lines, $page->width);
        }

        $textFrames = new TextFrameAnalysis($this->conventions)->analyse($fragmentPages);
        $pageNumberingScheme = new PageNumberAnalysis($this->conventions)->analyse($fragmentPages, $textFrames);

        return new PdfLayout($pages, $outline, pageNumberingScheme: $pageNumberingScheme, textFrames: $textFrames, columnRegions: $regionsOfPages, ruledLinesShortfall: $shortfall, removedTexts: $removedTexts, rotatedWords: $rotatedWords, wordBoxShortfalls: $wordBoxShortfalls, pageTurns: $pageTurns, pagesNotTurned: $pagesNotTurned);
    }

    /**
     * @param non-empty-list<int>                                                    $pageIndexes
     * @param \Closure(non-empty-list<int>): (array<int, PageRules>|RulesShortfall) $readRules   answers in positions of the sheets
     * @param array<int, PageTurn>                                                   $pageTurns
     *
     * @return array<int, PageRules>|RulesShortfall the rules in positions of the pages, a turned one included; any other
     *                                              answer that is no array (a plain reason, null) as it came: read()
     *                                              takes it as no rules, so it never costs the layout
     */
    private function readRulesOf(array $pageIndexes, \Closure $readRules, array $pageTurns): mixed
    {
        $rules = $readRules($pageIndexes);

        if (!is_array($rules)) {
            return $rules;
        }

        foreach (array_intersect_key($pageTurns, $rules) as $pageIndex => $turn) {
            $rules[$pageIndex] = $turn->turnRules($rules[$pageIndex]);
        }

        return $rules;
    }

    /**
     * @param list<PageFragments> $fragmentPages
     * @param list<list<Region>>  $regionsOfPages
     * @param array<int, PageRules> $rulesOfPages
     *
     * @return list<list<Region>>
     */
    private function refineByRules(array $fragmentPages, array $regionsOfPages, array $rulesOfPages): array
    {
        $refiner = new RuledGridRefiner($this->conventions);

        return array_map(
            fn(int $pageIndex, array $regions): array => isset($rulesOfPages[$pageIndex])
                ? $this->putAmountGridInto($refiner->refine($fragmentPages[$pageIndex], $regions, $rulesOfPages[$pageIndex]), $fragmentPages[$pageIndex], $rulesOfPages[$pageIndex])
                : $regions,
            array_keys($regionsOfPages),
            $regionsOfPages,
        );
    }

    /**
     * The complete grids of the tables of amounts replace every region that shares a row with it, also a grid of text.
     *
     * @param list<Region> $regions of the page
     *
     * @return list<Region>
     */
    private function putAmountGridInto(array $regions, PageFragments $page, PageRules $rules): array
    {
        $isSpread = array_any($regions, static fn(Region $region): bool => $region->half !== null);
        $grids = $isSpread ? [] : new AmountGridFinder()->findAll($page, $rules);

        return $grids === [] ? $regions : RegionsAroundGrids::insert($regions, $grids, FragmentRows::of($page->fragments));
    }

    /**
     * @param list<list<Region>>    $regionsOfPages
     * @param array<int, PageRules> $rulesOfPages
     *
     * @return list<int> the indexes of the pages after a page with a drawn grid that have no rules yet
     */
    private function findUndrawnPagesAfterGrids(array $regionsOfPages, array $rulesOfPages): array
    {
        $pageIndexes = [];

        foreach ($regionsOfPages as $pageIndex => $regions) {
            $next = $pageIndex + 1;

            if (isset($regionsOfPages[$next]) && !isset($rulesOfPages[$next]) && $this->findLastGrid($regions) !== null) {
                $pageIndexes[] = $next;
            }
        }

        return $pageIndexes;
    }

    /**
     * Page by page, so that a box that a cell goes on into can itself go on to the next page.
     *
     * @param list<PageFragments>   $fragmentPages
     * @param list<list<Region>>    $regionsOfPages
     * @param array<int, PageRules> $rulesOfPages
     *
     * @return list<list<Region>>
     */
    private function markContinuedGrids(array $fragmentPages, array $regionsOfPages, array $rulesOfPages): array
    {
        $refiner = new RuledGridRefiner($this->conventions);

        for ($pageIndex = 1; $pageIndex < count($regionsOfPages); ++$pageIndex) {
            $gridAbove = $this->findLastGrid($regionsOfPages[$pageIndex - 1]);

            if ($gridAbove !== null && isset($rulesOfPages[$pageIndex])) {
                $regionsOfPages[$pageIndex] = $refiner->markContinuationOfGrid($fragmentPages[$pageIndex], $regionsOfPages[$pageIndex], $rulesOfPages[$pageIndex], $gridAbove);
            }
        }

        return $regionsOfPages;
    }

    /**
     * The grid of text that ends the page: a box at the top of the next page may go on with its cells. A grid of amounts
     * is no such grid.
     *
     * @param list<Region> $regions from top to bottom
     */
    private function findLastGrid(array $regions): ?Region
    {
        for ($index = count($regions) - 1; $index >= 0; --$index) {
            if ($regions[$index]->isRuledGrid && $regions[$index]->half === null) {
                return $regions[$index]->kind === RegionKind::AmountGrid ? null : $regions[$index];
            }
        }

        return null;
    }

    /**
     * The pages that the lines are built from: the texts of two cells of a ruled grid that pdftohtml wrote as one are
     * cut at the drawn rule between them.
     *
     * @param list<PageFragments>   $fragmentPages
     * @param list<list<Region>>    $regionsOfPages
     * @param array<int, PageRules> $rulesOfPages
     *
     * @return list<PageFragments>
     */
    private function cutAtGridRules(array $fragmentPages, array $regionsOfPages, array $rulesOfPages): array
    {
        return array_map(
            static fn(int $pageIndex, PageFragments $page): PageFragments => isset($rulesOfPages[$pageIndex])
                ? GridCellFragments::cut($page, $regionsOfPages[$pageIndex] ?? [], $rulesOfPages[$pageIndex])
                : $page,
            array_keys($fragmentPages),
            $fragmentPages,
        );
    }

    /**
     * @param list<PageFragments> $fragmentPages
     * @param list<list<Region>>  $regionsOfPages
     *
     * @return list<int> the indexes of the pages with candidate columns, with text side by side or with many amounts
     */
    private function findPagesThatNeedRules(array $fragmentPages, array $regionsOfPages): array
    {
        $pageIndexes = [];

        foreach ($regionsOfPages as $pageIndex => $regions) {
            $isSpread = array_any($regions, static fn(Region $region): bool => $region->half !== null);
            $hasCandidate = array_any($regions, static fn(Region $region): bool => $region->half === null && $region->kind !== RegionKind::Table && ($region->kind === RegionKind::TextCells || count($region->columns) > 1));

            if ($hasCandidate || (!$isSpread && (TextBesideText::isOn($fragmentPages[$pageIndex]) || AmountPages::isOn($fragmentPages[$pageIndex])))) {
                $pageIndexes[] = $pageIndex;
            }
        }

        return $pageIndexes;
    }

    /**
     * The fragments of each page in the order of the document, before the lines are built, read without word boxes.
     *
     * @return list<PageFragments>
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    public function readFragments(string $xml): array
    {
        [$drawnPages] = $this->readDocument($xml);
        [$narrowTexts] = $this->findNarrowTexts($drawnPages, []);

        return array_map(static fn(ReadablePage $page): PageFragments => $page->page, $this->selectReadableFragments($drawnPages, $narrowTexts));
    }

    /**
     * @return array{list<DrawnPage>, list<OutlineEntry>} the pages with their watermarks marked
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    private function readDocument(string $xml): array
    {
        $document = PopplerXml::loadDocument($xml);
        $root = $document?->documentElement;

        if ($document === null || $root === null || $root->nodeName !== 'pdf2xml') {
            throw new TextExtractionFailedException('pdftohtml did not produce readable XML');
        }

        if (PopplerXml::hasOwnEntityDefinitions($document)) {
            throw new TextExtractionFailedException('pdftohtml produced XML with its own entity definitions');
        }

        $fontSizes = [];
        $fontColours = [];
        $pages = [];
        $outline = [];

        foreach ($root->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            if ($node->nodeName === 'page') {
                $pages[] = $this->readPage($node, $fontSizes, $fontColours);
            } elseif ($node->nodeName === 'outline') {
                array_push($outline, ...$this->readOutline($node, 1));
            }
        }

        $watermarksOfPages = Watermarks::findIndexes($pages);
        $pages = array_map(static fn(DrawnPage $page, array $watermarks): DrawnPage => $page->withWatermarks($watermarks), $pages, $watermarksOfPages);

        return [$pages, $outline];
    }

    /**
     * @param array<string, float>   $fontSizes   the sizes of the fonts seen so far, by font id (ids are global in the document)
     * @param array<string, ?string> $fontColours their colours as they appear on white paper, null for a font without one
     */
    private function readPage(\DOMElement $page, array &$fontSizes, array &$fontColours): DrawnPage
    {
        $fragments = [];
        $rawTexts = [];
        $coloursOfFragments = [];

        foreach ($page->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            if ($child->nodeName === 'fontspec') {
                $fontSizes[$child->getAttribute('id')] = (float) $child->getAttribute('size');
                $fontColours[$child->getAttribute('id')] = FontColour::onWhitePaper($child->getAttribute('color'), $child->getAttribute('opacity'));
            } elseif ($child->nodeName === 'text') {
                $fragment = $this->readFragment($child, $fontSizes);

                if ($fragment !== null) {
                    $fragments[] = $fragment;
                    $rawTexts[] = $child->textContent;
                    $coloursOfFragments[] = $fontColours[$child->getAttribute('font')] ?? null;
                }
            }
        }

        return new DrawnPage(new PageFragments((float) $page->getAttribute('width'), (float) $page->getAttribute('height'), $fragments), $rawTexts, $coloursOfFragments);
    }

    /**
     * @param list<PageFragments>                               $pages         all pages with all their fragments
     * @param (\Closure(non-empty-list<int>): WordBoxScan)|null $readWordBoxes
     *
     * @return WordBoxScan the answer for the asked pages only: a recorded one can hold more
     */
    private function readWordBoxesOf(array $pages, MarginFurniture $furniture, ?\Closure $readWordBoxes): WordBoxScan
    {
        if ($readWordBoxes === null) {
            return new WordBoxScan([], []);
        }

        $pageIndexes = RotatedTextPages::find($pages, $furniture);

        if ($pageIndexes === []) {
            return new WordBoxScan([], []);
        }

        $answer = $readWordBoxes($pageIndexes);
        $askedPages = array_flip($pageIndexes);

        return new WordBoxScan(array_intersect_key($answer->boxesByPageIndex, $askedPages), array_intersect_key($answer->shortfallsByPageIndex, $askedPages));
    }

    /**
     * @param list<DrawnPage>           $drawnPages
     * @param array<int, PageWordBoxes> $boxesByPageIndex
     *
     * @return array{list<NarrowTextOfPage>, array<int, WordBoxShortfall>} by page index: what becomes of the narrow
     *                                                                     fragments, and why the word boxes of a page
     *                                                                     could not be used
     */
    private function findNarrowTexts(array $drawnPages, array $boxesByPageIndex): array
    {
        $narrowTexts = [];
        $shortfalls = [];

        foreach ($drawnPages as $pageIndex => $drawnPage) {
            try {
                $narrowTexts[] = NarrowTextOfPage::of($drawnPage->page, $boxesByPageIndex[$pageIndex] ?? null);
            } catch (\Throwable $error) {
                // An unexpected fault beside the layout must only cost the word boxes of its page, never the conversion.
                $narrowTexts[] = NarrowTextOfPage::of($drawnPage->page, null);
                $shortfalls[$pageIndex] = WordBoxShortfall::onEveryReading(WordBoxShortfall::reasonOfAnUnexpectedFault($error));
            }
        }

        return [$narrowTexts, $shortfalls];
    }

    /**
     * @param list<DrawnPage>        $drawnPages
     * @param list<NarrowTextOfPage> $narrowTexts by page index
     *
     * @return list<ReadablePage> the pages as they stand on their sheets
     */
    private function selectReadableFragments(array $drawnPages, array $narrowTexts): array
    {
        return array_map(
            fn(DrawnPage $drawnPage, NarrowTextOfPage $narrowText, int $pageIndex): ReadablePage => $this->selectReadableFragmentsOfPage($drawnPage, $narrowText, $pageIndex + 1),
            $drawnPages,
            $narrowTexts,
            array_keys($drawnPages),
        );
    }

    /**
     * The turned text takes the same way as the text of any page, with the size of the turned page. The upright texts of
     * the sheet were judged there, by their place on it. They are not judged again, so none of them is left out here, even
     * when it stands beyond the edge of the turned page.
     */
    private function turnSheetIfSetSideways(DrawnPage $drawnPage, ReadablePage $sheet, int $pageIndex): ReadablePage
    {
        if ($sheet->rotatedWords === []) {
            return $sheet;
        }

        try {
            $turnedPage = $this->sheetTurner->turn($drawnPage, $sheet->page->fragments, $sheet->rotatedWords);

            if ($turnedPage === null) {
                return $sheet;
            }

            return $this->selectReadableFragmentsOfPage($turnedPage->page, NarrowTextOfPage::ofATurnedPage($turnedPage->wordsLeftOut), $pageIndex + 1)
                ->asTurnOf($sheet, $turnedPage);
        } catch (\Throwable $error) {
            // A fault in the turn must only cost the turn of its page, never the conversion.
            return $sheet->withReasonNotTurned(WordBoxShortfall::reasonOfAnUnexpectedFault($error));
        }
    }

    /**
     * Only a page that stands as on its sheet loses the furniture of its margin: on a sheet set sideways the running header
     * and the page number stand there, and they belong to the turned page. So the page is read once more without it, after
     * the turn is decided.
     *
     * @param list<ReadablePage>     $pages       with their furniture
     * @param list<DrawnPage>        $drawnPages  by page index
     * @param list<NarrowTextOfPage> $narrowTexts by page index
     *
     * @return list<ReadablePage>
     */
    private function leaveOutMarginFurniture(array $pages, array $drawnPages, array $narrowTexts, MarginFurniture $furniture): array
    {
        foreach ($pages as $pageIndex => $page) {
            $reasons = $furniture->reasonsOfPage($pageIndex);

            if ($reasons !== [] && $page->isUpright()) {
                $pages[$pageIndex] = $this->selectReadableFragmentsOfPage($drawnPages[$pageIndex], $narrowTexts[$pageIndex]->withMarginFurniture($reasons), $pageIndex + 1);
            }
        }

        return $pages;
    }

    /**
     * @param int $pdfPage the number of the page in the PDF, counted from 1
     */
    private function selectReadableFragmentsOfPage(DrawnPage $drawnPage, NarrowTextOfPage $narrowText, int $pdfPage): ReadablePage
    {
        $removedRotatedLines = [];
        $removedTexts = [];

        foreach ($narrowText->textsOfRotatedLines() as $textOfALine) {
            self::addRemovedText($removedRotatedLines, $pdfPage, $textOfALine, RemovalReason::Rotated);
        }

        [$readableFragments, $readableRawTexts] = $this->leaveOutUnreadableFragments($drawnPage, $narrowText, $pdfPage, $removedTexts);
        [$fragments, $rawTexts, $doubledTexts] = DoubledText::writeOnce($readableFragments, $readableRawTexts);

        foreach ($doubledTexts as $doubledText) {
            self::addRemovedText($removedTexts, $pdfPage, $doubledText, RemovalReason::WrittenTwice);
        }

        $page = new PageFragments($drawnPage->page->width, $drawnPage->page->height, $this->splitFusedCells($fragments, $rawTexts));

        return new ReadablePage($page, $narrowText->rotatedWords, $removedRotatedLines, $removedTexts);
    }

    /**
     * The fragments of the page without second layers and without those that have a reason to be left out. An upright
     * character without a width stays at its own place among the others, as if it had one. A watermark is listed as one
     * whatever else would keep it out, unless it is a piece of a rotated line, which is listed by its words.
     *
     * @param list<RemovedText> $removedTexts gets an entry for every fragment left out but the pieces of rotated lines
     *
     * @return array{list<TextFragment>, list<string>} the fragments and their texts as written, at the same indexes
     */
    private function leaveOutUnreadableFragments(DrawnPage $drawnPage, NarrowTextOfPage $narrowText, int $pdfPage, array &$removedTexts): array
    {
        $page = $drawnPage->page;
        $fragments = [];
        $indexesByText = [];
        $rawTexts = [];

        foreach ($page->fragments as $index => $fragment) {
            if ($narrowText->isInARotatedLine($index)) {
                continue;
            }

            $reasonOfOtherText = $narrowText->findReasonForLeavingOut($index) ?? $this->findReasonForLeavingOut($fragment, $page);
            $reason = $drawnPage->isWatermark($index) ? RemovalReason::Watermark : $reasonOfOtherText;
            $layerBelow = $reason === null ? $this->findLayerBelow($fragment, $fragments, $indexesByText[$fragment->text] ?? []) : null;

            if ($layerBelow !== null) {
                array_splice($fragments, $layerBelow, 1, [$fragments[$layerBelow]->asDrawnTwice()]);
                $reason = RemovalReason::DrawnTwice;
            }

            if ($reason !== null) {
                self::addRemovedText($removedTexts, $pdfPage, $fragment->text, $reason);

                continue;
            }

            $indexesByText[$fragment->text][] = count($fragments);
            $fragments[] = $fragment;
            $rawTexts[] = $drawnPage->rawTexts[$index];
        }

        return [$fragments, $rawTexts];
    }

    /**
     * @param list<TextFragment> $fragments
     * @param list<string>       $rawTexts  the texts of the fragments, at the same indexes, with their spaces
     *
     * @return list<TextFragment>
     */
    private function splitFusedCells(array $fragments, array $rawTexts): array
    {
        $fusedCells = new FusedCells(new AmountText($this->conventions));
        $digitWidths = DigitWidths::measure($fragments, $rawTexts);
        $cells = [];

        foreach ($fragments as $index => $fragment) {
            array_push($cells, ...$fusedCells->of($rawTexts[$index], $fragment, $digitWidths->forFragment($fragment)));
        }

        return $cells;
    }

    /**
     * A text without a visible character is not listed: the list must never make a reading fail.
     *
     * @param list<RemovedText> $removedTexts
     */
    private static function addRemovedText(array &$removedTexts, int $pdfPage, string $text, RemovalReason $reason): void
    {
        $removedText = RemovedText::tryToList($pdfPage, $text, $reason);

        if ($removedText !== null) {
            $removedTexts[] = $removedText;
        }
    }

    /**
     * Why upright text is left out, or null when it is read. Rotated text is named before (NarrowTextOfPage): pdftohtml
     * places it far outside the page, and it is lost there because it is rotated, not because it does not belong to the
     * page.
     */
    private function findReasonForLeavingOut(TextFragment $fragment, PageFragments $page): ?RemovalReason
    {
        $reasonOutside = $this->findReasonForLyingOutside($fragment, $page);

        if ($reasonOutside !== null) {
            return $reasonOutside;
        }

        return $fragment->height <= self::MAX_UNREADABLE_HEIGHT ? RemovalReason::UnreadablySmall : null;
    }

    /**
     * Some documents draw every text twice, to make it look heavier or for a shadow: it would be read twice.
     *
     * @param list<TextFragment> $fragments the fragments of the page read so far
     * @param list<int>          $indexes   those of them that have the text of the fragment
     *
     * @return ?int the index of the fragment that the given one is drawn over, null when it is a text of its own
     */
    private function findLayerBelow(TextFragment $fragment, array $fragments, array $indexes): ?int
    {
        foreach ($indexes as $index) {
            if (abs($fragments[$index]->top - $fragment->top) <= self::MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS
                && abs($fragments[$index]->left - $fragment->left) <= self::MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS) {
                return $index;
            }
        }

        return null;
    }

    /**
     * pdftohtml places rotated text (street names on a map) far outside the page; nobody sees it there, and as lines
     * it would only be noise. So is a tab at the right edge of the page that the edge cuts off (a department's
     * abbreviation, set sideways in the margin): in the text of the page it would stand inside a sentence or a table row.
     * A page without a size (the width is 0 in old test input) keeps everything.
     */
    private function findReasonForLyingOutside(TextFragment $fragment, PageFragments $page): ?RemovalReason
    {
        if ($page->width <= 0.0 || $page->height <= 0.0) {
            return null;
        }

        if ($fragment->right <= 0.0 || $fragment->left >= $page->width || $fragment->top + $fragment->height <= 0.0 || $fragment->top >= $page->height) {
            return RemovalReason::OutsideThePage;
        }

        $isATabCutByTheRightEdge = $fragment->left >= self::MIN_SHARE_OF_THE_WIDTH_FOR_A_TAB_AT_THE_EDGE * $page->width && $fragment->right > $page->width;

        return $isATabCutByTheRightEdge ? RemovalReason::TabCutByThePageEdge : null;
    }

    /**
     * @param array<string, float> $fontSizes
     */
    private function readFragment(\DOMElement $element, array $fontSizes): ?TextFragment
    {
        $raw = $element->textContent;
        $text = trim((string) preg_replace(TextFragment::WHITE_SPACE_RUN, ' ', $raw));

        if ($text === '') {
            return null;
        }

        $left = (float) $element->getAttribute('left');
        $drawnText = (string) preg_replace('/' . TextFragment::WHITE_SPACE_CHARACTER . '/u', ' ', $raw);

        return new TextFragment(
            $text,
            preg_match('/^' . TextFragment::WHITE_SPACE_CHARACTER . '/u', $raw) === 1,
            preg_match('/' . TextFragment::WHITE_SPACE_CHARACTER . '$/u', $raw) === 1,
            (float) $element->getAttribute('top'),
            $left,
            $left + (float) $element->getAttribute('width'),
            (float) $element->getAttribute('height'),
            $fontSizes[$element->getAttribute('font')] ?? 0.0,
            // One <b> or <i> anywhere in the fragment marks the whole fragment (pdftohtml wraps whole runs).
            $element->getElementsByTagName('b')->length > 0,
            $element->getElementsByTagName('i')->length > 0,
            drawnText: $drawnText === $text ? '' : $drawnText,
        );
    }

    /**
     * The fragments of a row from left to right become runs: a fragment that touches the one before it, or a footnote
     * marker, continues the run, every other fragment starts a new one. The text of the line is the texts of the runs,
     * separated by single spaces. A number that starts at the left edge of a column of text cells starts a cell of its
     * own (the paragraph number of a synopsis), it is no footnote marker of the word before it. In a grid of amounts the
     * text of another cell starts a run of its own, also when it touches the one before.
     *
     * @param non-empty-list<TextFragment> $row
     * @param Region|null                  $cells the region of cells the row lies in
     */
    private function lineOfRow(array $row, ?Region $cells = null): LayoutLine
    {
        usort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

        $textCellEdges = $cells === null ? [] : array_map(static fn(array $column): float => $column['left'], $cells->columns);
        $mainFragment = $this->fragmentOfTheMainHeight($row);
        /** @var list<array{text: string, left: float, right: float, bold: bool, italic: bool, isMarginReference: bool, parts: non-empty-list<EmphasisPart>, pieces: non-empty-list<RunPiece>, charactersBySize: array<string, int>}> $runs */
        $runs = [];
        $previous = null;
        $characterCountByStyle = [];

        foreach ($row as $fragment) {
            $besideFragment = $this->findFragmentBeside($fragment, $row) ?? $mainFragment;
            $isRaisedNumber = !$fragment->isMarginReference && $this->isFootnoteMarker($fragment, $besideFragment, $mainFragment) && !$this->isExponentOfAUnit($fragment, $previous);
            $isMarker = $isRaisedNumber && !$this->startsAtAnEdge($fragment, $textCellEdges);
            $piece = $isMarker ? $this->encodedMarkers($fragment->text) : $fragment->text;

            // A marker belongs to the word before it, even when pdftohtml leaves a gap.
            if ($previous === null || (!$isMarker && ($fragment->isMarginReference || !$previous->isWrittenTogetherWith($fragment) || $this->liesBeyondABorder($previous, $fragment, $cells)))) {
                $runs[] = ['text' => $piece, 'left' => $fragment->left, 'right' => $fragment->right, 'bold' => $fragment->bold, 'italic' => $fragment->italic, 'isMarginReference' => $fragment->isMarginReference, 'parts' => [new EmphasisPart($piece, $fragment->bold, $fragment->italic)], 'pieces' => [], 'charactersBySize' => []];
            } else {
                $last = array_key_last($runs);
                $runs[$last]['text'] .= $piece;
                $runs[$last]['right'] = max($runs[$last]['right'], $fragment->right);

                if ($isMarker) {
                    // A footnote marker is written with the part before it.
                    $before = array_pop($runs[$last]['parts']);
                    $runs[$last]['parts'][] = new EmphasisPart($before->text . $piece, $before->bold, $before->italic);
                } else {
                    $runs[$last]['bold'] = $runs[$last]['bold'] && $fragment->bold;
                    $runs[$last]['italic'] = $runs[$last]['italic'] && $fragment->italic;
                    $runs[$last]['parts'][] = new EmphasisPart($piece, $fragment->bold, $fragment->italic);
                }
            }

            $last = array_key_last($runs);
            $runs[$last]['pieces'][] = new RunPiece($piece, $fragment->left, $fragment->right, $fragment->drawnText, $isRaisedNumber);

            if (!$isMarker) {
                $runs[$last]['charactersBySize'][(string) $fragment->fontSize] = ($runs[$last]['charactersBySize'][(string) $fragment->fontSize] ?? 0) + mb_strlen($fragment->text);
                $style = $this->styleKeyOf($fragment);
                $characterCountByStyle[$style] = ($characterCountByStyle[$style] ?? 0) + mb_strlen($fragment->text);
            }

            $previous = $fragment;
        }

        $dominantStyle = $this->dominantStyleOf($characterCountByStyle, $mainFragment);
        [$fontSize, $bold] = explode('|', $dominantStyle);
        $layoutRuns = array_map(
            fn(array $run): LayoutRun => new LayoutRun($run['text'], $run['left'], $run['right'], $run['bold'], $run['italic'], $run['isMarginReference'], EmphasisPart::mergedIfStyled($run['parts']), $this->mostFrequentSizeOf($run['charactersBySize']), RunPiece::unlessTheyAreTheRun($run['pieces'])),
            $runs,
        );

        return new LayoutLine(
            implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $layoutRuns)),
            (float) $fontSize,
            $bold === '1',
            min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row)),
            $row[0]->left,
            max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $row)),
            max(array_map(static fn(TextFragment $fragment): float => $fragment->height, $row)),
            $layoutRuns,
        );
    }

    /**
     * @param non-empty-list<TextFragment> $row
     * @param list<Region>                 $regions the regions of the page
     *
     * @return Region|null the region of text cells or grid of amounts the row lies in
     */
    private function findCellRegionAt(array $row, array $regions): ?Region
    {
        $top = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));

        foreach ($regions as $region) {
            if (($region->kind === RegionKind::TextCells || $region->kind === RegionKind::AmountGrid)
                && $top >= $region->top - TextCellMeasures::REGION_TOP_TOLERANCE_IN_PIXELS && $top <= $region->bottom) {
                return $region;
            }
        }

        return null;
    }

    /**
     * Whether a drawn border of a grid of amounts lies between the middles of the two texts.
     */
    private function liesBeyondABorder(TextFragment $previous, TextFragment $next, ?Region $cells): bool
    {
        $grid = $cells?->amountGrid;

        if ($grid === null) {
            return false;
        }

        return array_any(array_keys($grid->borders), static fn(int $column): bool => $grid->columns[$column]['right'] > ($previous->left + $previous->right) / 2
            && $grid->columns[$column]['right'] < ($next->left + $next->right) / 2
            && $grid->isBorderDrawn($column, $next->centerHeight()));
    }

    /**
     * @param list<float> $edges
     */
    private function startsAtAnEdge(TextFragment $fragment, array $edges): bool
    {
        foreach ($edges as $edge) {
            if (abs($fragment->left - $edge) <= TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                return true;
            }
        }

        return false;
    }

    /**
     * The style (size and weight) with the most characters; the first one wins a tie. A row of nothing but markers has
     * no counts, its main fragment gives the style.
     *
     * @param array<string, int> $characterCountByStyle
     */
    private function dominantStyleOf(array $characterCountByStyle, TextFragment $mainFragment): string
    {
        $dominantStyle = $this->styleKeyOf($mainFragment);
        $mostCharacters = -1;

        foreach ($characterCountByStyle as $style => $characters) {
            if ($characters > $mostCharacters) {
                $mostCharacters = $characters;
                $dominantStyle = (string) $style;
            }
        }

        return $dominantStyle;
    }

    /**
     * The first fragment of the height that carries the most characters of the row: the running text, not a marker.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function fragmentOfTheMainHeight(array $row): TextFragment
    {
        $byHeight = [];

        foreach ($row as $fragment) {
            $heightKey = (string) $fragment->height;
            $byHeight[$heightKey] ??= ['characters' => 0, 'first' => $fragment];
            $byHeight[$heightKey]['characters'] += mb_strlen($fragment->text);
        }

        $mainFragment = $row[0];
        $mostCharacters = -1;

        // The first height with the most characters wins a tie.
        foreach ($byHeight as $height) {
            if ($height['characters'] > $mostCharacters) {
                $mostCharacters = $height['characters'];
                $mainFragment = $height['first'];
            }
        }

        return $mainFragment;
    }

    /**
     * A number of one to three digits, or a list of ascending ones ("2, 3", at most MAX_NOTES_IN_A_MARKER_LIST), clearly
     * lower than the main text of its row and raised above the middle of it.
     * A number of the same size (a year, a page number) or a lowered one (CO2) stays text.
     */
    private function isFootnoteMarker(TextFragment $fragment, TextFragment $besideFragment, TextFragment $mainFragment): bool
    {
        return $this->isListOfAscendingNumbers($fragment->text)
            && (($fragment->height < self::MARKER_HEIGHT_SHARE * $mainFragment->height && $fragment->centerHeight() < $mainFragment->centerHeight())
                || ($fragment->height < self::MARKER_HEIGHT_SHARE * $besideFragment->height && $fragment->centerHeight() < $besideFragment->centerHeight()));
    }

    /**
     * The fragment of the row that the number stands against: it reaches the number's left edge and its middle is nearest
     * to the number's. In a header of several lines the first fragment of the main height is a line above the number.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function findFragmentBeside(TextFragment $fragment, array $row): ?TextFragment
    {
        $beside = array_filter($row, static fn(TextFragment $other): bool => $other !== $fragment
            && $other->left < $fragment->left
            && $other->right >= $fragment->left - TextFragment::GLUE_GAP_IN_PIXELS
            && $other->height > $fragment->height);

        if ($beside === []) {
            return null;
        }

        usort($beside, static fn(TextFragment $a, TextFragment $b): int => abs($a->centerHeight() - $fragment->centerHeight()) <=> abs($b->centerHeight() - $fragment->centerHeight()));

        return $beside[0];
    }

    private function isExponentOfAUnit(TextFragment $fragment, ?TextFragment $previous): bool
    {
        return $previous !== null
            && preg_match(self::EXPONENT_TEXT_PATTERN, $fragment->text) === 1
            && preg_match(self::UNIT_SYMBOL_PATTERN, $previous->text) === 1;
    }

    /**
     * "2, 3": one to three numbers of one to three digits, each higher than the one before (the notes of a label stand in
     * the order of their numbers). A list of years, a date or a count such as "4, 3" is no list of markers.
     */
    private function isListOfAscendingNumbers(string $text): bool
    {
        if (preg_match(self::MARKER_TEXT_PATTERN, $text) !== 1) {
            return false;
        }

        $numbers = array_map('intval', explode(', ', $text));
        $sorted = array_values(array_unique($numbers));
        sort($sorted);

        return count($numbers) <= self::MAX_NOTES_IN_A_MARKER_LIST && $sorted === $numbers;
    }

    /** The markers of a raised text of numbers, separated as they were printed ("2, 3" gives marker 2, a comma and marker 3). */
    private function encodedMarkers(string $text): string
    {
        return implode(', ', array_map(static fn(string $number): string => FootnoteMarker::encode((int) $number), explode(', ', $text)));
    }

    /**
     * @param array<string, int> $charactersBySize the number of characters of a run per font size
     */
    private function mostFrequentSizeOf(array $charactersBySize): float
    {
        return $charactersBySize === [] ? 0.0 : (float) array_search(max($charactersBySize), $charactersBySize, true);
    }

    /** Groups the fragments of a row by font size and boldness; separate from LayoutLine::styleKey(), which works on finished lines. */
    private function styleKeyOf(TextFragment $fragment): string
    {
        return $fragment->fontSize . '|' . ($fragment->bold ? 1 : 0);
    }

    /**
     * @return list<OutlineEntry>
     */
    private function readOutline(\DOMElement $outline, int $depth): array
    {
        $entries = [];

        foreach ($outline->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            if ($child->nodeName === 'item' && $child->hasAttribute('page')) {
                $title = trim((string) preg_replace(TextFragment::WHITE_SPACE_RUN, ' ', $child->textContent));
                $entries[] = new OutlineEntry($title, (int) $child->getAttribute('page'), $depth);
            } elseif ($child->nodeName === 'outline') {
                array_push($entries, ...$this->readOutline($child, $depth + 1));
            }
        }

        return $entries;
    }
}
