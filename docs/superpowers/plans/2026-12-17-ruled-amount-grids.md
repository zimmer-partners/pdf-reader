# Ruled Amount Grids (stage 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A complete drawn grid of at least 12 columns gives the cells of a table of amounts (spec `docs/superpowers/specs/2026-12-17-ruled-amount-grids-design.md`).

**Architecture:** The layout reader draws the pages with many amounts, `AmountGridFinder` turns a complete grid into a region of the new kind `RegionKind::AmountGrid`, and the new stage `AmountGridTableDetector` (before `TextCellTableDetector`) builds the table from the lines of that region. All new classes are `@internal`.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, poppler (`pdftohtml`, `pdftocairo`). `composer check` must be green after every task.

**Rules for every task:** test first; `docs/coding-guidelines.md` (rules A1 to C4); test fixtures come from real public PDFs and name their source; commit messages `Prefix: imperative` plus the two attribution lines of the session; never push. Branch: `feature/ruled-amount-grids` (`git flow feature start ruled-amount-grids`).

**Fixture page:** `var/corpus/pdf/bl-afp-2027-2030.pdf`, PDF page 406 (13 columns; public, Kanton Basel-Landschaft, Aufgaben- und Finanzplan 2027-2030). `tools/` or the existing fixtures under `tests/fixtures` show how page fragments and drawings are stored for tests; keep every fixture small.

---

### Task 1: Draw the pages with many amounts, budget 45 s

**Files:**
- Create: `src/Layout/AmountPages.php`, `tests/Unit/Layout/AmountPagesTest.php`
- Modify: `src/Layout/PopplerXmlLayoutReader.php` (`findPagesThatNeedRules`), `src/Poppler/PopplerPdfTextExtractor.php` (`RULED_LINES_BUDGET_SECONDS` 30 -> 45; keep the docblock true, it no longer equals the graphics budget), `README.md` where the 30 s of the drawn rules are named

- [ ] Write failing tests for `AmountPages::isOn(PageFragments $page): bool`: true with 10 value tokens, false with 9; a fragment `"0.194 0.168"` counts twice; `"-6.301"`, `"15'873.139"`, `"45%"` count; words and `"2016-166"` do not. A value token is a whitespace separated token that contains a digit and for which `AmountText::isNumberWithoutLetters` is true and that is not a number range (`\d{4}-\d+`).
- [ ] Run `vendor/bin/phpunit tests/Unit/Layout/AmountPagesTest.php`: fails.
- [ ] Implement (constant `MIN_AMOUNTS_OF_A_PAGE = 10`), add `|| (!$isSpread && AmountPages::isOn(...))` to `findPagesThatNeedRules`, adjust the docblock of `read()`, raise the budget.
- [ ] Add a test in the layout reader tests that `$readRules` is asked for a page of amounts without column candidates.
- [ ] `composer check`, commit `Feat: draw the pages with many amounts`.

### Task 2: Find a complete grid

**Files:**
- Create: `src/Layout/AmountGrid.php`, `src/Layout/AmountGridFinder.php`, `tests/Unit/Layout/AmountGridFinderTest.php`
- Modify: `src/Layout/RegionKind.php` (case `AmountGrid = 'amount-grid'`), `src/Layout/Region.php` (last parameter `public ?AmountGrid $amountGrid = null`)

Interfaces:

```php
/** The drawn grid of a table of amounts. */
final readonly class AmountGrid
{
    /**
     * @param non-empty-list<array{left: float, right: float}> $columns  from left to right, empty columns included
     * @param list<array{height: float, firstColumn: int}>     $rowRules from top to bottom: the rule runs from the left of
     *                                                                   column firstColumn to the right edge of the grid
     * @param list<list<array{float, float}>>                  $borders  the drawn stretches (top, bottom) of the border right
     *                                                                   of column i, for i from 0 to the last but one
     */
    public function __construct(public array $columns, public array $rowRules, public array $borders) {}

    public function isBorderDrawn(int $column, float $height): bool;
}

final class AmountGridFinder
{
    private const MIN_COLUMNS = 12; // stage 1 only, see the spec

    /** @return Region|null the region of kind AmountGrid, isRuledGrid true, rowBoundaries = the heights of the full rules */
    public function find(PageFragments $page, PageRules $rules): ?Region;
}
```

Rules of the finder (use `MergedRules::of($rules->lines)`):
1. The grid's vertical rules are those of the tallest group: they share top and bottom (within 4 px) or lie inside them. Column edges are these rules plus the leftmost and rightmost text of the rows inside their height where no rule frames the table (on the fixture page: 12 rules, 13 columns).
2. Fewer than 12 columns: null. An empty column narrower than 20 px (double line) is no column.
3. A horizontal rule is a row rule when it reaches the right edge and covers at least 0.8 of every column from `firstColumn` to the last, and `firstColumn` is at most half of the column count. At least 2 row rules.
4. The grid holds the fragment rows between its top and bottom; the header row above the first rule belongs to it.
5. Cut the fragments with `GridCellFragments::cut()` (pass the candidate region). Null when a fragment still runs across a drawn vertical rule (reuse the tolerance of `RuledGridRefiner::holdsTextAcrossRules`, trailing space included), or when the text of one cell on one line is two or more value tokens and nothing else.
6. Null for a double page spread (handled by the caller) and when a graphic lies inside the grid (the rule of `RuledGridRefiner::holdsAGraphic`; move it to a shared place instead of copying it).

- [ ] Failing tests: the fixture page gives 13 columns, the expected first and last column edges, a full rule between every pair of data rows; a synthetic variant with 11 columns gives null; a variant with `"0.194 0.168"` inside one cell without a rule gives null; a variant where a rule starts at column 4 has `firstColumn` 4; `isBorderDrawn` is false where a title spans two columns.
- [ ] Implement, `composer check`, commit `Feat: find the complete grid of a table of amounts`.

### Task 3: Put the grid into the regions and lines

**Files:**
- Modify: `src/Layout/PopplerXmlLayoutReader.php` (`refineByRules`, `findTextCellEdgesAt`, `lineOfRow`), `src/Layout/RuledGridRefiner.php` (make the cutting of regions by rows reusable)
- Create if needed: `src/Layout/RegionsAroundGrids.php` (the moved `cutOutGrids`)
- Test: `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`

- [ ] Failing tests with rules passed in: (a) `PdfLayout::$columnRegions` of the fixture page holds exactly one region of kind `AmountGrid`, and no other region shares a row with it; (b) the texts of two neighbouring cells that touch are two runs; (c) a raised footnote number at the left edge of a cell is a marker of that cell's run or a run of its own exactly as in a ruled grid of text today; (d) the line "LRV LRB Auftrag" has the three runs "LRV", "LRB", "Auftrag".
- [ ] Implement: after `RuledGridRefiner`, the amount grid replaces every region that shares a row with it (also a text grid). In `lineOfRow`, a fragment whose middle lies in another column of the grid starts a new run. `findTextCellEdgesAt` also serves `AmountGrid`. `GridCellFragments` cuts for it (it filters on `isRuledGrid`). `markContinuationOfGrid` and `findLastGrid` must not treat an amount grid as a text grid.
- [ ] `composer check`, commit `Feat: read the rows of a grid of amounts as one region`.

### Task 4: Build the table

**Files:**
- Create: `src/Structure/AmountGridRows.php`, `src/Structure/AmountGridTableDetector.php`, `tests/Unit/Structure/AmountGridTableDetectorTest.php`
- Modify: `src/Profile/Profile.php` (stage before `TextCellTableDetector`, `STANDARD_VERSION` '21'), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 26), `src/Structure/HeadingDetector.php` (leaves the lines of these tables alone, as it does for text cells), `src/Structure/TableSemantics.php` (a header cell keeps a colspan greater than 1)

`AmountGridRows::find(StructureDraft $draft): list<array{first: int, last: int, lines: non-empty-list<LayoutLine>, cells: non-empty-list<non-empty-list<TableCell>>, headerRows: int}>`, the same shape the text cell finder has, so both detectors and the heading detector read it the same way. `AmountGridTableDetector implements StructureStage` replaces the lines by `TextBlock::table()` with `FlowBounds::around()`.

Rules:
- A row is what lies between two row rules; the lines above the first rule are one row. Every run goes to the column that holds its middle. The lines of a cell are joined with `LineJoiner`, with footnote markers, bold, italic and their spans as in `TextCellRows` (move the cell building to a shared class instead of copying it).
- A partial rule splits only the columns from `firstColumn` on; all text of the columns left of it, up to the next full rule, stands in the first sub-row.
- A column whose cells below the header are only values and missing value marks is right aligned, header cells included.
- Header rows: the leading rows in which every filled cell is bold and no cell is a value by `TableHeader::isValue` (years such as "R 2025" are labels). A header cell whose right border is not drawn at the row's height takes the next cell into its `colspan`; the covered cells stay, empty.
- Rows without any text are left out. A grid with fewer than 2 rows is no table and its lines stay.
- Lines of the region that lie between other blocks of the flow (not consecutive): no table, as in `TextCellRegionFinder::findPositionsInRegion`.

- [ ] Failing tests with a hand built draft (lines with runs, a region with an `AmountGrid`): 13 columns with empty year columns kept; wrapped label in one cell; partial rule; header with colspan 2; non bold first row is no header; `HeadingDetector` leaves a bold row alone; `TableSemantics` keeps the colspan.
- [ ] Implement, `composer check`, commit `Feat: read a complete grid of amounts as a table`.

### Task 5: Prove it on the corpora

- [ ] `bin/corpus run develop HEAD` for the library corpus and the same with `--store ../bs-docs/var/corpus` as the CLAUDE.md records describe; `bin/corpus diff`, `tables`, `columns`, `cells`, `pages`, `frames`. Figures of `develop` to keep: 30/30 references found, shapes 22/30, exact rows 451/486, 0 missing numbers, columns 35/35, cells 235/235, ruled tables 448/448, pages 53/53, frames 27/40.
- [ ] Script check in the scratchpad: no word of the old snapshot text is missing in the new one, per document.
- [ ] Render old and new HTML with `tools/render-corpus.php` (`-d memory_limit=2G`), compare changed tables beside their pages (PDF pages 402 to 438 at least) and look at two of them in a browser.
- [ ] Add three reference tables under `tests/Corpus/tables` (appendix p406, holdings p403, investment programme p421), rows typed from the page images, not from the output.
- [ ] Report how many seconds the drawn rules of bl-afp take now.
- [ ] Commit `Test: add ruled grids of amounts to the reference tables`.

### Task 6: Review and finish

- [ ] Opus review of the branch and of the changed tables; fix findings.
- [ ] `README.md` (the reading of ruled tables now covers wide tables of amounts), result section in this plan, short paragraph in `CLAUDE.md`, handover note `docs/session-notes/2026-12-17-part-7-step-4c.md`.
- [ ] `git flow feature finish ruled-amount-grids`, no push.
