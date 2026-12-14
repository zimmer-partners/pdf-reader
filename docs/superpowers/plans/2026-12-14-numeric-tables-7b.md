# Explaining lists (5c-7b) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:test-driven-development. One task after the other, a commit per task.

**Goal:** The lists that explain the margin numbers of a table ("Wichtigste Abweichungen") are a table of their own: number, amount when there is one, text.

**Architecture:** A new stage `ExplainingListDetector` runs after `TableDetector` and before `VectorFigureStage`, so it sees the finished tables and the lines no table took. It reads the margin numbers of the table before a numbered run of lines and turns the run into a table block only when all its numbers are among them. No other stage changes.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Rules: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`, section "5c-7b".

## What the pages look like (measured 2026-12-14)

- bs-budget: heading line "Wichtigste Abweichungen (in 1’000 Franken):"; number alone at x=85 (bold), then "-190.4 Die Erhöhung …" as **one** run at x=106, or amount at x=106 and text at x=157 as two runs; continuation lines at x=157.
- bs-budget without amounts (PDF pages 34, 35): number at 85, text at 157, continuation at 157. The list on top of PDF page 35 explains the table of page 34.
- bl-afp: number and text, no amount; entries may begin with a title in capitals ("1 ALTLASTENRECHTLICHE MASSNAHMEN Auch …").
- Counter case: footnotes under indicator tables ("1 Kennzahlen werden seit 2024 …") look the same; their tables have no column of margin numbers.
- Lists of three or more entries with amounts are often already tables from `TableDetector`; they stay as they are.

## Global Constraints

- Branch `feature/explaining-lists` (started). Commit messages `Prefix: imperative`. No push.
- New classes are `@internal`, `final`.
- `composer check` passes at the end.

---

### Task 1: the finder and the stage

**Files:**
- Create: `src/Structure/MarginNumbers.php`, `src/Structure/ExplainingListFinder.php`, `src/Structure/ExplainingListDetector.php`
- Test: `tests/Unit/Structure/ExplainingListDetectorTest.php`

**Interfaces (produces):**
- `MarginNumbers::of(TextBlock $table): list<int>`: the numbers of the rightmost column, header rows left out; `[]` unless every non-empty cell of that column matches `/^(\d{1,2})(?: \p{Lu}{1,4})?$/u` (a tab letter may follow) and at least one cell does.
- `ExplainingListFinder::find(StructureDraft $draft): array` returning `list<array{start: int, end: int, rows: list<array{string, string, string}>, lines: list<LayoutLine>}>` (item positions; row = number, amount or '', text).
- `new ExplainingListDetector(ExplainingListFinder $finder)` implements `StructureStage`; builds `TextBlock::table()` without header row and without bold: number (left), amount (right, the column only when at least one entry has an amount), text (left). The `FlowItem` keeps `pageIndex`, `pageHeight`, `FlowBounds::around($lines)` and `printedPage` of its first line.

**Rules** (constants with names):
- An entry starts with a line whose first segment (`TableLine::segmentsOf()`) is a number 1 to 99 at the left edge L of the list, followed by text. The amount, when the rest begins with `/^([+\-–]\d[\d’']*(?:\.\d+)?|\d[\d’']*\.\d+)\s/u` or is a segment of that form.
- A continuation line starts right of L at the text edge T (T = the left of the first continuation line or of the text segment; tolerance `TableBuilder::ANCHOR_TOLERANCE`), at most 2.0 line pitches below the line above (`LinePitches::of($draft)->pitchFor($item)`), same page.
- The run is consecutive entries with strictly increasing numbers; any other line ends it.
- The table before is the nearest preceding table block for which `MarginNumbers::of()` is not empty, on the same page or the page before. The run becomes a table only when **every** number is among them; else it is left alone. One entry is enough.
- Texts of an entry are joined with `LineJoiner` (hyphenation).

- [ ] **Step 1: write the failing tests** (positions of bs-budget page 49; helpers as in `GroupedAmountListDetectorTest`, plus `margin(array $numbers, int $pageIndex)` = `FlowItem::ofBlock(TextBlock::table(rows of [TableCell('Aufwand'), TableCell('-1.0', CellAlignment::Right), TableCell($number, CellAlignment::Right)]), $pageIndex, 1263.0)`):

```php
public function testReadsAListThatExplainsTheMarginNumbersAsATable(): void
{
    $result = $this->detect([
        $this->margin(['1', '2'], 0),
        $this->text('Wichtigste Abweichungen (in 1’000 Franken):', 85.0, 549.0),
        $this->entry('1', '-190.4 Die Erhöhung betrifft im Wesentlichen die departementale Bera-', 106.0, 567.0),
        $this->text('tung für den Datenschutz.', 157.0, 585.0),
        $this->entry('2', '+177.3 Für die räumliche Zusammenführung.', 106.0, 603.0),
        $this->text('Investitionsrechnung', 91.0, 660.0),
    ]);

    self::assertSame([
        'table',
        'Wichtigste Abweichungen (in 1’000 Franken):',
        'table: 1 | -190.4 | Die Erhöhung betrifft im Wesentlichen die departementale Beratung für den Datenschutz.'
        . ' / 2 | +177.3 | Für die räumliche Zusammenführung.',
        'Investitionsrechnung',
    ], $this->describe($result));
}
```

`entry($number, $rest, $restLeft, $top)` = `LayoutBuilder::lineWithRuns([[$number, 85.0, 93.0], [$rest, $restLeft, 816.0]], $top)`; `text($text, $left, $top)` = one run from `$left` to 816. `describe()` writes a margin table as `table`.

One test each:
  1. a list without amounts gives two columns;
  2. amount and text as two segments (`-2.5` at 106, text at 157) give the same three columns;
  3. a list on the next page explains the table of the page before;
  4. counter: footnotes ("1 Kennzahlen werden …") below a table without margin numbers are left alone (`assertSame($draft, …)`);
  5. counter: one number of the run is no margin number: left alone;
  6. counter: the table is two pages before: left alone;
  7. counter: a numbered list with no table before it is left alone;
  8. `MarginNumbers`: tab letters ("2 PD") count, a column with "3.0%" or "23 456" gives `[]`.

- [ ] **Step 2:** `vendor/bin/phpunit --filter ExplainingList` fails (class not found).
- [ ] **Step 3:** implement.
- [ ] **Step 4:** the same command passes.
- [ ] **Step 5:** commit `Feat: read the list that explains margin numbers as a table`.

### Task 2: into the profile, references

**Files:**
- Modify: `src/Profile/Profile.php` (stage after `TableDetector`, `STANDARD_VERSION = '11'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 11`), tests that pin the versions, `README.md` if it names the profile version
- Create: `tests/Corpus/tables/bs-p49-abweichungen.csv`, `bs-p35-abweichungen.csv` (the first list of the PDF page, explains page 34), one bl-afp list without amounts; add them to `tests/Corpus/tables/index.tsv`

- [ ] **Step 1:** failing test: the standard profile reads the list of Task 1 (table lines above it) as a table.
- [ ] **Step 2:** run it, it fails.
- [ ] **Step 3:** add the stage, bump both versions.
- [ ] **Step 4:** write the three reference files from the PDF pages (`pdftotext -layout`, format of the existing files), not from the output of the library.
- [ ] **Step 5:** `composer check` passes; commit `Feat: add explaining lists to the standard profile`.

### Task 3: proof (main session)

- [ ] `php bin/corpus tables` (before: 18/20 found, 12/20 shapes, 316/391 rows, 0 missing).
- [ ] `php bin/corpus run develop HEAD`, both corpora (bs-docs: `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`). The changes are many: read a random sample of at least 40 new tables beside their pages, and every change in bs-docs.
- [ ] columns, cells, pages, frames unchanged.
- [ ] Look at bs-budget pages 35 and 49 rendered (`qlmanage -t` on the HTML works when the browser gives black screenshots).
- [ ] Opus review, then `git flow feature finish`, record the step in `CLAUDE.md`.
