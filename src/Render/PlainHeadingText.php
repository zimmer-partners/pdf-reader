<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\FootnoteMarker;

/**
 * The text of a heading or of an entry of the table of contents as one line of plain text, for the formats that write a
 * heading as a line: runs of white space (and line breaks) become one space, footnote markers go.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class PlainHeadingText
{
    public static function of(string $text): string
    {
        $withoutMarkers = FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text));

        return trim((string) preg_replace('/\s+/u', ' ', $withoutMarkers));
    }
}
