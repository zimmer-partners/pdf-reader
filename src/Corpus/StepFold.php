<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Completeness\PageWordMatching;
use PdfReader\Completeness\WordBag;
use PdfReader\Completeness\WordComparison;
use PdfReader\Completeness\WordDifference;

/**
 * Compares every state of the word measure with the one before it as the states come, page by page
 * (`PageWordMatching`: a word counts as kept only on its page, a neighbouring page, page 0 or in a long block that runs
 * on to it). Of the bags of the states it keeps only the one before and the last (with the listed entries, which are
 * small), so a long document does not hold the bag of every stage at once.
 *
 * A document is listed when at least one state carries the key `removed`; that is known only after the last state, so
 * the rows of both kinds are kept and `rows()` gives the right ones. The rows of a listed document: `lost` is what a
 * step loses with the words of its entries put back, `surplus` that of its own state, `onPurpose` and `withReason` the
 * words of its rightful and of its loss entries. Where putting the entries back would lose more than the state alone (a
 * listed "Aus-" keeps "schuss" from reconciling a joined "Ausschuss"), the plain comparison's `lost` stands, as end to
 * end.
 *
 * The words removed on purpose of a document without the list (the stages named in
 * WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE) still come from the comparison of whole states (`WordComparison`),
 * as before the steps were compared page by page, so the end-to-end numbers of the old git states stay as they were: a
 * word that the remover's state holds on a far page is no word removed on purpose.
 *
 * The worker of the corpus comparison loads this file against old git states: it uses only `PdfReader\Completeness`
 * and StateWords of this checkout.
 *
 * @phpstan-import-type ListedEntry from StateWords
 *
 * @phpstan-type State array{name: string, words: WordBag, removed?: list<ListedEntry>}
 * @phpstan-type PlainRow array{name: string, lost: int, surplus: int}
 * @phpstan-type ListedRow array{name: string, lost: int, surplus: int, onPurpose: int, withReason: int}
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class StepFold
{
    /** Whether a state seen so far carries the key `removed`. */
    public private(set) bool $isListed = false;

    /** The words of the last state seen (none before the first). */
    public private(set) WordBag $lastWords;

    /** @var list<ListedEntry> the listed entries of all states seen, in their order */
    public private(set) array $entries = [];

    /**
     * The words that the stages named in WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE lost, compared as whole
     * states (`WordComparison`), each on its page of the state before it.
     */
    public private(set) WordBag $wordsRemovedOnPurpose;

    /** @var list<PlainRow> */
    private array $plainRows = [];

    /** @var list<ListedRow> */
    private array $listedRows = [];

    private WordBag $before;

    private readonly PageWordMatching $comparison;

    private readonly WordComparison $wholeComparison;

    /** @param WordBag $source the words of pdftotext, the state before the first */
    public function __construct(WordBag $source)
    {
        $this->before = $source;
        $this->lastWords = WordBag::fromPages([]);
        $this->wordsRemovedOnPurpose = WordBag::fromPages([]);
        $this->comparison = new PageWordMatching();
        $this->wholeComparison = new WordComparison();
    }

    /** @param State $state the next state */
    public function add(array $state): void
    {
        $difference = $this->comparison->compare($this->before, $state['words']);
        $this->plainRows[] = ['name' => $state['name'], 'lost' => $difference->lost, 'surplus' => $difference->surplus];
        $this->listedRows[] = $this->listedRowOf($state, $difference);

        if (in_array($state['name'], WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE, true)) {
            $lostByPage = $this->wholeComparison->compare($this->before, $state['words'])->lostByPage;
            $this->wordsRemovedOnPurpose = $this->wordsRemovedOnPurpose->mergedWith(WordBag::fromCountsByPage($lostByPage));
        }

        if (array_key_exists('removed', $state)) {
            $this->isListed = true;
            array_push($this->entries, ...$state['removed']);
        }

        $this->before = $state['words'];
        $this->lastWords = $state['words'];
    }

    /** @return list<PlainRow>|list<ListedRow> the rows of the steps seen: the listed ones when the document is listed */
    public function rows(): array
    {
        return $this->isListed ? $this->listedRows : $this->plainRows;
    }

    /**
     * @param State $state
     *
     * @return ListedRow
     */
    private function listedRowOf(array $state, WordDifference $difference): array
    {
        $entries = $state['removed'] ?? [];
        $rightful = StateWords::ofRemovedTexts(StateWords::entriesOfTheKind($entries, false));
        $losses = StateWords::ofRemovedTexts(StateWords::entriesOfTheKind($entries, true));
        $withEntries = $rightful->total() + $losses->total() === 0
            ? $difference
            : $this->comparison->compare($this->before, $state['words']->mergedWith($rightful)->mergedWith($losses));

        return [
            'name' => $state['name'],
            'lost' => min($difference->lost, $withEntries->lost),
            'surplus' => $difference->surplus,
            'onPurpose' => $rightful->total(),
            'withReason' => $losses->total(),
        ];
    }
}
