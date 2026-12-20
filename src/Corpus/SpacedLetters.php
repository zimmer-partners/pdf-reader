<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * At least four single letters in a row, each followed by a space ("b e s c h l i e s s t"): letter-spaced text that
 * the reading did not join into its word. One place per run; hints are skipped.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SpacedLetters implements SuspiciousForm
{
    /** Four or more letters, each alone between spaces, not glued to a letter or digit before or after the run. */
    private const SPACED_LETTERS_PATTERN = '/(?<![\p{L}\p{N}])(?:\p{L} ){3,}\p{L}(?![\p{L}\p{N}])/u';

    public function name(): string
    {
        return 'spaced-letters';
    }

    public function placesIn(array $blocks): array
    {
        $places = [];

        foreach ($blocks as $block) {
            if (SuspiciousForms::isAHint($block['kind'])) {
                continue;
            }

            $count = (int) preg_match_all(self::SPACED_LETTERS_PATTERN, $block['text']);

            for ($i = 0; $i < $count; ++$i) {
                $places[] = SuspiciousForms::placeOf($block['page'], $block['text']);
            }
        }

        return $places;
    }
}
