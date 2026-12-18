<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\BlockKind;
use PdfReader\Document\PageMarks;
use PdfReader\Document\TextBlock;

/**
 * The order in which the renderers walk the blocks of a document: consecutive list items with the same quote state are
 * one group, every other block (but a footnote, which the renderer writes at the end and which interrupts nothing) is a group of its own, and every group knows whether it is quoted and which printed pages
 * it opens. What the groups look like in a format (tags, markers, indentation) stays with the renderer.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class BlockGroups
{
    /**
     * @param list<TextBlock> $blocks
     *
     * @return list<BlockGroup>
     */
    public static function of(array $blocks): array
    {
        $pageMarks = PageMarks::of($blocks);
        $groups = [];
        $listItems = [];
        $listAnchors = [];

        foreach ($blocks as $position => $block) {
            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            $anchors = isset($pageMarks[$position]) ? [PageMarks::anchorOf($pageMarks[$position])] : [];

            if ($listItems !== [] && ($block->kind !== BlockKind::ListItem || $listItems[0]->quoted !== $block->quoted)) {
                $groups[] = new BlockGroup($listItems, true, $listItems[0]->quoted, $listAnchors);
                $listItems = [];
                $listAnchors = [];
            }

            if ($block->kind === BlockKind::ListItem) {
                $listItems[] = $block;
                array_push($listAnchors, ...$anchors);
            } else {
                $groups[] = new BlockGroup([$block], false, $block->quoted, $anchors);
            }
        }

        if ($listItems !== []) {
            $groups[] = new BlockGroup($listItems, true, $listItems[0]->quoted, $listAnchors);
        }

        return $groups;
    }
}
