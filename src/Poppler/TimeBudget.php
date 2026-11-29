<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * The time that all poppler steps of one conversion may take together. Each step keeps its own limit, but never
 * gets more than what is left, and no step starts once the budget is used up. Seconds are whole and rounded down,
 * so the steps together never run longer than the budget.
 */
final class TimeBudget
{
    /**
     * @param \Closure(): float $clock seconds since the epoch
     */
    private function __construct(
        private readonly int $totalSeconds,
        private readonly float $startedAt,
        private readonly \Closure $clock,
    ) {
    }

    /**
     * @param (\Closure(): float)|null $clock seconds since the epoch, replaceable in tests
     */
    public static function startingNow(int $totalSeconds, ?\Closure $clock = null): self
    {
        $clock ??= static fn (): float => microtime(true);

        return new self($totalSeconds, $clock(), $clock);
    }

    public function remainingSeconds(): int
    {
        $elapsedSeconds = ($this->clock)() - $this->startedAt;

        return max(0, (int) floor($this->totalSeconds - $elapsedSeconds));
    }

    /**
     * The time limit of a step: its own limit, or what is left of the budget when that is less.
     */
    public function limitFor(int $stepLimitSeconds): int
    {
        return min($stepLimitSeconds, $this->remainingSeconds());
    }

    /**
     * @throws TextExtractionFailedException when not a single second is left for the step
     */
    public function ensureTimeLeftFor(string $step): void
    {
        if ($this->remainingSeconds() < 1) {
            throw new TextExtractionFailedException(sprintf(
                'The time budget of %d seconds for the conversion is used up before %s',
                $this->totalSeconds,
                $step,
            ));
        }
    }
}
