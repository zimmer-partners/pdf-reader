<?php

declare(strict_types=1);

namespace PdfReader\Tools;

/**
 * One program that ParallelCheckRunner has to run, and the name under which its output is printed.
 */
final readonly class CheckPart
{
    /**
     * @param list<string> $command program and arguments, no shell
     */
    public function __construct(
        public string $label,
        public array $command,
    ) {}
}
