<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Layout\WordBoxShortfall;

/**
 * Reads the word boxes of the pages that the layout reader asked for, several pages with one call of pdftotext. Unlike
 * the drawn rules a shortfall concerns single pages: the pages that were read keep their boxes. A range whose answer is over
 * the output limit or damaged is halved down to the page that causes it; after a call that failed or ran out of time no
 * further one starts.
 *
 * @internal Helper of the poppler extractor, not part of the public API.
 */
final class WordBoxCollector
{
    /**
     * Pages from the first to the last one of a call. A page of the corpora usually has 36 to 63 kB of word boxes, so a
     * call of this length usually writes at most about 2.5 MB, far below the output limit of 8 MB. The largest page has
     * 464 kB; a range of such pages over the limit is halved.
     */
    private const int MAX_PAGES_PER_CALL = 40;

    /**
     * Pages between two asked ones that are read along. On the corpora starting pdftotext takes about as long as reading
     * one page (0.03 to 0.09 seconds), so a few pages too many cost no more than another call.
     */
    private const int MAX_GAP_BETWEEN_PAGES_OF_ONE_CALL = 2;

    private const string UNREADABLE_ANSWER = 'the word boxes of pdftotext cannot be read';

    /**
     * @param \Closure(int, int): string $runPdftotext writes the word boxes of the pages with the given first and last
     *                                                 number (from 1); throws a TextExtractionFailedException
     */
    public function __construct(
        private readonly WordBoxReader $reader,
        private readonly \Closure $runPdftotext,
    ) {}

    /**
     * @param list<int> $pageIndexes the pages from 0, in any order
     */
    public function collect(array $pageIndexes): WordBoxScan
    {
        $boxes = [];
        $shortfalls = [];
        $sortedPageIndexes = array_unique($pageIndexes);
        sort($sortedPageIndexes);
        $openRanges = $this->groupIntoRanges($sortedPageIndexes);

        while ($openRanges !== []) {
            $range = array_shift($openRanges);
            $answer = $this->readRange($range);

            if ($answer instanceof WordBoxShortfall && !$answer->isSameOnEveryReading) {
                $shortfalls += array_fill_keys(array_merge($range, ...$openRanges), $answer);
                break;
            }

            if ($answer instanceof WordBoxShortfall) {
                if (count($range) > 1) {
                    array_unshift($openRanges, ...array_chunk($range, intdiv(count($range) + 1, 2)));
                } else {
                    $shortfalls[$range[0]] = $answer;
                }

                continue;
            }

            $askedPages = array_flip($range);
            $boxes += array_intersect_key($answer, $askedPages);
            $missingPages = array_keys(array_diff_key($askedPages, $answer));
            $shortfalls += array_fill_keys($missingPages, WordBoxShortfall::onEveryReading(self::UNREADABLE_ANSWER));
        }

        return new WordBoxScan($boxes, $shortfalls);
    }

    /**
     * @param non-empty-list<int> $range
     *
     * @return non-empty-array<int, PageWordBoxes>|WordBoxShortfall the readable pages by page index, with the pages
     *                                                              between the asked ones, or why there is none
     */
    private function readRange(array $range): array|WordBoxShortfall
    {
        try {
            $xhtml = ($this->runPdftotext)($range[0] + 1, $range[array_key_last($range)] + 1);
            $boxes = $this->reader->readPages($xhtml, $range[0]);
        } catch (TextExtractionFailedException $error) {
            return $error->getCode() === ProcessRunner::TOO_MUCH_OUTPUT_CODE
                ? WordBoxShortfall::onEveryReading($error->getMessage())
                : WordBoxShortfall::ofThisReading($error->getMessage());
        } catch (\Throwable $error) {
            // An unexpected fault beside the layout must only cost the word boxes, never the conversion.
            return WordBoxShortfall::ofThisReading(WordBoxShortfall::reasonOfAnUnexpectedFault($error));
        }

        return $boxes === [] ? WordBoxShortfall::onEveryReading(self::UNREADABLE_ANSWER) : $boxes;
    }

    /**
     * @param list<int> $pageIndexes in ascending order
     *
     * @return list<non-empty-list<int>> the asked pages of each call
     */
    private function groupIntoRanges(array $pageIndexes): array
    {
        $ranges = [];
        $range = [];

        foreach ($pageIndexes as $pageIndex) {
            if ($range !== [] && !$this->fitsIntoRange($pageIndex, $range)) {
                $ranges[] = $range;
                $range = [];
            }

            $range[] = $pageIndex;
        }

        return $range === [] ? $ranges : [...$ranges, $range];
    }

    /**
     * @param non-empty-list<int> $range
     */
    private function fitsIntoRange(int $pageIndex, array $range): bool
    {
        $pagesBetween = $pageIndex - $range[array_key_last($range)] - 1;
        $pagesOfCall = $pageIndex - $range[0] + 1;

        return $pagesBetween <= self::MAX_GAP_BETWEEN_PAGES_OF_ONE_CALL && $pagesOfCall <= self::MAX_PAGES_PER_CALL;
    }
}
