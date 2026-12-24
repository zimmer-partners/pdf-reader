<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * A word that runs up or down the page, with the box it fills there, in pixels of the layout.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedWord
{
    /**
     * @param int                   $lineIndex the index of its line among the lines that pdftotext found on the page
     * @param RotatedWordStyle|null $style     null when pdftohtml delivers no fragment for its line
     */
    public function __construct(
        public string $text,
        public float $left,
        public float $top,
        public float $right,
        public float $bottom,
        public TextDirection $direction,
        public int $lineIndex,
        public ?RotatedWordStyle $style,
    ) {}

    /**
     * @param list<self> $words of one page
     *
     * @return list<string> the words of each line, joined by a space; lines and words in the order of the words
     */
    public static function textsOfLines(array $words): array
    {
        $textsByLine = [];

        foreach ($words as $word) {
            $textsByLine[$word->lineIndex][] = $word->text;
        }

        return array_map(static fn(array $texts): string => implode(' ', $texts), array_values($textsByLine));
    }
}
