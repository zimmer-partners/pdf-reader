<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Completeness\WordComparison;

/**
 * Writes `<id>.words.json` of the corpus snapshot: what became of the words of pdftotext in the structured document,
 * which step lost how many, the lost words by page and the places of the suspicious forms.
 *
 * The end-to-end numbers compare the words of pdftotext with the document. The words that a stage named in
 * STAGES_THAT_REMOVE_ON_PURPOSE dropped (page numbers, running headers), each on its page of the state before that
 * stage, are put back into the document for a second comparison: what that comparison still misses is `lost` (and the
 * lost words by page), what it finds beyond the first is `onPurpose`. So a running header that pdftotext glued
 * ("Aufgabenund") and the layout cut ("Aufgaben- und") is on purpose, too: its pieces are matched as a split word.
 * `found`, `joined`, `split` and `surplus` are those of the document itself, so `found + joined + split + lost +
 * onPurpose` is `words`: where putting the removed words back would lose more than the document alone (a removed word
 * that the document glued to its neighbour no longer reconciles the glued word), the plain comparison stands and
 * `onPurpose` is 0. The steps compare every state with the one before it, so a word that a stage drops and a later one
 * brings back shows in the steps but not end to end.
 *
 * The bound of this definition: "on purpose" is a count per word, not per place. A word that the remover drops and that
 * the layout holds more often than pdftotext (a running header read twice) can offset a real loss of the same word
 * elsewhere in the document (measured: at most 40 of the 40 423 words of the worst document). And whatever the remover
 * drops is on purpose by definition, a heading it drops wrongly too; that shows only in its step.
 *
 * The worker of the corpus comparison loads this file against old git states: it uses only `PdfReader\Completeness`
 * and the suspicious forms of this checkout.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordsJsonFormatter
{
    /** The most distinct lost words a page lists, the most frequent first (`lostCountByPage` stays complete). */
    public const MAX_LOST_WORDS_LISTED_PER_PAGE = 30;

    /** The most pages that list their lost words, those with the most lost words. */
    public const MAX_PAGES_WITH_LISTED_WORDS = 60;

    public const MAX_PLACES_PER_FORM = 3;

    /**
     * The stages whose losses are meant: they remove page numbers and running headers. `RunningHeaderRemover` is the
     * stage that removed running headers in the states before 2.0.0.
     */
    public const STAGES_THAT_REMOVE_ON_PURPOSE = ['PageNumberRemover', 'RunningHeaderRemover'];

    /** The name of the state of the layout as the reader gave it, before any stage. */
    public const STEP_OF_READING = 'reading';

    /** The name of the state of the finished document. */
    public const STEP_OF_THE_END = 'end';

    /** The document was read from its layout. */
    public const PATH_LAYOUT = 'layout';

    /** The document was read from the plain text of pdftotext (the layout had too little text or could not be structured). */
    public const PATH_PLAIN = 'plain';

    /** The document holds too little text to be read: it has no numbers. */
    public const PATH_NO_TEXT = 'no-text';

    /** The measure itself failed: the file holds the error only. */
    public const PATH_FAILED = 'failed';

    /**
     * @param string                                             $path         'layout', 'plain' or 'no-text'
     * @param WordBag                                            $source       the words of pdftotext
     * @param list<array{name: string, words: WordBag}>          $states       the states after the source in their order:
     *                                                                         'reading' (the layout), every stage, 'end'
     *                                                                         (the document); on the plain path only 'end';
     *                                                                         none for 'no-text'
     * @param list<array{page: int, kind: string, text: string}> $records      the blocks of the document
     * @param bool                                               $stagesTraced false when the state did not hand out its stages
     */
    public static function json(string $path, WordBag $source, array $states, array $records, bool $stagesTraced = true): string
    {
        $comparison = new WordComparison();
        $lastWords = $states === [] ? WordBag::fromPages([]) : $states[count($states) - 1]['words'];
        $end = $comparison->compare($source, $lastWords);
        $withWordsPutBack = $comparison->compare($source, $lastWords->mergedWith(self::collectWordsRemovedOnPurpose($source, $states)));
        // Put back, a removed word can stop reconciling a word that the document glued it to: then the plain comparison
        // stands and nothing counts as on purpose, so every word of pdftotext stays in exactly one number.
        $withoutLossesOnPurpose = $withWordsPutBack->lost <= $end->lost ? $withWordsPutBack : $end;
        $lostByPage = $withoutLossesOnPurpose->lostByPage;

        $data = [
            'path' => $path,
            'stagesTraced' => $stagesTraced,
            'words' => $source->total(),
            'found' => $end->found,
            'joined' => $end->joined,
            'split' => $end->split,
            'lost' => $withoutLossesOnPurpose->lost,
            'onPurpose' => $end->lost - $withoutLossesOnPurpose->lost,
            'surplus' => $end->surplus,
            'steps' => self::compareEveryStepWithTheOneBefore($source, $states),
            'lostCountByPage' => self::countLostWordsByPage($lostByPage),
            'lostByPage' => self::listMostFrequentLostWordsByPage($lostByPage),
            'forms' => self::findForms($records),
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * The words file of a document whose measure failed: the class and message of the error on one line, no numbers, so
     * the report names the document instead of leaving it out silently.
     */
    public static function jsonOfAFailedMeasure(\Throwable $error): string
    {
        $data = [
            'path' => self::PATH_FAILED,
            'error' => $error::class . ': ' . str_replace(["\r\n", "\r", "\n"], ' ', $error->getMessage()),
        ];

        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @param list<array{name: string, words: WordBag}> $states
     *
     * @return list<array{name: string, lost: int, surplus: int}>
     */
    private static function compareEveryStepWithTheOneBefore(WordBag $source, array $states): array
    {
        $comparison = new WordComparison();
        $steps = [];
        $before = $source;

        foreach ($states as $state) {
            $difference = $comparison->compare($before, $state['words']);
            $steps[] = ['name' => $state['name'], 'lost' => $difference->lost, 'surplus' => $difference->surplus];
            $before = $state['words'];
        }

        return $steps;
    }

    /**
     * The words that the stages named in STAGES_THAT_REMOVE_ON_PURPOSE lost, each on its page of the state before it.
     *
     * @param list<array{name: string, words: WordBag}> $states
     */
    private static function collectWordsRemovedOnPurpose(WordBag $source, array $states): WordBag
    {
        $comparison = new WordComparison();
        $removed = WordBag::fromPages([]);
        $before = $source;

        foreach ($states as $state) {
            if (in_array($state['name'], self::STAGES_THAT_REMOVE_ON_PURPOSE, true)) {
                $removed = $removed->mergedWith(WordBag::fromCountsByPage($comparison->compare($before, $state['words'])->lostByPage));
            }

            $before = $state['words'];
        }

        return $removed;
    }

    /**
     * Every page with lost words and how many it lost, by page number, as a JSON object.
     *
     * @param array<int, array<array-key, int>> $lostByPage page => word => count
     */
    private static function countLostWordsByPage(array $lostByPage): object
    {
        $counts = array_map(array_sum(...), $lostByPage);
        ksort($counts);

        return (object) $counts;
    }

    /**
     * The lost words of the MAX_PAGES_WITH_LISTED_WORDS pages with the most lost words, by page number, each with its
     * MAX_LOST_WORDS_LISTED_PER_PAGE most frequent words (by count descending, then by word), as JSON objects (pages
     * and words of digits stay object keys).
     *
     * @param array<int, array<array-key, int>> $lostByPage page => word => count
     */
    private static function listMostFrequentLostWordsByPage(array $lostByPage): object
    {
        $counts = array_map(array_sum(...), $lostByPage);
        $pages = array_keys($counts);
        usort($pages, static fn(int $a, int $b): int => [$counts[$b], $a] <=> [$counts[$a], $b]);
        $listedPages = array_slice($pages, 0, self::MAX_PAGES_WITH_LISTED_WORDS);
        sort($listedPages);
        $byPage = [];

        foreach ($listedPages as $page) {
            $words = $lostByPage[$page];
            // strcmp, not <=>: words of digits are int keys, and <=> on mixed numeric texts is no order ("10" < "1a" < "9").
            uksort($words, static fn(int|string $a, int|string $b): int => $words[$b] <=> $words[$a] ?: strcmp((string) $a, (string) $b));
            $byPage[$page] = (object) array_slice($words, 0, self::MAX_LOST_WORDS_LISTED_PER_PAGE, true);
        }

        return (object) $byPage;
    }

    /**
     * @param list<array{page: int, kind: string, text: string}> $records
     *
     * @return array<string, array{count: int, places: list<array{page: int, text: string}>}>
     */
    private static function findForms(array $records): array
    {
        $forms = [];

        foreach (SuspiciousForms::all() as $form) {
            $places = $form->placesIn($records);
            $forms[$form->name()] = ['count' => count($places), 'places' => array_slice($places, 0, self::MAX_PLACES_PER_FORM)];
        }

        return $forms;
    }
}
