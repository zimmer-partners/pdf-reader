<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The guardrail of the word measure: a document whose lost words rise against the base is a violation of the kind
 * `words` (words removed on purpose do not count; split and surplus words and the suspicious forms raise nothing). A
 * document measured in one snapshot only is no violation: the report names the documents not measured. A changed
 * reading path is no violation, but it is named.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordGuardrail
{
    public const KIND = 'words';

    /**
     * @param array<array-key, WordScore> $baseScores
     * @param array<array-key, WordScore> $headScores
     *
     * @return list<Violation>
     */
    public static function violations(array $baseScores, array $headScores): array
    {
        $violations = [];

        foreach (self::pairsMeasuredInBoth($baseScores, $headScores) as [$base, $head]) {
            if ($head->lost > $base->lost) {
                $violations[] = new Violation(self::KIND, $head->id, sprintf('lost words %d -> %d (worst step: %s)', $base->lost, $head->lost, $head->worstStep() ?? 'none'));
            }
        }

        return $violations;
    }

    /**
     * @param array<array-key, WordScore> $baseScores
     * @param array<array-key, WordScore> $headScores
     *
     * @return list<string> "id: layout -> plain" for every document whose reading path changed
     */
    public static function pathChanges(array $baseScores, array $headScores): array
    {
        $changes = [];

        foreach (self::pairsMeasuredInBoth($baseScores, $headScores) as [$base, $head]) {
            if ($head->path !== $base->path) {
                $changes[] = sprintf('%s: %s -> %s', $head->id, $base->path, $head->path);
            }
        }

        return $changes;
    }

    /**
     * @param array<array-key, WordScore> $baseScores
     * @param array<array-key, WordScore> $headScores
     *
     * @return list<array{WordScore, WordScore}> base and head of every document measured in both, in the order of the head
     */
    private static function pairsMeasuredInBoth(array $baseScores, array $headScores): array
    {
        $baseById = [];

        foreach ($baseScores as $score) {
            $baseById[$score->id] = $score;
        }

        $pairs = [];

        foreach ($headScores as $head) {
            if (isset($baseById[$head->id])) {
                $pairs[] = [$baseById[$head->id], $head];
            }
        }

        return $pairs;
    }
}
