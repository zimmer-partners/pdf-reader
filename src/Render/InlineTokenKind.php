<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * What a piece of a block text is for a renderer: text that is only escaped, a footnote marker, or a link.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
enum InlineTokenKind
{
    case PlainText;
    case FootnoteReference;
    case Link;
}
