# Numeric tables, steps 5c-1 and 5c-2 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The reference tables agree on the margin numbers, and `TableBuilder` no longer reads one column as two.

**Architecture:** 5c-1 changes reference CSVs only. 5c-2 adds one pass in `TableBuilder::build` between placing the cells at their anchors and placing the header: columns that overlap and never share a row become one.

**Tech Stack:** PHP 8.4, PHPUnit, `bin/corpus`.

Spec: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`. Branch: `git flow feature start numeric-columns`.

---

### Task 1: the margin numbers in the reference tables (5c-1)

**Files:** Modify `tests/Corpus/tables/bs-p103-investitionsrechnung.csv`, `bs-p314-transferaufwand.csv`, `bl-p154-indikatoren.csv`, `bl-p164-erfolgsrechnung.csv`, `tests/fixtures/SOURCES.md` (one note).

Values read from the rendered pages (PDF pages 103 and 314 of bs-budget-2027, 154 and 164 of bl-afp-2027-2030).

- [ ] **Step 1: Run the measure before**

Run: `php bin/corpus tables | tail -1`
Expected: `summary: 12/20 found, 4/20 shapes, exact rows 62/391 (15.9 %), 8 missing numbers`

- [ ] **Step 2: Append the column**

Append one field to every line of each file; the line endings and the other fields stay as they are.

| File | Header lines | Rows that get a number; all other rows get an empty field |
|---|---|---|
| bs-p103-investitionsrechnung | empty, empty | `508 Kleininvestitionen` 1; `509 Übrige Sachanlagen` 2 |
| bs-p314-transferaufwand | empty, empty | the first `Öffentliche Unternehmungen` 1; `Dritte` 2; `362 …` 3; the second `Kantone und Konkordate` 4; `Private Unternehmungen` 5; `Private Organisat. o. Erwerbszweck` 6; `Private Haushalte` 7; `369 …` 8 |
| bl-p154-indikatoren | `B` | `A1` 1; `C3` 2; `D1` 3 |
| bl-p164-erfolgsrechnung | `B`, empty | `31` 1; `36` 2; `34` 3; `38` 4; `41` 5; `46` 6 |

- [ ] **Step 3: Look for margin numbers in the other 16 reference pages**

For each other CSV in `tests/Corpus/tables/`, render its page (`pdftocairo -png -r 80 -f N -l N -singlefile var/corpus/pdf/<document>.pdf <scratch>/name`; N is the number in the file name) and check for small numbers right of the table. Where there are some and the CSV lacks the column, append it the same way and list it in the commit message.

- [ ] **Step 4: Record and commit**

In `tests/fixtures/SOURCES.md`, under the reference tables, add: "2026-12-14: the margin numbers are a column of their own (spec of part 5c); values read from the rendered pages."

Run: `php bin/corpus tables | tail -1` and note the new figures in the commit body.

```bash
git add tests/Corpus/tables tests/fixtures/SOURCES.md
git commit -m "Test: give the reference tables their margin numbers as a column"
```

### Task 2: one column, one anchor (5c-2)

**Files:** Modify `src/Structure/TableBuilder.php`; test `tests/Unit/Structure/TableBuilderTest.php`.

- [ ] **Step 1: Write the failing tests** (use the `row`, `build` and `texts` helpers of the test class)

```php
    public function testTextAndAmountsOfOneColumnAreOneColumn(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['-9’006', 440.0, 490.0], ['100.0%', 640.0, 690.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['-1’283', 440.0, 490.0], ['45.4%', 648.0, 690.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['-2’563', 440.0, 490.0], ['n.a.', 662.0, 690.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['-12’852', 432.0, 490.0], ['n.a.', 662.0, 690.0]]),
        ]);

        self::assertSame(['Strassen', '-9’006', '100.0%'], $this->texts($rows)[0]);
        self::assertSame(['Darlehen', '-2’563', 'n.a.'], $this->texts($rows)[2]);
    }

    public function testSparseColumnsBesideEachOtherStayTwo(): void
    {
        $rows = $this->build([
            $this->row([['Strassen', 99.0, 160.0], ['12', 470.0, 490.0]]),
            $this->row([['Mobilien', 99.0, 160.0], ['34', 470.0, 490.0]]),
            $this->row([['Darlehen', 99.0, 160.0], ['56', 570.0, 590.0]]),
            $this->row([['Anlagen', 99.0, 160.0], ['78', 570.0, 590.0]]),
        ]);

        self::assertSame(['Strassen', '12', ''], $this->texts($rows)[0]);
        self::assertSame(['Darlehen', '', '56'], $this->texts($rows)[2]);
    }
```

- [ ] **Step 2: Run them**

Run: `vendor/bin/phpunit tests/Unit/Structure/TableBuilderTest.php`
Expected: the first test FAILS with four columns; the second passes (it guards the change).

- [ ] **Step 3: Implement**

In `build()`, directly after the `foreach ($lines …)` loop:

```php
        $columnOfAnchor = $this->columnsAtOnePosition($cellsByRow);
        $cellsByRow = array_map(fn(array $cells): array => $this->movedToColumns($cells, $columnOfAnchor), $cellsByRow);
```

In the fallback for a first row that is no header, replace the `$headerCells = …` line by:

```php
                $cells = $headerContinuations === [] ? $this->cellsAtAnchors($rowLines[0], $anchors, $labelIndents !== null) : null;
                $headerCells = $cells === null ? null : $this->movedToColumns($cells, $columnOfAnchor);

                // Two segments of the row in what is one column: the row does not line up.
                if ($headerCells !== null && count($headerCells) !== count($cells)) {
                    $headerCells = null;
                }
```

New methods:

```php
    /**
     * Text such as "n.a." and the amounts of one column get an anchor each (a left edge and a right edge). Two anchors
     * whose cells overlap sideways and never share a row are one column.
     *
     * @param list<array<int, LayoutRun>> $cellsByRow
     *
     * @return array<int, int> anchor index => anchor index of the column it belongs to, only for anchors that move
     */
    private function columnsAtOnePosition(array $cellsByRow): array
    {
        $extents = $this->columnExtents($cellsByRow);
        uasort($extents, static fn(array $first, array $second): int => $first[0] <=> $second[0]);

        $columnOfAnchor = [];
        $column = null;
        $columnRight = 0.0;
        $columnRows = [];

        foreach ($extents as $anchorIndex => [$left, $right]) {
            $rows = array_keys(array_filter($cellsByRow, static fn(array $cells): bool => isset($cells[$anchorIndex])));

            if ($column !== null && $left < $columnRight && array_intersect($rows, $columnRows) === []) {
                $columnOfAnchor[$anchorIndex] = $column;
                $columnRight = max($columnRight, $right);
                $columnRows = [...$columnRows, ...$rows];
                continue;
            }

            $column = $anchorIndex;
            $columnRight = $right;
            $columnRows = $rows;
        }

        return $columnOfAnchor;
    }

    /**
     * @param array<int, LayoutRun> $cells          anchor index => cell
     * @param array<int, int>       $columnOfAnchor
     *
     * @return array<int, LayoutRun>
     */
    private function movedToColumns(array $cells, array $columnOfAnchor): array
    {
        $moved = [];

        foreach ($cells as $anchorIndex => $cell) {
            $moved[$columnOfAnchor[$anchorIndex] ?? $anchorIndex] = $cell;
        }

        return $moved;
    }
```

Extend the class docblock by: "Anchors whose cells overlap and never share a row are one column."

- [ ] **Step 4: Run the tests**

Run: `composer check`
Expected: all green, PHPStan baseline unchanged (26).

- [ ] **Step 5: Versions**

Raise the standard profile version to `6` (`src/Profile/Profile.php`) and `CacheKey::FORMAT_VERSION` to 6, adjust the tests that pin them.

- [ ] **Step 6: Commit**

```bash
git add src tests
git commit -m "Feat: read text and amounts of one column as one column"
```

### Task 3: proof and documentation

- [ ] **Step 1:** `php bin/corpus run develop HEAD` and the same with `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`. Read **every** changed table beside its rendered page and rate it better, equal or worse. A worse one is a bug to fix before going on.
- [ ] **Step 2:** `php bin/corpus tables` (the experiment gained 42 exact rows and 4 shapes; report the real figures), `bin/corpus columns`, `cells`, `pages`, `frames` unchanged.
- [ ] **Step 3:** Render two changed documents to HTML and look at them in a browser.
- [ ] **Step 4:** Add the status paragraph to `CLAUDE.md` (figures, known weaknesses), commit `Docs: record steps 5c-1 and 5c-2`.
