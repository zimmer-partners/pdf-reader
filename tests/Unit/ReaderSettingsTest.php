<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TooManyPagesException;
use PdfReader\ReaderSettings;
use PHPUnit\Framework\TestCase;

final class ReaderSettingsTest extends TestCase
{
    public function testDefaultsAreTheLimitsOfTheWebViewItWasMovedFrom(): void
    {
        $settings = new ReaderSettings();

        self::assertSame(100, $settings->maxPages);
        self::assertSame(45, $settings->conversionBudgetSeconds);
        self::assertSame(30, $settings->vectorBudgetSeconds);
        self::assertSame(25_000_000, $settings->maxPdfBytes);
        self::assertNull($settings->problemReporter);
        self::assertNull($settings->clock);
    }

    public function testTooManyPagesNamesTheCountAndTheLimitAndKeepsThem(): void
    {
        $exception = new TooManyPagesException(120, 100);

        self::assertSame(120, $exception->pageCount);
        self::assertSame(100, $exception->maxPages);
        self::assertSame('The PDF has 120 pages, the limit is 100.', $exception->getMessage());
    }

    public function testNoTextExplainsThatTheDocumentIsProbablyAScan(): void
    {
        self::assertSame('The PDF holds too little text, it is probably a scan.', (new NoTextException())->getMessage());
    }
}
