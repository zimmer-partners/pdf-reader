<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Why the word boxes of a page could not be read, and whether reading the same PDF again ends the same way: a page whose
 * answer is over the limit or cannot be read does, a call that failed or ran out of time may not.
 *
 * @internal Carried from the poppler extractor to the facade, not part of the public API.
 */
final readonly class WordBoxShortfall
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
