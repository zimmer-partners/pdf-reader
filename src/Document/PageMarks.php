<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * Which blocks open a printed page: the first block (a footnote never does) of each printed page. A printed page that
 * comes again later (numbering that starts over) is opened once, by its first block, so the anchors of a document are
 * unique and a reference goes to the first.
 *
 * @internal Shared by the span stage and the renderers, not part of the public API.
 */
final class PageMarks
{
    private const PRINTED_PAGE_PATTERN = '/^[0-9A-Za-z]{1,8}$/';

    /**
     * @param list<TextBlock> $blocks
     *
     * @return array<int, string> position of the block => the printed page it opens
     */
    public static function of(array $blocks): array
    {
        $marks = [];
        $seen = [];

        foreach ($blocks as $position => $block) {
            $page = $block->printedPage;

            if ($page === null || $block->kind === BlockKind::Footnote || isset($seen[$page]) || preg_match(self::PRINTED_PAGE_PATTERN, $page) !== 1) {
                continue;
            }

            $seen[$page] = true;
            $marks[$position] = $page;
        }

        return $marks;
    }

    public static function anchorOf(string $printedPage): string
    {
        return 'p-' . $printedPage;
    }
}
