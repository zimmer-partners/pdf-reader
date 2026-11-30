<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The counts of every document of one snapshot, and what is known about the snapshot (label, poppler version, date).
 * A snapshot directory holds `<id>.txt` per document, `summary.tsv` and `meta.json`.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class SnapshotSummary
{
    /**
     * @param array<string, DocumentCounts> $documents by id
     * @param array<string, string>         $meta
     */
    public function __construct(
        public array $documents,
        public array $meta = [],
    ) {}

    public static function fromSnapshotDirectory(string $directory): self
    {
        $documents = [];

        foreach (glob($directory . '/*.txt') ?: [] as $file) {
            $id = basename($file, '.txt');

            if (CorpusStore::isDocumentId($id)) {
                $documents[$id] = DocumentCounts::fromLines(file($file, FILE_IGNORE_NEW_LINES) ?: []);
            }
        }

        uksort($documents, strnatcmp(...));

        return new self($documents);
    }

    /**
     * @param array<string, string> $meta
     */
    public function withMeta(array $meta): self
    {
        return new self($this->documents, $meta);
    }

    // The first column of summary.tsv is called `number`, as in the corpus tool of bs-docs where these snapshots come from:
    // snapshots of both tools stay readable by both and comparable.
    public function toTsv(): string
    {
        $lines = [implode("\t", ['number', 'failed', ...DocumentCounts::KINDS])];

        foreach ($this->documents as $id => $counts) {
            $lines[] = implode("\t", [$id, $counts->failed ? '1' : '0', ...array_map(static fn(string $kind): string => (string) $counts->count($kind), DocumentCounts::KINDS)]);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<string, string> $meta
     */
    public static function fromTsv(string $tsv, array $meta = []): self
    {
        $documents = [];
        $lines = preg_split('/\R/', trim($tsv)) ?: [];

        if (explode("\t", $lines[0]) !== ['number', 'failed', ...DocumentCounts::KINDS]) {
            throw new \InvalidArgumentException('summary.tsv has other columns: the snapshot was made by another version of the tool');
        }

        foreach (array_slice($lines, 1) as $line) {
            $fields = explode("\t", $line);
            $id = array_shift($fields);
            $failed = array_shift($fields) === '1';
            $documents[(string) $id] = new DocumentCounts($failed ? [] : array_combine(DocumentCounts::KINDS, array_map('intval', $fields)), $failed);
        }

        return new self($documents, $meta);
    }

    public static function load(string $directory): self
    {
        $meta = json_decode((string) @file_get_contents($directory . '/meta.json'), true);

        return self::fromTsv((string) file_get_contents($directory . '/summary.tsv'), is_array($meta) ? array_map('strval', $meta) : []);
    }

    public function save(string $directory): void
    {
        file_put_contents($directory . '/summary.tsv', $this->toTsv());
        file_put_contents($directory . '/meta.json', json_encode($this->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }
}
