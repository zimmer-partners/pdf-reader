<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The five suspicious forms the word measure counts, the plain records of a document's blocks they work on, and the
 * pattern helpers of the forms: a match that fails (a limit of the pattern engine) is an error, never a count of zero.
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
    private const MARK_OF_A_CUT = ' ...';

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

    /**
     * @return array{page: int, text: string} a place of a form, its text cut to MAX_CHARACTERS_OF_A_PLACE characters and
     *                                        marked with " ..." where it was cut
     */
    public static function placeOf(int $page, string $text): array
    {
        $isCut = mb_strlen($text) > self::MAX_CHARACTERS_OF_A_PLACE;

        return ['page' => $page, 'text' => $isCut ? mb_substr($text, 0, self::MAX_CHARACTERS_OF_A_PLACE) . self::MARK_OF_A_CUT : $text];
    }

    /**
     * The texts of all matches of a pattern.
     *
     * @return list<string>
     *
     * @throws \RuntimeException when the match fails (a limit of the pattern engine): a count of zero would hide it
     */
    public static function findMatches(string $pattern, string $text): array
    {
        if (preg_match_all($pattern, $text, $matches) === false) {
            throw self::failedMatch();
        }

        return $matches[0];
    }

    /**
     * @throws \RuntimeException when the replacement fails (a limit of the pattern engine)
     */
    public static function replaceMatches(string $pattern, string $replacement, string $text): string
    {
        return preg_replace($pattern, $replacement, $text) ?? throw self::failedMatch();
    }

    /**
     * @throws \RuntimeException when the match fails (a limit of the pattern engine)
     */
    public static function isMatching(string $pattern, string $text): bool
    {
        $result = preg_match($pattern, $text);

        if ($result === false) {
            throw self::failedMatch();
        }

        return $result === 1;
    }

    private static function failedMatch(): \RuntimeException
    {
        return new \RuntimeException('A suspicious form could not be looked for: ' . preg_last_error_msg());
    }

    public static function isAHint(string $kind): bool
    {
        return in_array($kind, self::KINDS_OF_HINTS, true);
    }
}
