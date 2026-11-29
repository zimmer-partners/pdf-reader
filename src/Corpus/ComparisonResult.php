<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The comparison of two snapshots: how many documents are unchanged, the changed ones, the violations that were not
 * accepted, how many were accepted, and the documents that only the head has.
 */
final readonly class ComparisonResult
{
    /**
     * @param list<DocumentChange> $changes
     * @param list<Violation>      $violations
     * @param list<string>         $onlyInHead
     */
    public function __construct(
        public int $unchanged,
        public array $changes,
        public array $violations,
        public int $accepted,
        public array $onlyInHead,
    ) {}

    public function isClean(): bool
    {
        return $this->violations === [];
    }
}
