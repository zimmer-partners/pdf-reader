<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * One piece of a block text, as cut by InlineTokens: plain text (without placeholder characters, not yet escaped for
 * any format), a footnote marker with the number of its footnote, or a link with its target and the text that is shown. Plain text and links are bold or italic when an emphasis span
 * covers them; a footnote marker never is.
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
        public bool $bold = false,
        public bool $italic = false,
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

    /**
     * The same plain text or link in a style; a footnote marker stays as it is.
     */
    public function inStyle(bool $bold, bool $italic): self
    {
        return $this->kind === InlineTokenKind::FootnoteReference ? $this : new self($this->kind, $this->text, $this->target, $this->footnoteNumber, $bold, $italic);
    }

    public function hasStyle(): bool
    {
        return $this->bold || $this->italic;
    }

    public function hasSameStyleAs(self $other): bool
    {
        return $this->bold === $other->bold && $this->italic === $other->italic;
    }
}
