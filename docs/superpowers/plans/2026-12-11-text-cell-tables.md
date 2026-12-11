# Text cell tables (part 5b-1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A synopsis (two or three columns of text whose paragraphs start on the same rows) is read as a table with the paragraphs at the same height as the cells of one row.

**Architecture:** `ColumnAnalysis` already tells text that flows from text that is a table of cells (`RowStartAlignment`); today both "table" cases are `RegionKind::Table`. This part gives text cells their own kind (`RegionKind::TextCells`), carries the regions of a page from the layout reader to the structure stages (`PdfLayout::$columnRegions`, `StructureDraft::$columnRegions`, `@internal`), and adds the stage `TextCellTableDetector` (`@internal`, before `TableDetector`) which cuts the lines of such a region into rows and cells. The reading is active only with `ColumnReading::Measured` (regions exist only there); the standard reading is unchanged until part 5b-4.

**Tech Stack:** PHP ^8.4, PHPUnit, PHPStan level 8 (baseline 26 entries, must not grow), PHP-CS-Fixer, poppler 26.10; spec `docs/superpowers/specs/2026-12-11-text-cell-tables-design.md`.

**Rules for every task (CLAUDE.md):** test first; human-readable explicit names (guidelines A1/A2); no real document that is not public goes into fixtures (sources in `tests/fixtures/SOURCES.md`, no file over about 1 MB); commit messages `Prefix: imperative` with the two attribution lines; `composer check` green before each commit; only `git flow` and `git commit`, never a push.

**What the data looks like** (`gr-23.5237.03-synopse` p. 25, `ColumnReading::Measured`, zoom 1.5, pixels): a table region keeps its rows whole, so one `LayoutLine` carries the runs of all columns at the same height (`[113-118]3 | [118-643]Wird der … | [643-1152]Wird der …`). Lines of a cell are 17.5 px apart, a gap between two paragraphs (rows) is about 37 px. A column may be empty in a row (p. 25 "4bis" has text only on the right). The header line ("Geltendes Recht", "Version Ratschlag = Antrag der WAK") is the first line of the page, bold.

---

### Task 1: Branch and reference

**Files:**
- Create: `tests/Corpus/textcells.tsv`
- Create: `src/Corpus/TextCellReference.php`, `src/Corpus/TextCellScore.php` (names to adapt to the `Frame*` classes of 5a, which are the model)
- Modify: `src/Corpus/CorpusCommand.php` (command `cells`)

- [ ] **Step 1:** `git flow feature start text-cell-tables`.
- [ ] **Step 2: Reference.** Look at the rendered pages (`pdftocairo` or `bin/corpus show`) of the synopsis pages in the library corpus (`gr-23.5237.03-synopse` p. 25 and 36 are in `tests/Corpus/columns.tsv`; take at least six pages, two and three columns, a page with an empty cell, a page with a paragraph break inside one cell, a page where the table starts below text, and counter-cases: a page of flowing text columns (`zp-lebenslauf`, `gr-26.0720.01-bvb-gb` p. 4) that must stay text and an amount table that must stay an amount table). One line per page: `document id`, `PDF page`, `rows`, `columns`, `note`, and for each row the first words of each cell (empty cell as `-`). Say in the note that the reference was written by looking at the render.
- [ ] **Step 3: Failing test** for the scorer class on a small hand-made snapshot text (how the snapshot `.txt` prints tables: read `var/corpus/snapshots/HEAD-223d3b1/*.txt`, search `[TABLE]`).
- [ ] **Step 4:** implement scorer and `bin/corpus cells [A] [--cells FILE]` exactly like `frames` of 5a (same options, same report layout). Baseline on 2.1.0: record the figures (expected: 0 pages right).
- [ ] **Step 5:** `composer check`, commit `Test: add the reference of text cell tables and the cells command`.

### Task 2: `RegionKind::TextCells`

**Files:**
- Modify: `src/Layout/RegionKind.php`, `src/Layout/ColumnAnalysis.php`, `src/Layout/MeasuredRows.php`, `src/Corpus` column scorer (where `table` of `columns.tsv` is compared), `bin/corpus columns` output
- Test: `tests/Unit/Layout/ColumnAnalysisTest.php` (and the existing real-page tests)

- [ ] **Step 1: Failing test.** The synopsis page of the existing fixture (find it with `grep -rn synopse tests/Unit/Layout`) gives a region of kind `TextCells`, not `Table`; an amount table (budget page in the fixtures) still gives `Table`; flowing columns still give `TextColumns`.
- [ ] **Step 2:** in `ColumnAnalysis`, the decision `MIN_ROW_ALIGNMENT_OF_TABLE` (row alignment ≥ 0.8) returns `RegionKind::TextCells`; numeric share keeps `Table`. `MeasuredRows` treats `TextCells` like `Table` (rows whole). The corpus column scorer and the docblock of `RegionKind` count `TextCells` as `table`.
- [ ] **Step 3:** `bin/corpus columns --columns measured` must give the same 35/35 as before; the snapshot text of all documents is unchanged (`cmp`), library corpus and bs-docs.
- [ ] **Step 4:** `composer check`, commit `Feat: tell a table of text cells from an amount table in the column analysis`.

### Task 3: carry the regions to the stages

**Files:**
- Modify: `src/Layout/PdfLayout.php` (`$columnRegions`: `list<list<Region>>`, `@internal`, empty list without `Measured`), `src/Layout/PopplerXmlLayoutReader.php`, `src/Structure/StructureDraft.php` (`$columnRegions`, kept by every `with…`), `tests/Support/LayoutBuilder` (`withColumnRegions`)
- Test: `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`, `tests/Unit/Structure/StructureDraftTest.php`

- [ ] **Step 1: Failing tests:** a layout read with `Measured` carries the regions of its pages (one list per page, same order as the pages; a page of a spread has the regions of both halves); read with the splitter the list is empty; `StructureDraft::fromLayout` and every `with…` keep them.
- [ ] **Step 2:** implement; mark the new members `@internal` like `$textFrames` (docblock names it).
- [ ] **Step 3:** `PublicApiTest` unchanged; `composer check`; commit `Feat: carry the measured column regions to the structure stages`.

### Task 4: cut a region into rows and cells

**Files:**
- Create: `src/Structure/TextCellRows.php` (`@internal`; pure: lines of a region and its columns in, rows of cells out), `src/Structure/TextCell.php` if a value object helps
- Test: `tests/Unit/Structure/TextCellRowsTest.php`, fixtures `tests/fixtures/layout/text-cells/` (extracts of the public synopsis pages as the 5a fixtures were made with `LayoutFixture`; sources in `tests/fixtures/SOURCES.md`)

Rules to implement (each its own test, written first):

1. A run belongs to the column its left edge lies in (the region's `columns`, tolerance as `ColumnCandidate`); a run that starts left of the first column or that spans the gutter makes the region refuse (return null: the region stays as read today).
2. **Row boundary:** between two consecutive lines of the region whose vertical gap is more than 1.5 times the usual line pitch of the region (`RowStartAlignment::PARAGRAPH_GAP_FACTOR`: share the constant, do not copy it). With whole lines this is a gap in all columns at once.
3. **Cell:** the lines of one column inside one row, joined with the existing `LineJoiner` (hyphenated words, as every paragraph). A column without lines in a row gives an empty cell.
4. **Paragraphs inside a cell:** inside a row, a gap larger than 1.5 times the line pitch between two lines of the same column (the other column continues at normal pitch) separates paragraphs of that cell with `"\n"`.
5. **Refuse (null):** fewer than two rows; a row with all cells empty; a region where fewer than 0.8 of the rows have text in at least two columns after all (a flowing text that `ColumnAnalysis` took by mistake must not become a table).
6. Tests on real pages: p. 25 of the synopsis (row "4bis" with an empty left cell, two columns in the first rows), p. 36 (three columns), and a page with a paragraph break in one cell found in step 2 of Task 1.

- [ ] **Steps:** failing test for rule 1, implement, then rule by rule the same; `composer check`; commit `Feat: cut a region of text cells into rows and cells`.

### Task 5: the stage and the header row

**Files:**
- Create: `src/Structure/TextCellTableDetector.php` (`@internal`)
- Modify: `src/Profile/Profile.php` (chain: right before `TableDetector`; `STANDARD_VERSION` '4'), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 4), `tests/Unit/Profile/*`, `tests/Unit/Cache/*`
- Test: `tests/Unit/Structure/TextCellTableDetectorTest.php`

- [ ] **Step 1: Failing tests:** (a) a draft with a `TextCells` region builds one table block per region (one per page, never over a page break) with `FlowBounds` of its lines; the items outside the region keep their order; (b) the header row: the first row of the first region of a page becomes the header row when every cell is short (at most 80 characters, one line) and without a sentence end, else the table has no header row; (c) a region of another kind, a draft without regions (splitter reading) or a refused region (Task 4 rule 5) leaves the items untouched; (d) the page footnotes and page numbers are gone before the stage (profile order test).
- [ ] **Step 2:** implement, using the `TableRow` / `TableCell` model of `TableBuilder` (left alignment, `bold` of the runs of the cell only when all runs of the cell are bold).
- [ ] **Step 3:** insert in the profile, bump the versions (output of the standard reading does not change, but the chain does; a cache entry made with another chain must not be reused), fix the tests that pin the versions.
- [ ] **Step 4:** `composer check`, commit `Feat: read the paragraphs of a synopsis as the cells of a table`.

### Task 6: proof

- [ ] **Step 1:** `bin/corpus run --columns measured` against `2.1.0` and the new state, library corpus and bs-docs (`--store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv`); the standard reading must give 0 changed documents of 8 and 0 of 166 (`cmp` of the snapshots).
- [ ] **Step 2:** `bin/corpus cells --columns measured`: rows, columns and cell anchors against the reference; `bin/corpus tables --columns measured`: not worse than 12/20 found, 4/20 shapes, 62/391 exact rows, 39 missing numbers; `bin/corpus columns --columns measured`: still 35/35.
- [ ] **Step 3:** Opus reads every difference of the `Measured` run (library and bs-docs) against 2.1.0 and rates each better / equal / worse with the rule "Comparison with the old splitter" of CLAUDE.md; a fix per class of mistake, a regression test per fix (real page); repeat until no page is worse.
- [ ] **Step 4:** record the figures in the spec, README (section on text-cell tables: now read as tables with `ColumnReading::Measured`; weaknesses found) and CLAUDE.md status; commit `Docs:` on the branch.

### Task 7: final review and finish

- [ ] Opus reviews the whole branch (`git diff develop...HEAD`): correctness, guideline A1/A2 names, long methods, tests that pin a thing, docs that say something untrue; fix all findings.
- [ ] `composer check`, integration suite (`composer test:integration` or as in CLAUDE.md), PHPStan baseline still 26.
- [ ] Report to the user; merge with `git flow feature finish text-cell-tables`; ask before every push and before a release.
