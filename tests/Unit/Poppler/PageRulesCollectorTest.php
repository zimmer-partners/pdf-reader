<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Poppler\DrawnPagesOfAPdf;
use PdfReader\Poppler\PageRulesCollector;
use PdfReader\Poppler\TimeBudget;
use PHPUnit\Framework\TestCase;

final class PageRulesCollectorTest extends TestCase
{
    private float $now = 1000.0;

    /** @var list<array{int, int}> page number and time limit of every drawing */
    private array $drawn = [];

    private DrawnPagesOfAPdf $drawnPages;

    protected function setUp(): void
    {
        $this->drawnPages = DrawnPagesOfAPdf::of('%PDF-');
    }

    public function testDrawsExactlyTheAskedPagesAndReturnsTheirRulesByIndex(): void
    {
        $rules = $this->collector()->collect([2, 4]);

        self::assertIsArray($rules);
        self::assertSame([2, 4], array_keys($rules));
        self::assertSame([[3, 5], [5, 5]], $this->drawn);
        self::assertCount(1, $rules[2]->lines);
    }

    public function testGivesNoPageRulesWhenOnePageCannotBeDrawn(): void
    {
        $result = $this->collector(failingPage: 5)->collect([2, 4]);

        self::assertEquals(RulesShortfall::ofThisReading('page 5: pdftocairo failed'), $result);
    }

    public function testGivesNoRulesAndDrawsNothingMoreOnceTheTimeForRulesIsUsedUp(): void
    {
        $result = $this->collector(secondsPerPage: 8.0, rulesBudgetSeconds: 10)->collect([0, 1, 2]);

        self::assertEquals(RulesShortfall::ofThisReading('the time for the drawn rules is used up before page 3'), $result);
        self::assertSame([[1, 5], [2, 2]], $this->drawn, 'the second page only gets what is left');
    }

    public function testStaysWithinTheBudgetOfTheConversion(): void
    {
        $result = $this->collector(conversionBudgetSeconds: 3)->collect([0]);

        self::assertIsArray($result);
        self::assertSame([[1, 3]], $this->drawn);
    }

    public function testRemembersWhatItReadFromEveryDrawing(): void
    {
        $rules = $this->collector(failingPage: 5)->collect([2, 4]);

        self::assertInstanceOf(RulesShortfall::class, $rules);
        self::assertNotNull($this->drawnPages->rulesOf(2));
        self::assertNotNull($this->drawnPages->drawingOf(2));
        self::assertNull($this->drawnPages->drawingOf(4), 'the page that failed');
    }

    public function testAPageThatIsDrawnAlreadyNeedsNoTime(): void
    {
        $this->collector()->collect([2]);
        $this->drawn = [];

        $rules = $this->collector(rulesBudgetSeconds: 0)->collect([2]);

        self::assertSame([2 => $this->drawnPages->rulesOf(2)], $rules);
        self::assertSame([], $this->drawn);
    }

    private function collector(int $failingPage = 0, float $secondsPerPage = 0.0, int $rulesBudgetSeconds = 30, ?int $conversionBudgetSeconds = null): PageRulesCollector
    {
        $clock = fn(): float => $this->now;
        $draw = function (int $page, int $limit) use ($failingPage, $secondsPerPage): string {
            $this->drawn[] = [$page, $limit];
            $this->now += $secondsPerPage;

            if ($page === $failingPage) {
                throw new TextExtractionFailedException('pdftocairo failed');
            }

            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 595 842"><path d="M 10 10 L 200 10 L 200 10.5 L 10 10.5 Z"/></svg>';
        };

        return new PageRulesCollector(
            new SvgDrawingReader(),
            $draw,
            $this->drawnPages,
            5,
            TimeBudget::startingNow($rulesBudgetSeconds, $clock),
            $conversionBudgetSeconds === null ? null : TimeBudget::startingNow($conversionBudgetSeconds, $clock),
        );
    }
}
