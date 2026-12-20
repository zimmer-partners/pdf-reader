<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * At least MIN_LETTERS single letters in a row, separated by spaces, of which at least MIN_DIFFERENT_LETTERS are
 * different letters (case-folded): letter-spaced text that the reading did not join into its word ("b e s c h l i e s s
 * t", "T A G E S O R D N U N G"). Formulae and enumerations are runs of single letters too, but short or of few letters
 * ("x R x W", "n n n n n X k X k", "lettere b e c è", "i i i i i"), so they do not count. One place per run; hints are
 * skipped.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SpacedLetters implements SuspiciousForm
{
    /** The fewest single letters of a run. */
    public const MIN_LETTERS = 5;

    /** The fewest different letters of a run, case-folded. */
    public const MIN_DIFFERENT_LETTERS = 4;

    /**
     * Two or more single letters separated by one space, none glued to a letter or digit (MIN_LETTERS is checked on the
     * run); the repetition is possessive, so a run of any length is matched without the engine keeping a way back for
     * every letter.
     */
    private const SPACED_LETTERS_PATTERN = '/(?<![\p{L}\p{N}])\p{L}(?: \p{L}(?![\p{L}\p{N}]))++/u';

    private const LETTER_PATTERN = '/\p{L}/u';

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

            foreach (SuspiciousForms::findMatches(self::SPACED_LETTERS_PATTERN, $block['text']) as $run) {
                if ($this->isASpacedWord($run)) {
                    $places[] = SuspiciousForms::placeOf($block['page'], $block['text']);
                }
            }
        }

        return $places;
    }

    private function isASpacedWord(string $run): bool
    {
        $letters = SuspiciousForms::findMatches(self::LETTER_PATTERN, mb_strtolower($run));

        return count($letters) >= self::MIN_LETTERS && count(array_unique($letters)) >= self::MIN_DIFFERENT_LETTERS;
    }
}
