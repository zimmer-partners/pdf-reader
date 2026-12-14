# Numeric tables, step 5c-3 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The text pieces that reach the table stages are one cell each: no second layer, no fused neighbours, numbers with space separators read as one number.

**Architecture:** Two changes in `PopplerXmlLayoutReader` (a second layer is dropped, a fragment that holds several cells is split), one in `AmountText`/`Conventions` (space separator), one in `TableLine::segmentsOf` (narrow gap between two numbers).

**Tech Stack:** PHP 8.4, PHPUnit, `bin/corpus`.

Spec: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`, decision 5. Branch: `git flow feature start number-cells`. Every task: failing test first (fixtures from the real pages named; sources in `tests/fixtures/SOURCES.md`), `composer check`, commit. A working rough version of all four changes is in the scratch copy of the investigation; this plan states the clean form.

---

### Task 1: a second layer of the same text

**Files:** `src/Layout/PopplerXmlLayoutReader.php` (`readPageFragments`); test `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`.

The zh budget draws every text twice, partly 1 px apart, so cells read "Erfolgsrechnung Erfolgsrechnung".

- [ ] Test: a page with two `<text>` elements of the same text at `top="100" left="50"` and `top="101" left="50"` gives one line with the text once; the same text at `left="50"` and `left="200"` stays twice.
- [ ] Implement: keep the fragments seen per page by text; a fragment whose text was seen with `top` and `left` both within `MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS = 2.0` is dropped.

```php
    private function isASecondLayer(TextFragment $fragment, array $fragmentsByText): bool
    {
        foreach ($fragmentsByText[$fragment->text] ?? [] as $other) {
            if (abs($other->top - $fragment->top) <= self::MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS
                && abs($other->left - $fragment->left) <= self::MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS) {
                return true;
            }
        }

        return false;
    }
```

- [ ] Commit `Fix: read a text that is drawn twice in one place once`

### Task 2: cells that pdftohtml fused with spaces

**Files:** `src/Layout/PopplerXmlLayoutReader.php`; its test.

"20 300 679 847  19 613 457 323" arrives as one piece; two or more spaces stand between the cells.

- [ ] Test: that text from `left="100"` to `right="420"` gives two runs, "20 300 679 847" and "19 613 457 323", the second starting right of the first; a sentence with two spaces after a full stop stays one run.
- [ ] Implement: only where the raw text matches `/\d {2,}[-–\d]/u`, split at runs of two or more spaces; each part is a fragment whose left and right edges are the shares of the width by character position:

```php
    /** @return non-empty-list<TextFragment> */
    private function cellsOfAFusedFragment(string $rawText, TextFragment $fragment): array
    {
        $rawText = rtrim($rawText);
        $parts = preg_split('/ {2,}/u', $rawText, -1, PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [];
        $widthPerCharacter = ($fragment->right - $fragment->left) / max(1, mb_strlen($rawText));
        $cells = [];

        foreach ($parts as [$text, $byteOffset]) {
            if (trim($text) === '') {
                continue;
            }

            $start = mb_strlen(substr($rawText, 0, $byteOffset));
            $cells[] = new TextFragment(
                trim($text), $start > 0, true, $fragment->top,
                $fragment->left + $widthPerCharacter * $start,
                $fragment->left + $widthPerCharacter * ($start + mb_strlen($text)),
                $fragment->height, $fragment->fontSize, $fragment->bold, $fragment->italic,
            );
        }

        return $cells === [] ? [$fragment] : $cells;
    }
```

- [ ] Commit `Fix: tell apart cells that pdftohtml joined with spaces`

### Task 3: space as thousands separator

**Files:** `src/Profile/Conventions.php`, `src/Structure/AmountText.php`; tests of both.

- [ ] First measure: list every fragment of both corpora that matches `^[+\-−–]?\d{1,3}( \d{3})+([.,]\d+)?$`, per document, and look at the page for at least five per document. A case like "13 411 136" (note 13, amount 411 136) is two cells.
- [ ] Test: with the default conventions "20 300 679 847" is one amount and `isSeveralAmounts` is false; "2024 2025" and "70 270.5 400" are several amounts; "1 2" is several amounts.
- [ ] Implement: add `' '` and the no-break and thin spaces to the default `thousandsSeparators`; `isSeveralAmounts` returns false when the whole trimmed text is one amount; the separator of one number must be the same throughout (the pattern takes a backreference instead of the character class).
- [ ] If the measurement shows wrong joins, the space counts only in a document that also holds a piece split by task 2 (evidence that single spaces separate thousands there); report this before choosing.
- [ ] Raise profile version and `CacheKey::FORMAT_VERSION` to 7.
- [ ] Commit `Feat: read a space as thousands separator`

### Task 4: narrow gap between two numbers

**Files:** `src/Structure/TableLine.php` (`segmentsOf`); `tests/Unit/Structure/TableLineTest.php`.

- [ ] Test: runs "25.4" (100 to 122) and "23.6" (128 to 150) on a line of height 16 are two segments; "Kapitel" and "4" with the same gap stay one.
- [ ] Implement: a new segment also starts when the gap is at least `MIN_GAP_BETWEEN_NUMBERS_PIXELS = 4.0` and both the run and the segment so far are numbers without letters (`AmountText::isNumberWithoutLetters`).
- [ ] Commit `Fix: keep numbers in narrow columns apart`

### Task 5: proof

- [ ] `bin/corpus tables` (experiment with tasks 1, 2, 4 and the separator: zh p1 found, missing numbers 8 to 0); columns, cells, pages, frames unchanged or better with a reason.
- [ ] Both corpus runs; every changed table and paragraph rated beside its page; no word lost (second layers excepted); look at two changed documents as HTML.
- [ ] Status paragraph in `CLAUDE.md`; commit `Docs: record step 5c-3`.
