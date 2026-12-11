<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\ColumnBandSplitter;
use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\TextFragment;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testAPageOfTableRowsOnlyIsATable(): void
    {
        $page = LayoutFixture::page('bs-budget-2027-p103');
        $fragments = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->top >= 255.0 && $fragment->top + $fragment->height <= 535.0));
        $regions = new ColumnAnalysis()->analyse([new PageFragments($page->width, $page->height, $fragments)])[0];

        self::assertNotSame([], $regions);
        self::assertSame([RegionKind::Table], array_values(array_unique(array_map(static fn(Region $region): RegionKind => $region->kind, $regions), SORT_REGULAR)));
    }

    public function testTwoColumnsWhoseParagraphsStartOnTheSameRowsAreTextCellsNotTextColumns(): void
    {
        $page = LayoutFixture::page('gr-23.5237.03-synopse-p11');

        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, new ColumnAnalysis()->analyse([$page])[0]);

        self::assertNotContains(RegionKind::TextColumns, $kinds);

        $tableRows = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->top >= 250.0 && $fragment->top < 900.0));
        $regions = new ColumnAnalysis()->analyse([new PageFragments($page->width, $page->height, $tableRows)])[0];

        self::assertSame([RegionKind::TextCells], array_values(array_unique(array_map(static fn(Region $region): RegionKind => $region->kind, $regions), SORT_REGULAR)));
    }

    public function testAGridOfElevenNarrowColumnsIsATableNotTextCells(): void
    {
        // 26.0939.01, page 28: stops, delays and codes in 11 columns that lie 70 pixels apart; paragraphs need more room.
        $regions = array_values(array_filter($this->analyse('gr-26.0939.01-p28'), static fn(Region $region): bool => $region->kind !== RegionKind::Single));

        self::assertNotSame([], $regions);
        self::assertSame([RegionKind::Table], array_values(array_unique(array_map(static fn(Region $region): RegionKind => $region->kind, $regions), SORT_REGULAR)));
    }

    public function testASynopsisPageWithAnEmptyCellIsTextCells(): void
    {
        $regions = array_values(array_filter($this->analyse('gr-23.5237.03-synopse-p25'), static fn(Region $region): bool => $region->kind !== RegionKind::Single));

        self::assertSame([RegionKind::TextCells], array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
        self::assertCount(2, $regions[0]->columns);
    }

    public function testASynopsisPageWhoseLeftColumnIsEmptyHasThreeColumns(): void
    {
        $regions = array_values(array_filter($this->analyse('gr-23.5237.03-synopse-p36'), static fn(Region $region): bool => $region->kind !== RegionKind::Single));

        self::assertSame([RegionKind::TextCells], array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
        self::assertCount(3, $regions[0]->columns);
        self::assertEqualsWithDelta(94.0, $regions[0]->columns[0]['left'], 3.0);
        self::assertEqualsWithDelta(465.0, $regions[0]->columns[1]['left'], 3.0);
        self::assertEqualsWithDelta(836.0, $regions[0]->columns[2]['left'], 3.0);
    }

    public function testTextSetInASecondBodySizeOfTheDocumentIsTextToo(): void
    {
        // The report of the document is set in 17 px, the synopsis in 15 px: the synopsis is body text and no unclear band.
        $pages = array_map(LayoutFixture::page(...), ['gr-23.5237.03-synopse-p11', 'gr-23.5237.03-synopse-p11', 'gr-23.5237.03-synopse-p11', 'gr-23.5237.03-synopse-p36']);

        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, new ColumnAnalysis()->analyse($pages)[3]);

        self::assertContains(RegionKind::TextCells, $kinds);
        self::assertNotContains(RegionKind::Unclear, $kinds);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesOfFlowingText(): iterable
    {
        yield 'two columns of a CV' => ['zp-lebenslauf-p2'];
        yield 'interview in two columns on both pages of a spread' => ['gr-26.0720.01-bvb-gb-p6'];
        yield 'editorial next to key figures' => ['gr-26.0720.01-bvb-gb-p5'];
    }

    #[DataProvider('pagesOfFlowingText')]
    public function testFlowingTextIsNeverTextCells(string $name): void
    {
        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, $this->analyse($name));

        self::assertNotContains(RegionKind::TextCells, $kinds);
    }

    public function testAShortBandWithoutTheSameEdgesOnOtherPagesIsUnclear(): void
    {
        $regions = new ColumnAnalysis()->analyse([$this->takeAShortStretchOfTheTwoColumnsOfTheCurriculum()])[0];

        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, $regions);

        self::assertContains(RegionKind::Unclear, $kinds);
        self::assertNotContains(RegionKind::TextColumns, $kinds);
    }

    public function testTheSameEdgesOnAnotherPageMakeAShortBandTextColumns(): void
    {
        $page = $this->takeAShortStretchOfTheTwoColumnsOfTheCurriculum();

        $regions = new ColumnAnalysis()->analyse([$page, $page])[0];

        self::assertContains(RegionKind::TextColumns, array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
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
        self::assertSame([[]], new ColumnAnalysis()->analyse([new PageFragments(892.0, 1262.0, [])]));
    }

    public function testTheLeftPageOfASpreadComesBeforeTheRightPageAndEveryRegionNamesItsHalf(): void
    {
        $regions = $this->analyseWithPortraitPages(892.0, 1262.0, 'gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p6', 'gr-26.0720.01-bvb-gb-p10');
        $halves = array_map(static fn(Region $region): ?string => $region->half, $regions);

        self::assertNotContains(null, $halves);
        self::assertSame(array_values(array_unique($halves)), ['left', 'right']);
        self::assertSame($halves, [...array_filter($halves, static fn(?string $half): bool => $half === 'left'), ...array_filter($halves, static fn(?string $half): bool => $half === 'right')]);
    }

    public function testASpreadOfTwoPagesOfTwoTextColumnsHasTwoColumnsInEachHalf(): void
    {
        $regions = $this->analyseWithPortraitPages(892.0, 1262.0, 'gr-26.0720.01-bvb-gb-p6', 'gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p10');

        foreach (['left', 'right'] as $half) {
            $textColumns = $this->findTextColumnsOf($regions, $half);

            self::assertNotSame([], $textColumns, $half);
            self::assertCount(2, $textColumns[0]->columns, $half);
            self::assertGreaterThan(300.0, $textColumns[0]->columns[0]['right'] - $textColumns[0]->columns[0]['left'], $half);
        }
    }

    public function testASpreadOfOneColumnAndTwoColumnsMeasuresTheEditorialInTheRightHalfOnly(): void
    {
        $regions = $this->analyseWithPortraitPages(892.0, 1262.0, 'gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p6', 'gr-26.0720.01-bvb-gb-p10');

        self::assertSame([], $this->findTextColumnsOf($regions, 'left'));

        $bands = array_values(array_filter($regions, static fn(Region $region): bool => $region->half === 'right' && count($region->columns) === 2));

        self::assertCount(1, $bands);
        self::assertEqualsWithDelta(986.0, $bands[0]->columns[0]['left'], 3.0);
        self::assertEqualsWithDelta(1480.0, $bands[0]->columns[0]['right'], 3.0);
        self::assertEqualsWithDelta(1502.0, $bands[0]->columns[1]['left'], 3.0);
        self::assertEqualsWithDelta(1745.0, $bands[0]->columns[1]['right'], 3.0);
        // 11 of the 41 pieces right of the first column start are page numbers behind a title (the digits of a narrow
        // side column); they are no sign of a table, so the editorial is text columns.
        self::assertSame(RegionKind::TextColumns, $bands[0]->kind);
    }

    public function testASpreadOfTwoTablesHasNoTextColumns(): void
    {
        $regions = $this->analyseWithPortraitPages(892.0, 1262.0, 'gr-26.0720.01-bvb-gb-p10', 'gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p6');

        self::assertNotSame([], $regions);
        self::assertNotContains(null, array_map(static fn(Region $region): ?string => $region->half, $regions));
        self::assertSame([], array_filter($regions, static fn(Region $region): bool => $region->kind === RegionKind::TextColumns));
    }

    public function testPagesOfTheSizeOfMostPagesAreNoSpreads(): void
    {
        foreach (['zp-lebenslauf-p2', 'efd-oecd-qa-2023-04-p1', 'bs-budget-2027-p103'] as $name) {
            foreach ($this->analyse($name) as $region) {
                self::assertNull($region->half, $name);
            }
        }
    }

    /**
     * A page that has only four rows of the two columns of page 2 of the curriculum (the rows 14 to 17 of the page, three
     * of them are two text columns): a band too short to be text columns by itself.
     */
    private function takeAShortStretchOfTheTwoColumnsOfTheCurriculum(): PageFragments
    {
        $page = LayoutFixture::page('zp-lebenslauf-p2');
        $rows = array_slice(FragmentRows::of($page->fragments), 14, 4);

        return new PageFragments($page->width, $page->height, array_merge(...$rows));
    }

    public function testAnInvestmentTableWithSeveralAmountsAfterTheTextOfEachRowIsATable(): void
    {
        // Every row is: number, name, status, date, four amounts. The amounts right of the status are no page numbers
        // behind a title, so the band is a table although the first cells of its rows are text.
        $kinds = array_map(static fn(Region $region): RegionKind => $region->kind, $this->analyse('bs-budget-2027-p337'));

        self::assertContains(RegionKind::Table, $kinds);
        self::assertNotContains(RegionKind::TextColumns, $kinds);
        self::assertNotContains(RegionKind::Unclear, $kinds);
    }

    public function testTwoColumnsWithFourOfFiveParagraphStartsOnTheSameRowsAreTextCells(): void
    {
        $regions = $this->analyseColumnsOfParagraphs([3, 3, 3, 3, 3], [3, 3, 3, 2, 3]);

        self::assertSame([RegionKind::TextCells], array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
    }

    public function testTwoColumnsWithThreeOfFiveParagraphStartsOnTheSameRowsAreTextColumns(): void
    {
        $regions = $this->analyseColumnsOfParagraphs([3, 3, 3, 3, 3], [3, 3, 2, 3, 3]);

        self::assertSame([RegionKind::TextColumns], array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
    }

    public function testFragmentsOfWhiteSpaceRightOfTheFirstColumnAreNoPiecesOfTheNumericShare(): void
    {
        // Twelve rows of a text and an amount; two fragments of white space per row stand in the columns further right.
        $fragments = [];

        for ($row = 0; $row < 12; ++$row) {
            $top = 100.0 + 14.0 * $row;
            $fragments[] = new TextFragment('Lorem ipsum dolor sit amet consectetur adipiscing elit', false, false, $top, 100.0, 430.0, 10.0, 10.0, false);
            $fragments[] = new TextFragment($row % 2 === 0 ? '567' : '1’234', false, false, $top, 478.0, 520.0, 10.0, 10.0, false);
            $fragments[] = new TextFragment(' ', false, false, $top, 600.0, 604.0, 10.0, 10.0, false);
            $fragments[] = new TextFragment('  ', false, false, $top, 700.0, 704.0, 10.0, 10.0, false);
        }

        $regions = new ColumnAnalysis()->analyse([new PageFragments(892.0, 1262.0, $fragments)])[0];

        self::assertSame([RegionKind::Table], array_map(static fn(Region $region): RegionKind => $region->kind, $regions));
    }

    public function testALandscapePageOfAPortraitDocumentIsNoSpread(): void
    {
        // The synopsis has pages of 892 x 1262 px and landscape pages of 1262 x 892 px; 1262 is not twice 892.
        foreach ($this->analyseWithPortraitPages(892.0, 1262.0, 'gr-23.5237.03-synopse-p25') as $region) {
            self::assertNull($region->half);
        }
    }

    public function testALandscapeTablePageOfAPortraitDocumentIsNoSpreadAndItsRowsAreNotCut(): void
    {
        $regions = $this->analyseWithPortraitPages(892.0, 1262.0, 'bl-afp-2027-2030-p405');

        self::assertNotSame([], $regions);

        foreach ($regions as $region) {
            self::assertNull($region->half);
            self::assertNotSame(RegionKind::TextColumns, $region->kind);
        }
    }

    public function testADocumentWithoutPortraitPagesHasNoSpreads(): void
    {
        // The documented limit: a document made only of spreads is not recognised.
        foreach ($this->analyse('gr-26.0720.01-bvb-gb-p5', 'gr-26.0720.01-bvb-gb-p6') as $region) {
            self::assertNull($region->half);
        }
    }

    public function testAPageTwiceAsWideAsThePortraitPagesWithoutAGutterIsNoSpread(): void
    {
        $page = LayoutFixture::page('zp-lebenslauf-p2');
        $wide = new PageFragments(2 * $page->width, $page->height, $page->fragments);

        foreach (new ColumnAnalysis()->analyse([$page, $wide])[1] as $region) {
            self::assertNull($region->half);
        }
    }

    /**
     * A page whose width is not twice the width of the portrait pages is no candidate, even when it has a gutter.
     */
    public function testAGutterAloneDoesNotMakeASpread(): void
    {
        $regions = $this->analyseWithPortraitPages(500.0, 1262.0, 'gr-26.0720.01-bvb-gb-p5');

        foreach ($regions as $region) {
            self::assertNull($region->half);
        }
    }

    /**
     * @param list<Region> $regions
     *
     * @return list<Region>
     */
    private function findTextColumnsOf(array $regions, string $half): array
    {
        return array_values(array_filter($regions, static fn(Region $region): bool => $region->half === $half && $region->kind === RegionKind::TextColumns));
    }

    /**
     * Two columns of text lines (14 px apart, one blank line between the paragraphs) on one page.
     *
     * @param list<int> $linesOfLeft the lines of each paragraph of the left column
     * @param list<int> $linesOfRight the lines of each paragraph of the right column
     *
     * @return list<Region>
     */
    private function analyseColumnsOfParagraphs(array $linesOfLeft, array $linesOfRight): array
    {
        $fragments = [];

        foreach ([[100.0, $linesOfLeft], [478.0, $linesOfRight]] as [$left, $paragraphs]) {
            $top = 100.0;

            foreach ($paragraphs as $lines) {
                for ($line = 0; $line < $lines; ++$line) {
                    $fragments[] = new TextFragment('Lorem ipsum dolor sit amet consectetur adipiscing elit sed do', false, false, $top, $left, $left + 330.0, 10.0, 10.0, false);
                    $top += 14.0;
                }

                $top += 14.0;
            }
        }

        return new ColumnAnalysis()->analyse([new PageFragments(892.0, 1262.0, $fragments)])[0];
    }

    /**
     * @return list<Region> the regions of the first page; further names are further pages of the same document
     */
    private function analyse(string ...$names): array
    {
        $pages = array_map(LayoutFixture::page(...), $names);

        return new ColumnAnalysis()->analyse($pages)[0];
    }

    /**
     * Like analyse(), with portrait pages of the document before the fixtures (the pages are the sizes recorded in the
     * corpus; the analysis only needs their size to know what a spread of this document looks like).
     *
     * @return list<Region> the regions of the first fixture
     */
    private function analyseWithPortraitPages(float $width, float $height, string ...$names): array
    {
        $portraitPages = [new PageFragments($width, $height, []), new PageFragments($width, $height, [])];
        $pages = [...$portraitPages, ...array_map(LayoutFixture::page(...), $names)];

        return new ColumnAnalysis()->analyse($pages)[count($portraitPages)];
    }
}
