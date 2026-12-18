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

    public static function describe(TextBlock $hint, Labels $labels): string
    {
        [$singular, $plural] = match ($hint->kind) {
            BlockKind::FigureHint => [$labels->figureSingular, $labels->figurePlural],
            BlockKind::GraphicHint => [$labels->graphicSingular, $labels->graphicPlural],
            default => throw new InvalidArgumentException('Only a hint at figures or graphics has a hint text.'),
        };

        $page = (int) $hint->pdfPage;
        $count = (int) $hint->count;

        $subject = match (true) {
            $count === 1 => $singular,
            $count > self::MAX_COUNTED_FIGURES => $plural,
            default => $count . ' ' . $plural,
        };

        return $labels->nameHintAtPdfPage($subject, $page);
    }
}
