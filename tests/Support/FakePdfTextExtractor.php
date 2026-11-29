<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegionScan;
use PdfReader\Poppler\PdfTextExtractor;
use PdfReader\Poppler\TimeBudget;

/**
 * A PdfTextExtractor that answers from what it was given and records the names of the methods that were called, in
 * order, and the time budget each call got. A throwable given for a method name is thrown by that method (after the call was recorded). The hook runs
 * after every call and lets a test move a fake clock on.
 */
final class FakePdfTextExtractor implements PdfTextExtractor
{
    /** @var list<string> */
    public array $calls = [];

    /** @var list<TimeBudget|null> the budget each recorded call got, in the order of $calls */
    public array $budgets = [];

    /**
     * @param list<\PdfReader\Layout\PdfImage>   $images
     * @param array<string, \Throwable>          $failures by method name
     * @param (\Closure(string): void)|null      $afterCall gets the method name
     */
    public function __construct(
        private readonly int $pageCount = 2,
        private readonly string $rawText = '',
        private readonly ?PdfLayout $layout = null,
        private readonly array $images = [],
        private readonly ?VectorRegionScan $vectorRegionScan = null,
        private readonly array $failures = [],
        private readonly ?\Closure $afterCall = null,
    ) {}

    public function pageCount(string $pdf, ?TimeBudget $budget = null): int
    {
        $this->record('pageCount', $budget);

        return $this->pageCount;
    }

    public function extractText(string $pdf, ?TimeBudget $budget = null): string
    {
        $this->record('extractText', $budget);

        return $this->rawText;
    }

    public function extractLayout(string $pdf, ?TimeBudget $budget = null): PdfLayout
    {
        $this->record('extractLayout', $budget);

        return $this->layout ?? new PdfLayout([]);
    }

    public function extractImages(string $pdf, ?TimeBudget $budget = null): array
    {
        $this->record('extractImages', $budget);

        return $this->images;
    }

    public function extractVectorRegions(string $pdf, int $pageCount, TimeBudget $budget): VectorRegionScan
    {
        $this->record('extractVectorRegions', $budget);

        return $this->vectorRegionScan ?? VectorRegionScan::complete([], $pageCount);
    }

    private function record(string $method, ?TimeBudget $budget): void
    {
        $this->calls[] = $method;
        $this->budgets[] = $budget;

        if ($this->afterCall !== null) {
            ($this->afterCall)($method);
        }

        if (isset($this->failures[$method])) {
            throw $this->failures[$method];
        }
    }

    /**
     * The budget the first call of a method got.
     */
    public function budgetOfCall(string $method): ?TimeBudget
    {
        $index = array_search($method, $this->calls, true);

        return $index === false ? null : $this->budgets[$index];
    }
}
