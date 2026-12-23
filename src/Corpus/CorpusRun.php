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
    private const CLASS_NAME_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D';
    private const BOOTSTRAP_PATH_PATTERN = '#^(?!/)(?!-)(?!.*(^|/)\\.\\.(/|$))[A-Za-z0-9._/-]+$#D';

    public function __construct(
        private readonly CorpusStore $store,
        private readonly SourceTree $sources,
        private readonly ProcessRunner $runner,
        private readonly string $workerScript,
        private readonly ?string $profileClass = null,
        private readonly ?string $bootstrapFile = null,
    ) {
        if ($profileClass !== null && preg_match(self::CLASS_NAME_PATTERN, $profileClass) !== 1) {
            throw new \InvalidArgumentException(sprintf('--profile "%s" is no class name', $profileClass));
        }

        if ($bootstrapFile !== null && preg_match(self::BOOTSTRAP_PATH_PATTERN, $bootstrapFile) !== 1) {
            throw new \InvalidArgumentException(sprintf('--bootstrap "%s" must be a path inside the repository (relative, no "..")', $bootstrapFile));
        }
    }

    /**
     * @param (\Closure(string): void)|null $showMessages gets what the worker printed, only when it printed something;
     *                                                    also when the worker left out a document
     *
     * @return string the name of the snapshot, "<state>-<short commit>" ("HEAD-80bd9b4")
     */
    public function snapshot(string $ref, ?\Closure $showMessages = null): string
    {
        $ids = $this->store->recordedIds();

        if ($ids === []) {
            throw new \RuntimeException('There are no recorded documents; run "fetch" first.');
        }

        $commit = $this->sources->resolve($ref);
        $name = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $ref), '-') . '-' . $commit . $this->profileSuffix();
        $directory = $this->store->snapshotDirectory($name);
        $this->store->makeDirectory($directory);

        foreach ([...(glob($directory . '/*.txt') ?: []), ...(glob($directory . '/*.tables.json') ?: []), ...(glob($directory . '/*.columns.json') ?: []), ...(glob($directory . '/*.pages.json') ?: []), ...(glob($directory . '/*.frames.json') ?: []), ...(glob($directory . '/*.words.json') ?: []), $directory . '/summary.tsv', $directory . '/meta.json'] as $old) {
            @unlink($old);
        }

        $source = $this->sources->unpack($commit, $this->bootstrapFile === null ? [] : [$this->bootstrapFile]);

        try {
            $messages = $this->runner->run(
                [PHP_BINARY, '-d', 'memory_limit=' . self::WORKER_MEMORY_LIMIT, '-d', 'display_errors=stderr', '-f', $this->workerScript, '--', $source, $this->store->root, $directory, ...$this->profileArguments()],
                '',
                self::WORKER_TIMEOUT_SECONDS,
                1_000_000,
            );
        } finally {
            $this->sources->remove($source);
        }

        if ($showMessages !== null && trim($messages) !== '') {
            $showMessages($messages);
        }

        $written = array_map(static fn(string $file): string => basename($file, '.txt'), glob($directory . '/*.txt') ?: []);
        $missing = array_values(array_diff($ids, $written));

        if ($missing !== []) {
            throw new \RuntimeException(sprintf('The worker did not write %s (%d of %d documents written).', $missing[0], count($written), count($ids)));
        }

        SnapshotSummary::fromSnapshotDirectory($directory)
            ->withMeta([
                'label' => $ref . '@' . $commit,
                'commit' => $commit,
                'poppler' => $this->popplerVersion(),
                'date' => date('c'),
                ...($this->profileClass === null ? [] : ['profile' => ltrim($this->profileClass, '\\')]),
            ])
            ->save($directory);

        return $name;
    }

    /**
     * The options of the worker that name the profile of the project (none for the standard profile).
     *
     * @return list<string>
     */
    private function profileArguments(): array
    {
        return [
            ...($this->profileClass === null ? [] : ['--profile', $this->profileClass]),
            ...($this->bootstrapFile === null ? [] : ['--bootstrap', $this->bootstrapFile]),
        ];
    }

    /**
     * Snapshots of one git state made with different profiles or bootstraps do not overwrite each other (the same class
     * can behave differently with another bootstrap).
     */
    private function profileSuffix(): string
    {
        $profilePart = $this->profileClass === null ? '' : '-profile-' . self::fileNamePartOf(ltrim($this->profileClass, '\\'));
        $bootstrapPart = $this->bootstrapFile === null ? '' : '-bootstrap-' . self::fileNamePartOf(preg_replace('/\.php$/', '', $this->bootstrapFile) ?? $this->bootstrapFile);

        return $profilePart . $bootstrapPart;
    }

    private static function fileNamePartOf(string $text): string
    {
        return trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $text), '-');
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
