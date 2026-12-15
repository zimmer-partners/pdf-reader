# Wrapped labels, footnote markers, code column (5c-6) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Test first (superpowers:test-driven-development), one commit per task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** A label that wraps below its row stays in its row (also with a capitalised German noun on the second line), footnote markers in cells of a table are kept, and the indicator codes ("A1", "C12") in front of a label are a column of their own, so that `bl-p154-indikatoren` and the wrapped rows of `bs-p120`, `fkom-p7`, `fkom-p8` and `zh-p3/p9` are read right.

**Architecture:** Three independent changes, each proved on its own. (1) `TableDetector::isContinuationLine()` gets a second kind of evidence for a continuation line: geometry (tighter pitch than the single rows of the candidate, left edge at the label text, no value) instead of only "lower case or hyphen". (2) The footnote marker of a cell survives from the layout reader to the cell (diagnosed first, the cause is not yet known). (3) `AccountNumberColumn` also knows codes of one capital and one or two digits (same rules as the account numbers of 5c-7c). Nothing changes in anchors, header logic or the other builders.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Rules and context: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`, row "5c-6"; model of the plan format: `2026-12-15-numeric-tables-7c.md`.

## What the pages look like (measured 2026-12-15 on the snapshot `HEAD-a9e0128` and with `pdftotext -bbox`)

`bin/corpus tables` now: 21/23 found, 16/23 shapes, exact rows 344/404, 0 missing numbers. Not found: `bl-p154-indikatoren` (0/12), `fkom-p50-stellen-stawa` (0/9, not part of this step).

- **bl-afp p154** (snapshot table 113 and following): rows sit 10.65 pt apart, the wrapped label's second line 9.6 pt below its row ("C1 Beschwerdeentscheide und" / "Rechtsmittelverfahren", "C2 Vorprüfungen und Genehmigungsakte von" / "Reglementen", "C5 ... wesentliche" / "Beanstandungen"). The second line starts at x = 72.3, the text of the label (the code "C1" starts at x = 56.85, so the segment's left edge is the code's). `isContinuationLine()` accepts a line near a first-column left edge only when `continuesTheTextAbove()` (hyphen, or lower case start): "Rechtsmittelverfahren" is a capitalised noun and also not at 56.85, so the table is cut after C1 and the rest becomes paragraphs and two small tables (snapshot tables 113, and 3x9 / 6x9 pieces in `bl-afp-2027-2030.txt` line 1893 to 1896). The code sits in the label cell ("A1 Betreute Mitarbeitende"), the reference has it in a column of its own.
- **bs-budget p120** (`bs-p120-kennzahlen`, 11/19): rows 12.45 pt apart, wrapped second line 8.97 pt below ("Besuche Museum Kleines Klingental und Veranstaltungen" / "Denkmalpflege" at x = 51.02, the left edge of the label). The word "Denkmalpflege" is lost from the table (it is a paragraph after it). The footnote markers are raised small numbers (height 5.07 against 6.67): "design»1", "-2" (the marker stands at the dash, gap 0), "(Index)3". The library cells read "design»1" and "-2" with plain digits; the reference reads `design»{^1}` and `-{^2}`: the marker is not encoded for these rows (cause unknown, Task 2).
- **fkom p7, p8, zh p3, p9:** the misses of these references are mostly other causes (header rows, section rows). They are measured again after Task 1, not tuned for.
- Counter cases that must stay as they are: a **group title** (single bold or short segment at the left edge of the first column between rows, `isGroupTitle()`); a **paragraph after the table** (a capitalised line at the first column's left edge at normal row pitch or more); the **footnotes** below the table (`TableEnd`, smaller type or numbered); explaining lists (`ExplainingListDetector`, not touched).

## Global Constraints

- Branch `feature/wrapped-labels` (`git flow feature start wrapped-labels`). Commit messages `Prefix: imperative`, with the attribution lines of the session. No push.
- New classes (if any) `@internal`, `final`; thresholds are named constants (rule A5), no number in a condition.
- Fixtures of unit tests follow the neighbouring tests (`tests/Unit/Structure/TableDetectorTest.php` builds `FlowItem`s from `LayoutLine`s); the real pages are proved by the corpus, not by new PDFs.
- `composer check` passes at the end. Standard profile version 12 becomes 13, `CacheKey::FORMAT_VERSION` 12 becomes 13 (Task 4).
- A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages, never only by the table measure.

---

### Task 1: a label that wraps below its row

**Files:**
- Modify: `src/Structure/TableDetector.php` (`candidateAt()`, `isContinuationLine()`, new constants)
- Modify: `src/Structure/TableBuilder.php` only if the continuation of a first segment with a code prefix is not placed (see Step 5)
- Test: `tests/Unit/Structure/TableDetectorTest.php`

**Rule** (all conditions must hold; constants named):
- the line is a single segment, not tabular, no value in it (`AmountText`), at most `MAX_CONTINUATION_DISTANCE_IN_LINE_PITCHES` below the line above (exists);
- **new:** its distance to the line above is at most `MAX_SHARE_OF_THE_ROW_PITCH_FOR_A_CONTINUATION = 0.95` of the row pitch of the candidate so far, the smallest top-to-top distance between two tabular rows that follow each other directly (a candidate with fewer than two such rows has no row pitch: the rule does not apply, and the old rules stay);
- **new:** its left edge is at the left edge of the label text of the row above: the first segment's own left edge, or the left edge of its second word when the first word is a code (`^[A-Z]\d{1,2}$` or `^\d{2,4}$`, the text of `runsOf()` gives the runs) within `TableBuilder::ANCHOR_TOLERANCE`;
- the line above is a tabular row (a continuation of a continuation stays possible: the check uses the last tabular row of the candidate, at most `MAX_CONTINUATION_LINES = 2` lines).
Lower-case or hyphen continuations stay accepted as before, with no pitch condition.

- [ ] **Step 1: write the failing tests** (in `TableDetectorTest`, with the helper that builds lines used there; positions in pixels as in the page above, rows 10.65 apart):
  1. five rows `["C1 Beschwerdeentscheide und", "Anzahl", "33", ...]` at x = 56.85 with the second line "Rechtsmittelverfahren" at x = 72.3, 9.6 below the first row, then the next row: one table, the label of that row reads "C1 Beschwerdeentscheide und Rechtsmittelverfahren" and no line is left over;
  2. the same table with the wrapped line as the last line of the candidate (as "Denkmalpflege" of p120, no label x of a code, left edge = label left, pitch 0.72 of the rows): it belongs to the last row;
  3. counter: a capitalised line at the label text's left edge at the **full row pitch** (10.65) after the last row is no continuation (a paragraph after the table, the table ends before it);
  4. counter: a capitalised line at 9.6 pitch that starts at an unrelated left edge (not the label text) is no continuation;
  5. counter: a bold group title between two rows (existing behaviour, `isGroupTitle()`) still opens a group, also at a tighter pitch than the rows;
  6. counter: a candidate with only one tabular row so far applies the old rule only.
- [ ] **Step 2:** `vendor/bin/phpunit --filter TableDetector` fails on tests 1 and 2 only.
- [ ] **Step 3:** implement: `rowPitchOf(array $lines): ?float`, `labelTextLeft(TableLine $row): float` and the extension of `isContinuationLine()` (it gets the lines instead of `$above` where needed; keep the signature small, pass a value object `RowGeometry` if it needs more than four parameters).
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit/Structure` passes. Check the existing tests whose expectations ended a table at a capitalised line: each one must be a real counter case (test 3), do not weaken a rule to make it pass.
- [ ] **Step 5:** `php bin/corpus run develop HEAD` (library corpus) and `php bin/corpus tables`. Expected: `bl-p154` found, `bs-p120` rows 11/19 to at least 13/19 (the two rows with the wrapped label); no reference gets worse. If the continuation line is found but its text stays outside the first cell (`TableBuilder::buildWithPlacedRows()` places a continuation by its left edge, see the loop over `$line->isContinuation`), join it to the label cell there: a continuation whose left edge is the label text's belongs to the first segment's cell; add a unit test in `TableBuilderTest` for it first.
- [ ] **Step 6:** commit `Feat: keep a label that wraps below its row in the table`.

### Task 2: footnote markers in cells

**Files:** to be determined in Step 1 (candidates: `src/Layout/PopplerXmlLayoutReader.php` `isFootnoteMarker()` / `fragmentOfTheMainHeight()`, `TableLine::segmentsOf()` / `cellRunsOf()`, `TableBuilder` where cell text is joined).
- Test: `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php` or `tests/Unit/Structure/TableBuilderTest.php`, whichever level the cause is on.

- [ ] **Step 1: find the cause, change nothing.** Read the layout line of bs-budget p120 with a throw-away script in the scratchpad (`php -d memory_limit=1G`, load `var/corpus/pdf/bs-budget-2027.pdf` page 120 through `PopplerXmlLayoutReader`, print `$line->runs` texts with `FootnoteMarker::hasMarker`-style visible codes: replace `\x{E000}` by `<` and `\x{E001}` by `>`). Three possible findings, each with its fix:
  - (a) the run text has no marker (the fragment was not taken as a marker): print `height` and `centerHeight()` of the digit fragment and of `fragmentOfTheMainHeight()`; fix the condition in `isFootnoteMarker()` (for example the main fragment of a table row is the number run, not the label) and cover it in the reader test with a row built like p120;
  - (b) the marker is in the run text but not in the segment/cell (`cellRunsOf()` or the join in `segmentsOf()` drops it): fix there, cover in `TableLineTest`;
  - (c) the marker is in the cell but the formatter hides it: then the reference is the problem, correct `bs-p120-kennzahlen.csv` from the page and note why.
  The dash case ("-2", gap 0) is part of the check: a marker after a lone dash belongs to the dash cell (it is the footnote of the empty value).
- [ ] **Step 2:** failing test at the level found in Step 1 (real run texts of p120 as data: `design»` + marker 1, `-` + marker 2, `(Index)` + marker 3).
- [ ] **Step 3:** run it, it fails; implement the minimum; it passes.
- [ ] **Step 4:** `vendor/bin/phpunit` passes. Standard readings elsewhere must not change except for tables with such markers: `php bin/corpus run develop HEAD` and `bin/corpus diff` shows only marker differences (a number with a marker where it was plain text before).
- [ ] **Step 5:** commit `Fix: keep the footnote marker of a table cell`.

### Task 3: code column

**Files:**
- Modify: `src/Structure/AccountNumberColumn.php` (second pattern), `src/Render/HtmlRenderer.php:42` (`ACCOUNT_NUMBER_PATTERN` also takes a code, so `labelColumn()` picks the label column after it)
- Modify: `tests/Corpus/tables/bl-p154-indikatoren.csv` only if the page disagrees with it (it was written from the page; check the header: "F 2030" and "B" are two cells there, the library keeps "F 2030 B" where it finds no margin numbers, see Step 5)
- Test: `tests/Unit/Structure/AccountNumberColumnTest.php`, `tests/Unit/Render/HtmlRendererTest.php`

**Rules:** `CODE_PATTERN = '/^([A-Z]\d{1,2}) (\p{Lu}.*)$/us'`. A table with at least `MIN_ROWS_WITH_ACCOUNT_NUMBER` (3) value rows whose first cell matches `ACCOUNT_PATTERN` **or** `CODE_PATTERN` gets the column; mixed tables: every row is split by the pattern it matches. A row that matches neither gets an empty first cell (as before). The header over the code column stays empty. Lower-case labels ("A1 prozent") and codes of three digits stay unmatched.

- [ ] **Step 1: failing tests** (`AccountNumberColumnTest`): (1) three value rows "A1 Betreute Mitarbeitende", "B1 Erledigte Vorstösse", "C12 Fälle" are split, header row gets an empty cell; (2) counter: two value rows only: unchanged (`assertSame`); (3) counter: "H2 Wasserstoff" next to rows without codes (one row of three): unchanged; (4) counter: a label in lower case "A1 prozent" unchanged; (5) bold and indent of the label kept. `HtmlRendererTest`: a table with code column renders the label column (index 1) as row header `<th scope="row">`, the code cell as `<td>`.
- [ ] **Step 2:** run, fail.
- [ ] **Step 3:** implement; `HtmlRenderer::ACCOUNT_NUMBER_PATTERN = '/^(?:\d{2,4}|[A-Z]\d{1,2})$/D'`.
- [ ] **Step 4:** `vendor/bin/phpunit` passes.
- [ ] **Step 5:** `php bin/corpus run develop HEAD`, `php bin/corpus tables`: `bl-p154` should now be found with shape and rows right except the header ("F 2030 B"). If the header row is the only difference, decide on the page: the tab letter "B" is a rotated letter in the margin (5c-5 open point "F 2030 B stays one label"); then correct the reference header to the library's reading only if the page shows the letter as part of the label, else leave it and record the difference in the proof.
- [ ] **Step 6:** commit `Feat: read indicator codes as a column of their own`.

### Task 4: profile and references

**Files:** `src/Profile/Profile.php` (`STANDARD_VERSION = '13'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 13`), tests that pin them, `README.md` if it names the version; references in `tests/Corpus/tables/*.csv` and `tests/Corpus/textcells*.tsv` whose cells changed by Tasks 1 to 3, corrected **from the PDF page** (`pdftotext -layout -f N -l N`), not from the library output.

- [ ] **Step 1:** bump both versions; failing pinned-version tests first.
- [ ] **Step 2:** `php bin/corpus tables`, `columns`, `cells` (both references), `pages`, `frames`. Expected: tables at least 22/23 found, shapes not below 16/23, exact rows not below 344/404 and 0 missing numbers; columns 35/35, cells 9/9 (235/235; bs-docs reference 448/448), pages 53/53, frames 27/40. Every drop is understood before going on.
- [ ] **Step 3:** `composer check` passes. Commit `Feat: bump the standard profile for wrapped labels and codes`.

### Task 5: proof (main session)

- [ ] `php bin/corpus run develop HEAD` on both corpora (bs-docs: `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`). Compare `*.tables.json` of both snapshots cell by cell with a small Python script (`bin/corpus diff` does not see moved cells, header flags or markers). No word may leave a table; a word that was in a paragraph and is in a table now is allowed.
- [ ] Read beside their pages: all changed tables of bs-docs, at least 40 of the library corpus (bl-afp indicator tables, bs-budget kennzahlen, fkom, zh). Look for false continuations in particular: a paragraph line glued to the last row (Task 1), a group title taken as a continuation, tables with a code column that are lists of paragraphs ("A1 Absatz") or part numbers (Task 3), a number marker taken from a real digit (Task 2: "CO2", years, "10" next to a label).
- [ ] Render `bl-afp` p154 and `bs-budget` p120 as HTML (`qlmanage -t -s 1400 -o <dir> <file.html>`, `th` with `text-align:left;font-weight:400`) and check the row headers.
- [ ] Opus review of the three changes with the corpus differences; then `git flow feature finish` as a call of its own, and record step 5c-6 in `CLAUDE.md` and the session note.

## Open points to check, not to build (decide in Task 5 from the pages)

- The 75 explaining lists of bl-afp that stay paragraphs and the zh p10 account number mix are not part of this step.
- `fkom-p50-stellen-stawa` (thirteen value columns, header of two lines) is not found; if Task 1 does not change it, it needs its own diagnosis.
- Whether wrapped labels in the `TextCell` and `ExplainingList` readers need the same geometry: no case measured, do not build.
