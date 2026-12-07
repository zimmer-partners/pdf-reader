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

    #[DataProvider('runsOfPages')]
    public function testEveryRecordedRunOfPagesIsReadWithItsPages(string $name, int $pageCount): void
    {
        $pages = LayoutFixture::pages($name);

        self::assertCount($pageCount, $pages);
        self::assertLessThan(42 * 1024, filesize(__DIR__ . '/../../fixtures/layout/pages/' . $name . '.xml'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function runsOfPages(): iterable
    {
        yield 'bs-budget-2027-p1-p16' => ['bs-budget-2027-p1-p16', 16];
        yield 'bs-fkom-budget-2027-p70-p76' => ['bs-fkom-budget-2027-p70-p76', 7];
        yield 'efd-oecd-qa-2023-04-p1-p5' => ['efd-oecd-qa-2023-04-p1-p5', 5];
        yield 'gr-26.0720.01-bvb-gb-p1-p14' => ['gr-26.0720.01-bvb-gb-p1-p14', 14];
        yield 'gr-26.0720.01-bvb-gb-p26-p38' => ['gr-26.0720.01-bvb-gb-p26-p38', 13];
        yield 'bl-afp-2027-2030-p148-p156' => ['bl-afp-2027-2030-p148-p156', 9];
        yield 'gr-23.5237.03-synopse-p30-p38' => ['gr-23.5237.03-synopse-p30-p38', 9];
        yield 'zh-budgetentwurf-2027-p1-p6' => ['zh-budgetentwurf-2027-p1-p6', 6];
        yield 'zp-lebenslauf-p1-p4' => ['zp-lebenslauf-p1-p4', 4];
    }
}
