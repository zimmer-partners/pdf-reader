<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * The number of columns a text takes in a monospaced line: wide characters count two, combining marks none, a tab one
 * (the formats that align text by this width never write a tab, they write a space).
 *
 * @internal Helper of the plain text renderer, not part of the public API.
 */
final class DisplayWidth
{
    public static function of(string $text): int
    {
        $withoutMarks = (string) preg_replace('/[\p{Mn}\p{Me}]+/u', '', str_replace("\t", ' ', $text));

        return mb_strwidth($withoutMarks);
    }

    /**
     * @return string as many spaces as the text is wide
     */
    public static function spacesFor(string $text): string
    {
        return str_repeat(' ', self::of($text));
    }
}
