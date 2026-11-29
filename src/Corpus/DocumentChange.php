<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The counts of one document that differ between two snapshots, as the difference head minus base.
 */
final readonly class DocumentChange
{
    /**
     * @param array<string, int> $deltas by kind, only the kinds that changed
     */
    public function __construct(
        public string $id,
        public array $deltas,
    ) {}
}
