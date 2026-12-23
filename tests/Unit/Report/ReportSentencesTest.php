<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Report;

use PdfReader\Report\FallbackCause;
use PdfReader\Report\PageLoss;
use PdfReader\Report\ReadingPath;
use PdfReader\Report\ReadingReport;
use PdfReader\Report\ReportSentences;
use PdfReader\Report\UncheckedCause;
use PdfReader\Report\WordCheck;
use PdfReader\Report\WordCheckOutcome;
use PHPUnit\Framework\TestCase;

final class ReportSentencesTest extends TestCase
{
    public function testWritesOnePageAsAPage(): void
    {
        self::assertSame('Page 9', ReportSentences::pagesAsRanges([9]));
    }

    public function testWritesARunOfThreeOrMorePagesAsARange(): void
    {
        self::assertSame('Pages 9 to 11', ReportSentences::pagesAsRanges([11, 9, 10]));
    }

    public function testWritesTwoNeighbouringPagesAsTwoPages(): void
    {
        self::assertSame('Pages 9 and 10', ReportSentences::pagesAsRanges([9, 10]));
    }

    public function testListsPagesAndRangesWithTheLastAfterAnd(): void
    {
        self::assertSame('Pages 9, 11 and 18 to 20', ReportSentences::pagesAsRanges([18, 9, 19, 11, 20]));
    }

    public function testNamesTheScanPagesOfTheLayoutPath(): void
    {
        $report = new ReadingReport(ReadingPath::Layout, null, 40, [...range(18, 33), 40], self::checkWithoutLoss(), null);

        self::assertSame(['Pages 18 to 33 and 40 had no text layer the layout could read; they got the plain text.'], ReportSentences::of($report, self::checked($report)));
    }

    public function testNamesTheSilentFallbackOnly(): void
    {
        $tooLittleText = new ReadingReport(ReadingPath::PlainText, FallbackCause::TooLittleTextInTheLayout, 2, [1, 2], self::checkWithoutLoss(), null);
        $layoutNotRead = new ReadingReport(ReadingPath::PlainText, FallbackCause::LayoutNotRead, 2, [1, 2], self::checkWithoutLoss(), null);

        self::assertSame(['The layout holds too little text, the document was read from the plain text.'], ReportSentences::of($tooLittleText, self::checked($tooLittleText)));
        self::assertSame([], ReportSentences::of($layoutNotRead, self::checked($layoutNotRead)), 'the conversion reports it already');
    }

    public function testNamesTheLossAndTheFivePagesThatLostMost(): void
    {
        $pages = [new PageLoss(2, 1, [], ['a']), ...array_map(static fn(int $page): PageLoss => new PageLoss($page, 10, ['rotated' => 60], []), range(30, 35))];
        $wordCheck = new WordCheck(1000, 579, 0, ['rotated' => 360], 61, $pages);
        $report = new ReadingReport(ReadingPath::Layout, null, 40, [], $wordCheck, null);

        self::assertSame(['421 words of the plain text are missing from the document (61 without a known reason), most on pages 30 to 34.'], ReportSentences::of($report, self::checked($report)));
    }

    public function testNamesOneLostWord(): void
    {
        $report = new ReadingReport(ReadingPath::Layout, null, 3, [], new WordCheck(10, 9, 0, [], 1, [new PageLoss(3, 1, [], ['Wort'])]), null);

        self::assertSame(['1 word of the plain text is missing from the document (1 without a known reason), most on page 3.'], ReportSentences::of($report, self::checked($report)));
    }

    public function testNamesAFailedCheckButNoOtherCause(): void
    {
        $failed = new ReadingReport(ReadingPath::Layout, null, 3, [], null, UncheckedCause::CheckFailed);
        $intlMissing = new ReadingReport(ReadingPath::Layout, null, 3, [], null, UncheckedCause::IntlMissing);

        self::assertSame(['The words could not be checked: LogicException: odd'], ReportSentences::of($failed, WordCheckOutcome::failed(new \LogicException('odd'))));
        self::assertSame([], ReportSentences::of($intlMissing, WordCheckOutcome::unchecked(UncheckedCause::IntlMissing)));
    }

    public function testNamesTheMemoryThatTheCheckWouldHaveNeeded(): void
    {
        $report = new ReadingReport(ReadingPath::Layout, null, 3, [], null, UncheckedCause::NotEnoughMemory);

        self::assertSame(
            ['The words were not checked: too little memory left (needs about 81 MB).'],
            ReportSentences::of($report, WordCheckOutcome::withoutEnoughMemory(80 * 1024 * 1024 + 1)),
        );
    }

    public function testNamesThePageThatCouldNotBeTurned(): void
    {
        self::assertSame(
            'The text is set sideways and could not be turned, so it is missing on page 30 (unexpected LogicException)',
            ReportSentences::sentenceOfThePagesNotTurned([29 => 'unexpected LogicException']),
        );
    }

    public function testNamesThePagesThatCouldNotBeTurnedPerReason(): void
    {
        self::assertSame(
            'The text is set sideways and could not be turned, so it is missing on page 30 (unexpected LogicException); pages 31 and 32 (unexpected TypeError)',
            ReportSentences::sentenceOfThePagesNotTurned([29 => 'unexpected LogicException', 30 => 'unexpected TypeError', 31 => 'unexpected TypeError']),
        );
    }

    private static function checked(ReadingReport $report): WordCheckOutcome
    {
        self::assertNotNull($report->wordCheck);

        return WordCheckOutcome::checked($report->wordCheck);
    }

    private static function checkWithoutLoss(): WordCheck
    {
        return new WordCheck(10, 10, 0, [], 0, []);
    }
}
