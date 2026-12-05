<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Layout\Region;

/**
 * The column measure of a document as JSON, for the comparison with the reference of columns: per page (numbered from 1)
 * the number of columns the old splitter sees and the regions of the column analysis with their kind and column edges.
 * Loaded by the worker of the corpus comparison by its path, like BlockLineFormatter: it only relies on the public
 * properties of Region and matches the kind by its string value.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ColumnJsonFormatter
{
    /**
     * @param list<list<Region>> $regionsByPage
     * @param list<int> $splitterColumnsByPage the number of columns of the old splitter on each page
     *
     * @throws \InvalidArgumentException when the two lists have different lengths
     */
    public static function json(array $regionsByPage, array $splitterColumnsByPage): string
    {
        if (count($regionsByPage) !== count($splitterColumnsByPage)) {
            throw new \InvalidArgumentException('Regions and splitter columns must be given for the same pages');
        }

        $pages = [];

        foreach ($regionsByPage as $index => $regions) {
            $pages[] = [
                'page' => $index + 1,
                'splitterColumns' => $splitterColumnsByPage[$index],
                'regions' => array_map(self::region(...), $regions),
            ];
        }

        return json_encode(['pages' => $pages], JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @return array{top: float, bottom: float, kind: string, half: string|null, columns: list<array{float, float}>}
     */
    private static function region(Region $region): array
    {
        return [
            'top' => $region->top,
            'bottom' => $region->bottom,
            'kind' => $region->kind->value,
            'half' => $region->half,
            'columns' => array_map(static fn(array $column): array => [$column['left'], $column['right']], $region->columns),
        ];
    }
}
