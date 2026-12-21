# Scan Pages Get the Plain Text (part 8b, plan 2) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A page whose text layer pdftotext reads and the layout reading does not (a scan with an invisible OCR layer) gets the plain text of that page at its place, while the other pages stay on the layout path.

**Architecture:** The converter calls pdftotext in every conversion. `ScanPages::find()` (`PdfReader\Completeness`) compares, page by page, the characters of the layout (with the list of removed text) with those of pdftotext and names the scan pages. Their content is taken out of the layout before structuring (`PdfLayout::withoutTheContentOfPages()`). After structuring, `ScanPageInsertion` (`PdfReader\Structure`) reflows each run of consecutive scan pages with `TextReflower::reflowPages()` and puts its blocks, with `pdfPage` set, before the first block of a later page. A layout that holds too little text once the scan pages are taken out goes to the plain path as a whole, as today. The corpus worker and the render tool call the same classes, so the corpus proves what the converter does.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, php-cs-fixer (`composer check`), poppler 26.10, the corpus tool `bin/corpus`.

**Spec:** `docs/superpowers/specs/2026-12-20-loss-report-design.md`, section 2 and section 4 point 2. State of plan 1: `docs/session-notes/2026-12-20-part-8b-1-removed-text.md`.

---

## The measure that fixed the bounds (done while writing this plan, 2026-12-21)

For every page of the four corpora (library 8, bs-docs 166 with text, general 65, private 5; 5499 pages) the characters without whitespace were counted: `L` the text of the layout lines plus the texts of the list of removed text on that page, `P` the text of pdftotext on that page (split at form feeds). Script: `/private/tmp/claude-501/s/728708189343/scratchpad/measure.php`, output `*.tsv` beside it.

- Of the pages with `P >= 50`, 144 have `L/P < 0.05` and 5302 have `L/P >= 0.7`; there is no page in between.
- The highest ratio of a scan page: 0.015 (vd-payerne-pv p32, the stamp "Annexe N", 7 of 481 characters). The lowest ratio of an ordinary page: 0.812 (altacv p1), then 0.925 (un-ar).
- All low pages have `L = 0` except the stamps of Payerne. With `L = 0` and `0 < P < 50` there is one page (de-budenheim-ns p9, 35 characters, a scan).
- Documents on the layout path today that have scan pages: bs-docs `22.0834.02` (p18 to p33), `26.0321.01` and `26.0331.01` (p9 to p11), `26.0555.01` (p22); general `vd-payerne-pv` (every page; the stamps alone kept it on the layout path). The other documents with such pages (26.1546.01, 26.5165.01, 26.5429.01, de-budenheim-ns, ocr-pricelist-1919, zh-herrliberg-gv, the private einsatzvertrag, einschreibebogen, rahmenvereinbarung) have no layout text at all and take the plain path as a whole already.

Bounds: a page is a scan page when pdftotext holds **at least 20 characters** on it (the least text of a document, `PdfConverter::MIN_TEXT_CHARACTERS`) and the layout with the list holds **less than a tenth** of that. Both lie far from every measured page.

**Run or page:** each run of consecutive scan pages is reflowed as one text (the reflower joins a paragraph over a page break and removes running lines repeated on half of the pages of the run). On `22.0834.02` the sentences run over the page breaks of the scan (p21 ends "… Gleichstellung", p22 starts "auch tuenn diese …"), so reflowing per page would cut them.

## Rules for every task

- Read `docs/coding-guidelines.md` before writing code (A1 names say what a method does to which object; A5 no unnamed numbers; A6 at most four parameters, short methods). Commit messages `Prefix: imperative`, ending with the line `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Test first: write the test, run it and see it fail, then implement.
- Every new class gets `@internal` in its class docblock (`tests/Unit/PublicApiTest.php` fails otherwise). A new method of the public class `PdfLayout` gets `@internal` in its docblock.
- Documents without scan pages must not change by a byte (no other stage, renderer or threshold changes).
- Run single tests with `vendor/bin/phpunit --filter <TestName>`; run `composer check` before each commit (style, PHPStan, all tests, file sizes). `composer fix:style` fixes style.
- Do not push, do not merge; the coordinator does that.
- `bin/corpus-structure` and `tools/render-corpus.php` run against **old git states**: a class that a state may lack is used only behind `class_exists(...)` / `method_exists(...)` (the autoloader of the worker loads the state's own `src/`).

## File structure

| File | Responsibility |
|---|---|
| `src/Structure/TextReflower.php` | new `reflowPages()`: the reflow of given pages, no title, every block with its start page |
| `src/Completeness/ScanPages.php` (new) | which pages are scans, with the plain text of each |
| `src/Layout/PdfLayout.php` | new `withoutTheContentOfPages()` |
| `src/Structure/ScanPageInsertion.php` (new) | reflows the runs of scan pages and puts their blocks into the document |
| `src/PdfConverter.php` | pdftotext in every conversion, scan pages out before and in after structuring |
| `src/Cache/CacheKey.php` | `FORMAT_VERSION` 38 -> 39 |
| `bin/corpus-structure`, `tools/render-corpus.php` | the same steps for states that have the classes |
| `README.md` | one paragraph on scan pages |

---

### Task 0: Baseline

**Files:** none (scratch directory `S=/private/tmp/claude-501/s/728708189343/scratchpad/plan2`).

- [ ] **Step 1: branch.** On `develop` with a clean tree (the untracked `docs/session-notes/2026-12-19-mz-quality-review.md` is the owner's and stays untracked): `git flow feature start scan-pages-plain-text`.
- [ ] **Step 2: renders of develop.** Read the head of `tools/render-corpus.php` for its arguments, then:

```bash
S=/private/tmp/claude-501/s/728708189343/scratchpad/plan2
mkdir -p "$S/develop-src" && git archive develop src | tar -x -C "$S/develop-src"
php tools/render-corpus.php "$S/develop-src" var/corpus "$S/before/library"
php tools/render-corpus.php "$S/develop-src" ../bs-docs/var/corpus "$S/before/bsdocs"
php tools/render-corpus.php "$S/develop-src" var/corpus-general "$S/before/general"
php tools/render-corpus.php "$S/develop-src" var/corpus-private "$S/before/private"
```

- [ ] **Step 3: words of develop.** Per corpus `php bin/corpus words develop` (options: none for the library; `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`; `--corpus general`; `--manifest docs/session-notes/2026-12-19-mz-quality-review/manifest.tsv --store var/corpus-private`), saved to `$S/before/words-<corpus>.txt`. If a store has no snapshot of the current develop commit, run `php bin/corpus run develop develop` with the same options first. No commit.

### Task 1: `TextReflower::reflowPages()`

**Files:**
- Modify: `src/Structure/TextReflower.php`
- Test: `tests/Unit/Structure/TextReflowerTest.php`

`reflowPages(array $textsByPdfPage): ReflowedText` takes the texts of some pages of pdftotext, keyed by their PDF page (from 1, ascending, not necessarily consecutive), and reflows them as `reflowWithRemovedTexts()` does, with two differences: no title is taken from the first page (the pages lie inside a document), and every block carries the PDF page it starts on (`TextBlock::onPage($pdfPage, null)`). A block starts on the page of its first line; a paragraph joined over a page break keeps the page it started on; a marker line carried over a page break counts as the first line of its item. Page numbers and running lines are removed as on the plain path, with entries on their PDF pages. `reflow()` and `reflowWithRemovedTexts()` stay byte for byte as they are (their blocks keep `pdfPage` null).

- [ ] **Step 1: Write the failing tests.**

```php
public function testReflowsGivenPagesWithTheStartPageOfEveryBlock(): void
{
    $result = (new TextReflower())->reflowPages([
        18 => "Gutachten zur Frage der Kompetenz\n\nDer Kanton darf die Lohngleichheit regeln, wenn das\nBundesrecht",
        19 => "keine abschliessende Regelung trifft. Das ist hier\nder Fall.\n\nZweiter Abschnitt mit einem eigenen Satz, der hier endet.",
    ]);

    $blocks = $result->document->blocks;
    self::assertNull($result->document->title, 'pages inside a document give no title');
    self::assertSame([18, 18, 19], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $blocks));
    self::assertStringEndsWith('der Fall.', $blocks[1]->text, 'the paragraph runs over the page break and keeps its start page');
    self::assertNull($blocks[0]->printedPage);
}

public function testListsThePageNumbersOfGivenPagesOnTheirPdfPage(): void
{
    $result = (new TextReflower())->reflowPages([
        20 => "3\nEin Satz auf der Seite, der hier zu Ende geht.\nNoch eine Zeile.",
        21 => "4\nWeiterer Text auf der nächsten Seite.\nUnd noch eine.",
    ]);

    self::assertEquals(
        [RemovedText::tryToList(20, '3', RemovalReason::PageNumber), RemovedText::tryToList(21, '4', RemovalReason::PageNumber)],
        $result->removedTexts,
    );
}

public function testTakesNoTitleFromTheFirstGivenPage(): void
{
    $result = (new TextReflower())->reflowPages([5 => Fixtures::text('motion-23.5123.01.txt')]);

    self::assertNull($result->document->title);
    self::assertStringStartsWith('Motion betreffend', $result->document->blocks[0]->text);
}

public function testTheWholeTextKeepsItsBlocksWithoutPages(): void
{
    $document = (new TextReflower())->reflow("Ein Absatz.\fNoch ein Absatz.");

    self::assertSame([null, null], array_map(static fn(TextBlock $block): ?int => $block->pdfPage, $document->blocks));
}
```

Check the page number pattern of the default conventions (`Conventions::pageNumberPattern()`) before relying on "3" being removed; if a bare number is no page number there, use "Seite 3". Check that `TextBlock` exposes `pdfPage` and `printedPage` as public properties (it does since 6b).

- [ ] **Step 2: Run them.** `vendor/bin/phpunit --filter TextReflowerTest` — the three new tests fail (`reflowPages` does not exist); the fourth passes.
- [ ] **Step 3: Implement.** Split `splitIntoPages()` so that one private method turns the text of one page into its trimmed lines (blank lines at both ends dropped); `reflowPages()` uses it for the given pages and skips pages without lines. The paragraphs (`array{text, lines}`) get a third key `pdfPage`; `paragraphsOfPage()` gets the PDF page of its page; the carried marker carries its page with it. `classify()` stays as it is; `reflowPages()` sets the pages on the blocks it returns (`$block->onPage($paragraph['pdfPage'], null)` for each block and its paragraph, in order), `reflowWithRemovedTexts()` does not. No mutable state on the object.
- [ ] **Step 4: Run** `vendor/bin/phpunit --filter TextReflowerTest` — all pass (the existing tests are the guard that the plain path is unchanged).
- [ ] **Step 5:** `composer check`, then commit `Feat: reflow given pages with the start page of every block`.

### Task 2: `ScanPages`

**Files:**
- Create: `src/Completeness/ScanPages.php`
- Test: `tests/Unit/Completeness/ScanPagesTest.php`

```php
/**
 * The pages whose text layer the layout reading did not see: pdftotext holds a clear amount of text on them and the
 * layout, together with the text the reader listed as removed on that page, almost none (a scan with an invisible
 * text layer). Measured on the 5499 pages of the four corpora (2026-12-21): ordinary pages hold at least 0.81 of the
 * characters of pdftotext in the layout, scan pages at most 0.015 (a stamp beside the scan); nothing lies between.
 *
 * @internal
 */
final readonly class ScanPages
{
    /** The least text of a page that can be a scan page: the least text of a document (PdfConverter). */
    private const MIN_CHARACTERS_OF_THE_PLAIN_TEXT = 20;

    /** Below this share of the characters of pdftotext in the layout, the layout did not read the page. */
    private const MAX_SHARE_READ_BY_THE_LAYOUT = 0.1;

    /** @param array<int, string> $plainTextsByPdfPage the text of pdftotext of every scan page, by PDF page from 1, ascending */
    private function __construct(public array $plainTextsByPdfPage) {}

    public static function none(): self;

    /** @param string $plainText the text of pdftotext, the pages separated by form feeds */
    public static function find(PdfLayout $layout, string $plainText): self;

    /** @return list<int> the PDF pages, from 1, ascending */
    public function pdfPages(): array;

    public function isEmpty(): bool;

    /** @return list<array<int, string>> the runs of consecutive scan pages, each its texts by PDF page */
    public function runs(): array;
}
```

Characters are counted without whitespace (`preg_replace('/\s+/u', '', ...)`, form feeds included), with `mb_strlen`. Page `i` of the layout (index from 0) is PDF page `i + 1` and the `i`-th text between form feeds of pdftotext (after `\r\n` and `\r` became `\n`). Only pages of the layout count (pdftotext may run longer when the layout was cut by a limit). The layout characters of a page are the texts of its lines plus the texts of `$layout->removedTexts` whose `pdfPage` is that page.

- [ ] **Step 1: Write the failing tests** with hand-built layouts (`new PdfLayout([new LayoutPage(842.0, [<lines>], 595.0), ...])`; look at `tests/Unit/Layout/PdfLayoutTest.php` and the existing tests for how a `LayoutLine` is built). Cases:
  1. a page with no layout line and 400 characters of pdftotext is a scan page; its plain text is kept by its PDF page;
  2. a page whose layout holds the same text as pdftotext is none;
  3. a page with a stamp of 7 characters in the layout and 481 in pdftotext is a scan page (the Payerne case);
  4. a page with 19 characters of pdftotext and no layout is none, with 20 it is one;
  5. a page whose layout is empty but whose text stands in `removedTexts` (rotated) is none;
  6. a text of pdftotext with more pages than the layout: the extra pages are no scan pages;
  7. `runs()` of pages 3, 4, 5, 9 gives `[[3 => ..., 4 => ..., 5 => ...], [9 => ...]]`;
  8. `none()` is empty and has no runs.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter ScanPagesTest` — fail (class missing).
- [ ] **Step 3: Implement** as specified above.
- [ ] **Step 4: Run** — pass.
- [ ] **Step 5:** `composer check`, commit `Feat: find the pages whose text layer the layout did not read`.

### Task 3: `PdfLayout::withoutTheContentOfPages()`

**Files:**
- Modify: `src/Layout/PdfLayout.php`
- Test: `tests/Unit/Layout/PdfLayoutTest.php`

```php
/**
 * The same layout with nothing on the given pages: no lines, no images, no column regions and no entries of the list
 * of removed text there. The pages themselves stay (with their size), so page indexes do not move. Used for scan
 * pages, whose text comes from pdftotext instead; the image of a scan page is the page itself, so it gives no hint.
 *
 * @param list<int> $pdfPages from 1
 *
 * @internal
 */
public function withoutTheContentOfPages(array $pdfPages): self
```

`PdfImage::$page` counts from 1; `$columnRegions` is indexed by page index from 0 (an emptied page gets `[]`); vector regions, outline, page numbering scheme, text frames and the rules shortfall stay. An empty list returns `$this`.

- [ ] **Step 1: Write the failing tests:** lines of page 2 gone and page 1 untouched; the image on page 2 gone, the one on page 1 kept; the column regions of page 2 empty; a removed text of page 2 gone, of page 1 kept; the page count and sizes unchanged; an empty list gives the same object (`assertSame`).
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter PdfLayoutTest` — fail.
- [ ] **Step 3: Implement.** Keep it under 30 lines; a private static helper per member if needed.
- [ ] **Step 4: Run** — pass.
- [ ] **Step 5:** `composer check`, commit `Feat: take the content of given pages out of a layout`.

### Task 4: `ScanPageInsertion`

**Files:**
- Create: `src/Structure/ScanPageInsertion.php`
- Test: `tests/Unit/Structure/ScanPageInsertionTest.php`

```php
/**
 * Puts the plain text of the scan pages into a document structured from the rest of the layout: each run of
 * consecutive scan pages is reflowed as one text (a paragraph goes on over a page break of the scan), its spans are
 * built as on the plain text path, and its blocks go before the first block, other than a footnote, that starts on a
 * later page; when there is none, after the last block that is no footnote (footnotes stay at the end).
 *
 * @internal
 */
final readonly class ScanPageInsertion
{
    public function __construct(private TextReflower $reflower, private InlineSpanBuilder $spanBuilder) {}

    /** The document with the blocks of the scan pages, and the text their reflow removed (page numbers, running lines). */
    public function insertInto(Document $document, ScanPages $scanPages): ReflowedText;
}
```

The title of the document stays. With `ScanPages::none()` the result holds the same `Document` object and no entries. Blocks with `pdfPage` null (none on the layout path) are passed over in the search for the place.

- [ ] **Step 1: Write the failing tests:**
  1. blocks on pages 1 and 5 and a scan run 2 to 3: the run's blocks stand between them, with `pdfPage` 2 and 3;
  2. a run after the last page with blocks and footnote blocks at the end: the run's blocks stand before the footnotes;
  3. a scan run on page 1 before every block: first in the document;
  4. two runs (2 and 7): each at its place;
  5. a web address in the scan text gets its link span (`InlineSpanKind` of a URL) as on the plain path;
  6. `ScanPages::none()` returns the same document (`assertSame`) and no removed texts;
  7. the removed page numbers of the scan text come back in `removedTexts`.
  Build `ScanPages` through `ScanPages::find()` with a layout whose scan pages have no lines (there is no other constructor).
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter ScanPageInsertionTest` — fail.
- [ ] **Step 3: Implement.** `insertInto` loops the runs in order; one private method finds the place of a run (index of the first block that is no footnote and whose `pdfPage` is greater than the last page of the run, else after the last block that is no footnote), another builds the blocks of a run (`reflowPages`, then `$this->spanBuilder->document(...)`).
- [ ] **Step 4: Run** — pass.
- [ ] **Step 5:** `composer check`, commit `Feat: put the plain text of scan pages into the document`.

### Task 5: The converter reads scan pages

**Files:**
- Modify: `src/PdfConverter.php`, `src/Cache/CacheKey.php`, `README.md`
- Test: `tests/Unit/PdfConverterTest.php`, `tests/Unit/PdfReaderTest.php` (call lists), `tests/Support/FakePdfTextExtractor.php` only if needed

The new flow of `convert()`:

1. `extractLayout` as today (failure: report and plain path, as today).
2. The plain text beside the layout: if time is left (`$budget->ensureTimeLeftFor('extracting the plain text')`), `extractText`; a `TextExtractionFailedException` here is reported (`'The plain text could not be read, pages whose text layer the layout missed stay empty: %s'`) and the conversion goes on without scan pages.
3. `$scanPages = $plainText === null ? ScanPages::none() : ScanPages::find($layout, $plainText)`.
4. Images as today, then `$layout = $layout->withImages(...)->withoutTheContentOfPages($scanPages->pdfPages())`; then vector regions as today (on the reduced layout, so a layout of nothing but scan pages is not scanned for graphics).
5. Structure and the enough-text check as today. If the document is kept: `return $this->scanPageInsertion->insertInto($document, $scanPages)->document;`.
6. Plain path: `$rawText = $plainText ?? $this->extractor->extractText($pdf, $budget)` (after `ensureTimeLeftFor` as today), then as today. A layout that holds too little text once the scan pages are out (Payerne: only stamps) takes this path as a whole.

Split `convert()`/`structureWithLayout()` so no method grows beyond about 30 lines and none has more than four parameters (a private method `plainTextBesideTheLayout(string $pdf, TimeBudget $budget): ?string` is one natural cut). The class docblock says that pdftotext runs in every conversion and what a scan page gets.

- [ ] **Step 1: Write the failing tests** (`FakePdfTextExtractor` with a layout and a `rawText`):
  1. a layout with text on page 1 and none on page 2, and a plain text whose page 2 holds a paragraph: the document has the layout blocks of page 1, then the paragraph of page 2 with `pdfPage` 2; the calls are `['extractLayout', 'extractText', 'extractImages', 'extractVectorRegions']`;
  2. the same without page 2 text in pdftotext: the document equals the one of today (no extra block);
  3. a layout of only a stamp (`Annexe 1`, 8 characters) on each of three pages and three pages of plain text: the plain path as a whole (`pdfPage` null on the blocks, as the plain path is today);
  4. `extractText` throws `TextExtractionFailedException` and the layout holds enough text: the document is built from the layout and the report names the plain text;
  5. the budget is used up after the layout step and the layout has enough text: no `extractText` call, the layout document comes back (adapt `testListsNoImagesWhenTheLayoutStepUsedUpTheBudget` and `testStartsNoPlainTextStepWhenTheLayoutStepUsedUpTheBudget`, which must keep their meaning);
  6. on the plain path the text is not extracted twice (`extractText` once in the calls).
  Update the call lists of the existing tests (`extractText` now follows `extractLayout`) and of `PdfReaderTest`; do not weaken any other assertion.
- [ ] **Step 2: Run** `vendor/bin/phpunit --filter 'PdfConverterTest|PdfReaderTest'` — the new tests fail.
- [ ] **Step 3: Implement** the flow above; `CacheKey::FORMAT_VERSION` 38 -> 39 (and its test, if one pins it: `grep -rn "FORMAT_VERSION" tests`).
- [ ] **Step 4: README.** In the section that describes the conversion path (search `pdftotext` and "plain text, fallback"), add one paragraph: pdftotext runs in every conversion; a page whose text pdftotext reads and the layout does not (a scan with an invisible text layer: less than a tenth of the characters, at least 20) gets the reflowed plain text at its place, its blocks carry `pdfPage` and no `printedPage`; a document whose layout holds too little text without those pages takes the plain path as a whole. Update the line of the tools table (`plain text, fallback when the layout cannot be read`) to say it also gives the text of scan pages.
- [ ] **Step 5: Run** `composer check` — green. Commit `Feat: give scan pages the plain text in every conversion`.

### Task 6: The corpus worker and the render tool take the same steps

**Files:**
- Modify: `bin/corpus-structure`, `tools/render-corpus.php`

The worker structures from the recorded files; for a state that has `PdfReader\Completeness\ScanPages` (checked with `class_exists`, which loads the state's own class) and a document whose `text.txt` is recorded, it must do what the converter does:

```php
$scanPages = scanPagesOf($store, $id, $layout); // ScanPages::none() when the class or the text is missing; null for an old state
$structuredLayout = $layout->withImages($images)->withVectorRegions($regions);
if ($scanPages !== null) {
    $structuredLayout = $structuredLayout->withoutTheContentOfPages($scanPages->pdfPages());
}
$document = DocumentStructurer::forProfile($profile)->structure($structuredLayout);
```

and after structuring, for the snapshot (`.txt`, `.tables.json`) and the words: `$insertion = (new ScanPageInsertion(reflowerOf($profile), new InlineSpanBuilder(<conventions of the profile>)))->insertInto($document, $scanPages)`, `$document = $insertion->document`. The words file of the layout path gets the entries of the insertion on its `end` state (`'removed' => StateWords::removedTextsOf($insertion)`, merged with nothing else, since `end` carries none today); `measureWords` gets the reduced layout, so the path decision (`hasEnoughText(textOfLayout(...))`) sends a layout of only scan pages to the plain path as the converter does. Check `InlineSpanBuilder`'s constructor of the state the same way `reflowerOf` checks the reflower (a state with `ScanPages` has the conventions parameter; no fallback needed beyond `class_exists`). The vector regions stay on scan pages in the worker as in the converter.

`tools/render-corpus.php` reads the recorded `text.txt` too (`$store->textPath($id)`) and takes the same two steps around its `structure()`; it renders the layout path only, as today.

Update the docblocks of both files (one sentence each: scan pages get the plain text as in `PdfConverter`).

- [ ] **Step 1:** Implement in the worker. There is no unit test of the worker; the proof is Task 7. Run `php bin/corpus-structure . ../bs-docs/var/corpus "$S/probe"` on a copy is too slow; instead run the worker on the bs-docs store restricted by hand: create `$S/probe-store` with symlinks `poppler/22.0834.02` and `poppler/19.5579.04` (and whatever `CorpusStore::recordedIds()` needs: read it) and run `php bin/corpus-structure . "$S/probe-store" "$S/probe-out"`. Check: `22.0834.02.txt` holds paragraphs of the scan pages after the blocks of page 17; `19.5579.04.txt` equals the develop snapshot of it.
- [ ] **Step 2:** Implement in `tools/render-corpus.php`, run it on the same probe store, look at `22.0834.02.html`: the text of the expert opinion stands after the report, before the footnotes.
- [ ] **Step 3:** `composer check`, commit `Feat: read scan pages in the corpus worker and the render tool`.

### Task 7: Corpus proof

**Files:** none in `src/` unless a fault is found (then a `Fix:` commit with a test first, and this task again).

- [ ] **Step 1: runs.** Commit everything. Per corpus `php bin/corpus run develop HEAD` with the options of Task 0 Step 3. Expected changed documents: library 0, bs-docs exactly `22.0834.02`, `26.0321.01`, `26.0331.01`, `26.0555.01`, general exactly `vd-payerne-pv`, private 0. The guardrail may report falls of `lost` only; a word guardrail violation of these documents needs a reason (write it down).
- [ ] **Step 2: renders.** Render HEAD as in Task 0 Step 2 (with `.` as source root) into `$S/after/<corpus>` and `diff -rq "$S/before/<corpus>" "$S/after/<corpus>"`: only the files of the documents above differ.
- [ ] **Step 3: words.** `php bin/corpus words develop HEAD` per corpus into `$S/after/words-<corpus>.txt`. Expected: lost of `22.0834.02` from about 4630 towards 0, `26.0321.01` and `26.0331.01` from 397 each, `26.0555.01`, `vd-payerne-pv` from 13773 (bs-docs together 5309 before). Note the numbers before and after.
- [ ] **Step 4: read beside the PDFs.** For each changed document, read the HTML of HEAD beside `pdftotext -layout -f N -l N` of the PDF (`var/.../pdf/<id>.pdf`, bs-docs `../bs-docs/var/corpus/pdf/`): the scan text stands at its page, between the right blocks, paragraphs are not cut at the page breaks of the scan, no layout text of a scan page is left (stamps), no text of an ordinary page moved. Note every fault with page and text.
- [ ] **Step 5:** write the numbers and the findings into the session note of Task 8.

### Task 8: Docs

**Files:** `CLAUDE.md`, `docs/session-notes/2026-12-21-part-8b-2-scan-pages.md` (new), `docs/session-notes/2026-12-20-part-8b-handover.md` (line to paste for plan 3)

- [ ] **Step 1:** Session note: what was built, the measure of the bounds, the corpus numbers, the documents read and what was seen, what stays open.
- [ ] **Step 2:** `CLAUDE.md`: a status paragraph "Part 8b plan 2 (scan pages get the plain text) is done on `feature/scan-pages-plain-text` ..." after the paragraph of plan 1, with `CacheKey::FORMAT_VERSION` 39, profile unchanged, figures, open points; next: plan 3.
- [ ] **Step 3:** Commit `Docs: record scan pages with the plain text` on the feature branch (it belongs to the change), then the coordinator finishes the feature with git flow.
