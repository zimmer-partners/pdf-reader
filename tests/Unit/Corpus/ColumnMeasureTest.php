<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ColumnMeasure;
use PdfReader\Corpus\ColumnReference;
use PdfReader\Corpus\ColumnReferenceSet;
use PHPUnit\Framework\TestCase;

final class ColumnMeasureTest extends TestCase
{
    public function testAColumnCountIsRightOnlyForThatCount(): void
    {
        $page = $this->page(2, [$this->region('text-columns', 2), $this->region('single', 1)]);

        self::assertTrue($this->score('2', $page)->analysisRight);
        self::assertSame('2', $this->score('2', $page)->measured);
        self::assertFalse($this->score('1', $page)->analysisRight);
        self::assertFalse($this->score('3', $page)->analysisRight);
    }

    public function testTheMostColumnsOfTheTextRegionsCount(): void
    {
        $page = $this->page(1, [$this->region('text-columns', 2), $this->region('text-columns', 3)]);

        self::assertSame('3', $this->score('3', $page)->measured);
    }

    public function testAPageWithoutTextColumnsReadsAsTableOrOneAndBothPassEitherExpectation(): void
    {
        $tablePage = $this->page(3, [$this->region('table', 1), $this->region('single', 2)]);
        $plainPage = $this->page(1, [$this->region('single', 1), $this->region('single', 2)]);

        self::assertSame('table', $this->score('table', $tablePage)->measured);
        self::assertTrue($this->score('table', $tablePage)->analysisRight);
        self::assertTrue($this->score('table', $plainPage)->analysisRight, 'a table expects no text columns, so 1 passes');
        self::assertSame('1', $this->score('1', $plainPage)->measured);
        self::assertTrue($this->score('1', $tablePage)->analysisRight, 'a table next to text reads as one column too');
        self::assertTrue($this->score('1', $plainPage)->analysisRight);
        self::assertFalse($this->score('2', $plainPage)->analysisRight);
    }

    public function testARegionOfTextCellsCountsAsATable(): void
    {
        $page = $this->page(1, [$this->region('text-cells', 2)]);

        self::assertSame('table', $this->score('table', $page)->measured);
        self::assertTrue($this->score('table', $page)->analysisRight);
        self::assertTrue($this->score('1', $page)->analysisRight);
        self::assertFalse($this->score('2', $page)->analysisRight, 'cells of a table are no running text columns');
    }

    public function testAnUnclearRegionDoesNotChangeTheReadingOfAPageWithoutTextColumns(): void
    {
        $page = $this->page(1, [$this->region('table', 1), $this->region('unclear', 2)]);

        self::assertSame('table', $this->score('table', $page)->measured);
        self::assertTrue($this->score('table', $page)->analysisRight);
        self::assertTrue($this->score('1', $page)->analysisRight);
        self::assertFalse($this->score('2', $page)->analysisRight);
    }

    public function testTextColumnsWinOverAnUnclearRegion(): void
    {
        $page = $this->page(2, [$this->region('text-columns', 2), $this->region('unclear', 1)]);

        self::assertSame('2', $this->score('2', $page)->measured);
        self::assertTrue($this->score('2', $page)->analysisRight);
    }

    public function testATableExpectationFailsWhenTextColumnsAreFound(): void
    {
        $page = $this->page(2, [$this->region('text-columns', 2)]);

        self::assertFalse($this->score('table', $page)->analysisRight);
    }

    public function testTheSplitterIsComparedWithTheExpectedCount(): void
    {
        self::assertTrue($this->score('2', $this->page(2, []))->splitterRight);
        self::assertFalse($this->score('2', $this->page(1, []))->splitterRight);
        self::assertTrue($this->score('table', $this->page(1, []))->splitterRight);
        self::assertFalse($this->score('table', $this->page(2, []))->splitterRight);
        self::assertTrue($this->score('spread 1+2', $this->page(3, []))->splitterRight, 'a spread is compared with the sum');
        self::assertTrue($this->score('spread table+table', $this->page(2, []))->splitterRight);
    }

    public function testASpreadIsMeasuredPerHalf(): void
    {
        $page = $this->page(3, [$this->region('text-columns', 1, 'left'), $this->region('text-columns', 2, 'right')]);

        self::assertSame('spread 1+2', $this->score('spread 1+2', $page)->measured);
        self::assertTrue($this->score('spread 1+2', $page)->analysisRight);
        self::assertFalse($this->score('spread 2+2', $page)->analysisRight);
        self::assertFalse($this->score('3', $page)->analysisRight, 'a spread is not an ordinary page');
    }

    public function testASpreadHalfOfTablesAndPlainTextPassesATableExpectation(): void
    {
        $page = $this->page(2, [$this->region('table', 1, 'left'), $this->region('single', 1, 'right')]);

        self::assertSame('spread table+1', $this->score('spread table+table', $page)->measured);
        self::assertTrue($this->score('spread table+table', $page)->analysisRight);
    }

    public function testASpreadThatTheAnalysisDoesNotSeeIsWrong(): void
    {
        $page = $this->page(2, [$this->region('text-columns', 2)]);

        self::assertFalse($this->score('spread 1+1', $page)->analysisRight);
    }

    public function testAMissingPageIsWrongForBoth(): void
    {
        $score = $this->score('1', null);

        self::assertFalse($score->analysisRight);
        self::assertFalse($score->splitterRight);
    }

    /**
     * @param array{splitterColumns: int, regions: list<array{kind: string, half: string|null, columns: list<mixed>}>}|null $page
     */
    private function score(string $expected, ?array $page): \PdfReader\Corpus\ColumnScore
    {
        $file = tempnam(sys_get_temp_dir(), 'cols');
        self::assertNotFalse($file);
        file_put_contents($file, "doc\t1\t" . $expected . "\tnote\n");
        $reference = ColumnReferenceSet::fromFile($file)[0];
        unlink($file);

        self::assertInstanceOf(ColumnReference::class, $reference);

        return (new ColumnMeasure())->score($reference, $page);
    }

    /**
     * @param list<array{kind: string, half: string|null, columns: list<mixed>}> $regions
     *
     * @return array{splitterColumns: int, regions: list<array{kind: string, half: string|null, columns: list<mixed>}>}
     */
    private function page(int $splitterColumns, array $regions): array
    {
        return ['splitterColumns' => $splitterColumns, 'regions' => $regions];
    }

    /**
     * @return array{kind: string, half: string|null, columns: list<mixed>}
     */
    private function region(string $kind, int $columns, ?string $half = null): array
    {
        return ['kind' => $kind, 'half' => $half, 'columns' => array_fill(0, $columns, [0.0, 10.0])];
    }
}
