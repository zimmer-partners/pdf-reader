<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Report;

use PdfReader\Report\FallbackCause;
use PdfReader\Report\PageLoss;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;
use PdfReader\Report\UncheckedCause;
use PdfReader\Report\WordCheck;
use PHPUnit\Framework\TestCase;

final class ReadingReportTest extends TestCase
{
    public function testRefusesAReportWithBothAWordCheckAndAnUncheckedCause(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReadingReport(ReadingPath::Layout, null, 3, [], self::wordCheck(), UncheckedCause::NoTimeLeft);
    }

    public function testRefusesAReportWithNeitherAWordCheckNorAnUncheckedCause(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReadingReport(ReadingPath::Layout, null, 3, [], null, null);
    }

    public function testRefusesAFallbackCauseOnTheLayoutPath(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReadingReport(ReadingPath::Layout, FallbackCause::LayoutNotRead, 3, [], self::wordCheck(), null);
    }

    public function testRefusesThePlainTextPathWithoutAFallbackCause(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ReadingReport(ReadingPath::PlainText, null, 3, [1, 2, 3], self::wordCheck(), null);
    }

    public function testAcceptsAnUncheckedReportOnThePlainTextPath(): void
    {
        $report = new ReadingReport(ReadingPath::PlainText, FallbackCause::TooLittleTextInTheLayout, 2, [1, 2], null, UncheckedCause::IntlMissing);

        self::assertSame(UncheckedCause::IntlMissing, $report->uncheckedCause);
        self::assertNull($report->wordCheck);
    }

    public function testAListedPageOfTheLayoutPathWasReadFromThePlainText(): void
    {
        $report = new ReadingReport(ReadingPath::Layout, null, 4, [2, 3], self::wordCheck(), null);

        self::assertSame(
            [ReadingPath::Layout, ReadingPath::PlainText, ReadingPath::PlainText, ReadingPath::Layout],
            array_map($report->pathOfPage(...), [1, 2, 3, 4]),
        );
    }

    public function testEveryPageOfThePlainTextPathWasReadFromThePlainText(): void
    {
        $report = new ReadingReport(ReadingPath::PlainText, FallbackCause::StructuringFailed, 3, [], self::wordCheck(), null);

        self::assertSame([ReadingPath::PlainText, ReadingPath::PlainText, ReadingPath::PlainText], array_map($report->pathOfPage(...), [1, 2, 3]));
    }

    public function testThePagesAndTheCheckAddTheirLostWords(): void
    {
        $page = new PageLoss(5, 3, ['rotated' => 4, 'text-of-a-graphic' => 2], ['Kanton']);
        $check = new WordCheck(100, 80, 5, ['rotated' => 10, 'text-of-a-graphic' => 2], 3, [$page]);

        self::assertSame(9, $page->lost());
        self::assertSame(15, $check->lost());
    }

    private static function wordCheck(): WordCheck
    {
        return new WordCheck(10, 10, 0, [], 0, []);
    }
}
