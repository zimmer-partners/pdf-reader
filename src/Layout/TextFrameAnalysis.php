<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Measures where the text of a document stands on its pages: the top and the bottom edge (and the lateral edges) of the text,
 * separately for left-hand and right-hand pages, and the pages that deviate from them.
 *
 * Everything above the top edge is a header, everything below the bottom edge is a footer, whatever its distance from the edge.
 * A page with too little body text of its own (title page, table page, chapter page) takes the frame of the document.
 *
 * All thresholds are first values of plan 2026-12-10-text-frame; they are tuned against the reference of frames.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class TextFrameAnalysis
{
    /**
     * Two rows belong to one run of text when the gap between them is at most this many body line heights. A paragraph gap
     * is about one line, a gap before a heading about two; a header that stands further away is not part of the text.
     */
    private const MAX_GAP_IN_LINE_HEIGHTS = 1.5;

    /** A page has enough body text for a frame of its own when the runs of text hold at least this many body rows. */
    private const MIN_BODY_ROWS = 5;

    /** A run of rows counts as text only with at least this many body rows: one or two lonely lines are no text. */
    private const MIN_ROWS_OF_A_RUN = 3;

    /** A footnote starts with at least this many characters, so that a bare page number below the text is never taken for one. */
    private const MIN_FOOTNOTE_START_CHARACTERS = 8;

    /** The most digits a footnote number has at the start of a footnote. */
    private const MAX_FOOTNOTE_NUMBER_DIGITS = 3;

    /** The document has a frame only if at least this many pages (of one parity, else of all) have enough body text. */
    private const MIN_PAGES_FOR_DOCUMENT_FRAME = 3;

    /** A page takes its own frame when its top or bottom edge differs from the frame of the document by more than this many body line heights. */
    private const DEVIATION_IN_LINE_HEIGHTS = 1.0;

    /** A page without a frame of its own takes the frame of the document only if its height differs by at most this share from the usual height. */
    private const PAGE_HEIGHT_TOLERANCE = 0.02;

    /**
     * @param list<PageFragments> $pages
     */
    public function analyse(array $pages): TextFrames
    {
        $measuredFrameOfPage = array_map($this->measureFrameOfPage(...), $pages);
        $documentFrameOfParity = $this->measureDocumentFrameOfEachParity($measuredFrameOfPage);
        $usualHeight = $this->findUsualPageHeight($pages);

        $appliedFrameOfPage = [];

        foreach ($pages as $pageIndex => $page) {
            $appliedFrameOfPage[] = $this->decideFrameOfPage(
                $measuredFrameOfPage[$pageIndex],
                $documentFrameOfParity[$pageIndex % 2],
                $this->hasUsualHeight($page, $usualHeight),
            );
        }

        return TextFrames::ofPages($appliedFrameOfPage, $measuredFrameOfPage);
    }

    private function decideFrameOfPage(?PageFrame $measuredFrame, ?PageFrame $documentFrame, bool $hasUsualHeight): ?PageFrame
    {
        if ($documentFrame === null) {
            return null;
        }

        if ($measuredFrame !== null) {
            return $this->deviatesClearly($measuredFrame, $documentFrame) ? $measuredFrame : $documentFrame;
        }

        return $hasUsualHeight ? $documentFrame : null;
    }

    private function deviatesClearly(PageFrame $pageFrame, PageFrame $documentFrame): bool
    {
        $allowedDeviation = self::DEVIATION_IN_LINE_HEIGHTS * $pageFrame->bodyLineHeight;

        return abs($pageFrame->top - $documentFrame->top) > $allowedDeviation
            || abs($pageFrame->textBottom - $documentFrame->textBottom) > $allowedDeviation;
    }

    /**
     * @return ?PageFrame the frame measured on this page; null if the page has too little body text
     */
    private function measureFrameOfPage(PageFragments $page): ?PageFrame
    {
        $bodyStyle = BodyTextStyle::ofPage($page);
        $rows = FragmentRows::of($page->fragments);
        $bodyLineHeight = $bodyStyle === null ? null : $this->measureBodyLineHeight($rows, $bodyStyle);

        if ($bodyStyle === null || $bodyLineHeight === null) {
            return null;
        }

        $textRows = $this->findRowsOfTextRuns($rows, $bodyStyle, $bodyLineHeight);

        if ($textRows === [] || count(array_filter($textRows, fn(array $row): bool => $this->isBodyRow($row, $bodyStyle))) < self::MIN_BODY_ROWS) {
            return null;
        }

        return $this->buildFrameOfTextRows($rows, $textRows, $bodyStyle, $bodyLineHeight);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     */
    private function buildFrameOfTextRows(array $rows, array $textRows, BodyTextStyle $bodyStyle, float $bodyLineHeight): PageFrame
    {
        $footnoteRows = $this->findFootnoteRows($rows, $this->findLastBodyRow($textRows, $bodyStyle), $bodyStyle, $bodyLineHeight);
        $bodyBottom = $this->findBottomOfTextAboveFootnotes($rows, $textRows, $footnoteRows);

        return new PageFrame(
            top: $this->topOfRow($textRows[0]),
            bodyBottom: $bodyBottom,
            textBottom: max([$bodyBottom, ...array_map($this->bottomOfRow(...), $footnoteRows)]),
            left: min(array_map(static fn(array $row): float => $row[0]->left, $textRows)),
            right: max(array_map($this->rightOfRow(...), $textRows)),
            bodyLineHeight: $bodyLineHeight,
        );
    }

    /**
     * The bottom of everything above the footnotes (a signature block that is no run of text counts), or without footnotes the
     * bottom of the last row of text.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     * @param list<non-empty-list<TextFragment>> $footnoteRows
     */
    private function findBottomOfTextAboveFootnotes(array $rows, array $textRows, array $footnoteRows): float
    {
        $rowsAbove = $textRows;

        if ($footnoteRows !== []) {
            $footnoteTop = $this->topOfRow($footnoteRows[0]);
            $rowsAbove = array_filter($rows, fn(array $row): bool => $this->topOfRow($row) < $footnoteTop);
        }

        return max([0.0, ...array_map($this->bottomOfRow(...), $rowsAbove)]);
    }

    /**
     * @param non-empty-list<non-empty-list<TextFragment>> $textRows
     *
     * @return non-empty-list<TextFragment>
     */
    private function findLastBodyRow(array $textRows, BodyTextStyle $bodyStyle): array
    {
        foreach (array_reverse($textRows) as $row) {
            if ($this->isBodyRow($row, $bodyStyle)) {
                return $row;
            }
        }

        return $textRows[0];
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<non-empty-list<TextFragment>> the rows of all runs that hold enough body rows, in page order
     */
    private function findRowsOfTextRuns(array $rows, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $textRows = [];

        foreach ($this->splitIntoRuns($rows, self::MAX_GAP_IN_LINE_HEIGHTS * $bodyLineHeight) as $run) {
            $bodyRowCount = count(array_filter($run, fn(array $row): bool => $this->isBodyRow($row, $bodyStyle)));

            if ($bodyRowCount >= self::MIN_ROWS_OF_A_RUN) {
                array_push($textRows, ...$run);
            }
        }

        return $textRows;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<list<non-empty-list<TextFragment>>> the rows cut into runs wherever the gap between two rows exceeds the limit
     */
    private function splitIntoRuns(array $rows, float $maxGapInPixels): array
    {
        $runs = [];
        $previousBottom = null;

        foreach ($rows as $row) {
            if ($previousBottom === null || $this->topOfRow($row) - $previousBottom > $maxGapInPixels) {
                $runs[] = [];
            }

            $runs[array_key_last($runs)][] = $row;
            $previousBottom = $this->bottomOfRow($row);
        }

        return $runs;
    }

    /**
     * The footnotes of a page: the first row below the last body row that is set smaller than the body text and starts like
     * a footnote, and the rows set smaller that follow it closely. The footer of the page is no footnote: it does not start
     * with a footnote number and a text.
     *
     * @param list<non-empty-list<TextFragment>> $rows
     * @param non-empty-list<TextFragment> $lastBodyRow
     *
     * @return list<non-empty-list<TextFragment>> the rows of the footnotes; empty if the page has none
     */
    private function findFootnoteRows(array $rows, array $lastBodyRow, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $footnoteRows = [];

        foreach ($rows as $row) {
            if ($this->topOfRow($row) <= $this->topOfRow($lastBodyRow) || !$this->isSetSmallerThan($row, $bodyStyle)) {
                continue;
            }

            if ($footnoteRows === [] && $this->startsLikeFootnote($row)) {
                $footnoteRows[] = $row;
            } elseif ($footnoteRows !== [] && $this->topOfRow($row) - $this->bottomOfRow($footnoteRows[array_key_last($footnoteRows)]) <= self::MAX_GAP_IN_LINE_HEIGHTS * $bodyLineHeight) {
                $footnoteRows[] = $row;
            } elseif ($footnoteRows !== []) {
                break;
            }
        }

        return $footnoteRows;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function startsLikeFootnote(array $row): bool
    {
        $text = $this->textOfRow($row);
        $startsWithNumberOrSymbol = preg_match(
            sprintf('/^(?:\d{1,%d}\)?\s*\D|[*†‡]\s*\S)/u', self::MAX_FOOTNOTE_NUMBER_DIGITS),
            $text,
        ) === 1;

        return $startsWithNumberOrSymbol && mb_strlen($text) >= self::MIN_FOOTNOTE_START_CHARACTERS;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return ?float the median height of the body rows; null if the page has no body row
     */
    private function measureBodyLineHeight(array $rows, BodyTextStyle $bodyStyle): ?float
    {
        $heights = [];

        foreach ($rows as $row) {
            if ($this->isBodyRow($row, $bodyStyle)) {
                $heights[] = $this->bottomOfRow($row) - $this->topOfRow($row);
            }
        }

        return $heights === [] ? null : $this->medianOf($heights);
    }

    /**
     * A row is a body row when at least half of its characters are set in the body text style (a footnote number or a bold
     * lead-in does not make a body line something else).
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function isBodyRow(array $row, BodyTextStyle $bodyStyle): bool
    {
        $bodyCharacters = 0;
        $allCharacters = 0;

        foreach ($row as $fragment) {
            $length = mb_strlen(trim($fragment->text));
            $allCharacters += $length;
            $bodyCharacters += $bodyStyle->matches($fragment) ? $length : 0;
        }

        return $allCharacters > 0 && $bodyCharacters * 2 >= $allCharacters;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isSetSmallerThan(array $row, BodyTextStyle $bodyStyle): bool
    {
        return (int) round(max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $row))) < $bodyStyle->fontSizeInPixels;
    }

    /**
     * @param list<?PageFrame> $measuredFrameOfPage
     *
     * @return array{?PageFrame, ?PageFrame} the document frame of the even and of the odd page indexes
     */
    private function measureDocumentFrameOfEachParity(array $measuredFrameOfPage): array
    {
        $framesOfParity = [[], []];
        $allFrames = [];

        foreach ($measuredFrameOfPage as $pageIndex => $frame) {
            if ($frame !== null) {
                $framesOfParity[$pageIndex % 2][] = $frame;
                $allFrames[] = $frame;
            }
        }

        if (count($allFrames) < self::MIN_PAGES_FOR_DOCUMENT_FRAME) {
            return [null, null];
        }

        return array_map(
            fn(array $frames): PageFrame => $this->takeMedianFrame(count($frames) >= self::MIN_PAGES_FOR_DOCUMENT_FRAME ? $frames : $allFrames),
            $framesOfParity,
        );
    }

    /**
     * @param non-empty-list<PageFrame> $frames
     */
    private function takeMedianFrame(array $frames): PageFrame
    {
        return new PageFrame(
            top: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->top, $frames)),
            bodyBottom: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->bodyBottom, $frames)),
            textBottom: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->textBottom, $frames)),
            left: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->left, $frames)),
            right: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->right, $frames)),
            bodyLineHeight: $this->medianOf(array_map(static fn(PageFrame $frame): float => $frame->bodyLineHeight, $frames)),
        );
    }

    /**
     * @param list<PageFragments> $pages
     */
    private function findUsualPageHeight(array $pages): float
    {
        $pageCountOfHeight = [];

        foreach ($pages as $page) {
            $key = (string) round($page->height);
            $pageCountOfHeight[$key] = ($pageCountOfHeight[$key] ?? 0) + 1;
        }

        arsort($pageCountOfHeight);

        return (float) array_key_first($pageCountOfHeight);
    }

    private function hasUsualHeight(PageFragments $page, float $usualHeight): bool
    {
        return abs($page->height - $usualHeight) <= self::PAGE_HEIGHT_TOLERANCE * $usualHeight;
    }

    /**
     * @param non-empty-list<float> $numbers
     */
    private function medianOf(array $numbers): float
    {
        sort($numbers);
        $middle = intdiv(count($numbers), 2);

        return count($numbers) % 2 === 1 ? $numbers[$middle] : ($numbers[$middle - 1] + $numbers[$middle]) / 2;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function topOfRow(array $row): float
    {
        return min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function rightOfRow(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->right, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function bottomOfRow(array $row): float
    {
        return max(array_map(static fn(TextFragment $fragment): float => $fragment->top + $fragment->height, $row));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function textOfRow(array $row): string
    {
        return trim(implode('', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)));
    }
}
