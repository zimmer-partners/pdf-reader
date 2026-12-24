<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Finds the pages whose rotated text needs the word boxes of pdftotext. Every call costs time, so a page is named only
 * when it holds a readable fragment that is far too narrow for its letters (`TextFragment::isFarTooNarrow()`) and is
 * more than furniture of the margin (`MarginFurniture`), such as the tab of a department or the line of a printer.
 * A fragment with a negative width names its page like one without a width: pdftohtml may give one to rotated lines that
 * it joined.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class RotatedTextPages
{
    /**
     * @param list<PageFragments>  $pages     all pages of one document, the texts of their fragments trimmed and not blank
     * @param MarginFurniture|null $furniture the furniture of these pages, if it is known already
     *
     * @return list<int> the indexes of the pages, ascending
     */
    public static function find(array $pages, ?MarginFurniture $furniture = null): array
    {
        $furniture ??= MarginFurniture::find($pages);
        $pageIndexes = [];

        foreach ($pages as $pageIndex => $page) {
            if (array_diff_key($page->selectReadableNarrowFragments(), $furniture->reasonsOfPage($pageIndex)) !== []) {
                $pageIndexes[] = $pageIndex;
            }
        }

        return $pageIndexes;
    }
}
