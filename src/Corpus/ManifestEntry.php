<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * One document of the corpus: its id, the location of its PDF (an address or a file path) and the SHA-256 of that PDF (empty until the first
 * download).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class ManifestEntry
{
    public function __construct(
        public string $id,
        public string $location,
        public string $sha256 = '',
    ) {}

    public function withSha256(string $sha256): self
    {
        return new self($this->id, $this->location, $sha256);
    }
}
