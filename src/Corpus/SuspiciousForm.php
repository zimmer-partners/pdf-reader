<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A form of text in a structured document that hints at a fault of the reading (a word cut into letters, a page header
 * left in the text, ...). The word measure counts the places of every form beside the lost words, because these
 * faults lose no word.
 *
 * The forms work on plain records of the blocks, so they do not depend on the git state that was structured.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
interface SuspiciousForm
{
    /** A short name in kebab case, the key in the snapshot ("single-word-paragraphs"). */
    public function name(): string;

    /**
     * @param list<array{page: int, kind: string, text: string}> $blocks the blocks of the document in their order
     *
     * @return list<array{page: int, text: string}> every place where the form occurs
     */
    public function placesIn(array $blocks): array;
}
