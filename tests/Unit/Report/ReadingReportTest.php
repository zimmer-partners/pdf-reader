<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Report;

use PdfReader\Report\FallbackCause;
use PdfReader\Report\PageLoss;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;
use PdfReader\Report\UncheckedCause;
use PdfReader\Report\WordCheck;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $report = new ReadingReport(ReadingPath::PlainText, FallbackCause::StructuringFailed, 3, [1, 2, 3], self::wordCheck(), null);

        self::assertSame([ReadingPath::PlainText, ReadingPath::PlainText, ReadingPath::PlainText], array_map($report->pathOfPage(...), [1, 2, 3]));
    }

    public function testThePagesAndTheCheckAddTheirLostWords(): void
    {
        $page = new PageLoss(5, 3, ['rotated' => 4, 'text-of-a-graphic' => 2], ['Kanton']);
        $check = new WordCheck(100, 80, 11, ['rotated' => 4, 'text-of-a-graphic' => 2], 3, [$page]);

        self::assertSame(9, $page->lost());
        self::assertSame(9, $check->lost());
    }

    /** @return iterable<string, array{\Closure(): mixed}> */
    public static function invalidReports(): iterable
    {
        yield 'no page' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::Layout, null, 0, [], self::wordCheck(), null)];
        yield 'plain text page 0' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::Layout, null, 3, [0], self::wordCheck(), null)];
        yield 'plain text page beyond the PDF' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::Layout, null, 3, [4], self::wordCheck(), null)];
        yield 'plain text page twice' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::Layout, null, 3, [2, 2], self::wordCheck(), null)];
        yield 'plain text pages descending' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::Layout, null, 3, [3, 2], self::wordCheck(), null)];
        yield 'plain path without every page' => [static fn(): ReadingReport => new ReadingReport(ReadingPath::PlainText, FallbackCause::LayoutNotRead, 3, [1, 2], self::wordCheck(), null)];
        yield 'words that do not add up' => [static fn(): WordCheck => new WordCheck(10, 8, 1, [], 0, [])];
        yield 'negative words' => [static fn(): WordCheck => new WordCheck(-1, -1, 0, [], 0, [])];
        yield 'negative words of a reason' => [static fn(): WordCheck => new WordCheck(10, 11, 0, ['rotated' => -1], 0, [new PageLoss(1, 0, ['rotated' => -1], [])])];
        yield 'pages of the loss descending' => [static fn(): WordCheck => new WordCheck(10, 8, 0, [], 2, [new PageLoss(3, 1, [], ['a']), new PageLoss(2, 1, [], ['b'])])];
        yield 'a page of the loss twice' => [static fn(): WordCheck => new WordCheck(10, 8, 0, [], 2, [new PageLoss(2, 1, [], ['a']), new PageLoss(2, 1, [], ['b'])])];
        yield 'pages that do not add up to the loss without reason' => [static fn(): WordCheck => new WordCheck(10, 8, 0, [], 2, [new PageLoss(2, 1, [], ['a'])])];
        yield 'pages that do not add up to the loss of a reason' => [static fn(): WordCheck => new WordCheck(10, 8, 0, ['rotated' => 2], 0, [new PageLoss(2, 0, ['rotated' => 1], [])])];
        yield 'a page of the loss 0' => [static fn(): PageLoss => new PageLoss(0, 1, [], ['a'])];
        yield 'a negative loss of a page' => [static fn(): PageLoss => new PageLoss(1, -1, [], [])];
        yield 'a negative loss of a reason on a page' => [static fn(): PageLoss => new PageLoss(1, 0, ['rotated' => -1], [])];
        yield 'six examples' => [static fn(): PageLoss => new PageLoss(1, 6, [], ['a', 'b', 'c', 'd', 'e', 'f'])];
    }

    /** @param \Closure(): mixed $build */
    #[DataProvider('invalidReports')]
    public function testRefusesAnInconsistentReport(\Closure $build): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $build();
    }

    public function testAcceptsAWordCheckWhosePagesAddUpToItsLoss(): void
    {
        $check = new WordCheck(10, 6, 1, ['rotated' => 1], 2, [new PageLoss(2, 1, ['rotated' => 1], ['a']), new PageLoss(4, 1, [], ['b'])]);

        self::assertSame(3, $check->lost());
    }

    private static function wordCheck(): WordCheck
    {
        return new WordCheck(10, 10, 0, [], 0, []);
    }
}
