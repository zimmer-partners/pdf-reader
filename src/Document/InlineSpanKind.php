<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * What a piece of a text is. The first six are produced for every text (`page`: the target is the printed page that the text names), `bold` and `italic` only in table cells, for a part of a cell; a renderer ignores every kind it does not know.
 */
enum InlineSpanKind: string
{
    case Footnote = 'footnote';
    case Url = 'url';
    case Email = 'email';
    case Doi = 'doi';
    case Reference = 'reference';
    case Page = 'page';
    case Bold = 'bold';
    case Italic = 'italic';

    /** A kind that a renderer turns into a link. */
    public function isLink(): bool
    {
        return $this === self::Url || $this === self::Email || $this === self::Doi || $this === self::Reference;
    }

    /** Bold or italic. */
    public function isEmphasis(): bool
    {
        return $this === self::Bold || $this === self::Italic;
    }
}
