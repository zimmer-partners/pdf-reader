<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;

/**
 * The text of a hint at figures (images) or graphics (vector drawings) of a PDF page: "Abbildung im PDF, Seite 17",
 * "3 Grafiken im PDF, Seite 31". Shared by the renderers, so that every format says the same. Many on one page are not
 * counted (a page of icons or thumbnails).
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class HintText
{
    /** Above this many figures or graphics on one page the hint does not count them. */
    private const MAX_COUNTED_FIGURES = 12;

    public static function describe(TextBlock $hint): string
    {
        [$singular, $plural] = match ($hint->kind) {
            BlockKind::FigureHint => ['Abbildung', 'Abbildungen'],
            BlockKind::GraphicHint => ['Grafik', 'Grafiken'],
            default => throw new InvalidArgumentException('Only a hint at figures or graphics has a hint text.'),
        };

        $page = (int) $hint->pdfPage;
        $count = (int) $hint->count;

        return match (true) {
            $count === 1 => $singular . ' im PDF, Seite ' . $page,
            $count > self::MAX_COUNTED_FIGURES => $plural . ' im PDF, Seite ' . $page,
            default => $count . ' ' . $plural . ' im PDF, Seite ' . $page,
        };
    }
}
