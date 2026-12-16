# Part 7-2: Missing Values Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A dash, "n.a.", "n.v.", "k.A." or "x" that ends where the amounts of a column end is a cell of that column, so the table is no longer refused.

**Architecture:** `TableBuilder::anchors` puts such a mark to the right edges of the amounts instead of the left edges of the texts, unless a text that is no mark starts at the same left edge. `TableBuilder::alignments` treats marks like amounts in a column that holds an amount. The pattern of a mark moves into the new class `MissingValueMark`, shared with `SparseColumnAnchors`.

**Tech Stack:** PHP 8.4, PHPUnit, poppler; `composer check`.

**Spec:** `docs/superpowers/specs/2026-12-16-part-7-small-and-sparse-tables-design.md`, step 7-2.

## Measure (done, 2026-12-16, develop at a94de10)

Prototype on a scratch copy, tables dumped with `tools/table-semantics.php`, 8 documents.

| Variant | Difference |
| --- | --- |
| every mark at a right edge of amounts goes there | +3 tables bs-budget p80, +1 p165, +1 bl-afp p157; **-1** bs-budget p88 |
| the same, but not when a text that is no mark starts at the left edge of the mark (**chosen**) | +3 p80, +1 p165, +1 p157; nothing lost, no accepted table changed |

p88: one row of that table is one fused text ("- 11’918’573 11’934’689 ...") that starts at the left edge of the dashes; 4.1.0 accepts the table because of it. Splitting the text is step 7-3.

## Global Constraints

- Branch `feature/missing-values` (`git flow feature start missing-values`).
- `docs/coding-guidelines.md` A1 to C4; commits `Prefix: imperative` with the attribution lines of the session; test fixtures use positions of real documents, with their source named.
- New class is `@internal`; the public API does not change.
- Standard profile version `18`, `CacheKey::FORMAT_VERSION` 23.
- No push.

---

### Task 1: `MissingValueMark`, anchors and alignment

**Files:**
- Create: `src/Structure/MissingValueMark.php`
- Modify: `src/Structure/SparseColumnAnchors.php` (use it, delete its pattern)
- Modify: `src/Structure/TableBuilder.php` (`anchors`, `alignments`, class docblock)
- Test: `tests/Unit/Structure/TableBuilderTest.php`

**Interfaces:**
- Produces: `MissingValueMark::matches(string $text): bool`.

- [ ] **Step 1: Write the failing tests** in `TableBuilderTest` with its existing helpers. Positions (`left`, `left+width`) from `pdftohtml -xml -i -f <page> -l <page> -stdout var/corpus/pdf/bs-budget-2027.pdf`:
  1. p80, goal table "Sammlung"/"Sonderausstellungen": rows with a label at 77, a unit at 374 and in the first value column the dash (471-475), "121" (459-475), dash; further value columns ending at 579 and 634. Expect one table; the dash and "121" in one column; that column right-aligned.
  2. p165, Investitionsrechnung: a percent column with "n.a." (656-673) below "4.9%" (651-673) in one row only and two or more rows of "4.9%", plus the amounts left and right of it. Expect one table with "n.a." in the percent column.
  3. a text column that is left-aligned: a mark whose left edge is that of a text which is no mark ("- 11 918" at 526) stays in that column, also when its right edge is that of amounts elsewhere (the case of p88). Expect the same rows as before the change.
  4. a column of marks alone, no amount at its right edge, stays a left-aligned column.
- [ ] **Step 2:** `vendor/bin/phpunit --filter TableBuilderTest` -> 1 and 2 fail, 3 and 4 pass.
- [ ] **Step 3: Create the class**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The mark a table writes where a column has no value: a dash, "n.a.", "n.v.", "k.A." or "x".
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class MissingValueMark
{
    private const string PATTERN = '/^(?:[-\x{2013}\x{2014}]|n\.\s?[av]\.|k\.\s?A\.|[xX])$/Du';

    public static function matches(string $text): bool
    {
        return preg_match(self::PATTERN, $text) === 1;
    }
}
```

- [ ] **Step 4:** In `SparseColumnAnchors` delete `MISSING_VALUE_MARK_PATTERN` and use `MissingValueMark::matches($other->text)`.
- [ ] **Step 5:** In `TableBuilder::anchors` collect marks apart from amounts and texts, then place them:

```php
foreach ($marks as [$mark, $rowIndex]) {
    if ($this->endsLikeAnAmount($mark, $rights, $words)) {
        $rights[] = [$mark->right, $rowIndex];
    } else {
        $lefts[] = [$mark->left, $rowIndex];
        $words[] = [$mark, $rowIndex];
    }
}
```

The right edges to compare with are those of the amounts only, so take them before the loop:

```php
/**
 * Whether a mark of a missing value is set at the right edge of a column of amounts. A mark that starts where a text
 * starts belongs to the left-aligned column of that text.
 *
 * @param list<float>     $amountRights
 * @param list<LayoutRun> $texts
 */
private function isAMarkOfAColumnOfAmounts(LayoutRun $mark, array $amountRights, array $texts): bool
{
    return !array_any($texts, static fn(LayoutRun $text): bool => abs($text->left - $mark->left) <= self::ANCHOR_TOLERANCE)
        && array_any($amountRights, static fn(float $right): bool => abs($right - $mark->right) <= self::ANCHOR_TOLERANCE);
}
```

(`$texts` holds no marks because the marks are collected apart.) Keep `anchors()` short: extract the sorting of the segments into edges if the method grows past about 30 lines.
- [ ] **Step 6:** In `alignments()`: when a column holds at least one amount, cells that are marks do not count as other cells. A column of marks alone stays left.

```php
$holdsAnAmount = array_any($cells, fn(LayoutRun $cell): bool => $this->amountText->isAmount($cell->text));
$otherCells = array_filter($cells, fn(LayoutRun $cell): bool => !$this->amountText->isAmount($cell->text)
    && !($holdsAnAmount && MissingValueMark::matches($cell->text))
    && mb_strlen($cell->text) > $maxLengthOfText);
```

- [ ] **Step 7:** Add one sentence to the class docblock of `TableBuilder`; `composer check` -> exit status 0.
- [ ] **Step 8:** Commit `Feat: read a mark of a missing value at the right edge of its column of amounts`.

### Task 2: versions

**Files:** `src/Profile/Profile.php` (`STANDARD_VERSION = '18'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION = 23`), tests that pin them.

- [ ] Change, `composer check`, commit `Chore: raise the profile and cache format versions`.

### Task 3: references

**Files:** `tests/Corpus/tables/bs-p165-investitionsrechnung.csv`, `tests/Corpus/tables/bs-p80-ausstellungen.csv`, `tests/Corpus/tables/index.tsv`

- [ ] Write both from the page images (`pdftoppm -r 110`), not from the output, in the form of `bs-p80-schulklassen.csv` and `bs-p103-investitionsrechnung.csv`; a wrapped label is one cell. PDF pages 165 and 80 of `bs-budget-2027`.
- [ ] `php bin/corpus run develop HEAD` then `php bin/corpus tables` -> 27 references; the old 25 unchanged.
- [ ] Commit `Test: add reference tables with marks of missing values`.

### Task 4: proof and review

- [ ] Snapshot and render comparison against `develop` on the 8 and 166 documents (`bin/corpus run`/`diff`, `tools/render-corpus.php`, `tools/table-semantics.php`); no word may be lost. Run `bin/corpus columns`, `cells`, `pages`, `frames`.
- [ ] Opus review of the code and of the differences beside their pages; fix findings test first.
- [ ] Record the result in this plan and in CLAUDE.md, write the handover note, finish the feature.

## Result (2026-12-16)

The review (Opus: the 4 new tables and 112 tables with a changed alignment, beside their pages) found no false table and no column wrongly right-aligned, but faults fixed test first after it, so the design above changed in these points:

- `holdsOnlyAmounts` ignores marks: a percent column with "n.a." on its anchor had lost its "joined" state and turned left (bs-budget p168).
- A percentage bound ("<-100.0%", ">100%") is a value of its column in `alignments()`; its pattern moved from `ColumnKinds` to `MissingValueMark`.
- A mark as first segment of a row may belong to a right-edge anchor.
- The texts that keep a mark left are taken below the placed header rows only: a short label ("Ist") had kept columns left.

Figures against `develop`: tables +1 (bl-afp), +3 (bs-budget), no other table changes its cells; 27/27 references found (two new), 19/27 shapes, exact rows 392/426 (old 25: 383/414 as before), 0 missing numbers; columns, cells, ruled tables, pages, frames unchanged. Many columns of figures with a dash are right-aligned now; no cell went from right to left and no word was lost on the 8 and 166 documents. The fixes after the review were checked by these comparisons, not reviewed again.

Open: the goal tables of bs-budget p80 (first and third) start below their header rows (a header label over an empty column is not placed) and a wrapped label there is two rows; bl-afp p157 takes only the last three rows of the transfer details.
