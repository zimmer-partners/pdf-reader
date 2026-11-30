<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * @internal Helper of the renderers, not part of the public API.
 */
final class Html
{
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
