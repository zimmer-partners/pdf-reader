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

    /** Two fragments of a row further apart than this many body line heights are two columns of a table. */
    private const COLUMN_GAP_IN_LINE_HEIGHTS = 3.0;

    /**
     * What is left of a page form once its digits are replaced by 0 and its case is ignored: "0", "seite 0", "seite 0/0",
     * "0 von 0", "- 0 -".
     */
    private const PAGE_FORM_PATTERN = '/^(?:\p{L}+\.?\s*)?[-–]?\s*0(?:\s*(?:\/|von|of)\s*0)?\s*[-–]?$/u';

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

        foreach ($rows as $row) {
            if (RowMeasure::topOf($row) <= RowMeasure::topOf($lastBodyRow) || !$this->isSetSmallerThan($row, $bodyStyle)) {
                continue;
            }

            if ($footnoteRows === []) {
                $footnoteRows = $this->canStartFootnotes($row, $bodyLineHeight) ? [$row] : [];
            } elseif ($this->isCloseBelowPreviousFootnoteRow($row, $footnoteRows, $bodyLineHeight) && $this->canContinueFootnotes($row)) {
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
     * @param non-empty-list<TextFragment> $row
     */
    private function canContinueFootnotes(array $row): bool
    {
        return !$this->isPageForm($row) && !$this->repeatedRowPositions->isRepeating($row);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function canStartFootnotes(array $row, float $bodyLineHeight): bool
    {
        $text = RowMeasure::textOf($row);

        return mb_strlen($text) >= self::MIN_FOOTNOTE_START_CHARACTERS
            && $this->startsWithFootnoteNumberOrSymbol($text)
            && !$this->isPageForm($row)
            && !$this->repeatedRowPositions->isRepeating($row)
            && !RowMeasure::hasGapWiderThan($row, self::COLUMN_GAP_IN_LINE_HEIGHTS * $bodyLineHeight)
            && $this->countNumberFragmentsOf($row) < 2;
    }

    /**
     * A footnote row has one footnote number. Two numbers in one row are two columns that each start with one (the
     * paragraph numbers of a synopsis).
     *
     * @param non-empty-list<TextFragment> $row
     */
    private function countNumberFragmentsOf(array $row): int
    {
        $isNumber = static fn(TextFragment $fragment): bool => preg_match('/^\d{1,3}\)?$/', trim($fragment->text)) === 1;

        return count(array_filter($row, $isNumber));
    }

    private function startsWithFootnoteNumberOrSymbol(string $text): bool
    {
        $pattern = sprintf('/^(?:\d{1,%d}\)?\s*\D|[*†‡]\s*\S)/u', self::MAX_FOOTNOTE_NUMBER_DIGITS);

        return preg_match($pattern, $text) === 1;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isPageForm(array $row): bool
    {
        $textWithoutDigits = (string) preg_replace('/\d+/u', '0', mb_strtolower(RowMeasure::textOf($row)));

        return preg_match(self::PAGE_FORM_PATTERN, $textWithoutDigits) === 1;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isSetSmallerThan(array $row, BodyTextStyle $bodyStyle): bool
    {
        return (int) round(RowMeasure::largestFontSizeOf($row)) < $bodyStyle->fontSizeInPixels;
    }
}
