# Reading report (part 8b, plan 3) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every conversion says by itself what it did not deliver: the path of the document and of its pages, and, page by page, which words of pdftotext are missing from the result and why. It says this to a new typed reporter (`ReadingReport`) and in sentences to `problemReporter`. The corpus tool counts the same way.

**Architecture:** The counting core of 8a (`WordSplitter`, `WordBag`, `WordComparison`) stays unchanged in its rules. A new page-by-page matcher (`PageWordMatching`) and a shared account (`WordAccount`: found, removed rightly, lost with reason, lost without) sit on top of it in `PdfReader\Completeness`. Both the corpus tool (`WordsJsonFormatter`) and the conversion (`ReadingCheck`) use them, so there is one way of counting. The list of removed text, which `DocumentStructurer::structure()` drops today, is carried to the end of the conversion. `PdfConverter` builds the report after the document is finished, never changes the document, and never fails because of the check.

**Tech Stack:** PHP 8.4, PHPUnit, poppler (pdftotext), `ext-intl` (optional at run time, `suggest`).

Spec: `docs/superpowers/specs/2026-12-20-loss-report-design.md` section 3 and section 4 item 3. State before: `docs/session-notes/2026-12-21-part-8b-2-scan-pages.md` (with the closed open points).

## Rules for every task

- Test first (write the test, see it fail for the right reason, implement, see it pass).
- `composer check` is green before a task is committed (style, PHPStan, tests, file sizes).
- Commit messages: `Prefix: imperative`, ending with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Every new class that is not listed as public in this plan is `@internal`.
- The reading (the `Document` of every corpus document) never changes in this plan. After the tasks that touch the conversion (4, 7), `php bin/corpus run develop HEAD` must report 0 changed on the four corpora: library (no option), bs-docs (`--store=../bs-docs/var/corpus`), general (`--corpus=general`), private (`--store=var/corpus-private`). `CacheKey::FORMAT_VERSION` and the profile version stay.

## File structure

| File | Responsibility |
|---|---|
| `src/Completeness/DocumentWords.php` (new) | The words of a finished document by PDF page and the words of pdftotext by page (moved from `StateWords::ofDocument`, `ofPlainText` and their helpers, duck typed as before) |
| `src/Completeness/PageWordMatching.php` (new) | Compares two word bags page by page (same page, neighbour pages, unknown page, reshaped words); returns a `WordDifference` |
| `src/Completeness/WordAccount.php` (new) | Puts the words of rightful entries back, then the words of each loss reason; returns found, joined, split, removed rightly, lost by reason and page, lost without reason by page |
| `src/Corpus/StateWords.php` | Delegates to `DocumentWords` |
| `src/Corpus/WordsJsonFormatter.php` | End-to-end numbers from `WordAccount` |
| `src/Structure/DocumentStructurer.php` | `structureWithRemovedTexts()` |
| `src/Structure/ReflowedText.php` → `src/Structure/DocumentWithRemovedTexts.php` | Renamed: a document and the text removed on the way (no longer only the reflow) |
| `src/Structure/ScanPageReading.php`, `PlainTextOfScanPages.php` | `withTheScanPages()` returns `DocumentWithRemovedTexts` |
| `src/Report/ReadingReport.php`, `ReadingPath.php`, `FallbackCause.php`, `WordCheck.php`, `PageLoss.php`, `UncheckedCause.php` (new, **public**) | The report |
| `src/Report/ReadingCheck.php` (new, internal) | Builds the `WordCheck` or the unchecked cause |
| `src/Report/ReportSentences.php` (new, internal) | The sentences for `problemReporter` |
| `src/ReaderSettings.php` | `?\Closure $readingReporter` (last parameter) |
| `src/PdfConverter.php` | Collects path, cause, plain text pages, removed texts; builds and hands out the report |
| `src/Corpus/RecordedPdfTextExtractor.php` (new, internal) | Serves the recorded poppler output of a corpus store as a `PdfTextExtractor`, so the real converter runs on the corpora |
| `tools/check-reading-report.php` (new) | Proof: per document the numbers of the report equal those of the words file of a snapshot; measures the time of the check |
| `README.md`, `composer.json`, `tests/Unit/PublicApiTest.php`, `CLAUDE.md` | Documentation and the public list |

---

### Task 1: Move the document words into Completeness

The conversion must count the words of its document exactly as the corpus tool does. Today that code lives in `src/Corpus/StateWords.php` (`ofDocument`, `ofPlainText`, `textOfBlock` and the private helpers they use: `collectPrintedMarkersByNumber`, `titleTexts`, `pdfPageOf`, `textOfTable`, `textOfTableOfContents`, `withMarker`, `textWithMarkers`, `lineText`, `withPlaceholdersAsNumbers`, `printedMarkerOf`, `bagOf`, `propertiesOf`, `stringOf`, `listOf`, `kindOf` and the constants `FORM_FEED`, `UNKNOWN_PAGE`, `PAGE_OF_THE_TITLE`).

**Files:**
- Create: `src/Completeness/DocumentWords.php`
- Modify: `src/Corpus/StateWords.php`
- Test: `tests/Unit/Completeness/DocumentWordsTest.php`

- [ ] **Step 1: Write the failing test.** Move the tests of `ofDocument` and `ofPlainText` from `tests/Unit/Corpus/StateWordsTest.php` into `tests/Unit/Completeness/DocumentWordsTest.php`, calling `DocumentWords::ofDocument()` and `DocumentWords::ofPlainText()`. Keep one test in `StateWordsTest` per delegating method that pins `StateWords::ofDocument($d) == DocumentWords::ofDocument($d)` on a document with a title, a footnote marker, a table and a block without page.
- [ ] **Step 2: Run it.** `vendor/bin/phpunit tests/Unit/Completeness/DocumentWordsTest.php`: FAIL, class `DocumentWords` not found.
- [ ] **Step 3: Move the code.** Move the methods unchanged (keep them duck typed: the corpus worker loads `src/Completeness` from the running library and applies it to objects of old git states). `DocumentWords` uses no class outside `PdfReader\Completeness` (same rule as `WordComparison`, say so in its docblock). `StateWords::ofDocument`, `ofPlainText`, `textOfBlock`, `readableTextOfBlock`, `kindOfBlock` and `pageOfBlock` delegate where the moved helpers are needed; nothing else in `StateWords` changes.
- [ ] **Step 4: Run.** `composer check`: green.
- [ ] **Step 5: Prove byte-identity of the words files.** `php bin/corpus run develop HEAD` on the library corpus, then `diff -r` the `*.words.json` files of the two snapshots that `var/corpus/last-run.txt` names: identical.
- [ ] **Step 6: Commit.** `Refactor: move the words of a document into Completeness`

### Task 2: PageWordMatching

**Files:**
- Create: `src/Completeness/PageWordMatching.php`
- Test: `tests/Unit/Completeness/PageWordMatchingTest.php`

The rule (write it into the class docblock): compares an earlier bag (the words of pdftotext, pages from 1) with a later one (the result; page 0 = unknown page, the blocks of the plain path). A word missing on page n of the earlier state is taken, in this order:

1. from the same page of the later state;
2. from the page before, then the page after (a paragraph that runs over a page break stands on its first page; a heading carried to the next page);
3. from page 0 of the later state (a block without page; on the plain path every word);
4. then, page by page in ascending order, the reshaped words: `WordComparison::compare()` is called with the open missing words of pages n and n+1 as the earlier bag (on their own pages) and the open surplus words of the later pages n-1, n, n+1 (on their own pages) plus those of page 0 (put on page n) as the later bag. Its `lostByPage` are the open missing words of n and n+1 afterwards; the surplus it used (its input less its `surplusWords`) is taken from the later pages in the order n, n-1, n+1, 0. Its `joined` and `split` add up. So single letters and short pieces only reconcile words of the same or the neighbouring page, and a word hyphenated over a page break ("Aus-" on n, "schuss" on n+1, "Ausschuss" on n) is joined.

An earlier word on page 0 (only in tests) may be taken from any page in step 3. The result is a `WordDifference`: `found` = words taken in steps 1 to 3, `joined`, `split` from step 4, `lost` and `lostWords`, `lostByPage` (pages of the earlier state), `surplus` and `surplusWords` (what is left of the later state).

`found + joined + split + lost` equals the total of the earlier bag (assert it at the end of `compare()` with a `\LogicException`, so a fault of the matcher can never silently shift numbers).

- [ ] **Step 1: Write the failing tests** (each builds bags with `WordBag::fromTexts([page => text])`):

```php
public function testFindsAWordOnItsOwnPage(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Antrag Kommission']), WordBag::fromTexts([1 => 'Antrag Kommission']));

    self::assertSame([2, 0, 0, 0, 0], [$difference->found, $difference->joined, $difference->split, $difference->lost, $difference->surplus]);
}

public function testDoesNotFindAWordTwoPagesAway(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Antrag', 3 => '']), WordBag::fromTexts([3 => 'Antrag']));

    self::assertSame(1, $difference->lost);
    self::assertSame([1 => ['Antrag' => 1]], $difference->lostByPage);
    self::assertSame(1, $difference->surplus);
}

public function testFindsAWordOnTheNeighbouringPage(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Ende', 2 => 'Absatzes']), WordBag::fromTexts([1 => 'Ende Absatzes']));

    self::assertSame([2, 0], [$difference->found, $difference->lost]);
}

public function testTakesTheOwnPageBeforeTheNeighbour(): void
{
    // "der" is missing once on page 2; page 2 holds it, page 1 holds a surplus one that must stay surplus there.
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Text', 2 => 'der']), WordBag::fromTexts([1 => 'Text der', 2 => 'der']));

    self::assertSame([2, 0, 1], [$difference->found, $difference->lost, $difference->surplus]);
}

public function testFindsWordsOfABlockWithoutPage(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Erster', 7 => 'Siebter']), WordBag::fromTexts([0 => 'Erster Siebter']));

    self::assertSame([2, 0], [$difference->found, $difference->lost]);
}

public function testJoinsAWordHyphenatedOverAPageBreak(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Der Aus-', 2 => 'schuss tagt']), WordBag::fromTexts([1 => 'Der Ausschuss tagt']));

    self::assertSame(0, $difference->lost);
    self::assertSame(2, $difference->joined);
}

public function testDoesNotSpellAWordWithLettersOfAFarPage(): void
{
    $difference = (new PageWordMatching())->compare(WordBag::fromTexts([1 => 'Rente', 5 => '']), WordBag::fromTexts([5 => 'R e n t e']));

    self::assertSame(1, $difference->lost);
}

public function testEveryWordStaysInExactlyOneNumber(): void
{
    $earlier = WordBag::fromTexts([1 => 'Der Aus- Antrag 2024', 2 => 'schuss u n v e r ä n d e r t', 4 => 'fern']);
    $later = WordBag::fromTexts([1 => 'Der Ausschuss', 2 => 'unverändert Antrag', 0 => '2024']);
    $difference = (new PageWordMatching())->compare($earlier, $later);

    self::assertSame($earlier->total(), $difference->found + $difference->joined + $difference->split + $difference->lost);
}
```

Before writing the expected numbers of the hyphen test, check with `WordSplitter::wordsOf('Der Aus-')` what the earlier words are (the splitter may keep or drop the hyphen); adapt the expected `joined` to what `WordComparison` counts for those pieces, and say so in a comment.

- [ ] **Step 2: Run.** `vendor/bin/phpunit tests/Unit/Completeness/PageWordMatchingTest.php`: FAIL, class not found.
- [ ] **Step 3: Implement** `final class PageWordMatching { public function compare(WordBag $earlier, WordBag $later): WordDifference }` after the rule above, with `WordBag::counts()`/`pagesOf()`/`fromCountsByPage()` (read `src/Completeness/WordBag.php` for the shape: page => word => count). Methods at most about 30 lines, at most four parameters (guidelines A6). Use no class outside `PdfReader\Completeness`.
- [ ] **Step 4: Run** the test: PASS; `composer check`: green.
- [ ] **Step 5: Commit.** `Feat: compare the words of two states page by page`

### Task 3: WordAccount, and the corpus tool counts with it

**Files:**
- Create: `src/Completeness/WordAccount.php`
- Modify: `src/Corpus/WordsJsonFormatter.php`
- Test: `tests/Unit/Completeness/WordAccountTest.php`, `tests/Unit/Corpus/WordsJsonFormatterTest.php`

`WordAccount` is the end-to-end account that `WordsJsonFormatter::accountWithTheList()` and `putWordsBack()` compute today, moved to Completeness and counted with `PageWordMatching`:

```php
/**
 * @internal
 */
final readonly class WordAccount
{
    /**
     * @param array<int, array<array-key, int>>                    $lostWithoutReasonByPage page => word => count
     * @param array<string, int>                                   $lostWithReason          reason => words, reasons in byte order, only reasons above 0
     * @param array<int, array<string, int>>                       $lostWithReasonByPage    page => reason => words
     */
    public function __construct(
        public int $words,
        public int $found,
        public int $joined,
        public int $split,
        public int $surplus,
        public int $removedRightly,
        public array $lostWithReason,
        public array $lostWithReasonByPage,
        public int $lostWithoutReason,
        public array $lostWithoutReasonByPage,
    ) {}

    /**
     * @param WordBag                $source        the words of pdftotext by page
     * @param WordBag                $document      the words of the result by page (page 0: unknown)
     * @param WordBag                $rightful      the words of the entries removed rightly, by page
     * @param array<string, WordBag> $lossByReason  reason => the words of its loss entries, by page
     */
    public static function of(WordBag $source, WordBag $document, WordBag $rightful, array $lossByReason): self
}
```

The rule is the one of today's `accountWithTheList` (read `src/Corpus/WordsJsonFormatter.php` lines 210 to 280): compare; put the rightful words back (their fall of `lost` is `removedRightly`); then each reason in byte order on top (its fall is its count); where putting back loses more than before, the comparison before stands and the fall is 0. The fall per page of a reason is `lostByPage` before less after, summed per page (pages where it is negative count 0 and the difference moves to no page; assert the per page sums equal the totals). `found`, `joined`, `split` and `surplus` are those of the first comparison (as the words file has them today). `words = found + joined + split + removedRightly + sum(lostWithReason) + lostWithoutReason` (assert with `\LogicException`).

- [ ] **Step 1: Write the failing tests** of `WordAccount`: a rightful page number ("12" removed rightly on page 3) counts in `removedRightly`, not lost; a rotated word listed as loss counts in `lostWithReason['rotated']` and in `lostWithReasonByPage[2]['rotated']`; a word in no entry stays in `lostWithoutReasonByPage`; the invariant holds on a mixed document; a loss entry whose word the document glued to its neighbour does not lower `lost` (fall 0).
- [ ] **Step 2: Run**: FAIL, class not found.
- [ ] **Step 3: Implement** `WordAccount::of()`.
- [ ] **Step 4: Switch the corpus tool.** In `WordsJsonFormatter::json()`, the end-to-end numbers of a listed state come from `WordAccount::of()` (the bags of the entries built as today with `StateWords::ofRemovedTexts`), `found`, `joined`, `split`, `surplus` from it; `lost` is `lostWithoutReason`, `onPurpose` is `removedRightly`, `lossWithReason` is `lostWithReason`, and `lostCountByPage`/`lostByPage` come from `lostWithoutReasonByPage`. The unlisted path (old git states: `accountWithTheStagesThatRemoveOnPurpose`) also compares with `PageWordMatching` (put the words of the stages that remove on purpose back as the rightful bag of `WordAccount::of()` with no loss reasons). The steps (`compareEveryStepWithTheOneBefore`, `compareEveryListedStepWithTheOneBefore`) keep `WordComparison`: they compare stage with stage, which this plan does not touch. Delete `putWordsBack` and the code that `WordAccount` replaced. Adapt the expected numbers of `WordsJsonFormatterTest` only where the page matching changes them, and write in each changed test why.
- [ ] **Step 5: Run** `composer check`: green.
- [ ] **Step 6: Record the new counting.** Run `php bin/corpus run develop HEAD` on the four corpora and `php bin/corpus words` on each (with the same options). Expected: 0 changed documents (the reading does not change), the words numbers differ from develop only by the page matching. Write per corpus the totals before and after (words, found, joined, split, removed rightly, lost with reason, lost without reason) into the plan's section "Result" at the end of this file; read the ten documents with the largest change of `lost` in the word report and write one line each on why (expected: words matched across the whole document by chance before are lost now, or words of a block far from its page). If a document gets much worse for a reason that is a fault of the matcher, fix the matcher (with a test) before going on.
- [ ] **Step 7: Commit.** `Feat: count the words of the corpus tool page by page` (the plan file with the result in a separate `Docs:` commit).

### Task 4: Carry the list of removed text to the end of the conversion

**Files:**
- Rename: `src/Structure/ReflowedText.php` → `src/Structure/DocumentWithRemovedTexts.php` (class `DocumentWithRemovedTexts`, same members `document`, `removedTexts`; adapt every user: `TextReflower`, `ScanPageInsertion`, tests, `bin/corpus-structure`, `tools/render-corpus.php` behind `class_exists` where old git states must run)
- Modify: `src/Structure/DocumentStructurer.php`, `src/Structure/ScanPageReading.php`, `src/Structure/PlainTextOfScanPages.php`
- Test: `tests/Unit/Structure/DocumentStructurerTest.php`, `tests/Unit/Structure/PlainTextOfScanPagesTest.php` (new if absent)

- [ ] **Step 1: Failing tests.** `DocumentStructurer::structureWithRemovedTexts($layout)` returns the document of `structure($layout)` (assert equal) and the entries of the layout (`$layout->removedTexts`) followed by those the stages appended (use a layout with a page number that `PageNumberRemover` removes: the entry with reason `PageNumber` is in the list). `ScanPageReading::withTheScanPages()` returns the document with the scan blocks and the entries of the reflow of the scan pages appended to the given ones.
- [ ] **Step 2: Run**: FAIL.
- [ ] **Step 3: Implement.** `structure()` calls `structureWithRemovedTexts()->document` (one path). `ScanPageReading::withTheScanPages(DocumentWithRemovedTexts $document, ScanPages $scanPages): DocumentWithRemovedTexts`. In `PdfConverter`, keep the list beside the document (`structure()` returns `?DocumentWithRemovedTexts`, `withTheScanPages()` too, the plain path uses `reflowWithRemovedTexts()`); `convert()` still returns the `Document`. Where `withTheScanPages()` fails, the list of the layout document stays.
- [ ] **Step 4:** `composer check` green; `php bin/corpus run develop HEAD` on the four corpora: 0 changed each.
- [ ] **Step 5: Commit.** `Refactor: carry the list of removed text to the end of the conversion`

### Task 5: The public report

**Files:**
- Create: `src/Report/ReadingPath.php`, `FallbackCause.php`, `UncheckedCause.php`, `PageLoss.php`, `WordCheck.php`, `ReadingReport.php`
- Modify: `tests/Unit/PublicApiTest.php` (add the six types)
- Test: `tests/Unit/Report/ReadingReportTest.php`

```php
namespace PdfReader\Report;

/** How the document, or a page of it, was read. */
enum ReadingPath: string
{
    /** From the layout of pdftohtml: headings, lists, tables, footnotes. */
    case Layout = 'layout';
    /** From the plain text of pdftotext, reflowed into paragraphs. */
    case PlainText = 'plain-text';
}

/** Why a whole document was read from the plain text. */
enum FallbackCause: string
{
    case LayoutNotRead = 'layout-not-read';
    case StructuringFailed = 'structuring-failed';
    case TooLittleTextInTheLayout = 'too-little-text-in-the-layout';
}

/** Why the words of a conversion were not checked. */
enum UncheckedCause: string
{
    case IntlMissing = 'intl-missing';
    case PlainTextNotRead = 'plain-text-not-read';
    case NoTimeLeft = 'no-time-left';
    case CheckFailed = 'check-failed';
}

final readonly class PageLoss
{
    /**
     * @param array<string, int> $lostWithReason reason => words lost on the page with that reason
     * @param list<string>       $examples       up to five of the words lost without a reason, the most frequent first
     */
    public function __construct(public int $pdfPage, public int $lostWithoutReason, public array $lostWithReason, public array $examples) {}

    public function lost(): int { return $this->lostWithoutReason + array_sum($this->lostWithReason); }
}

final readonly class WordCheck
{
    /**
     * @param array<string, int> $lostWithReason reason => words (the reasons are the values of the list of removed text, see README)
     * @param list<PageLoss>     $pagesWithLoss  every page with a lost word, by page
     */
    public function __construct(
        public int $words,
        public int $found,
        public int $removedRightly,
        public array $lostWithReason,
        public int $lostWithoutReason,
        public array $pagesWithLoss,
    ) {}

    public function lost(): int { return $this->lostWithoutReason + array_sum($this->lostWithReason); }
}

final readonly class ReadingReport
{
    /**
     * @param list<int> $plainTextPages the PDF pages (from 1) whose text came from pdftotext: the scan pages on the layout path, every page on the plain path
     *
     * @throws \InvalidArgumentException when the report holds both or neither of a word check and a cause, a fallback cause on the layout path or none on the plain path
     */
    public function __construct(
        public ReadingPath $path,
        public ?FallbackCause $fallbackCause,
        public int $pageCount,
        public array $plainTextPages,
        public ?WordCheck $wordCheck,
        public ?UncheckedCause $uncheckedCause,
    ) {}

    public function pathOfPage(int $pdfPage): ReadingPath
}
```

`found` of `WordCheck` is found + joined + split of the account (the words that are in the result in some form). The examples are the words of `lostWithoutReasonByPage` of the page, most frequent first, ties in byte order, at most five. Docblocks in plain English: what a project may show its readers (the share lost, the pages).

- [ ] **Step 1: Failing tests:** the four invariants of the constructor throw; `pathOfPage` gives `PlainText` for a listed page and for every page on the plain path, else `Layout`; `lost()` sums; `PublicApiTest` lists the six types (it fails until they are added).
- [ ] **Step 2: Run**: FAIL.
- [ ] **Step 3: Implement.**
- [ ] **Step 4:** `composer check` green.
- [ ] **Step 5: Commit.** `Feat: add the reading report`

### Task 6: ReadingCheck

**Files:**
- Create: `src/Report/ReadingCheck.php`
- Test: `tests/Unit/Report/ReadingCheckTest.php`

```php
/** @internal */
final class ReadingCheck
{
    /**
     * @param \Closure(): bool $isIntlLoaded replaceable in tests; default `extension_loaded('intl')`
     */
    public function __construct(private readonly ?\Closure $isIntlLoaded = null) {}

    /**
     * The word check of a finished conversion, or why there is none. Never throws: a fault of the check is
     * UncheckedCause::CheckFailed (the caller reports its message).
     *
     * @param string|null       $plainText    the text of pdftotext, null when it could not be read
     * @param list<RemovedText> $removedTexts every entry of the conversion
     *
     * @return WordCheck|UncheckedCause
     */
    public function check(?string $plainText, Document $document, array $removedTexts, bool $hasTimeLeft): WordCheck|UncheckedCause
}
```

The order of the causes: intl missing, plain text not read, no time left, then the check (a `\Throwable` inside → `CheckFailed`; keep the message for the caller through a second method or a small result object, your choice, `@internal`). The source bag is `DocumentWords::ofPlainText($plainText)`, the document bag `DocumentWords::ofDocument($document)`, the rightful bag and the bags per reason from the entries (`RemovedText::$reason->isLoss()`, the reason value as key; build the bags like `StateWords::ofRemovedTexts`), then `WordAccount::of()` and the conversion into `WordCheck`/`PageLoss`.

- [ ] **Step 1: Failing tests:** each of the four causes (the throwing case with a document object that makes `DocumentWords` throw is not reachable with a real `Document`: inject the fault with a subclass seam or a closure for the account, `@internal`); a document that holds every word of its plain text: `lost() === 0`, `found === words`; a page number listed rightly: `removedRightly 1`; a rotated line listed as loss: `lostWithReason ['rotated' => n]` and its `PageLoss`; a lost word without entry: in `examples` of its page.
- [ ] **Step 2: Run**: FAIL. **Step 3: Implement.** **Step 4:** `composer check` green.
- [ ] **Step 5: Commit.** `Feat: check the words of a conversion`

### Task 7: The converter reports

**Files:**
- Modify: `src/ReaderSettings.php` (new last parameter `public ?\Closure $readingReporter = null`, docblock `(\Closure(ReadingReport): void)|null`: called once per conversion that produced a document, never for a document of the cache; the check runs only when it or `problemReporter` is set), `src/PdfConverter.php`
- Create: `src/Report/ReportSentences.php`
- Test: `tests/Unit/PdfConverterTest.php`, `tests/Unit/PdfReaderTest.php`, `tests/Unit/Report/ReportSentencesTest.php`

`PdfConverter::convert()` knows at its end: the path, the fallback cause (the layout not read: `LayoutNotRead`; `structure()` threw: `StructuringFailed`; too little text: `TooLittleTextInTheLayout`, which is silent today), the plain text (null when not read), the scan pages, the document and the list. When a reporter is set, it builds the `ReadingReport` (`hasTimeLeft`: `$budget->remainingSeconds() > 0`), hands it to `readingReporter`, and sends the sentences of `ReportSentences` to `problemReporter`:

- the silent fallback: `The layout holds too little text, the document was read from the plain text.` (the two other fallbacks are reported already: no second sentence for them);
- scan pages on the layout path: `Pages 18 to 33 and 40 had no text layer the layout could read; they got the plain text.` (pages as ranges: "Page 9", "Pages 9 to 11", "Pages 9, 11 and 18 to 20");
- a loss above 0: `412 words of the plain text are missing from the document (12 without a known reason), most on pages 30 to 35.` (the five pages with the most lost words, as ranges, in page order);
- `CheckFailed`: `The words could not be checked: <class>: <message>`; the other causes no sentence (intl missing would repeat on every document; the plain text failure is reported already).

The check never changes the document and never throws out of `convert()` (wrap the report building; a fault there is `CheckFailed`). A `NoTextException` or `TextExtractionFailedException` of the conversion gives no report. The document of the cache gives no report (already so, because `openPdf()` answers it before the converter: pin it in `PdfReaderTest`).

- [ ] **Step 1: Failing tests** in `PdfConverterTest` (use the existing fake extractor and layouts of that file): a layout document reports `Layout`, no cause, no plain text pages, a `WordCheck`; a document with a scan page reports that page in `plainTextPages` and the sentence; a thin layout reports `PlainText`/`TooLittleTextInTheLayout` and the new sentence; a layout that cannot be read reports `LayoutNotRead`; pdftotext failing beside the layout reports `PlainTextNotRead`; no time left (a clock in the settings that has used the budget before the check) reports `NoTimeLeft`; no reporter set: the check does not run (assert with an `isIntlLoaded` closure that counts calls, or the seam of Task 6); the sentences of `ReportSentencesTest` for page ranges and the loss sentence.
- [ ] **Step 2: Run**: FAIL. **Step 3: Implement.** Keep `convert()` short: collect the facts in a small `@internal` value (`ConversionFacts`: path, cause, plain text, scan pages, document with removed texts) and build the report in one private method.
- [ ] **Step 4:** `composer check` green; `php bin/corpus run develop HEAD` on the four corpora: 0 changed each.
- [ ] **Step 5: Commit.** `Feat: report the path and the lost words of every conversion`

### Task 8: Proof on the corpora and the time of the check

**Files:**
- Create: `src/Corpus/RecordedPdfTextExtractor.php` (internal), `tools/check-reading-report.php`
- Test: `tests/Unit/Corpus/RecordedPdfTextExtractorTest.php`

`RecordedPdfTextExtractor implements PdfTextExtractor` serves one recorded document of a `CorpusStore` (constructor: store, id, profile conventions): `pageCount` from `meta.json`, `extractLayout` with `PopplerXmlLayoutReader` and the recorded rules (as `readRecordedRules` of `tools/render-corpus.php`; move that function into the class), `extractText` from `text.txt` (throws `TextExtractionFailedException` when the store notes `textFailed`), `extractImages` from `images.txt`, `extractVectorRegions` from the recorded `page-N.svg` (read `src/Poppler/PopplerPdfTextExtractor.php` and `VectorRegionScan` for the return shape). The `$pdf` argument is ignored.

`tools/check-reading-report.php <store> <snapshot directory>`: for each recorded document, runs `PdfConverter` (through `PdfReader` with the recorded extractor and a `readingReporter`) and compares the report with `<snapshot directory>/<id>.words.json` (`WordScore::fromJson`): `words`, `found + joined + split` = `found`, `onPurpose` = `removedRightly`, `lossWithReason` = `lostWithReason`, `lost` = `lostWithoutReason`, and the lost pages. It prints one line per difference and a summary `<n> documents, <m> differ`; it also measures the time of `ReadingCheck::check()` per document (wrap with `hrtime`) and prints the median, the 95th percentile and the maximum, and the share of the whole conversion.

- [ ] **Step 1: Failing test** of the extractor on the small library corpus document that `tests/Unit/Corpus` already uses as a fixture store, if there is one; else a temporary store written in the test (layout.xml of a fixture, a text.txt, a meta.json).
- [ ] **Step 2–4:** implement, `composer check` green.
- [ ] **Step 5: Run the proof** on the four corpora with the snapshot of `HEAD` of the last `bin/corpus run` (`var/corpus/last-run.txt` names it): expected `0 differ` on each. Where a document differs, the two readings are not the same (the worker of `bin/corpus-structure` and `PdfConverter` must read the same: find the difference and fix the one that deviates, with a test). Write the four summaries and the time figures into "Result".
- [ ] **Step 6: Commit.** `Test: prove the reading report against the word measure of the corpora`

### Task 9: Documentation

- [ ] `README.md`: a section "Reading report" (what the report holds, the reasons of the list of removed text with one line each, what a project may show its readers: the share of lost words and the pages, and that a loss without reason may be a fault of the library worth reporting; that the check needs `ext-intl`, runs only when a reporter is set, costs the measured time; that a cached document gives no report). Section "Upgrading from 4.4.1" lists the additive API (`PdfReader\Report\*`, `ReaderSettings::$readingReporter`).
- [ ] `composer.json`: `suggest` text of `ext-intl`: `Needed by the reading report and the word measure of the corpus tool`.
- [ ] `CLAUDE.md`: status paragraph of plan 3 (figures from "Result"); session note `docs/session-notes/2026-12-21-part-8b-3-reading-report.md` (what was built, proof, open points).
- [ ] Commit `Docs: describe the reading report`.

## Result

(Filled in during execution: Task 3 step 6, Task 8 step 5.)

### Task 3: the words counted page by page (2026-12-21)

The reading did not change: `php bin/corpus run develop HEAD` reports 0 changed documents on the library corpus (8),
bs-docs (166), the general corpus (65) and the private samples (5), guardrails ok. Since the worker computes the words
file of every git state with the counting of the running checkout, "before" was computed with the worker of `develop`
(a628d3b) itself over the same stores (snapshot `develop-oldcount`), "after" is HEAD 984b3c1.

Deviation from the rule of Task 2: steps 1 and 2 as written (own page first, then page before, then page after, each
page in turn) cost the general corpus 3827 words against the whole-document comparison (lost 17284 -> 21111; ff-fr
alone 18 -> 673, us-b 0 -> 517, ff-it 85 -> 550, ff-de 85 -> 501). Read on ff-fr: a paragraph that starts on page 213
holds the words of page 214; page 214 took the words that the paragraph starting on it holds for page 215, so page
215 found nothing on page 214 while the words of page 214 stood open on page 213. Taking the page before first instead
(a maximum matching) moved every shortage to the last page of the document (oj-1995-dir46-eng lost its "of" and "the"
on page 25, and the words glued to them on page 3, "freedomsof", were no longer joined). `NearPageMatching` (new,
`@internal`) matches each word by dynamic programming over the pages: as many words as the neighbouring pages allow,
among those the fewest on a neighbour (so a shortage stays on its page). On ff-fr page 96 the "préposé" stood four
pages back (each page between held its own one in the block of the page before), so no bound on the length of such
a chain was kept (a bound of two steps left general at 18689, of four at 18012, none at 17904).

Totals (before -> after; "after" is f1986c5, after the review fixes below):

| corpus | words | found | joined | split | removed rightly | lost with reason | lost without reason |
|---|---|---|---|---|---|---|---|
| library (8) | 398127 | 390071 -> 390031 | 369 -> 379 | 273 -> 285 | 4854 -> 4729 | 2164 -> 2293 | 396 -> 410 |
| bs-docs (166) | 454729 | 439053 -> 438984 | 556 -> 568 | 276 -> 293 | 11629 -> 11634 | 2615 -> 2632 | 600 -> 618 |
| general (65) | 1269839 | 1229203 -> 1228830 | 2189 -> 1872 | 2236 -> 2273 | 16099 -> 16080 | 2828 -> 2829 | 17284 -> 17955 |
| private (5) | 11809 | 11173 -> 11172 | 86 -> 88 | 3 -> 3 | 41 -> 41 | 498 -> 505 | 8 -> 0 |

Removed rightly and lost with reason move against each other in the library (bl-afp 1056 -> 950 and 1765 -> 1861):
the words of an entry are put back on their page now, so a rightful entry no longer accounts for a loss elsewhere in
the document, and the loss entry of that page takes it.

The ten documents with the largest change of `lost` (without reason):

| document | lost | why |
|---|---|---|
| un-ar (general) | 15868 -> 16335 | Arabic: pdftotext and the layout cut the words into different pieces; the pieces reconciled with pieces anywhere in the document before, now only on the neighbouring pages (chance matches, the document is out of scope) |
| oj-gdpr-deu (general) | 119 -> 177 | letter pieces of words ("Absch", "nbe", "Lö") of pages 39 to 47 reconciled with pieces of other pages before |
| de-skript-ulm (general) | 324 -> 374 | decomposed umlauts ("f" + "ur" of "für") and formula letters ("x2", "q", "0") now reconcile only on their own and the neighbouring pages; on some pages fewer are lost, on others more (page 41: 14 "f") |
| oj-gdpr-eng (general) | 91 -> 126 | as oj-gdpr-deu: letter pieces ("Sec", "ti", "on") of pages 39 to 53 |
| us-b (general) | 0 -> 38 | a paragraph of the line-numbered bill text starts on page 89 and runs over two page breaks; its words of page 91 are two pages away (block far from its page; also `au4`, `Sec8`: footnote-like line numbers glued to words, matched by chance before) |
| 25.2044.01 (bs-docs) | 14 -> 35 | the caption "Abb. 6" of page 13 is glued into a paragraph that starts on page 11 (captions of pages 12 and 13 joined to it): two pages away |
| bl-afp-2027-2030 (library) | 40 -> 52 | header markers "2" of the ruled grids of pages 402 to 410 and a few glued words ("Aufgabenund") no longer find a twin elsewhere; "Eigenkapital" of pages 402 to 404 is found now |
| c-eesc-gdpr-deu (general) | 27 -> 17 | better: hyphen pieces ("Anwendungs-" "bereich") reconcile on their page, where before the pieces were taken by chance by other pages |
| bverfg (general) | 145 -> 154 | pages 1 to 3 (head notes) and 8 lose a few long words that matched twins on other pages before, pages 14 to 41 find a few more; not read further |
| bt-drs-19-25160 (general) | 22 -> 13 | better: words hyphenated at a page break ("Änderungs-gesetzes") reconcile on the neighbouring page |

Next by size: gav-personalverleih (private) 8 -> 0 (split initial letters "D ie", "efiniert" reconcile on their page).
No document got clearly worse by a fault of the matcher after `NearPageMatching`; the documents that lose more lose
words of blocks two or more pages away from their start page or chance matches of pieces.

After the review (f1986c5): step 4 had let the missing words of page n+1 meet the later words of page n-1 (two pages
apart). It now compares page n alone with the later pages n-1 to n+1 and page 0, then pages n and n+1 together with the
later pages n, n+1 and page 0. Against 984b3c1 this lost 1 more word in the library (bs-fkom), 6 in bs-docs
(23.5392.02 +2, 24.1692.01 +2, two documents +1) and 51 in the general corpus (un-ar +37, ff-it +4, us-b +3, c-eesc +2),
all pieces that had been reconciled two pages apart; the private samples are unchanged. The guards of the matching
(`FlowBounds`, closed forms, `ReshapeCandidates` for page 0) change no number (differential tests). Times measured with
the reviewer's scripts: a word "0" 300 times on 400 pages 20.1 s -> 0.19 s; 1000 synthetic pages x 400 words 1.15 s ->
0.60 s; plain path of 1000 pages with 10 000 open words on page 0 15.1 s -> 0.21 s; bl-afp against itself 0.32 s ->
0.07 s, with every 15th word dropped 0.42 s -> 0.28 s, as plain path 0.54 s -> 0.22 s (same lost counts). Peak memory
of bl-afp: the bag of its 196 401 words takes 13 MB (31 MB peak while splitting the text), one comparison 36 MB more;
the 80 MB of the script are several bags at once.

### Tasks 4 to 7: the report of the conversion (2026-12-21)

The reading did not change: after Task 4 (47646e0) and after Task 7 (246d9f3), `php bin/corpus run develop HEAD`
reports 0 changed documents on the library corpus (8), bs-docs (166), the general corpus (65) and the private samples
(5), guardrails ok. The corpus worker has its own pipeline, so these runs prove the structuring, not the converter
(Task 8 runs the converter on the corpora).

Deviations from the plan, following the code:

- Task 4: `ScanPageInsertion::insertInto()` still takes a `Document`; `PlainTextOfScanPages::withTheScanPages()`
  appends the entries of the reflow to those of the given `DocumentWithRemovedTexts`. `bin/corpus-structure` and
  `tools/render-corpus.php` needed no change: they never name the class (they read `->document` and the list through
  `StateWords::removedTextsOf`, duck typed), so old git states run as before.
- Task 6: `ReadingCheck::check()` returns `WordCheckOutcome` (`@internal`: the word check, or the cause and, for
  `CheckFailed`, the fault for the caller), the small result object the plan allowed. The fault is injected through a
  second constructor closure `accountOfTheWords` (default `WordAccount::of`).
- Task 7: `PdfConverter` takes an optional `?ReadingCheck` (the test seam for intl missing and a failing check).
  `ConversionFacts` lives in `PdfReader\Report` and builds the report (`reportWith()`; on the plain path the plain
  text pages are `1 .. pageCount`). `structure()` returns the `FallbackCause` instead of null, `withTheScanPages()`
  returns the pages that got the plain text (none when putting them in failed).
- `TooLittleTextInTheLayout` covers both silent fallbacks: a layout that holds too little text as a whole (a scan
  whose text layer pdftohtml does not see) and a layout that holds too little once its scan pages are taken out (plan
  2). Both end in the same test of `structure()`; the docblock of the case says so.
- `ReportSentences`: a run of three or more pages is a range ("Pages 9 to 11"), two neighbouring pages are two pages
  ("Pages 9 and 10"); one page or word is singular ("Page 9 had ...; it got the plain text.", "1 word of the plain
  text is missing ...").
- The existing tests of `PdfConverterTest` that set a problem reporter now see the new sentences where they apply: the
  silent fallback (three tests; the two named "FallsBackQuietly..." are renamed "FallsBack..."), the scan page sentence,
  and the loss sentence where a fault leaves the scan page empty (16 and 18 words, the words of the scan page).

### Task 8: proof on the corpora and the time of the check (2026-12-21)

After a fresh `php bin/corpus run develop HEAD` at d9e0c7b on the four corpora (0 changed each, guardrails ok),
`php tools/check-reading-report.php <store> <store>/snapshots/HEAD-d9e0c7b` runs the real `PdfConverter` with the
recorded poppler output (`RecordedPdfTextExtractor`) and compares each report with the words file of the snapshot
(path, words, found + joined + split, removed rightly, lost with reason by reason, lost without reason and its pages):

| corpus | documents | differ | check: median | 95th percentile | maximum | share of the conversion without poppler: median / 95th / max |
|---|---|---|---|---|---|---|
| library | 8 | 0 | 0.042 s | 0.782 s | 0.782 s (bl-afp) | 7.5 % / 17.8 % / 17.8 % |
| bs-docs | 166 | 0 | 0.003 s | 0.041 s | 0.073 s (26.5190.01) | 5.6 % / 7.8 % / 59.6 % |
| general | 65 | 0 | 0.013 s | 0.324 s | 1.336 s (un-ar) | 7.0 % / 50.9 % / 71.4 % |
| private | 5 | 0 | 0.003 s | 0.034 s | 0.034 s (gav-personalverleih) | 18.1 % / 38.5 % / 38.5 % |

The same proof against the snapshots of f1986c5 (before Task 8, the same counting) also gave 0 differ on all four.
`meta.json` records no poppler times, so the share is of the conversion without poppler (structuring and check);
against a real conversion, where poppler takes seconds, it is smaller.

Memory: the check holds the bags of both texts and the comparisons. Peak memory of the conversion with the recorded
extractor, without and with a reading reporter: bl-afp (446 pages) 120 -> 210 MB, bs-budget 92 -> 154 MB, zh 10 ->
14 MB. With PHP's default `memory_limit` of 128 MB the tool dies on bl-afp; it is run with `-d memory_limit=4G`.
A conversion that fits its limit without the check can exceed it with the check (a fatal error, not a caught fault).

Deviations:

- The tool calls `PdfConverter` directly, not `PdfReader`: `PdfReader` builds its converter itself, and the time of
  `ReadingCheck::check()` is taken by a subclass injected through the converter's `?ReadingCheck` seam
  (`ReadingCheck` is no longer `final`; its docblock says why). No page limit and a budget of one hour apply.
- `readRecordedRules` stays in `tools/render-corpus.php` (and `tools/table-semantics.php`): those tools load the
  classes of an old git state, which has no `RecordedPdfTextExtractor`; the class has its own copy for the running
  checkout.
- No document differed, so no reading had to be aligned.

### After Task 9: memory of the check (2026-12-21)

Asked before the merge: a check must never cost a conversion. Measured on bl-afp: the conversion holds 31 MB when the check starts (layout, draft and images are out of scope already; `gc_collect_cycles()` freed nothing, so nothing of the conversion is released on purpose). The extra came from three places: `get_object_vars()` in `DocumentWords` left 27 MB of property tables on the blocks of the document, `PageWordMatching` held a second copy of both bags by word (21 MB at the peak), and the memory manager kept freed pages so the real peak grew by 62 MB for a use peak of 15 MB. Fixed in `37d254f` (properties read one by one, a test pins that counting leaves under 1 MB on 10000 blocks, 19 MB before), `a48d57e` (pages of a word read from the bags) and `1c85bec` (`gc_mem_caches()` before the check). `WordAccount` keeps the first and the current comparison as before: the first is a few hundred kB, the peak lies inside one comparison. Real peaks (`memory_get_peak_usage(true)`, recorded extractor) without -> with the check:

| document | before | after |
|---|---|---|
| bl-afp (446 pages) | 120 -> 210 MB | 120 -> 128 MB |
| bs-budget (368 pages) | 92 -> 154 MB | 92 -> 92 MB |
| zh | 10 -> 14 MB | 10 -> 12 MB |

Guard (`8d46cb3`): `ReadingCheck::estimateMemoryOfTheCheckInBytes()` is 4 MB + 60 bytes per byte of plain text (`MEMORY_OF_THE_CHECK_PER_BYTE_OF_PLAIN_TEXT`, `BASE_MEMORY_OF_THE_CHECK_IN_BYTES`; measured on 244 documents of the four corpora: at most 39 bytes per byte for Latin documents over 100 kB, 78 for the Arabic un-ar, largest rest over 60 bytes per byte 3.6 MB). The check is skipped as `UncheckedCause::NotEnoughMemory` when `memory_limit` (from `ini_parse_quantity`, -1 unlimited) less `memory_get_usage(true)` is smaller; the problem reporter gets "The words were not checked: too little memory left (needs about N MB)." Deviation: the memory in use is `memory_get_usage(true)` (what the process holds and the limit counts), not `memory_get_usage()`; `ReportSentences::of()` takes the `WordCheckOutcome` instead of the failure alone (it needs the estimate); the estimate is made after `gc_mem_caches()`. Proof: with `-d memory_limit=128M` bl-afp and bs-budget convert through the recorded extractor with a problem reporter and skip the check (needs about 81 and 56 MB), zh is checked; with 256M all three are checked; `tools/check-reading-report.php` 0 differ on 8, 166, 65, 5; `bin/corpus run develop HEAD` 0 changed on all four corpora.

### After the final Fable review (2026-12-21)

Nine points, none blocking, all closed:

1. A reading reporter that throws costs not the document: `PdfConverter` catches it and tells the problem reporter "The reading reporter failed: <class>: <message>"; the document is returned and cached (`PdfReaderTest`). The problem reporter is called as before, unguarded (`ReaderSettings`, README).
2. The memory estimate is 4 MB + 80 bytes per byte of plain text (un-ar needs 78); docblock and README say that it is an estimate from Latin texts and one Arabic text, no guarantee. With 128 MB bl-afp needs about 106 MB and bs-budget 73 MB, both skip the check and convert.
3. `ReadingCheck::check()` runs its guards inside its try, so a throwing `memoryInUseInBytes` is `CheckFailed`; a report that cannot be built is `ConversionFacts::reportOfAFailedCheck()` (no word check, no plain text pages on the layout path, every page on the plain path, page count at least 1), which cannot throw. Pinned by a scan page beyond the page count.
4. `ReadingReport`, `WordCheck` and `PageLoss` refuse inconsistent values (`InvalidArgumentException`); `PageLoss::MAX_EXAMPLES` is new and public. The proof tool still gives 0 differ on the four corpora, so every real report is consistent.
5. `ReportValuesTest` pins the string values of `ReadingPath`, `FallbackCause`, `UncheckedCause` and parses the README table of reasons against `RemovalReason::cases()` and `isLoss()`.
6. README: the memory sentence and the reporter sentence in the list of sentences, a budget used up before pdftotext is `PlainTextNotRead`, the reading reporter is called before the document is cached.
7. Time: `NoTimeLeft` also when less time is left than `estimateSecondsOfTheCheck()`, 8 microseconds per byte of plain text (measured on 244 documents: at most 1.1 for Latin documents over 50 kB, bl-afp 0.6, un-ar 6.4). `check()` takes the seconds left instead of a boolean. The budget counts whole seconds, so a small document needs one second left as before.
8. `ReadingCheck` is `final` again; `tools/check-reading-report.php` times it from the `isIntlLoaded` closure (the first step of the check) to the reading reporter (only the building of the report lies between). Its constants are private; tests go through the estimate methods.
9. `ReadingCheck::memoryLimitInBytesOf()` is tested for -1, 0, 128M, a byte count and a non-quantity.

Proof: `composer check` green (3210 tests), proof tool 0 differ on 8, 166, 65, 5, `bin/corpus run develop HEAD` 0 changed on all four corpora.

### Open points closed before 4.5.0 (2026-12-21)

On `bugfix/reading-report-open-points`; commits 180342d (long blocks), 9cf5115 (bound of the work), 34bdb1a (refactor).

**Words of a block over two or more page breaks.** Measured first (all four corpora, the real conversion on the
recorded poppler output): the lost words (without reason) that stand on a page two or more pages after the start page of
a block that holds them, up to the page of the next block: library 26 words (bs-budget p5 and p7: the paragraph of the
contents of pages 5 to 7; bvb p13: 10 table numbers that the block of page 11 holds, but its own page used them), bs-docs
32 (25.2044.01 p13: the caption "Abb. 6" glued into a paragraph of page 11; 26.0720.01 the same bvb table; 26.5190.02 p5
"Einleitende Bemerkungen"), general 16 (us-b p91, a bill paragraph from page 89), private 0. Blocks that run over two or
more page breaks: 13, 9, 10 and 1; every word found stood exactly two pages after the start; the longer ones (3 pages:
bs-fkom p70, 26.0939.01 p16; 6: 26.5190.01 p48; 7: gav-personalverleih p29) are followed by pages without text of the
layout (images, maps, rotated tables).

Built: `DocumentWords::ofDocument()` gives the bag the words of its long blocks (`WordBag::wordsOfLongBlocks()`, start
page => page of the next block => word => count; `mergedWith()` keeps them, so the account keeps them when it puts words
back). The next block is the next in reading order that has a page and is no footnote and no hint (the hint inserter
puts a hint after the first block of the next page; scan page blocks stand in page order). The last block and a block
whose next block stands on an earlier page get none. `PageWordMatching` has a step 5 after the reshaped words: a whole
word still missing on page n is taken from the words of a long block that start on page n-2 down to
n-`MAX_PAGES_A_BLOCK_RUNS_ON` (3) and run on at least to page n, as often as the block holds it and as it is still open
on the start page. Only words that are lost otherwise are taken, and nothing another step used, so no word can be lost
that was not lost before. The bound 3: every measured case is 2; 3 allows a paragraph over three page breaks and keeps a
contents list or a paragraph glued over many pages from taking words of pages far away. No public field: the span is
derived inside the count, so the conversion and the corpus tool count the same.

Words before (HEAD-d189122) -> after (HEAD-9cf5115; HEAD-34bdb1a has byte-identical words files):

| corpus | words | found + joined + split | removed rightly | lost with reason | lost without reason |
|---|---|---|---|---|---|
| library (8) | 398127 | 390695 -> 390710 | 4729 -> 4730 | 2293 | 410 -> 394 |
| bs-docs (166) | 454729 | 439845 -> 439867 | 11634 | 2632 | 618 -> 596 |
| general (65) | 1269839 | 1232975 -> 1232991 | 16080 | 2829 | 17955 -> 17939 |
| private (5) | 11809 | 11263 | 41 | 505 | 0 |

Every document that changed (four of 244, no other number changed, no page lost a word more):

| document | lost | why |
|---|---|---|
| 25.2044.01 (bs-docs) | 35 -> 15 | p13 -20: the caption "Abb. 6" glued into the paragraph that starts on page 11 |
| bs-budget-2027 (library) | 174 -> 158 | p7 -15, p5 -1: the contents of pages 5 to 7 read as one paragraph of page 5 (and its title of page 3); one word more is removed rightly, as the found word frees a rightful one |
| us-b (general) | 38 -> 22 | p91 -16: the last page of the bill paragraph that starts on page 89 |
| 26.5190.02 (bs-docs) | 2 -> 0 | p5 -2: "Einleitende Bemerkungen" in the block that starts on page 3 |

The bvb table numbers of page 13 (26.0720.01 and its library copy) stay lost: the block of page 11 holds them, but those
words of page 11 are matched on their own page.

**Bound of the work of one word.** Measured (every word of every comparison of the check, the four corpora): the dynamic
programming of `NearPageMatching` takes at most 99 009 steps for one word (general; library 22 737, bs-docs 2 367,
private 83; a step is a pair of flows into and out of a page, summed over the pages), about 10 ms. The alternating case
(300 on each of 1000 pages, short in the result on the odd pages and in pdftotext on the even ones) takes about 90
million, 9 s. `MAX_STEPS_OF_A_WORD` is 200 000 (twice the largest measured). Above it the word is matched in one pass:
each page on itself first, then what is left over the break to the next page as far as that page holds a surplus of the
other state (so its own matches are never cut); every word is counted once (`found + missing` and `found + open` are the
two counts), it may find fewer on neighbours, never more. The count of the steps needs no flow lists. Tests: the
differential test against `UnguardedNearPageMatching` (20 000 random cases, all below the bound by construction, which
the test asserts) still passes; the alternating case of 1000 pages x 300 takes under 2 s (measured 0.00 s) and finds
every word; an alternating case of 30 pages x 120 above the bound finds as many as the full dynamic programming; on 20
random cases of 60 pages up to 200 every word is counted once and the fallback never finds more.

Proof: `composer check` green (3226 tests). `php bin/corpus run develop HEAD` at 9cf5115 and again at 34bdb1a: 0 changed
of 8, 166, 65, 5, guardrails ok. `php -d memory_limit=4G tools/check-reading-report.php <store>
<store>/snapshots/HEAD-34bdb1a`:

| corpus | documents | differ | check: median | 95th percentile | maximum | share without poppler: median / 95th / max |
|---|---|---|---|---|---|---|
| library | 8 | 0 | 0.048 s | 0.876 s | 0.876 s (bl-afp) | 7.3 % / 22.0 % / 22.0 % |
| bs-docs | 166 | 0 | 0.004 s | 0.048 s | 0.085 s (26.5190.01) | 6.8 % / 13.1 % / 70.1 % |
| general | 65 | 0 | 0.015 s | 0.368 s | 1.393 s (un-ar) | 8.3 % / 55.5 % / 71.9 % |
| private | 5 | 0 | 0.003 s | 0.036 s | 0.036 s (gav-personalverleih) | 24.6 % / 46.7 % / 46.7 % |

The times are a little above those of Task 8 (bl-afp 0.78 s, un-ar 1.34 s); the same tool on the code before these
commits gave bl-afp 0.93 s on the same machine in the same hour, so the difference is the machine, not the change.

After the Fable review (4b631cc): a page takes first from the long block whose reach ends soonest (start plus the bound,
or the page of its next block), not from the nearest one, which could leave a later page without the block an earlier
page took; the guard of the open words of the start page and this order are pinned by tests that fail without them, the
30-page test asserts that it is above the bound (401 307 steps); docblocks name the limits (the allowance is a count per
word, a block before a gap of pages runs on to the next block, out-of-order blocks are only hints and left out). Words
files of all four corpora byte-identical to 34bdb1a, corpus runs 0 changed, proof tool 0 differ on 8, 166, 65, 5.
