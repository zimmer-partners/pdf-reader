<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\MeasuredRows;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class MeasuredRowsTest extends TestCase
{
    public function testAHeadlineCrossingTheGutterOfASpreadDoesNotMoveTheRightPageIntoTheLeftHalf(): void
    {
        $fragments = [$this->fragment('Headline across', 20, 100, 700)];

        for ($line = 0; $line < 20; ++$line) {
            $fragments[] = $this->fragment("Left text line {$line}", 50 + $line * 15, 50, 450);
            $fragments[] = $this->fragment("R{$line}", 50 + $line * 15, 550, 600);
        }

        $pages = [$this->portraitPage(), $this->portraitPage(), new PageFragments(1000.0, 700.0, $fragments)];

        $rows = MeasuredRows::of($pages[2], new ColumnAnalysis()->analyse($pages)[2]);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertSame(['Headline across', 'Left text line 0', 'Left text line 1'], array_slice($texts, 0, 3));
        self::assertSame(21, array_search('R0', $texts, true), 'the right page follows the whole left page');
        self::assertCount(41, $texts);
    }

    public function testATallHeadingDirectlyAboveAColumnBandDoesNotTakeTheFirstRowOfTheBand(): void
    {
        $pages = [$this->pageWithBand(true), $this->pageWithBand(false), $this->pageWithBand(false)];

        $rows = MeasuredRows::of($pages[0], new ColumnAnalysis()->analyse($pages)[0]);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertSame('Big heading', $texts[0]);
        self::assertSame('left column running text words 0', $texts[1]);
        self::assertSame('left column running text words 24', $texts[25]);
        self::assertSame('right column running text more 0', $texts[26]);
    }

    public function testASparseLastColumnOfATableStaysInItsRows(): void
    {
        $fragments = [];

        for ($row = 0; $row < 8; ++$row) {
            $top = 100 + $row * 15;
            array_push($fragments, $this->fragment("Posten {$row}", $top, 50, 200), $this->fragment("1'234", $top, 260, 300), $this->fragment("2'345", $top, 340, 380));

            if ($row % 3 === 0) {
                $fragments[] = $this->fragment("Bemerkung {$row}", $top, 420, 520);
            }
        }

        $regions = [new Region(100.0, 220.0, [['left' => 50.0, 'right' => 200.0], ['left' => 260.0, 'right' => 300.0], ['left' => 340.0, 'right' => 380.0], ['left' => 420.0, 'right' => 520.0]], RegionKind::Table, 0, 8)];

        $rows = MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertCount(8, $texts);
        self::assertSame("Posten 0 | 1'234 | 2'345 | Bemerkung 0", $texts[0]);
        self::assertSame("Posten 1 | 1'234 | 2'345", $texts[1]);
        self::assertSame("Posten 6 | 1'234 | 2'345 | Bemerkung 6", $texts[6]);
    }

    public function testARaisedFootnoteReferenceRightOfATableStaysInItsRowAndIsMarkedAsOne(): void
    {
        $fragments = [];

        for ($row = 0; $row < 8; ++$row) {
            $top = 100 + $row * 15;
            array_push($fragments, $this->fragment("Posten {$row}", $top, 50, 200), $this->fragment("1'234", $top, 260, 300), $this->fragment("2'345", $top, 340, 380));
        }

        $fragments[] = $this->fragment('3', 100, 400, 405, 8);
        $regions = [new Region(100.0, 220.0, [['left' => 50.0, 'right' => 200.0], ['left' => 260.0, 'right' => 300.0], ['left' => 340.0, 'right' => 405.0]], RegionKind::Table, 0, 8)];

        $rows = MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertCount(8, $texts);
        self::assertSame("Posten 0 | 1'234 | 2'345 | 3", $texts[0]);
        self::assertSame([false, false, false, true], array_map(static fn(TextFragment $fragment): bool => $fragment->isMarginReference, $rows[0]));
    }

    public function testARaisedFootnoteReferenceRightOfAGridOfAmountsIsMarkedAsOneToo(): void
    {
        $fragments = [];

        for ($row = 0; $row < 8; ++$row) {
            $top = 100 + $row * 15;
            array_push($fragments, $this->fragment("Posten {$row}", $top, 50, 200), $this->fragment("1'234", $top, 260, 300), $this->fragment('F', $top, 340, 346));
        }

        $fragments[] = $this->fragment('7, 8', 100, 355, 367, 8);
        $regions = [new Region(100.0, 220.0, [['left' => 50.0, 'right' => 200.0], ['left' => 260.0, 'right' => 300.0], ['left' => 340.0, 'right' => 346.0]], RegionKind::AmountGrid, 0, 8)];

        $rows = MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);

        self::assertSame([false, false, false, true], array_map(static fn(TextFragment $fragment): bool => $fragment->isMarginReference, $rows[0]));
    }

    public function testAWordSetAsTheRowsAreStaysInItsRowHoweverNarrowItIs(): void
    {
        $fragments = [];

        for ($row = 0; $row < 8; ++$row) {
            $top = 100 + $row * 15;
            array_push($fragments, $this->fragment("Posten {$row}", $top, 50, 200), $this->fragment("1'234", $top, 260, 300));
        }

        $fragments[] = $this->fragment('Ja', 100, 400, 412);
        $fragments[] = $this->fragment('12', 115, 400, 412);
        $regions = [new Region(100.0, 220.0, [['left' => 50.0, 'right' => 200.0], ['left' => 260.0, 'right' => 300.0]], RegionKind::Table, 0, 8)];

        $rows = MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);

        self::assertCount(8, $rows);
    }

    public function testTheRowsOfATextCellRegionStayWholeAndNoNarrowCellIsCutOffAsAMarginNote(): void
    {
        $fragments = [];

        for ($row = 0; $row < 6; ++$row) {
            $top = 100 + $row * 40;
            array_push($fragments, $this->fragment("Geltendes Recht {$row}", $top, 50, 280), $this->fragment("Neues Recht {$row}", $top, 310, 540));
        }

        $fragments[] = $this->fragment('unverändert', 100, 600, 625);
        $regions = [new Region(100.0, 340.0, [['left' => 50.0, 'right' => 280.0], ['left' => 310.0, 'right' => 540.0], ['left' => 600.0, 'right' => 625.0]], RegionKind::TextCells, 0, 6)];

        $rows = MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);

        $texts = array_map(static fn(array $row): string => implode(' | ', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row)), $rows);
        self::assertCount(6, $texts);
        self::assertSame('Geltendes Recht 0 | Neues Recht 0 | unverändert', $texts[0]);
        self::assertSame('Geltendes Recht 5 | Neues Recht 5', $texts[5]);
    }

    public function testRepeatedFootnoteReferencesInAColumnOfTheirOwnAreReferences(): void
    {
        $rows = $this->readTableWithAColumnAtTheRight([1 => '1', 3 => '2', 4 => '2', 6 => '1']);

        self::assertSame([1, 3, 4, 6], $this->findRowsWithAReference($rows));
    }

    public function testASingleNumberRightOfATableWithoutAFootnoteOnThePageIsAValue(): void
    {
        $rows = $this->readTableWithAColumnAtTheRight([2 => '1']);

        self::assertSame([], $this->findRowsWithAReference($rows));
    }

    public function testASingleNumberRightOfATableWithItsFootnoteBelowIsAReference(): void
    {
        $rows = $this->readTableWithAColumnAtTheRight([2 => '1'], [$this->fragment('1', 300, 50, 55), $this->fragment('Die Stellen sind befristet.', 300, 75, 300)]);

        self::assertSame([2], $this->findRowsWithAReference($rows));
    }

    public function testNumbersThatJumpRightOfATableAreValues(): void
    {
        $rows = $this->readTableWithAColumnAtTheRight([1 => '19', 3 => '5', 5 => '8']);

        self::assertSame([], $this->findRowsWithAReference($rows));
    }

    public function testOnlyTheRightmostOfSevenSingleDigitsInARowIsAReference(): void
    {
        // bl-afp 2027, page 236 (indicators C1 and C2): the figures of seven years are single digits that repeat in
        // their columns, so every column looks like a column of references; the row has seven of them, the last is the number of its note.
        $fragments = [];
        $columns = [460, 524, 590, 652, 715, 779, 791];

        foreach (['3283242', '3283242', '3183242', '3283242'] as $row => $digits) {
            $top = 926 + $row * 16;
            array_push($fragments, $this->fragment('C' . ($row + 1) . ' Gesuche', $top, 85, 218, 14), $this->fragment('Anzahl', $top, 371, 404, 14));

            foreach (str_split($digits) as $column => $digit) {
                $fragments[] = $this->fragment($digit, $top, $columns[$column], $columns[$column] + 6, 14);
            }
        }

        $regions = [new Region(926.0, 986.0, [['left' => 85.0, 'right' => 218.0], ['left' => 371.0, 'right' => 404.0], ['left' => 460.0, 'right' => 797.0]], RegionKind::Table, 0, 4)];
        $rows = MeasuredRows::of(new PageFragments(900.0, 1262.0, $fragments), $regions);

        self::assertSame([0, 1, 2, 3], $this->findRowsWithAReference($rows));
        self::assertSame([false, false, false, false, false, false, false, true], array_map(static fn(TextFragment $fragment): bool => $fragment->isMarginReference, array_slice($rows[0], 1)));
    }

    /**
     * A table of eight rows with two columns of amounts and, right of them, the given numbers set as large as the text.
     *
     * @param array<int, string> $numbersByRow
     * @param list<TextFragment> $fragmentsBelow
     *
     * @return list<non-empty-list<TextFragment>>
     */
    private function readTableWithAColumnAtTheRight(array $numbersByRow, array $fragmentsBelow = []): array
    {
        $fragments = $fragmentsBelow;

        for ($row = 0; $row < 8; ++$row) {
            $top = 100 + $row * 15;
            array_push($fragments, $this->fragment("Posten {$row}", $top, 50, 200), $this->fragment("1'234", $top, 260, 300), $this->fragment("2'345", $top, 340, 380));

            if (isset($numbersByRow[$row])) {
                $fragments[] = $this->fragment($numbersByRow[$row], $top, 400, 406);
            }
        }

        $regions = [new Region(100.0, 220.0, [['left' => 50.0, 'right' => 200.0], ['left' => 260.0, 'right' => 300.0], ['left' => 340.0, 'right' => 406.0]], RegionKind::Table, 0, 8)];

        return MeasuredRows::of(new PageFragments(600.0, 900.0, $fragments), $regions);
    }

    /**
     * @param list<non-empty-list<TextFragment>> $rows
     *
     * @return list<int>
     */
    private function findRowsWithAReference(array $rows): array
    {
        return array_keys(array_filter($rows, static fn(array $row): bool => array_any($row, static fn(TextFragment $fragment): bool => $fragment->isMarginReference)));
    }

    private function pageWithBand(bool $withHeading): PageFragments
    {
        $fragments = $withHeading ? [$this->fragment('Big heading', 100, 50, 400, 40, 30.0)] : [];

        for ($line = 0; $line < 25; ++$line) {
            $fragments[] = $this->fragment("left column running text words {$line}", 128 + $line * 15, 50, 280);
            $fragments[] = $this->fragment("right column running text more {$line}", 128 + $line * 15, 310, 540);
        }

        return new PageFragments(600.0, 900.0, $fragments);
    }

    private function portraitPage(): PageFragments
    {
        return new PageFragments(500.0, 700.0, [$this->fragment('x', 50, 50, 450)]);
    }

    private function fragment(string $text, int $top, int $left, int $right, int $height = 12, float $fontSize = 10.0): TextFragment
    {
        return new TextFragment($text, false, false, (float) $top, (float) $left, (float) $right, (float) $height, $fontSize, false);
    }
}
