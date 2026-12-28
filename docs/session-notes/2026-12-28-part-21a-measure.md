# Step 21A: the measure before the design (2026-12-28)

`develop` at `d261ce3` (release 4.7.0), poppler 26.10, the recorded drawings of the four stores. No code of the library changed. The points this measure answers: "Scope of `21A`" and its neighbours in part 21 of `docs/open-points.md`. The design is not written yet: the decisions at the end are the owner's.

## What was measured

- **Every recorded drawing:** 5,504 pages of 247 documents (library 997, general 3,086, bs-docs 1,352, private 69). The measure does not depend on which pages the library asks a drawing for.
- **A reader of its own** (throwaway, Python) takes from each drawing the lines (stroked or thin filled, as the library, but also white ones) and the filled rectangles of every colour, in the order they are painted, so that it knows which fill and which line can be seen. An *edge* is a visible line or a border along which the visible fill colour changes. Edges that meet form one structure. Nothing asks for a share of a height or a width; three tolerances of 1.5 to 3 pt say when two edges are one or meet.
- **Four kinds of structure:** a *grid* (edges that enclose two cells or more), a *box* (one cell), *open lines* (lines that meet and enclose nothing), a *stack* (two or more lines or boxes across, one below the other, with the same left and right end). A lone vertical line is counted and left aside.
- **Today's reading** of the same pages: the library at 4.7.0 read every document as the corpus worker does, and wrote out its blocks with their page, the removed texts, the regions of the layout and the pages it asked a drawing for. A piece of text inside a structure counts as read in a table when a table cell of today holds it. A structure is `table` today when 0.7 of its pieces are, `text` when at most 0.15 are and half stand in other blocks, `lost` when 0.6 are removed or found nowhere, `empty` without text, else `mixed`.
- **A reference by eye.** 431 pages of 124 documents (general 204, bs-docs 156, library 58, private 13), drawn as a sample: every kind of case, at most 8 pages per document and case (1 page per document for the grids that are tables today). Five readers (Fable, high) looked at each page with the structures framed and numbered and wrote per structure what a reader sees (`table`, `table-part`, `table-graphic`, `form`, `chart`, `diagram`, `box`, `boxes`, `furniture`, `picture`, `other`), the rows and columns of a table, its header rows and what sets them apart, and per page the tables without a frame. 1,062 structures: 555 grids, 303 stacks, 119 boxes, 85 open lines.
- The reference of the public stores lies in `docs/session-notes/2026-12-28-part-21a-reference/` (`library.tsv`, `general.tsv`, `bs-docs.tsv`; `box_pt` is left, top, right, bottom in points). The 13 private pages stay out (15 structures: 12 tables or parts, 3 furniture).
- **Limits.** One reader per page, no second reading; 137 verdicts carry `unsure:` (56 of them `table`: contents lists set as tables, grids of one column, empty model tables). The session looked at about ten pages itself. Sideways pages (6, the wage tables of `gav-personalverleih`) have their grid found but their text not placed, because the measure reads the text of pdftohtml. The 36 structures beyond 14 on a page were not framed. One reader looked into the first bytes of the file of marks; no verdict rests on it. The figures for a whole corpus are estimates: the share of each verdict in a document's sample, times the structures of that document.

## What the pages draw

| structure | all | with text | pages |
| --- | --: | --: | --: |
| grid | 2,170 | 2,030 | 1,211 |
| stack | 1,676 | 1,134 | 911 |
| box | 847 | 518 | 594 |
| open lines | 224 | 91 | 74 |
| lone vertical line | 4,034 | 34 | 337 |

- Of the grids 593 are lines only, 1,559 lines and tints, 18 tints only.
- The lone vertical lines are mostly the stems of letters drawn as outlines (`gr-26.0720.01-bvb-gb` p29: 1,271; the bold names of `ag-zofingen-er`).
- Today the library reads 2,288 tables on 1,197 pages. 181 of them, on 129 pages, stand where the page draws no grid, stack or open lines with text: tables found by content alone.

## Grids: today against the reference

Today's reading of all 2,170 grids, and what a reader would call them (estimate from 555 judged grids):

| today | grids | judged | table | form | chart, diagram, picture | box, boxes | furniture |
| --- | --: | --: | --: | --: | --: | --: | --: |
| table | 1,555 | 171 | 1,427 | 51 | 67 | 2 | 8 |
| half table, half text | 94 | 38 | 68 | 0 | 17 | 2 | 7 |
| text | 351 | 206 | 186 | 18 | 51 | 82 | 14 |
| lost | 30 | 23 | 0 | 7 | 21 | 3 | 0 |
| empty | 140 | 117 | 8 | 5 | 123 | 0 | 4 |
| all | 2,170 | 555 | about 1,690 | about 80 | about 280 | about 90 | about 35 |

- **About 1,690 of the 2,170 grids are tables to a reader (78 %).** Today reads about 1,430 of them as tables, about 70 half, about 190 as running text.
- The row `table` is the weakest estimate: one page per document was judged, and a chart whose few labels today's reading puts into a table of the page counts as `table` here (five bar charts of `bl-afp-2027-2030`, the tinted background of the spreads of `gr-26.0720.01-bvb-gb`). Of its 171 judged grids 147 are tables, 16 forms (`irs-f1040`, `jorf-20230930-p000` pp. 59 to 73, `w9`).
- Per corpus, grids read as a table today: library 1,020 of 1,236, bs-docs 325 of 398, general 202 of 522, private 8 of 14.

In the sample (which holds every disputed case and few of the others): 286 of the 555 judged grids are tables (219 whole, 67 a part of one). Today reads 147 of them as tables, 26 half, 107 as text, 6 are empty.

Where the 106 whole tables that are no table today get lost:

| what the layout did on the page | tables | mostly |
| --- | --: | --- |
| found the grid as ruled text cells; the structure refused it | 42 | `jorf-20230930-p000` 19, `bt-drs-19-25160` 7 |
| found no region for it at all | 31 | `rfc9110` 9, `26.0645.01` 7, `24.0805.01` 3 |
| found a region of another kind, without the grid | 19 | `arxiv-resnet` 6, `bs-budget-2027` 4, `bt-drs-19-25160` 3 |
| asked for no drawing of the page | 8 | `bgbl-2020-jstg` 4 |
| found a grid of amounts | 6 | `bl-afp-2027-2030` 4, `arxiv-resnet` 2 |

The first row is point (1) of the scope, the grid that falls between the two readers: `jorf-20230930-p000` p201 is a full grid of 7 rows and 4 columns in the drawing, the layout takes it, and it ends as paragraphs. So do the two tables of `bt-drs-19-25160` p8 and the vote table of `ag-zofingen-er` p15 (28 rows, 6 columns, 168 closed cells; the library reads its 29 row lines and its column lines in pieces of one row, the layout takes a ruled grid without row boundaries between two regions without rules; the cause in the code is not traced).

## What a grid is when it is no table

| verdict of the reader | judged grids | no text in a cell | a row with text in two cells | something curved, slanted or an image inside |
| --- | --: | --: | --: | --: |
| table (whole) | 219 | 2 | 197 | 9 |
| table-part | 67 | 4 | 24 | 16 |
| chart | 109 | 86 | 14 | 12 |
| form | 44 | 5 | 16 | 20 |
| diagram | 33 | 4 | 11 | 17 |
| box | 23 | 0 | 0 | 0 |
| furniture | 23 | 4 | 14 | 6 |
| picture | 19 | 12 | 0 | 14 |
| boxes | 18 | 0 | 6 | 5 |

What a rule on the drawing would take, on the 555 judged grids (286 tables, 269 others):

| rule | tables taken | others taken | which others |
| --- | --: | --: | --- |
| today's reading (`table`) | 147 | 24 | form 16, chart 3, boxes 2, furniture 2, picture 1 |
| every grid | 286 | 269 | |
| a cell holds text | 280 | 156 | form 38, diagram 29, box 23, chart 23, furniture 19, boxes 18, picture 6 |
| a row holds text in two cells | 221 | 61 | |
| half of the cells hold text | 252 | 95 | box 23, form 21, boxes 18, diagram 17, furniture 16 |
| half of the cells hold text, nothing curved or slanted and no image inside | 241 | 70 | box 23, furniture 13, boxes 13, diagram 12, form 9 |
| a cell holds text and the grid draws two columns or more | 205 | 105 | form 30, chart 23, diagram 19, furniture 19, boxes 6, picture 6, box 2 |
| a cell holds text and the grid draws one column | 75 | 51 | box 21, boxes 12, diagram 10, form 8 |

- **Charts fall out by their empty cells** (86 of 109 hold no text; their labels stand outside the plot).
- **A form is drawn like a table.** No sign of the drawing sets the 44 judged forms apart; their cells hold labels and are otherwise empty. Today reads 16 of them as tables already.
- **A framed text with a title band is a grid of two cells** (23 judged as `box`, 18 as `boxes`: the fact sheets of `25.0711.01`, the title cell over a value cell in `jorf-20230930-p000`, the sections of `manual-midea`).
- **A grid of one drawn column is open either way:** 75 judged ones belong to a table, 51 do not (framed texts, panels). The drawing does not tell them apart; the text inside does (decision 2).
- The 65 tables without a row with text in two cells are mostly one column of a table (the white value cells on the tinted spreads of `gr-26.0720.01-bvb-gb`), rows drawn without columns (`rfc9110`), a synopsis whose left column is empty (`24.1692.01`) and true lists of one column in a ruled grid (`bgbl-2020-jstg` pp. 88 to 91).

## The lines give the table, not always its rows and columns

For the 217 whole tables with a count (public stores), the rows and columns that hold text between the lines against the rows and columns the reader counts:

| | tables | mostly |
| --- | --: | --- |
| the lines give every row and column | 112 | |
| rows without a line between them | 72 | the synopses (one drawn cell per column holds several pairs of paragraphs), `jorf-20230930-p000` 15, `arxiv-resnet` 11 |
| columns without a line between them | 49 | `rfc9110` 10 (tinted rows, no column lines), `bl-afp-2027-2030` 8, `24.1692.01` 4 |
| more rows drawn than read | 8 | `bs-budget-2027` (a tinted title band over the header) |

(17 tables lack rows and columns at once and count in both rows.) So the direction "the cells of a table are the rectangles that the lines enclose" gives the whole table for about half of them. For the others the lines give the frame and some of the borders, and the rest stands in the text. `thinkpython` p225 is such a case: 2 drawn rows, 7 to a reader.

Today's tables against the reader, for the 83 judged grids that are one table today: 47 have the reader's rows and columns, 20 have more rows, 10 fewer rows, 10 more columns.

On the pages where the layout finds a grid of amounts today, 35 of 51 judged whole tables have every row and column in their lines; the 16 others are mostly the tables of `arxiv-resnet` (rows without lines), the project plans of `bl-afp-2027-2030` and the title bands of `bs-budget-2027`.

## The conditions of today that measure a cell

On the 286 judged grids that are tables (whole or part), and how many of them today reads as tables:

| the grid has | tables | read today | others (of 269) |
| --- | --: | --: | --: |
| two columns that start less than 150 pixels apart | 154 | 67 (44 %) | 167 |
| a cell narrower than 20 pixels | 34 | 14 (41 %) | 132 |
| a vertical line shorter than 0.6 of its height | 38 | 16 (42 %) | |
| a horizontal line shorter than 0.8 of its width | 70 | 34 (49 %) | |
| none of the four | 128 | 77 (60 %) | |

More than half of the tables have columns closer than 150 pixels, a quarter a line that does not run across (a cell over several rows or columns). No measure sets tables apart from the others: close columns are as common in both. Only the narrow cell is rare in tables (12 %) and common in the others (49 %, the charts).

## Stacks, boxes and open lines

- **Stacks** (303 judged): 26 are a whole table (one with graphics in its cells), 118 a part of one (74 of them in `gr-26.0720.01-bvb-gb` and its twin `26.0720.01`, 17 in `26.1326.01`, 12 in `rsm-ifrs-sme-ar`), 159 something else: underlines and struck text (44 `other`), forms 24, furniture 22, boxes 22, charts 19, diagrams 16. The whole tables: three lines above, below the header and at the foot (`arxiv-attention` pp. 6 and 8, `25.0711.01` p11), a line under every row (`21.1729.02` p12, the contents lists of `bs-budget-2027` pp. 96, 127, 212, `gav-personalverleih`), the timetable. Today reads 6 of the 26 as tables.
- **Boxes** (119 judged): 2 belong to a table; the others are framed texts 57, furniture 18, diagrams 15, pictures 12, charts 11.
- **Open lines** (85 judged): 11 belong to a table; boxes 30, forms 17, pictures 11.

## Tables shown by tints alone (point 7)

- 34 grids and stacks of tints only hold text, on 15 pages of 10 documents. Of the 42 judged (some without text), 16 are the eight columns of one table on two pages: `26.1326.01` pp. 28 and 29, tinted cells with white gaps, rows in two greys in turn (today paragraphs; the lighter grey is one the library does not read). 4 are the column of coloured line numbers of `gr-26.0720.01-bvb-gb` p11, in its two stores. The rest are bars of charts, panels, photographs.
- No reader found a table without a frame that a tint alone shows.
- **White lines and very light tints:** 49 grids have white lines (30 of them `ch-sbb-timetable`, where they cross the tinted bands). 106 grids hold only tints the library does not read today, 633 some; of the 51 judged ones without any read tint 43 are tables, 27 of them read as tables today.

## Which pages are drawn (point 4)

- The layout asks for the drawing of 4,276 of the 5,504 pages. On 2,370 of them the drawing holds no grid, stack, box or open lines.
- 61 pages with a grid are not drawn today (165 grids): 30 are the spreads of `gr-26.0720.01-bvb-gb` in two stores (a spread is never drawn), the others `manual-midea` 6, `slides-cs231n` 5, `bgbl-2020-jstg` 4. Of the 87 judged grids on such pages 36 are tables or parts of one.

## Page breaks (point 5), footnotes (point 6), turned text

- **Page breaks:** 407 times the last grid of a page and the first of the next have the same column lines (33 documents: `bt-drs-19-25160` 116, `bl-afp-2027-2030` 56, the synopses 21 each). In 9 the text of both is one table today. In 85 the grid has no line at the break (a cell is cut); none of those is joined. The count takes two tables of the same build on two pages for a pair, so it is an upper bound.
- **Footnotes:** in 5 grids a piece of text is a footnote block today; of the 3 judged none is a table (furniture and a chart). The known weakness of `FootnoteRowFinder` shows in no judged table.
- **Turned text:** 263 grids stand on 78 pages with rotated words.

## Beside the subject

- **Tables by content where nothing is drawn:** of 30 such pages the readers see a table on 9. On the others today's table is a contents list, side headings beside paragraphs or a numbered list (`ff-de` p5, `thinkpython` p13, `ch-hochdorf-hy23` p4, `26.5251.01` p1).
- **Tables without a frame of the measure:** 23 on 19 of the 431 pages, nearly all without any line: labels and amounts in two aligned columns (`zh-budgetentwurf-2027` p5, `rsm-ifrs-sme-ar`, `press-sika-de` p7).
- **For `21B`:** 189 of the 219 whole tables have header rows (158 one, 30 two, 1 three). What sets them apart: bold 86, a tint of their own 58, another type size 44, a rule of their own 29, centred 23, nothing but place and words 36. 78 are neither bold nor tinted; 28 of those differ in type size.

## Decisions the design needs (the owner's)

1. **Which drawn grids with text are tables.** The rule of 2026-12-26 says the lines decide. By the lines alone a form (about 80 grids), a framed text with a title band and a set of panels (about 90) are grids like a table; charts and pictures fall out by their empty cells.
2. **What happens inside a drawn cell.** For about half of the tables the lines do not draw every row or every column. Either a drawn cell stays one cell (the synopsis page is one row, `thinkpython` p225 two), or the text inside a drawn frame may still be cut into rows and columns by its own lines and gaps, which is a reading by content inside a table that the drawing founded.
3. **Lines across without cells.** A stack is a whole table in 26 of 303 cases. Whether tables with lines between their rows only belong to the recognition by the drawing, or stay with the readers by content and only take the lines as row borders.
4. **Tints alone.** One table of the corpora is shown that way. Whether `21A` founds tables on tints, or only reads a tint border where a line would stand (and reads white lines and light tints).
5. **Which pages are drawn.** Every page (1,228 more than today, and the spreads), or the choice of today.
6. **A table with graphics in its cells** (the project plans of `bl-afp-2027-2030`, the bars of `bs-budget-2027` p23, the traffic lights of `26.1326.01`): 10 judged; the exception of today keeps a grid with a chart in its cells from being a table.

## Left open

- The throwaway scripts, the record of every page and the sheets of the readers lie in `var/measure-21a/` (not in the repository). `var/measure-21a/examples/index.html` shows example pages per decision.
- The points are in `docs/open-points.md`, part 21.
