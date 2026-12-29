<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\TextRowsOfADrawnRow;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\TestCase;

/**
 * The rows that the text shows inside one drawn row of real pages (tests/fixtures/SOURCES.md), compared with the pages by
 * eye. Whether a table asks for them is tested with the grids (DrawnGridRowsTest).
 */
final class TextRowsOfADrawnRowTest extends TestCase
{
    public function testLinesAtTheSameHeightsInEveryCellAreRows(): void
    {
        self::assertSame([
            'O(1) | constant',
            'O(logb n) | logarithmic (for any b)',
            'O(n) | linear',
            'O(n logb n) | linearithmic',
            "O(n\u{E000}2\u{E001}) | quadratic",
            "O(n\u{E000}3\u{E001}) | cubic",
            'O(cn) | exponential (for any c)',
        ], $this->rowsIn('thinkpython', 225, 0, 1));
    }

    public function testTheRowsOfBothTablesOfAPageWithFewLinesAcross(): void
    {
        self::assertSame([
            'OverFeat [40] (ILSVRC’13) | 30.0 | 29.9',
            'GoogLeNet [44] (ILSVRC’14) | - | 26.7',
            'VGG [41] (ILSVRC’14) | 26.9 | 25.3',
        ], $this->rowsIn('arxiv-resnet', 12, 0, 2));
        self::assertSame(['ours (ILSVRC’15) | 8.9 | 9.0'], $this->rowsIn('arxiv-resnet', 12, 0, 3));
        self::assertSame([
            'VGG’s [41] | VGG-16 | 1-crop | 33.1 [41]',
            'RPN | ResNet-101 | 1-crop | 13.3',
            'RPN | ResNet-101 | dense | 11.7',
        ], $this->rowsIn('arxiv-resnet', 12, 1, 1));
        self::assertSame([
            'RPN | ResNet-101 | dense | ResNet-101 | 14.4',
            'RPN+RCNN | ResNet-101 | dense | ResNet-101 | 10.6',
            'RPN+RCNN | ensemble | dense | ensemble | 8.9',
        ], $this->rowsIn('arxiv-resnet', 12, 1, 2));
    }

    /**
     * The rule of the text cells: the titles of the paragraph stand closer to it than a gap between rows, and a subitem
     * that only one column has goes on the cell above it.
     */
    public function testAGapInAllCellsAtOncePartsTheParagraphsOfASynopsis(): void
    {
        $rows = TextRowsOfADrawnRow::split(array_values(DrawnPageFixture::linesByDrawnRow('gr-23.5237.03', 13, 1)[1]));

        self::assertSame([[4, 4], [2, 4], [4, 7]], array_map(static fn(array $row): array => array_map(count(...), array_values($row)), $rows));
        self::assertStringStartsWith('§ 5e (neu)', $rows[0][0][0]->text);
        self::assertStringStartsWith('a) an Personalaufwendungen', $rows[1][0][0]->text);
        self::assertStringStartsWith('b) an Abschreibungen', $rows[2][0][0]->text);
        self::assertStringStartsWith('b) an Abschreibungen', $rows[2][1][0]->text);
        self::assertStringStartsWith('c) an Aufwendungen', $rows[2][1][5]->text);
    }

    public function testACellWithFewerLinesThanItsNeighbourAndNoGapInBothIsOneRow(): void
    {
        $linesOfCells = array_values(DrawnPageFixture::linesByDrawnRow('bt-drs-19-25160', 131, 0)[3]);

        self::assertSame([2, 3], array_map(count(...), $linesOfCells));
        self::assertSame([$linesOfCells], TextRowsOfADrawnRow::split($linesOfCells));
    }

    public function testTheParagraphsOfASingleCellAreNoRows(): void
    {
        $linesOfCells = [1 => array_values(DrawnPageFixture::linesByDrawnRow('gr-23.5237.03', 13, 1)[1])[1]];

        self::assertFalse(TextRowsOfADrawnRow::hasLinesSideBySide($linesOfCells));
        self::assertSame([$linesOfCells], TextRowsOfADrawnRow::split($linesOfCells));
    }

    public function testAsManyLinesAtOtherHeightsAreNoRows(): void
    {
        $linesOfCells = array_values(DrawnPageFixture::linesByDrawnRow('bt-drs-19-25160', 131, 0)[5]);
        $lowerLines = array_map(static fn(LayoutLine $line): LayoutLine => new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top + 5.0, $line->left, $line->right, $line->height, $line->runs), $linesOfCells[1]);

        self::assertCount(2, TextRowsOfADrawnRow::split($linesOfCells));
        self::assertCount(1, TextRowsOfADrawnRow::split([$linesOfCells[0], $lowerLines]));
    }

    /**
     * @return list<string> the rows as text, with " | " between their cells
     */
    private function rowsIn(string $document, int $page, int $grid, int $drawnRow): array
    {
        return array_map(
            static fn(array $row): string => implode(' | ', array_map(static fn(array $lines): string => implode(' / ', array_column($lines, 'text')), $row)),
            TextRowsOfADrawnRow::split(array_values(DrawnPageFixture::linesByDrawnRow($document, $page, $grid)[$drawnRow])),
        );
    }
}
