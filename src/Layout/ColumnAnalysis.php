<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;

/**
 * Measures the columns of every page before the lines are built.
 *
 * The criteria of ColumnBandSplitter find candidates (bands of rows with a gutter), also bands of more than two
 * columns. Evidence of the whole document then decides what a candidate is: a table when most pieces right of the
 * first column are amounts, text columns when the text is body text of the document (set in the main body size, or in
 * another size that carries a tenth of the document) and the band is long or its edges come back on other pages, text
 * cells instead when the paragraphs of its columns start on the same rows (RowStartAlignment: exactly, or tolerating
 * empty cells and cells without counterpart; the columns of such a band are those that recur in the whole band), and
 * unclear otherwise. Nothing is split where the kind is not text columns. All numbers
 * are pixels at the zoom pdftohtml is run with; they are the starting point of version 1 and are tuned only against the
 * reference of columns.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class ColumnAnalysis
{
    /** A font size counts as the size of the body text when it differs from it by at most this. */
    private const BODY_FONT_SIZE_TOLERANCE = 0.5;

    /** A font size other than the dominant one is a size of the body text when it carries this share of all characters. */
    private const MIN_SHARE_OF_CHARACTERS_OF_A_BODY_SIZE = 0.1; // tuned on the synopsis 23.5237.03 (body 15 px, paragraph numbers 17 px); no proof beyond the corpus

    /** A number set in this share of the font size of its row or less is raised (a footnote marker, a paragraph number). */
    private const RAISED_NUMBER_FONT_SIZE_SHARE = 0.8;

    private const WHOLE_NUMBER_OF_UP_TO_THREE_DIGITS_PATTERN = '/^\d{1,3}$/';

    private const SAME_EDGE_TOLERANCE_IN_PIXELS = TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS;

    /** How many times the pieces of a band are searched again for further column starts. */
    private const FURTHER_COLUMN_SEARCH_LEVELS = 2;

    private const MIN_NUMERIC_SHARE_OF_TABLE = 0.4;
    private const MAX_NUMERIC_SHARE_OF_TEXT = 0.2;
    /** Tuned on the 8 documents of the library corpus and the 166 of bs-docs only; no proof beyond them. */
    private const MIN_BODY_SHARE_OF_TEXT = 0.6;
    private const MIN_PAGES_WITH_SAME_EDGE = 1;
    private const MIN_ROWS_OF_TEXT_WITHOUT_EDGE_SUPPORT = 5;

    /** Columns whose paragraphs start on the same rows to this share are the cells of a table, not text that flows. */
    private const MIN_ROW_ALIGNMENT_OF_TABLE = 0.8;

    /**
     * The share of paragraph starts that cut into no other column, from which columns are cells although some cells are empty
     * or without counterpart. More is asked than of the exact measure: that measure counts an empty cell against the table, this
     * one does not, so a text with a few starts out of line must still fail (every synopsis page of the corpus has 1.0).
     */
    private const MIN_CONSISTENT_STARTS_OF_CELLS = 0.9; // tuned on the synopsis pages of the corpus; no proof beyond it

    /** A page is a candidate for a spread when its width differs from twice the portrait width by at most this share. */
    private const SPREAD_WIDTH_TOLERANCE = 0.05;

    private readonly ColumnBandSplitter $splitter;
    private readonly SpreadGutterFinder $gutterFinder;
    private readonly AmountText $amounts;
    private readonly RowStartAlignment $rowAlignment;
    private readonly TextCellColumns $textCellColumns;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->splitter = new ColumnBandSplitter();
        $this->gutterFinder = new SpreadGutterFinder();
        $this->amounts = new AmountText($conventions);
        $this->rowAlignment = new RowStartAlignment();
        $this->textCellColumns = new TextCellColumns();
    }

    /**
     * @param list<PageFragments> $pages the pages of one document
     *
     * @return list<list<Region>> the regions of each page from top to bottom; of a double-page spread the left half comes first
     */
    public function analyse(array $pages): array
    {
        $bodyFontSizes = $this->findBodyFontSizes($pages);
        $portraitWidth = $this->findCommonPortraitWidth($pages);
        $sectionsOfPages = array_map(fn(PageFragments $page): array => $this->cutPageIntoSections($page, $portraitWidth), $pages);
        $candidatesOfSections = array_map(fn(array $sections): array => array_map(fn(array $section): array => $this->findCandidates($section['rows']), $sections), $sectionsOfPages);
        $candidatesOfPages = array_map(static fn(array $candidatesOfPage): array => array_merge(...$candidatesOfPage), $candidatesOfSections);

        $regionsOfPages = [];

        foreach ($sectionsOfPages as $pageIndex => $sections) {
            $regions = [];

            foreach ($sections as $sectionIndex => $section) {
                array_push($regions, ...$this->buildRegions($section['rows'], $candidatesOfSections[$pageIndex][$sectionIndex], $candidatesOfPages, $pageIndex, $bodyFontSizes, $section['half'], $section['gutterX']));
            }

            $regionsOfPages[] = $regions;
        }

        return $regionsOfPages;
    }

    /**
     * The width that most portrait pages (narrower than high) of the document have, null when it has no portrait page.
     *
     * @param list<PageFragments> $pages
     */
    private function findCommonPortraitWidth(array $pages): ?float
    {
        $pagesOfWidth = [];

        foreach ($pages as $page) {
            if ($page->width < $page->height) {
                $key = (string) round($page->width);
                $pagesOfWidth[$key] = ($pagesOfWidth[$key] ?? 0) + 1;
            }
        }

        $commonWidth = null;
        $mostPages = 0;

        foreach ($pagesOfWidth as $key => $count) {
            if ($count > $mostPages) {
                $commonWidth = (float) $key;
                $mostPages = $count;
            }
        }

        return $commonWidth;
    }

    /**
     * The page as one section, or as the sections of its two halves when it is a double-page spread.
     *
     * @return list<array{rows: list<non-empty-list<TextFragment>>, half: 'left'|'right'|null, gutterX: float|null}>
     */
    private function cutPageIntoSections(PageFragments $page, ?float $portraitWidth): array
    {
        $gutterX = $this->findGutterOfSpread($page, $portraitWidth);

        if ($gutterX === null) {
            return [['rows' => FragmentRows::of($page->fragments), 'half' => null, 'gutterX' => null]];
        }

        $isInLeftHalf = static fn(TextFragment $fragment): bool => ($fragment->left + $fragment->right) / 2 < $gutterX;

        return [
            ['rows' => FragmentRows::of(array_values(array_filter($page->fragments, $isInLeftHalf))), 'half' => 'left', 'gutterX' => $gutterX],
            ['rows' => FragmentRows::of(array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => !$isInLeftHalf($fragment)))), 'half' => 'right', 'gutterX' => $gutterX],
        ];
    }

    /**
     * A page is a spread when its width is within 5 % of twice the width of the portrait pages of the document and it
     * has a gutter through the whole text height. A landscape page of a portrait document is no spread; a document made
     * only of spreads has no portrait page and so none is recognised (a known limit).
     *
     * @return float|null the x of the gutter, null for a page that is no spread
     */
    private function findGutterOfSpread(PageFragments $page, ?float $portraitWidth): ?float
    {
        if (!$this->hasWidthOfSpread($page, $portraitWidth)) {
            return null;
        }

        return $this->gutterFinder->findCenterOfWidestGutter($page);
    }

    private function hasWidthOfSpread(PageFragments $page, ?float $portraitWidth): bool
    {
        return $portraitWidth !== null && abs($page->width - 2 * $portraitWidth) <= self::SPREAD_WIDTH_TOLERANCE * 2 * $portraitWidth;
    }

    /**
     * The gutters of the double-page spreads of a document, for the readers of page numbers: a page of the width of a
     * spread whose text has no clear gutter (a page that is mostly a picture) gets the middle of the page.
     *
     * @param list<PageFragments> $pages the pages of one document
     *
     * @return list<float|null> per page the x of the gutter, null for a page that is no spread
     */
    public function findSpreadGutters(array $pages): array
    {
        $portraitWidth = $this->findCommonPortraitWidth($pages);

        return array_map(
            fn(PageFragments $page): ?float => $this->hasWidthOfSpread($page, $portraitWidth) ? ($this->gutterFinder->findCenterOfWidestGutter($page) ?? $page->width / 2) : null,
            $pages,
        );
    }

    /**
     * The font sizes of the body text of the document: the one that carries the most characters (the smaller one when two
     * carry the same) and every size that carries at least a tenth of the characters. A document can set its text in more
     * than one size (the report in one, the synopsis or the minutes in another).
     *
     * @param list<PageFragments> $pages
     *
     * @return non-empty-list<float> the dominant size first
     */
    private function findBodyFontSizes(array $pages): array
    {
        $charactersOfSize = [];

        foreach ($pages as $page) {
            foreach ($page->fragments as $fragment) {
                $key = (string) $fragment->fontSize;
                $charactersOfSize[$key] = ($charactersOfSize[$key] ?? 0) + mb_strlen(trim($fragment->text));
            }
        }

        $dominantSize = 0.0;
        $mostCharacters = -1;

        foreach ($charactersOfSize as $key => $characters) {
            $size = (float) $key;

            if ($characters > $mostCharacters || ($characters === $mostCharacters && $size < $dominantSize)) {
                $dominantSize = $size;
                $mostCharacters = $characters;
            }
        }

        $sizes = [$dominantSize];

        foreach ($charactersOfSize as $key => $characters) {
            if ((float) $key !== $dominantSize && $characters >= self::MIN_SHARE_OF_CHARACTERS_OF_A_BODY_SIZE * array_sum($charactersOfSize)) {
                $sizes[] = (float) $key;
            }
        }

        return $sizes;
    }

    /**
     * @param list<float> $bodyFontSizes
     */
    private function isBodyFontSize(float $fontSize, array $bodyFontSizes): bool
    {
        foreach ($bodyFontSizes as $bodyFontSize) {
            if (abs($fontSize - $bodyFontSize) <= self::BODY_FONT_SIZE_TOLERANCE) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<ColumnCandidate>
     */
    private function findCandidates(array $rows): array
    {
        $candidates = [];

        foreach ($this->splitter->bands($rows) as $band) {
            $bandRows = array_slice($rows, $band['firstRow'], $band['rowCount']);

            if ($bandRows !== []) {
                $candidates[] = new ColumnCandidate($band['firstRow'], $this->findColumnStarts($bandRows, $band['columnStart'], self::FURTHER_COLUMN_SEARCH_LEVELS), $bandRows);
            }
        }

        return $candidates;
    }

    /**
     * The column start of a band and, searching the rows left and right of it again, the starts of its further columns.
     *
     * @param list<non-empty-list<TextFragment>> $bandRows
     *
     * @return list<float> sorted
     */
    private function findColumnStarts(array $bandRows, float $columnStart, int $levelsLeft): array
    {
        $columnStarts = [$columnStart];

        if ($levelsLeft > 0) {
            foreach ($this->cutRowsAt($bandRows, $columnStart) as $pieceRows) {
                foreach ($this->splitter->bands($pieceRows) as $band) {
                    if ($band['rowCount'] * 2 >= count($bandRows)) {
                        array_push($columnStarts, ...$this->findColumnStarts(array_slice($pieceRows, $band['firstRow'], $band['rowCount']), $band['columnStart'], $levelsLeft - 1));
                    }
                }
            }
        }

        sort($columnStarts);

        return $columnStarts;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return array{list<non-empty-list<TextFragment>>, list<non-empty-list<TextFragment>>} the pieces of the rows left of the start and from it
     */
    private function cutRowsAt(array $rows, float $columnStart): array
    {
        $left = [];
        $right = [];

        foreach ($rows as $row) {
            $leftPiece = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left < $columnStart - self::SAME_EDGE_TOLERANCE_IN_PIXELS));
            $rightPiece = array_values(array_filter($row, static fn(TextFragment $fragment): bool => $fragment->left >= $columnStart - self::SAME_EDGE_TOLERANCE_IN_PIXELS));

            if ($leftPiece !== []) {
                $left[] = $leftPiece;
            }

            if ($rightPiece !== []) {
                $right[] = $rightPiece;
            }
        }

        return [$left, $right];
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param list<ColumnCandidate> $candidates the candidates of this section
     * @param list<list<ColumnCandidate>> $candidatesOfPages the candidates of every page, halves together
     * @param non-empty-list<float> $bodyFontSizes
     * @param 'left'|'right'|null $half
     *
     * @return list<Region>
     */
    private function buildRegions(array $rows, array $candidates, array $candidatesOfPages, int $pageIndex, array $bodyFontSizes, ?string $half, ?float $gutterX): array
    {
        $regions = [];
        $next = 0;

        foreach ($candidates as $candidate) {
            $rowsBefore = array_slice($rows, $next, $candidate->firstRow - $next);

            if ($rowsBefore !== []) {
                $regions[] = $this->buildSingleRegion($rowsBefore, $next, $half, $gutterX);
            }

            $kind = $this->decideKind($candidate, $this->countPagesWithSameEdge($candidate, $candidatesOfPages, $pageIndex), $bodyFontSizes);
            $band = $this->buildBandRegion($kind === RegionKind::TextCells ? $this->textCellColumns->refineColumnsOfCandidate($candidate, self::SAME_EDGE_TOLERANCE_IN_PIXELS) : $candidate, $kind, $half, $gutterX);
            $regions[] = $kind === RegionKind::TextCells && !$this->hasRoomForParagraphs($band) ? $this->buildBandRegion($candidate, RegionKind::Table, $half, $gutterX) : $band;
            $next = $candidate->firstRow + $candidate->rowCount();
        }

        $rowsAfter = array_slice($rows, $next);

        if ($rowsAfter !== []) {
            $regions[] = $this->buildSingleRegion($rowsAfter, $next, $half, $gutterX);
        }

        return $regions;
    }

    /**
     * Columns that lie closer than a paragraph needs (a grid of short words, numbers and codes) are the cells of a
     * table, whatever their starts do.
     */
    private function hasRoomForParagraphs(Region $band): bool
    {
        for ($index = 1; $index < count($band->columns); ++$index) {
            if ($band->columns[$index]['left'] - $band->columns[$index - 1]['left'] < TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param non-empty-list<non-empty-list<TextFragment>> $rows
     * @param 'left'|'right'|null $half
     */
    private function buildSingleRegion(array $rows, int $firstRow, ?string $half, ?float $gutterX): Region
    {
        $fragments = array_merge(...$rows);

        return new Region(
            $this->findTopOf($rows[0]),
            $this->findBottomOf($rows[array_key_last($rows)]),
            [$this->measureHorizontalEdges($fragments)],
            RegionKind::Single,
            $firstRow,
            count($rows),
            $half,
            $gutterX,
        );
    }

    /**
     * @param 'left'|'right'|null $half
     */
    private function buildBandRegion(ColumnCandidate $candidate, RegionKind $kind, ?string $half, ?float $gutterX): Region
    {
        $fragmentsOfColumns = [];

        foreach ($candidate->rows as $row) {
            foreach ($row as $fragment) {
                $fragmentsOfColumns[$candidate->columnIndexOf($fragment, self::SAME_EDGE_TOLERANCE_IN_PIXELS)][] = $fragment;
            }
        }

        ksort($fragmentsOfColumns);

        return new Region(
            $this->findTopOf($candidate->rows[0]),
            $this->findBottomOf($candidate->rows[array_key_last($candidate->rows)]),
            array_values(array_map($this->measureHorizontalEdges(...), $fragmentsOfColumns)),
            $kind,
            $candidate->firstRow,
            $candidate->rowCount(),
            $half,
            $gutterX,
        );
    }

    /**
     * @param non-empty-list<TextFragment> $fragments
     *
     * @return array{left: float, right: float}
     */
    private function measureHorizontalEdges(array $fragments): array
    {
        return [
            'left' => min(array_map(static fn(TextFragment $fragment): float => $fragment->left, $fragments)),
            'right' => max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $fragments)),
        ];
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findTopOf(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function findBottomOf(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $row));
    }

    /**
     * The number of other pages that have a candidate with a column start at the same place as one of this candidate.
     *
     * @param list<list<ColumnCandidate>> $candidatesOfPages
     */
    private function countPagesWithSameEdge(ColumnCandidate $candidate, array $candidatesOfPages, int $pageIndex): int
    {
        $pages = 0;

        foreach ($candidatesOfPages as $otherIndex => $candidatesOfOtherPage) {
            if ($otherIndex !== $pageIndex && $this->hasCandidateWithSameEdge($candidate, $candidatesOfOtherPage)) {
                ++$pages;
            }
        }

        return $pages;
    }

    /**
     * @param list<ColumnCandidate> $others
     */
    private function hasCandidateWithSameEdge(ColumnCandidate $candidate, array $others): bool
    {
        foreach ($others as $other) {
            foreach ($candidate->columnStarts as $columnStart) {
                foreach ($other->columnStarts as $otherStart) {
                    if (abs($columnStart - $otherStart) <= self::SAME_EDGE_TOLERANCE_IN_PIXELS) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<float> $bodyFontSizes the dominant size first
     */
    private function decideKind(ColumnCandidate $candidate, int $pagesWithSameEdge, array $bodyFontSizes): RegionKind
    {
        $numericShare = $this->measureNumericShare($candidate);

        if ($numericShare >= self::MIN_NUMERIC_SHARE_OF_TABLE) {
            return RegionKind::Table;
        }

        $isEvident = $pagesWithSameEdge >= self::MIN_PAGES_WITH_SAME_EDGE || $candidate->rowCount() >= self::MIN_ROWS_OF_TEXT_WITHOUT_EDGE_SUPPORT;

        if ($numericShare >= self::MAX_NUMERIC_SHARE_OF_TEXT || !$isEvident || $this->measureBodyShare($candidate, $bodyFontSizes) < self::MIN_BODY_SHARE_OF_TEXT) {
            return RegionKind::Unclear;
        }

        if ($this->hasAlignedParagraphStarts($candidate)) {
            return RegionKind::TextCells;
        }

        // That text is set in a body size says it is text; that it flows is only shown for the main body size.
        return $this->measureBodyShare($candidate, [$bodyFontSizes[0]]) >= self::MIN_BODY_SHARE_OF_TEXT ? RegionKind::TextColumns : RegionKind::Unclear;
    }

    /**
     * Whether the paragraphs of the columns start on the same rows: exactly, or tolerating the cells that are empty or
     * that have no counterpart in the other column (a synopsis: new text without old text, "unchanged" centred in its cell).
     */
    private function hasAlignedParagraphStarts(ColumnCandidate $candidate): bool
    {
        $exact = $this->rowAlignment->measure($candidate, self::SAME_EDGE_TOLERANCE_IN_PIXELS);
        $tolerant = $this->rowAlignment->measureTolerantOfEmptyCells($candidate, self::SAME_EDGE_TOLERANCE_IN_PIXELS);

        return ($exact !== null && $exact >= self::MIN_ROW_ALIGNMENT_OF_TABLE) || ($tolerant !== null && $tolerant >= self::MIN_CONSISTENT_STARTS_OF_CELLS);
    }

    /**
     * The share of the characters of the band that are set in a body font size of the document.
     *
     * @param list<float> $bodyFontSizes
     */
    private function measureBodyShare(ColumnCandidate $candidate, array $bodyFontSizes): float
    {
        $bodyCharacters = 0;
        $characters = 0;

        foreach ($candidate->rows as $row) {
            foreach ($row as $fragment) {
                $length = mb_strlen(trim($fragment->text));
                $characters += $length;
                $bodyCharacters += $this->isBodyFontSize($fragment->fontSize, $bodyFontSizes) ? $length : 0;
            }
        }

        return $characters === 0 ? 0.0 : $bodyCharacters / $characters;
    }

    /**
     * The share of the fragments right of the first column start that are amounts or whole numbers (pdftohtml delivers
     * each cell of a table as a fragment, sometimes several cells as one; a fragment of white space is no cell). A
     * single number at the end of a row, behind a text of the same column (the page number behind a title in a table
     * of contents), is the narrow side column of a text, not a cell of a table: it counts as no piece. A row with two or
     * more numbers is a row of a table.
     */
    private function measureNumericShare(ColumnCandidate $candidate): float
    {
        $pieces = 0;
        $numericPieces = 0;

        foreach ($candidate->rows as $row) {
            $rowPieces = $this->collectPieces($candidate, $row);

            if ($this->endsWithPageNumberBehindText($rowPieces)) {
                array_pop($rowPieces);
            }

            $pieces += count($rowPieces);
            $numericPieces += count(array_filter($rowPieces, static fn(array $piece): bool => $piece['isNumeric']));
        }

        return $pieces === 0 ? 0.0 : $numericPieces / $pieces;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     *
     * @return list<array{columnIndex: int, isNumeric: bool}> the fragments right of the first column start
     */
    private function collectPieces(ColumnCandidate $candidate, array $row): array
    {
        $pieces = [];
        $largestFontSize = max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $row));

        foreach ($row as $fragment) {
            $columnIndex = $candidate->columnIndexOf($fragment, self::SAME_EDGE_TOLERANCE_IN_PIXELS);

            if ($columnIndex !== 0 && trim($fragment->text) !== '' && !$this->isRaisedNumber($fragment, $largestFontSize)) {
                $pieces[] = [
                    'columnIndex' => $columnIndex,
                    'isNumeric' => $this->amounts->isAmount($fragment->text) || $this->amounts->isSeveralAmounts($fragment->text),
                ];
            }
        }

        return $pieces;
    }

    /**
     * A whole number set smaller than the text of its row is a footnote marker or the number of a paragraph (a raised
     * "1" before the first word of a cell), not a cell of numbers.
     */
    private function isRaisedNumber(TextFragment $fragment, float $largestFontSize): bool
    {
        return $fragment->fontSize <= self::RAISED_NUMBER_FONT_SIZE_SHARE * $largestFontSize && preg_match(self::WHOLE_NUMBER_OF_UP_TO_THREE_DIGITS_PATTERN, trim($fragment->text)) === 1;
    }

    /**
     * @param list<array{columnIndex: int, isNumeric: bool}> $pieces
     */
    private function endsWithPageNumberBehindText(array $pieces): bool
    {
        $numbers = array_filter($pieces, static fn(array $piece): bool => $piece['isNumeric']);
        $last = $pieces[count($pieces) - 1] ?? null;
        $beforeLast = $pieces[count($pieces) - 2] ?? null;

        return count($numbers) === 1
            && $last !== null && $last['isNumeric']
            && $beforeLast !== null && !$beforeLast['isNumeric'] && $beforeLast['columnIndex'] === $last['columnIndex'];
    }
}
