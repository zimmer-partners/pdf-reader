<?php

declare(strict_types=1);

namespace PdfReader\Report;

use PdfReader\Layout\WordBoxShortfall;

/**
 * The sentences of a reading report for the problem reporter: the silent fallback to the plain text, the scan pages
 * that got the plain text, the words that are missing, a check that failed and a check skipped for want of memory.
 * The other fallbacks and the plain text that could not be read are reported by the conversion itself, so they get no
 * second sentence here; nor does intl missing (it would repeat on every document) or no time left.
 * The sentences of the missing word boxes and of the pages not turned are no part of a reading report: the conversion
 * asks for them on its own.
 *
 * Pages are written as ranges: "Page 9", "Pages 9 and 10", "Pages 9, 11 and 18 to 20" (a run of three or more pages
 * is a range).
 *
 * @internal Used by PdfConverter, not part of the public API.
 */
final class ReportSentences
{
    private const MAX_PAGES_NAMED_FOR_THE_LOSS = 5;

    private const MIN_PAGES_OF_A_RANGE = 3;

    private const BYTES_PER_MEGABYTE = 1024 * 1024;

    /**
     * @return list<string>
     */
    public static function of(ReadingReport $report, WordCheckOutcome $outcome): array
    {
        $sentences = [];

        if ($report->fallbackCause === FallbackCause::TooLittleTextInTheLayout) {
            $sentences[] = 'The layout holds too little text, the document was read from the plain text.';
        }

        if ($report->path === ReadingPath::Layout && $report->plainTextPages !== []) {
            $sentences[] = self::sentenceOfTheScanPages($report->plainTextPages);
        }

        if ($report->wordCheck !== null && $report->wordCheck->lost() > 0) {
            $sentences[] = self::sentenceOfTheLoss($report->wordCheck);
        }

        if ($outcome->failure !== null) {
            $sentences[] = sprintf('The words could not be checked: %s: %s', $outcome->failure::class, $outcome->failure->getMessage());
        }

        if ($outcome->neededMemoryInBytes !== null) {
            $sentences[] = sprintf('The words were not checked: too little memory left (needs about %d MB).', (int) ceil($outcome->neededMemoryInBytes / self::BYTES_PER_MEGABYTE));
        }

        return $sentences;
    }

    /**
     * The pages are named per reason: "... on pages 1 and 8 (reason); pages 2 to 5 (other reason)". The pages after a
     * failed call were not tried, so the sentence says why their word boxes are missing, not that each of them failed.
     *
     * @param non-empty-array<int, WordBoxShortfall> $shortfalls by page index from 0
     */
    public static function sentenceOfTheMissingWordBoxes(array $shortfalls): string
    {
        $reasonsByPageIndex = array_map(static fn(WordBoxShortfall $shortfall): string => $shortfall->reason, $shortfalls);

        return 'The word boxes are missing and the place of rotated text is not known on ' . self::pagesPerReason($reasonsByPageIndex);
    }

    /**
     * The pages are named per reason, as in the sentence of the missing word boxes.
     *
     * @param non-empty-array<int, string> $reasonsByPageIndex by page index from 0
     */
    public static function sentenceOfThePagesNotTurned(array $reasonsByPageIndex): string
    {
        return 'The text is set sideways and could not be turned, so it is missing on ' . self::pagesPerReason($reasonsByPageIndex);
    }

    /**
     * "Page 9", "Pages 9 and 10", "Pages 9, 11 and 18 to 20".
     *
     * @param list<int> $pdfPages
     */
    public static function pagesAsRanges(array $pdfPages): string
    {
        $pages = array_values(array_unique($pdfPages));
        sort($pages);
        $parts = array_map(self::rangeText(...), self::runsOf($pages));
        $last = array_pop($parts);
        $listed = $parts === [] ? $last : implode(', ', $parts) . ' and ' . $last;
        $isOnePage = count($pages) === 1;

        return ($isOnePage ? 'Page ' : 'Pages ') . $listed;
    }

    /**
     * "pages 1 and 8 (reason); pages 2 to 5 (other reason)".
     *
     * @param non-empty-array<int, string> $reasonsByPageIndex by page index from 0
     */
    private static function pagesPerReason(array $reasonsByPageIndex): string
    {
        $pdfPagesByReason = [];
        foreach ($reasonsByPageIndex as $pageIndex => $reason) {
            $pdfPagesByReason[$reason][] = $pageIndex + 1;
        }

        $parts = [];
        foreach ($pdfPagesByReason as $reason => $pdfPages) {
            $parts[] = sprintf('%s (%s)', lcfirst(self::pagesAsRanges($pdfPages)), $reason);
        }

        return implode('; ', $parts);
    }

    /**
     * @param list<int> $scanPages
     */
    private static function sentenceOfTheScanPages(array $scanPages): string
    {
        $isOnePage = count(array_unique($scanPages)) === 1;

        return sprintf('%s had no text layer the layout could read; %s the plain text.', self::pagesAsRanges($scanPages), $isOnePage ? 'it got' : 'they got');
    }

    private static function sentenceOfTheLoss(WordCheck $wordCheck): string
    {
        $lost = $wordCheck->lost();
        $sentence = sprintf(
            '%d %s of the plain text %s missing from the document (%d without a known reason)',
            $lost,
            $lost === 1 ? 'word' : 'words',
            $lost === 1 ? 'is' : 'are',
            $wordCheck->lostWithoutReason,
        );
        $pages = self::pagesWithTheMostLostWords($wordCheck->pagesWithLoss);

        return $pages === [] ? $sentence . '.' : sprintf('%s, most on %s.', $sentence, lcfirst(self::pagesAsRanges($pages)));
    }

    /**
     * @param list<PageLoss> $pagesWithLoss
     *
     * @return list<int> the pages with the most lost words (then the lowest page number), in page order
     */
    private static function pagesWithTheMostLostWords(array $pagesWithLoss): array
    {
        usort($pagesWithLoss, static fn(PageLoss $a, PageLoss $b): int => [$b->lost(), $a->pdfPage] <=> [$a->lost(), $b->pdfPage]);
        $pages = array_map(static fn(PageLoss $page): int => $page->pdfPage, array_slice($pagesWithLoss, 0, self::MAX_PAGES_NAMED_FOR_THE_LOSS));
        sort($pages);

        return $pages;
    }

    /**
     * @param list<int> $sortedPages
     *
     * @return list<list<int>> the runs of consecutive pages; a run shorter than a range is split into single pages
     */
    private static function runsOf(array $sortedPages): array
    {
        $runs = [];
        foreach ($sortedPages as $page) {
            $lastIndex = array_key_last($runs);
            if ($lastIndex !== null && end($runs[$lastIndex]) === $page - 1) {
                $runs[$lastIndex][] = $page;
            } else {
                $runs[] = [$page];
            }
        }

        $parts = [];
        foreach ($runs as $run) {
            $parts = [...$parts, ...(count($run) >= self::MIN_PAGES_OF_A_RANGE ? [$run] : array_map(static fn(int $page): array => [$page], $run))];
        }

        return $parts;
    }

    /**
     * @param list<int> $run
     */
    private static function rangeText(array $run): string
    {
        return count($run) === 1 ? (string) $run[0] : sprintf('%d to %d', $run[0], end($run));
    }
}
