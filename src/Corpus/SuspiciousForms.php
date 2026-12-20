<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The five suspicious forms the word measure counts, and the plain records of a document's blocks they work on.
 *
 * The worker of the corpus comparison loads this file against old git states: `recordsOf` reads the document
 * duck-typed through `StateWords`.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SuspiciousForms
{
    /** The length a place's text is cut to in the snapshot. */
    public const MAX_CHARACTERS_OF_A_PLACE = 80;

    private const KINDS_OF_HINTS = ['figure-hint', 'graphic-hint'];

    /** @return list<SuspiciousForm> */
    public static function all(): array
    {
        return [new SingleWordParagraphs(), new RepeatedPageLines(), new LooseAccents(), new SpacedLetters(), new HyphenEndedHeadings()];
    }

    /** @return list<array{page: int, kind: string, text: string}> the records of a document's blocks (StateWords::textOfBlock) */
    public static function recordsOf(object $document): array
    {
        $blocks = get_object_vars($document)['blocks'] ?? null;
        $records = [];

        foreach (is_array($blocks) ? $blocks : [] as $block) {
            if (is_object($block)) {
                $records[] = ['page' => StateWords::pageOfBlock($block), 'kind' => StateWords::kindOfBlock($block), 'text' => StateWords::textOfBlock($block)];
            }
        }

        return $records;
    }

    /** @return array{page: int, text: string} a place of a form, its text cut to MAX_CHARACTERS_OF_A_PLACE */
    public static function placeOf(int $page, string $text): array
    {
        return ['page' => $page, 'text' => mb_strimwidth($text, 0, self::MAX_CHARACTERS_OF_A_PLACE)];
    }

    public static function isAHint(string $kind): bool
    {
        return in_array($kind, self::KINDS_OF_HINTS, true);
    }
}
