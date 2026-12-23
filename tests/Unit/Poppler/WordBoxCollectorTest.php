<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Layout\WordBoxShortfall;
use PdfReader\Poppler\ProcessRunner;
use PdfReader\Poppler\WordBoxCollector;
use PHPUnit\Framework\TestCase;

final class WordBoxCollectorTest extends TestCase
{
    /** @var list<array{int, int}> first and last page number (from 1) of every call */
    private array $calls = [];

    public function testReadsPagesAFewPagesApartInOneCallAndLeavesOutThePagesBetween(): void
    {
        $scan = $this->collect([0, 1, 4]);

        self::assertSame([[1, 5]], $this->calls);
        self::assertSame([0 => 'page1', 1 => 'page2', 4 => 'page5'], $this->wordsByPageIndex($scan));
        self::assertSame([], $scan->shortfallsByPageIndex);
    }

    public function testReadsPagesWithMoreThanTwoPagesBetweenThemInCallsOfTheirOwn(): void
    {
        $scan = $this->collect([0, 4, 13]);

        self::assertSame([[1, 1], [5, 5], [14, 14]], $this->calls);
        self::assertSame([0 => 'page1', 4 => 'page5', 13 => 'page14'], $this->wordsByPageIndex($scan));
    }

    public function testSortsTheAskedPagesAndReadsEachOnce(): void
    {
        $scan = $this->collect([9, 0, 1, 9]);

        self::assertSame([[1, 2], [10, 10]], $this->calls);
        self::assertSame([0 => 'page1', 1 => 'page2', 9 => 'page10'], $this->wordsByPageIndex($scan));
    }

    public function testReadsAtMostFortyPagesInOneCall(): void
    {
        $scan = $this->collect(range(0, 99));

        self::assertSame([[1, 40], [41, 80], [81, 100]], $this->calls);
        self::assertCount(100, $scan->boxesByPageIndex);
    }

    public function testCountsThePagesReadAlongAmongThePagesOfACall(): void
    {
        $this->collect(range(0, 60, 3));

        self::assertSame([[1, 40], [43, 61]], $this->calls);
    }

    public function testHalvesARangeOverTheOutputLimitUntilItFits(): void
    {
        $scan = $this->collect(range(0, 7), fn(int $first, int $last): string => $last - $first >= 2
            ? throw $this->tooMuchOutput()
            : $this->answer($first, $last));

        self::assertSame([[1, 8], [1, 4], [1, 2], [3, 4], [5, 8], [5, 6], [7, 8]], $this->calls);
        self::assertSame(range(0, 7), array_keys($scan->boxesByPageIndex));
        self::assertSame([], $scan->shortfallsByPageIndex);
    }

    public function testASinglePageOverTheOutputLimitIsAShortfallOnEveryReadingAndCostsNoOtherPage(): void
    {
        $scan = $this->collect([0, 1, 2, 9], fn(int $first, int $last): string => $first <= 2 && $last >= 2
            ? throw $this->tooMuchOutput()
            : $this->answer($first, $last));

        self::assertSame([0, 2, 9], array_keys($scan->boxesByPageIndex));
        self::assertEquals([1 => WordBoxShortfall::onEveryReading('pdftotext wrote too much')], $scan->shortfallsByPageIndex);
    }

    public function testAFailedCallIsAShortfallOfThisReadingForItsRangeAndAllLaterOnes(): void
    {
        $scan = $this->collect([0, 10, 11, 20], fn(int $first, int $last): string => $first === 11
            ? throw new TextExtractionFailedException('pdftotext timed out')
            : $this->answer($first, $last));

        self::assertSame([[1, 1], [11, 12]], $this->calls, 'no call after the failed one');
        self::assertSame([0 => 'page1'], $this->wordsByPageIndex($scan));
        $shortfall = WordBoxShortfall::ofThisReading('pdftotext timed out');
        self::assertEquals([10 => $shortfall, 11 => $shortfall, 20 => $shortfall], $scan->shortfallsByPageIndex);
    }

    public function testAnUnexpectedErrorIsAShortfallOfThisReadingAndDoesNotLeaveTheCollector(): void
    {
        $scan = $this->collect([0, 10, 20], fn(int $first, int $last): string => $first === 11
            ? throw new \TypeError('Argument #1 must be of type int, called in /srv/app/src/Reader.php on line 12')
            : $this->answer($first, $last));

        self::assertSame([[1, 1], [11, 11]], $this->calls, 'no call after the failed one');
        self::assertSame([0 => 'page1'], $this->wordsByPageIndex($scan));
        $shortfall = WordBoxShortfall::ofThisReading('unexpected TypeError');
        self::assertEquals([10 => $shortfall, 20 => $shortfall], $scan->shortfallsByPageIndex);
    }

    public function testAFailedCallAfterAHalvingKeepsTheHalfThatWasRead(): void
    {
        $scan = $this->collect([0, 1, 2, 3], fn(int $first, int $last): string => match ([$first, $last]) {
            [1, 4] => throw $this->tooMuchOutput(),
            [3, 4] => throw new TextExtractionFailedException('pdftotext timed out'),
            default => $this->answer($first, $last),
        });

        self::assertSame([0, 1], array_keys($scan->boxesByPageIndex));
        self::assertSame([2, 3], array_keys($scan->shortfallsByPageIndex));
        self::assertFalse($scan->shortfallsByPageIndex[2]->isSameOnEveryReading);
    }

    public function testAPageMissingFromAReadableAnswerIsAShortfallOnEveryReading(): void
    {
        $scan = $this->collect([0, 1, 2], fn(int $first, int $last): string => str_replace('xMin="2"', 'xMin="?"', $this->answer($first, $last)));

        self::assertSame([[1, 3]], $this->calls);
        self::assertSame([0, 2], array_keys($scan->boxesByPageIndex));
        self::assertEquals([1 => WordBoxShortfall::onEveryReading('the word boxes of pdftotext cannot be read')], $scan->shortfallsByPageIndex);
    }

    public function testHalvesARangeWithADamagedAnswerDownToTheDamagedPage(): void
    {
        $scan = $this->collect([0, 1, 2, 3], fn(int $first, int $last): string => $first <= 2 && $last >= 2
            ? substr($this->answer($first, $last), 0, -10)
            : $this->answer($first, $last));

        self::assertSame([[1, 4], [1, 2], [1, 1], [2, 2], [3, 4]], $this->calls);
        self::assertSame([0 => 'page1', 2 => 'page3', 3 => 'page4'], $this->wordsByPageIndex($scan));
        self::assertEquals([1 => WordBoxShortfall::onEveryReading('the word boxes of pdftotext cannot be read')], $scan->shortfallsByPageIndex);
    }

    public function testAPageWithoutTextCountsAsRead(): void
    {
        $scan = $this->collect([0], static fn(): string => '<html><page width="595" height="842"></page></html>');

        self::assertSame([], $scan->boxesByPageIndex[0]->lines);
        self::assertSame([], $scan->shortfallsByPageIndex);
    }

    public function testMakesNoCallWhenNoPageIsAsked(): void
    {
        $scan = $this->collect([]);

        self::assertSame([], $this->calls);
        self::assertSame([], $scan->boxesByPageIndex);
        self::assertSame([], $scan->shortfallsByPageIndex);
    }

    /**
     * @param list<int> $pageIndexes
     * @param (\Closure(int, int): string)|null $answer in place of pdftotext; without it every page is answered
     */
    private function collect(array $pageIndexes, ?\Closure $answer = null): WordBoxScan
    {
        $answer ??= $this->answer(...);

        return new WordBoxCollector(new WordBoxReader(), function (int $firstPage, int $lastPage) use ($answer): string {
            $this->calls[] = [$firstPage, $lastPage];

            return $answer($firstPage, $lastPage);
        })->collect($pageIndexes);
    }

    /**
     * An answer of pdftotext whose pages hold one word each, "page3" at the left edge 3 for the third page.
     */
    private function answer(int $firstPage, int $lastPage): string
    {
        $pages = array_map(static function (int $page): string {
            $box = sprintf('xMin="%d" yMin="10" xMax="200" yMax="20"', $page);

            return "<page><line $box><word $box>page$page</word></line></page>";
        }, range($firstPage, $lastPage));

        return '<html>' . implode('', $pages) . '</html>';
    }

    private function tooMuchOutput(): TextExtractionFailedException
    {
        return new TextExtractionFailedException('pdftotext wrote too much', ProcessRunner::TOO_MUCH_OUTPUT_CODE);
    }

    /**
     * @return array<int, string>
     */
    private function wordsByPageIndex(WordBoxScan $scan): array
    {
        return array_map(static fn($page): string => $page->lines[0]->words[0]->text, $scan->boxesByPageIndex);
    }
}
