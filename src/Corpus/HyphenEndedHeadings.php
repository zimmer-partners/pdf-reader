<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Headings that end with a hyphen after a letter ("Finanz-"): a heading cut off from the line that goes on with the
 * rest of its word. A dash after a space ("Finanzen –") is punctuation and does not count.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class HyphenEndedHeadings implements SuspiciousForm
{
    private const KIND_OF_A_HEADING = 'heading';

    /** A letter, then a hyphen-minus or a hyphen (U+2010) at the end of the trimmed text. */
    private const HYPHEN_AFTER_A_LETTER_PATTERN = '/\p{L}[-\x{2010}]$/u';

    public function name(): string
    {
        return 'hyphen-ended-headings';
    }

    public function placesIn(array $blocks): array
    {
        $places = [];

        foreach ($blocks as $block) {
            if ($block['kind'] === self::KIND_OF_A_HEADING && SuspiciousForms::isMatching(self::HYPHEN_AFTER_A_LETTER_PATTERN, trim($block['text']))) {
                $places[] = SuspiciousForms::placeOf($block['page'], $block['text']);
            }
        }

        return $places;
    }
}
