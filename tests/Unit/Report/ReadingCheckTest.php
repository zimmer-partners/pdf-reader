<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Report;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Report\PageLoss;
use PdfReader\Report\ReadingCheck;
use PdfReader\Report\UncheckedCause;
use PdfReader\Report\WordCheck;
use PHPUnit\Framework\TestCase;

final class ReadingCheckTest extends TestCase
{
    private const PAGE_BREAK = "\f";

    private const SENTENCE = 'Der Regierungsrat beantwortet die Interpellation.';

    public function testIntlMissingComesBeforeEveryOtherCause(): void
    {
        $check = new ReadingCheck(isIntlLoaded: static fn(): bool => false);

        self::assertSame(UncheckedCause::IntlMissing, $check->check(null, self::documentOf(1), [], false)->uncheckedCause);
    }

    public function testAPlainTextNotReadComesBeforeNoTimeLeft(): void
    {
        self::assertSame(UncheckedCause::PlainTextNotRead, (new ReadingCheck())->check(null, self::documentOf(1), [], false)->uncheckedCause);
    }

    public function testNoTimeLeftLeavesTheWordsUnchecked(): void
    {
        self::assertSame(UncheckedCause::NoTimeLeft, (new ReadingCheck())->check(self::SENTENCE, self::documentOf(1), [], false)->uncheckedCause);
    }

    public function testEstimatesTheMemoryOfTheCheckFromThePlainText(): void
    {
        self::assertSame(ReadingCheck::BASE_MEMORY_OF_THE_CHECK_IN_BYTES + 1000 * ReadingCheck::MEMORY_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT, ReadingCheck::estimateMemoryOfTheCheckInBytes(str_repeat('a', 1000)));
    }

    public function testSkipsTheCheckWhenLessMemoryIsLeftThanItNeeds(): void
    {
        $needed = ReadingCheck::estimateMemoryOfTheCheckInBytes(self::SENTENCE);
        $check = new ReadingCheck(memoryLimitInBytes: static fn(): int => 100_000_000, memoryInUseInBytes: static fn(): int => 100_000_000 - $needed + 1);

        $outcome = $check->check(self::SENTENCE, self::documentOf(1), [], true);

        self::assertSame(UncheckedCause::NotEnoughMemory, $outcome->uncheckedCause);
        self::assertSame($needed, $outcome->neededMemoryInBytes);
    }

    public function testRunsTheCheckWhenAsMuchMemoryIsLeftAsItNeeds(): void
    {
        $needed = ReadingCheck::estimateMemoryOfTheCheckInBytes(self::SENTENCE);
        $check = new ReadingCheck(memoryLimitInBytes: static fn(): int => 100_000_000, memoryInUseInBytes: static fn(): int => 100_000_000 - $needed);

        self::assertNotNull($check->check(self::SENTENCE, self::documentOf(1), [], true)->wordCheck);
    }

    public function testRunsTheCheckWithoutAMemoryLimit(): void
    {
        $check = new ReadingCheck(memoryLimitInBytes: static fn(): ?int => null, memoryInUseInBytes: static fn(): int => PHP_INT_MAX);

        self::assertNotNull($check->check(self::SENTENCE, self::documentOf(1), [], true)->wordCheck);
    }

    public function testNoTimeLeftComesBeforeTooLittleMemory(): void
    {
        $check = new ReadingCheck(memoryLimitInBytes: static fn(): int => 1, memoryInUseInBytes: static fn(): int => 1);

        self::assertSame(UncheckedCause::NoTimeLeft, $check->check(self::SENTENCE, self::documentOf(1), [], false)->uncheckedCause);
    }

    public function testAFaultOfTheCheckIsACauseWithTheFault(): void
    {
        $check = new ReadingCheck(accountOfTheWords: static fn(): never => throw new \RuntimeException('odd'));

        $outcome = $check->check(self::SENTENCE, self::documentOf(1), [], true);

        self::assertSame(UncheckedCause::CheckFailed, $outcome->uncheckedCause);
        self::assertNull($outcome->wordCheck);
        self::assertSame('odd', $outcome->failure?->getMessage());
    }

    public function testADocumentWithEveryWordOfItsPlainTextLosesNone(): void
    {
        $wordCheck = $this->wordCheckOf(self::SENTENCE . self::PAGE_BREAK . self::SENTENCE, self::documentOf(1, 2), []);

        self::assertEquals(new WordCheck(10, 10, 0, [], 0, []), $wordCheck);
        self::assertSame(0, $wordCheck->lost());
    }

    public function testAPageNumberListedRightlyIsRemovedRightly(): void
    {
        $wordCheck = $this->wordCheckOf(self::SENTENCE . "\n3", self::documentOf(1), [new RemovedText(1, '3', RemovalReason::PageNumber)]);

        self::assertSame(1, $wordCheck->removedRightly);
        self::assertSame(0, $wordCheck->lost());
    }

    public function testARotatedLineListedAsLossIsLostWithItsReasonOnItsPage(): void
    {
        $plainText = self::SENTENCE . self::PAGE_BREAK . self::SENTENCE . "\nSeitlicher Vermerk";

        $wordCheck = $this->wordCheckOf($plainText, self::documentOf(1, 2), [new RemovedText(2, 'Seitlicher Vermerk', RemovalReason::Rotated)]);

        self::assertSame(['rotated' => 2], $wordCheck->lostWithReason);
        self::assertSame(0, $wordCheck->lostWithoutReason);
        self::assertEquals([new PageLoss(2, 0, ['rotated' => 2], [])], $wordCheck->pagesWithLoss);
    }

    public function testAWordLostWithoutEntryIsAnExampleOfItsPage(): void
    {
        $plainText = self::SENTENCE . self::PAGE_BREAK . self::SENTENCE . "\nAnhang Anhang Beilage Karte Plan Skizze Tabelle";

        $wordCheck = $this->wordCheckOf($plainText, self::documentOf(1, 2), []);

        self::assertSame(7, $wordCheck->lostWithoutReason);
        self::assertEquals([new PageLoss(2, 7, [], ['Anhang', 'Beilage', 'Karte', 'Plan', 'Skizze'])], $wordCheck->pagesWithLoss);
    }

    /**
     * @param list<RemovedText> $removedTexts
     */
    private function wordCheckOf(string $plainText, Document $document, array $removedTexts): WordCheck
    {
        $outcome = (new ReadingCheck())->check($plainText, $document, $removedTexts, true);
        self::assertNull($outcome->uncheckedCause);
        self::assertNotNull($outcome->wordCheck);

        return $outcome->wordCheck;
    }

    private static function documentOf(int ...$pdfPages): Document
    {
        return new Document(null, array_map(static fn(int $pdfPage): TextBlock => TextBlock::paragraph(self::SENTENCE)->onPage($pdfPage, null), $pdfPages));
    }
}
