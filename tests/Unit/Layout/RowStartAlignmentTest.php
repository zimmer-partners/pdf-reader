<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\ColumnCandidate;
use PdfReader\Layout\RowStartAlignment;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class RowStartAlignmentTest extends TestCase
{
    private const COLUMN_TOLERANCE = 6.0;
    private const LINE_PITCH = 14.0;

    public function testParagraphsStartingOnTheSameRowsAreFullyAligned(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3, 3])]);

        self::assertSame(1.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testStartsOfTheSecondColumnThatLieBetweenTheOthersAreNotAligned(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3, 3], 0.0, 10.0)]);

        self::assertSame(0.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testStartsAFewPixelsApartAreStillTheSameStart(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3, 3], 0.0, 3.0)]);

        self::assertSame(1.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testAColumnWithFewerThanFourParagraphStartsSaysNothing(): void
    {
        $three = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3]), $this->column(400.0, [3, 3, 3])]);
        $four = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3])]);
        $unevenFirst = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3]), $this->column(400.0, [3, 3, 3, 3, 3])]);

        self::assertNull(new RowStartAlignment()->measure($three, self::COLUMN_TOLERANCE));
        self::assertSame(1.0, new RowStartAlignment()->measure($four, self::COLUMN_TOLERANCE));
        self::assertNull(new RowStartAlignment()->measure($unevenFirst, self::COLUMN_TOLERANCE));
    }

    public function testTextWithIndentedParagraphsAndNoSpacingHasNoStartsToCompare(): void
    {
        // Every line follows the one above at the same distance: the indent is no gap, so the column has one start.
        $candidate = $this->candidate([400.0], [$this->column(100.0, [15]), $this->column(400.0, [15], 0.0, 5.0)]);

        self::assertNull(new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testFlowingTextWithParagraphsOnOtherRowsIsNotAligned(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3, 3]), $this->column(400.0, [2, 4, 2, 4, 3], 0.0, 0.0)]);
        $share = new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE);

        self::assertNotNull($share);
        self::assertLessThan(0.8, $share);
    }

    public function testALineSetALittleLowerThanItsNeighboursIsNoParagraphStart(): void
    {
        // A gap of 20 px where the usual one is 14 px is a wobble of the line, not a paragraph gap (1.5 times).
        $first = $this->column(100.0, [3, 3, 3, 3, 3], 6.0);
        $second = $this->column(400.0, [3, 3, 3, 3, 3], 6.0, 0.0, 3);
        $candidate = $this->candidate([400.0], [$first, $second]);

        self::assertSame(1.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testWithThreeColumnsTheLowestShareOfTheColumnsRightOfTheFirstCounts(): void
    {
        $aligned = [$this->column(100.0, [3, 3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3, 3])];
        $candidate = $this->candidate([400.0, 700.0], [...$aligned, $this->column(700.0, [3, 3, 3, 3, 3], 0.0, 10.0)]);

        self::assertSame(0.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testTheThirdColumnIsAlsoComparedWithTheSecond(): void
    {
        // Both start 3 px from the starts of the first column, on either side: each is aligned with the first, they are
        // 6 px apart from each other.
        $first = $this->column(100.0, [3, 3, 3, 3, 3]);
        $second = $this->column(400.0, [3, 3, 3, 3, 3], 0.0, 3.0);
        $third = $this->column(700.0, [3, 3, 3, 3, 3], 0.0, -3.0);
        $candidate = $this->candidate([400.0, 700.0], [$first, $second, $third]);

        self::assertSame(0.0, new RowStartAlignment()->measure($candidate, self::COLUMN_TOLERANCE));
    }

    public function testTolerantMeasureCountsAnEmptyCellAsConsistent(): void
    {
        // The right column has no paragraph in the second and the fifth slot, the left one none in the third.
        $candidate = $this->candidate([400.0], [$this->slotColumn(100.0, [0, 1, 3, 4, 5, 6, 7]), $this->slotColumn(400.0, [0, 2, 3, 5, 6, 7])]);

        self::assertSame(1.0, new RowStartAlignment()->measureTolerantOfEmptyCells($candidate, self::COLUMN_TOLERANCE));
    }

    public function testTolerantMeasureFailsForTextThatGoesOnInTheMiddleOfAParagraph(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3, 3, 3, 3, 3]), $this->column(400.0, [2, 4, 2, 4, 2, 4, 2, 4])]);
        $share = new RowStartAlignment()->measureTolerantOfEmptyCells($candidate, self::COLUMN_TOLERANCE);

        self::assertNotNull($share);
        self::assertLessThan(0.8, $share);
    }

    public function testTolerantMeasureIgnoresACellOfOneLineInsideAParagraphOfTheOtherColumn(): void
    {
        // The "unchanged" of a synopsis is centred in its cell: it stands inside the paragraph next to it.
        $candidate = $this->candidate([400.0], [$this->slotColumn(100.0, [0, 1, 2, 3, 4, 5, 6, 7]), $this->slotColumn(400.0, [0, 1, 2, 3, 4, 5, 6, 7], 1, 1)]);

        self::assertSame(1.0, new RowStartAlignment()->measureTolerantOfEmptyCells($candidate, self::COLUMN_TOLERANCE));
    }

    public function testTolerantMeasureSaysNothingWithFewerThanTenParagraphStarts(): void
    {
        $candidate = $this->candidate([400.0], [$this->column(100.0, [3, 3, 3, 3]), $this->column(400.0, [3, 3, 3, 3])]);

        self::assertNull(new RowStartAlignment()->measureTolerantOfEmptyCells($candidate, self::COLUMN_TOLERANCE));
    }

    /**
     * Lines of one column: one fragment per line, 14 px apart, a paragraph gap of twice that between the paragraphs.
     *
     * @param list<int> $linesPerParagraph
     * @param float $wobble moves the second line of a paragraph down by this much (the later lines stay)
     * @param float $shift moves the whole column down by this much
     * @param int|null $wobbleParagraph the paragraph whose second line wobbles (default the second paragraph)
     *
     * @return list<TextFragment>
     */
    private function column(float $left, array $linesPerParagraph, float $wobble = 0.0, float $shift = 0.0, ?int $wobbleParagraph = null): array
    {
        $fragments = [];
        $top = 100.0 + $shift;

        foreach ($linesPerParagraph as $paragraph => $lines) {
            for ($line = 0; $line < $lines; ++$line) {
                $isWobbling = $wobble > 0.0 && $line === 1 && $paragraph === ($wobbleParagraph ?? 1);
                $fragments[] = new TextFragment('Text', false, false, $top + ($isWobbling ? $wobble : 0.0), $left, $left + 200.0, 10.0, 10.0, false);
                $top += self::LINE_PITCH;
            }

            $top += self::LINE_PITCH;
        }

        return $fragments;
    }

    /**
     * A column whose paragraphs sit in slots of four lines (three lines of text and a gap), 14 px per line.
     *
     * @param list<int> $slots the slots that hold a paragraph
     * @param int $lines how many of the three lines of a slot the paragraph fills
     * @param int $firstLine the line of the slot at which the paragraph starts
     *
     * @return list<TextFragment>
     */
    private function slotColumn(float $left, array $slots, int $lines = 3, int $firstLine = 0): array
    {
        $fragments = [];

        foreach ($slots as $slot) {
            for ($line = 0; $line < $lines; ++$line) {
                $fragments[] = new TextFragment('Text', false, false, 100.0 + (4 * $slot + $firstLine + $line) * self::LINE_PITCH, $left, $left + 200.0, 10.0, 10.0, false);
            }
        }

        return $fragments;
    }

    /**
     * @param list<float> $columnStarts
     * @param list<list<TextFragment>> $columns
     */
    private function candidate(array $columnStarts, array $columns): ColumnCandidate
    {
        $rows = array_map(static fn(TextFragment $fragment): array => [$fragment], array_merge(...$columns));

        return new ColumnCandidate(0, $columnStarts, $rows);
    }
}
