<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * Characters of symbol fonts (Symbol, Wingdings) that poppler cannot map to Unicode arrive in the private use area
 * U+F000 to U+F0FF, one code per glyph of the font. In the documents they are bullets of slides and attached sheets;
 * on the page they would show as empty boxes. At the start of a line ListMarker reads them as bullets; TextBlock
 * removes all others, so no block keeps one. The footnote placeholders (U+E000, U+E001) lie outside this range and
 * stay.
 *
 * @internal Helper of the document model and the stages, not part of the public API.
 */
final class SymbolFontCharacters
{
    /** The range for a character class of a regular expression with the u modifier. */
    public const RANGE = '\x{F000}-\x{F0FF}';

    private const AT_THE_EDGES_PATTERN = '/^\s*[' . self::RANGE . ']+\s*|\s*[' . self::RANGE . ']+\s*$/u';
    private const BETWEEN_TEXT_PATTERN = '/\s*[' . self::RANGE . ']+\s*/u';

    /**
     * The text without symbol font characters: at the start or the end they go with the spaces around them, between two
     * words they leave one space.
     */
    public static function removeFromText(string $text): string
    {
        $withoutEdges = preg_replace(self::AT_THE_EDGES_PATTERN, '', $text);

        if ($withoutEdges === null) {
            return $text;
        }

        return preg_replace(self::BETWEEN_TEXT_PATTERN, ' ', $withoutEdges) ?? $withoutEdges;
    }
}
