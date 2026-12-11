<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The frame measure of a document as JSON, for the comparison with the reference of frames: per page (numbered from 1) the
 * top and bottom edge of the text frame measured on the page in per mille of the page height (null for a page with little body text) and whether
 * text stands in the header zone, in the footer zone and in a footnote area. Loaded by the worker of the corpus
 * comparison by its path, like PagesJsonFormatter: it takes plain values, so it does not depend on the classes of the git
 * state that is structured.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FramesJsonFormatter
{
    private const int PER_MILLE = 1000;

    /**
     * @param list<array{frame: array{int, int}|null, hasHeader: bool, hasFooter: bool, hasFootnotes: bool}> $pages
     */
    public static function json(array $pages): string
    {
        $entries = [];

        foreach ($pages as $index => $page) {
            $entries[] = [
                'page' => $index + 1,
                'frame' => $page['frame'] === null ? null : ['top' => $page['frame'][0], 'bottom' => $page['frame'][1]],
                'header' => $page['hasHeader'],
                'footer' => $page['hasFooter'],
                'footnotes' => $page['hasFootnotes'],
            ];
        }

        return json_encode(['pages' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @return array{int, int} the two edges in per mille of the page height, kept between 0 and 1000
     */
    public static function perMille(float $top, float $bottom, float $pageHeight): array
    {
        $toPerMille = static fn(float $pixels): int => max(0, min(self::PER_MILLE, (int) round(self::PER_MILLE * $pixels / $pageHeight)));

        return [$toPerMille($top), $toPerMille($bottom)];
    }
}
