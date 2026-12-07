<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageNumberMark;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberSide;
use PdfReader\Layout\PageNumberZone;
use PHPUnit\Framework\TestCase;

final class PageNumbersTest extends TestCase
{
    public function testAPageOutsideOfEverySectionHasNoPrintedPage(): void
    {
        self::assertNull((new PageNumbers())->printedPageAt(300.0));
    }

    public function testAPageWithOneExpectedNumberPrintsIt(): void
    {
        self::assertSame(12, (new PageNumbers([], [12], 0))->printedPageAt(10.0));
    }

    public function testASpreadWithTwoMarksGivesEachHalfItsNumber(): void
    {
        $numbers = new PageNumbers([$this->mark(4, 100.0, 120.0), $this->mark(5, 900.0, 920.0)], [4, 5], 0);

        self::assertSame(4, $numbers->printedPageAt(300.0));
        self::assertSame(5, $numbers->printedPageAt(700.0));
    }

    public function testASpreadWithoutTwoMarksHasNoPrintedPageToTell(): void
    {
        self::assertNull((new PageNumbers([$this->mark(4, 100.0, 120.0)], [4, 5], 0))->printedPageAt(300.0));
        self::assertNull((new PageNumbers([], [4, 5], 0))->printedPageAt(300.0));
    }

    private function mark(int $number, float $left, float $right): PageNumberMark
    {
        return new PageNumberMark($number, null, false, PageNumberZone::Footer, PageNumberSide::Left, $number - 1, 0, 1200.0, $left, $right, 13.0);
    }
}
