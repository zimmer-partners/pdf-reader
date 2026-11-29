<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * A guardrail that a change breaks: its kind (tables, hints, text, broken), the document and what changed.
 */
final readonly class Violation
{
    public function __construct(
        public string $kind,
        public string $id,
        public string $detail,
    ) {}
}
