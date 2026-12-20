<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A free-standing accent glued to a letter ("f¨ur"): the PDF draws the accent as a glyph of its own and the text keeps
 * it apart from its letter. One place per accent; hints have no text of the PDF and are skipped.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LooseAccents implements SuspiciousForm
{
    /** A spacing accent before a letter, or between two letters (the grave and the caret only before one: "`a", "^e"). */
    private const LOOSE_ACCENT_PATTERN = '/[\x{00A8}\x{00B4}\x{0060}\x{005E}\x{02C6}\x{02DC}\x{00B8}]\p{L}|\p{L}[\x{00A8}\x{00B4}\x{02C6}\x{02DC}\x{00B8}]\p{L}/u';

    public function name(): string
    {
        return 'loose-accents';
    }

    public function placesIn(array $blocks): array
    {
        $places = [];

        foreach ($blocks as $block) {
            if (SuspiciousForms::isAHint($block['kind'])) {
                continue;
            }

            $count = (int) preg_match_all(self::LOOSE_ACCENT_PATTERN, $block['text']);

            for ($i = 0; $i < $count; ++$i) {
                $places[] = SuspiciousForms::placeOf($block['page'], $block['text']);
            }
        }

        return $places;
    }
}
