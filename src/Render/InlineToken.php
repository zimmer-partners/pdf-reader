<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * One piece of a block text, as found by LinkDetector: plain text (without placeholder characters, not yet escaped for
 * any format), a footnote marker with the number of its footnote, or a link with its target and the text that is shown.
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class InlineToken
{
    private function __construct(
        public InlineTokenKind $kind,
        public string $text = '',
        public ?string $target = null,
        public ?int $footnoteNumber = null,
    ) {}

    public static function plain(string $text): self
    {
        return new self(InlineTokenKind::PlainText, $text);
    }

    public static function footnote(int $footnoteNumber): self
    {
        return new self(InlineTokenKind::FootnoteReference, footnoteNumber: $footnoteNumber);
    }

    public static function link(string $target, string $text): self
    {
        return new self(InlineTokenKind::Link, $text, $target);
    }
}
