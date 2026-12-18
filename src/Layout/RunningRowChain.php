<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Walks the chain of running rows from one edge of a page inwards: the rows whose text repeats (their key is in the set of keys) and
 * the page numbers between them. A page number belongs to the chain when it is the outermost row or follows a row of running text,
 * a number behind a number ends the chain.
 *
 * @internal Helper of `RunningRows`, not part of the public API.
 */
final readonly class RunningRowChain
{
    /**
     * @param array<string, mixed> $keys the keys of the rows that repeat
     * @param \Closure(non-empty-list<TextFragment>, non-empty-list<TextFragment>, FrameEdge): bool $isPageNumber whether the row (the row behind it, towards the text) is a page number at this edge
     */
    public function __construct(
        private array $keys,
        private \Closure $isPageNumber,
        private FrameEdge $edge,
    ) {}

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return int how many rows from the edge are running lines
     */
    public function countRunningRows(array $rowsFromTheEdge): int
    {
        $count = 0;
        $previousIsText = false;

        while ($count < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$count + 1])) {
            $isNumber = $this->readRow($rowsFromTheEdge, $count, $previousIsText);

            if ($isNumber === null) {
                break;
            }

            $previousIsText = !$isNumber;
            ++$count;
        }

        return $count;
    }

    /**
     * The chain of repeating rows from the edge runs as far as the last row that is set apart from the row behind it; the rows of the
     * chain count as set apart.
     *
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return list<string> the keys of the text rows that belong to the chain
     */
    public function keysOfTextRowsSetApart(array $rowsFromTheEdge): array
    {
        $chainLength = 0;
        $previousIsText = false;
        $keyOfTextPlace = [];

        for ($place = 0; $place < RunningRows::MAX_ROWS && isset($rowsFromTheEdge[$place + 1]); ++$place) {
            $isNumber = $this->readRow($rowsFromTheEdge, $place, $previousIsText);

            if ($isNumber === null) {
                break;
            }

            $key = RunningRows::keyOfRow($rowsFromTheEdge[$place]);

            if ($isNumber || $this->isSetApartInTheChain($rowsFromTheEdge, $place, in_array($key, $keyOfTextPlace, true))) {
                $chainLength = $place + 1;
            }

            if (!$isNumber) {
                $keyOfTextPlace[$place] = $key;
            }

            $previousIsText = !$isNumber;
        }

        return array_values(array_filter($keyOfTextPlace, static fn(int $place): bool => $place < $chainLength, ARRAY_FILTER_USE_KEY));
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     *
     * @return ?bool null when the chain ends before the row, else whether the row is a page number
     */
    private function readRow(array $rowsFromTheEdge, int $place, bool $previousIsText): ?bool
    {
        $row = $rowsFromTheEdge[$place];
        $rowBehind = $rowsFromTheEdge[$place + 1];
        $looksLikeNumber = ($this->isPageNumber)($row, $rowBehind, $this->edge) || $this->isRowWithANumberAboveARunningKey($row, $rowBehind);
        $isNumber = $looksLikeNumber && ($place === 0 || $previousIsText);

        if (($looksLikeNumber && !$isNumber) || (!$isNumber && !isset($this->keys[RunningRows::keyOfRow($row)]))) {
            return null;
        }

        return $isNumber;
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rowsFromTheEdge
     */
    private function isSetApartInTheChain(array $rowsFromTheEdge, int $place, bool $keyIsInTheChainAbove): bool
    {
        $row = $rowsFromTheEdge[$place];
        $rowBehind = $rowsFromTheEdge[$place + 1];

        return ($keyIsInTheChainAbove && RowMeasure::largestFontSizeOf($row) > RowMeasure::largestFontSizeOf($rowBehind))
            || RunningRows::isSetApart($row, $rowBehind);
    }

    /**
     * A row with a page number at its start or its end (the section title of a spread: "12 Linienstatistik ... 13") that has a running
     * row behind it, set in another size, is part of the chain: its words change from section to section, so its text runs on no page.
     *
     * @param non-empty-list<TextFragment> $row
     * @param non-empty-list<TextFragment> $rowBehind
     */
    private function isRowWithANumberAboveARunningKey(array $row, array $rowBehind): bool
    {
        return isset($this->keys[RunningRows::keyOfRow($rowBehind)]) && !isset($this->keys[RunningRows::keyOfRow($row)])
            && round(RowMeasure::largestFontSizeOf($row)) !== round(RowMeasure::largestFontSizeOf($rowBehind))
            && preg_match('/^\d{1,4}\D|\D\d{1,4}$/u', trim(RowMeasure::textOf($row))) === 1;
    }
}
