# Schema 2.0, part 6c: table semantics Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A table block carries what the renderers used to guess: leading header rows (round-trip safe), the row header column, the kind of every column, the number value of amount cells, and `colspan` for spanning header labels. HTML writes `colspan` and takes the row header column from the model.

**Architecture:** The table readers stay as they are. A new last step, `TableSemantics` (`@internal`, `PdfReader\Structure`, run by `DocumentStructurer` after the span builder, on plain cell texts), reads each finished table once and returns it with `rowHeaderColumn`, `columnKinds`, `colspan` and `value` set. `CellValueReader` (`@internal`) turns the text of an amount cell into a `CellValue` with the `Conventions`. The renderer logic for row headers (`labelColumn`, `isTableOfAmounts`, `hasRunningTextInColumn`) moves from `HtmlRenderer` into `RowHeaderColumn` (`@internal`), so the HTML stays the same where the model says the same.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, php-cs-fixer (`composer check`); git flow (`feature/table-semantics` from `develop`).

Spec: `docs/superpowers/specs/2026-12-15-schema-2-design.md`. Decisions of this plan (the spec leaves them open or this plan narrows them):

- "Known by the stages" is realised as strict rules over the finished cells that reuse the patterns of the stages (`AmountText`, `LabelCode`, `NumericShare`); no kind is set where a column does not meet its rule for every filled body cell, else `text`. Every rule is checked on both corpora (Task 8).
- Column kinds (`ColumnKind`, public enum: `text`, `amount`, `percent`, `year`, `reference`, `account`): `account` first column whose filled cells all match `LabelCode::WHOLE_PATTERN` (at least one filled, and the next column holds words; the old `labelColumn` rule); `reference` the last column when at least two columns precede it, every filled body cell is a list of 1 to 3 digit numbers ("3", "2, 3") and at least one other column is `amount`; `percent` every filled body cell is an amount that ends in `%`; `year` every filled body cell is a whole number 1900 to 2100 without separator and at least two are filled; `amount` every filled body cell is an amount (`AmountText::isAmount`, also bracketed) and at least one cell has a value (not only dashes); else `text`. At least two filled body cells are needed for any kind but `account`.
- `CellValue` (public): `number` (`int|float`: int where whole), `unit` (`?string`: `%`, a currency word, `Mio. CHF`, ...; null for a plain number). Set only for body cells of columns of kind `amount`, `percent`, `year`. The text stays as printed, a million word is a unit, not a factor. Reading: footnote markers are gone (spans), the currency words and the million word go to the unit, a sign in front (`-`, `−`, `–`) or `+` is read, `.-`/`.–` after the number is ignored, a thousands separator of the conventions is removed when every group after it has three digits and the first group does not start with 0, `,` or `.` followed by digits otherwise is the decimal sign. A cell in brackets is a former value: its value is `null` unless `Conventions::$bracketedAmountsAreNegative` is true (default false; the corpora use brackets for former values). A dash alone, an empty cell or a text that does not read clearly: `null`.
- Row header column: `rowHeaderColumn` is `?int`, null for a table of running text (the old `$hasRowHeaders` false), else the old `labelColumn` (0 or 1).
- `colspan`: in a header row that is not the last header row, a non-empty cell followed by `k >= 1` empty cells gets `colspan` `k + 1` when the next header row has a non-empty cell in every one of those columns. The covered cells stay in the row (empty), so the table stays rectangular and no cell moves; the renderers skip them. Markdown ignores `colspan` (GFM has none).
- Header rows must be leading (a header row after a body row is refused by `fromArray`, but several leading ones are allowed; today `fromArray` wrongly refuses the second one).
- Bold and italic of part of a cell: Task 7 measures first; only if the layout reader keeps it for at least 20 cells of the library corpus is a follow-up plan written, else it stays open and is recorded in CLAUDE.md.
- Proof: HTML and Markdown of both corpora against the state before this branch (`tools/render-corpus.php`) are byte-identical except for `colspan` in HTML; every table with `colspan` is listed and read beside its page. The new fields are checked by `tools/table-semantics.php` and the review of Task 8. `CacheKey::FORMAT_VERSION` 19, schema version stays 2.

---

### Task 1: Model

**Files:** Create `src/Document/ColumnKind.php`, `src/Document/CellValue.php`, `tests/Unit/Document/CellValueTest.php`; modify `src/Document/TableCell.php`, `src/Document/TextBlock.php`, `src/Cache/CacheKey.php`, `tests/Unit/PublicApiTest.php`, `tests/Unit/Document/TextBlockTest.php`.

- [ ] **Step 1:** `git flow feature start table-semantics`.
- [ ] **Step 2: Failing tests.** `CellValueTest`: `new CellValue(1234, null)->toArray()` is `['number' => 1234, 'unit' => null]`, `fromArray` round-trips ints, floats and a unit, refuses a string number and a non-string unit, refuses `NAN`/`INF`. `TextBlockTest`: a table with `rowHeaderColumn` 0 and `columnKinds` `[ColumnKind::Text, ColumnKind::Amount]` writes `rowHeaderColumn` and `columnKinds: ['text','amount']` and round-trips; a table without them writes neither key; `columnKinds` whose count differs from the cells of the first row, or `rowHeaderColumn` outside the columns, is refused by the constructor (`InvalidArgumentException`) and by `fromArray` (null); two leading header rows round-trip, a header row after a body row is refused; a cell with `colspan` 2 and `value` `CellValue(5, '%')` round-trips; `colspan` below 1 throws; `rowHeaderColumn` on a paragraph throws.
- [ ] **Step 3:** `vendor/bin/phpunit tests/Unit/Document`: FAIL.
- [ ] **Step 4: Implement.**
  - `ColumnKind`: string enum with the six cases above.
  - `CellValue`: `final readonly`, `public int|float $number, public ?string $unit = null`; constructor throws on a non-finite float or an empty unit string; `toArray()`; `fromArray(array): ?self`.
  - `TableCell`: new trailing constructor parameters `public int $colspan = 1, public ?CellValue $value = null` (throw when `colspan < 1`); `toArray()` writes `colspan` (only when above 1) and `value` (only when not null); `fromArray` reads them (`colspan` int >= 1, `value` via `CellValue::fromArray`, else null result). Add `withSemantics(int $colspan, ?CellValue $value): self` (copy with the same text, alignment, flags, indent, spans).
  - `TextBlock`: new trailing constructor parameters `public ?int $rowHeaderColumn = null, public array $columnKinds = []` (`list<ColumnKind>`; docblock says: the A6 exception, factories are the interface). Constructor: only a table may have them, `columnKinds` is empty or has one entry per cell of the first row, `rowHeaderColumn` is null or below that count. Add `withTableSemantics(?int $rowHeaderColumn, array $columnKinds, array $rows): self` (copy with the new rows; the other copy sites `onPage`, `asQuote` and the copies in `InlineSpanBuilder` and `PageReferenceLinker` pass the two new fields on). `toArray()` for tables writes `rowHeaderColumn` when not null and `columnKinds` (as strings) when not empty. `tableFromArray`: reads both, refuses a header row after a non-header row (instead of any header after the first row), refuses rows with different cell counts.
  - `CacheKey::FORMAT_VERSION` 19; `PublicApiTest::PUBLIC_TYPES` gets `PdfReader\Document\ColumnKind` and `PdfReader\Document\CellValue`.
- [ ] **Step 5:** `vendor/bin/phpunit tests/Unit`: green (fix tests that count `FORMAT_VERSION`). Commit `Feat: carry row header column, column kinds, colspan and cell values in a table`.

### Task 2: `CellValueReader`

**Files:** Create `src/Structure/CellValueReader.php`, `tests/Unit/Structure/CellValueReaderTest.php`; modify `src/Profile/Conventions.php` (new last parameter `public bool $bracketedAmountsAreNegative = false`, also in `fingerprint()`), `tests/Unit/Profile/ConventionsTest.php`.

- [ ] **Step 1: Failing test** (data provider; text => `[number, unit]` or null), from the corpora:
  `"302’000"` 302000; `"5'811’000"` 5811000; `"1'234.5"` 1234.5; `"1.234"` 1234 (group of three); `"8.1"` 8.1; `"0.500"` 0.5 (a group never starts with 0); `"1,5"` 1.5; `"-45 587"` -45587; `"−15"` -15; `"+3"` 3; `"12,3 %"` 12.3 unit `%`; `"8.1%"` 8.1 `%`; `"CHF 1’200"` 1200 `CHF`; `"0.5 Mio."` 0.5 `Mio.`; `"5 Mio. Fr."` 5 `Mio. Fr.`; `"150’000.-"` 150000; `"(1’418’780)"` null (default), `"(1,5)"` -1.5 with `bracketedAmountsAreNegative: true`; `"–"` null; `""` null; `"2023"` 2023; `"Total"` null; `"70 270.5 400"` null (several amounts). A cell that is not an amount by `AmountText::isAmount` is always null.
- [ ] **Step 2:** FAIL. **Step 3: Implement** `final class CellValueReader` (`@internal`) with `__construct(Conventions $conventions = new Conventions())` and `read(string $text): ?CellValue`. Steps: trim; return null unless `AmountText::isAmount` (build it with the same conventions); detect brackets (`^\((.*)\)$`) and unwrap; find the unit: the currency prefix word, the million word and the currency word, in the order printed, joined by one space (`%` when the text ends in `%`); remove the unit words and `%`; remove a trailing `.-` or `.–`; read the sign; the rest `[\d..]` is the number: if it matches `^\d{1,3}(?:S\d{3})+$` for one separator S of the conventions (not starting with `0`) remove S; else replace `,` by `.`; a result of `(float)` with no fraction is returned as int. Brackets: positive-looking value kept as `null` unless `bracketedAmountsAreNegative`, then negated.
- [ ] **Step 4:** PASS, `composer check:analyse`. Commit `Feat: read the value of an amount cell`.

### Task 3: `ColumnKinds` and `RowHeaderColumn`

**Files:** Create `src/Structure/ColumnKinds.php`, `src/Structure/RowHeaderColumn.php`, `tests/Unit/Structure/ColumnKindsTest.php`, `tests/Unit/Structure/RowHeaderColumnTest.php`; modify `src/Render/HtmlRenderer.php` in Task 5, not here.

- [ ] **Step 1: Failing tests.** `RowHeaderColumnTest` ports the cases of the existing `HtmlRendererTest` row header tests (a table of amounts: 0; account numbers in column 0 and words in column 1: 1; a synopsis with a cell over 130 characters or one that starts with a bullet: null; a table of two text columns: 0; header rows are ignored). `ColumnKindsTest` builds rows and checks each rule of the decisions above: a column of amounts with a total row "–" is `amount`; `12,3 %` cells give `percent`; `2024`, `2025` give `year` and a column with "2024" and "1 234" does not; `3`, `2, 3` in the last column beside an amount column give `reference`, the same column without an amount column stays `text`; "30", "31" over words give `account`; a column with one filled cell is `text`; a header row never counts.
- [ ] **Step 2:** FAIL. **Step 3: Implement.**
  - `RowHeaderColumn::of(list<TableRow> $rows): ?int` is the moved logic of `HtmlRenderer::labelColumn`, `isTableOfAmounts`, `isCellOfAmounts`, `hasRunningTextInColumn`, `isRunningText` (with their constants), copy exact, `HtmlRenderer` keeps nothing of it after Task 5. Returns null when `!(isTableOfAmounts || !hasRunningTextInColumn)`, else the label column.
  - `ColumnKinds::of(list<TableRow> $rows, Conventions $conventions): list<ColumnKind>` implements the rules; `RowHeaderColumn` and `ColumnKinds` share nothing but `LabelCode`, `AmountText` and `NumericShare`.
- [ ] **Step 4:** PASS. Commit `Feat: decide the row header column and the kinds of the columns`.

### Task 4: `TableSemantics` and the pipeline

**Files:** Create `src/Structure/TableSemantics.php`, `tests/Unit/Structure/TableSemanticsTest.php`; modify `src/Structure/DocumentStructurer.php`, `tests/Unit/Structure/DocumentStructurerTest.php`.

- [ ] **Step 1: Failing tests.** `TableSemanticsTest`: (a) a table with header row `["", "2024", "2025"]` and rows `["Ertrag", "1'200", "1'300"]`, `["Total", "–", "5"]` gets `rowHeaderColumn` 0, kinds `text, amount, amount`, values 1200 and 1300 and 5 on the body cells, none on the dash and none on the header cells; (b) header rows `["Rechnung", "", "Budget", ""]` and `["2024", "2025", "2024", "2025"]` give the first two cells `colspan` 2 for "Rechnung" and "Budget"? (no: "Rechnung" at column 0 with column 1 empty gets `colspan` 2, "Budget" at column 2 gets `colspan` 2; the covered cells stay empty); (c) a spanning label whose next header row is empty over the covered column gets no `colspan`; (d) a table of two text columns gets `rowHeaderColumn` 0 and `[text, text]` and no values; (e) a paragraph block is returned as it is; (f) a table whose cells hold spans keeps them; (g) running twice gives the same table.
- [ ] **Step 2:** FAIL. **Step 3: Implement** `final readonly class TableSemantics` (`@internal`): `__construct(Conventions $conventions = new Conventions())`, `document(Document): Document` (maps the blocks; only tables change), `block(TextBlock): TextBlock`: rows with `colspan` (rule above) and `value` (body cells of columns of kind `amount`/`percent`/`year` via `CellValueReader`), then `withTableSemantics(RowHeaderColumn::of($rows), ColumnKinds::of($rows, $c), $rows)`. In `DocumentStructurer::structure()` run it last: `$this->tableSemantics->document($this->pageReferences->document($this->spanBuilder->document(...)))`; the constructor takes an optional `?TableSemantics`, `forProfile` passes `new TableSemantics($profile->conventions)`.
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit` green. Commit `Feat: add the table semantics as the last step of the structuring`.

### Task 5: Renderers read the model

**Files:** Modify `src/Render/HtmlRenderer.php`, `src/Render/MarkdownRenderer.php` (only if it uses cells' `value`/`colspan`: it does not; check), `tests/Unit/Render/HtmlRendererTest.php`, `tests/Unit/Render/JsonRendererTest.php`.

- [ ] **Step 1: Failing tests** in `HtmlRendererTest`: a table block with `rowHeaderColumn` 1 writes `<th scope="row">` in the second column and `<td>` in the first; with `rowHeaderColumn` null no `<th scope="row">` at all; a header cell with `colspan` 2 writes `<th scope="colgroup" colspan="2">` and the covered empty cell next to it is not written; a header row with a covered cell keeps the other header cells `scope="col"`. `JsonRendererTest`: the json of a table holds `rowHeaderColumn`, `columnKinds`, a cell `value` and `colspan`.
- [ ] **Step 2:** FAIL. **Step 3: Implement.** In `renderTable` replace `labelColumn`/`isTableOfAmounts`/`hasRunningTextInColumn` by `$block->rowHeaderColumn`; delete the moved methods and constants from `HtmlRenderer`; skip a cell covered by the `colspan` of the cell before it (a counter per row); a header cell with `colspan > 1` is `<th scope="colgroup" colspan="N">`. Existing HTML tests that built a table with `TextBlock::table($rows)` and expect row headers: build them with `(new TableSemantics())->block(...)` instead.
- [ ] **Step 4:** `composer check` green. Commit `Feat: write the row header column and colspan from the model`.

### Task 6: Proof tool

**Files:** Create `tools/table-semantics.php`.

- [ ] Same structure and arguments as `tools/render-corpus.php` (`<source root> <corpus directory> <output directory>`; read it first and copy its reading). For every document it writes `<id>.tables.txt`: per table block `T <pdfPage> rowHeader=<n|-> kinds=<k,k,..>` and per row `H|B` plus cells as `text` (`{value}` and `[colspan]` where present). Run it for the branch and read the output of both corpora in Task 8. Commit `Chore: add a dump of the table semantics for the corpus review`.

### Task 7: Measure bold and italic inside cells (gate)

**Files:** none kept; a temporary counter in `src/Structure/TableLine.php` (merge of runs, around line 100) printed with `error_log`, removed again.

- [ ] Count cells (library corpus, `tools/table-semantics.php` run) where merged runs differ in `bold` or `italic`. Write the count and three examples in the end of this plan under "Measured 1". Gate: 20 or more cells in the library corpus: write a follow-up plan (runs would have to carry offsets through `LayoutRun`, `TableLine` and `TableBuilder`); fewer: stop, record "bold in cells stays whole-cell" as open in CLAUDE.md. Revert the counter. No commit of the counter.

### Task 8: Proof on both corpora, review, merge

- [ ] **Step 1:** Render both corpora with `tools/render-corpus.php` for the old state (`git archive develop src` of the commit before this branch into a scratch directory) and the new one; `diff -rq`: expected differences only HTML tables with `colspan`; list them, read each beside its PDF page (`pdftoppm`); Markdown must be identical.
- [ ] **Step 2:** `tools/table-semantics.php` on both corpora: list for every column kind the number of columns and read 40 random `account`, `reference`, `year`, `percent` columns and 40 `amount` columns with values beside their pages; every false positive is a bug: tighten the rule and repeat. Check `value` of at least 100 cells against the text (script: re-print `number` with the text and eyeball the odd ones: brackets, `Mio.`, decimal commas).
- [ ] **Step 3:** One Opus review of the whole branch (`superpowers:requesting-code-review`), fix findings.
- [ ] **Step 4:** `composer check` green; CLAUDE.md status (part 6c done, figures, open points), session note `docs/session-notes/2026-12-15-schema-2.md` ("Next: session 7, plan and execute 6d"); commit `Docs:`.
- [ ] **Step 5:** `git flow feature finish table-semantics` as a call of its own.

---

## Measured 1

Library corpus, 2026-12-15: the merge of runs in `TableLine` joins runs that differ in bold or italic in 367 distinct cases (about 220 with words on both sides, the rest a bullet glyph that is not bold: `– Das neue | **IntranetBL**`, `§ 4 Abs. 1 (geändert), | **Abs. 3 (neu)**`). The gate (20 cells) is met: bold and italic of part of a cell need runs with offsets through `LayoutRun`, `TableLine` and `TableBuilder`. That is a follow-up plan (6c-2), not part of this branch; the cell flags stay whole-cell (`bold && bold`).
