<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * The one definition of a label that wraps below its row: closer to the line above than rows are to each other, at the left
 * edge of the label text of its row, in the weight of that row (a bold line is a group title), with no value in it (a bare
 * number there is the end of the label, "ab" / "2023": a value stands in a column of its own; it is no wrap under a row that
 * starts with a number itself, the axis of a chart: "0,5" under "1,0"). TableDetector keeps such a line in its row, and
 * ParagraphStarts does not end the paragraph of a row in front of it.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class WrappedLabel
{
    /** A wrapped line sits closer to its row than the next row does (measured: 0.72 to 0.90 of the row pitch). */
    private const MAX_SHARE_OF_THE_ROW_PITCH = 0.95;
    /**
     * Below a row that starts with a code the wrapped line is indented to the text after the code, which is evidence
     * enough to allow the full row pitch (bl-afp page 179: both are 15 pixels).
     */
    private const MAX_SHARE_OF_THE_ROW_PITCH_BELOW_A_CODE = 1.05;
    private const BARE_NUMBER_PATTERN = '/^\d+$/';
    /** The space between a code and the label text, in characters. */
    private const CHARACTERS_OF_THE_SPACE_AFTER_A_CODE = 1;
    /**
     * pdftohtml often delivers the code and the label as one fragment, so the left edge of the label text is estimated
     * by the share of characters; a measured edge is off by up to 5 px, so the estimate gets twice the tolerance.
     */
    private const ESTIMATED_EDGE_TOLERANCE_FACTOR = 2.0;

    /**
     * @param float $distance top to top of the segment's line and the row
     * @param float $rowPitch the top-to-top distance of the rows of the table
     */
    public static function isBelowItsRow(LayoutRun $segment, TableLine $row, float $distance, float $rowPitch): bool
    {
        $maxShare = LabelCode::isIndicator($row->runsOf($row->segments[0])[0]->text)
            ? self::MAX_SHARE_OF_THE_ROW_PITCH_BELOW_A_CODE
            : self::MAX_SHARE_OF_THE_ROW_PITCH;

        return $distance <= $maxShare * $rowPitch
            && (!AmountText::isNumberWithoutLetters($segment->text) || !AmountText::isNumberWithoutLetters($row->segments[0]->text))
            && preg_match(LabelCode::STARTS_A_ROW_PATTERN, $segment->text) !== 1
            && $segment->bold === $row->segments[0]->bold
            && self::isAtTheLabelTextOf($row, $segment->left);
    }

    /**
     * Whether a left edge is that of the label text of a row: of its first segment, or of the second one when the first
     * is a bare number, or, when the first word is a code, of the word after it (its own run, or estimated inside a fragment that holds both).
     */
    private static function isAtTheLabelTextOf(TableLine $row, float $left): bool
    {
        if (isset($row->segments[1]) && preg_match(self::BARE_NUMBER_PATTERN, $row->segments[0]->text) === 1) {
            return abs($left - $row->segments[1]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        $runs = $row->runsOf($row->segments[0]);
        $first = $runs[0];

        if (preg_match(LabelCode::LEADING_PATTERN, $first->text, $code) !== 1) {
            return abs($left - $row->segments[0]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        if (isset($runs[1]) && $first->text === $code[0]) {
            return abs($left - $runs[1]->left) <= TableBuilder::ANCHOR_TOLERANCE;
        }

        $estimate = $first->left + ($first->right - $first->left) * (mb_strlen($code[0]) + self::CHARACTERS_OF_THE_SPACE_AFTER_A_CODE) / mb_strlen($first->text);

        return abs($left - $estimate) <= self::ESTIMATED_EDGE_TOLERANCE_FACTOR * TableBuilder::ANCHOR_TOLERANCE;
    }
}
