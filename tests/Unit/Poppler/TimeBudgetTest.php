<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\TimeBudget;
use PHPUnit\Framework\TestCase;

final class TimeBudgetTest extends TestCase
{
    private float $now = 1000.0;

    public function testHasAllItsSecondsAtTheStart(): void
    {
        self::assertSame(45, $this->budget(45)->remainingSeconds());
    }

    public function testCountsDownWithTheClockInWholeSeconds(): void
    {
        $budget = $this->budget(45);

        $this->now += 30.4;

        self::assertSame(14, $budget->remainingSeconds());
    }

    public function testNeverReportsLessThanNothing(): void
    {
        $budget = $this->budget(45);

        $this->now += 100;

        self::assertSame(0, $budget->remainingSeconds());
    }

    public function testCapsTheLimitOfAStepByWhatIsLeft(): void
    {
        $budget = $this->budget(45);

        self::assertSame(20, $budget->limitFor(20), 'a shorter step keeps its own limit');
        self::assertSame(45, $budget->limitFor(60), 'a longer step gets what is left');

        $this->now += 40;

        self::assertSame(5, $budget->limitFor(20));
    }

    public function testLetsTheNextStepStartWhileTimeIsLeft(): void
    {
        $budget = $this->budget(45);
        $this->now += 44;

        $budget->ensureTimeLeftFor('extracting the plain text');

        $this->addToAssertionCount(1);
    }

    public function testRefusesTheNextStepWhenTheBudgetIsUsedUp(): void
    {
        $budget = $this->budget(45);
        $this->now += 44.5;

        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessage('The time budget of 45 seconds for the conversion is used up before extracting the plain text');

        $budget->ensureTimeLeftFor('extracting the plain text');
    }

    public function testUsesTheRealClockByDefault(): void
    {
        $remaining = TimeBudget::startingNow(45)->remainingSeconds();

        self::assertGreaterThanOrEqual(44, $remaining, 'whole seconds are rounded down');
        self::assertLessThanOrEqual(45, $remaining);
    }

    private function budget(int $seconds): TimeBudget
    {
        return TimeBudget::startingNow($seconds, fn (): float => $this->now);
    }
}
