<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Why the drawn rules of the pages could not be read, and whether reading the same PDF again ends the same way: a
 * drawing over a limit or a damaged one does, a page or a budget that ran out of time and a program that failed may not.
 *
 * @internal Carried from the poppler extractor to the facade, not part of the public API.
 */
final readonly class RulesShortfall
{
    private function __construct(
        public string $reason,
        public bool $isSameOnEveryReading,
    ) {}

    public static function onEveryReading(string $reason): self
    {
        return new self($reason, true);
    }

    public static function ofThisReading(string $reason): self
    {
        return new self($reason, false);
    }
}
