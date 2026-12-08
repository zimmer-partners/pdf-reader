<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The page number measure of a document as JSON, for the comparison with the reference of pages: per page (numbered
 * from 1) the page numbers the page numbering scheme found and the lines of the header and footer zone that the stage for page numbers
 * leaves in the text. Loaded by the worker of the corpus comparison by its path, like BlockLineFormatter: it takes plain
 * values, so it does not depend on the classes of the git state that is structured.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PagesJsonFormatter
{
    /**
     * @param list<list<int>>                    $numbersByPage   the printed numbers of every page: none, one, or two on a spread
     * @param list<list<array{string, string}>>  $linesLeftByPage for every page the lines that stay in a zone as [zone, text]
     * @param list<list<int>>                    $sidesByPage     for every page the half (0 left, 1 right) of each of its numbers; empty when not known
     *
     * @throws \InvalidArgumentException when the two lists have different lengths
     */
    public static function json(array $numbersByPage, array $linesLeftByPage, array $sidesByPage = []): string
    {
        if (count($numbersByPage) !== count($linesLeftByPage)) {
            throw new \InvalidArgumentException('Numbers and lines must be given for the same pages');
        }

        $pages = [];

        foreach ($numbersByPage as $index => $numbers) {
            $pages[] = [
                'page' => $index + 1,
                'numbers' => $numbers,
                ...($sidesByPage === [] ? [] : ['sides' => $sidesByPage[$index] ?? []]),
                'linesLeft' => array_map(static fn(array $line): array => ['zone' => $line[0], 'text' => $line[1]], $linesLeftByPage[$index]),
            ];
        }

        return json_encode(['pages' => $pages], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }
}
