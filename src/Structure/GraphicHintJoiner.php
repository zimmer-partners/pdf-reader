<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;

/**
 * Makes one hint with their count of graphic hints that stand next to each other on the same page; the hint covers the
 * union of their boxes. A placeholder (FlowItem::$isPartOfAFigure) is joined with placeholders only: it leaves the flow later,
 * the hint beside it stays.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class GraphicHintJoiner
{
    /**
     * @param list<FlowItem> $items
     *
     * @return list<FlowItem>
     */
    public static function join(array $items): array
    {
        $joined = [];

        foreach ($items as $item) {
            $previous = $joined === [] ? null : $joined[array_key_last($joined)];

            if (self::isGraphicHint($item) && $previous !== null && self::isGraphicHint($previous) && $previous->pageIndex === $item->pageIndex
                && $previous->isPartOfAFigure === $item->isPartOfAFigure) {
                $hint = FlowItem::ofBlock(
                    TextBlock::graphicHint($item->pageIndex + 1, (int) $previous->block?->count + (int) $item->block?->count),
                    $item->pageIndex,
                    $item->pageHeight,
                    self::unionOfBounds($previous->bounds(), $item->bounds()),
                );
                $joined[array_key_last($joined)] = $item->isPartOfAFigure ? $hint->asPartOfAFigure() : $hint;
                continue;
            }

            $joined[] = $item;
        }

        return $joined;
    }

    public static function unionOfBounds(?FlowBounds $first, ?FlowBounds $second): ?FlowBounds
    {
        if ($first === null || $second === null) {
            return $first ?? $second;
        }

        return new FlowBounds(min($first->top, $second->top), min($first->left, $second->left), max($first->bottom, $second->bottom), max($first->right, $second->right));
    }

    private static function isGraphicHint(FlowItem $item): bool
    {
        return $item->block?->kind === BlockKind::GraphicHint;
    }
}
