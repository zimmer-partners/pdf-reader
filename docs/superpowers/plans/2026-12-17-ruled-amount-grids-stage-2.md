# Ruled amount grids, stage 2 (step 7-4c): grids of fewer than 12 columns

Branch `feature/ruled-amount-grids-2`. Goal: read the drawn grids of the standard finance tables (bl-afp, bs-budget, bs-fkom) from the grid, without the limit of 12 columns.

## Measure (whole pipeline, library corpus, references `tests/Corpus/tables`)

Only the limit lowered, one grid per page, no further rule:

| limit | pages with grids bl-afp / bs-budget / bs-fkom | shapes | exact rows |
|---|---|---|---|
| 12 (before) | 38 / 0 / 1 | 26 | 531 |
| 10 | 55 / 0 / 1 | 26 | 531 |
| 8 | 116 / 22 / 1 | 25 | 527 |
| 5 | 158 / 100 / 6 | 23 | 508 |
| 2-3 | 162 / 101 / 16-18 | 22 | 508 |

Lowering the limit alone is worse. Causes: one grid per page, undrawn unit and margin columns, two stacked boxed tables merged, header handling, text grids taken over.

## Rules chosen

- `AmountGridFinder::findAll`: every complete grid of a page (not one); minimum 3 columns; a grid needs at least two columns of values (>= 2 pure values and >= 60 % values), else it is no table of amounts (synopses and text grids stay with the text cell reader). A grid of 12+ columns needs no value columns (appendices with empty year columns).
- Gaps in the borders are bridged only for grids with >= 10 vertical rules.
- `GridGutters` (new): a drawn column is split where the body texts leave a gutter in all rows (unit and margin-reference columns that no rule separates).
- `AmountGridRows`: header rows from lines that look like a header (bold, smaller than the body, or two years), not only bold; a title above the header inside the box is no row; two lines of >= 2 values each are two rows unless a partial rule lies between them; lists of note numbers broken by the cell are joined without a space.
- `AmountGridTableDetector` applies `AccountNumberColumn`.
- Old path (`TableBuilder`) stays as fallback where no grid is found.
- Standard profile version 23, `CacheKey::FORMAT_VERSION` 28.

## Result

| | before | after |
|---|---|---|
| references (38 now, 5 new typed from page images: bl p71, p83, p93, p168, p255) | 36/38 found, 28/38 shapes, 548/601 rows, 2 missing | 38/38, 35/38, 580/601 (96.5 %), 0 missing |
| the old 33 references | 33/33, 26/33, 531/565 | 33/33, 32/33 shapes, 545/565 (96.5 %), 0 missing |

Unchanged: columns 35/35, cells 9/9 (235/235), ruled tables of bs-docs 9/9 (448/448), pages 53/53, frames 27/40. bs-docs: 13 of 166 documents differ (paragraphs and graphic hints that become tables; 26.1574.01 five graphic hints become tables with their text); no word lost (25.2044.01 only joins hyphenated words).

Review (Opus, 83 tables read beside pages, bl-afp, bs-budget, bs-fkom): 63 right, 15 partial, 5 wrong; 72 better, 1 same, 10 worse.

## Open faults

- (fixed 2026-12-17, 4dd5feb) bs-budget margin references (p340, p351-361: "F7, " glued to the category, notes without numbers): `MeasuredRows` marked the references of `RegionKind::Table` only, not of `RegionKind::AmountGrid`, so the grid read them as a part of the last cell. Now they are a reference column as on develop; tables 38/38, 35/38, 580/601, 0 missing unchanged, bs-budget 564 -> 565 tables, 0 of 166 documents of bs-docs differ. Profile version 24, cache 29. The notes 4 to 8 of p354 are one paragraph as on develop (several notes in one line), no footnotes.
- bs-budget p334-343 spanning header labels one column off; p74 "Total Vorperiode" spans 5 columns.
- bl-afp p404 total row is a paragraph (the gap before it is not bridged); bl-afp p258 note list glued; bs-budget p242 unit column merged into the labels; bs-fkom p14 text and margin note read as a 2-column table; bs-budget p22 chart gridlines, p279 side tab "GERICHTE" are cells.
- First row after the header flagged as header on bl p106, p440; bs-fkom p50 lost its header flag; bl p216 two-row indicator table keeps its code in the label.
