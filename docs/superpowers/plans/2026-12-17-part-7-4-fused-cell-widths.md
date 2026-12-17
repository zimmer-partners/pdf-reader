# Part 7-4a: Widths of Fused Cells Implementation Plan

**Goal:** `FusedCells` estimates the edges of the cells of a fused text with the digit width measured on the page, so the cells line up with their columns.

**Spec:** `docs/superpowers/specs/2026-12-16-part-7-small-and-sparse-tables-design.md`, step 7-4.

## Measured (develop at 688441f)

Share of numbers in table cells (32455e9 -> now): bs-budget 84.3 -> 89.4 %, bl-afp 67.7 -> 77.8 %, bs-fkom 27.5 -> 27.7 % (the rest is prose and chart axes), zh 77.9 -> 80 %.

The largest rest is not on the list of open points: bl-afp pages 403-435 are ruled tables read as paragraphs.

| Pages | Cause |
| --- | --- |
| 420-435 (investment programme) | pdftohtml writes " 20.00  20.00  20.00  20.00" as one text. `FusedCells` takes the space width from the digit width of the whole text, but the gaps are wider, so inner right edges are about 5 px off (p426: 920 instead of 915; tolerance 4.5) and the row does not line up |
| 406-418 (credit list) | header labels over empty columns ("F 2028"), and labels and codes joined by single spaces across drawn column rules ("LRV LRB Auftrag") |
| 403-404 (participations) | header of three levels with joined labels |

## Rule

- The **digit width** of a page is measured per (height, bold): the median of `(right - left) / widthInDigits(raw text)` over the fragments whose raw text is one number (`/^\s?[+\-–−]?[\d’'.,]*\d%?\s?$/u`).
- `FusedCells::of()` takes it. When it is known and smaller than the width per character of the fused text (the gaps are wider than the spaces say): each cell is as wide as its characters times the digit width, the first starts after the leading spaces, the rest of the width is shared equally by the gaps, the last cell ends where the text ends.
- Otherwise as before.

Prototype: bl-afp 809 -> 814 tables, numbers in table cells 31503 -> 32107; the 7 other documents and all of bs-docs unchanged. A fixed share of the font height as digit width was rejected: it lost a table of zh.

## Constraints

- TDD; positions in tests are those of real documents, with the source named. `docs/coding-guidelines.md` A1 to C4.
- Public API unchanged. Standard profile version `20`, `CacheKey::FORMAT_VERSION` 25.
- Reference table `bl-p431-investitionen.csv`, written from the page image.

## Proof

`composer check`; snapshot, render (`tools/render-corpus.php`) and table dump (`tools/table-semantics.php`) on the 8 and 166 documents against `develop`; no word lost; `bin/corpus tables`, `columns`, `cells`, `pages`, `frames`; Opus review of code and differences beside their pages.

## Open after this step

Pages 403-418 (ruled tables with joined codes and labels) need the drawn rules of tables of amounts; that is a design of its own.
