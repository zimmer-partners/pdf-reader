<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\GridReference;
use PdfReader\Corpus\TouchedGrid;
use PdfReader\Corpus\TouchedGridReport;
use PHPUnit\Framework\TestCase;

final class TouchedGridReportTest extends TestCase
{
    public function testCountsPerStageAndListsTheGridsThatWouldChange(): void
    {
        $grids = [
            $this->grid(1, 'TableDetector', [3, 2], [3, 2]),
            $this->grid(2, 'TableDetector', [3, 2], [3, 2], words: [['a', 'b'], ['c']]),
            $this->grid(3, 'TableDetector', [3, 2], [4, 2]),
            $this->grid(4, 'TableDetector', [3, 2], [4, 2], isHalf: true, words: [['a'], []]),
            $this->grid(5, 'TableDetector', [3, 2], null),
            $this->grid(6, 'TableDetector', [3, 2], null, isHalf: true),
            // A part of a table: the reference counts the whole one.
            $this->grid(7, 'TableDetector', [3, 2], [3, 2], reference: ['table-part', 9, 2]),
            $this->grid(1, 'AmountGridTableDetector', [3, 2], [3, 2], reference: ['table', 3, 2]),
            $this->grid(2, 'AmountGridTableDetector', [3, 2], [4, 2], reference: ['table', 3, null]),
            $this->grid(3, 'AmountGridTableDetector', [3, 2], [4, 2], reference: ['table-graphic', 4, 2]),
            $this->grid(4, 'AmountGridTableDetector', [3, 2], [3, 2], reference: ['table', 5, 2]),
            $this->grid(5, 'AmountGridTableDetector', [3, 2], null, reference: ['table', 3, 2]),
            $this->grid(6, 'AmountGridTableDetector', [3, 2], null, reference: ['table', 5, 2]),
            $this->grid(7, 'AmountGridTableDetector', [3, 2], [3, 2], reference: ['table', null, null]),
            $this->grid(8, 'AmountGridTableDetector', [3, 2], [1, 2], words: [['a'], []], reference: ['table', 4, 2], tableCount: 2, isOnThePageBefore: true),
            $this->grid(9, null, null, [3, 2], reference: ['table', 3, 2], tableCount: 0, isOnThePageBefore: true),
        ];

        self::assertSame(<<<'TEXT'
            grids to look at:
            document  page  box         verdict        stage                    reference  today  tables  new               reading                             judgement                           words only new/today
            doc       2     1 2 3.5 40  -              TableDetector            -          3x2    1       3x2               same shape, other words             -                                   2/1
            doc       3     1 2 3.5 40  -              TableDetector            -          3x2    1       4x2               other shape                         -                                   0/0
            doc       4     1 2 3.5 40  -              TableDetector            -          3x2    1       4x2               half a table                        -                                   1/0
            doc       6     1 2 3.5 40  -              TableDetector            -          3x2    1       NoTextSideBySide  left, half a table                  -                                   -
            doc       2     1 2 3.5 40  table          AmountGridTableDetector  3x-        3x2    1       4x2               other shape                         only today right                    0/0
            doc       3     1 2 3.5 40  table-graphic  AmountGridTableDetector  4x2        3x2    1       4x2               other shape                         only new right                      0/0
            doc       4     1 2 3.5 40  table          AmountGridTableDetector  5x2        3x2    1       3x2               same shape                          both wrong                          0/0
            doc       5     1 2 3.5 40  table          AmountGridTableDetector  3x2        3x2    1       NoTextSideBySide  left by the rule                    left, right today                   -
            doc       6     1 2 3.5 40  table          AmountGridTableDetector  5x2        3x2    1       NoTextSideBySide  left by the rule                    left, wrong today                   -
            doc       8     1 2 3.5 40  table          AmountGridTableDetector  4x2        3x2    2       1x2               text in a table of the page before  text in a table of the page before  1/0
            doc       9     1 2 3.5 40  table          -                        3x2        -      0       3x2               text in a table of the page before  text in a table of the page before  0/0
            grids that a table of today touches or holds the text of:
            stage                    grids  same shape  same shape, other words  other shape  half a table  text in a table of the page before  left by the rule  left, half a table
            -                        1      0           0                        0            0             1                                   0                 0
            AmountGridTableDetector  8      3           0                        2            0             1                                   2                 0
            TableDetector            7      2           1                        1            1             0                                   1                 1
            all                      16     5           1                        3            1             2                                   3                 1
            judged tables among them:
            stage                    grids  both right  only today right  only new right  both wrong  left, right today  left, wrong today  text in a table of the page before
            -                        1      0           0                 0               0           0                  0                  1
            AmountGridTableDetector  7      1           1                 1               1           1                  1                  1
            all                      8      1           1                 1               1           1                  1                  2

            TEXT, (new TouchedGridReport())->render($grids));
    }

    public function testWithoutGridsNothingIsListed(): void
    {
        self::assertStringStartsWith("grids that a table of today touches or holds the text of:\n", (new TouchedGridReport())->render([]));
    }

    /**
     * @param array{int, int}|null                       $today     rows and columns, null without a table on its page
     * @param array{int, int}|null                       $new       null for a grid that the rule leaves
     * @param array{list<string>, list<string>}          $words     that only the new reading, only the tables of today hold
     * @param array{non-empty-string, ?int, ?int}|null $reference verdict, rows and columns
     */
    private function grid(int $page, ?string $stage, ?array $today, ?array $new, bool $isHalf = false, array $words = [[], []], ?array $reference = null, int $tableCount = 1, bool $isOnThePageBefore = false): TouchedGrid
    {
        $box = [1.0, 2.0, 3.5, 40.0];
        $wouldBe = $new === null ? null : [
            'rows' => $new[0], 'columns' => $new[1], 'spannedCells' => 0, 'sameWords' => !$isHalf && $words === [[], []],
            'wordsOnlyInTheGrid' => $words[0], 'wordsOnlyInTheTables' => $words[1],
        ];

        return new TouchedGrid(
            'doc',
            $page,
            $box,
            $reference === null ? null : new GridReference('doc', $page, $box, $reference[0], $reference[1], $reference[2], ''),
            $stage === null || $today === null ? null : ['stage' => $stage, 'rows' => $today[0], 'columns' => $today[1]],
            $tableCount,
            $isHalf,
            $isOnThePageBefore,
            $wouldBe,
            $new === null ? 'NoTextSideBySide' : null,
        );
    }
}
