<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\WordBag;
use PdfReader\Completeness\WordComparison;

/**
 * Writes `<id>.words.json` of the corpus snapshot: what became of the words of pdftotext in the structured document,
 * which step lost how many, the lost words by page and the places of the suspicious forms.
 *
 * The end-to-end numbers compare the words of pdftotext with the document. A word that a stage named in
 * STAGES_THAT_REMOVE_ON_PURPOSE dropped (page numbers, running headers) and that the document lacks is counted as
 * `onPurpose`, not as `lost`. The steps compare every state with the one before it, so a word that a stage drops and a
 * later one brings back shows in the steps but not end to end.
 *
 * The worker of the corpus comparison loads this file against old git states: it uses only `PdfReader\Completeness`
 * and the suspicious forms of this checkout.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class WordsJsonFormatter
{
    /** The most occurrences of lost words the snapshot lists by page (the counts stay complete). */
    public const MAX_LOST_WORDS_LISTED = 400;

    public const MAX_PLACES_PER_FORM = 3;

    /** The stages whose losses are meant: they remove page numbers and running headers. */
    public const STAGES_THAT_REMOVE_ON_PURPOSE = ['PageNumberRemover'];

    /** The name of the state of the layout as the reader gave it, before any stage. */
    public const STEP_OF_READING = 'reading';

    /** The name of the state of the finished document. */
    public const STEP_OF_THE_END = 'end';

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
        $onPurposeByWord = self::countLossesOnPurposeByWord($end->lostWords, self::sumLossesOfStagesOnPurpose($source, $states));
        $onPurpose = array_sum($onPurposeByWord);
        $lostByPage = self::listLostWordsByPage(self::takeOffLossesOnPurpose($end->lostByPage, $onPurposeByWord));

        $data = [
            'path' => $path,
            'stagesTraced' => $stagesTraced,
            'words' => $source->total(),
            'found' => $end->found,
            'joined' => $end->joined,
            'split' => $end->split,
            'lost' => $end->lost - $onPurpose,
            'onPurpose' => $onPurpose,
            'surplus' => $end->surplus,
            'steps' => self::compareEveryStepWithTheOneBefore($source, $states),
            'lostByPage' => $lostByPage['byPage'],
            'lostWordsListed' => $lostByPage['listed'],
            'forms' => self::findForms($records),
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
     * @param list<array{name: string, words: WordBag}> $states
     *
     * @return array<array-key, int> word => how often the stages that remove on purpose lost it
     */
    private static function sumLossesOfStagesOnPurpose(WordBag $source, array $states): array
    {
        $comparison = new WordComparison();
        $losses = [];
        $before = $source;

        foreach ($states as $state) {
            if (in_array($state['name'], self::STAGES_THAT_REMOVE_ON_PURPOSE, true)) {
                foreach ($comparison->compare($before, $state['words'])->lostWords as $word => $count) {
                    $losses[$word] = ($losses[$word] ?? 0) + $count;
                }
            }

            $before = $state['words'];
        }

        return $losses;
    }

    /**
     * @param array<array-key, int> $lostWords      word => how often it is lost end to end
     * @param array<array-key, int> $lossesOnPurpose word => how often a stage on purpose lost it
     *
     * @return array<array-key, int> word => how many of its end-to-end losses are on purpose
     */
    private static function countLossesOnPurposeByWord(array $lostWords, array $lossesOnPurpose): array
    {
        $onPurpose = [];

        foreach ($lostWords as $word => $count) {
            $taken = min($count, $lossesOnPurpose[$word] ?? 0);

            if ($taken > 0) {
                $onPurpose[$word] = $taken;
            }
        }

        return $onPurpose;
    }

    /**
     * @param array<int, array<array-key, int>> $lostByPage page => word => count
     * @param array<array-key, int>             $onPurpose  word => count to take off, from the first page on
     *
     * @return array<int, array<array-key, int>> page => word => count, by page number, without empty pages
     */
    private static function takeOffLossesOnPurpose(array $lostByPage, array $onPurpose): array
    {
        ksort($lostByPage);
        $rest = [];

        foreach ($lostByPage as $page => $words) {
            foreach ($words as $word => $count) {
                $taken = min($count, $onPurpose[$word] ?? 0);
                $onPurpose[$word] = ($onPurpose[$word] ?? 0) - $taken;

                if ($count > $taken) {
                    $rest[$page][$word] = $count - $taken;
                }
            }
        }

        return $rest;
    }

    /**
     * The lost words by page as JSON objects (pages and words of digits stay object keys), words by count descending,
     * then by name, at most MAX_LOST_WORDS_LISTED occurrences in all.
     *
     * @param array<int, array<array-key, int>> $lostByPage page => word => count, by page number
     *
     * @return array{byPage: object, listed: int}
     */
    private static function listLostWordsByPage(array $lostByPage): array
    {
        $byPage = [];
        $listed = 0;

        foreach ($lostByPage as $page => $words) {
            uksort($words, static fn(int|string $a, int|string $b): int => [$words[$b], (string) $a] <=> [$words[$a], (string) $b]);
            $listedWords = [];

            foreach ($words as $word => $count) {
                $shown = min($count, self::MAX_LOST_WORDS_LISTED - $listed);

                if ($shown > 0) {
                    $listedWords[$word] = $shown;
                    $listed += $shown;
                }
            }

            if ($listedWords !== []) {
                $byPage[$page] = (object) $listedWords;
            }
        }

        return ['byPage' => (object) $byPage, 'listed' => $listed];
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
