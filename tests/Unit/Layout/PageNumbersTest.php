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

    public function testASpreadGivesEachHalfItsNumberByTheGutter(): void
    {
        $numbers = new PageNumbers([$this->mark(4, 100.0, 120.0), $this->mark(5, 900.0, 920.0)], [4, 5], 0, [], 600.0);

        self::assertSame(4, $numbers->printedPageAt(300.0));
        self::assertSame(5, $numbers->printedPageAt(700.0));
    }

    public function testTheHalvesAreToldApartByTheGutterAndNotByTheMarks(): void
    {
        // the marks lie far to the right of the gutter, the middle between them would be at 800
        $numbers = new PageNumbers([$this->mark(4, 700.0, 720.0), $this->mark(5, 880.0, 900.0)], [4, 5], 0, [], 600.0);

        self::assertSame(4, $numbers->printedPageAt(300.0));
        self::assertSame(5, $numbers->printedPageAt(650.0));
    }

    public function testAHalfWithoutNumberHasNoPrintedPage(): void
    {
        $numbers = new PageNumbers([$this->mark(1, 900.0, 920.0)], [null, 1], 0, [], 600.0);

        self::assertNull($numbers->printedPageAt(10.0));
        self::assertSame(1, $numbers->printedPageAt(1000.0));
        self::assertNull((new PageNumbers([], [3, null], 0, [], 600.0))->printedPageAt(1000.0));
    }

    public function testASpreadWithoutGutterHasNoPrintedPageToTell(): void
    {
        self::assertNull((new PageNumbers([], [4, 5], 0))->printedPageAt(300.0));
    }

    private function mark(int $number, float $left, float $right): PageNumberMark
    {
        return new PageNumberMark($number, null, false, PageNumberZone::Footer, PageNumberSide::Left, $number - 1, 0, 1200.0, $left, $right, 13.0);
    }
}
