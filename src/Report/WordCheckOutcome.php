<?php

declare(strict_types=1);

namespace PdfReader\Report;

/**
 * The outcome of ReadingCheck: the word check, or the cause why there is none and, for CheckFailed, the fault that the
 * caller reports.
 *
 * @internal Result of ReadingCheck, not part of the public API.
 */
final readonly class WordCheckOutcome
{
    private function __construct(public ?WordCheck $wordCheck, public ?UncheckedCause $uncheckedCause, public ?\Throwable $failure) {}

    public static function checked(WordCheck $wordCheck): self
    {
        return new self($wordCheck, null, null);
    }

    public static function unchecked(UncheckedCause $cause): self
    {
        return new self(null, $cause, null);
    }

    public static function failed(\Throwable $failure): self
    {
        return new self(null, UncheckedCause::CheckFailed, $failure);
    }
}
