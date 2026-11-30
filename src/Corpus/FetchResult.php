<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What became of one document of the manifest when its PDF was fetched.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class FetchResult
{
    public const PRESENT = 'present';
    public const DOWNLOADED = 'downloaded';
    /** The PDF differs from the SHA-256 of the manifest: replaced at the source, or the stored file changed. */
    public const REPLACED = 'replaced';
    public const TOO_LARGE = 'too-large';
    public const FAILED = 'failed';

    public function __construct(
        public string $id,
        public string $status,
        public string $sha256 = '',
        public string $detail = '',
    ) {}

    /** The PDF is there and matches the manifest, so the document may be recorded and structured. */
    public function isUsable(): bool
    {
        return $this->status === self::PRESENT || $this->status === self::DOWNLOADED;
    }
}
