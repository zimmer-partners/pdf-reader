# pdf-reader: part 7, small and sparse tables

Date: 2026-12-16. Status: agreed in the brainstorming of 2026-12-16 (approach A). Replaces "profile for financial reports" of the roadmap (`2026-12-04-table-reading-roadmap-design.md`).

## Decision

No profile of its own. The open faults are general table geometry, not conventions of financial reports (number formats are already in `Conventions`). Part 7 changes the standard reading, one step per plan and branch. A profile of its own comes only when a rule helps one kind of document and harms another.

## Measured (develop at 32455e9, 4.1.0)

The 23 reference tables are found, 375/404 rows exact, so they no longer show the gaps. Counted over whole documents: the share of numbers per block kind.

| Document | numbers in table cells | numbers in paragraphs |
| --- | --- | --- |
| `bs-budget-2027` | 84.3 % (22,867 of 27,122) | 14.2 % (3,846) |
| `bl-afp-2027-2030` | 67.7 % (26,812 of 39,618) | 30.6 % (12,109) |
| `bs-fkom-budget-2027` | 27.5 % (533 of 1,938) | 68.6 % (1,330) |
| `zh-budgetentwurf-2027` | 77.9 % (357 of 458) | 21.0 % (96) |

Numbers in paragraphs include prose and chart axes, but whole small tables are among them: staff tables (bl-afp p141), goal tables (bs-budget p80, three of four), a short investment account (bs-budget p165), the first rows of a transfer table (bl-afp p362).

A trace of `TableBuilder` on these four pages shows one refusal, "a segment is at no anchor", with three causes:

1. **A column with one occupied row has no anchor** (`MIN_ROWS_PER_ANCHOR` = 2): a table with one data row ("Kt." 36 on p141), one margin reference in a table ("1"). Upper bound of the gain, measured with a throwaway prototype that sets the minimum to 1 and checks nothing else: paragraphs bs-budget 3,846 -> 2,077, bl-afp 12,109 -> 8,043, bs-fkom 1,330 -> 1,186. The new tables of that prototype were not checked.
2. **Marks of a missing value are no values.** In a column "-", "121", "-" the dashes form a left anchor and "121" is alone at the right edge (bs-budget p80); "n.a." does the same (p165). Prototype (marks on a right edge of amounts count there): bs-budget 3,846 -> 3,608, bl-afp 12,109 -> 12,092.
3. **Two values in one fragment with one space** ("-0.374 -100%", bl-afp p362). `FusedCells` splits at two or more spaces only. Not measured.

## Steps

Each step: test first, a measure with a gate before the change is kept, reference tables from the pages above, snapshot and render comparison on the 8 and 166 documents against `develop`, all differences read by Opus beside their pages. A step that needs a change of the output raises the standard profile version and `CacheKey::FORMAT_VERSION`.

- **7-1 sparse columns.** A single cell makes a column only with further evidence; the first candidate is a header label of the candidate that stands over it (and over no other column). Without that, text with gaps would become tables. The plan measures the evidence on all pages before it chooses the rule. New references: bl-afp p141 (the two tables), bs-budget p80.
- **7-2 missing values.** Dashes, "n.a.", "n.v.", "X" whose right edge is that of amounts belong to that column. New reference: bs-budget p165.
- **7-3 fused cells.** Split a text of several values with one space only where each part stands in a known column. A space as thousands separator must stay one number (measured in 5c-3: word gaps at most 0.28 glyph heights). New reference: bl-afp p362.
- **7-4** Measure again, then the open points of the handover by their weight: footnotes of the form "n)" (24.1692.01), a label wrapped above the line with its values (26.0543.01), one-digit account totals or BKP numbers taken as row header, explaining lists of bl-afp that stay paragraphs, header rows not placed, emphasis outside cells, `referencePattern` accepting `\Q`, `\K` and backtracking verbs.

The public API does not change; the release is 4.2.0, tagged and pushed only after an explicit yes. After part 7: other kinds of tables (statistical yearbooks, annual reports, tenders), which need documents for the corpus first.

## How to measure

- Tables measure: `php bin/corpus tables`. Dump per table: `php tools/table-semantics.php . var/corpus <out>` (12 s).
- Share of numbers per block kind: structure each recorded document like `tools/table-semantics.php` and count, per `BlockKind`, the matches of `/(?<![\w.])[+\-–−]?\d{1,3}(?:[’\' ]\d{3})*(?:\.\d+)?(?![\w.]\d)%?/u` in the block text and in the cell texts.
- Why a table is refused: copy `src/` to the scratchpad, log in `TableBuilder::build`/`buildWithPlacedRows` at every `return null`, and run the structuring with an autoloader on the copy for one page.
