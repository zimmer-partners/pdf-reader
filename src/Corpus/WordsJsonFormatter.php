<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordAccount;
use PdfReader\Completeness\WordBag;

/**
 * Writes `<id>.words.json` of the corpus snapshot: what became of the words of pdftotext in the structured document,
 * which step lost how many, the lost words by page and the places of the suspicious forms.
 *
 * The end-to-end numbers compare the words of pdftotext with the document page by page (`WordAccount` with
 * `PageWordMatching`: a word counts as arrived only on its page, the page before or after, in a block without page, or in
 * a block that starts up to `PageWordMatching::MAX_PAGES_A_BLOCK_RUNS_ON` pages before and runs on to its page).
 * `found`, `joined`, `split` and `surplus` are those of the document itself. How the words the document lacks are told
 * apart depends on whether the git state lists the text it removes (`listed`: at least one state carries the key
 * `removed`).
 *
 * A listed document puts back the words of the text the library lists as removed rightly (page numbers, running headers,
 * second copies, ...), of all states, each on its page: the fall of `lost` is `onPurpose`. Then it puts back the words
 * of each reason of a loss with a reason (rotated text, text of a graphic, ...), in the order of the reason names and on
 * top of what was put back before: the fall is that reason's count in `lossWithReason`. What the last comparison still
 * misses is `lost` (and the lost words by page), but for the letters of a slanted watermark, which are `onPurpose`, too
 * (WordAccount); a step counts them as lost. A stage that drops text without an entry loses it, whatever its name.
 * For a listed state whose stages could not be traced only the reader's entries are known, so what the stages remove
 * counts as lost, and so do the rotated lines that the reader hands on to the stages and that none reads: they are lost
 * without a reason there.
 *
 * A listed document also names `lossWithReasonByPage` (page, then reason, then the words lost with that reason on the
 * page; the pages of a reason add up to its count in `lossWithReason`) and `removedTextsByPage` (page, then every listed
 * entry of all states with its reason, whether it is a loss, and its text). A state without the list has neither key.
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
 * The steps compare page by page (`PageWordMatching`, see StepFold), as end to end: a word that a step moves to a block
 * far from its page in the PDF is lost in that step. The words of a block of a draft that runs over two or more page
 * breaks count as the words of a long block, as in the document (StateWords::ofDraft).
 *
 * The bound of this definition: "on purpose" is a count per word, not per place. A word that is put back and that the
 * layout holds more often than pdftotext (a running header read twice) can offset a real loss of the same word
 * elsewhere in the document (measured without the list, where only the words of PageNumberRemover were put back: at
 * most 40 of the 40 423 words of the worst document). With the list every listed word is put back on its page, so the
 * bound can be wider; it is not measured again. And whatever is put back counts by definition, a heading the remover
 * drops wrongly too; that shows only in its step.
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

    /** The value of RemovalReason::Watermark; an old git state that the worker measures may not have the case. */
    private const string REASON_OF_A_WATERMARK = 'watermark';

    /**
     * The states are taken one by one and compared as they come: of their bags only the one before and the last are kept
     * (with their listed entries, which are small), so a long document does not hold the bag of every stage at once.
     *
     * @param string                                                                         $path         'layout', 'plain' or 'no-text'
     * @param WordBag                                                                        $source       the words of pdftotext
     * @param iterable<array{name: string, words: WordBag, removed?: list<ListedEntry>}>     $states       the states after the source in their order:
     *                                                                                                     'reading' (the layout), every stage, 'end'
     *                                                                                                     (the document); on the plain path only 'end';
     *                                                                                                     none for 'no-text'; `removed` holds the text
     *                                                                                                     the library lists as removed in that step
     * @param list<array{page: int, kind: string, text: string}>                             $records      the blocks of the document
     * @param bool                                                                           $stagesTraced false when the state did not hand out its stages
     */
    public static function json(string $path, WordBag $source, iterable $states, array $records, bool $stagesTraced = true): string
    {
        $steps = new StepFold($source);

        foreach ($states as $state) {
            $steps->add($state);
        }

        $account = $steps->isListed
            ? self::accountWithTheList($source, $steps->lastWords, $steps->entries)
            : WordAccount::of($source, $steps->lastWords, $steps->wordsRemovedOnPurpose, []);
        $lostByPage = $account->lostWithoutReasonByPage;

        $data = [
            'path' => $path,
            'stagesTraced' => $stagesTraced,
            'listed' => $steps->isListed,
            'words' => $account->words,
            'found' => $account->found,
            'joined' => $account->joined,
            'split' => $account->split,
            'lost' => $account->lostWithoutReason,
            'onPurpose' => $account->removedRightly,
            'lossWithReason' => (object) $account->lostWithReason,
            'surplus' => $account->surplus,
            'steps' => $steps->rows(),
            'lostCountByPage' => self::countLostWordsByPage($lostByPage),
            'lostByPage' => self::listMostFrequentLostWordsByPage($lostByPage),
            'forms' => self::findForms($records),
        ];

        if ($steps->isListed) {
            $data['lossWithReasonByPage'] = self::countLossWithReasonByPage($account->lostWithReasonByPage);
            $data['removedTextsByPage'] = self::listRemovedTextsByPage($steps->entries);
        }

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
     * The end-to-end account of a listed document: the words of the rightful entries of all states are put back, then
     * the words of each loss reason, last the letters of the slanted watermarks (WordAccount).
     *
     * @param list<ListedEntry> $entries the listed entries of all states
     */
    private static function accountWithTheList(WordBag $source, WordBag $lastWords, array $entries): WordAccount
    {
        $lossByReason = array_map(StateWords::ofRemovedTexts(...), self::lossEntriesByReason($entries));

        $rightfulEntries = StateWords::entriesOfTheKind($entries, false);
        $watermarks = array_values(array_filter($rightfulEntries, static fn(array $entry): bool => $entry['reason'] === self::REASON_OF_A_WATERMARK));

        return WordAccount::of($source, $lastWords, StateWords::ofRemovedTexts($rightfulEntries), $lossByReason, StateWords::ofRemovedTexts($watermarks));
    }

    /**
     * @param list<ListedEntry> $entries
     *
     * @return array<string, list<ListedEntry>> the loss entries by reason, the reasons in byte order
     */
    private static function lossEntriesByReason(array $entries): array
    {
        $byReason = [];

        foreach (StateWords::entriesOfTheKind($entries, true) as $entry) {
            $byReason[$entry['reason']][] = $entry;
        }

        ksort($byReason, SORT_STRING);

        return $byReason;
    }

    /**
     * The words lost with a reason on every page that lost some, by page and reason, as JSON objects.
     *
     * @param array<int, array<string, int>> $lossByPage page => reason => words, only counts above 0, sorted by page and
     *                                                   by reason (WordAccount)
     */
    private static function countLossWithReasonByPage(array $lossByPage): object
    {
        return (object) array_map(static fn(array $byReason): object => (object) $byReason, $lossByPage);
    }

    /**
     * Every listed entry of all states by its page, in the order the states listed them: what a person reads beside the
     * page to see what was removed there. Not capped (a long report lists a few thousand entries).
     *
     * @param list<ListedEntry> $entries
     */
    private static function listRemovedTextsByPage(array $entries): object
    {
        $pages = [];

        foreach ($entries as $entry) {
            $pages[$entry['page']][] = ['reason' => $entry['reason'], 'isLoss' => $entry['isLoss'], 'text' => $entry['text']];
        }

        ksort($pages);

        return (object) $pages;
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
