<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit;

use InvalidArgumentException;
use PdfReader\Poppler\PopplerLimits;
use PdfReader\ReaderSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReaderSettingsTest extends TestCase
{
    public function testDefaultsAreTheLimitsOfBsDocs(): void
    {
        $settings = new ReaderSettings();

        self::assertSame(100, $settings->maxPages);
        self::assertSame(45, $settings->conversionBudgetSeconds);
        self::assertSame(30, $settings->vectorBudgetSeconds);
        self::assertSame(25 * 1024 * 1024, $settings->maxPdfBytes);
        self::assertNull($settings->problemReporter);
        self::assertNull($settings->clock);
        self::assertEquals(new PopplerLimits(), $settings->popplerLimits);
        self::assertNull($settings->readingReporter);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function provideNonPositiveLimits(): array
    {
        return [
            'zero maxPages' => ['maxPages', 0],
            'negative maxPages' => ['maxPages', -1],
            'zero conversionBudgetSeconds' => ['conversionBudgetSeconds', 0],
            'zero vectorBudgetSeconds' => ['vectorBudgetSeconds', 0],
            'zero maxPdfBytes' => ['maxPdfBytes', 0],
            'negative maxPdfBytes' => ['maxPdfBytes', -5],
        ];
    }

    #[DataProvider('provideNonPositiveLimits')]
    public function testRefusesALimitThatIsNotPositiveAndNamesIt(string $parameter, int $value): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($parameter);

        new ReaderSettings(...[$parameter => $value]);
    }

    public function testAcceptsTheSmallestPositiveLimits(): void
    {
        $settings = new ReaderSettings(maxPages: 1, conversionBudgetSeconds: 1, vectorBudgetSeconds: 1, maxPdfBytes: 1);

        self::assertSame(1, $settings->maxPages);
    }
}
