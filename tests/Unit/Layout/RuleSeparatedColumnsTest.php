<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\RuledGridRefiner;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\TextFragment;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

/**
 * Columns that only a drawn vertical rule separates, without a band that the column analysis found.
 */
final class RuleSeparatedColumnsTest extends TestCase
{
    private const float RULE_X = 300.0;

    /**
     * 26.0645.01, page 42: the German and French agreement side by side, with a rule between them and no other rule.
     */
    public function testBilingualColumnsBesideARuleBecomeOneRegionOfTextCells(): void
    {
        $region = $this->findTheOnlyRuledRegion('gr-26.0645.01-p42', 'gr-26.0645.01-page-42');

        self::assertSame([109.0, 454.0], array_map(static fn(array $column): float => round($column['left']), $region->columns));
        self::assertSame([], $region->rowBoundaries);
        self::assertGreaterThan(900.0, $region->bottom - $region->top);
    }

    /**
     * Page 47 of the same document: the left column has a heading right below a sentence, so not every paragraph start
     * has a counterpart (7 and 8 starts, 6 on the same rows).
     */
    public function testAColumnWithFewStartsOutOfLineIsStillACellColumn(): void
    {
        $region = $this->findTheOnlyRuledRegion('gr-26.0645.01-p47', 'gr-26.0645.01-page-47');

        self::assertCount(2, $region->columns);
    }

    /**
     * 24.1391.01, page 13: a framed table "Geltendes Recht | Neue Regelung" that the column analysis finds no band for.
     */
    public function testAFramedTableWithoutABandBecomesARegionOfTextCellsWithItsRowRules(): void
    {
        $region = $this->findTheOnlyRuledRegion('gr-24.1391.01-p13', 'gr-24.1391.01-page-13');

        self::assertCount(2, $region->columns);
        self::assertGreaterThanOrEqual(2, count($region->rowBoundaries));
    }

    /**
     * 23.5237.03, page 12: a framed table whose line "Anspruch auch für steuerbefreite juristische " reaches over the
     * right border with the space at its end.
     */
    public function testASpaceAtTheEndOfALineMayReachOverTheBorder(): void
    {
        $page = LayoutFixture::page('gr-23.5237.03-synopse-p12');
        $regions = (new ColumnAnalysis())->analyse([$page])[0];
        $grids = array_values(array_filter((new RuledGridRefiner())->refine($page, $regions, $this->rulesOf('gr-23.5237.03-synopse-page-12')), static fn(Region $region): bool => $region->isRuledGrid));

        self::assertSame([105, 652], array_map(static fn(Region $region): int => (int) $region->top, $grids));
    }

    public function testWithoutItsVerticalRuleNothingChanges(): void
    {
        $page = LayoutFixture::page('gr-26.0645.01-p42');
        $regions = (new ColumnAnalysis())->analyse([$page])[0];
        $rules = $this->rulesOf('gr-26.0645.01-page-42');
        $horizontal = new PageRules($rules->pageHeight, array_values(array_filter($rules->lines, static fn(RuledLine $line): bool => $line->isHorizontal)));

        self::assertEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $horizontal));
    }

    public function testFlowingTextBesideASeparatorRuleStaysText(): void
    {
        // An interview or a news page: the lines of both columns stand on one grid, the paragraphs end wherever they
        // happen to fall.
        $page = $this->pageOfTwoColumns([5, 7, 4, 6, 5, 3], [8, 3, 7, 5, 4, 3]);
        $regions = (new ColumnAnalysis())->analyse([$page])[0];

        self::assertEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $this->ruleBetweenTheColumns()));
    }

    public function testParagraphsOnTheSameRowsBesideARuleAreCells(): void
    {
        $page = $this->pageOfTwoColumns([4, 4, 4, 4, 4, 4], [4, 4, 4, 4, 4, 4]);
        $regions = (new ColumnAnalysis())->analyse([$page])[0];

        $refined = (new RuledGridRefiner())->refine($page, $regions, $this->ruleBetweenTheColumns());

        self::assertSame([RegionKind::TextCells], array_map(static fn(Region $region): RegionKind => $region->kind, $refined));
        self::assertTrue($refined[0]->isRuledGrid);
    }

    public function testAmountsOnTheSameRowsBesideARuleStayAsTheyAre(): void
    {
        $page = $this->pageOfTwoColumns([4, 4, 4, 4, 4, 4], [4, 4, 4, 4, 4, 4], '1’250’000');
        $regions = (new ColumnAnalysis())->analyse([$page])[0];

        self::assertEquals($regions, (new RuledGridRefiner())->refine($page, $regions, $this->ruleBetweenTheColumns()));
    }

    /**
     * Two columns of paragraphs of the given numbers of lines, one empty line between two paragraphs.
     *
     * @param list<int> $leftLines
     * @param list<int> $rightLines
     */
    private function pageOfTwoColumns(array $leftLines, array $rightLines, ?string $rightText = null): PageFragments
    {
        $fragments = [];

        foreach ([[100.0, $leftLines, null], [320.0, $rightLines, $rightText]] as [$left, $paragraphs, $text]) {
            $top = 120.0;

            foreach ($paragraphs as $lines) {
                for ($line = 0; $line < $lines; ++$line) {
                    $fragments[] = new TextFragment($text ?? 'ein Satz im Absatz', false, false, $top, $left, $left + 180.0, 15.0, 11.0, false, false);
                    $top += 17.0;
                }

                $top += 17.0;
            }
        }

        return new PageFragments(600.0, 892.0, $fragments);
    }

    private function ruleBetweenTheColumns(): PageRules
    {
        return new PageRules(892.0, [new RuledLine(false, self::RULE_X, 115.0, 780.0)]);
    }

    private function findTheOnlyRuledRegion(string $layout, string $drawing): Region
    {
        $page = LayoutFixture::page($layout);
        $regions = (new ColumnAnalysis())->analyse([$page])[0];
        $ruled = array_values(array_filter((new RuledGridRefiner())->refine($page, $regions, $this->rulesOf($drawing)), static fn(Region $region): bool => $region->isRuledGrid));

        self::assertCount(1, $ruled);
        self::assertSame(RegionKind::TextCells, $ruled[0]->kind);

        return $ruled[0];
    }

    private function rulesOf(string $drawing): PageRules
    {
        return (new SvgDrawingReader())->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $drawing . '.svg'));
    }
}
