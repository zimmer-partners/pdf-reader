# Part 7-1: Sparse Columns Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A column that only one row occupies (a single number under "Kt.", a single "408" under "Ist") no longer makes the whole table a set of paragraphs.

**Architecture:** `TableBuilder` builds as before; only when it refuses a candidate, it builds again with extra anchors from the new class `SparseColumnAnchors`: a single cell is a column when a header label stands over it and over nothing but marks of a missing value in the same position. Accepted tables of 4.1.0 therefore cannot change in the builder.

**Tech Stack:** PHP 8.4, PHPUnit, poppler; `composer check`.

**Spec:** `docs/superpowers/specs/2026-12-16-part-7-small-and-sparse-tables-design.md`, step 7-1.

## Measure (done, 2026-12-16, develop at aaf7715)

Prototypes on a scratch copy, tables counted with `tools/table-semantics.php`. All variants retry only refused candidates.

| Variant: a single cell is a column when a header label stands over it and ... | bl-afp (743) | bs-budget (467) | CV (0) | False tables seen |
| --- | --- | --- | --- | --- |
| over no other anchor | 775 | 565 | 1 | star list, text box p26 |
| over no other cell at all | 758 | 551 | 0 | text box p26; goal tables lost |
| over no other cell at all, and the cell is a value | 757 | 543 | 0 | none seen; more good tables lost |
| over nothing but missing-value marks in the same position | 758 | 562 | 0 | text box p26 |
| the same, and the cell has at most 25 characters (**chosen**) | 757 | 562 | 0 | none seen |

bvb keeps 51 tables; the notes there gain their number column and header. bs-fkom, zh, efd, the synopsis do not change.

Not covered, belong to later steps: bl-afp p141 staff table ("12.6 1" is one text, 7-3; header labels joined in one run), bs-budget p80 first and third goal table (dashes form their own anchor, 7-2).

## Global Constraints

- Branch `feature/sparse-columns` (`git flow feature start sparse-columns`).
- `docs/coding-guidelines.md` A1 to C4; commits `Prefix: imperative`; test fixtures use positions of real documents, with their source named.
- New class is `@internal`; the public API does not change.
- Standard profile version `17`, `CacheKey::FORMAT_VERSION` 22.
- No push.

---

### Task 1: `SparseColumnAnchors` and the retry in `TableBuilder`

**Files:**
- Create: `src/Structure/SparseColumnAnchors.php`
- Modify: `src/Structure/TableBuilder.php` (`build`, `buildWithTabLettersOverReferences`, `buildWithPlacedRows`)
- Test: `tests/Unit/Structure/TableBuilderTest.php`

**Interfaces:**
- Produces: `SparseColumnAnchors::__construct(AmountText $amountText)`; `of(array $headerLines, array $tabularRows, array $anchors, bool $firstSegmentIsLabel): list<ColumnAnchor>` returning only the **added** anchors.

- [ ] **Step 1: Write the failing tests** in `TableBuilderTest`, with its existing helpers `row()`, `build()`, `texts()`. Positions from `pdftohtml` of bl-afp-2027-2030 p141 and bs-budget-2027 p80 (read them with `pdftohtml -xml -f 141 -l 141 -stdout var/corpus/pdf/bl-afp-2027-2030.pdf`, positions as `left`, `left+width`):
  1. a header `Kt. | R 2025 | B 2026` (bold) with one value row that alone fills "Kt." and two total rows without it -> one table, the "36" in its own column;
  2. a header `Ist | Ist | Prognose` over rows where only one row has a number under the first "Ist" and the others a dash in the same position -> one table;
  3. the same shape but the single cell has no header label over it -> `null`;
  4. the header label also covers a text cell of another row -> `null`;
  5. the single cell is a text of more than 25 characters under a label -> `null`.
- [ ] **Step 2:** `vendor/bin/phpunit --filter TableBuilderTest` -> tests 1 and 2 fail (`null`), 3 to 5 pass.
- [ ] **Step 3: Create the class**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;

/**
 * The columns that only one row of a table occupies: an anchor needs two rows, so a single number in its own column
 * ("36" below "Kt.") would leave the whole table unread. One cell is a column when a header label stands over it and
 * over nothing else of the rows below the header but the marks of a missing value in the same position.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class SparseColumnAnchors
{
    /** Characters; a single longer text is a sentence beside the table, not the cell of a column. */
    private const int MAX_LENGTH_OF_A_SINGLE_CELL = 25;
    /** A label covers a cell when they overlap by at least half of the narrower of the two. */
    private const float COVER_SHARE = 0.5;
    /** A dash, "n.a.", "n.v.", "k.A." or "x": no value in this column. */
    private const string MISSING_VALUE_MARK_PATTERN = '/^(?:[-\x{2013}\x{2014}]|n\.\s?[av]\.|k\.\s?A\.|[xX])$/u';

    public function __construct(private AmountText $amountText) {}

    /**
     * @param list<TableLine>    $headerLines         the rows that are placed by their labels
     * @param list<TableLine>    $tabularRows         all rows of two or more cells, header rows included
     * @param list<ColumnAnchor> $anchors             the columns that two or more rows occupy
     * @param bool               $firstSegmentIsLabel whether the first cell of a row belongs to the label column
     *
     * @return list<ColumnAnchor> the additional columns of single cells
     */
    public function of(array $headerLines, array $tabularRows, array $anchors, bool $firstSegmentIsLabel): array
    {
        $labels = $this->labelsOf($headerLines);
        $bodyRows = array_filter($tabularRows, static fn(TableLine $line): bool => !in_array($line, $headerLines, true));
        $bodyCells = array_merge([], ...array_map(static fn(TableLine $line): array => $line->segments, array_values($bodyRows)));
        $added = [];

        foreach ($bodyRows as $row) {
            foreach ($row->segments as $index => $cell) {
                if (($firstSegmentIsLabel && $index === 0) || $this->isAtAnAnchor($anchors, $cell)
                    || mb_strlen($cell->text) > self::MAX_LENGTH_OF_A_SINGLE_CELL
                    || !array_any($labels, fn(LayoutRun $label): bool => $this->standsOverOnly($label, $cell, $bodyCells))) {
                    continue;
                }

                $isAmount = $this->amountText->isAmount($cell->text);
                $added[] = new ColumnAnchor($isAmount ? $cell->right : $cell->left, $isAmount);
            }
        }

        return $added;
    }

    /**
     * pdftohtml joins labels that stand close into one segment, so the runs are the labels.
     *
     * @param list<TableLine> $headerLines
     *
     * @return list<LayoutRun>
     */
    private function labelsOf(array $headerLines): array
    {
        $labels = [];

        foreach ($headerLines as $line) {
            foreach ($line->segments as $segment) {
                array_push($labels, ...$line->runsOf($segment));
            }
        }

        return $labels;
    }

    /**
     * @param list<ColumnAnchor> $anchors
     */
    private function isAtAnAnchor(array $anchors, LayoutRun $cell): bool
    {
        return array_any($anchors, static fn(ColumnAnchor $anchor): bool => $anchor->distanceTo($cell) <= TableBuilder::ANCHOR_TOLERANCE);
    }

    /**
     * @param list<LayoutRun> $bodyCells
     */
    private function standsOverOnly(LayoutRun $label, LayoutRun $cell, array $bodyCells): bool
    {
        return $this->covers($label, $cell) && array_all($bodyCells, fn(LayoutRun $other): bool => $other === $cell
            || !$this->covers($label, $other)
            || (preg_match(self::MISSING_VALUE_MARK_PATTERN, $other->text) === 1 && min($other->right, $cell->right) > max($other->left, $cell->left)));
    }

    private function covers(LayoutRun $label, LayoutRun $cell): bool
    {
        return min($label->right, $cell->right) - max($label->left, $cell->left) >= self::COVER_SHARE * min($label->right - $label->left, $cell->right - $cell->left);
    }
}
```

- [ ] **Step 4: Wire it into `TableBuilder`.** New readonly property `$sparseColumns = new SparseColumnAnchors($this->amountText)`. In `build()`, run the existing loop first; when every attempt fails, run it again for `$placedRows >= 1` with the sparse columns (move the loop into a private method `buildPlacingRows(..., int $mostPlacedRows, int $fewestPlacedRows, ?SparseColumnAnchors $sparseColumns)` so it exists once). `buildWithTabLettersOverReferences` and `buildWithPlacedRows` take `?SparseColumnAnchors $sparseColumns` as last parameter and in `buildWithPlacedRows`:

```php
$anchors = $this->anchors($tabularRows, $labelIndents !== null);
$anchors = [...$anchors, ...($sparseColumns?->of(array_slice($rowLines, 0, $headerRows), $tabularRows, $anchors, $labelIndents !== null) ?? [])];
```

`labelIndents()` keeps calling `anchors()` alone. Add one sentence about sparse columns to the class docblock (after "an anchor must carry segments of at least two rows").
- [ ] **Step 5:** `composer check` -> green.
- [ ] **Step 6:** Commit `Feat: read a column of a single cell below its header label`.

### Task 2: versions

**Files:** `src/Profile/Profile.php` (`STANDARD_VERSION = '17'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 22`), tests that pin them.

- [ ] Change, `composer check`, commit `Chore: raise the profile and cache format versions`.

### Task 3: references

**Files:** `tests/Corpus/tables/bl-p141-transfer.csv`, `tests/Corpus/tables/bs-p80-schulklassen.csv`, `tests/Corpus/tables/index.tsv`

- [ ] Write both from the page images (`pdftoppm -r 110`), not from the output; a wrapped label is one cell.
- [ ] `php bin/corpus tables` -> 25 references; the old 23 unchanged.
- [ ] Commit `Test: add reference tables with a column of one cell`.

### Task 4: proof and review

- [ ] Snapshot and render comparison against `develop` on the 8 and 166 documents (`bin/corpus run`/`diff`, `tools/render-corpus.php`, `tools/table-semantics.php`); no word may be lost.
- [ ] Opus review of the code and of the differences beside their pages; fix findings test first.
- [ ] Record the result in this plan and in CLAUDE.md, write the handover note, finish the feature.

## Result (2026-12-16)

The review (Opus, 88 new or changed tables beside their pages: 75 right, 11 partial, 2 wrong) found three faults, fixed test first, so the design above changed in these points:

- `build()` is as before; `buildWithSparseColumns()` is the very last attempt of `TableDetector`, on the full candidate only (a retry inside `build()` had cut tables and lost amount kinds).
- A single cell counts only in a row that holds an amount (the cell included), never where margin references stand.
- A candidate cut at a wrapped label (the next line wraps the last row and a row like it follows) is not read sparsely (bl-afp p237).

Figures against `develop`: tables 743 -> 755 (bl-afp), 467 -> 561 (bs-budget), 25/25 references found (two new), exact rows 383/414 (old 23: 375/404 as before), 0 missing numbers; columns 35/35, cells 9/9, ruled tables 9/9, pages 53/53, frames 27/40; 2 of 166 documents of bs-docs differ (26.0555.01, 26.0720.01); no word lost. The fixes after the review were checked by these comparisons, not reviewed again.

Open: one-row tables and columns of one cell have no kind and no values (`ColumnKinds` needs more filled cells); a note column of one-digit numbers is taken as row header (bvb p20); "Basel" stays a row of its own on bl-afp p141; 26.0555.01 p19 is a table of its first rows only; `buildPlacingRows` and `buildWithPlacedRows` have seven parameters (A6); `MISSING_VALUE_MARK_PATTERN` repeats the patterns of `ColumnKinds` (A7).
