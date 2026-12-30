# Step 21A: a drawn grid is a table (2026-12-29)

Branch `feature/drawn-grids`, not finished and not released: the owner decides on examples first. Measure: `2026-12-28-part-21a-measure.md`; spec: `docs/superpowers/specs/2026-12-28-part-21a-drawn-grids-design.md`; plan: `docs/superpowers/plans/2026-12-28-part-21a-drawn-grids.md`. `Profile::STANDARD_VERSION` 43, `CacheKey::FORMAT_VERSION` 50, raw data schema 2 (new optional field `rowspan`).

## What was built

- `21Aa`: the walk over a drawing in parts. No reading changes.
- `21Ab`: `DrawnGridFinder` finds the closed grids of a page from its lines and fills; the reference by eye in `tests/Corpus/grids.tsv`, `tests/Corpus/general/grids.tsv`, `tests/Corpus/grids-bsdocs.tsv` and the private store, and the command `bin/corpus grids`. No reading changes.
- `21Ac`: every page is drawn once for the rules and the graphics (`DrawnPagesOfAPdf`); the grids travel in `PdfLayout::$drawnGrids`. When not every page was drawn in time, the document has no grids at all, and the reported sentence says so.
- `21Ad`: `TableCell::$rowspan`, in raw data, HTML, Markdown and plain text.
- `21Ae`: the stage `DrawnGridTableDetector` after the other table stages. It takes a grid that no table touches when text stands side by side in it and no fill lies across a line that runs across. A grid inside a cell of a taken grid is the text of that cell. `HeadingOutline` gives siblings one depth, a commit of its own.
- `21Af`: rows from the text where no line is drawn between them. `21Ag`: columns from the text.
- `21Ah`: cells drawn apart, tinted boxes with gaps and no lines.
- `21Ai`: the comparison with the tables of before, `bin/corpus grids --touched`. No reading changes.
- `21Aj`: the review of the branch, one wave of fixes, these records.

## Figures

| `bin/corpus grids` | Library | General | bs-docs | Private |
|---|---|---|---|---|
| Grids of the reference found | 106 of 170 | 183 of 239 | 138 of 156 | 8 of 8 |
| Tables of the new stage in the corpus | 47 | 125 | 10 | 0 |

The grids not found are nearly all bars of charts, frames and furniture; every judged table is found. Of 2,106 grids in the corpora 1,588 are touched by a table of before, 182 are new tables, 336 are left (334 have no text side by side).

- Rows and columns as the reference among the 54 taken whole tables: 27 before `21Af`, 29 after. The target of three quarters is missed: 15 tables of `jorf-20230930-p000` lack only an empty second row, which is left out by design; 29 of the other 39 are right.
- Columns as the reference after `21Ag`: 194 of 217 (171 before); of the taken whole tables 50 of 54 (46), of the parts of tables 16 of 16 (10). None was lost.
- `21Ah`: 17 new grids on 13 pages and one new table (26.1326.01 p29, 10x8, every cell right).
- All figures to hold are held. Words lost: general 1,601 to 1,591, bs-docs 551 to 543. bt-drs-19-25160 goes from 13 to 19, only because `pdftotext` glues words of two columns together.

**Tables of before stay as they are:** in the HTML of all four stores 2,286 of 2,288 tables are identical (247 documents). The other two (26.0541.01, 24.0805.01) got their header row back, which stood above them as a heading. There are 192 tables more, 182 of them from the new stage.

204 pages in 28 documents read differently. Four reviewers read them beside the page (bt-drs-19-25160 32 of 40 better, jorf-20230930-p000 24 of 24, library 43 of 51); no word was lost or doubled. Two readings were worse and are repaired: the note numbers beside a grid (bs-budget-2027 pp. 313, 319) are its last column, as in the tables of the other stages; and the lines in the grids count for the styles of the headings again, so every heading outside a grid is the one of 4.7.0 ("Beilagen", 26.1253.01 p19). `HeadingOutline` changes the depth of 303 headings in 20 documents; those of bt-drs-19-25160 are again as in 4.7.0.

**Taken wrongly by the reference:** thinkpython p95 (letters in boxes); bl-afp-2027-2030 pp. 87 and 89 (boxes) and de-kindergeld-form pp. 1 and 2 (form sections) read well as tables.

## Times and memory

| | Before | After |
|---|---|---|
| Second pass, bl-afp-2027-2030 | 21.1 s | 4.7 s |
| Second pass, bs-budget-2027 | 20.8 s | 4.7 s |
| Second pass, jorf-20230930-p000 | stopped at page 167 of 233 | 3.5 s, complete |
| Whole conversion, bl-afp-2027-2030, both states at the same time | 47.3 s, 155 MB, 839 tables | 32.3 s, 164 MB, 882 tables |

24.0790.01 does not finish its graphics pass in time (38 s) and is read without grids. All on the developer machine with poppler 26.10; the host with 20.11 is still to be measured.

## The comparison with the tables of before (`21Ai`)

135 judged tables; the text of 10 stands in a table of the page before, where the reading of before is better. The other 125:

| Stage of before | Both right | Only before | Only new | Both wrong | Left by the rule |
|---|---|---|---|---|---|
| `AmountGridTableDetector` | 20 | 5 | 13 | 1 | 2 |
| `TableDetector` | 3 | 0 | 19 | 11 | 8 |
| `TextCellTableDetector` | 28 | 4 | 4 | 7 | 0 |
| all | 51 | 9 | 36 | 19 | 10 |

16 of the 36 are bl-afp-2027-2030, 14 of them from one cause (a header of two lines that is one row); by document the new reading wins in 20 and loses in 6. Synopsis p38 is a doubtful win: the reference counts the drawn rows, the pairs of paragraphs in them run together. The shape hides losses: header marks in 698 grids, note numbers beside the drawing in 145, cells over a page break in 30, joined rows of amounts in 9. These losses are only calculated: nothing of it is in the output. **No takeover** (the owner, 2026-12-30: tables that are read well already are not touched); the figures stand in `docs/open-points.md`, part 21.

## Dropped, and why

- A condition on the width of an area ("as wide as the grid"): it measures a cell.
- "Room on the left" for wrapped text: no table of the four stores needs it.
- Condition 2 for every fill that crosses a line: it refused project plans that are tables by the decision of the owner; only a fill across a line that runs across counts.
- A grid beside a table of before for the synopses: their rows belong to the takeover.

## Shown by made-up drawings or turned pages only

Conditions of pure geometry that no small real page shows (rulings 7 and 9): the clip of light slanted lines, a page set sideways (the only real ones are private, and a table of before touches all their grids), and three shapes of cells drawn apart that are refused (`docs/open-points.md`, part 21).
