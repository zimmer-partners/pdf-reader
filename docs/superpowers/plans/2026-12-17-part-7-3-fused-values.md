# Part 7-3: Fused Values Implementation Plan

**Goal:** A text of several values with single spaces ("-0.374 -100%") is split into cells where the columns of the other rows are known.

**Spec:** `docs/superpowers/specs/2026-12-16-part-7-small-and-sparse-tables-design.md`, step 7-3.

## Seen on the pages (develop at 9526766)

| Page | Text (left to right edge, px) | Columns inside |
| --- | --- | --- |
| bl-afp p362 | "-0.374 -100%" 519-596 | amounts end at 550, percents at 596 |
| bs-budget p88 | "- 11’918’573 11’934’689 11’950’805 11’966’921 11’966’921" 526-808 | six columns; "-" is the empty 2025 cell |
| bl-afp p141 | "12.6 1" 762-799 | amounts end at 786; "1" is a margin reference under the header "B" |

## Rule

New `@internal` class `FusedValues` (`PdfReader\Structure`), applied to the lines in `TableBuilder::buildPlacingAtLeast` before wrapped labels and trailing references.

- A **part** is an amount (`AmountText::isAmount`) or a mark or bound of a missing value (`MissingValueMark::matches`). A segment is a candidate when it has at least two parts separated by single spaces and nothing else.
- **Known columns** are the right edges of the segments of one value in the rows of the candidate, clustered within `TableBuilder::ANCHOR_TOLERANCE`, each seen in at least two rows.
- **Split** when exactly as many known edges lie inside the segment (right of its left edge, up to its right edge plus the tolerance) as it has parts, and the last of them is the segment's right edge. Part i ends at edge i.
- **Trailing reference**: the last part is 1 to 3 digits, the parts before it match the edges, the segment ends beyond the last of them and a label of a header row stands over that rest. The number becomes a segment of its own that ends at the segment's right edge.
- The left edge of a part: the segment's left edge for the first one, else its right edge less its share of the width (the width model of `FusedCells`), never left of the edge before.
- Everything else stays whole, so a number with a space as thousands separator ("20 300") is one value: it spans one column.

## Constraints

- TDD; positions in tests are those of real documents, with the source named. `docs/coding-guidelines.md` A1 to C4.
- `TableBuilder` gets as little new code as possible. Public API unchanged.
- Standard profile version `19`, `CacheKey::FORMAT_VERSION` 24.
- Reference tables: `bl-p362-transfer.csv`, `bl-p141-personal.csv` written from the page images.

## Proof

Snapshot, render (`tools/render-corpus.php`) and table dump (`tools/table-semantics.php`) on the 8 and 166 documents against `develop`; no word lost; `bin/corpus tables`, `columns`, `cells`, `pages`, `frames`; Opus review of code and differences beside their pages.

## Result (2026-12-17)

Built as planned (`FusedValues`), with these points added by the work and the review:

- The last column may end up to 5 px from the text (bs-budget p88: 808 and 803); every inner column must lie within 10 px of the width estimate of its part.
- References in the margin that only some rows have marked stood in a column of their own beside the unmarked ones; `ReferenceColumn` (new) puts both into one column (bl-afp p174, p231, p232, p337, p372).

Figures against `develop`: bl-afp 756 -> 809 tables, one page of bs-budget (p88), 0 of 166 documents of bs-docs differ; 29/29 references found (two new), shapes 20/29 -> 21/29, exact rows 418/463 -> 429/463, 0 missing numbers; columns, cells, pages, frames unchanged; no word lost. The Opus review read about 30 changed pages: none worse, none wrong. The fixes after it were checked by the comparisons, not reviewed again.

Open: the notes of an indicator table that is not read can be taken as the list of the table of the page before (bl-afp p183, p255); wrapped labels in newly read rows join wrongly (p251, p260 behind an account number fused to the label, p261 "Trümmeru.Tiefenrett"); "F 2030 B" or "Stellenplan B" stays one header label in some tables; a column of one reference has the kind `text`; split cells lose mixed emphasis.
