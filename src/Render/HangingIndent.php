<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Puts a text of several lines behind a start (a list marker, a footnote number): the first line follows the start, the
 * further lines are indented under it. An empty line stays empty, so no line ends in spaces, unless the caller asks for
 * the indented empty line (the Markdown lists have always written it, so their output stays as it was).
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final class HangingIndent
{
    /**
     * @param ?string $continuation      the indentation of the further lines; null: as wide as the start
     * @param bool    $indentsEmptyLines whether an empty line also gets the indentation
     *
     * @return non-empty-list<string>
     */
    public static function lines(string $start, string $text, ?string $continuation = null, bool $indentsEmptyLines = false): array
    {
        $continuation ??= DisplayWidth::spacesFor($start);
        $textLines = explode("\n", $text);
        $lines = [$start . array_shift($textLines)];

        foreach ($textLines as $textLine) {
            $lines[] = $textLine === '' && !$indentsEmptyLines ? '' : $continuation . $textLine;
        }

        return $lines;
    }
}
