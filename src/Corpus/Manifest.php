<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The manifest of the corpus (`tests/Corpus/manifest.tsv`): the documents, one per line, tab separated: id, location of
 * the PDF (an address or a file path, loaded by a PdfSource), SHA-256 (the last may be empty). Lines that start with #
 * are comments and are not kept when the file is written again.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class Manifest
{
    private const MAX_LOCATION_LENGTH = 2000;
    private const SHA256_PATTERN = '/^[0-9a-f]{64}$/';
    private const HEADER = "# Documents of the corpus: id, location of the PDF (an address or a file path), SHA-256 of the PDF (empty: taken from the first download).\n"
        . "# Written by bin/corpus; comments are not kept.\n";

    /**
     * @param array<string, ManifestEntry> $entries by id
     */
    private function __construct(private array $entries) {}

    public static function empty(): self
    {
        return new self([]);
    }

    /**
     * @throws \InvalidArgumentException for a line that is not valid
     */
    public static function parse(string $text): self
    {
        $entries = [];

        // Only \n and \r\n end a line: a splitter that is unaware of UTF-8 would cut inside letters like Å (0xC3 0x85).
        foreach (preg_split('/\r?\n/', $text) ?: [] as $index => $line) {
            $line = rtrim($line, "\r");

            if (trim($line) === '' || ltrim($line)[0] === '#') {
                continue;
            }

            $columns = explode("\t", $line);

            if (count($columns) < 2 || count($columns) > 3) {
                throw new \InvalidArgumentException(sprintf('Manifest line %d needs 2 or 3 columns', $index + 1));
            }

            $entry = new ManifestEntry($columns[0], $columns[1], $columns[2] ?? '');
            self::validate($entry);

            if (isset($entries[$entry->id])) {
                throw new \InvalidArgumentException(sprintf('Manifest line %d: %s is listed twice', $index + 1, $entry->id));
            }

            $entries[$entry->id] = $entry;
        }

        return new self($entries);
    }

    public static function fromFile(string $path): self
    {
        return is_file($path) ? self::parse((string) file_get_contents($path)) : self::empty();
    }

    /**
     * @return array<string, ManifestEntry> by id, in natural order
     */
    public function entries(): array
    {
        $entries = $this->entries;
        uksort($entries, strnatcmp(...));

        return $entries;
    }

    public function find(string $id): ?ManifestEntry
    {
        return $this->entries[$id] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->entries[$id]);
    }

    /**
     * @throws \InvalidArgumentException when the entry is not valid
     */
    public function with(ManifestEntry $entry): self
    {
        self::validate($entry);

        return new self([$entry->id => $entry] + $this->entries);
    }

    public function writeTo(string $path): void
    {
        $lines = array_map(static fn(ManifestEntry $entry): string => $entry->id . "\t" . $entry->location . "\t" . $entry->sha256, $this->entries());
        $directory = dirname($path);

        if (!is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents($path, self::HEADER . implode("\n", $lines) . "\n");
    }

    private static function validate(ManifestEntry $entry): void
    {
        if (!CorpusStore::isDocumentId($entry->id)) {
            throw new \InvalidArgumentException(CorpusStore::describeInvalidId($entry->id));
        }

        if ($entry->location === '' || $entry->location !== trim($entry->location) || strlen($entry->location) > self::MAX_LOCATION_LENGTH || preg_match('/[\x00-\x1f\x7f]/', $entry->location) === 1) {
            throw new \InvalidArgumentException('The location of a document must have 1 to 2000 characters, no control character and no white space at its ends');
        }

        if ($entry->sha256 !== '' && preg_match(self::SHA256_PATTERN, $entry->sha256) !== 1) {
            throw new \InvalidArgumentException(sprintf('"%s" is no SHA-256', $entry->sha256));
        }
    }
}
