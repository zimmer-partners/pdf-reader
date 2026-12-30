<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A run of text as pdftohtml delivers it. Several fragments make up one visible line.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class TextFragment
{
    /**
     * A width below this share of the height for each letter is no width of upright text. In the recorded corpora, without
     * the Arabic of un-ar, upright text has at least 0.119 (".." of de-skript-ulm, page 43) and slanted labels 0.122;
     * the names of glyphs have at most 0.056 (awesome-coverletter, page 1) and two rotated lines joined to one 0.011.
     */
    private const float MIN_LETTER_WIDTH_IN_HEIGHTS = 0.08;

    /** Fragments closer than this and without a space between them are written together ("Studien" + "gang"). */
    public const float GLUE_GAP_IN_PIXELS = 2.0;

    /** White space including the non-breaking space. */
    public const string WHITE_SPACE_CHARACTER = '[\s\x{00A0}]';

    /** What becomes a single space in the text of a fragment. */
    public const string WHITE_SPACE_RUN = '/' . self::WHITE_SPACE_CHARACTER . '+/u';

    public function __construct(
        public string $text,
        public bool $spaceBefore,
        public bool $spaceAfter,
        public float $top,
        public float $left,
        public float $right,
        public float $height,
        public float $fontSize,
        public bool $bold,
        public bool $italic = false,
        public bool $isMarginReference = false,
        public bool $isDrawnTwice = false,
        /** The text with every blank that was drawn, also before and behind it; empty when it is the text itself. */
        public string $drawnText = '',
    ) {}

    /**
     * The same fragment as a footnote reference in the right margin of its table.
     */
    public function asMarginReference(): self
    {
        return new self($this->text, $this->spaceBefore, $this->spaceAfter, $this->top, $this->left, $this->right, $this->height, $this->fontSize, $this->bold, $this->italic, true, $this->isDrawnTwice, $this->drawnText);
    }

    /**
     * The same fragment, whose second layer in the same place was dropped.
     */
    public function asDrawnTwice(): self
    {
        return new self($this->text, $this->spaceBefore, $this->spaceAfter, $this->top, $this->left, $this->right, $this->height, $this->fontSize, $this->bold, $this->italic, $this->isMarginReference, true, $this->drawnText);
    }

    /**
     * The same fragment with or without a space before and behind its text.
     */
    public function withSpaces(bool $before, bool $after): self
    {
        return new self($this->text, $before, $after, $this->top, $this->left, $this->right, $this->height, $this->fontSize, $this->bold, $this->italic, $this->isMarginReference, $this->isDrawnTwice, $this->drawnText);
    }

    /**
     * pdftohtml gives no width to rotated text and to a few upright characters.
     */
    public function hasNoWidth(): bool
    {
        return $this->right <= $this->left;
    }

    /**
     * Whether the letters cannot stand beside each other in the width: the fragment has none, holds two rotated lines
     * joined to one, or a text behind a single sign (the name of a glyph).
     */
    public function isFarTooNarrow(): bool
    {
        return $this->hasNoWidth() || $this->right - $this->left < self::MIN_LETTER_WIDTH_IN_HEIGHTS * $this->height * mb_strlen($this->text);
    }

    /**
     * Whether the reader writes the next fragment of the same row right behind this one, without a space.
     */
    public function isWrittenTogetherWith(self $next): bool
    {
        return !$this->spaceAfter
            && !$next->spaceBefore
            && $next->left - $this->right < self::GLUE_GAP_IN_PIXELS;
    }

    public function centerHeight(): float
    {
        return $this->top + $this->height / 2;
    }
}
