<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Compares two snapshots document by document and applies the guardrails: a change of the number of tables, of figure
 * or graphic hints, a loss of text above both limits, and a document that cannot be structured any more or has no
 * blocks left. Violations found elsewhere (the lost words of WordGuardrail) are passed in. A violation is accepted for one kind and one document at a time.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotComparison
{
    /** A document that loses more than this share of its text, and at least MIN_TEXT_LOSS_CHARACTERS, is a violation. */
    public const MAX_TEXT_LOSS_SHARE = 0.05;
    public const MIN_TEXT_LOSS_CHARACTERS = 200;

    /**
     * @param array<string, list<string>> $accepted          the ids of the documents per kind of violation
     * @param list<Violation>             $furtherViolations violations found outside the counts (the lost words), accepted
     *                                                       the same way
     */
    public function compare(SnapshotSummary $base, SnapshotSummary $head, array $accepted = [], array $furtherViolations = []): ComparisonResult
    {
        $ids = array_values(array_unique([...array_keys($base->documents), ...array_keys($head->documents)]));
        usort($ids, strnatcmp(...));

        $unchanged = 0;
        $changes = [];
        $violations = [];
        $onlyInHead = [];

        foreach ($ids as $id) {
            $before = $base->documents[$id] ?? null;
            $after = $head->documents[$id] ?? null;

            if ($before === null) {
                $onlyInHead[] = $id;
                continue;
            }

            $found = $after === null ? [new Violation('broken', $id, 'missing in the head snapshot')] : $this->violationsOf($id, $before, $after);

            if ($after !== null) {
                $deltas = $this->deltas($before, $after);

                if ($deltas === [] && $before->failed === $after->failed) {
                    ++$unchanged;
                } else {
                    $changes[] = new DocumentChange($id, $deltas);
                }
            }

            $violations = [...$violations, ...$found];
        }

        $violations = [...$violations, ...$furtherViolations];
        $notAccepted = array_values(array_filter($violations, static fn(Violation $violation): bool => !in_array($violation->id, $accepted[$violation->kind] ?? [], true)));
        $acceptedCount = count($violations) - count($notAccepted);

        return new ComparisonResult($unchanged, $changes, $notAccepted, $acceptedCount, $onlyInHead);
    }

    /**
     * @return array<string, int>
     */
    private function deltas(DocumentCounts $before, DocumentCounts $after): array
    {
        $deltas = [];

        foreach (DocumentCounts::DELTA_KINDS as $kind) {
            $delta = $after->count($kind) - $before->count($kind);

            if ($delta !== 0) {
                $deltas[$kind] = $delta;
            }
        }

        return $deltas;
    }

    /**
     * @return list<Violation>
     */
    private function violationsOf(string $id, DocumentCounts $before, DocumentCounts $after): array
    {
        if ($before->failed) {
            return [];
        }

        if ($after->failed) {
            return [new Violation('broken', $id, 'cannot be structured')];
        }

        if ($after->count('blocks') === 0 && $before->count('blocks') > 0) {
            return [new Violation('broken', $id, 'no blocks left')];
        }

        $violations = [];

        if ($before->count('tables') !== $after->count('tables')) {
            $violations[] = new Violation('tables', $id, sprintf('tables %d -> %d', $before->count('tables'), $after->count('tables')));
        }

        $hints = [];
        foreach (['figures' => 'figure hints', 'graphics' => 'graphic hints'] as $kind => $label) {
            if ($before->count($kind) !== $after->count($kind)) {
                $hints[] = sprintf('%s %d -> %d', $label, $before->count($kind), $after->count($kind));
            }
        }
        if ($hints !== []) {
            $violations[] = new Violation('hints', $id, implode(', ', $hints));
        }

        $lost = $before->count('characters') - $after->count('characters');
        if ($lost >= self::MIN_TEXT_LOSS_CHARACTERS && $lost > self::MAX_TEXT_LOSS_SHARE * $before->count('characters')) {
            $violations[] = new Violation('text', $id, sprintf('text %d -> %d characters (%.1f %%)', $before->count('characters'), $after->count('characters'), -100 * $lost / $before->count('characters')));
        }

        return $violations;
    }
}
