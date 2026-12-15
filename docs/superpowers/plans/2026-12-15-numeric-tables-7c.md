# Account number column (5c-7c) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:test-driven-development. One task after the other, a commit per task.

**Goal:** The account numbers in front of a label ("420 Ersatzabgaben", "30 Personalaufwand") are a column of their own in tables of values.

**Architecture:** A new `@internal` class `AccountNumberColumn` works on the finished rows of `TableBuilder` (the last step of `buildWithPlacedRows()`, after the reference column). It splits the first cell of a row only when the table qualifies as a whole; nothing in the anchor or header logic changes. Tables of the other builders (`GroupedAmountListFinder`, `ExplainingListRun`, text cells) are not touched.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Rules: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`, row "5c-7c".

## What the pages look like (measured 2026-12-15 on the snapshot of `develop`)

- bs-budget p318 (`bs-p318-entgelte`): first cell "420 Ersatzabgaben", total row "42 Entgelte"; header row 1 "in Mio. Franken" over the label column, row 2 empty there. The reference wrongly keeps number and label in one cell.
- bl-afp p164 (`bl-p164-erfolgsrechnung`): reference has the columns `Kt.` and `Bezeichnung`; the library reads "Kt. Bezeichnung" as one header cell and "30 Personalaufwand" as one cell. This is the only reference that has the column already (0/16 rows today).
- bl-afp, other pages: header row 1 is empty over the labels ("", "Rechnung", ...) or "in Millionen Franken"; rows "Budgetkredite" and "Total Aufwand" have no number and stay one cell.
- Counter cases: year headers ("2025 Rechnung"), codes ("2022-529"), group rows without values ("1000 Regierungsrat" in a table of values), lists with numbers 1 to 99 (explaining lists, margin numbers: not touched, other builders).

## Global Constraints

- Branch `feature/account-numbers` (`git flow feature start account-numbers`). Commit messages `Prefix: imperative`, with the attribution lines of the session. No push.
- New class is `@internal`, `final`, constants named (rule A5).
- `composer check` passes at the end. Standard profile version 12, `CacheKey::FORMAT_VERSION` 12.

---

### Task 1: `AccountNumberColumn`

**Files:**
- Create: `src/Structure/AccountNumberColumn.php`
- Modify: `src/Structure/TableBuilder.php` (last line of `buildWithPlacedRows()`)
- Test: `tests/Unit/Structure/AccountNumberColumnTest.php`

**Interface:**
- `AccountNumberColumn::apply(array $rows): array` takes `non-empty-list<TableRow>` and returns `non-empty-list<TableRow>`: the same rows, or all rows with one column more at index 0.

**Rules** (constants with names):
- `ACCOUNT_PATTERN = '/^(\d{2,4}) (\p{Lu}.*)$/us'` (number, one space, a capitalised word); a number that is a year (1900 to 2100 for four digits) is no account number (`isYear()`).
- A **value row** is a body row with at least one cell, other than the first, that is not empty. Only value rows count.
- The table qualifies when at least `MIN_ROWS_WITH_ACCOUNT_NUMBER = 3` value rows match the pattern in the first cell. Group rows without values ("1000 Regierungsrat") and rows that do not match ("Total Aufwand") stay whole and get an empty first cell.
- Qualifying table: every body row whose first cell matches (value row or not, but not a year) is split into number and label; label keeps alignment, bold, italic and indent of the cell, the number cell is `CellAlignment::Left`, with the same bold. Rows that do not match get an empty number cell. A group row without values that matches stays whole when it has no value: the label cell holds the whole text and the number cell is empty (decision 2026-12-14).
- Header rows: the new first cell is empty. The one exception: a first header cell of the form `/^(\p{Lu}\p{L}{0,3}\.) (\p{Lu}\p{L}+)$/u` ("Kt. Bezeichnung") is split into its two words over the two columns.
- Tables with a header over fewer cells than the body cannot occur (all rows have equal width); the new column is added to every row.

- [ ] **Step 1: write the failing tests** (rows built with `new TableRow([new TableCell('420 Ersatzabgaben'), new TableCell('7.9', CellAlignment::Right), ...])`; a helper `table(array $rows)` returns the cell texts):
  1. three value rows with numbers: first cell split, number left, label left, values untouched, header gets an empty first cell;
  2. "Kt. Bezeichnung" in a header row is split;
  3. a group row without values ("1000 Regierungsrat") stays whole in the label cell, the number cell is empty;
  4. a row without a number ("Total Aufwand") gets an empty number cell;
  5. counter: two value rows with numbers only: rows returned unchanged (`assertSame`);
  6. counter: year labels ("2025 Rechnung", "2026 Budget", "2027 Budget") are no account numbers: unchanged;
  7. counter: lower-case word ("30 prozent") and a code ("2022-529 Bau") do not match: unchanged;
  8. bold and indent of the label cell are kept on the label cell.
- [ ] **Step 2:** `vendor/bin/phpunit --filter AccountNumberColumn` fails (class not found).
- [ ] **Step 3:** implement the class; in `TableBuilder::buildWithPlacedRows()` return `$this->accountNumbers->apply($this->withReferenceColumn(...))` (the class is stateless: `new AccountNumberColumn()` as a property like `$amountText`).
- [ ] **Step 4:** the filter passes, then `vendor/bin/phpunit tests/Unit/Structure` passes; fix tests of existing tables whose expectations carried a number in the label cell (each one is a real account number table: check it, do not weaken the rule).
- [ ] **Step 5:** commit `Feat: read account numbers as a column of their own`.

### Task 2: profile, references

**Files:**
- Modify: `src/Profile/Profile.php` (`STANDARD_VERSION = '12'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 12`), tests that pin the versions, `README.md` if it names the profile version
- Modify: `tests/Corpus/tables/bs-p318-entgelte.csv` (add the number column, first header cell stays "in Mio. Franken" over the label column, the number cell of both header rows empty), written from the PDF page (`pdftotext -layout -f 318 -l 318`), not from the library
- Check: `tests/Corpus/tables/bl-p164-erfolgsrechnung.csv` stays as it is

- [ ] **Step 1:** failing test: the standard profile reads the lines of Task 1 (positions of p318) with the numbers in their own column.
- [ ] **Step 2:** run it, it fails.
- [ ] **Step 3:** bump both versions, correct `bs-p318-entgelte.csv`.
- [ ] **Step 4:** `php bin/corpus tables`: before 21/23 found, 15/23 shapes, 329/404 rows, 0 missing; `bs-p318` must stay 12/12, `bl-p164` should now be found with shape yes. If the exact rows of other references get worse, find out why before going on.
- [ ] **Step 5:** `composer check` passes; commit `Feat: add the account number column to the standard profile`.

### Task 3: proof (main session)

- [ ] `php bin/corpus run develop HEAD` on both corpora (bs-docs: `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`). Only tables may differ; no word may leave a table (`bin/corpus diff`).
- [ ] Review all tables that got a number column in bs-docs, and a random sample of at least 40 in the library corpus, beside their pages. Look in particular for false columns: tables of dates and amounts ("2024 Bern"), numbered clauses, list of persons with house numbers, zh and fkom (account numbers with a space as thousands separator).
- [ ] Columns, cells, ruled tables, pages, frames unchanged. Render bs-budget p318 and bl-afp p164 as HTML (`qlmanage -t -s 1400`), `th` with `text-align:left;font-weight:400`.
- [ ] Opus review, then `git flow feature finish`, record the step in `CLAUDE.md`.

## Open decisions to check during Task 3

- Header "in Mio. Franken" stays over the label column; if the proof shows the number column needs its own title, that is a follow-up.
- Markdown and HTML renderers: a first column of numbers is a normal column (right now no row headers for it, see 3.0.1); check that the row header rule of `HtmlRenderer` still picks the label column and not the number column.
- 5c-6 (wrapped labels, footnote markers in cells) follows.
