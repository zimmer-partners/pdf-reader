<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\DrawnGridCell;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\RunPiece;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Structure\DrawnGridText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A made-up grid of two rows: three cells above (100 to 200, 200 to 300, 300 to 400) and one below over the first two
 * columns; the place under the third cell is no cell.
 */
final class DrawnGridTextTest extends TestCase
{
    public function testAPieceBelongsToTheCellThatHoldsItsCentre(): void
    {
        $line = $this->line(110.0, new LayoutRun('beside', 10.0, 60.0, false), new LayoutRun('left', 90.0, 150.0, false), new LayoutRun('right', 310.0, 360.0, false));

        self::assertSame([['left'], ['right'], ['beside']], $this->textsOf($line, [0, 2]));
    }

    public function testATextOverTheSideOfACellIsCutThere(): void
    {
        $line = $this->line(110.0, new LayoutRun('first second', 140.0, 260.0, false));

        self::assertSame([['first'], ['second'], []], $this->textsOf($line, [0, 1]));
    }

    /**
     * @return iterable<string, array{list<LayoutRun>, list<string>, list<string>}> the pieces of a line, and the texts of the
     *         second and of the third cell
     */
    public static function provideTwoNumbersInACell(): iterable
    {
        $second = new LayoutRun("17’020", 340.0, 390.0, false);

        yield 'the first reaches over the left side' => [[new LayoutRun("19'150", 295.0, 340.0, false), $second], ["19'150"], ["17’020"]];
        yield 'the first begins at the side' => [[new LayoutRun("19'150", 300.0, 340.0, false), $second], [], ["19'150", "17’020"]];
        yield 'the cell at the left has text' => [[new LayoutRun('5', 220.0, 230.0, false), new LayoutRun("19'150", 295.0, 340.0, false), $second], ['5'], ["19'150", "17’020"]];
        yield 'one number alone' => [[new LayoutRun("19'150", 295.0, 340.0, false)], [], ["19'150"]];
        yield 'the number of a clause' => [[new LayoutRun('1', 298.0, 304.0, false), new LayoutRun('Der Kanton', 304.0, 390.0, false)], [], ['1', 'Der Kanton']];
        yield 'a text before a number' => [[new LayoutRun('rund', 295.0, 340.0, false), $second], [], ['rund', "17’020"]];
    }

    /**
     * @param list<LayoutRun> $runs
     * @param list<string>    $inTheSecond
     * @param list<string>    $inTheThird
     */
    #[DataProvider('provideTwoNumbersInACell')]
    public function testTheFirstOfTwoNumbersBelongsToTheEmptyCellThatItReachesInto(array $runs, array $inTheSecond, array $inTheThird): void
    {
        $cells = new DrawnGridText($this->grid())->partByCell($this->line(110.0, ...$runs))['cells'];

        self::assertSame([$inTheSecond, $inTheThird], array_map(static fn(int $position): array => array_column($cells[$position] ?? [], 'text'), [1, 2]));
    }

    public function testATextOverASideOfAnotherRowIsNotCut(): void
    {
        $line = $this->line(160.0, new LayoutRun('first second', 140.0, 260.0, false));

        self::assertSame([['first second'], []], $this->textsOf($line, [3]));
    }

    public function testALabelThatBeginsOnTheFrameIsNotCut(): void
    {
        $line = $this->line(110.0, new LayoutRun('5 min Basel', 80.0, 190.0, false));

        self::assertSame([['5 min Basel'], []], $this->textsOf($line, [0]));
    }

    public function testTextAboveTheGridAndInAPlaceWithoutACellStandsOutside(): void
    {
        self::assertSame([['above']], $this->textsOf($this->line(80.0, new LayoutRun('above', 110.0, 160.0, false)), []));
        self::assertSame([['no cell']], $this->textsOf($this->line(160.0, new LayoutRun('no cell', 310.0, 360.0, false)), []));
    }

    public function testThePiecesOfACutTextKeepTheirEmphasis(): void
    {
        $parts = [new EmphasisPart('first', true, false), new EmphasisPart(' second', false, true)];
        $pieces = new DrawnGridText($this->grid())->partByCell($this->line(110.0, new LayoutRun('first second', 140.0, 260.0, false, parts: $parts)))['cells'];

        self::assertSame([true, false], [$pieces[0][0]->bold, $pieces[0][0]->italic]);
        self::assertSame([false, true], [$pieces[1][0]->bold, $pieces[1][0]->italic]);
    }

    public function testABlankBeforeATextThatReachesOverTheSideCutsNoWordOff(): void
    {
        // de-kindergeld-form, page 2: the box of the text begins with four blanks, in the cell to the left.
        $line = $this->line(110.0, new LayoutRun('Ich bestätige die', 185.0, 285.0, false, pieces: [new RunPiece('Ich bestätige die', 185.0, 285.0, '    Ich bestätige die ')]));

        self::assertSame([['Ich bestätige die'], []], $this->textsOf($line, [1]));
    }

    public function testATextThatALetterOfReachesOverTheSideStaysWhole(): void
    {
        $line = $this->line(110.0, new LayoutRun('a) an Aufwendungen', 196.0, 290.0, false));

        self::assertSame([['a) an Aufwendungen'], []], $this->textsOf($line, [1]));
    }

    public function testPiecesThatTouchArePartedAtTheSideBetweenThem(): void
    {
        // gr-23.5237.03, page 13: the raised number of the clause on the right touches the end of the line on the left.
        $pieces = [new RunPiece('Beiträge gemäss § 5d ge-', 105.0, 198.0), new RunPiece('1', 201.0, 205.0, isRaisedNumber: true)];
        $line = $this->line(110.0, new LayoutRun('Beiträge gemäss § 5d ge-1', 105.0, 205.0, false, pieces: $pieces));

        self::assertSame([['Beiträge gemäss § 5d ge-'], ['1'], []], $this->textsOf($line, [0, 1]));
        self::assertTrue(new DrawnGridText($this->grid())->partByCell($line)['cells'][1][0]->beginsWithARaisedNumber());
    }

    public function testAFootnoteMarkerIsCutOffWhole(): void
    {
        $marker = FootnoteMarker::encode(3);
        $pieces = [new RunPiece('zweiter Absatz', 110.0, 198.0), new RunPiece($marker, 202.0, 206.0, '3')];

        self::assertSame([['zweiter Absatz'], [$marker], []], $this->textsOf($this->line(110.0, new LayoutRun('zweiter Absatz' . $marker, 110.0, 206.0, false, pieces: $pieces)), [0, 1]));
    }

    public function testARunWithARewrittenMarkerIsStillCutBetweenItsPieces(): void
    {
        $pieces = [new RunPiece('Absatz', 110.0, 198.0), new RunPiece(FootnoteMarker::encode(3), 202.0, 206.0, '3')];
        $run = new LayoutRun('Absatz' . FootnoteMarker::encode(3), 110.0, 206.0, false, pieces: $pieces)
            ->withRewrittenText(static fn(string $text): string => str_replace(FootnoteMarker::encode(3), FootnoteMarker::encode(12), $text));

        self::assertSame([['Absatz'], [FootnoteMarker::encode(12)], []], $this->textsOf($this->line(110.0, $run), [0, 1]));
    }

    /**
     * @return iterable<string, array{LayoutRun, float, bool}> a text, the height of its line, and whether a side is unclear
     */
    public static function provideTextsOverTheSide(): iterable
    {
        // The gap stands from 193 to 199 in the first text, from 189 to 195 in the second and from 217 to 222 in the third.
        yield 'a side in the gap' => [new LayoutRun('Aufwand Personal', 110.0, 284.0, false), 110.0, false];
        yield 'a side beside the gap' => [new LayoutRun('Aufwand Personal', 106.0, 280.0, false), 110.0, false];
        yield 'a side in the middle of a word' => [new LayoutRun('Aufwand Personal', 150.0, 290.0, false), 110.0, true];
        yield 'a single word' => [new LayoutRun('Personalaufwand', 150.0, 290.0, false), 110.0, false];
        yield 'a side of another row' => [new LayoutRun('Aufwand Personal', 150.0, 290.0, false), 160.0, false];
        yield 'a last word that ends right behind the side' => [new LayoutRun('der Aufwand', 110.0, 203.0, false), 110.0, false];
        yield 'a last word that reaches far over the side' => [new LayoutRun('der Aufwand', 135.0, 225.0, false), 110.0, true];
        yield 'pieces that touch beside the side' => [new LayoutRun('Beiträge1', 105.0, 205.0, false, pieces: [new RunPiece('Beiträge', 105.0, 202.0), new RunPiece('1', 202.0, 205.0, isRaisedNumber: true)]), 110.0, false];
    }

    #[DataProvider('provideTextsOverTheSide')]
    public function testASideIsUnclearFurtherFromEveryGapThanTheGapIsWide(LayoutRun $run, float $top, bool $isUnclear): void
    {
        self::assertSame($isUnclear, new DrawnGridText($this->grid())->hasAnUnclearSideInTheLine($this->line($top, $run)));
    }

    public function testTheCellsRightOfACellShareItsSide(): void
    {
        $grid = $this->grid();
        $text = new DrawnGridText($grid);

        self::assertSame([1], $text->findCellsRightOf($grid->cells[0]));
        self::assertSame([], $text->findCellsRightOf($grid->cells[2]));
        self::assertSame([], $text->findCellsRightOf($grid->cells[3]));
    }

    /**
     * @param list<int> $positions of the cells that hold text
     *
     * @return list<list<string>> the texts of these cells and last the texts outside
     */
    private function textsOf(LayoutLine $line, array $positions): array
    {
        $parted = new DrawnGridText($this->grid())->partByCell($line);
        $textOf = static fn(LayoutRun $run): string => $run->text;
        self::assertSame($positions, array_keys($parted['cells']));

        return [...array_values(array_map(static fn(array $runs): array => array_map($textOf, $runs), $parted['cells'])), array_map($textOf, $parted['outside'])];
    }

    private function line(float $top, LayoutRun ...$runs): LayoutLine
    {
        $runs = array_values($runs);

        return new LayoutLine(implode(' ', array_column($runs, 'text')), 12.0, false, $top, $runs[0]->left, $runs[count($runs) - 1]->right, 15.0, $runs);
    }

    private function grid(): DrawnGrid
    {
        $cells = [new DrawnGridCell(0, 0, 1, 1, true), new DrawnGridCell(0, 1, 1, 1, true), new DrawnGridCell(0, 2, 1, 1, true), new DrawnGridCell(1, 0, 1, 2, true)];

        return new DrawnGrid(0, [100.0, 200.0, 300.0, 400.0], [100.0, 150.0, 200.0], $cells, false, false, 600.0, 900.0);
    }
}
