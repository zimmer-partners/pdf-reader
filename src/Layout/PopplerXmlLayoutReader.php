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
    /** Whitespace including the non-breaking space. */
    private const WHITESPACE_CHARACTER = '[\s\x{00A0}]';

    private const WHITESPACE_RUN = '/' . self::WHITESPACE_CHARACTER . '+/u';

    /** Fragments closer than this and without a space between them are written together ("Studien" + "gang"). */
    private const GLUE_GAP_PIXELS = 2.0;

    /** A footnote marker is lower than this share of the height that carries most characters of its row (8 beside 10 pixels is one). */
    private const MARKER_HEIGHT_SHARE = 0.85;

    /** A raised "2" or "3" right behind a length symbol is the exponent of a unit (m2, km3), however small and high it is set. */
    private const EXPONENT_TEXT_PATTERN = '/^[23]$/';

    /** The length symbols that carry an exponent, as a word of their own (the end of "Gremium" is no unit). */
    private const UNIT_SYMBOL_PATTERN = '/(?<!\p{L})(?:km|cm|dm|mm|m)$/u';

    /** A letter is wider than this share of the height of its fragment; rotated text is far below it. */
    private const MIN_LETTER_WIDTH_SHARE = 0.15;

    /** Text that starts in the outer tenth of the page and runs over its right edge is a tab at the edge, cut off by the page. */
    private const float MIN_SHARE_OF_THE_WIDTH_FOR_A_TAB_AT_THE_EDGE = 0.9;

    /** Text this high (pixels at zoom 1.5, about 3 points) or lower is the lettering of a drawing, nobody reads it. */
    private const MAX_UNREADABLE_HEIGHT = 5.0;

    /** The same text at most this far to the side and up or down is drawn twice, not written twice. */
    private const MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS = 2.0;

    /** The text of a raised fragment that is a footnote marker: one number, or a list of them ("2, 3" for two notes). */
    private const MARKER_TEXT_PATTERN = '/^\d{1,3}(?:, \d{1,3})*$/';

    /** A raised list names at most this many notes (the corpora hold two); more is a row of other numbers. */
    private const MAX_NOTES_IN_A_MARKER_LIST = 3;

    /**
     * @param Conventions $conventions what an amount is (the thousands separators of the profile) and how a page number
     *                                 is written; the column analysis and the page number analysis use them
     */
    public function __construct(private readonly Conventions $conventions = new Conventions()) {}

    /**
     * The columns of every page and of the whole document are measured (ColumnAnalysis) before the lines are built.
     * The pages that have candidate columns (a gutter in a region of text columns or an
     * unclear one, or a region of text cells), text side by side (TextBesideText) or many amounts (AmountPages) can have
     * their drawn rules read; a page of a double-page spread only for candidate columns:
     * $readRules gets their page indexes, once, and only when there is at least one; and once more for the pages after a
     * drawn grid that it did not get, whose box at the top may go on the grid.
     *
     * @param (\Closure(non-empty-list<int>): (array<int, PageRules>|RulesShortfall))|null $readRules the rules by page index, or
     *                                                                                  why there are none (all or nothing)
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    public function read(string $xml, ?\Closure $readRules = null): PdfLayout
    {
        [$fragmentPages, $outline, $removedTexts] = $this->readDocument($xml);
        $regionsOfPages = new ColumnAnalysis($this->conventions)->analyse($fragmentPages);
        $shortfall = null;
        $rulesOfPages = [];
        $candidatePages = $this->findPagesThatNeedRules($fragmentPages, $regionsOfPages);

        if ($readRules !== null && $candidatePages !== []) {
            $rules = $readRules($candidatePages);
            $shortfall = $rules instanceof RulesShortfall ? $rules : null;
            $rulesOfPages = is_array($rules) ? $rules : [];
            $refinedRegions = $this->refineByRules($fragmentPages, $regionsOfPages, $rulesOfPages);
            $followingPages = $this->findUndrawnPagesAfterGrids($refinedRegions, $rulesOfPages);

            if ($shortfall === null && $followingPages !== []) {
                $rules = $readRules($followingPages);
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

        return new PdfLayout($pages, $outline, pageNumberingScheme: $pageNumberingScheme, textFrames: $textFrames, columnRegions: $regionsOfPages, ruledLinesShortfall: $shortfall, removedTexts: $removedTexts);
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
     * The fragments of each page in the order of the document, before the lines are built.
     *
     * @return list<PageFragments>
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    public function readFragments(string $xml): array
    {
        return $this->readDocument($xml)[0];
    }

    /**
     * @return array{list<PageFragments>, list<OutlineEntry>, list<RemovedText>} the fragments of the pages, the outline,
     *                                                                         and the texts left out, page by page
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    private function readDocument(string $xml): array
    {
        $cleaned = $this->withoutInvalidCharacters($xml);

        if (trim($cleaned) === '') {
            throw new TextExtractionFailedException('pdftohtml did not produce readable XML');
        }

        $document = new \DOMDocument();
        $previousErrorHandling = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($cleaned, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorHandling);

        $root = $document->documentElement;

        if (!$loaded || $root === null || $root->nodeName !== 'pdf2xml') {
            throw new TextExtractionFailedException('pdftohtml did not produce readable XML');
        }

        // Real pdftohtml output only references pdf2xml.dtd; own entity definitions would allow expansion attacks.
        if (trim((string) $document->doctype?->internalSubset) !== '') {
            throw new TextExtractionFailedException('pdftohtml produced XML with its own entity definitions');
        }

        $fontSizes = [];
        $pages = [];
        $outline = [];
        $removedTexts = [];

        foreach ($root->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            if ($node->nodeName === 'page') {
                [$pages[], $removedOfPage] = $this->readPageFragments($node, $fontSizes, count($pages) + 1);
                array_push($removedTexts, ...$removedOfPage);
            } elseif ($node->nodeName === 'outline') {
                array_push($outline, ...$this->readOutline($node, 1));
            }
        }

        return [$pages, $outline, $removedTexts];
    }

    private function withoutInvalidCharacters(string $xml): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($xml));
    }

    /**
     * @param array<string, float> $fontSizes the sizes of the fonts seen so far, by font id (ids are global in the document)
     * @param int                  $pdfPage   the number of the page in the PDF, counted from 1
     *
     * @return array{PageFragments, list<RemovedText>} the fragments of the page and the texts left out
     */
    private function readPageFragments(\DOMElement $page, array &$fontSizes, int $pdfPage): array
    {
        $fragments = [];
        $indexesByText = [];
        $rawTexts = [];
        $removedTexts = [];

        foreach ($page->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            if ($child->nodeName === 'fontspec') {
                $fontSizes[$child->getAttribute('id')] = (float) $child->getAttribute('size');
            } elseif ($child->nodeName === 'text') {
                $fragment = $this->readFragment($child, $fontSizes);

                if ($fragment === null) {
                    continue;
                }

                $reason = $this->findReasonForLeavingOut($fragment, $page);

                if ($reason !== null) {
                    self::addRemovedText($removedTexts, $pdfPage, $fragment->text, $reason);
                } else {
                    $layerBelow = $this->findLayerBelow($fragment, $fragments, $indexesByText[$fragment->text] ?? []);

                    if ($layerBelow !== null) {
                        array_splice($fragments, $layerBelow, 1, [$fragments[$layerBelow]->asDrawnTwice()]);
                        self::addRemovedText($removedTexts, $pdfPage, $fragment->text, RemovalReason::DrawnTwice);
                    } else {
                        $indexesByText[$fragment->text][] = count($fragments);
                        $fragments[] = $fragment;
                        $rawTexts[] = $child->textContent;
                    }
                }
            }
        }

        [$fragments, $rawTexts, $doubledTexts] = DoubledText::writeOnce($fragments, $rawTexts);

        foreach ($doubledTexts as $doubledText) {
            self::addRemovedText($removedTexts, $pdfPage, $doubledText, RemovalReason::WrittenTwice);
        }

        $fusedCells = new FusedCells(new AmountText($this->conventions));
        $digitWidths = DigitWidths::measure($fragments, $rawTexts);
        $cells = [];

        foreach ($fragments as $index => $fragment) {
            array_push($cells, ...$fusedCells->of($rawTexts[$index], $fragment, $digitWidths->forFragment($fragment)));
        }

        return [new PageFragments((float) $page->getAttribute('width'), (float) $page->getAttribute('height'), $cells), $removedTexts];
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
     * Why a fragment is left out, or null when it is read. Rotated text is named first: pdftohtml places it far
     * outside the page, and it is lost there because it is rotated, not because it does not belong to the page.
     */
    private function findReasonForLeavingOut(TextFragment $fragment, \DOMElement $page): ?RemovalReason
    {
        if ($this->isRotated($fragment)) {
            return RemovalReason::Rotated;
        }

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
    private function findReasonForLyingOutside(TextFragment $fragment, \DOMElement $page): ?RemovalReason
    {
        $width = (float) $page->getAttribute('width');
        $height = (float) $page->getAttribute('height');

        if ($width <= 0.0 || $height <= 0.0) {
            return null;
        }

        if ($fragment->right <= 0.0 || $fragment->left >= $width || $fragment->top + $fragment->height <= 0.0 || $fragment->top >= $height) {
            return RemovalReason::OutsideThePage;
        }

        $isATabCutByTheRightEdge = $fragment->left >= self::MIN_SHARE_OF_THE_WIDTH_FOR_A_TAB_AT_THE_EDGE * $width && $fragment->right > $width;

        return $isATabCutByTheRightEdge ? RemovalReason::TabCutByThePageEdge : null;
    }

    /**
     * Rotated text (street names on a map) comes as letters about one pixel wide: a normal letter is at least a
     * fifth of its height wide.
     */
    private function isRotated(TextFragment $fragment): bool
    {
        return $fragment->height > 0.0 && ($fragment->right - $fragment->left) < self::MIN_LETTER_WIDTH_SHARE * $fragment->height * mb_strlen($fragment->text);
    }

    /**
     * @param array<string, float> $fontSizes
     */
    private function readFragment(\DOMElement $element, array $fontSizes): ?TextFragment
    {
        $raw = $element->textContent;
        $text = trim((string) preg_replace(self::WHITESPACE_RUN, ' ', $raw));

        if ($text === '') {
            return null;
        }

        $left = (float) $element->getAttribute('left');

        return new TextFragment(
            $text,
            preg_match('/^' . self::WHITESPACE_CHARACTER . '/u', $raw) === 1,
            preg_match('/' . self::WHITESPACE_CHARACTER . '$/u', $raw) === 1,
            (float) $element->getAttribute('top'),
            $left,
            $left + (float) $element->getAttribute('width'),
            (float) $element->getAttribute('height'),
            $fontSizes[$element->getAttribute('font')] ?? 0.0,
            // One <b> or <i> anywhere in the fragment marks the whole fragment (pdftohtml wraps whole runs).
            $element->getElementsByTagName('b')->length > 0,
            $element->getElementsByTagName('i')->length > 0,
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
        /** @var list<array{text: string, left: float, right: float, bold: bool, italic: bool, isMarginReference: bool, parts: non-empty-list<EmphasisPart>, charactersBySize: array<string, int>}> $runs */
        $runs = [];
        $previous = null;
        $characterCountByStyle = [];

        foreach ($row as $fragment) {
            $besideFragment = $this->findFragmentBeside($fragment, $row) ?? $mainFragment;
            $isMarker = !$fragment->isMarginReference && $this->isFootnoteMarker($fragment, $besideFragment, $mainFragment) && !$this->isExponentOfAUnit($fragment, $previous) && !$this->startsAtAnEdge($fragment, $textCellEdges);
            $piece = $isMarker ? $this->encodedMarkers($fragment->text) : $fragment->text;

            // A marker belongs to the word before it, even when pdftohtml leaves a gap.
            if ($previous === null || (!$isMarker && ($fragment->isMarginReference || !$this->touch($previous, $fragment) || $this->liesBeyondABorder($previous, $fragment, $cells)))) {
                $runs[] = ['text' => $piece, 'left' => $fragment->left, 'right' => $fragment->right, 'bold' => $fragment->bold, 'italic' => $fragment->italic, 'isMarginReference' => $fragment->isMarginReference, 'parts' => [new EmphasisPart($piece, $fragment->bold, $fragment->italic)], 'charactersBySize' => []];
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

            if (!$isMarker) {
                $last = array_key_last($runs);
                $runs[$last]['charactersBySize'][(string) $fragment->fontSize] = ($runs[$last]['charactersBySize'][(string) $fragment->fontSize] ?? 0) + mb_strlen($fragment->text);
                $style = $this->styleKeyOf($fragment);
                $characterCountByStyle[$style] = ($characterCountByStyle[$style] ?? 0) + mb_strlen($fragment->text);
            }

            $previous = $fragment;
        }

        $dominantStyle = $this->dominantStyleOf($characterCountByStyle, $mainFragment);
        [$fontSize, $bold] = explode('|', $dominantStyle);
        $layoutRuns = array_map(
            fn(array $run): LayoutRun => new LayoutRun($run['text'], $run['left'], $run['right'], $run['bold'], $run['italic'], $run['isMarginReference'], EmphasisPart::mergedIfStyled($run['parts']), $this->mostFrequentSizeOf($run['charactersBySize'])),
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
            && $other->right >= $fragment->left - self::GLUE_GAP_PIXELS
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

    private function touch(TextFragment $previous, TextFragment $next): bool
    {
        return !$previous->spaceAfter
            && !$next->spaceBefore
            && $next->left - $previous->right < self::GLUE_GAP_PIXELS;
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
                $title = trim((string) preg_replace(self::WHITESPACE_RUN, ' ', $child->textContent));
                $entries[] = new OutlineEntry($title, (int) $child->getAttribute('page'), $depth);
            } elseif ($child->nodeName === 'outline') {
                array_push($entries, ...$this->readOutline($child, $depth + 1));
            }
        }

        return $entries;
    }
}
