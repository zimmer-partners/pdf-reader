<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What the documents of a corpus are: `documents.tsv` beside the manifest, one document per line, tab separated: id,
 * kind, language, description (the last may be missing). Lines that start with # are comments. The word measure groups
 * its sums by the kind.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class DocumentCatalogue
{
    private const MIN_COLUMNS = 3;

    /**
     * @param array<string, array{kind: string, language: string}> $documents by id
     */
    private function __construct(private array $documents) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @throws \InvalidArgumentException when the file cannot be read or a line has fewer than three columns
     */
    public static function fromFile(string $file): self
    {
        $text = is_file($file) ? @file_get_contents($file) : false;

        if ($text === false) {
            throw new \InvalidArgumentException(sprintf('The catalogue of documents "%s" cannot be read', $file));
        }

        $documents = [];

        foreach (preg_split('/\r?\n/', $text) ?: [] as $index => $line) {
            if (trim($line) === '' || ltrim($line)[0] === '#') {
                continue;
            }

            $columns = explode("\t", $line);

            if (count($columns) < self::MIN_COLUMNS) {
                throw new \InvalidArgumentException(sprintf('%s line %d needs the columns id, kind and language', basename($file), $index + 1));
            }

            $documents[$columns[0]] = ['kind' => $columns[1], 'language' => $columns[2]];
        }

        return new self($documents);
    }

    public function kindOf(string $id): ?string
    {
        return $this->documents[$id]['kind'] ?? null;
    }

    public function languageOf(string $id): ?string
    {
        return $this->documents[$id]['language'] ?? null;
    }

    public function hasKinds(): bool
    {
        return $this->documents !== [];
    }
}
