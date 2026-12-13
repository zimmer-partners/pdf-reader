<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;

/**
 * Measures how many of the cells of a candidate right of its first column are amounts: from 0.4 on the candidate is a
 * table of amounts, and no text.
 *
 * @internal Helper of the column analysis and the ruled grid refiner, not part of the public API.
 */
final class NumericShare
{
    public const MIN_SHARE_OF_A_TABLE_OF_AMOUNTS = 0.4;

    /** A number set in this share of the font size of its row or less is raised (a footnote marker, a paragraph number). */
    private const RAISED_NUMBER_FONT_SIZE_SHARE = 0.8;

    private const WHOLE_NUMBER_OF_UP_TO_THREE_DIGITS_PATTERN = '/^\d{1,3}$/';

    private readonly AmountText $amounts;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $this->amounts = new AmountText($conventions);
    }

    /**
     * The share of the fragments right of the first column start that are amounts or whole numbers (pdftohtml delivers
     * each cell of a table as a fragment, sometimes several cells as one; a fragment of white space is no cell). A
     * single number at the end of a row, behind a text of the same column (the page number behind a title in a table
     * of contents), is the narrow side column of a text, not a cell of a table: it counts as no piece. A row with two or
     * more numbers is a row of a table.
     */
    public function measure(ColumnCandidate $candidate, float $columnToleranceInPixels): float
    {
        $pieces = 0;
        $numericPieces = 0;

        foreach ($candidate->rows as $row) {
            $rowPieces = $this->collectPieces($candidate, $row, $columnToleranceInPixels);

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
    private function collectPieces(ColumnCandidate $candidate, array $row, float $columnToleranceInPixels): array
    {
        $pieces = [];
        $largestFontSize = max(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $row));

        foreach ($row as $fragment) {
            $columnIndex = $candidate->columnIndexOf($fragment, $columnToleranceInPixels);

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
