# pdf-reader: step 21A, a drawn grid with text is a table

Date: 2026-12-28. Status: draft, waits for the approval of the owner. The owner decided the six questions of the measure on 2026-12-28 ("Decided by the owner"). A builder check on 2026-12-28 asked five questions; all five are answered in the text and listed under "Calls of the session" (10 to 14). Measure: `docs/session-notes/2026-12-28-part-21a-measure.md` with the reference by eye in `docs/session-notes/2026-12-28-part-21a-reference/`; the figures below that the note does not hold were measured for this design on the same day and stand under "Measured for the design".

## Intent

A reader of a page takes a grid of lines with text in its cells for a table. The library reads about 1,430 of the about 1,690 such grids of the four corpora as tables; about 190 end as running text, their cells line by line, and about 70 are half a table (estimates of the measure). Among them are full grids that nobody would doubt: the vote table of `ag-zofingen-er` p15 (28 rows, 6 columns), the two tables of `bt-drs-19-25160` p8, `jorf-20230930-p000` p201.

They are lost in five different places, all of them conditions on the text or on a measure of the cells: the layout finds the grid and the structure refuses it for columns closer than 150 pixels (42 of 106 judged tables), the layout finds no region for it (31), a region of another kind (19), the page is not looked at (8), or the grid of amounts does not fit (6). Today's search starts from the text (regions of the column analysis) and asks the drawing afterwards.

`21A` adds the other direction: the grids are found from the drawing alone, and a grid with text that no reader of today has made a table becomes one, read by its drawn cells. The readers of today stay as they are.

## Decided by the owner (2026-12-28)

1. **Which grids are tables:** every drawn grid with text in its cells and two drawn columns or more, forms and panels included. Empty grids and grids with pictures stay out.
2. **Inside a drawn cell** the text may divide the cell further into rows and columns ("in any case, yes"). The mechanism of today must not be lost: a later, additional stage brings back the tables that the readers of today lose.
3. **Lines across without cells** found no table. They may serve as row borders of a table that the content finds.
4. **Tints stay in:** a border between two tints counts like a line, white lines and light tints are read, and a table shown by tints alone is read too.
5. **Which pages are looked at** is decided in this design after a measure of time.
6. **A table with graphics in its cells** (bars, traffic lights) stays a table, as today.
7. Side note of the owner: a cell that reaches over several rows or columns shows in the lines; measure whether it can be used.

## Goals

- A drawn grid that fulfils the rule below and whose text no reader of today has put into a table is a table, with the rows and columns of its lines.
- A cell that the lines draw over several rows is one cell with a `rowspan`; a header cell over several columns has a `colspan`, as today.
- Where a grid draws no lines between its rows, the text gives them.
- Cells drawn apart (each with a frame or a tint of its own, gaps between them) that line up in rows and columns are a grid like cells that share their borders.
- Every page counts, at no further drawing, for a document whose pages are all drawn within the time the extractor has for the graphics.
- A command of `bin/corpus` measures all of this against the reference of the measure, before and after every task.

## Non-goals

- **The readers of today are not changed and keep their grids** (`AmountGridTableDetector`, `TextCellTableDetector`, `TableDetector` and the finders of the layout behind them). Their conditions that measure a cell (list in `docs/open-points.md`, part 21) stay in the code; after this step none of them keeps a grid of the rule from being a table, because the new stage takes what they refuse. Whether the new reading takes their grids over, and the conditions go, is a decision of the owner after the comparison of task `21Ah`.
- **A grid that a table of today touches stays as it is,** also when that table holds only a part of its text (79 grids of the corpora are half a table by the measure). The comparison of `21Ah` covers them, and they go with the same decision.
- **Grids of one drawn column** (rows drawn, columns not: `rfc9110`; one value column of white cells: `gr-26.0720.01-bvb-gb`). 75 judged ones belong to a table, 51 do not, and the drawing does not tell them apart.
- **Lines across as row borders of a table found by content** (decision 3, second half; `21.1729.02` p12). It changes the reader by content, which refuses that table today before any row is cut: a step of its own after `21A`.
- **Header rows:** `21B`. A table of the new stage gets its header row by the rule that `TextCellTableDetector` uses today.
- **Tables over a page break:** every page gives a table of its own; the open point stays.
- **Double-page spreads:** the stage skips them, as the readers of today do.
- **Forms** are no target (decision of 2025-12-25): a form drawn as a grid becomes a table by decision 1, and what that does to the form pages is shown, not weighed.

## Anti-goals

- A table that a reader of today reads well changes because the new stage reached it first.
- A chart, a diagram or the ground of a page becomes a table.
- A new condition measures the height or the width of a cell, or what a text says.
- Text gets lost: every piece of text inside a grid that becomes a table stands in a cell of it.

## Measured for the design

- **Who reads the grids of today.** Of the 1,555 grids that are tables today, the reader of amounts makes 592, the reader of text cells 429 and the reader by content (`TableDetector`, which does not look at the lines) 518. So a stage that brings back lost tables runs after all three.
- **How well.** Rows and columns agree with the reader of the reference in 18 of 27 judged tables of the amount reader, 26 of 33 of the text cell reader and 3 of 18 of the reader by content (one page per document; a title row counted or not explains part of it).
- **Why a ruled region is refused in the structure:** one condition. Of 539 regions of text cells with a drawn grid, 458 are read, 72 are refused as "narrow columns, no table of text" (`TextCellRows::looksLikeANarrowTableOfText()`: `bl-afp-2027-2030` 26, `jorf-20230930-p000` 26, `bt-drs-19-25160` 5), 9 hold no lines.
- **`ag-zofingen-er` p15:** the layout finds the vote table on pp. 14 and 16. On p15 it finds no grid and then marks one row as the continuation of the grid of p14; the two regions around it have no rules and are refused.
- **The rule on the reference** (555 judged grids; taken are the grids of the rule that are text or half a table today):

  | rule | tables of 93 | forms, panels | wrong |
  | --- | --: | --: | --: |
  | decision 1 alone | 93 | 16 | 46 (diagram 17, furniture 17, chart 10, picture 2) |
  | and a fill that covers the page is no cell | 93 | 16 | 32 |
  | and one row holds text in two cells | 89 | 12 | 14 (diagram 9, chart 4, furniture 1) |
  | and nothing curved or slanted inside | 72 | 10 | 5 |

  The last line loses the 16 timetables of `ch-sbb-timetable` (pictograms in the cells) and is not taken. The 14 wrong ones of the third line: the object and state diagrams of `thinkpython` (5), four bar charts of `26.5190.01`, the network figure of `arxiv-resnet` (2), the organigram of `bs-budget-2027` pp. 127 and 212, one slide. The 4 tables it leaves: a synopsis whose left column is empty (`24.1692.01`, 3) and a last row cut off by a page break (`25.2044.01` p38). The 22 judged grids whose text today's reading takes for a graphic and reports as lost hold no table.
- **In the corpora** 327 grids fulfil decision 1 and are no table today (text 219, half a table 79, lost 29).
- **Rows and columns of the 73 countable whole tables among them:** the lines give both for 38; for 26 the lines give the columns and not every row; for 9 columns are missing too (the project plans of `bl-afp-2027-2030`, two wide tables of `arxiv-resnet` p11, four of `bs-budget-2027` with a tinted title band). Of the 59 judged whole tables with fewer drawn rows than the reader counts, 41 draw one or two rows with text: a frame, the column lines and a line under the header.
- **Cells over several rows or columns:** 49 of the 286 judged table grids have a cell with text that reaches over several columns (36 grids) or rows (27); without the timetable 20 and 14. They are header cells over a group of columns (`bt-drs-19-25160` p8), title rows across the table (33 cells) and row labels beside several sub-rows (`jorf-20230930-p000` p121, the wish of the owner for `24.1391.01` pp. 8 and 9).
- **Cells drawn apart that line up in two rows and two columns or more, with text:** `26.1326.01` pp. 28 and 29 (88 and 80 tinted cells, the one table by tints alone), `24.5111.02` p2 (16 framed cells), `26.1574.01` p26 (framed cells inside a frame), all three tables; the network figure of `arxiv-resnet` p4 and a state diagram of `thinkpython` p131 (boxes joined by arrows), the line tags of `gr-26.0720.01-bvb-gb` p11, the fields of `irs-f1040`. 45 such sets stand on 36 pages; most hold no text (the fields of forms, the tinted bands of the timetable).
- **What the stages before have taken** from the 133 judged tables that are text or half a table today: 124 pieces of text in 41 grids are headings, 214 in 17 grids list items, the rest paragraphs. In 28 grids a piece of text of pdftohtml reaches across a vertical line (89 pieces).
- **Time.** The extractor already draws every page once for the graphics (`extractVectorRegions`) and the pages chosen by the layout a second time for their rules (4,276 of 5,504). Drawing a page takes 0.05 s (median; mean 0.13 to 0.23 s), reading its rules 0.005 s; the throwaway finder of the measure took 0.004 s per page.

## Approaches

1. **A stage after the readers of today that takes the grids they leave** (the proposal of the owner). The grids come from a new finder that reads the drawing alone. Nothing that is read well today changes; each of the five places of loss is caught without being repaired one by one. The price: two ways to a table stay side by side, and the old conditions stay in the code until the comparison of `21Ah`.
2. **The new reading first, for every drawn grid.** It follows the rule of 2026-12-26 to the letter and would remove the old conditions at once. It changes 1,430 tables that are right today in one step, and nothing shows yet that the new reading is as good on them.
3. **Repair the readers of today:** take the measuring conditions out one by one. The causes lie in five places, and the search of today starts from the regions of the text, so that a grid depends on how the column analysis cut the page (`ag-zofingen-er` p15). Every repair touches what works.

Chosen: 1, as the owner proposed, with three points made exact: the stage runs after all three readers of today, the one by content included; the search for grids is new and reads the drawing alone, it is no patch of today's search; the stage takes only grids that no table of today touches.

## Design

Names of new classes are left to the builder; everything new is `@internal`.

### The drawn grid of a page

Read from the drawing that `pdftocairo` writes, for every page that the extractor draws for the graphics. No further drawing.

- **What is drawn:** the lines (a stroke, or a filled shape up to 2.5 pt thick and 3 pt long or more, horizontal or vertical) and the filled rectangles of every colour, white and light ones included, in the order they are painted; a placed image covers what lies under it.
- **What can be seen:** a line, or the part of it, that no later fill covers and whose colour differs from the colour under it; the fill that is painted last at a place.
- **An edge** is a line that can be seen, or a border along which the fill that can be seen changes its colour. A fill that covers the page (or one half of a spread) is the ground of the page: its border is no edge. The border of an image on the bare page is no edge.
- **Edges that meet are one structure.** Three tolerances say when two edges are one or meet (the measure used 1.5 pt for the place of a line, 2 pt for meeting and for a gap along a line, 3 pt for a strip between two lines that is a double line and no cell). No condition takes a share of a height or a width.
- **A cell** is a rectangle that the edges enclose, found from where they meet.
- **A grid** is a structure of two cells or more. Its rows and columns are the places of its lines; a cell that spans several of them is one cell.
- **Cells drawn apart** (task `21Ag`): single cells that are not joined by edges, whose tops and bottoms line up in rows and whose sides line up in columns, in two rows and two columns or more, are one grid. Nothing is drawn between its cells; boxes joined by lines or arrows are a diagram.

The layout carries the grids of a page beside the placed images, turned with a page that is set sideways.

### The rule: which grid the new stage makes a table

All of:

1. One row of the grid holds text in two cells side by side (so the grid has two columns, and text).
2. The grid holds no graphic, judged as the readers of today judge it (`GridGeometry::holdsAGraphic()`: geometry alone; bars, traffic lights and tints in cells are no graphic by it, decision 6).
3. The page is no double-page spread.
4. No table of today touches the grid: no table that a stage before made has a box that overlaps a cell of the grid.

Text that today's reading takes for the text of a graphic and reports as lost (the lines that `VectorFigureStage` removes) is no text of a grid: such a grid stays as it is today. This and condition 2 are two different judgements in the code (`GraphicRegionFilter` judges by the text too and also takes regions of filled rectangles: the bars of `bl-afp-2027-2030` p173 are a graphic by it and none by `holdsAGraphic()`).

### The stage

A new stage of the standard profile, after `TableDetector`. Whether it stands before `ExplainingListDetector` and `VectorFigureStage` or after them is left to the builder, under two conditions: text that today's reading removes as the text of a graphic is not taken (above), and a table of the new stage is treated by `VectorFigureStage` as the tables of today are (its lines and tints are the decoration of a table: no hint for them, and no hint in its place).

- For every grid of the rule it takes the lines that stand in its cells and puts one table in their place.
- **Cells:** a piece of text belongs to the cell that holds its centre. The lines of a cell are joined as `TextCellRows` joins them. A cell over several rows gets a `rowspan`, a header cell over several columns a `colspan`; the cells they cover stay in their rows, empty. A body cell over several columns stands in the first of them, the others are empty (below).
- **Rows and columns without any text** are left out (the drawing of a bar makes such columns; the empty rows of a form to fill in).
- **Text across a vertical edge** (two cells that pdftohtml wrote as one piece) is cut at the edge, as `GridCellFragments` does for the grids of today.
- **Text of the grid outside every cell** (a title on the frame) stays a line outside the table.
- **The stages before** leave the lines of a grid of the rule alone, as `HeadingDetector` leaves the regions of text cells alone today: a line in a cell of a drawn grid is no heading, no entry of a contents list, no quote. Where this changes the reading of a grid that `TableDetector` makes a table today, the comparison shows it.
- **Header:** the rule of `TextCellTableDetector::isHeaderRow()`. `TableSemantics` gives the kinds of the columns and the values, as for every table.

### Rows from the text (task `21Af`)

Inside a drawn row the text may show several rows. Two cases of the reference:

- **Lines that match:** every cell with text of the drawn row holds the same number of lines, two or more, at the same heights (`thinkpython` p225: seven lines in each of two columns; the tables of `arxiv-resnet`). Each line is a row.
- **Gaps that match:** a gap stands in all cells at once (the paragraph pairs of a synopsis). The rule of `TextCellRows::groupIntoRows()`.

The trap: in a fully ruled table two wrapped cells of one row can hold the same number of lines (`26.1326.01` p28). The builder finds, on the reference, the condition that keeps those rows whole (candidates: the grid draws no line between any two of its body rows; no drawn row of the grid has cells of different line counts) and proves it with a test per case.

Columns from the text inside a drawn column are not built: 9 of 73 tables, in three documents. They stay an open point.

### Spans in the document (task `21Ad`)

- `TableCell` gets `rowspan` (1 by default) beside `colspan`. The cells that a span covers stay in their rows, empty, as with `colspan` today.
- A `colspan` stays a matter of header cells until 5.0.0: `Document::fromArray()` of every release up to 4.7.0 refuses a document with a `colspan` in a body row (`TextBlock::colspansFit()`), so it would break the raw data. The spec notes it for 5.0.0 (report §7.3); until then the text of such a cell stands in its first column.
- Raw data: the optional key `rowspan`, written when above 1. The schema stays 2: a reader that ignores the key sees the label in the first of its rows and empty cells below.
- HTML writes `rowspan` as it writes `colspan`, and leaves the covered cells out. Markdown and plain text have no spans: the text stands in the first cell, the covered cells are empty.
- No reader of today sets a `rowspan`.

### The measure (`bin/corpus grids`, task `21Ab`)

- A reference file `tests/Corpus/grids.tsv` from the three files of the measure (the private pages in the private artefacts): per judged structure its page, its box, the verdict of the reader, rows and columns.
- The snapshot of a run records the grids the layout found per page and which of them the new stage took.
- The reference files hold no reading of today, and the sets of the measure (93, 72, 73, 38) were counted with the throwaway finder and by matching text, not boxes. `21Ab` counts them anew with the library and by geometry, and the session note states them before `21Ae` starts; where a count differs from the measure, the note says why.
- The command reports: judged grids found by the library (same box); for the verdicts `table`, `table-part`, `table-graphic`: a table today, by which stage, rows and columns against the reader; for the other verdicts: taken as a table or not, listed by document and page.

### Tasks

Each task is a commit of its own with its corpus comparison.

- `21Aa` `Refactor:` `SvgDrawingReader::drawnShapes()` cut into parts (open point of part 9), no change of any reading.
- `21Ab` The drawn grid of a page (lines, white lines, tint borders, the ground of the page), carried by the layout; `bin/corpus grids` with the reference. No change of the output.
- `21Ac` The extractor, the corpus worker and the recorded extractor pass the grids, as they pass the placed images. All or nothing: when the graphics pass does not draw every page (its time is used up, 30 seconds by default), no grid of the document is used, so that a document is never read half with and half without them (the rule of `PageRulesCollector`). The task measures with the real extractor how long the pass takes for the long documents of the corpora (`bl-afp-2027-2030` has 446 pages) and states it in the README and the session note; the recorded extractor of the corpus always answers a full pass and cannot show it. No change of the output.
- `21Ad` `rowspan`: model, raw data, the three renderers, README. No change of the reading.
- `21Ae` The stage, for grids none of whose text is in a table. The stages before leave their lines alone.
- `21Af` Rows from the text.
- `21Ag` Cells drawn apart.
- `21Ah` The comparison for the next decision: `bin/corpus grids` reports, for every grid that a table of today touches, wholly or in part, what the new stage would make of it (rows, columns, the same words). No change of the output.
- `21Ai` Records: session note, open points, `CLAUDE.md`, README; `Profile::STANDARD_VERSION` and `CacheKey::FORMAT_VERSION` raised with `21Ae`.

## Open points gone through (`docs/open-points.md`, 2026-12-28)

Taken in:

- Part 21, scope (1) the grid between two readers (`jorf-20230930-p000` p201) and (3) what counts as a grid: the new finder and the stage.
- Part 21, scope (2) the conditions of a grid of amounts: a grid they refuse is taken by the stage; the conditions stay.
- Part 21, scope (4) which pages are drawn: every page, for the new finder.
- Part 21, scope (7) tables by tints alone, and part 12, `26.1326.01` p28: `21Ab` and `21Ag`.
- Part 21, the vote table of `ag-zofingen-er`: the cause is found (above), the stage reads p15.
- Part 21, `jorf-20230930-p000` pp. 117, 121, 127, 130, 141: read by the stage; the boxes of column titles with an empty row become tables of one row.
- Part 21, `thinkpython` p225: `21Af` gives the rule; the table itself is read by the reader of text cells today and changes only if the owner decides so after `21Ah`.
- Part 21, the fills of the drawing and white and light tints: `21Ab` reads them itself.
- Part 21, `rowspan` (the wish of the owner of 2026-12-26): `21Ad` builds the field. `24.1391.01` pp. 8 and 9 are read by a reader of today and get their spans only with the decision after `21Ah`.
- Part 9, `SvgDrawingReader::drawnShapes()`: `21Aa`.

Put off, each stays in the list:

- Part 21, the measuring conditions of today's readers and the widths that still decide a kind: after `21Ah`.
- Part 21, scope (5) cells cut by a page break; (6) `FootnoteRowFinder` (no judged table shows the weakness).
- Part 21, `21.1729.02` p12 and tables with lines between their rows only: the step after `21A`.
- Part 21, every point of the header rows and the turned column heads: `21B`.
- Part 12, tables found by content where nothing is drawn; the contents boxes of `bs-budget-2027`; `gr-26.0720.01-bvb-gb` p20; `23.5237.03` p13.
- Part 9, a chart of nothing but filled rectangles inside a ruled grid (`9Cb`): the new stage meets the same weakness (the four bar charts of `26.5190.01`); `bin/corpus grids` lists them.
- After part 21, whether `PlacedImage` becomes public.
- `bl-afp-2027-2030` p258 and the 38 project plans; the text of a cell cut at an edge keeps a space.

## Proof

- `composer check` is green before every commit. Every condition of the rule and of `21Af` and `21Ag` has a test that fails without it, on a real page.
- `bin/corpus run develop HEAD` on the four corpora per task; every changed document is read beside its page by a review subagent; a few pages are looked at in a browser. `bin/corpus diff` does not see spans: the snapshot files are compared with `cmp`.
- Targets on the reference (public stores; the builder states the private ones as numbers):
  - `21Ab`: the library finds the judged grids at the same boxes as the measure; every miss is named.
  - `21Ae`: every judged grid with a table verdict that fulfils the rule becomes a table; the measure expects 72 (text today; 17 more are half a table and wait). By name: `ag-zofingen-er` p15, `bt-drs-19-25160` p8 (both tables), `jorf-20230930-p000` pp. 117, 121 and 201. Of the judged grids with another verdict, those that become tables are listed in the session note for the owner, forms and panels apart; the measure expects 10 (diagrams of `thinkpython`, charts of `26.5190.01`, the figure of `arxiv-resnet`).
  - `21Af`: of the countable whole tables that the stage takes, rows and columns agree with the reader for three quarters or more (the measure expects 38 of 73 by the lines alone and 26 more that lack rows only); none that agrees by the lines alone loses its agreement.
  - `21Ag`: `26.1326.01` pp. 28 and 29, `24.5111.02` p2 and `26.1574.01` p26 are tables; `arxiv-resnet` p4 and `thinkpython` p131 are not.
- The figures to hold of `CLAUDE.md` stay or get better (tables 39/39, exact rows 627/648, cells 9/9, ruled tables of bs-docs 9/9, the figures of `bin/corpus figures`). A loss there is shown to the owner before the task is closed.
- The form pages and `bin/corpus losses` are run and shown.
- Before the release the corpora are compared on the host with poppler 20.11.

## Left to the builder

- Names and places of the new classes; how the grids travel from the drawing reader to the stages (the way of the placed images is the model).
- The exact tolerances of the finder, proven on the reference.
- How a run is cut at an edge when the grids reach the layout after its lines are built.
- The condition of `21Af` that keeps wrapped cells whole.
- How the snapshot records the grids.
- The throwaway finder of the measure (`var/measure-21a/drawing.py`, `structures.py`, on the developer machine only) may be read as a sketch; this document is the specification.

## Calls of the session, not decided by the owner

1. The stage runs after the reader by content too, because that reader makes a third of today's tables in grids.
2. Two additions to decision 1: a fill that covers the page is no cell, and one row must hold text in two cells. Without them 46 of 155 taken grids of the sample are diagrams, page grounds and charts; with them 14 of 115.
3. Decision 5: every page, with no further drawing, because the graphics pass draws every page already. The pages whose rules the readers of today get stay as they are. A document whose graphics pass does not finish in its time is read as today, without any grid of the new finder (all or nothing).
4. "Tints alone" is built as "cells drawn apart", framed or tinted: three documents instead of one.
5. Rows and columns without text are left out of a table.
6. `rowspan` is a new optional key of the raw data in a minor release, schema 2 unchanged. A `colspan` in a body row waits for 5.0.0.
7. Columns from the text inside a drawn column are not built now.
8. Lines across as row borders of tables found by content are a step of their own after `21A`.
9. Whether the new reading takes over the grids of today's readers is put to the owner after `21Ah`, with the comparison.
10. (builder check) The graphic of condition 2 is that of `GridGeometry::holdsAGraphic()`; text that today's reading removes as the text of a graphic is no text of a grid.
11. (builder check) A grid that a table of today touches is not taken in this step, half a table or not: `TableDetector` keeps no lines of its tables, and no share of text draws a safe border between "half" and "whole". It goes with the decision after `21Ah`.
12. (builder check) All or nothing for a graphics pass that does not finish; its real time is measured in `21Ac`.
13. (builder check) No `colspan` in body rows before 5.0.0.
14. (builder check) The sets behind the targets are counted anew with the library in `21Ab`; the figures of this document are what the measure expects.
