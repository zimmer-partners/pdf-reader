<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\ColumnBandSplitter;
use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

final class ColumnAnalysisTest extends TestCase
{
    public function testTheBandsOfTheSplitterAreTheBandsItCuts(): void
    {
        $rows = FragmentRows::of(LayoutFixture::page('zp-lebenslauf-p2')->fragments);
        $splitter = new ColumnBandSplitter();

        $bands = $splitter->bands($rows);
        $split = $splitter->split($rows);

        self::assertCount(1, $bands);
        self::assertSame(10, $bands[0]['firstRow']);
        self::assertSame(34, $bands[0]['rowCount']);
        self::assertEqualsWithDelta(478.0, $bands[0]['columnStart'], 1.0);
        self::assertSame(array_slice($rows, 0, 10), array_slice($split, 0, 10));
        self::assertSame(array_slice($rows, 44), array_slice($split, count($split) - (count($rows) - 44)));
        self::assertGreaterThan(count($rows), count($split));
    }

    public function testAPageOfOneColumnIsOneSingleRegion(): void
    {
        $regions = $this->analyse('efd-oecd-qa-2023-04-p1');

        self::assertCount(1, $regions);
        self::assertSame(RegionKind::Single, $regions[0]->kind);
        self::assertCount(1, $regions[0]->columns);
        self::assertNull($regions[0]->half);
    }

    public function testTwoColumnsOfBodyTextAreTextColumnsWithTheEdgesOfTheFixture(): void
    {
        $regions = $this->analyse('zp-lebenslauf-p2', 'zp-lebenslauf-p3');

        $textColumns = array_values(array_filter($regions, static fn(Region $region): bool => $region->kind === RegionKind::TextColumns));

        self::assertCount(1, $textColumns);
        self::assertCount(2, $textColumns[0]->columns);
        self::assertEqualsWithDelta(99.0, $textColumns[0]->columns[0]['left'], 3.0);
        self::assertEqualsWithDelta(444.0, $textColumns[0]->columns[0]['right'], 3.0);
        self::assertEqualsWithDelta(478.0, $textColumns[0]->columns[1]['left'], 3.0);
        self::assertEqualsWithDelta(798.0, $textColumns[0]->columns[1]['right'], 3.0);
        self::assertLessThan($textColumns[0]->bottom, $textColumns[0]->top);
    }

    public function testATableTakenForColumnsIsATableAndNeverTextColumns(): void
    {
        $regions = $this->analyse('bs-budget-2027-p103');
        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, $regions);

        self::assertContains(RegionKind::Table, $kinds);
        self::assertNotContains(RegionKind::TextColumns, $kinds);
    }

    public function testAShortBandWithoutTheSameEdgesOnOtherPagesIsUnclear(): void
    {
        $regions = $this->analyse('gr-26.0720.01-bvb-gb-p6');
        $unclear = array_values(array_filter($regions, static fn(Region $region): bool => $region->kind === RegionKind::Unclear));

        self::assertCount(1, $unclear);
        self::assertEqualsWithDelta(1105.0, $unclear[0]->top, 3.0);
    }

    public function testTheSameEdgesOnAnotherPageMakeAShortBandTextColumns(): void
    {
        $regions = $this->analyse('gr-26.0720.01-bvb-gb-p6', 'gr-26.0720.01-bvb-gb-p6');
        $unclear = array_filter($regions, static fn(Region $region): bool => $region->kind === RegionKind::Unclear);

        self::assertSame([], $unclear);
    }

    public function testRegionsFollowEachOtherFromTopToBottom(): void
    {
        $regions = $this->analyse('bs-budget-2027-p103');

        for ($index = 1; $index < count($regions); ++$index) {
            self::assertGreaterThanOrEqual($regions[$index - 1]->top, $regions[$index]->top);
        }
    }

    public function testAPageWithoutFragmentsHasNoRegions(): void
    {
        self::assertSame([[]], new ColumnAnalysis()->analyse([new \PdfReader\Layout\PageFragments(892.0, 1262.0, [])]));
    }

    /**
     * @return list<Region> the regions of the first page; further names are further pages of the same document
     */
    private function analyse(string ...$names): array
    {
        $pages = array_map(LayoutFixture::page(...), $names);

        return new ColumnAnalysis()->analyse($pages)[0];
    }
}
