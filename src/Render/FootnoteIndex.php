<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;

/**
 * The footnotes of a document by their number. Of two footnotes with the same number (a damaged cache file) the first
 * wins, so that references and ids stay unique.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class FootnoteIndex
{
    /**
     * @param list<TextBlock> $blocks
     *
     * @return array<int, TextBlock> in the order of the document
     */
    public static function byNumber(array $blocks): array
    {
        $footnotes = [];

        foreach ($blocks as $block) {
            if ($block->kind === BlockKind::Footnote && !isset($footnotes[(int) $block->number])) {
                $footnotes[(int) $block->number] = $block;
            }
        }

        return $footnotes;
    }
}
