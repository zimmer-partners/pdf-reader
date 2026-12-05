<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use InvalidArgumentException;
use PdfReader\Poppler\PopplerLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PopplerLimitsTest extends TestCase
{
    public function testDefaultsAreTheLimitsOfRelease100(): void
    {
        self::assertSame([
            'pdfinfoTimeoutSeconds' => 20,
            'pdfinfoMaxOutputBytes' => 100_000,
            'pdftotextTimeoutSeconds' => 60,
            'pdftotextMaxOutputBytes' => 8_000_000,
            'pdftohtmlTimeoutSeconds' => 30,
            'pdftohtmlMaxOutputBytes' => 10_000_000,
            'pdfimagesTimeoutSeconds' => 10,
            'pdfimagesMaxOutputBytes' => 1_000_000,
            'pdftocairoPageTimeoutSeconds' => 5,
            'pdftocairoPageMaxOutputBytes' => 8_000_000,
            'maxDrawnPathsPerPage' => 5000,
            'maxPathDataBytes' => 1_000_000,
        ], (new PopplerLimits())->toArray());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideLimitNames(): array
    {
        return array_combine(
            array_keys((new PopplerLimits())->toArray()),
            array_map(static fn(string $name): array => [$name], array_keys((new PopplerLimits())->toArray())),
        );
    }

    #[DataProvider('provideLimitNames')]
    public function testRefusesALimitThatIsNotPositiveAndNamesIt(string $name): void
    {
        foreach ([0, -1] as $value) {
            try {
                new PopplerLimits(...[$name => $value]);
                self::fail(sprintf('%s = %d should be refused', $name, $value));
            } catch (InvalidArgumentException $error) {
                self::assertStringContainsString($name, $error->getMessage());
            }
        }
    }

    public function testChangesOnlyTheNamedLimits(): void
    {
        $limits = (new PopplerLimits(pdftohtmlTimeoutSeconds: 60))->withChangedLimits(['pdfimagesMaxOutputBytes' => 4_000_000]);

        self::assertSame(60, $limits->pdftohtmlTimeoutSeconds);
        self::assertSame(4_000_000, $limits->pdfimagesMaxOutputBytes);
        self::assertSame(20, $limits->pdfinfoTimeoutSeconds);
    }

    public function testRefusesAnUnknownLimitByName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pdfimagesMaxBytes');

        (new PopplerLimits())->withChangedLimits(['pdfimagesMaxBytes' => 1]);
    }

    public function testRefusesALimitThatIsNoWholeNumber(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pdfinfoTimeoutSeconds');

        (new PopplerLimits())->withChangedLimits(['pdfinfoTimeoutSeconds' => '20']);
    }
}
