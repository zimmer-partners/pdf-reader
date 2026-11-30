<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The text output of a comparison: a few lines, one per changed document. The details of a document are `corpus show`.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotReport
{
    private const KIND_LABELS = [
        'headings' => 'headings',
        'paragraphs' => 'paragraphs',
        'lists' => 'list items',
        'tables' => 'tables',
        'figures' => 'figure hints',
        'graphics' => 'graphic hints',
        'footnotes' => 'footnotes',
        'quoted' => 'quoted',
        'contents' => 'tables of contents',
        'characters' => 'text',
    ];

    public function render(SnapshotSummary $base, SnapshotSummary $head, ComparisonResult $result, int $maxChangeLines = 60): string
    {
        $basePoppler = $base->meta['poppler'] ?? 'unknown';
        $headPoppler = $head->meta['poppler'] ?? 'unknown';
        $lines = [sprintf(
            'corpus: %d documents, base %s (poppler %s), head %s (poppler %s)',
            count($head->documents),
            $base->meta['label'] ?? 'unknown',
            $basePoppler,
            $head->meta['label'] ?? 'unknown',
            $headPoppler,
        )];

        if ($basePoppler !== $headPoppler) {
            $lines[] = sprintf('note: the snapshots were made with different poppler versions (%s and %s)', $basePoppler, $headPoppler);
        }

        $lines[] = sprintf('unchanged: %d documents', $result->unchanged);
        $lines[] = sprintf('changed: %d', count($result->changes));

        foreach (array_slice($result->changes, 0, $maxChangeLines) as $change) {
            $lines[] = '  ' . $change->id . '  ' . $this->describe($change);
        }

        if (count($result->changes) > $maxChangeLines) {
            $lines[] = sprintf('  ... and %d more', count($result->changes) - $maxChangeLines);
        }

        if ($result->onlyInHead !== []) {
            $lines[] = sprintf('only in the head: %d documents', count($result->onlyInHead));
        }

        if ($result->violations === []) {
            $lines[] = 'guardrails: ok' . ($result->accepted > 0 ? sprintf(' (%d accepted)', $result->accepted) : '');
        } else {
            $lines[] = sprintf('guardrails: %d violations', count($result->violations)) . ($result->accepted > 0 ? sprintf(' (%d accepted)', $result->accepted) : '');

            foreach ($result->violations as $violation) {
                $lines[] = sprintf('  %s %s: %s', $violation->kind, $violation->id, $violation->detail);
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function describe(DocumentChange $change): string
    {
        $parts = [];

        foreach ($change->deltas as $kind => $delta) {
            $parts[] = sprintf('%s %+d', self::KIND_LABELS[$kind] ?? $kind, $delta);
        }

        return $parts === [] ? 'structuring works again' : implode('  ', $parts);
    }
}
