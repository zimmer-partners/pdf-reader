# Column analysis (part 3 of the table roadmap) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Measure the columns of each page before the lines are built (`ColumnAnalysis`), build the lines with the measured columns (`ColumnReading::Measured`, a switch in the `Profile`), and prove it on the corpus with a hand-checked reference of columns. The standard profile reads exactly as before.

**Architecture:** The layout reader is split into reading the fragments of a page, `ColumnAnalysis` (candidates from the criteria of `ColumnBandSplitter`, then a document-wide classification into `Single`, `TextColumns`, `Table`, `Unclear`; double-page spreads), and building the lines from rows with the measured regions. `ColumnBandSplitter` stays for `ColumnReading::Splitter`. A reference `tests/Corpus/columns.tsv` and `bin/corpus columns` measure the result.

**Tech Stack:** PHP ^8.4, PHPUnit 13, PHP-CS-Fixer (`composer fix:style`), PHPStan level 8 (baseline must not grow), `composer check`, poppler 26.10.

Spec: `docs/superpowers/specs/2026-12-05-column-analysis-design.md`. Branch: `git flow feature start column-analysis`. Commit messages `Prefix: imperative`, each ending with:
```
Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_019wWqDgoNi36bYNB4FvabuQ
```
Test first in every task: write the test, run it and see it fail, then write the code. Fixtures are excerpts of real pages (rule of this repository: real documents, source recorded in `tests/Fixtures/SOURCES.md`).

**Order and who:** Task 1 (reference draft) is done by the main session and confirmed by the user while the subagents work on Tasks 2 to 8. Task 9 needs the confirmed reference.

---

### Task 1: Draft the column reference (main session, no subagent)

Produce `/private/tmp/claude-501/s/535628003110/scratchpad/columns/columns.tsv` (draft) and a review page with the page images, as done for the tables. About 40 pages of the 8 corpus documents. Columns of the TSV: `document id`, `PDF page`, `expected`, `note`. `expected`: `1`, `2`, `3` (columns of running text), `table` (a gutter that is only a table; no text columns), `spread 2+2` (double-page spread, each half with its number of columns, `spread 1+1`), `mixed` is not allowed: a page with a table above and two text columns below is written `2` with a note, because the table region is `Table`/`Single` and the column count is that of the text regions; `Unclear` is never expected. Cover: the CV pages 1 to 4 (page 3 loose layout: `1`), the BVB report (editorial three columns on a spread, tables, ordinary spreads), the synopsis (2), and the table pages of the financial reports (budget p. 103, 17, 24; BL p. 8, 97, 154; Finanzkommission p. 7, 8, 43, 50; Zürich p. 1; expected `table` or `1`). The user confirms next to the PDF page; then it is committed as `tests/Corpus/columns.tsv` (`Test: add the reference of columns`).

---

### Task 2: `ColumnReading` and the profile

**Files:** Create `src/Profile/ColumnReading.php`, modify `src/Profile/Profile.php`, `tests/Unit/Profile/ProfileTest.php`, `tests/Unit/PublicApiTest.php`; create `tests/Unit/Profile/ColumnReadingTest.php` only if the enum needs one (it does not).

- [ ] **Step 1: Tests (failing):** in `ProfileTest`:
  - `Profile::standard()->columnReading === ColumnReading::Splitter` and its version is still `'1'`
  - `Profile::standard(columnReading: ColumnReading::Measured)->version === '1+columns-measured'`
  - with other conventions and `Measured`: version `'1+' . $conventions->fingerprint() . '+columns-measured'`
  - every `with…` method keeps `columnReading` (build a profile with `Measured`, apply `withIdentity`, `withStageReplaced`, `withStageInsertedBefore`, `withStageInsertedAfter`, `withoutStage`, compare)
  - the constructor default is `Splitter`
- [ ] **Step 2:** run, see them fail. **Step 3: code**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Profile;

/**
 * How the layout reader finds text columns: Splitter cuts a row at a gutter that looks like the gutter of running text
 * (the reading of release 1.0.0); Measured measures the columns of each page region first and cuts only where it
 * measured text columns.
 */
enum ColumnReading: string
{
    case Splitter = 'splitter';
    case Measured = 'measured';
}
```

`Profile::__construct(..., public Conventions $conventions = new Conventions(), public ColumnReading $columnReading = ColumnReading::Splitter)`; `withStages` and `withIdentity` pass both; `standard(Conventions $conventions = new Conventions(), ColumnReading $columnReading = ColumnReading::Splitter)` builds the version as `STANDARD_VERSION`, then `+fingerprint` when the conventions differ from the default, then `+columns-measured` when `Measured`.
- [ ] **Step 4:** add `'PdfReader\Profile\ColumnReading'` to `PublicApiTest`; `composer check`. **Commit** `Feat: add ColumnReading to the profile`

---

### Task 3: Split the layout reader (pure refactor, output unchanged)

**Files:** Modify `src/Layout/PopplerXmlLayoutReader.php`, `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`; create `src/Layout/PageFragments.php`, `src/Layout/FragmentRows.php`, `tests/Unit/Layout/FragmentRowsTest.php`.

Goal: the reader can hand out the fragments of each page before lines exist, and the row building and line building are separate, reusable parts.

- [ ] **`PageFragments`** (internal, `final readonly`): `__construct(public float $width, public float $height, public array $fragments)` with `@param list<TextFragment> $fragments`.
- [ ] **`FragmentRows`** (internal, `final`): `FragmentRows::of(array $fragments): array` returns `list<non-empty-list<TextFragment>>`: the rows from top to bottom, each from left to right. It is the code of `assembleLines` up to `$rowsFromLeftToRight` (including `belongToOneRow` and `SAME_ROW_TOLERANCE`), moved unchanged.
- [ ] `PopplerXmlLayoutReader`: new public method `readFragments(string $xml): list<PageFragments>` (the XML handling of `read()` up to the fragments of each page, shared by both methods; `readPage` is split into `readPageFragments(\DOMElement, array &$fontSizes): PageFragments` and the line building). `read()` calls the same code and then `assembleLines(FragmentRows::of(...))` as before: **its output must be identical**.
- [ ] **Tests:** all existing tests of `PopplerXmlLayoutReaderTest` stay unchanged and green. New: `FragmentRowsTest` (two fragments of one visible line with tops 2 px apart become one row, ordered by `left`; two lines are two rows; an empty list gives `[]`); `readFragments` on an existing XML fixture of the reader test returns the same number of pages with width and height and the fragments of the first page in document order.
- [ ] **Proof:** `composer check`, then `php bin/corpus run 1.2.0 HEAD` after committing (library corpus, 8 unchanged) and the bs-docs corpus with `--store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv` (166 unchanged). **Commit** `Refactor: let the layout reader hand out the fragments of a page`

---

### Task 4: Fixtures of real pages

**Files:** Create `tests/Fixtures/layout/columns/*.xml`, update `tests/Fixtures/SOURCES.md`, create `tests/Support/LayoutFixture.php` (a test helper that loads a fixture and returns `PageFragments` via `PopplerXmlLayoutReader::readFragments`).

Cut single pages out of the recorded layouts in `var/corpus/poppler/<id>/layout.xml` (a `<pdf2xml>` root with its `<fontspec>` elements and one `<page>`; write a small throwaway script in the scratchpad, not in the repository). Name them `<document id>-p<page>.xml`; each under 150 KB. Pages (all from the corpus manifest, public): `zp-lebenslauf` p. 2 (two columns), `zp-lebenslauf` p. 3 (loose layout), `gr-26.0720.01-bvb-gb` one page with the editorial in three columns on a spread and one table page, `gr-23.5237.03-synopse` p. 2 (two columns row by row), `bs-budget-2027` p. 103 (a table taken for columns), `bl-afp-2027-2030` p. 154 (the same), `bs-fkom-budget-2027` p. 7 (the same) and one ordinary one-column page of `efd-oecd-qa-2023-04`. Choose the exact pages with the confirmed reference of Task 1 if it exists, else from the probe notes in the spec. Record the source (document id, address of the manifest, PDF page) of each file in `SOURCES.md`.
- [ ] **Commit** `Test: add real pages of the corpus as layout fixtures`

---

### Task 5: `ColumnAnalysis`, candidates and regions

**Files:** Create `src/Layout/Region.php`, `src/Layout/RegionKind.php`, `src/Layout/ColumnAnalysis.php`, `tests/Unit/Layout/ColumnAnalysisTest.php`; modify `src/Layout/ColumnBandSplitter.php` (expose the candidate search).

Types (all internal):

```php
enum RegionKind: string { case Single = 'single'; case TextColumns = 'text-columns'; case Table = 'table'; case Unclear = 'unclear'; }

final readonly class Region
{
    /**
     * @param list<array{left: float, right: float}> $columns left to right; one entry for Single
     * @param 'left'|'right'|null $half the half of a double-page spread
     */
    public function __construct(
        public float $top,
        public float $bottom,
        public array $columns,
        public RegionKind $kind,
        public ?string $half = null,
    ) {}
}
```

`ColumnBandSplitter` gets a public method `bands(array $rows): list<array{firstRow: int, rowCount: int, columnStart: float}>` that returns the bands the loop of `split()` finds (`split()` is rewritten to use it, **output unchanged**; the existing tests prove it).

`ColumnAnalysis::__construct(Conventions $conventions = new Conventions())`; method `analyse(list<PageFragments> $pages): list<list<Region>>` (one list of regions per page). Version 1 of the algorithm, two passes:

1. **Document facts:** `bodyFontSize` = the font size that carries the most characters of the whole document (ties: the smaller). `pageWidth` = the most frequent page width.
2. **Candidates per page:** build the rows (`FragmentRows::of`); `ColumnBandSplitter::bands()` gives bands with one column start. A band with more columns is found by searching again inside its left piece and its right piece (rows cut at `columnStart`), at most three levels; the result is the list of column starts of the band (`columnStarts`), sorted.
3. **Evidence per candidate band:**
   - `bodyShare`: share of the characters of the band's fragments whose `fontSize` is within 0.5 of `bodyFontSize`;
   - `numericShare`: share of the non-left pieces (pieces right of the first column start) of the band's rows that are amounts (`new AmountText($conventions)`) or whole numbers, counted per piece;
   - `edgeSupport`: the number of other pages that have a candidate band with a column start within 6 px of one of this band's column starts.
4. **Kind of a band:** `Table` when `numericShare >= 0.4`; `TextColumns` when `bodyShare >= 0.6` and `numericShare < 0.2` and (`edgeSupport >= 1` or the band has at least 5 rows); otherwise `Unclear`. (These constants are the starting point; Task 9 tunes them against the reference and nothing else.)
5. **Regions of a page:** the bands become regions in the order of their rows with their `top` (top of the first row) and `bottom` (bottom of the last row); the rows between bands become one region of kind `Single` with the columns `[left of the leftmost fragment, right of the rightmost fragment]`. A page without fragments gives `[]`.

- [ ] **Tests (failing first)**, using `LayoutFixture` of Task 4: the one-column page gives one `Single` region; the CV page 2 gives a `TextColumns` region with two columns whose edges lie at the two column starts of the fixture (assert with a tolerance of 3 px, take the numbers from the fixture by looking at it); a table fixture (budget p. 103) gives `Table` regions and no `TextColumns`; a page whose candidate has too little evidence gives `Unclear`; `bands()` of the splitter finds the same bands `split()` cuts (existing tests green). A mutation check: lower `numericShare` to 0 and see the table test fail.
- [ ] `composer check`. **Commit** `Feat: measure the column regions of a page`

---

### Task 6: Double-page spreads

**Files:** Modify `src/Layout/ColumnAnalysis.php`, `src/Layout/Region.php` (already has `half`), `tests/Unit/Layout/ColumnAnalysisTest.php`.

Rule (version 1, corrected after the first run: a landscape A4 page of a portrait document, 1262 x 892 px, is not a spread, while a real spread, BVB 1785 x 1262 px, is exactly twice the width of the portrait pages of its document, 892 px): a page is a candidate for a spread only when its width is within 5 % of twice the most frequent width among the **portrait** pages (width < height) of the document. A document without a portrait page has no spreads (documented limit: a document made only of spreads is not recognised). Then the gutter test decides: in the middle third of the width there is an x where at least 90 % of the rows that have fragments on both sides of it have no fragment across it (a gutter through the whole text height), and the gutter is at least 12 px wide. The split x is the middle of the widest such gutter; when there is none, the page is **not** a spread (no fallback to the middle of the page). Both halves are analysed separately (steps 2 to 5 on the rows cut at x; the document facts stay those of the document); the regions of the left half come first, each with `half: 'left'`, then those of the right half with `half: 'right'`.

- [ ] **Tests (failing first):** the BVB spread fixtures with the portrait pages of the document as context (they only need the recorded size 892 x 1262): a spread page gives regions with `half` set and the editorial page gives three text columns (two in one half, one in the other, as the reference says); an ordinary one-column page and the CV page 2 give `half === null`; the landscape pages of the synopsis (p. 25) and of Basel-Landschaft (p. 405, a table) are no spreads and their rows are not cut; a document without a portrait page, a page twice as wide without a gutter and a gutter on a page of the wrong width give no spread.
- [ ] `composer check`. **Commit** `Feat: find double-page spreads in the column analysis`

---

### Task 7: Lines with measured columns

**Files:** Modify `src/Layout/PopplerXmlLayoutReader.php`, `src/Poppler/PopplerPdfTextExtractor.php`, `src/PdfReader.php`, `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`, `tests/Unit/Poppler/PopplerPdfTextExtractorTest.php`, `tests/Unit/PdfReaderTest.php`.

- [ ] `PopplerXmlLayoutReader::__construct(private readonly ColumnReading $columnReading = ColumnReading::Splitter)`. With `Splitter`, `read()` works as before. With `Measured`, `read()` does: `readFragments`, `ColumnAnalysis::analyse` over all pages, then per page the lines are built as follows: the rows of each region (the rows whose top lies within the region) are cut at the column edges for kind `TextColumns` (the pieces of the first column first, then the next, as `splitBand` does, so lines never glue across a gutter), left to right for the regions of a spread half and the left half's regions before the right half's; rows of `Single`, `Table` and `Unclear` regions stay whole; `lineOfRow` is used for every piece as today.
- [ ] Tests (failing first): `read()` with `Measured` on the CV page 2 fixture (wrapped in a `<pdf2xml>`) gives the lines of the left column before the lines of the right column; on the budget p. 103 fixture the rows stay whole (the same lines as `Splitter` would give for a page without a band cut: assert that no line is cut at the gutter, i.e. the number of lines equals the number of rows); with `Splitter` the output equals the output of release 1.2.0 (the existing tests).
- [ ] `PopplerPdfTextExtractor`: a new trailing constructor parameter `ColumnReading $columnReading = ColumnReading::Splitter` that builds its default layout reader (`$layoutReader` default stays as is; the new parameter is used when no reader is passed: change the default of `$layoutReader` to `null` and build `new PopplerXmlLayoutReader($columnReading)`). `forLimits(PopplerLimits $limits, ColumnReading $columnReading = ColumnReading::Splitter)`.
- [ ] `PdfReader`: when no extractor is passed, build `PopplerPdfTextExtractor::forLimits($settings->popplerLimits, $profile->columnReading)`.
- [ ] Tests: the extractor builds a `Measured` reader (observe with a recorded page where the readings differ); `PdfReader` with `Profile::standard(columnReading: ColumnReading::Measured)` and a fake `PopplerPdfTextExtractor` collaborator: the profile's reading reaches the extractor (use the existing seams of `PdfReaderTest`; if there is none, test `forLimits` and read the reading through a result that differs).
- [ ] `composer check`. **Commit** `Feat: build lines with measured columns when the profile asks for it`

---

### Task 8: Worker, `--columns`, `columns.json`

**Files:** Modify `bin/corpus-structure`, `src/Corpus/CorpusRun.php`, `src/Corpus/CorpusCommand.php`, `README.md`; create `src/Corpus/ColumnJsonFormatter.php`, tests for each.

- [ ] `ColumnJsonFormatter::json(list<list<Region>> $regionsByPage, list<int> $splitterColumnsByPage): string` (internal, `JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR`): `{"pages": [{"page": 1, "splitterColumns": 2, "regions": [{"top": .., "bottom": .., "kind": "text-columns", "half": null, "columns": [[left, right], ...]}]}]}`; page numbers from 1.
- [ ] `splitterColumnsByPage`: the number of columns the old splitter sees on a page, as in the probe `columns.php` of the scratchpad `/private/tmp/claude-501/s/535628003110/scratchpad/probe/columns.php` (apply `ColumnBandSplitter::split` repeatedly to the rows until it splits nothing more, count the pieces of the widest cut); put the logic in a small internal class `SplitterColumnCounter::countFor(array $rows): int` with a test on the CV page 2 fixture (2) and a one-column page (1).
- [ ] `bin/corpus-structure`: a fourth optional argument `splitter|measured` (default `splitter`); the profile is `Profile::standard(columnReading: ...)` and the layout reader gets the same reading. Because the worker runs on the `src/` of old git states too, write `<id>.columns.json` only when `class_exists(PdfReader\Layout\ColumnAnalysis::class)`; the `Profile::standard` call with the named argument must also work on old states: use `class_exists(PdfReader\Profile\ColumnReading::class)` to decide whether to pass it (older states are run with their standard reading).
- [ ] `CorpusRun`/`CorpusCommand run`: option `--columns splitter|measured` (default `splitter`, anything else is a usage error with exit code 2), passed to the worker as the fourth argument and written into the snapshot's `meta.json` and its name (`<ref>-<sha>` plus `-measured` for `measured`); the help text and the README say so. `CorpusRun` removes old `*.columns.json` like it does for `*.tables.json`.
- [ ] Tests first for each: the formatter's JSON, the option parsing and its error, the worker call through the existing fake-runner seams of `CorpusRunTest`. **Commit** `Feat: write the column measure and run the corpus with measured columns`

---

### Task 9: Reference loading, measure, `bin/corpus columns`, tuning

**Files:** Create `src/Corpus/ColumnReferenceSet.php`, `src/Corpus/ColumnMeasure.php`, `src/Corpus/ColumnMeasureReport.php`, tests; modify `src/Corpus/CorpusCommand.php`.

- [ ] **Reference loading:** `ColumnReferenceSet::fromFile(string $tsv)` reads `tests/Corpus/columns.tsv` (tab separated, `#` comments; fields as in Task 1; `expected` parsed into `{kind: 'columns', count: n}`, `{kind: 'table'}` or `{kind: 'spread', halves: [a, b]}`; anything else throws `InvalidArgumentException` with the line number). A test loads the committed file and checks every document id exists in the manifest (like the test for the tables).
- [ ] **Measure:** per reference line from the snapshot's `<id>.columns.json`: *measured*: the text-column count of the page (the maximum number of columns of its `TextColumns` regions, per half for spreads), `table` when the page has `Table` regions and no `TextColumns` region, `1` when it has neither (`Single` and `Unclear` regions only); a reference `1` and a measured `table` count as different; a reference `table` and a measured `1` count as **right** only if the page has no `TextColumns` region (nothing is cut) and the note-free rule is: `table` expects "no text columns", so `1` and `table` both pass. *splitter*: `splitterColumns` of the page compared with the expected column count (`table` expects 1, spreads are compared with the sum). Summary: `pages right: analysis n/N, splitter m/N`.
- [ ] **Command:** `bin/corpus columns [SNAPSHOT] [--columns FILE]` prints per line `document page expected measured splitter` and the summary (exit 0; exit 2 for a missing file or snapshot without `columns.json`).
- [ ] **Tuning:** run `bin/corpus run --columns measured` (commit first), then `bin/corpus columns`. Tune the constants of Task 5 and 6 (evidence thresholds, spread rule) **only against the confirmed reference** until the analysis is right on every page it can be, and write down the figures. The rule: never loosen a constant to fix one page without running the whole reference; every change is a commit with the figures before and after (`Fix: tune the column analysis for ...`).
- [ ] `composer check`. **Commit** `Feat: measure the columns of a snapshot with bin/corpus columns`

---

### Task 10: Proof, docs, review, release

- [ ] **Standard profile unchanged:** `bin/corpus run 1.2.0 HEAD` on bs-docs (166 unchanged) and the library corpus (8 unchanged); `bin/corpus tables` still `3/20 found, 0/20 shapes, exact rows 0/391, 108 missing numbers`.
- [ ] **Proof for `Measured`:** `bin/corpus run 1.2.0 HEAD --columns measured` on both corpora. Report: the changed documents with their diff (`bin/corpus show`), the `text` guardrail (no document loses text lines), `bin/corpus columns` (analysis against splitter), `bin/corpus tables` with the two snapshots (more numbers in table cells? budget p. 103, BL p. 97). Look at the changed documents by eye: a one-page excerpt of the biggest changes in each corpus goes into the report.
- [ ] README: `ColumnReading` in the profile text, the new options and commands, a sentence on the poppler dependence. CLAUDE.md: status (part 3 done; `Measured` is not yet the standard; next part 4) and the figures.
- [ ] Opus review of the whole branch (superpowers:requesting-code-review against `develop`); fix findings in separate commits.
- [ ] Ask the user, then `git flow feature finish column-analysis`, `git flow release start 1.3.0`, `git flow release finish -m "Release 1.3.0" 1.3.0`; ask before the push.
