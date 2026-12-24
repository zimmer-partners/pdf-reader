<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * The colour of a font as its letters appear on white paper. pdftohtml writes the colour that the document names and
 * beside it the opacity of the font: "invoice" of the general corpus sets its watermark in black (#000000) with an
 * opacity of 0.066667, which appears as #eeeeee, a brightness of 0.93.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class FontColour
{
    /** A colour as pdftohtml writes it: red, green and blue. */
    public const string PATTERN = '/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i';

    private const int WHITE = 255;

    /**
     * @param string $colour  as pdftohtml writes it ("#d5d5d5"), empty for a font without one
     * @param string $opacity as pdftohtml writes it, from 0 (transparent) to 1, empty for a font without one; what is no
     *                        number between them counts as opaque
     *
     * @return string|null the colour mixed with white in the same notation, null for one that is missing or written in
     *                     another way
     */
    public static function onWhitePaper(string $colour, string $opacity): ?string
    {
        if (preg_match(self::PATTERN, $colour, $parts) !== 1) {
            return null;
        }

        $isAnOpacity = is_numeric($opacity) && $opacity >= 0.0 && $opacity <= 1.0;
        $shareOfTheColour = $isAnOpacity ? (float) $opacity : 1.0;
        $mixWithWhite = static fn(string $part): int => (int) round(self::WHITE - $shareOfTheColour * (self::WHITE - (int) hexdec($part)));

        return vsprintf('#%02x%02x%02x', array_map($mixWithWhite, array_slice($parts, 1)));
    }
}
