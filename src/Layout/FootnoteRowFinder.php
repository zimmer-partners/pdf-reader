<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the footnotes at the foot of a page: the rows set smaller than the body text, below the last row of body text, that
 * start with a footnote number or symbol and a text. A footnote may stand at any distance below the body text; the rows
 * that follow it closely (set smaller) belong to it.
 *
 * What is not a footnote: a row that repeats on other pages at the same height (a running footer such as "12 Geschäftsbericht
 * 2025"), a row made of columns (a table row such as "506 Mobilien -652.0 0.0"), a row of only a number or a page form
 * ("12", "Seite 7/8"); the last one also ends the chain of footnote rows.
 *
 * Known weaknesses: a cell of a table that starts with a number and a word (the goal tables "3 ZVKB1: Der Regierungsrat ..." of
 * 26.1326.01 p24) is taken for a footnote (the cells of a synopsis, two columns of text in two rows in a row, are not); a footnote set like
 * the table directly under it (bs-budget p181, bvb p20 and p22, zh budget p1) is missed; a page number at the left edge under a footnote that ends without a sentence end (a web address) is taken for the last line of the footnote.
 *
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final readonly class FootnoteRowFinder
{
    /** A footnote starts with at least this many characters, so that a bare page number below the text is never taken for one. */
    private const MIN_FOOTNOTE_START_CHARACTERS = 8;

    /** The most digits a footnote number has at the start of a footnote. */
    private const MAX_FOOTNOTE_NUMBER_DIGITS = 3;

    /** A row follows a footnote row closely when the gap between them is at most this many body line heights. */
    private const MAX_GAP_IN_LINE_HEIGHTS = 1.5;

    /** A number starts a column when a gap of at least this many body line heights stands before it; a superscript touches the text. */
    private const COLUMN_START_GAP_IN_LINE_HEIGHTS = 0.25;

    /** Two fragments of a row further apart than this many body line heights are two columns of a table. */
    private const COLUMN_GAP_IN_LINE_HEIGHTS = 3.0;

    /** The second columns of two rows are at the same place when their starts differ by at most this many body line heights. */
    private const MAX_OFFSET_OF_COLUMN_STARTS_IN_LINE_HEIGHTS = 0.5;

    public function __construct(private RepeatedRowPositions $repeatedRowPositions) {}

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of the page from top to bottom
     * @param non-empty-list<TextFragment> $lastBodyRow
     *
     * @return list<non-empty-list<TextFragment>> the rows of the footnotes; empty if the page has none
     */
    public function findRows(array $rows, array $lastBodyRow, BodyTextStyle $bodyStyle, float $bodyLineHeight): array
    {
        $footnoteRows = [];

        foreach ($rows as $index => $row) {
            if (RowMeasure::topOf($row) <= RowMeasure::topOf($lastBodyRow) || !$this->isSetSmallerThan($row, $bodyStyle)) {
                continue;
            }

            if ($footnoteRows === []) {
                $footnoteRows = $this->canStartFootnotes($row, $bodyLineHeight) && !$this->isCellOfTwoColumnsOfText($row, $rows[$index - 1] ?? null, $rows[$index + 1] ?? null, $bodyLineHeight) ? [$row] : [];
            } elseif ($this->isCloseBelowPreviousFootnoteRow($row, $footnoteRows, $bodyLineHeight) && $this->canContinueFootnotes($row, $footnoteRows[array_key_last($footnoteRows)], $bodyLineHeight)) {
                $footnoteRows[] = $row;
            } else {
                break;
            }
        }

        return $footnoteRows;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<non-empty-list<TextFragment>> $footnoteRows
     */
    private function isCloseBelowPreviousFootnoteRow(array $row, array $footnoteRows, float $bodyLineHeight): bool
    {
        $previousRow = $footnoteRows[array_key_last($footnoteRows)];

        return RowMeasure::topOf($row) - RowMeasure::bottomOf($previousRow) <= self::MAX_GAP_IN_LINE_HEIGHTS * $bodyLineHeight;
    }

    /**
     * A page form ends the chain, except a bare number that continues the line above: the footnote row before it does not end
     * a sentence ("... insb. N. 7, 14 und" / "37") and the number stands at its left edge, where no page number stands.
     *
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $previousRow
     */
    private function canContinueFootnotes(array $row, array $previousRow, float $bodyLineHeight): bool
    {
        if ($this->isRunningFooter($row)) {
            return false;
        }

        return !$this->isPageForm($row) || $this->continuesTheLineAbove($row, $previousRow, $bodyLineHeight);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $previousRow
     */
    private function continuesTheLineAbove(array $row, array $previousRow, float $bodyLineHeight): bool
    {
        return RowMeasure::continuesTheLineAbove($row, $previousRow, $bodyLineHeight);
    }

    /**
     * Two rows in a row that are each made of two columns of text, whose second columns start at the same place, are the cells of a table ("1 Der Kanton ..." beside "1 Der
     * Kanton ..." of a synopsis), not a footnote: a footnote is one column of text.
     *
     * @param non-empty-list<TextFragment> $row
     * @param ?non-empty-list<TextFragment> $rowAbove
     * @param ?non-empty-list<TextFragment> $rowBelow
     */
    private function isCellOfTwoColumnsOfText(array $row, ?array $rowAbove, ?array $rowBelow, float $bodyLineHeight): bool
    {
        if (!$this->isTwoColumnsOfText($row, $bodyLineHeight)) {
            return false;
        }

        return ($rowBelow !== null && $this->isTwoColumnsOfText($rowBelow, $bodyLineHeight) && $this->shareTheStartOfASecondColumn($row, $rowBelow, $bodyLineHeight))
            || ($rowAbove !== null && $this->isTwoColumnsOfText($rowAbove, $bodyLineHeight) && $this->shareTheStartOfASecondColumn($row, $rowAbove, $bodyLineHeight));
    }

    /**
     * A footnote line that splits at a font change (a link, an italic title) also looks like two columns; the second columns of
     * two rows of a table start at the same place (within half a body line height), the splits of a footnote do not (bl-afp p124).
     *
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $otherRow
     */
    private function shareTheStartOfASecondColumn(array $row, array $otherRow, float $bodyLineHeight): bool
    {
        $startsOfOtherRow = $this->startsOfText($otherRow);
        $startsOfRow = $this->startsOfText($row);

        if ($startsOfRow === []) {
            return false;
        }

        $firstStart = min($startsOfRow);

        foreach ($startsOfRow as $start) {
            if ($start - $firstStart < self::COLUMN_GAP_IN_LINE_HEIGHTS * $bodyLineHeight) {
                continue;
            }

            foreach ($startsOfOtherRow as $otherStart) {
                if (abs($start - $otherStart) <= self::MAX_OFFSET_OF_COLUMN_STARTS_IN_LINE_HEIGHTS * $bodyLineHeight) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     *
     * @return list<float> the left edges of the fragments that hold text of a footnote's length
     */
    private function startsOfText(array $row): array
    {
        return array_values(array_map(
            static fn(TextFragment $fragment): float => $fragment->left,
            array_filter($row, static fn(TextFragment $fragment): bool => mb_strlen(trim($fragment->text)) >= self::MIN_FOOTNOTE_START_CHARACTERS),
        ));
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isTwoColumnsOfText(array $row, float $bodyLineHeight): bool
    {
        $startsOfText = $this->startsOfText($row);

        return $startsOfText !== [] && max($startsOfText) - min($startsOfText) >= self::COLUMN_GAP_IN_LINE_HEIGHTS * $bodyLineHeight;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function canStartFootnotes(array $row, float $bodyLineHeight): bool
    {
        $text = RowMeasure::textOf($row);

        return mb_strlen($text) >= self::MIN_FOOTNOTE_START_CHARACTERS
            && $this->startsWithFootnoteNumberOrSymbol($text)
            && !$this->isRunningFooter($row)
            && !RowMeasure::hasGapWiderThan($row, self::COLUMN_GAP_IN_LINE_HEIGHTS * $bodyLineHeight)
            && $this->countNumbersAtTheStartOfAColumn($row, $bodyLineHeight) < 2;
    }

    /**
     * A footnote row has one footnote number. Two numbers that each start a column are two columns that each start with one
     * (the paragraph numbers of a synopsis); a superscript number inside a line ("Zürich ²2023") is no column.
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function countNumbersAtTheStartOfAColumn(array $row, float $bodyLineHeight): int
    {
        $count = 0;

        foreach ($row as $index => $fragment) {
            $startsColumn = $index === 0 || $fragment->left - $row[$index - 1]->right > self::COLUMN_START_GAP_IN_LINE_HEIGHTS * $bodyLineHeight;

            if ($startsColumn && preg_match('/^\d{1,3}\)?$/', trim($fragment->text)) === 1) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * A footnote number and a word, a number and a cited page ("10 118. Geschäftsbericht"), or a symbol; not a date ("23.04.2025").
     */
    private function startsWithFootnoteNumberOrSymbol(string $text): bool
    {
        $pattern = sprintf('/^(?:\d{1,%d}\)?\s*[\p{L}«§]|\d{1,%d}\)?\s*\d{1,4}\.\s*\p{L}|[*†‡]\s*\S)/u', self::MAX_FOOTNOTE_NUMBER_DIGITS, self::MAX_FOOTNOTE_NUMBER_DIGITS);

        return preg_match($pattern, $text) === 1;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isRunningFooter(array $row): bool
    {
        return RowMeasure::hasLettersOfRunningText($row) && $this->repeatedRowPositions->isRepeating($row);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isPageForm(array $row): bool
    {
        return RowMeasure::isPageForm($row);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isSetSmallerThan(array $row, BodyTextStyle $bodyStyle): bool
    {
        return (int) round(RowMeasure::largestFontSizeOf($row)) < $bodyStyle->fontSizeInPixels;
    }
}
