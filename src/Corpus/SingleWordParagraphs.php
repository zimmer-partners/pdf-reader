<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordSplitter;

/**
 * Paragraphs of exactly one word: often a heading that was not recognised, a label torn off its table or a word that a
 * page break or a column cut off its sentence.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SingleWordParagraphs implements SuspiciousForm
{
    private const KIND_OF_A_PARAGRAPH = 'paragraph';

    public function name(): string
    {
        return 'single-word-paragraphs';
    }

    public function placesIn(array $blocks): array
    {
        $places = [];

        foreach ($blocks as $block) {
            if ($block['kind'] === self::KIND_OF_A_PARAGRAPH && count(WordSplitter::wordsOf($block['text'])) === 1) {
                $places[] = SuspiciousForms::placeOf($block['page'], $block['text']);
            }
        }

        return $places;
    }
}
