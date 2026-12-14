<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\TextBlock;

/**
 * The numbers beside the rows of a table that refer to explanations below it: the rightmost column, when it holds only
 * numbers of one or two digits, each of which a tab letter may follow ("2 PD").
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MarginNumbers
{
    private const string MARGIN_NUMBER_PATTERN = '/^(\d{1,2})(?: \p{Lu}{1,4})?$/u';

    /**
     * @return list<int> from top to bottom, header rows left out; empty when the block has no column of margin numbers, as any block
     *     that is no table
     */
    public static function of(TextBlock $table): array
    {
        $numbers = [];

        foreach ($table->rows as $row) {
            $text = $row->header ? '' : $row->cells[array_key_last($row->cells)]->text;

            if ($text === '') {
                continue;
            }

            if (preg_match(self::MARGIN_NUMBER_PATTERN, $text, $match) !== 1) {
                return [];
            }

            $numbers[] = (int) $match[1];
        }

        return $numbers;
    }
}
