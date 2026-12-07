<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\PageNumberAnalysis;

/**
 * The top and bottom zone of a page, where page numbers and running headers stand: the fixed share of the page height
 * of the first release (part 5 of the roadmap replaces it by the text frame).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class HeaderFooterZone
{
    public static function contains(FlowItem $item): bool
    {
        $line = $item->line;

        if ($line === null || $item->pageHeight <= 0.0) {
            return false;
        }

        return $line->top < PageNumberAnalysis::ZONE_SHARE * $item->pageHeight || self::isInFooter($item);
    }

    public static function isInFooter(FlowItem $item): bool
    {
        $line = $item->line;

        return $line !== null && $item->pageHeight > 0.0 && $line->top + $line->height > (1 - PageNumberAnalysis::ZONE_SHARE) * $item->pageHeight;
    }
}
