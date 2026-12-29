<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Structures the recorded corpus with git states: unpacks the source of a state, runs the worker in a subprocess with the
 * classes of that source, then counts the result and writes `summary.tsv` and `meta.json` next to the text files.
 *
 * With one process the states follow one another, and one worker structures the whole store. With several processes the
 * documents of all states share one queue, and every worker gets a store that holds a single document.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 *
 * @phpstan-type PlannedSnapshot array{name: string, commit: string, refs: non-empty-list<string>}
 */
final class CorpusRun
{
    private const STATE_TIMEOUT_SECONDS = 900;
    private const DOCUMENT_TIMEOUT_SECONDS = 120;
    private const MAX_OUTPUT_BYTES = 1_000_000;
    private const WORKER_MEMORY_LIMIT = '1G';
    private const DOCUMENT_FILE_ENDINGS = ['.txt', '.tables.json', '.columns.json', '.pages.json', '.frames.json', '.words.json', '.grids.json'];
    private const CLASS_NAME_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D';
    private const BOOTSTRAP_PATH_PATTERN = '#^(?!/)(?!-)(?!.*(^|/)\\.\\.(/|$))[A-Za-z0-9._/-]+$#D';

    private readonly WorkerPool $workers;

    /**
     * @throws \InvalidArgumentException for a profile, a bootstrap file or a number of processes that cannot be used
     */
    public function __construct(
        private readonly CorpusStore $store,
        private readonly SourceTree $sources,
        private readonly string $workerScript,
        private readonly ?string $profileClass = null,
        private readonly ?string $bootstrapFile = null,
        private readonly int $maxProcesses = 1,
    ) {
        if ($profileClass !== null && preg_match(self::CLASS_NAME_PATTERN, $profileClass) !== 1) {
            throw new \InvalidArgumentException(sprintf('--profile "%s" is no class name', $profileClass));
        }

        if ($bootstrapFile !== null && preg_match(self::BOOTSTRAP_PATH_PATTERN, $bootstrapFile) !== 1) {
            throw new \InvalidArgumentException(sprintf('--bootstrap "%s" must be a path inside the repository (relative, no "..")', $bootstrapFile));
        }

        $this->workers = new WorkerPool($maxProcesses);
    }

    /**
     * @param (\Closure(string): void)|null $showMessages gets what the worker printed, only when it printed something;
     *                                                    also when the worker left out a document
     *
     * @return string the name of the snapshot, "<state>-<short commit>" ("HEAD-80bd9b4")
     *
     * @throws \InvalidArgumentException when there is no such state
     * @throws \RuntimeException when nothing is recorded, a worker fails or a document was not written
     */
    public function snapshot(string $ref, ?\Closure $showMessages = null): string
    {
        $showMessagesOfState = $showMessages === null ? null : static fn(string $ref, string $messages) => $showMessages($messages);

        return $this->snapshots([$ref], $showMessagesOfState)[0];
    }

    /**
     * All states are looked up before the first worker starts. States that give the same snapshot make it once.
     *
     * @param list<string> $refs
     * @param (\Closure(string $ref, string $messages): void)|null $showMessages called for every state whose worker
     *                                                                            printed something, in the order of the
     *                                                                            states; also when a document is missing
     *
     * @return list<string> the names of the snapshots, one per ref
     *
     * @throws \InvalidArgumentException when there is no such state
     * @throws \RuntimeException when nothing is recorded, a worker fails or a document was not written
     */
    public function snapshots(array $refs, ?\Closure $showMessages = null): array
    {
        $ids = $this->store->recordedIds();

        if ($ids === []) {
            throw new \RuntimeException('There are no recorded documents; run "fetch" first.');
        }

        $names = [];
        $planned = [];

        foreach ($refs as $ref) {
            $commit = $this->sources->resolve($ref);
            $name = self::fileNamePartOf($ref) . '-' . $commit . $this->profileSuffix();
            $names[] = $name;
            $earlierRefs = $planned[$name]['refs'] ?? [];
            $planned[$name] = ['name' => $name, 'commit' => $commit, 'refs' => [...$earlierRefs, $ref]];
        }

        $groups = $this->maxProcesses === 1 ? array_chunk($planned, 1) : [array_values($planned)];

        foreach ($groups as $group) {
            $this->makeSnapshotsTogether($group, $ids, $showMessages);
        }

        return $names;
    }

    /**
     * @param list<PlannedSnapshot> $group
     * @param non-empty-list<string> $ids
     * @param (\Closure(string, string): void)|null $showMessages
     *
     * @throws \RuntimeException
     */
    private function makeSnapshotsTogether(array $group, array $ids, ?\Closure $showMessages): void
    {
        foreach ($group as $snapshot) {
            $this->emptySnapshotDirectory($snapshot['name']);
        }

        $messagesOfSnapshots = $this->structureWithUnpackedSources($group, $ids);

        // All messages first: a document missing in one state must not hide what the workers of the next one said.
        foreach ($group as $index => $snapshot) {
            $this->showMessagesPerRef($snapshot['refs'], $messagesOfSnapshots[$index], $showMessages);
        }

        foreach ($group as $snapshot) {
            $this->assertEveryDocumentIsWritten($snapshot['name'], $ids);
            $this->saveSummary($snapshot);
        }
    }

    /**
     * @param non-empty-list<string> $refs
     * @param (\Closure(string, string): void)|null $showMessages
     */
    private function showMessagesPerRef(array $refs, string $messages, ?\Closure $showMessages): void
    {
        if ($showMessages === null || trim($messages) === '') {
            return;
        }

        foreach ($refs as $ref) {
            $showMessages($ref, $messages);
        }
    }

    private function emptySnapshotDirectory(string $name): void
    {
        $directory = $this->store->snapshotDirectory($name);
        $this->store->makeDirectory($directory);
        $oldFiles = [$directory . '/summary.tsv', $directory . '/meta.json'];

        foreach (self::DOCUMENT_FILE_ENDINGS as $ending) {
            array_push($oldFiles, ...(glob($directory . '/*' . $ending) ?: []));
        }

        foreach ($oldFiles as $oldFile) {
            // The first run of a snapshot has none of them.
            @unlink($oldFile);
        }
    }

    /**
     * @param list<PlannedSnapshot> $group
     * @param non-empty-list<string> $ids
     *
     * @return list<string> what the workers printed, per snapshot
     *
     * @throws \RuntimeException
     */
    private function structureWithUnpackedSources(array $group, array $ids): array
    {
        $sourceDirectories = [];
        $links = new DocumentLinks($this->store);

        try {
            foreach ($group as $snapshot) {
                $sourceDirectories[] = $this->sources->unpack($snapshot['commit'], $this->bootstrapFile === null ? [] : [$this->bootstrapFile]);
            }

            return $this->maxProcesses === 1
                ? $this->structureWholeStore($group, $sourceDirectories)
                : $this->structureSingleDocuments($group, $sourceDirectories, $ids, $links);
        } finally {
            try {
                foreach ($sourceDirectories as $sourceDirectory) {
                    $this->sources->remove($sourceDirectory);
                }
            } finally {
                $links->remove();
            }
        }
    }

    /**
     * @param list<PlannedSnapshot> $group
     * @param list<string> $sourceDirectories one per snapshot
     *
     * @return list<string> what the worker of each snapshot printed
     *
     * @throws \RuntimeException
     */
    private function structureWholeStore(array $group, array $sourceDirectories): array
    {
        $calls = [];

        foreach ($group as $index => $snapshot) {
            $command = $this->workerCommand($sourceDirectories[$index], $this->store->root, $snapshot['name']);
            $calls[] = new WorkerCall($snapshot['refs'][0], $command, self::STATE_TIMEOUT_SECONDS, self::MAX_OUTPUT_BYTES);
        }

        return $this->workers->run($calls);
    }

    /**
     * @param list<PlannedSnapshot> $group
     * @param list<string> $sourceDirectories one per snapshot
     * @param non-empty-list<string> $ids
     *
     * @return list<string> what the workers of each snapshot printed, in the order of the ids
     *
     * @throws \RuntimeException
     */
    private function structureSingleDocuments(array $group, array $sourceDirectories, array $ids, DocumentLinks $links): array
    {
        $calls = [];
        $layoutSizes = [];

        foreach ($group as $index => $snapshot) {
            foreach ($ids as $id) {
                $command = $this->workerCommand($sourceDirectories[$index], $links->rootFor($id), $snapshot['name']);
                $calls[] = new WorkerCall($snapshot['refs'][0] . ': ' . $id, $command, self::DOCUMENT_TIMEOUT_SECONDS, self::MAX_OUTPUT_BYTES);
                $layoutSizes[] = (int) filesize($this->store->layoutPath($id));
            }
        }

        $messages = array_map(self::withLineBreakAtTheEnd(...), $this->runLargestFirst($calls, $layoutSizes));

        return array_map(implode(...), array_chunk($messages, count($ids)));
    }

    /**
     * A long document that starts last would keep one process busy while the others have nothing left to do.
     *
     * @param list<WorkerCall> $calls
     * @param list<int> $sizes one per call; calls of the same size keep their order
     *
     * @return list<string> the output of each call, in the order of the calls
     *
     * @throws \RuntimeException
     */
    private function runLargestFirst(array $calls, array $sizes): array
    {
        arsort($sizes);
        $queue = array_keys($sizes);
        $outputs = array_combine($queue, $this->workers->run(array_map(static fn(int $position): WorkerCall => $calls[$position], $queue)));
        ksort($outputs);

        return array_values($outputs);
    }

    /**
     * The message of the next document has to start on a line of its own.
     */
    private static function withLineBreakAtTheEnd(string $messages): string
    {
        return $messages === '' || str_ends_with($messages, "\n") ? $messages : $messages . "\n";
    }

    /**
     * @return list<string>
     */
    private function workerCommand(string $sourceDirectory, string $storeRoot, string $snapshotName): array
    {
        return [
            PHP_BINARY,
            '-d', 'memory_limit=' . self::WORKER_MEMORY_LIMIT,
            '-d', 'display_errors=stderr',
            '-f', $this->workerScript,
            '--',
            $sourceDirectory, $storeRoot, $this->store->snapshotDirectory($snapshotName),
            ...$this->profileArguments(),
        ];
    }

    /**
     * @param non-empty-list<string> $ids
     *
     * @throws \RuntimeException
     */
    private function assertEveryDocumentIsWritten(string $snapshotName, array $ids): void
    {
        $textFiles = glob($this->store->snapshotDirectory($snapshotName) . '/*.txt') ?: [];
        $written = array_map(static fn(string $file): string => basename($file, '.txt'), $textFiles);
        $missing = array_values(array_diff($ids, $written));

        if ($missing !== []) {
            throw new \RuntimeException(sprintf('The worker did not write %s (%d of %d documents written).', $missing[0], count($written), count($ids)));
        }
    }

    /**
     * @param PlannedSnapshot $snapshot
     */
    private function saveSummary(array $snapshot): void
    {
        $directory = $this->store->snapshotDirectory($snapshot['name']);

        SnapshotSummary::fromSnapshotDirectory($directory)
            ->withMeta([
                'label' => $snapshot['refs'][0] . '@' . $snapshot['commit'],
                'commit' => $snapshot['commit'],
                'poppler' => $this->popplerVersion(),
                'date' => date('c'),
                ...($this->profileClass === null ? [] : ['profile' => ltrim($this->profileClass, '\\')]),
            ])
            ->save($directory);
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
