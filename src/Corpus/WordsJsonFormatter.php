<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Completeness\WordComparison;
use PdfReader\Completeness\WordDifference;

/**
 * Writes `<id>.words.json` of the corpus snapshot: what became of the words of pdftotext in the structured document,
 * which step lost how many, the lost words by page and the places of the suspicious forms.
 *
 * The end-to-end numbers compare the words of pdftotext with the document. `found`, `joined`, `split` and `surplus` are
 * those of the document itself. How the words the document lacks are told apart depends on whether the git state lists
 * the text it removes (`listed`: at least one state carries the key `removed`).
 *
 * A listed document puts back the words of the text the library lists as removed rightly (page numbers, running headers,
 * second copies, ...), of all states, each on its page: the fall of `lost` is `onPurpose`. Then it puts back the words
 * of each reason of a loss with a reason (rotated text, text of a graphic, ...), in the order of the reason names and on
 * top of what was put back before: the fall is that reason's count in `lossWithReason`. What the last comparison still
 * misses is `lost` (and the lost words by page). A stage that drops text without an entry loses it, whatever its name.
 * For a listed state whose stages could not be traced only the reader's entries are known, so what the stages remove
 * counts as lost.
 *
 * A document without the list (a git state from before it) puts back the words that a stage named in
 * STAGES_THAT_REMOVE_ON_PURPOSE dropped (page numbers, running headers), each on its page of the state before that
 * stage: the fall of `lost` is `onPurpose`, and `lossWithReason` is empty. So a running header that pdftotext glued
 * ("Aufgabenund") and the layout cut ("Aufgaben- und") is on purpose, too: its pieces are matched as a split word.
 *
 * Either way `found + joined + split + lost + onPurpose + sum(lossWithReason)` is `words`: where putting words back
 * would lose more than the comparison before (a removed word that the document glued to its neighbour no longer
 * reconciles the glued word), the comparison before stands and those words count 0. The steps compare every state with
 * the one before it, so a word that a stage drops and a later one brings back shows in the steps but not end to end; in
 * a listed document a step compares with the words of its own entries put back and names their totals (`onPurpose`,
 * `withReason`).
 *
 * The bound of this definition: "on purpose" is a count per word, not per place. A word that is put back and that the
 * layout holds more often than pdftotext (a running header read twice) can offset a real loss of the same word
 * elsewhere in the document (measured without the list, where only the words of PageNumberRemover were put back: at
 * most 40 of the 40 423 words of the worst document). With the list every listed word is put back on its page, so the
 * bound can be wider; it is not measured again. And whatever is put back counts by definition, a heading the remover drops wrongly too; that shows only in its step.
 *
 * The worker of the corpus comparison loads this file against old git states: it uses only `PdfReader\Completeness`,
 * StateWords and the suspicious forms of this checkout.
 *
 * @phpstan-import-type ListedEntry from StateWords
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
     * @param string                                                                                           $path         'layout', 'plain' or 'no-text'
     * @param WordBag                                                                                          $source       the words of pdftotext
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}>                           $states       the states after the source in their order:
     *                                                                                                                       'reading' (the layout), every stage, 'end'
     *                                                                                                                       (the document); on the plain path only 'end';
     *                                                                                                                       none for 'no-text'; `removed` holds the text
     *                                                                                                                       the library lists as removed in that step
     * @param list<array{page: int, kind: string, text: string}>                                               $records      the blocks of the document
     * @param bool                                                                                             $stagesTraced false when the state did not hand out its stages
     */
    public static function json(string $path, WordBag $source, array $states, array $records, bool $stagesTraced = true): string
    {
        $lastWords = $states === [] ? WordBag::fromPages([]) : $states[count($states) - 1]['words'];
        $end = (new WordComparison())->compare($source, $lastWords);
        $isListed = self::isAnyStateListed($states);
        $account = $isListed
            ? self::accountWithTheList($source, $lastWords, $end, $states)
            : self::accountWithTheStagesThatRemoveOnPurpose($source, $lastWords, $end, $states);
        $lostByPage = $account['last']->lostByPage;

        $data = [
            'path' => $path,
            'stagesTraced' => $stagesTraced,
            'listed' => $isListed,
            'words' => $source->total(),
            'found' => $end->found,
            'joined' => $end->joined,
            'split' => $end->split,
            'lost' => $account['last']->lost,
            'onPurpose' => $account['onPurpose'],
            'lossWithReason' => (object) $account['lossWithReason'],
            'surplus' => $end->surplus,
            'steps' => $isListed ? self::compareEveryListedStepWithTheOneBefore($source, $states) : self::compareEveryStepWithTheOneBefore($source, $states),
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
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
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
     * The steps of a listed document: `lost` is what a step loses with the words of its entries put back, `surplus` that
     * of its own state, `onPurpose` and `withReason` the words of its rightful and of its loss entries. Where putting the
     * entries back would lose more than the state alone (a listed "Aus-" keeps "schuss" from reconciling a joined
     * "Ausschuss"), the plain comparison's `lost` stands, as end to end.
     *
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
     *
     * @return list<array{name: string, lost: int, surplus: int, onPurpose: int, withReason: int}>
     */
    private static function compareEveryListedStepWithTheOneBefore(WordBag $source, array $states): array
    {
        $comparison = new WordComparison();
        $steps = [];
        $before = $source;

        foreach ($states as $state) {
            $entries = $state['removed'] ?? [];
            $rightful = StateWords::ofRemovedTexts(self::entriesOfTheKind($entries, false));
            $losses = StateWords::ofRemovedTexts(self::entriesOfTheKind($entries, true));
            $difference = $comparison->compare($before, $state['words']);
            $withEntries = $rightful->total() + $losses->total() === 0
                ? $difference
                : $comparison->compare($before, $state['words']->mergedWith($rightful)->mergedWith($losses));
            $steps[] = [
                'name' => $state['name'],
                'lost' => min($difference->lost, $withEntries->lost),
                'surplus' => $difference->surplus,
                'onPurpose' => $rightful->total(),
                'withReason' => $losses->total(),
            ];
            $before = $state['words'];
        }

        return $steps;
    }

    /**
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
     */
    private static function isAnyStateListed(array $states): bool
    {
        foreach ($states as $state) {
            if (array_key_exists('removed', $state)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The end-to-end account of a document without the list: the words the stages of STAGES_THAT_REMOVE_ON_PURPOSE
     * dropped are put back.
     *
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
     *
     * @return array{last: WordDifference, onPurpose: int, lossWithReason: array<string, int>}
     */
    private static function accountWithTheStagesThatRemoveOnPurpose(WordBag $source, WordBag $lastWords, WordDifference $end, array $states): array
    {
        $putBack = self::putWordsBack($source, $lastWords, $end, self::collectWordsRemovedOnPurpose($source, $states));

        return ['last' => $putBack['difference'], 'onPurpose' => $putBack['fall'], 'lossWithReason' => []];
    }

    /**
     * The end-to-end account of a listed document: first the words of the rightful entries of all states are put back
     * (their fall of `lost` is `onPurpose`), then the words of each loss reason in the order of the reason names, each on
     * top of what was put back before (its fall is its loss with a reason).
     *
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
     *
     * @return array{last: WordDifference, onPurpose: int, lossWithReason: array<string, int>}
     */
    private static function accountWithTheList(WordBag $source, WordBag $lastWords, WordDifference $end, array $states): array
    {
        $entries = array_merge(...array_map(static fn(array $state): array => $state['removed'] ?? [], $states));
        $rightful = self::putWordsBack($source, $lastWords, $end, StateWords::ofRemovedTexts(self::entriesOfTheKind($entries, false)));
        $current = $rightful;
        $lossWithReason = [];

        foreach (self::lossEntriesByReason($entries) as $reason => $entriesOfTheReason) {
            $current = self::putWordsBack($source, $current['words'], $current['difference'], StateWords::ofRemovedTexts($entriesOfTheReason));

            if ($current['fall'] > 0) {
                $lossWithReason[$reason] = $current['fall'];
            }
        }

        return ['last' => $current['difference'], 'onPurpose' => $rightful['fall'], 'lossWithReason' => $lossWithReason];
    }

    /**
     * Compares the source with the words put back into the document. Where putting them back would lose more than
     * before (a removed word that the document glued to its neighbour no longer reconciles the glued word), the
     * comparison before stands and the fall is 0, so every word of pdftotext stays in exactly one number.
     *
     * @return array{words: WordBag, difference: WordDifference, fall: int} the words compared, their comparison and how
     *                                                                      many lost words the words put back account for
     */
    private static function putWordsBack(WordBag $source, WordBag $document, WordDifference $before, WordBag $wordsToPutBack): array
    {
        if ($wordsToPutBack->total() === 0) {
            return ['words' => $document, 'difference' => $before, 'fall' => 0];
        }

        $withWordsPutBack = $document->mergedWith($wordsToPutBack);
        $after = (new WordComparison())->compare($source, $withWordsPutBack);

        if ($after->lost > $before->lost) {
            return ['words' => $document, 'difference' => $before, 'fall' => 0];
        }

        return ['words' => $withWordsPutBack, 'difference' => $after, 'fall' => $before->lost - $after->lost];
    }

    /**
     * @param list<ListedEntry> $entries
     *
     * @return list<ListedEntry> the loss entries when $isLoss, else the rightful ones
     */
    private static function entriesOfTheKind(array $entries, bool $isLoss): array
    {
        return array_values(array_filter($entries, static fn(array $entry): bool => $entry['isLoss'] === $isLoss));
    }

    /**
     * @param list<ListedEntry> $entries
     *
     * @return array<string, list<ListedEntry>> the loss entries by reason, the reasons in byte order
     */
    private static function lossEntriesByReason(array $entries): array
    {
        $byReason = [];

        foreach (self::entriesOfTheKind($entries, true) as $entry) {
            $byReason[$entry['reason']][] = $entry;
        }

        ksort($byReason, SORT_STRING);

        return $byReason;
    }

    /**
     * The words that the stages named in STAGES_THAT_REMOVE_ON_PURPOSE lost, each on its page of the state before it.
     *
     * @param list<array{name: string, words: WordBag, removed?: list<ListedEntry>}> $states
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
