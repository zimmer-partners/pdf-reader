<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\Conventions;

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

    /** A footnote marker is lower than this share of the height that carries most characters of its row. */
    private const MARKER_HEIGHT_SHARE = 0.8;

    /** A letter is wider than this share of the height of its fragment; rotated text is far below it. */
    private const MIN_LETTER_WIDTH_SHARE = 0.15;

    /** Text this high (pixels at zoom 1.5, about 3 points) or lower is the lettering of a drawing, nobody reads it. */
    private const MAX_UNREADABLE_HEIGHT = 5.0;

    private const MARKER_TEXT_PATTERN = '/^\d{1,3}$/';

    /**
     * @param ColumnReading $columnReading Splitter cuts a row at a gutter that looks like the gutter of running text
     *                                     (as in release 1.0.0), Measured cuts only where ColumnAnalysis measured text
     *                                     columns and reads the halves of double-page spreads one after the other
     * @param Conventions $conventions what an amount is (the thousands separators of the profile) and how a page number
     *                                 is written; the measured column reading and the page number analysis use them
     */
    public function __construct(
        private readonly ColumnReading $columnReading = ColumnReading::Splitter,
        private readonly Conventions $conventions = new Conventions(),
    ) {}

    /**
     * With the measured reading, the pages that have candidate columns (a gutter in a region of text columns or an
     * unclear one, or a region of text cells; not the pages of a double-page spread) can have their drawn rules read:
     * $readRules gets their page indexes, once, and only when there is at least one.
     *
     * @param (\Closure(non-empty-list<int>): (array<int, PageRules>|RulesShortfall))|null $readRules the rules by page index, or
     *                                                                                  why there are none (all or nothing)
     *
     * @throws TextExtractionFailedException when the XML cannot be read
     */
    public function read(string $xml, ?\Closure $readRules = null): PdfLayout
    {
        [$fragmentPages, $outline] = $this->readDocument($xml);
        $regionsOfPages = $this->columnReading === ColumnReading::Measured ? new ColumnAnalysis($this->conventions)->analyse($fragmentPages) : [];
        $shortfall = null;
        $rulesOfPages = [];
        $candidatePages = $this->findPagesThatNeedRules($regionsOfPages);

        if ($readRules !== null && $candidatePages !== []) {
            $rules = $readRules($candidatePages);
            $shortfall = $rules instanceof RulesShortfall ? $rules : null;
            $rulesOfPages = is_array($rules) ? $rules : [];
            $regionsOfPages = $this->refineByRules($fragmentPages, $regionsOfPages, $rulesOfPages);
        }

        $pages = [];
        $pagesOfLines = $this->cutAtGridRules($fragmentPages, $regionsOfPages, $rulesOfPages);
        $marginLabelIds = $regionsOfPages === [] ? [] : PageMarginLabels::findIdsOfRecurringLabels($fragmentPages);

        foreach ($pagesOfLines as $index => $page) {
            $rows = isset($regionsOfPages[$index])
                ? MeasuredRows::of($page, $regionsOfPages[$index], $marginLabelIds)
                : (new ColumnBandSplitter())->split(FragmentRows::of($page->fragments));
            $regions = $regionsOfPages[$index] ?? [];
            $lines = array_map(fn(array $row): LayoutLine => $this->lineOfRow($row, $this->findTextCellEdgesAt($row, $regions)), $rows);
            $pages[] = new LayoutPage($page->height, $lines, $page->width);
        }

        $textFrames = new TextFrameAnalysis($this->conventions)->analyse($fragmentPages);
        $pageNumberingScheme = new PageNumberAnalysis($this->conventions)->analyse($fragmentPages, $textFrames);

        return new PdfLayout($pages, $outline, pageNumberingScheme: $pageNumberingScheme, textFrames: $textFrames, columnRegions: $regionsOfPages, ruledLinesShortfall: $shortfall);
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
        $refiner = new RuledGridRefiner();

        return array_map(
            static fn(int $pageIndex, array $regions): array => isset($rulesOfPages[$pageIndex])
                ? $refiner->refine($fragmentPages[$pageIndex], $regions, $rulesOfPages[$pageIndex])
                : $regions,
            array_keys($regionsOfPages),
            $regionsOfPages,
        );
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
     * @param list<list<Region>> $regionsOfPages
     *
     * @return list<int> the indexes of the pages with candidate columns
     */
    private function findPagesThatNeedRules(array $regionsOfPages): array
    {
        $pageIndexes = [];

        foreach ($regionsOfPages as $pageIndex => $regions) {
            foreach ($regions as $region) {
                $isCandidate = $region->half === null && $region->kind !== RegionKind::Table && ($region->kind === RegionKind::TextCells || count($region->columns) > 1);

                if ($isCandidate) {
                    $pageIndexes[] = $pageIndex;
                    break;
                }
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
     * @return array{list<PageFragments>, list<OutlineEntry>}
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

        foreach ($root->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }

            if ($node->nodeName === 'page') {
                $pages[] = $this->readPageFragments($node, $fontSizes);
            } elseif ($node->nodeName === 'outline') {
                array_push($outline, ...$this->readOutline($node, 1));
            }
        }

        return [$pages, $outline];
    }

    private function withoutInvalidCharacters(string $xml): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($xml));
    }

    /**
     * @param array<string, float> $fontSizes the sizes of the fonts seen so far, by font id (ids are global in the document)
     */
    private function readPageFragments(\DOMElement $page, array &$fontSizes): PageFragments
    {
        $fragments = [];

        foreach ($page->childNodes as $child) {
            if (!$child instanceof \DOMElement) {
                continue;
            }

            if ($child->nodeName === 'fontspec') {
                $fontSizes[$child->getAttribute('id')] = (float) $child->getAttribute('size');
            } elseif ($child->nodeName === 'text') {
                $fragment = $this->readFragment($child, $fontSizes);

                if ($fragment !== null && !$this->liesOutside($fragment, $page) && !$this->isRotated($fragment) && $fragment->height > self::MAX_UNREADABLE_HEIGHT) {
                    $fragments[] = $fragment;
                }
            }
        }

        return new PageFragments((float) $page->getAttribute('width'), (float) $page->getAttribute('height'), $fragments);
    }

    /**
     * pdftohtml places rotated text (street names on a map) far outside the page; nobody sees it there, and as lines
     * it would only be noise. A page without a size (the width is 0 in old test input) keeps everything.
     */
    private function liesOutside(TextFragment $fragment, \DOMElement $page): bool
    {
        $width = (float) $page->getAttribute('width');
        $height = (float) $page->getAttribute('height');

        if ($width <= 0.0 || $height <= 0.0) {
            return false;
        }

        return $fragment->right <= 0.0 || $fragment->left >= $width || $fragment->top + $fragment->height <= 0.0 || $fragment->top >= $height;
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
     * own (the paragraph number of a synopsis), it is no footnote marker of the word before it.
     *
     * @param non-empty-list<TextFragment> $row
     * @param list<float>                  $textCellEdges the left edges of the columns of the text cell region the row lies in
     */
    private function lineOfRow(array $row, array $textCellEdges = []): LayoutLine
    {
        usort($row, static fn(TextFragment $a, TextFragment $b): int => $a->left <=> $b->left);

        $mainFragment = $this->fragmentOfTheMainHeight($row);
        /** @var list<array{text: string, left: float, right: float, bold: bool, italic: bool, isMarginReference: bool}> $runs */
        $runs = [];
        $previous = null;
        $characterCountByStyle = [];

        foreach ($row as $fragment) {
            $isMarker = !$fragment->isMarginReference && $this->isFootnoteMarker($fragment, $mainFragment) && !$this->startsAtAnEdge($fragment, $textCellEdges);
            $piece = $isMarker ? FootnoteMarker::encode((int) $fragment->text) : $fragment->text;

            // A marker belongs to the word before it, even when pdftohtml leaves a gap.
            if ($previous === null || (!$isMarker && ($fragment->isMarginReference || !$this->touch($previous, $fragment)))) {
                $runs[] = ['text' => $piece, 'left' => $fragment->left, 'right' => $fragment->right, 'bold' => $fragment->bold, 'italic' => $fragment->italic, 'isMarginReference' => $fragment->isMarginReference];
            } else {
                $last = array_key_last($runs);
                $runs[$last]['text'] .= $piece;
                $runs[$last]['right'] = max($runs[$last]['right'], $fragment->right);

                if (!$isMarker) {
                    $runs[$last]['bold'] = $runs[$last]['bold'] && $fragment->bold;
                    $runs[$last]['italic'] = $runs[$last]['italic'] && $fragment->italic;
                }
            }

            if (!$isMarker) {
                $style = $this->styleKeyOf($fragment);
                $characterCountByStyle[$style] = ($characterCountByStyle[$style] ?? 0) + mb_strlen($fragment->text);
            }

            $previous = $fragment;
        }

        $dominantStyle = (string) array_search(max($characterCountByStyle), $characterCountByStyle, true);
        [$fontSize, $bold] = explode('|', $dominantStyle);
        $layoutRuns = array_map(
            static fn(array $run): LayoutRun => new LayoutRun($run['text'], $run['left'], $run['right'], $run['bold'], $run['italic'], $run['isMarginReference']),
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
     * @return list<float> the left edges of the columns of the text cell region the row lies in; none for a row elsewhere
     */
    private function findTextCellEdgesAt(array $row, array $regions): array
    {
        $top = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));

        foreach ($regions as $region) {
            if ($region->kind === RegionKind::TextCells && $top >= $region->top - TextCellMeasures::REGION_TOP_TOLERANCE_IN_PIXELS && $top <= $region->bottom) {
                return array_map(static fn(array $column): float => $column['left'], $region->columns);
            }
        }

        return [];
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
     * The first fragment of the height that carries the most characters of the row: the running text, not a marker.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function fragmentOfTheMainHeight(array $row): TextFragment
    {
        $charactersByHeight = [];
        $firstFragmentByHeight = [];

        foreach ($row as $fragment) {
            $heightKey = (string) $fragment->height;
            $charactersByHeight[$heightKey] = ($charactersByHeight[$heightKey] ?? 0) + mb_strlen($fragment->text);
            $firstFragmentByHeight[$heightKey] ??= $fragment;
        }

        return $firstFragmentByHeight[(string) array_search(max($charactersByHeight), $charactersByHeight, true)];
    }

    /**
     * A number of one to three digits, clearly lower than the main text of its row and raised above the middle of it.
     * A number of the same size (a year, a page number) or a lowered one (CO2) stays text.
     */
    private function isFootnoteMarker(TextFragment $fragment, TextFragment $mainFragment): bool
    {
        return preg_match(self::MARKER_TEXT_PATTERN, $fragment->text) === 1
            && $fragment->height < self::MARKER_HEIGHT_SHARE * $mainFragment->height
            && $fragment->centerHeight() < $mainFragment->centerHeight();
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
