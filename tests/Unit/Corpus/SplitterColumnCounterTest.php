<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\SplitterColumnCounter;
use PdfReader\Layout\FragmentRows;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

final class SplitterColumnCounterTest extends TestCase
{
    public function testCountsTheTwoColumnsOfTheCurriculum(): void
    {
        self::assertSame(2, SplitterColumnCounter::countFor(FragmentRows::of(LayoutFixture::page('zp-lebenslauf-p2')->fragments)));
    }

    public function testAPageOfOneColumnIsOneColumn(): void
    {
        self::assertSame(1, SplitterColumnCounter::countFor(FragmentRows::of(LayoutFixture::page('efd-oecd-qa-2023-04-p1')->fragments)));
    }

    public function testCountsWhatTheSplitterTakesForColumnsInATable(): void
    {
        self::assertGreaterThan(1, SplitterColumnCounter::countFor(FragmentRows::of(LayoutFixture::page('bs-budget-2027-p103')->fragments)));
    }

    public function testAPageWithoutRowsIsOneColumn(): void
    {
        self::assertSame(1, SplitterColumnCounter::countFor([]));
    }
}
