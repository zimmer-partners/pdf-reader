<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The guardrail of the word measure: a document whose lost words rise against the base is a violation of the kind
 * `words` (words removed on purpose do not count; split and surplus words and the suspicious forms raise nothing). When
 * both sides list the text they remove, the measure is the sum of the lost words and the words lost with a reason, so a
 * change that drops more text with a known reason is a violation too; when one side does not list, only the lost words
 * count (the list moves words out of `lost` by itself).
 *
 * Only documents whose numbers mean the same on both sides are compared: the same reading path, the stages traced on
 * both sides (without the trace nothing is known to be removed on purpose, so the page numbers count as lost), numbers
 * on both sides (no document without text, no failed measure). A changed reading path is named as such, every other
 * document that is not compared with its reason.
 *
 * A measure that the head loses would switch the guardrail off silently: a document with numbers in the base whose
 * measure failed in the head, or that has no readable words file there, is a violation too. A document measured on
 * neither side, or only in the head, gives nothing.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordGuardrail
{
    public const KIND = 'words';

    public const REASON_MEASURE_FAILED = 'measure failed';
    public const REASON_PATH_CHANGED = 'path changed';
    public const REASON_NO_TEXT = 'no text';
    public const REASON_STAGES_NOT_TRACED = 'stages not traced';

    /**
     * @param array<array-key, WordScore> $baseScores
     * @param array<array-key, WordScore> $headScores
     * @param list<string>                $notMeasuredInTheHead documents of the head snapshot without a readable words file
     *
     * @return list<Violation>
     */
    public static function violations(array $baseScores, array $headScores, array $notMeasuredInTheHead = []): array
    {
        $violations = [];

        foreach (self::pairsMeasuredInBoth($baseScores, $headScores) as [$base, $head]) {
            if ($base->hasNumbers() && $head->path === WordsJsonFormatter::PATH_FAILED) {
                $violations[] = new Violation(self::KIND, $head->id, 'the word measure failed: ' . ($head->error ?? ''));
            } elseif (self::reasonWhyNotComparable($base, $head) === null) {
                $violations = [...$violations, ...self::violationsOfARise($base, $head)];
            }
        }

        foreach ($baseScores as $base) {
            if ($base->hasNumbers() && in_array($base->id, $notMeasuredInTheHead, true)) {
                $violations[] = new Violation(self::KIND, $base->id, 'no word measure in the head snapshot');
            }
        }

        return $violations;
    }

    /**
     * @return list<Violation> the violation when the lost words (and, both sides listed, the words lost with a reason) rise
     */
    private static function violationsOfARise(WordScore $base, WordScore $head): array
    {
        $areBothListed = $base->listed && $head->listed;
        $label = $areBothListed ? 'lost words and words lost with a reason' : 'lost words';
        $baseCount = $base->lost + ($areBothListed ? $base->lossWithReasonTotal() : 0);
        $headCount = $head->lost + ($areBothListed ? $head->lossWithReasonTotal() : 0);

        if ($headCount <= $baseCount) {
            return [];
        }

        return [new Violation(self::KIND, $head->id, sprintf('%s %d -> %d (worst step: %s)', $label, $baseCount, $headCount, $head->worstStep() ?? 'none'))];
    }

    /**
     * Why the numbers of a document cannot be compared between two snapshots, null when they can.
     *
     * @return self::REASON_*|null
     */
    public static function reasonWhyNotComparable(WordScore $base, WordScore $head): ?string
    {
        return match (true) {
            $base->path === WordsJsonFormatter::PATH_FAILED, $head->path === WordsJsonFormatter::PATH_FAILED => self::REASON_MEASURE_FAILED,
            $base->path !== $head->path => self::REASON_PATH_CHANGED,
            !$head->hasNumbers() => self::REASON_NO_TEXT,
            !$base->stagesTraced, !$head->stagesTraced => self::REASON_STAGES_NOT_TRACED,
            default => null,
        };
    }

    /**
     * @param array<array-key, WordScore> $baseScores
     * @param array<array-key, WordScore> $headScores
     *
     * @return list<string> "id (reason)" for every document measured in both that is not compared, but for a changed
     *                      reading path (see pathChanges)
     */
    public static function notCompared(array $baseScores, array $headScores): array
    {
        $names = [];

        foreach (self::pairsMeasuredInBoth($baseScores, $headScores) as [$base, $head]) {
            $reason = self::reasonWhyNotComparable($base, $head);

            if ($reason !== null && $reason !== self::REASON_PATH_CHANGED) {
                $names[] = sprintf('%s (%s)', $head->id, $reason);
            }
        }

        return $names;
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
            if (self::reasonWhyNotComparable($base, $head) === self::REASON_PATH_CHANGED) {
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
