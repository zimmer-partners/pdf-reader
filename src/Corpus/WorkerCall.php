<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * One process that WorkerPool has to run: its command and its limits, and the name that a message about its failure uses.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class WorkerCall
{
    /**
     * @param list<string> $command program and arguments, no shell
     */
    public function __construct(
        public string $label,
        public array $command,
        public int $timeoutSeconds,
        public int $maxOutputBytes,
    ) {}
}
