<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ColumnFixturesTest extends TestCase
{
    #[DataProvider('fixtures')]
    public function testEveryRecordedPageIsReadAsOnePageWithText(string $name, float $width): void
    {
        $page = LayoutFixture::page($name);

        self::assertSame($width, $page->width);
        self::assertNotSame([], $page->fragments);
    }

    /**
     * @return iterable<string, array{string, float}>
     */
    public static function fixtures(): iterable
    {
        foreach (['zp-lebenslauf-p2', 'zp-lebenslauf-p3', 'bs-budget-2027-p103', 'bl-afp-2027-2030-p154', 'bs-fkom-budget-2027-p7', 'efd-oecd-qa-2023-04-p1', 'bs-budget-2027-p337', 'gr-23.5237.03-synopse-p11'] as $name) {
            yield $name => [$name, 892.0];
        }

        yield 'gr-23.5237.03-synopse-p25' => ['gr-23.5237.03-synopse-p25', 1262.0];
        yield 'bl-afp-2027-2030-p405' => ['bl-afp-2027-2030-p405', 1262.0];

        foreach (['gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p6', 'gr-26.0720.01-bvb-gb-p10'] as $name) {
            yield $name => [$name, 1785.0];
        }
    }
}
