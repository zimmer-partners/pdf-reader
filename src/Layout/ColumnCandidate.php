<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A band of rows that looks like columns, before the document-wide evidence decides what it is.
 *
 * @internal Helper of the column analysis, not part of the public API.
 */
final readonly class ColumnCandidate
{
    /**
     * @param list<float> $columnStarts the left edges of the second and the further columns, from left to right
     * @param non-empty-list<non-empty-list<TextFragment>> $rows the rows of the band
     */
    public function __construct(
        public int $firstRow,
        public array $columnStarts,
        public array $rows,
    ) {}

    public function rowCount(): int
    {
        return count($this->rows);
    }

    /**
     * The index of the column a fragment lies in: 0 for the first column.
     */
    public function columnIndexOf(TextFragment $fragment, float $toleranceInPixels): int
    {
        $index = 0;

        foreach ($this->columnStarts as $columnStart) {
            if ($fragment->left >= $columnStart - $toleranceInPixels) {
                ++$index;
            }
        }

        return $index;
    }
}
