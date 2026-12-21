<?php

declare(strict_types=1);

namespace PdfReader\Report;

use PdfReader\Completeness\DocumentWords;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\WordAccount;
use PdfReader\Completeness\WordBag;
use PdfReader\Document\Document;

/**
 * Checks the words of a finished conversion against the plain text of pdftotext, page by page, with the counting of
 * the corpus tool (DocumentWords, WordAccount): the words of the entries removed rightly are put back first, then the
 * words of each loss reason; what is still missing is lost without a reason.
 *
 * Not final: tools/check-reading-report.php times check() in a subclass.
 *
 * @internal Part of the conversion (the reading report), not part of the public API.
 */
readonly class ReadingCheck
{
    private const MAX_EXAMPLES_PER_PAGE = 5;

    private \Closure $isIntlLoaded;

    private \Closure $accountOfTheWords;

    /**
     * @param (\Closure(): bool)|null $isIntlLoaded replaceable in tests; default `extension_loaded('intl')`
     * @param (\Closure(WordBag, WordBag, WordBag, array<string, WordBag>): WordAccount)|null $accountOfTheWords
     *        replaceable in tests (to make the check fail); default WordAccount::of
     */
    public function __construct(?\Closure $isIntlLoaded = null, ?\Closure $accountOfTheWords = null)
    {
        $this->isIntlLoaded = $isIntlLoaded ?? static fn(): bool => extension_loaded('intl');
        $this->accountOfTheWords = $accountOfTheWords ?? WordAccount::of(...);
    }

    /**
     * The word check of a finished conversion, or why there is none. The causes in this order: intl missing, the plain
     * text not read, no time left. Never throws: a fault of the check is UncheckedCause::CheckFailed with the fault, for
     * the caller to report.
     *
     * @param string|null       $plainText    the text of pdftotext, null when it could not be read
     * @param list<RemovedText> $removedTexts every entry of the conversion
     */
    public function check(?string $plainText, Document $document, array $removedTexts, bool $hasTimeLeft): WordCheckOutcome
    {
        if (!($this->isIntlLoaded)()) {
            return WordCheckOutcome::unchecked(UncheckedCause::IntlMissing);
        }

        if ($plainText === null) {
            return WordCheckOutcome::unchecked(UncheckedCause::PlainTextNotRead);
        }

        if (!$hasTimeLeft) {
            return WordCheckOutcome::unchecked(UncheckedCause::NoTimeLeft);
        }

        // The memory manager keeps the pages that the structuring freed in its caches; the bags of the check need other
        // sizes and took new chunks of the limit (bl-afp: a real peak of 182 MB instead of 128 MB).
        gc_mem_caches();

        try {
            return WordCheckOutcome::checked($this->checkTheWords($plainText, $document, $removedTexts));
        } catch (\Throwable $failure) {
            // The check must never cost the document: its fault is reported by the caller, the document stays.
            return WordCheckOutcome::failed($failure);
        }
    }

    /**
     * @param list<RemovedText> $removedTexts
     */
    private function checkTheWords(string $plainText, Document $document, array $removedTexts): WordCheck
    {
        $rightful = array_values(array_filter($removedTexts, static fn(RemovedText $removed): bool => !$removed->reason->isLoss()));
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

        return array_map(strval(...), array_slice(array_keys(array_filter($countByWord, static fn(int $count): bool => $count > 0)), 0, self::MAX_EXAMPLES_PER_PAGE));
    }
}
