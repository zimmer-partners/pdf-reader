<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Layout\ColumnBandSplitter;
use PdfReader\Layout\TextFragment;

/**
 * The number of columns the old ColumnBandSplitter sees on a page: the splitter is applied to the rows again and again
 * until it splits nothing more, every round that splits adds a column.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SplitterColumnCounter
{
    private const MAX_ROUNDS = 5;

    /**
     * @param list<non-empty-list<TextFragment>> $rows the rows of a page from top to bottom, each from left to right
     */
    public static function countFor(array $rows): int
    {
        $splitter = new ColumnBandSplitter();
        $columns = 1;

        for ($round = 0; $round < self::MAX_ROUNDS; ++$round) {
            $split = $splitter->split($rows);

            if (count($split) === count($rows)) {
                break;
            }

            $rows = $split;
            ++$columns;
        }

        return $columns;
    }
}
