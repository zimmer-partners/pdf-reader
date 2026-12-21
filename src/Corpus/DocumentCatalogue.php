<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What the documents of a corpus are: `documents.tsv` beside the manifest, one document per line, tab separated: id,
 * kind, language, description, scope (the last two may be missing). The scope is empty or `out`: a document the library
 * does not cover (a script other than Latin), recorded to see what happens to it, but summed apart. Lines that start
 * with # are comments. The word measure groups its sums by the kind.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class DocumentCatalogue
{
    private const MIN_COLUMNS = 3;

    private const SCOPE_COLUMN = 4;

    private const OUT_OF_SCOPE = 'out';

    /**
     * @param array<string, array{kind: string, language: string, outOfScope: bool}> $documents by id
     */
    private function __construct(private array $documents) {}

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @throws \InvalidArgumentException when the file cannot be read, a line has fewer than three columns or a scope
     *                                   other than empty or `out`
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

            $scope = trim($columns[self::SCOPE_COLUMN] ?? '');

            if ($scope !== '' && $scope !== self::OUT_OF_SCOPE) {
                throw new \InvalidArgumentException(sprintf('%s line %d has the scope "%s"; only "%s" or nothing is known', basename($file), $index + 1, $scope, self::OUT_OF_SCOPE));
            }

            $documents[$columns[0]] = ['kind' => $columns[1], 'language' => $columns[2], 'outOfScope' => $scope === self::OUT_OF_SCOPE];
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

    /** Whether the document is marked as one the library does not cover; false for a document that is not listed. */
    public function isOutOfScope(string $id): bool
    {
        return $this->documents[$id]['outOfScope'] ?? false;
    }

    public function hasKinds(): bool
    {
        return $this->documents !== [];
    }
}
