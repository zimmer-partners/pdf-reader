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
 * first column are amounts, text columns when the text is body text of the document and the band is long or its edges
 * come back on other pages (a table again when the paragraphs of its columns start on the same rows), and unclear
 * otherwise. Nothing is split where the kind is not text columns. All numbers
 * are pixels at the zoom pdftohtml is run with; they are the starting point of version 1 and are tuned only against the
 * reference of columns.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class ColumnAnalysis
{
    /** A font size counts as the size of the body text when it differs from it by at most this. */
    private const BODY_FONT_SIZE_TOLERANCE = 0.5;

    private const SAME_EDGE_TOLERANCE_IN_PIXELS = 6.0;

    /** How many times the pieces of a band are searched again for further column starts. */
    private const FURTHER_COLUMN_SEARCH_LEVELS = 2;

    private const MIN_NUMERIC_SHARE_OF_TABLE = 0.4;
    private const MAX_NUMERIC_SHARE_OF_TEXT = 0.2;
    private const MIN_BODY_SHARE_OF_TEXT = 0.6;
    private const MIN_PAGES_WITH_SAME_EDGE = 1;
    private const MIN_ROWS_OF_TEXT_WITHOUT_EDGE_SUPPORT = 5;

    /** Columns whose paragraphs start on the same rows to this share are the cells of a table, not text that flows. */
    private const MIN_ROW_ALIGNMENT_OF_TABLE = 0.8;

    /** A page is a candidate for a spread when its width differs from twice the portrait width by at most this share. */
    private const SPREAD_WIDTH_TOLERANCE = 0.05;

    private readonly ColumnBandSplitter $splitter;
    private readonly SpreadGutterFinder $gutterFinder;
    private readonly AmountText $amounts;
    private readonly RowStartAlignment $rowAlignment;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->splitter = new ColumnBandSplitter();
        $this->gutterFinder = new SpreadGutterFinder();
        $this->amounts = new AmountText($conventions);
        $this->rowAlignment = new RowStartAlignment();
    }

    /**
     * @param list<PageFragments> $pages the pages of one document
     *
     * @return list<list<Region>> the regions of each page from top to bottom; of a double-page spread the left half comes first
     */
    public function analyse(array $pages): array
    {
        $bodyFontSize = $this->findBodyFontSize($pages);
        $portraitWidth = $this->findCommonPortraitWidth($pages);
        $sectionsOfPages = array_map(fn(PageFragments $page): array => $this->cutPageIntoSections($page, $portraitWidth), $pages);
        $candidatesOfSections = array_map(fn(array $sections): array => array_map(fn(array $section): array => $this->findCandidates($section['rows']), $sections), $sectionsOfPages);
        $candidatesOfPages = array_map(static fn(array $candidatesOfPage): array => array_merge(...$candidatesOfPage), $candidatesOfSections);

        $regionsOfPages = [];

        foreach ($sectionsOfPages as $pageIndex => $sections) {
            $regions = [];

            foreach ($sections as $sectionIndex => $section) {
                array_push($regions, ...$this->buildRegions($section['rows'], $candidatesOfSections[$pageIndex][$sectionIndex], $candidatesOfPages, $pageIndex, $bodyFontSize, $section['half'], $section['gutterX']));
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
     * The font size that carries the most characters of the document (the smaller one when two carry the same).
     *
     * @param list<PageFragments> $pages
     */
    private function findBodyFontSize(array $pages): float
    {
        $charactersOfSize = [];

        foreach ($pages as $page) {
            foreach ($page->fragments as $fragment) {
                $key = (string) $fragment->fontSize;
                $charactersOfSize[$key] = ($charactersOfSize[$key] ?? 0) + mb_strlen(trim($fragment->text));
            }
        }

        $bodyFontSize = 0.0;
        $mostCharacters = -1;

        foreach ($charactersOfSize as $key => $characters) {
            $size = (float) $key;

            if ($characters > $mostCharacters || ($characters === $mostCharacters && $size < $bodyFontSize)) {
                $bodyFontSize = $size;
                $mostCharacters = $characters;
            }
        }

        return $bodyFontSize;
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
     * @param 'left'|'right'|null $half
     *
     * @return list<Region>
     */
    private function buildRegions(array $rows, array $candidates, array $candidatesOfPages, int $pageIndex, float $bodyFontSize, ?string $half, ?float $gutterX): array
    {
        $regions = [];
        $next = 0;

        foreach ($candidates as $candidate) {
            $rowsBefore = array_slice($rows, $next, $candidate->firstRow - $next);

            if ($rowsBefore !== []) {
                $regions[] = $this->buildSingleRegion($rowsBefore, $next, $half, $gutterX);
            }

            $kind = $this->decideKind($candidate, $this->countPagesWithSameEdge($candidate, $candidatesOfPages, $pageIndex), $bodyFontSize);
            $regions[] = $this->buildBandRegion($candidate, $kind, $half, $gutterX);
            $next = $candidate->firstRow + $candidate->rowCount();
        }

        $rowsAfter = array_slice($rows, $next);

        if ($rowsAfter !== []) {
            $regions[] = $this->buildSingleRegion($rowsAfter, $next, $half, $gutterX);
        }

        return $regions;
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

    private function decideKind(ColumnCandidate $candidate, int $pagesWithSameEdge, float $bodyFontSize): RegionKind
    {
        $numericShare = $this->measureNumericShare($candidate);

        if ($numericShare >= self::MIN_NUMERIC_SHARE_OF_TABLE) {
            return RegionKind::Table;
        }

        $isEvident = $pagesWithSameEdge >= self::MIN_PAGES_WITH_SAME_EDGE || $candidate->rowCount() >= self::MIN_ROWS_OF_TEXT_WITHOUT_EDGE_SUPPORT;

        if ($numericShare < self::MAX_NUMERIC_SHARE_OF_TEXT && $isEvident && $this->measureBodyShare($candidate, $bodyFontSize) >= self::MIN_BODY_SHARE_OF_TEXT) {
            $alignment = $this->rowAlignment->measure($candidate, self::SAME_EDGE_TOLERANCE_IN_PIXELS);

            return $alignment !== null && $alignment >= self::MIN_ROW_ALIGNMENT_OF_TABLE ? RegionKind::TextCells : RegionKind::TextColumns;
        }

        return RegionKind::Unclear;
    }

    /**
     * The share of the characters of the band that are set in the body font size of the document.
     */
    private function measureBodyShare(ColumnCandidate $candidate, float $bodyFontSize): float
    {
        $bodyCharacters = 0;
        $characters = 0;

        foreach ($candidate->rows as $row) {
            foreach ($row as $fragment) {
                $length = mb_strlen(trim($fragment->text));
                $characters += $length;
                $bodyCharacters += abs($fragment->fontSize - $bodyFontSize) <= self::BODY_FONT_SIZE_TOLERANCE ? $length : 0;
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
     * @param list<TextFragment> $row
     *
     * @return list<array{columnIndex: int, isNumeric: bool}> the fragments right of the first column start
     */
    private function collectPieces(ColumnCandidate $candidate, array $row): array
    {
        $pieces = [];

        foreach ($row as $fragment) {
            $columnIndex = $candidate->columnIndexOf($fragment, self::SAME_EDGE_TOLERANCE_IN_PIXELS);

            if ($columnIndex !== 0 && trim($fragment->text) !== '') {
                $pieces[] = [
                    'columnIndex' => $columnIndex,
                    'isNumeric' => $this->amounts->isAmount($fragment->text) || $this->amounts->isSeveralAmounts($fragment->text),
                ];
            }
        }

        return $pieces;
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
