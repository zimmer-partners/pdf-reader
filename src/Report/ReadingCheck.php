<?php

declare(strict_types=1);

namespace PdfReader\Report;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\WordAccount;
use PdfReader\Completeness\WordBag;
use PdfReader\Document\Document;

/**
 * Checks the words of a finished conversion against the plain text of pdftotext, page by page, with the counting of
 * the corpus tool (DocumentWords, WordAccount): the words of the entries removed rightly are put back first, then the
 * words of each loss reason; what is still missing is lost without a reason.
 *
 * @internal Part of the conversion (the reading report), not part of the public API.
 */
final readonly class ReadingCheck
{
    /**
     * The memory the check needs on top of the conversion, per byte of the plain text and as a base. Measured on the four
     * corpora (2026-12-21, 244 documents, the peak of memory_get_usage() during the check less the use before it): at
     * most 39 bytes per byte on the documents of Latin script over 100 kB (bl-afp 38.7, bs-budget 37.9), 78 on the one
     * Arabic document of the general corpus (un-ar). 80 with a base of 4 MB covers every measured document. It is an
     * estimate from Latin texts and one Arabic text, not a guarantee: a text of other words could need more.
     */
    private const MEMORY_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT = 80;

    private const BASE_MEMORY_OF_THE_CHECK_IN_BYTES = 4 * 1024 * 1024;

    /**
     * The time the check needs per byte of the plain text, in seconds. Measured on the same 244 documents without
     * poppler (2026-12-21, on the developer machine): at most 1.1 microseconds per byte on the documents of Latin script
     * over 50 kB (bl-afp 0.6: 0.79 s for 1.3 MB), 6.4 on the Arabic un-ar (1.33 s for 0.2 MB); 8 leaves a margin above
     * un-ar. An estimate like the memory one; a slower machine needs more.
     */
    private const SECONDS_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT = 8e-6;

    private \Closure $isIntlLoaded;

    private \Closure $accountOfTheWords;

    private \Closure $memoryLimitInBytes;

    private \Closure $memoryInUseInBytes;

    /**
     * @param (\Closure(): bool)|null $isIntlLoaded replaceable in tests; default `extension_loaded('intl')`
     * @param (\Closure(WordBag, WordBag, WordBag, array<string, WordBag>, WordBag): WordAccount)|null $accountOfTheWords
     *        replaceable in tests (to make the check fail); default WordAccount::of
     * @param (\Closure(): ?int)|null $memoryLimitInBytes replaceable in tests; default `memory_limit`, null when unlimited
     * @param (\Closure(): int)|null  $memoryInUseInBytes replaceable in tests; default `memory_get_usage(true)`, the memory
     *                                                   the process holds (the limit counts it, not only what is in use)
     */
    public function __construct(
        ?\Closure $isIntlLoaded = null,
        ?\Closure $accountOfTheWords = null,
        ?\Closure $memoryLimitInBytes = null,
        ?\Closure $memoryInUseInBytes = null,
    ) {
        $this->isIntlLoaded = $isIntlLoaded ?? static fn(): bool => extension_loaded('intl');
        $this->accountOfTheWords = $accountOfTheWords ?? WordAccount::of(...);
        $this->memoryLimitInBytes = $memoryLimitInBytes ?? static fn(): ?int => self::memoryLimitInBytesOf((string) ini_get('memory_limit'));
        $this->memoryInUseInBytes = $memoryInUseInBytes ?? static fn(): int => memory_get_usage(true);
    }

    /** The seconds the check of this plain text needs, estimated (see SECONDS_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT). */
    public static function estimateSecondsOfTheCheck(string $plainText): float
    {
        return self::SECONDS_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT * strlen($plainText);
    }

    /** The memory the check of this plain text needs, estimated (see MEMORY_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT). */
    public static function estimateMemoryOfTheCheckInBytes(string $plainText): int
    {
        return self::BASE_MEMORY_OF_THE_CHECK_IN_BYTES + self::MEMORY_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT * strlen($plainText);
    }

    /**
     * The word check of a finished conversion, or why there is none. The causes in this order: intl missing, the plain
     * text not read, less time left than the check needs (NoTimeLeft), less memory left than it needs (NotEnoughMemory).
     * Never throws: a fault of the check or of its guards is UncheckedCause::CheckFailed with the fault, for the caller
     * to report.
     *
     * @param string|null       $plainText    the text of pdftotext, null when it could not be read
     * @param list<RemovedText> $removedTexts every entry of the conversion
     * @param float             $secondsLeft  the time left in the budget of the conversion
     */
    public function check(?string $plainText, Document $document, array $removedTexts, float $secondsLeft): WordCheckOutcome
    {
        try {
            return $this->checkUnlessACauseStandsAgainstIt($plainText, $document, $removedTexts, $secondsLeft);
        } catch (\Throwable $failure) {
            // The check must never cost the document: its fault is reported by the caller, the document stays.
            return WordCheckOutcome::failed($failure);
        }
    }

    /** The memory_limit setting of PHP in bytes; null when it is unlimited (-1), 0 (PHP accepts no such limit) or no quantity. */
    public static function memoryLimitInBytesOf(string $setting): ?int
    {
        // A setting that is no quantity reads as 0 with a warning, which the @ keeps out of the conversion's output.
        $limit = @ini_parse_quantity($setting);

        return $limit > 0 ? $limit : null;
    }

    /**
     * @param list<RemovedText> $removedTexts
     */
    private function checkUnlessACauseStandsAgainstIt(?string $plainText, Document $document, array $removedTexts, float $secondsLeft): WordCheckOutcome
    {
        if (!($this->isIntlLoaded)()) {
            return WordCheckOutcome::unchecked(UncheckedCause::IntlMissing);
        }

        if ($plainText === null) {
            return WordCheckOutcome::unchecked(UncheckedCause::PlainTextNotRead);
        }

        if ($secondsLeft <= 0 || $secondsLeft < self::estimateSecondsOfTheCheck($plainText)) {
            return WordCheckOutcome::unchecked(UncheckedCause::NoTimeLeft);
        }

        // The memory manager keeps the pages that the structuring freed in its caches; the bags of the check need other
        // sizes and took new chunks of the limit (bl-afp: a real peak of 182 MB instead of 128 MB).
        gc_mem_caches();
        $neededMemoryInBytes = self::estimateMemoryOfTheCheckInBytes($plainText);

        if (!$this->hasMemoryLeftFor($neededMemoryInBytes)) {
            return WordCheckOutcome::withoutEnoughMemory($neededMemoryInBytes);
        }

        return WordCheckOutcome::checked($this->checkTheWords($plainText, $document, $removedTexts));
    }

    /** A check that runs out of memory ends the process (a fatal error, no exception): it must not start then. */
    private function hasMemoryLeftFor(int $neededMemoryInBytes): bool
    {
        $limit = ($this->memoryLimitInBytes)();

        return $limit === null || $limit - ($this->memoryInUseInBytes)() >= $neededMemoryInBytes;
    }

    /**
     * @param list<RemovedText> $removedTexts
     */
    private function checkTheWords(string $plainText, Document $document, array $removedTexts): WordCheck
    {
        $rightful = array_values(array_filter($removedTexts, static fn(RemovedText $removed): bool => !$removed->reason->isLoss()));
        $watermarks = array_values(array_filter($removedTexts, static fn(RemovedText $removed): bool => $removed->reason === RemovalReason::Watermark));
        $lossesByReason = [];

        foreach ($removedTexts as $removed) {
            if ($removed->reason->isLoss()) {
                $lossesByReason[$removed->reason->value][] = $removed;
            }
        }

        /** @var WordAccount $account */
        $account = ($this->accountOfTheWords)(
            DocumentWords::ofPlainText($plainText),
            DocumentWords::ofDocument($document),
            self::bagOf($rightful),
            array_map(self::bagOf(...), $lossesByReason),
            self::bagOf($watermarks),
        );

        return new WordCheck(
            $account->words,
            $account->found + $account->joined + $account->split,
            $account->removedRightly,
            $account->lostWithReason,
            $account->lostWithoutReason,
            self::pagesWithLossOf($account),
        );
    }

    /**
     * The words of entries, each on its page (a footnote placeholder written as its number, as the corpus tool does).
     *
     * @param list<RemovedText> $removedTexts
     */
    private static function bagOf(array $removedTexts): WordBag
    {
        $textsByPage = [];

        foreach ($removedTexts as $removed) {
            $textsByPage[$removed->pdfPage][] = DocumentWords::withPlaceholdersAsNumbers($removed->text, []);
        }

        return WordBag::fromTexts(array_map(static fn(array $texts): string => implode("\n", $texts), $textsByPage));
    }

    /**
     * @return list<PageLoss> every page with a lost word, by page
     */
    private static function pagesWithLossOf(WordAccount $account): array
    {
        $pages = array_unique([...array_keys($account->lostWithReasonByPage), ...array_keys($account->lostWithoutReasonByPage)]);
        sort($pages);
        $pagesWithLoss = [];

        foreach ($pages as $page) {
            $wordsLostWithoutReason = $account->lostWithoutReasonByPage[$page] ?? [];
            $pageLoss = new PageLoss($page, array_sum($wordsLostWithoutReason), $account->lostWithReasonByPage[$page] ?? [], self::examplesOf($wordsLostWithoutReason));

            if ($pageLoss->lost() > 0) {
                $pagesWithLoss[] = $pageLoss;
            }
        }

        return $pagesWithLoss;
    }

    /**
     * @param array<array-key, int> $countByWord word => how often it was lost (a word of digits is an int key)
     *
     * @return list<string> the most frequent words first, ties in byte order
     */
    private static function examplesOf(array $countByWord): array
    {
        // strcmp, not <=>: words of digits are int keys, and <=> on mixed numeric texts is no order.
        uksort($countByWord, static fn(int|string $a, int|string $b): int => $countByWord[$b] <=> $countByWord[$a] ?: strcmp((string) $a, (string) $b));

        return array_map(strval(...), array_slice(array_keys(array_filter($countByWord, static fn(int $count): bool => $count > 0)), 0, PageLoss::MAX_EXAMPLES));
    }
}
