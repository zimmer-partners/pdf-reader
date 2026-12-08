<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Poppler\ProcessRunner;

/**
 * Structures the recorded corpus with one git state: unpacks its source, runs the worker in a subprocess with the classes
 * of that source, then counts the result and writes `summary.tsv` and `meta.json` next to the text files.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class CorpusRun
{
    private const WORKER_TIMEOUT_SECONDS = 900;
    private const WORKER_MEMORY_LIMIT = '1G';

    public function __construct(
        private readonly CorpusStore $store,
        private readonly SourceTree $sources,
        private readonly ProcessRunner $runner,
        private readonly string $workerScript,
    ) {}

    /**
     * @param string $columns the column reading the worker structures with, "splitter" or "measured"; the name of the
     *                        snapshot of "measured" ends with "-measured"
     *
     * @param string $pages   the page number reading the worker structures with, "pattern" or "numbering-scheme"; the name of the
     *                        snapshot of "numbering-scheme" ends with "-numbering-scheme". "pattern" is the reading of
     *                        release 1.0.0 and the one that a git state without page number reading runs with anyway.
     *
     * @return string the name of the snapshot, "<state>-<short commit>" ("HEAD-80bd9b4")
     */
    public function snapshot(string $ref, string $columns = 'splitter', string $pages = 'pattern'): string
    {
        if (!in_array($columns, ['splitter', 'measured'], true)) {
            throw new \InvalidArgumentException(sprintf('The column reading is splitter or measured, not "%s"', $columns));
        }

        if (!in_array($pages, ['pattern', 'numbering-scheme'], true)) {
            throw new \InvalidArgumentException(sprintf('The page number reading is pattern or numbering-scheme, not "%s"', $pages));
        }

        $ids = $this->store->recordedIds();

        if ($ids === []) {
            throw new \RuntimeException('There are no recorded documents; run "fetch" first.');
        }

        $commit = $this->sources->resolve($ref);
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $ref), '-') . '-' . $commit . ($columns === 'measured' ? '-measured' : '') . ($pages === 'numbering-scheme' ? '-numbering-scheme' : '');
        $directory = $this->store->snapshotDirectory($name);
        $this->store->makeDirectory($directory);

        foreach ([...(glob($directory . '/*.txt') ?: []), ...(glob($directory . '/*.tables.json') ?: []), ...(glob($directory . '/*.columns.json') ?: []), ...(glob($directory . '/*.pages.json') ?: []), $directory . '/summary.tsv', $directory . '/meta.json'] as $old) {
            @unlink($old);
        }

        $source = $this->sources->unpack($commit);

        try {
            $this->runner->run(
                [PHP_BINARY, '-d', 'memory_limit=' . self::WORKER_MEMORY_LIMIT, '-d', 'display_errors=stderr', '-f', $this->workerScript, '--', $source, $this->store->root, $directory, ...$this->readingArguments($columns, $pages)],
                '',
                self::WORKER_TIMEOUT_SECONDS,
                1_000_000,
            );
        } finally {
            $this->sources->remove($source);
        }

        $written = array_map(static fn(string $file): string => basename($file, '.txt'), glob($directory . '/*.txt') ?: []);
        $missing = array_values(array_diff($ids, $written));

        if ($missing !== []) {
            throw new \RuntimeException(sprintf('The worker did not write %s (%d of %d documents written).', $missing[0], count($written), count($ids)));
        }

        SnapshotSummary::fromSnapshotDirectory($directory)
            ->withMeta(['label' => $ref . '@' . $commit, 'commit' => $commit, 'poppler' => $this->popplerVersion(), 'columns' => $columns, 'pages' => $pages, 'date' => date('c')])
            ->save($directory);

        return $name;
    }

    /**
     * The optional arguments of the worker: only the readings that differ from the default are passed, so that a worker
     * of an older git state is not given what it does not know. The page number reading is the argument after the
     * column reading, which then has to be given too.
     *
     * @return list<string>
     */
    private function readingArguments(string $columns, string $pages): array
    {
        if ($pages === 'numbering-scheme') {
            return [$columns, $pages];
        }

        return $columns === 'measured' ? [$columns] : [];
    }

    /**
     * The version the recordings were made with (all of them by one installation).
     */
    private function popplerVersion(): string
    {
        $ids = $this->store->recordedIds();
        $meta = $ids === [] ? null : json_decode((string) @file_get_contents($this->store->metaPath($ids[0])), true);

        return is_array($meta) && is_string($meta['poppler'] ?? null) ? $meta['poppler'] : 'unknown';
    }
}
