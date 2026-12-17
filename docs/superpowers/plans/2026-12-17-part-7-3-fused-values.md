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
