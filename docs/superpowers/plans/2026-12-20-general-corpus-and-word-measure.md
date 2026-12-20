# General corpus and word measure (part 8a) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A corpus of general documents and a measure of lost words in the corpus tool, with the loss assigned to the step where it arises, five counters of suspicious forms, a report and one guardrail.

**Architecture:** A dependency-free core `PdfReader\Completeness` (split text into words, multiset of words with pages, comparison with reconciliation). The corpus tool traces the stage chain of a git state from outside, writes `<id>.words.json` beside the snapshots, and a new command `bin/corpus words` reports it. Nothing of the reading changes.

**Tech Stack:** PHP 8.4, `ext-intl` (Normalizer; `require-dev`), PHPUnit 13, poppler 26.10 (`pdftotext`), git flow.

**Spec:** `docs/superpowers/specs/2026-12-20-general-corpus-and-word-measure-design.md`

## Rules for every task

- Read `CLAUDE.md` (section "Rules") and `docs/coding-guidelines.md` first. Test first (TDD): write the test, see it fail, write the code, see it pass.
- Branch: `feature/general-corpus-word-measure` (already started with `git flow feature start`). Never push. Commit per task with `Feat:`/`Test:`/`Docs:`/`Chore:` and the attribution lines of the session.
- Every new class is `final`, has a docblock that says what it is for, and is marked `@internal` (Completeness: `@internal Used by the corpus tool; becomes part of the conversion in part 8b.`; Corpus: the sentence the other corpus classes use). `tests/Unit/PublicApiTest.php` must stay green.
- No German words in code. No new absolute pixel values.
- Before the commit of a task: `composer check` is green (style, PHPStan, unit tests, file sizes). Fix style with `composer fix:style`.
- The reading must not change: no file under `src/Layout`, `src/Structure`, `src/Render`, `src/Document`, `src/Profile`, `src/Poppler` is edited, and neither the profile version nor `CacheKey::FORMAT_VERSION`.
- The classes that the worker `bin/corpus-structure` loads run against **old git states**: they must not use a class of `src/` other than those the worker `require`s from this checkout, and they read objects of the state duck-typed (`get_object_vars`, `property_exists`), as `BlockLineFormatter` does.

## File structure

New, `src/Completeness/`:
- `WordSplitter.php`: text to words, base form of a word.
- `WordBag.php`: multiset of words with their pages.
- `WordComparison.php`: compares two bags.
- `WordDifference.php`: the result (value object).

New, `src/Corpus/`:
- `StateWords.php`: the words of pdftotext text, of a layout, of a draft, of a document (duck-typed).
- `StageTrace.php`: runs the stages of a profile one by one and returns the bag after each.
- `SuspiciousForm.php` (interface), `SingleWordParagraphs.php`, `RepeatedPageLines.php`, `LooseAccents.php`, `SpacedLetters.php`, `HyphenEndedHeadings.php`, `SuspiciousForms.php` (the list of the five).
- `WordsJsonFormatter.php`: builds `<id>.words.json`.
- `WordScore.php`, `SnapshotWordScorer.php`, `WordMeasureReport.php`: read and report.
- `DocumentCatalogue.php`: reads `documents.tsv`.
- `WordGuardrail.php`: the violations of kind `words`.

Modified: `src/Corpus/CorpusStore.php` (`textPath`), `PdfRecorder.php`, `PopplerRecorder.php`, `CorpusCommand.php`, `CorpusRun.php`, `SnapshotComparison.php`, `bin/corpus-structure`, `tests/Support/StubPdfRecorder.php`, `composer.json`, `README.md`.

New data: `tests/Corpus/general/manifest.tsv`, `tests/Corpus/general/documents.tsv`, `tests/Corpus/general/README.md`.

---

### Task 1: `WordSplitter`

**Files:** Create `src/Completeness/WordSplitter.php`, `tests/Unit/Completeness/WordSplitterTest.php`. Modify `composer.json` (`"ext-intl": "*"` in `require-dev`, keep the packages sorted; run `composer update --lock`).

Interface:

```php
namespace PdfReader\Completeness;

final class WordSplitter
{
    /** @return list<string> the words of the text in their order */
    public static function wordsOf(string $text): array;

    /** The word without its accents and marks ("für" -> "fur"), to recognise a word that was cut or joined. */
    public static function baseFormOf(string $word): string;
}
```

Rules: the text is normalised with `\Normalizer::normalize($text, \Normalizer::FORM_KC)` (on `false`, invalid UTF-8, use `mb_scrub($text)` and normalise that), soft hyphens U+00AD are removed, then the words are the matches of `/[\p{L}\p{N}][\p{L}\p{N}\p{M}]*/u` (a word starts with a letter or digit; marks inside belong to it, a mark at the start does not). Case is kept. `baseFormOf`: `FORM_KD`, then remove `\p{M}`.

- [ ] **Step 1: failing tests**

```php
public function testSplitsAtEverythingThatIsNoLetterOrDigit(): void
{
    self::assertSame(['Art', '12', 'Abs', '3', 'DSG'], WordSplitter::wordsOf('Art. 12 Abs. 3 DSG'));
}

public function testAHyphenSeparatesWords(): void
{
    self::assertSame(['Aus', 'schuss'], WordSplitter::wordsOf("Aus-\nschuss"));
}

public function testLigaturesAndRaisedDigitsAreTheirPlainForms(): void
{
    self::assertSame(['finden', 'm2'], WordSplitter::wordsOf("\u{FB01}nden m\u{00B2}"));
}

public function testASoftHyphenIsNoSeparator(): void
{
    self::assertSame(['Ausschuss'], WordSplitter::wordsOf("Aus\u{00AD}schuss"));
}

public function testADecomposedAccentBelongsToItsLetter(): void
{
    self::assertSame(["f\u{00FC}r"], WordSplitter::wordsOf("fu\u{0308}r"));
}

public function testALooseAccentCutsTheWord(): void
{
    // "f¨ur": U+00A8 becomes a space and a combining mark, the mark at the start of "ur" is dropped.
    self::assertSame(['f', 'ur'], WordSplitter::wordsOf("f\u{00A8}ur"));
}

public function testKeepsCase(): void
{
    self::assertSame(['Der', 'der'], WordSplitter::wordsOf('Der der'));
}

public function testInvalidUtf8GivesTheReadableWords(): void
{
    self::assertSame(['abc', 'def'], WordSplitter::wordsOf("abc \xFF def"));
}

public function testTheBaseFormHasNoAccents(): void
{
    self::assertSame('fur', WordSplitter::baseFormOf("f\u{00FC}r"));
    self::assertSame('Zurich', WordSplitter::baseFormOf("Z\u{00FC}rich"));
}
```

- [ ] **Step 2:** `vendor/bin/phpunit tests/Unit/Completeness/WordSplitterTest.php`: fails (class missing).
- [ ] **Step 3:** implement as described; a missing `intl` extension throws `\RuntimeException('The word measure needs the PHP extension intl.')`.
- [ ] **Step 4:** tests pass, `composer check` green.
- [ ] **Step 5:** commit `Feat: split text into words for the word measure`.

### Task 2: `WordBag`

**Files:** Create `src/Completeness/WordBag.php`, `tests/Unit/Completeness/WordBagTest.php`.

```php
final readonly class WordBag
{
    /** @param array<int, list<string>> $wordsByPage page number (1-based; 0 when unknown) => its words */
    public static function fromPages(array $wordsByPage): self;

    /** @param array<int, string> $textByPage */
    public static function fromTexts(array $textByPage): self; // WordSplitter::wordsOf per page

    public function countOf(string $word): int;
    public function total(): int;
    /** @return array<string, int> word => count */
    public function counts(): array;
    /** @return array<int, int> page => count of the word on it */
    public function pagesOf(string $word): array;
}
```

PHP turns numeric string keys into ints: every method that returns words as keys documents it, and callers cast with `(string)`.

- [ ] **Step 1: failing tests**: counts across pages (`fromPages([1 => ['a', 'b', 'a'], 2 => ['a']])`: `countOf('a')` 3, `total()` 4, `pagesOf('a')` `[1 => 2, 2 => 1]`, `countOf('x')` 0, `pagesOf('x')` `[]`); `fromTexts([1 => 'Der Rat', 3 => 'der Rat'])` gives `counts()` `['Der' => 1, 'Rat' => 2, 'der' => 1]`; a word of digits (`'2024'`) is counted and found again with `countOf('2024')`.
- [ ] **Step 2:** run, fails. **Step 3:** implement. **Step 4:** green. **Step 5:** commit `Feat: add the multiset of words with their pages`.

### Task 3: `WordComparison` and `WordDifference`

**Files:** Create `src/Completeness/WordComparison.php`, `src/Completeness/WordDifference.php`, `tests/Unit/Completeness/WordComparisonTest.php`.

```php
final readonly class WordDifference
{
    /**
     * @param array<string, int>             $lostWords    word => how often it is lost
     * @param array<string, int>             $surplusWords word => how often it is surplus
     * @param array<int, array<string, int>> $lostByPage   page of the earlier state => word => count
     */
    public function __construct(
        public int $found,
        public int $joined,   // earlier words that are part of a longer word of the later state
        public int $split,    // earlier words that the later state holds cut into two or three words
        public int $lost,
        public int $surplus,
        public array $lostWords,
        public array $surplusWords,
        public array $lostByPage,
    ) {}
}

final class WordComparison
{
    public const MAX_PARTS_OF_A_RESHAPED_WORD = 3;

    public function compare(WordBag $earlier, WordBag $later): WordDifference;
}
```

Algorithm:
1. `found` = sum over words of `min(earlier, later)`. `missing[w]` = earlier − later where positive, `extra[w]` = later − earlier where positive.
2. **Joined:** index the missing words by base form (base form => list of words with open counts). For every extra word, as long as it has open count: look for a cut of its base form into two parts, else three parts, that are all open missing base forms (the same part twice needs two open counts). On success lower the counts of the parts and of the extra word; `joined` grows by the number of parts.
3. **Split:** the same the other way: index the extra words by base form; for every missing word with open count look for a cut of its base form into two or three open extra base forms. On success lower the counts; `split` grows by 1.
4. What stays open in `missing` is `lostWords` (`lost` its sum), what stays in `extra` is `surplusWords`.
5. **Pages:** for a word lost `k` times, the pages of the earlier bag are ordered by shortfall (`earlier count on the page − later count on the page`, largest first, ties by page number); each page takes at most its shortfall (no rest is left: the positive shortfalls of a word add up to at least its lost count).

`found + joined + split + lost === $earlier->total()` always holds; assert it in a test.

- [ ] **Step 1: failing tests** (helper `bag(string ...$pageTexts)` builds `WordBag::fromTexts` with pages 1, 2, ...):

```php
public function testEqualBagsLoseNothing(): void
{
    $difference = (new WordComparison())->compare($this->bag('Der Rat tagt'), $this->bag('tagt Der Rat'));

    self::assertSame([3, 0, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
}

public function testAWordThatIsRarerIsLostThatOften(): void
{
    $difference = (new WordComparison())->compare($this->bag('Lohn Lohn Lohn', 'Lohn'), $this->bag('Lohn Lohn'));

    self::assertSame(2, $difference->lost);
    self::assertSame(['Lohn' => 2], $difference->lostWords);
}

public function testAHyphenatedWordThatWasJoinedIsNotLost(): void
{
    $difference = (new WordComparison())->compare($this->bag("Aus-\nschuss tagt"), $this->bag('Ausschuss tagt'));

    self::assertSame([1, 2, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
}

public function testAWordCutIntoPiecesIsSplitNotLost(): void
{
    $difference = (new WordComparison())->compare($this->bag("f\u{00FC}r Ausschuss"), $this->bag("f\u{00A8}ur Aus schuss"));

    self::assertSame([0, 0, 2, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
}

public function testThreePartsAreReconciledFourAreNot(): void
{
    $three = (new WordComparison())->compare($this->bag('abcdef'), $this->bag('ab cd ef'));
    $four = (new WordComparison())->compare($this->bag('abcdefgh'), $this->bag('ab cd ef gh'));

    self::assertSame(1, $three->split);
    self::assertSame([1, 4], [$four->lost, $four->surplus]);
}

public function testTheSamePartTwiceNeedsItTwice(): void
{
    $difference = (new WordComparison())->compare($this->bag('ha ha'), $this->bag('haha'));
    $once = (new WordComparison())->compare($this->bag('ha'), $this->bag('haha'));

    self::assertSame(2, $difference->joined);
    self::assertSame([1, 1], [$once->lost, $once->surplus]);
}

public function testSurplusWordsAreCounted(): void
{
    $difference = (new WordComparison())->compare($this->bag('Leitsatz'), $this->bag('Leitsatz Leitsatz neu'));

    self::assertSame(2, $difference->surplus);
    self::assertSame(['Leitsatz' => 1, 'neu' => 1], $difference->surplusWords);
}

public function testALostWordIsOnThePageWithTheShortfall(): void
{
    $earlier = WordBag::fromTexts([1 => 'Lohn Stufe', 2 => 'Lohn Stufe', 3 => 'Lohn']);
    $later = WordBag::fromTexts([1 => 'Lohn Stufe', 3 => 'Lohn']);

    $difference = (new WordComparison())->compare($earlier, $later);

    self::assertSame([2 => ['Lohn' => 1, 'Stufe' => 1]], $difference->lostByPage);
}

public function testEveryEarlierWordIsInExactlyOneNumber(): void
{
    $earlier = $this->bag("Aus-\nschuss f\u{00FC}r Lohn Lohn 2024", 'Der Rat');
    $later = $this->bag("Ausschuss f\u{00A8}ur Lohn Rat neu");

    $difference = (new WordComparison())->compare($earlier, $later);

    self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
}

public function testWordsOfDigitsKeepTheirText(): void
{
    $difference = (new WordComparison())->compare($this->bag('2024 2025'), $this->bag('2024'));

    self::assertSame(['2025' => 1], $difference->lostWords);
    self::assertSame('2025', (string) array_key_first($difference->lostWords));
}
```

- [ ] **Step 2:** run, fails. **Step 3:** implement; keep methods short (`reconcileJoined`, `reconcileSplit`, `findCut`, `assignPages`). **Step 4:** green, `composer check`. **Step 5:** commit `Feat: compare two word bags with reconciliation of cut and joined words`.

### Task 4: record `text.txt`

**Files:** Modify `src/Corpus/CorpusStore.php`, `src/Corpus/PdfRecorder.php`, `src/Corpus/PopplerRecorder.php`, `src/Corpus/CorpusCommand.php`, `tests/Support/StubPdfRecorder.php`; tests in `tests/Unit/Corpus/CorpusStoreTest.php`, `CorpusCommandTest.php`.

- `CorpusStore::textPath(string $id): string`: `<recording directory>/text.txt`.
- `PdfRecorder` gets `public function recordText(string $id): void;` ("writes the plain text of pdftotext, pages separated by form feeds; throws `TextExtractionFailedException` when pdftotext fails").
- `PopplerRecorder::recordText`: `$this->runner->run(['pdftotext', '-enc', 'UTF-8', $pdf, '-'], '', $limits->pdftotextTimeoutSeconds, $limits->pdftotextMaxOutputBytes)` written with `$store->writeFile`. `record()` calls it before the layout is written (the layout stays last). `pdftotext` joins the list of `assertTheProgramsAreInstalled`.
- `CorpusCommand::fetch`: after the block `if ($needsRecording)`, for a usable document whose layout is there and whose `text.txt` is missing, call `$recorder->recordText($entry->id)` (catch `\RuntimeException`: say `failed ID message`, count a problem). The final line of `fetch` names the number of texts added: `fetch: %d recorded, %d texts added, %d skipped (too many pages), %d problems; %d documents in the manifest`. Adapt the existing assertions on that line.
- `recorderLimits`: names starting with `pdftotext` are allowed too; adapt the message and the docblock of the command.
- `StubPdfRecorder`: `public array $textIds = [];` and `recordText` appends the id.

- [ ] **Step 1: failing tests** in `CorpusCommandTest`: (a) `fetch` of a new document records it and does not call `recordText` a second time through the command (the stub's `record` is called once; `textIds` is empty, because a real recorder writes the text inside `record`; to make the stub behave like it, let the stub's `record` write an empty `text.txt` through a store it is given, or assert on the command only: choose what the existing helpers make simple and say so in the test name); (b) a document whose layout exists but whose `text.txt` does not gets `recordText` (prepare the store by hand: `pdf/<id>.pdf` with `%PDF`, `poppler/<id>/layout.xml`), and the line says `1 texts added`; (c) a second `fetch` adds nothing. In `CorpusStoreTest`: `textPath('a')` ends with `/poppler/a/text.txt`.
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green, `composer check`.
- [ ] **Step 5:** run `php bin/corpus fetch` on the real library corpus (it adds the texts of the 8 documents; no download) and check `var/corpus/poppler/bvb-*/text.txt` holds form feeds: `grep -c $'\f' var/corpus/poppler/<id>/text.txt` is the page count. Commit `Feat: record the plain text of pdftotext in the corpus store`.

### Task 5: `StateWords`

**Files:** Create `src/Corpus/StateWords.php`, `tests/Unit/Corpus/StateWordsTest.php`.

```php
final class StateWords
{
    /** The pages of the recorded pdftotext output (split at form feeds; an empty last piece is no page). */
    public static function ofPlainText(string $text): WordBag;

    /** The lines of every page of a layout (object with ->pages[]->lines[]->text). */
    public static function ofLayout(object $layout): WordBag;

    /** The lines and blocks of the items of a draft and its title (->items[] with ->line, ->block, ->pageIndex; ->title). */
    public static function ofDraft(object $draft): WordBag;

    /** The title and the blocks of a finished document (->title, ->blocks[]). */
    public static function ofDocument(object $document): WordBag;

    /** The text of a block that came from the PDF, footnote markers written as their numbers. */
    public static function textOfBlock(object $block): string;
}
```

Rules of `textOfBlock` (duck-typed, see `BlockLineFormatter`):
- kind `figure-hint`, `graphic-hint`: empty.
- kind `table`: the texts of all cells, joined by a space; each with its markers.
- kind `table-of-contents`: `text` and the `title` of every entry (`$block->entries`), joined by a space.
- kind `list-item`, `footnote`: `marker` (when a string), a space, the text.
- else: the text.
- Markers: a zero-width span of kind `footnote` writes its `target` into the text at `start` (work from the last span to the first, `mb_substr`); the placeholders `U+E000 digits U+E001` (older states and drafts) become the digits. Both without a space, so "Statistik" + marker 3 is "Statistik3".
- The page of a block: `pdfPage` when it is an int, else (in a draft) the item's `pageIndex + 1`, else 0. The title is on page 1.

- [ ] **Step 1: failing tests** with real model classes of this checkout (`TextBlock::paragraph`, `TextBlock::table`, `TextBlock::listItem`, `TextBlock::footnote`, `TextBlock::tableOfContents`, `TextBlock::figureHint`, `InlineSpan`, `Document`, `LayoutLine`, `LayoutPage`, `PdfLayout`, `FlowItem`, `StructureDraft`): a paragraph with a footnote span gives `Statistik3`; a text with the placeholder gives the same; a table gives the words of its cells; a list item counts its marker `1.` as word `1`; a hint has no words; a table of contents counts the entry titles; `ofPlainText("a b\fc\f")` has pages 1 and 2 only; `ofLayout` puts the lines on pages 1 and 2; `ofDraft` counts a line item on its page, a block item on its page and the title; `ofDocument` uses `pdfPage`. Look at the constructors of these classes before writing the tests.
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green, `composer check` (PHPStan: the parameters are `object`; read properties through `get_object_vars` and check types, no baseline entries). **Step 5:** commit `Feat: read the words of a layout, a draft and a document for the word measure`.

### Task 6: `StageTrace`

**Files:** Create `src/Corpus/StageTrace.php`, `tests/Unit/Corpus/StageTraceTest.php`.

```php
final class StageTrace
{
    /**
     * @param object   $draft  the draft of the layout (StructureDraft::fromLayout of the state)
     * @param iterable<object> $stages objects with apply(draft): draft
     *
     * @return list<array{name: string, words: WordBag}> the bag after every stage, in the order of the chain; the name is
     *                                                   the short class name of the stage
     */
    public static function run(object $draft, iterable $stages): array;
}
```

The short class name is the part after the last backslash; two stages of the same class get `Name`, `Name#2`.

- [ ] **Step 1: failing tests**: (a) with two small stage classes written in the test file (`implements StructureStage`; one drops the first item, one returns the draft unchanged) on a draft of three line items: two entries, names of the classes, totals 2 and 2; (b) the real page: `tests/fixtures/layout/` holds recorded layouts (see `tests/fixtures/SOURCES.md`); read one that has page numbers with `(new PopplerXmlLayoutReader())->read(...)`, run `Profile::standard()->stages`, compare `StateWords::ofLayout($layout)` with the bag after the first stage (`PageNumberRemover`) with `WordComparison`: the lost words are exactly the page numbers of the fixture (assert the concrete list; choose the fixture where that list is short and say in the test which document it is).
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green. **Step 5:** commit `Feat: trace the words of a document through the stages`.

### Task 7: the five suspicious forms

**Files:** Create `src/Corpus/SuspiciousForm.php`, `SingleWordParagraphs.php`, `RepeatedPageLines.php`, `LooseAccents.php`, `SpacedLetters.php`, `HyphenEndedHeadings.php`, `SuspiciousForms.php`; `tests/Unit/Corpus/SuspiciousFormsTest.php`.

The counters work on plain records so they do not depend on a git state:

```php
interface SuspiciousForm
{
    /** A short name in kebab case, the key in the snapshot ("single-word-paragraphs"). */
    public function name(): string;

    /**
     * @param list<array{page: int, kind: string, text: string}> $blocks the blocks of the document in their order
     *
     * @return list<array{page: int, text: string}> every place where the form occurs
     */
    public function placesIn(array $blocks): array;
}

final class SuspiciousForms
{
    /** @return list<SuspiciousForm> */
    public static function all(): array;

    /** @return list<array{page: int, kind: string, text: string}> the records of a document's blocks (StateWords::textOfBlock) */
    public static function recordsOf(object $document): array;
}
```

Rules (each constant named, each rule in the docblock):
1. `single-word-paragraphs`: kind `paragraph` whose text has exactly one word (`WordSplitter::wordsOf`).
2. `repeated-page-lines`: take the first and the last block of every page (kinds `paragraph`, `heading`, `custom`; pages with `page` 0 are ignored); replace every run of digits by `#` and collapse spaces; a text of at least 3 letters that is first or last block on at least `MIN_PAGES` 3 pages and at least `MIN_SHARE_OF_PAGES` 0.2 of the pages of the document (pages = number of different pages that have blocks) counts once per page it stands on.
3. `loose-accents`: any block text that matches `/[\x{00A8}\x{00B4}\x{0060}\x{005E}\x{02C6}\x{02DC}\x{00B8}]\p{L}|\p{L}[\x{00A8}\x{00B4}\x{02C6}\x{02DC}\x{00B8}]\p{L}/u` (a free-standing accent glued to a letter); one place per match. Kinds other than hints.
4. `spaced-letters`: `/(?<![\p{L}\p{N}])(?:\p{L} ){3,}\p{L}(?![\p{L}\p{N}])/u`, at least four single letters in a row; one place per match.
5. `hyphen-ended-headings`: kind `heading` whose trimmed text ends with `-` or U+2010 after a letter.

The `text` of a place is the block text cut to 80 characters (`mb_strimwidth`).

- [ ] **Step 1: failing tests**: for each form one case that counts and one counter case: (1) `Annexe` counts, `Annexe 1` (two words) does not, a heading of one word does not; (2) `Drucksache 20/6300 – 12 –` as first block of 4 of 5 pages counts 4, the same on 2 pages does not, and a text on 3 of 20 pages does not (share); (3) `f¨ur` counts, `a ^ b` does not; (4) `b e s c h l i e s s t :` counts once, `a b c` (three) does not, `Art. 5 a b` does not; (5) heading `Finanz-` counts, heading `Finanzen –` and paragraph `Finanz-` do not. `SuspiciousForms::all()` returns the five names in the order above. `recordsOf` on a `Document` of this checkout gives kind values and pages.
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green. **Step 5:** commit `Feat: count five suspicious forms in a structured document`.

### Task 8: `WordsJsonFormatter` and the worker

**Files:** Create `src/Corpus/WordsJsonFormatter.php`, `tests/Unit/Corpus/WordsJsonFormatterTest.php`; modify `bin/corpus-structure`, `src/Corpus/CorpusRun.php`.

```php
final class WordsJsonFormatter
{
    public const MAX_LOST_WORDS_LISTED = 400;
    public const MAX_PLACES_PER_FORM = 3;
    public const STAGES_THAT_REMOVE_ON_PURPOSE = ['PageNumberRemover'];
    public const STEP_OF_READING = 'reading';
    public const STEP_OF_THE_END = 'end';

    /**
     * @param string                                            $path     'layout', 'plain' or 'no-text'
     * @param WordBag                                           $source   the words of pdftotext
     * @param list<array{name: string, words: WordBag}>         $states   the states after the source in their order: 'reading'
     *                                                                    (the layout), every stage, 'end' (the document); on the
     *                                                                    plain path only 'end'; none for 'no-text'
     * @param list<array{page: int, kind: string, text: string}> $records the blocks of the document
     * @param bool                                              $stagesTraced false when the state did not hand out its stages
     */
    public static function json(string $path, WordBag $source, array $states, array $records, bool $stagesTraced = true): string;
}
```

The JSON (pretty printed, unescaped Unicode, trailing newline):

```json
{
    "path": "layout",
    "stagesTraced": true,
    "words": 12000,
    "found": 11800, "joined": 120, "split": 4, "lost": 40, "onPurpose": 36, "surplus": 2,
    "steps": [{"name": "reading", "lost": 2, "surplus": 0}, {"name": "PageNumberRemover", "lost": 36, "surplus": 0}],
    "lostByPage": {"30": {"Lohn": 12}},
    "lostWordsListed": 40,
    "forms": {"single-word-paragraphs": {"count": 0, "places": []}}
}
```

- `found`, `joined`, `split`, `surplus`: the comparison of the source with the last state (the document). With no state: all zero and `lost` is `words`.
- End-to-end lost words `L` (word => count). `P` = for every step named in `STAGES_THAT_REMOVE_ON_PURPOSE` the lost words of that step (previous state against this state), summed per word. `onPurpose` = sum over words of `min(L[w], P[w])`; `lost` = sum of `L` − `onPurpose`. `lostByPage` lists the end-to-end lost words by page **without** those counted on purpose (take them off page by page in page order), sorted by page, words by count descending then name, capped at `MAX_LOST_WORDS_LISTED` occurrences in total; `lostWordsListed` is the number listed.
- `steps`: every state compared with the one before it (the first with the source); all steps are listed, also with zeros.
- `forms`: every form of `SuspiciousForms::all()` with its count and the first `MAX_PLACES_PER_FORM` places.

- [ ] **Step 1: failing tests** of the formatter with hand-built bags: (a) a page number lost in `PageNumberRemover` is `onPurpose` and not in `lost` or `lostByPage`; (b) a word lost in `reading` is `lost`, in `lostByPage` on its page, and the step `reading` has it; (c) a word lost in a stage and surplus again later is not lost end to end but shows in the steps; (d) no states: `lost` equals `words`, `path` `no-text`; (e) the cap; (f) forms with at most three places.
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green.
- [ ] **Step 5: the worker.** In `bin/corpus-structure`: `require` the four Completeness files and `StateWords`, `StageTrace`, the form classes and `WordsJsonFormatter` from this checkout (in dependency order, interfaces first). Add `CorpusStore::textPath`. In the loop, after the document is structured (and also when structuring threw), build the words file in a function `measureWords($store, $id, $layout, $profile, $document)` wrapped in `try/catch (\Throwable)` that returns null (an error of the measure costs the measure, not the document):
  - no `text.txt`: null (no file is written; the report says "not measured").
  - `$source = StateWords::ofPlainText(text)`.
  - Path, mirroring `PdfConverter`: `layout` when the layout holds at least 20 non-space characters in its lines **and** the document was structured **and** its block texts hold at least 20 non-space characters; else, when the plain text holds at least 20 non-space characters, `plain`: the document is `(new \PdfReader\Structure\TextReflower())->reflow($text)` of the state (with form feeds as the library passes them: pass the recorded text unchanged), states `[['name' => 'end', 'words' => ofDocument]]`; else `no-text` with no states. Name the constant `MIN_TEXT_CHARACTERS = 20` and point to `PdfConverter::MIN_TEXT_CHARACTERS` in a comment.
  - Path `layout`: states = `reading` (`ofLayout`), the stages (`StageTrace::run(StructureDraft::fromLayout($layout), $profile->stages)`, with the layout as the worker passes it to the structurer, i.e. with images and vector regions), `end` (`ofDocument`). When the trace throws, the states are `reading` and `end` and `stagesTraced` is false.
  - Write `<id>.words.json`.
  `CorpusRun::snapshot` also deletes old `*.words.json`. Update the worker's docblock.
- [ ] **Step 6: check on the real corpus.** `php bin/corpus run HEAD HEAD` (library corpus): every document has a `.words.json`; print for each `words`, `lost`, `onPurpose` (a small `php -r` or `jq`). Then `php bin/corpus run 4.4.1 HEAD`: the snapshot of 4.4.1 has words files too, and the run reports 0 changed documents. Note the numbers in the commit message body. If the run comes near the worker timeout (900 s), report it; do not raise the limit silently.
- [ ] **Step 7:** `composer check` green; commit `Feat: write the word measure of every document beside the snapshots`.

### Task 9: `words` command and report

**Files:** Create `src/Corpus/WordScore.php`, `SnapshotWordScorer.php`, `WordMeasureReport.php`, `DocumentCatalogue.php` and their tests; modify `CorpusCommand.php`, `CorpusCommandTest.php`.

- `DocumentCatalogue::fromFile(string $file): self` reads `documents.tsv` (tab separated, `#` comments, columns `id`, `kind`, `language`, `description`); `DocumentCatalogue::none()`; `kindOf(string $id): ?string`, `languageOf(string $id): ?string`. A line with fewer than three columns throws `\InvalidArgumentException` with the line number.
- `WordScore` (readonly): `id`, `path`, `stagesTraced`, `words`, `found`, `joined`, `split`, `lost`, `onPurpose`, `surplus`, `steps` (list of `{name, lost, surplus}`), `lostByPage`, `forms` (name => `{count, places}`); `lostShare(): float` (0.0 for no words); `worstStep(): ?string` (the step with the most lost words that is not in `WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE`, null when none lost); `WordScore::fromJson(string $id, string $json): ?self`.
- `SnapshotWordScorer::scores(string $snapshotDirectory): array` returns `['scores' => array<string, WordScore>, 'notMeasured' => list<string>]`: the ids come from the `*.txt` files of the snapshot; an id without a readable `.words.json` is not measured.
- `WordMeasureReport`:
  - `render(array $scores, list<string> $notMeasured, DocumentCatalogue $catalogue, list<string> $unavailable): string`: a line per document sorted by kind then id: id, path (`L`, `P`, `-`), words, lost, share with one decimal, on purpose, split, surplus, worst step, the five form counts (header abbreviations `1w`, `rep`, `acc`, `spc`, `hyp`); then sums per kind (when the catalogue knows kinds) and in total; then `N documents measured`, `not measured (run fetch): ...`, `unavailable: ...` when not empty; then the two sentences on the known blur (text dropped on purpose while reading shows as lost; pdftotext cuts some words differently).
  - `renderComparison(string $nameA, string $nameB, array $scoresA, array $scoresB): string`: only documents measured in both; a line per document where `lost`, `onPurpose`, `split`, `surplus`, `path` or a form count differs, as `a -> b`; a total line over the common documents; `N of M documents unchanged`.
  - `renderDocument(WordScore $score): string`: the numbers, the steps with lost and surplus, the pages by lost words descending (the ten worst, each with up to 30 words `word×n`), the forms with their places.
- `CorpusCommand`: command `words [A [B]] [--document ID]` (own options `document`); snapshot names as `tables` (`tableSnapshotNames`); the catalogue is `documents.tsv` beside the manifest when the file exists; unavailable = ids of the manifest that are not recorded (`!is_file($store->layoutPath($id))`) and have no skipped meta. `--document` with two snapshots is a bad call (exit 2). Add the command to the docblock and the usage line.

- [ ] **Step 1: failing tests**: `DocumentCatalogueTest` (reads, comments, short line throws, `none()`); `SnapshotWordScorerTest` (a directory with `a.txt`, `a.words.json`, `b.txt`: `a` scored, `b` not measured; broken JSON is not measured); `WordMeasureReportTest` (render: a row with the numbers, the sums per kind, the lists; comparison: only the changed document, the total; document: steps and pages); `CorpusCommandTest`: `words` on a hand-written snapshot directory prints the row and exits 0, `words --document a`, `words a b --document a` exits 2.
- [ ] **Step 2:** fails. **Step 3:** implement (no method over about 30 lines; a small private helper for column alignment). **Step 4:** green.
- [ ] **Step 5:** run `php bin/corpus words` and `php bin/corpus words --document bs-budget-2027` on the real corpus and read the output for sense. `composer check`; commit `Feat: report the word measure of a snapshot with bin/corpus words`.

### Task 10: guardrail and `--corpus`

**Files:** Create `src/Corpus/WordGuardrail.php`, `tests/Unit/Corpus/WordGuardrailTest.php`; modify `SnapshotComparison.php`, `CorpusCommand.php`, tests.

- `WordGuardrail::violations(array $baseScores, array $headScores): list<Violation>` (both `array<string, WordScore>`): for an id in both with `head->lost > base->lost`: `new Violation('words', $id, sprintf('lost words %d -> %d (worst step: %s)', ...))`. A document not measured on one side gives nothing.
- `WordGuardrail::pathChanges(array $baseScores, array $headScores): list<string>`: `id: layout -> plain`.
- `SnapshotComparison::compare(SnapshotSummary $base, SnapshotSummary $head, array $accepted = [], array $furtherViolations = [])`: the further violations go through the same acceptance (`$accepted[kind]`) and are part of the result.
- `CorpusCommand::compareAndPrint`: `--accept` takes the kind `words` too (pattern and message); reads the scores of both directories, passes `WordGuardrail::violations`, and prints after the report one line per path change (`reading path changed: ...`). Update the "Guardrails" paragraph of the class docblock.
- `--corpus NAME` (global option; `NAME` matches `/^[a-z0-9-]+$/D`): manifest `tests/Corpus/NAME/manifest.tsv`, store `var/corpus-NAME`. Together with `--manifest` or `--store` it is a bad call (exit 2, message names the conflict). Apply it in one place (`run()` builds the store; `manifestPath()`).

- [ ] **Step 1: failing tests**: guardrail (rise is a violation, equal and fall are not, not measured is not; path change listed); `SnapshotComparisonTest` (a further violation is reported, and accepted with `['words' => ['a']]`); `CorpusCommandTest` (`diff a b` of two hand-written snapshots where `lost` rises exits 1 and names `words`, with `--accept words:a` exits 0; `--corpus general fetch` reads `tests/Corpus/general/manifest.tsv` relative to the working directory, test it with `chdir` into the temporary directory and restore the directory in `tearDown`; `--corpus general --store x` exits 2).
- [ ] **Step 2:** fails. **Step 3:** implement. **Step 4:** green, `composer check`. **Step 5:** commit `Feat: guard the lost words in corpus runs and add --corpus`.

### Task 11: the corpus "general"

**Files:** Create `tests/Corpus/general/manifest.tsv`, `tests/Corpus/general/documents.tsv`, `tests/Corpus/general/README.md`.

Sources: `docs/session-notes/2026-12-19-quality-review-findings/sources-{academic,legal,journals,minutes,business}.tsv` (columns differ per file: read each header) and the detail reports `B` to `G` beside them for what each document is.

- [ ] **Step 1:** write `documents.tsv` and a manifest without checksums. Ids: lower case, `[a-z0-9._-]`, from the file name of the source list without `.pdf`. Kinds (exactly these words): `law`, `government-report`, `official-journal`, `minutes`, `academic`, `annual-report`, `form`, `slides`, `letter-cv`, `scan`, `other`. Languages: ISO codes as in the source lists.
- [ ] **Step 2:** `php bin/corpus fetch --corpus general --max-pages 1000`. For every document that fails: check the address by hand (`curl -sIL`), look for the current address of the same document on the same site; for the 13 marked unconfirmed do this in any case and compare the page count and producer with the source list. A document that cannot be found is replaced by one of the same kind and language from a public authority or publisher, or dropped; every such decision goes into the README with the reason. EUR-Lex blocks automatic fetches: try once; when it fails keep the entry and say in the README that the file is put into `var/corpus-general/pdf/<id>.pdf` by hand.
- [ ] **Step 3:** try to add a two-column EU Official Journal L from before 2014 and an A5 brochure of a public body (a search is allowed; only publicly available documents). If none can be fetched, say so in the README.
- [ ] **Step 4:** check the rule: German, French, Italian and English each have at least one document of kind `law`, `government-report`, `official-journal` or `minutes`. Print the table kind × language.
- [ ] **Step 5:** `README.md` (English): what the corpus is for, the commands (`fetch --corpus general --max-pages 1000`, `run --corpus general`, `words --corpus general`), that only addresses are in the repository, the checksum rule, unavailable documents, replaced and dropped documents with reasons, how to run the private samples (a manifest in the ignored folder with `--manifest` and `--store var/corpus-private`).
- [ ] **Step 6:** a test `tests/Unit/Corpus/GeneralCorpusFilesTest.php`: every id of the manifest is in `documents.tsv` and the other way round, every kind is one of the eleven, every manifest line has a SHA-256 of 64 hex digits or is listed in a constant of ids that are loaded by hand.
- [ ] **Step 7:** commit `Feat: add the general corpus (addresses of the public documents of the quality review)`.

### Task 12: proof, documentation, notes

- [ ] **Step 1:** `php bin/corpus run --corpus general HEAD HEAD --accept ...` is not needed: run `php bin/corpus run --corpus general HEAD HEAD` and `php bin/corpus words --corpus general`. If the worker exceeds its timeout, measure how long it takes and report; raising `CorpusRun::WORKER_TIMEOUT_SECONDS` is allowed with the measured time in the commit message.
- [ ] **Step 2:** the three findings: the private manifest (GAV and the four other samples; `php bin/corpus fetch --manifest "docs/session-notes/2026-12-19-mz-quality-review/manifest.tsv" --store var/corpus-private --max-pages 1000`, then `run` and `words` with the same options): the GAV shows its loss in `reading` on pages 30 to 35. In the general corpus: the Schwyz form (which stage loses the words?) and Payerne (about 99 %). Write down the numbers.
- [ ] **Step 3:** the existing corpora: `php bin/corpus run develop HEAD` (library, 8) and the same with `--store ../bs-docs/var/corpus --manifest <the manifest of bs-docs>` (see `../bs-docs` for its corpus call; first `fetch` there to add the texts): 0 changed documents, no violation. Then `words` on both: look at every document with more than 20 lost words (not on purpose) with `--document`, read the lost words, and sort each into: real loss (name the cause), blur of the measure. A blur that is a fault of the measure (for example a marker written differently) is fixed test first; one that is inherent is named in the report text of `WordMeasureReport`.
- [ ] **Step 4:** README section "Corpus tool": the command `words`, the guardrail `words`, `--corpus`, `ext-intl` for the tool. `tests/Corpus/general/README.md` gets the page limit used.
- [ ] **Step 5:** session notes `docs/session-notes/2026-12-20-part-8a-word-measure.md`: the table of starting numbers per kind of document (documents, words, lost, share, split, surplus, the five forms), the three findings with their step, the worst ten documents with the step that loses most, what the look at the existing corpora found, open points for 8b.
- [ ] **Step 6:** `composer check`; commit `Docs: record the starting numbers of the word measure`.

## Self-review of the plan against the spec

- Corpus files, `--corpus`, kinds, unavailable documents (the fetcher already reports and continues; the report lists them), page limit: tasks 9, 10, 11.
- Word definition, states, four numbers, assignment, on purpose, pages, blur: tasks 1 to 3, 5, 6, 8, 9.
- Five forms: task 7. Snapshot: task 8. Report, `--document`, comparison: task 9. Guardrail, path change: task 10.
- Old states: tasks 5, 6, 8 (duck typing, step 6 of task 8 proves it on 4.4.1).
- Missing `text.txt`: tasks 4, 8, 9. Proof: task 12.
