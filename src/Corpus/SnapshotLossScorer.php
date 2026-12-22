<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.words.json` files of a snapshot and scores the reference pages of losses against them. A page is
 * right when the words lost on it as rotated text or text of a graphic are exactly the words that rightly stay out, and
 * it loses no more words without a reason than the reference allows: so a page whose words merely vanish is not right.
 *
 * A page whose document has no readable words file, no numbers, or no loss per page (a state without the list of
 * removed text, a snapshot from before the words file named it) is not measured, never wrong.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotLossScorer
{
    /** The reasons of the list of removed text that count as words out (`RemovalReason`). */
    public const array REASONS = ['rotated', 'text-of-a-graphic'];

    /**
     * @param list<LossReference> $references
     *
     * @return list<LossScore> one score per reference page, in the order of the references
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            if (!array_key_exists($reference->documentId, $documents)) {
                $documents[$reference->documentId] = $this->readWords($snapshotDirectory, $reference->documentId);
            }

            $scores[] = $this->score($reference, $documents[$reference->documentId]);
        }

        return $scores;
    }

    private function readWords(string $snapshotDirectory, string $id): ?WordScore
    {
        $json = @file_get_contents($snapshotDirectory . '/' . $id . SnapshotWordScorer::WORDS_SUFFIX);

        return $json === false ? null : WordScore::fromJson($id, $json);
    }

    private function score(LossReference $reference, ?WordScore $words): LossScore
    {
        if ($words === null || !$words->hasNumbers() || $words->lossWithReasonByPage === null) {
            return LossScore::notMeasured($reference);
        }

        $byReason = $words->lossWithReasonByPage[$reference->pdfPage] ?? [];
        $wordsOut = array_sum(array_map(static fn(string $reason): int => $byReason[$reason] ?? 0, self::REASONS));
        $wordsLost = $words->lostCountByPage[$reference->pdfPage] ?? 0;
        $isRight = $wordsOut === $reference->wordsOut && $wordsLost <= $reference->wordsLost;

        return LossScore::measured($reference, $wordsOut, $wordsLost, $isRight);
    }
}
