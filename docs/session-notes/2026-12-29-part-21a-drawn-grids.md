# Step 21A: a drawn grid is a table (2026-12-29)

Branch `feature/drawn-grids`, not finished and not released: the owner decides on examples first. Measure: `2026-12-28-part-21a-measure.md`; spec: `docs/superpowers/specs/2026-12-28-part-21a-drawn-grids-design.md`; plan: `docs/superpowers/plans/2026-12-28-part-21a-drawn-grids.md`. `Profile::STANDARD_VERSION` 43, `CacheKey::FORMAT_VERSION` 50, raw data schema 2 (new optional field `rowspan`).

## What was built

- `21Aa`: the walk over a drawing in parts. No reading changes.
- `21Ab`: `DrawnGridFinder` finds the closed grids of a page from its lines and fills; the reference by eye in `tests/Corpus/grids.tsv`, `tests/Corpus/general/grids.tsv`, `tests/Corpus/grids-bsdocs.tsv` and the private store, and the command `bin/corpus grids`. No reading changes.
- `21Ac`: every page is drawn once for the rules and the graphics (`DrawnPagesOfAPdf`); the grids travel in `PdfLayout::$drawnGrids`. When not every page was drawn in time, the document has no grids at all, and the reported sentence says so.
- `21Ad`: `TableCell::$rowspan`, in raw data, HTML, Markdown and plain text.
- `21Ae`: the stage `DrawnGridTableDetector` after the other table stages. It takes a grid that no table touches when text stands side by side in it and no fill lies across a line that runs across. A grid inside a cell of a taken grid is the text of that cell.
- `21Af`: rows from the text where no line is drawn between them. `21Ag`: columns from the text.
- `21Ah`: cells drawn apart, tinted boxes with gaps and no lines.
- `21Ai`: the comparison with the tables of before, `bin/corpus grids --touched`. No reading changes.
- `21Aj`: the review of the branch, one wave of fixes, these records.

## Figures

| `bin/corpus grids` | Library | General | bs-docs | Private |
|---|---|---|---|---|
| Grids of the reference found | 106 of 170 | 183 of 239 | 138 of 156 | 8 of 8 |
| Tables of the new stage in the corpus (2026-12-30) | 42 | 93 | 13 | 0 |

The grids not found are nearly all bars of charts, frames and furniture; every judged table is found. Of the 1,982 grids that the stage is asked about, 1,459 are touched by a table of before, 148 are new tables and 375 are left: 334 have no text side by side, seven are a single row, 30 are the timetable (below), one has a fill across a line, one goes on over a page break, one stands in a cell of that one, and one is a word with lines between its letters.

- Rows and columns as the reference among the 54 taken whole tables: 27 before `21Af`, 29 after. The target of three quarters is missed: 15 tables of `jorf-20230930-p000` lack only an empty second row, which is left out by design; 29 of the other 39 are right.
- Columns as the reference after `21Ag`: 194 of 217 (171 before); of the taken whole tables 50 of 54 (46), of the parts of tables 16 of 16 (10). None was lost.
- `21Ah`: 17 new grids on 13 pages and one new table (26.1326.01 p29, 10x8, every cell right).
- All figures to hold are held. Words lost: general 1,601 to 1,591, bs-docs 551 to 543; since 2026-12-30 bs-docs 567 (eight of them on 25.2044.01, which reads as in 4.7.0 again) and library 243 (239), four words more in each of the five synopses 23.5237.03, 23.5344.03, 23.5345.03, 24.0790.02 and gr-23.5237.03-synopse, and all four are words that `pdftotext` mixes from two columns ("Entlung", "BeHochtechnologieproduktion"). bt-drs-19-25160 goes from 13 to 19, only because `pdftotext` glues words of two columns together.

**Tables of before stay as they are:** in the HTML of all four stores 2,286 of 2,288 tables are identical (247 documents). The other two (26.0541.01, 24.0805.01) got their header row back, which stood above them as a heading. There are 153 tables more (2,288 before, 2,441 now), 148 of them from the new stage.

128 pages in 25 documents read differently (2026-12-30; 204 in 28 when the reviewers read them). Four reviewers read them beside the page (bt-drs-19-25160 32 of 40 better, jorf-20230930-p000 24 of 24, library 43 of 51); no word was lost or doubled. Two readings were worse and are repaired: the note numbers beside a grid (bs-budget-2027 pp. 313, 319) are its last column, as in the tables of the other stages; and the lines in the grids count for the styles of the headings again, so every heading outside a grid is the one of 4.7.0 ("Beilagen", 26.1253.01 p19). Every heading that stays has the level of 4.7.0, in the raw data and in the output.

**Taken though the reference calls them no table:** de-kindergeld-form pp. 1 and 2 (form sections) read well as tables.

## Nothing worse than 4.7.0 (2026-12-30)

The owner merges the step only when no place reads worse than in 4.7.0. Where the reading of a grid is not certain, the page stays as it was. Five readers found what was worse; what was done about it:

- **Levels of headings** are counted as before. In the raw data every heading that stays has the level of 4.7.0. In the output one differs: "3.2.5.4 …" of 24.1391.01 p7 is an `h5` like its siblings and no longer an `h4`, because the false heading above it (a header row) is a table now.
- **A line loses its role only to a table.** The headings, entries of a table of contents and quotes in a grid that becomes no table keep it (`DrawnGridHeadingRestorer`), and a page is measured with the lines that a table took (`StructureDraft::itemsBeforeTheDrawnTables()`), so labels and lists beside a table read as before (bl-afp p176, de-kindergeld-form p1).
- **The table stages of before see a heading in a grid only where it is the header row of their table** (`DrawnGridHeaderRowOpener`). The lines of all headings in the cells were in the flow for them, and `TableDetector` then read table 14 of 21.0412.01 p119 only to its fourth row: with the row "Total", which is set like a heading, the whole table fits no longer, and the shorter try ends at the first wrapped label. Now these stages read the document with and without the lines first, and the headings of a page are opened only when a table gets further rows above its own and nothing else changes. The other headings are opened after them, for the stage of the grids alone (`DrawnGridHeadingOpener`). The four stores read byte for byte as before the change; in 14 long documents of bs-docs outside the recorded corpora (426 tables in 4.7.0) one table differs from 4.7.0, 21.0412.01 p112, which got its header row "OE | Vorhaben | Umsetzung*".
- **A line down that ends beside a text, on no other line, makes the grid no table** (`DrawnGridRefusal::LineEndsBesideText`). It refuses 30 grids, all of `ch-sbb-timetable`, whose pages read as in 4.7.0. No other document loses a table to it.
- **A text over the side of a cell** is cut between the two words at the side (`RunAcrossCells`). The places of the words are estimated from the widths of their letters, not measured: the layout gives a piece of text only its left and right end. In the tables 351 sides lie in a piece of text; all were read, every one is cut between the right words or left whole. By the estimate 95 of them lie between two words, 77 in the gap itself, the others at most 4.4 pixels beside it. A side further from every gap than the gap is wide makes the grid no table (`DrawnGridRefusal::UnclearSideInAText`), because then the estimate tells nothing; no grid of the corpora is refused for it.
- **Paragraphs in a cell** stand on lines of their own (`ParagraphsInCells`), by the signs of the paragraphs outside a table: a blank line, a list marker, a raised number, or a sentence end with room left for the next word. Beside two cells of codes under each other ("Q2", "Q1" and "2026", "2027") as many lines at the same heights are entries too ("Beschluss Landrat", "geplanter Vollzug", bl-afp p296); the first column names the row and stays whole.
- **A cell over the end of a page makes the grid no table** (`DrawnGridRefusal::GoesOnOverAPageBreak`, `DrawnGridContinuation`): both grids have the same columns, nothing stands between them, and the cell plainly goes on. In the corpora this is one place, 25.2044.01 pp. 37 and 38, which read as in 4.7.0. Joining the two cells was built (f45bc48) and taken out again: it lost the text of a third page, joined complete rows ("Total Aufwand | 1 234" and "davon Personal | 300") and left page 38 without its page mark. The page loses its gain (the label beside the text of p37 is woven into it again).
- **A grid with a single row is no table** (`DrawnGridRefusal::SingleRow`, `SingleRowGrid`; it replaces the narrower `HeadOfTextBelow`). A frame around the title and the number of a motion (22.5113.01, 21.5554.01) had become a table, and the documents had lost their title. One row is a table only where something beside its text says so: the grid draws an empty row of the same columns too (26.5305.02 p1, the 20 grids of jorf pp. 126, 127, 130 and 141); a table of another stage stands directly below it, within its sides (24.0790.01 pp. 144 to 150); or two of its cells or more hold several lines, which text would mix line by line, and no text stands directly below (387610 pp. 119 and 123, 390615 p10, the first of bgbl p93). Text again since then: bl-afp pp. 87, 88 (3), 89 and 436, the second of bgbl p93, 24.0790.01 p51 and the same page of 23.5237.02, 23.5344.02 and 23.5345.02, 23.0719.01 p39 (2), 409081 p26. Each is one line of text and reads in the same order as before. The rows of titles on 24.0790.01 pp. 115, 116, 117, 130, 131, 139, 140 and 157 stay text as before.
- **No drawn table takes the title of a document** (`DrawnGridRefusal::BeginsTheDocument`): `TitleExtractor` looks for it in the first paragraph, so no grid with a line down to the end of that paragraph is a table (`BeginningOfADocument` asks the stages that build lists and paragraphs where it ends). Until the review only the first line of the document counted, and a title below a list item was lost to a table (a made-up page). In the corpora no other grid begins a document. The title of every document of the four stores, the long documents and 139 further documents of the site is that of 4.7.0.
- **No drawn table takes a section out of the outline** (`DrawnGridRefusal::HoldsASection`, `NumberedHeadings`): "2.1 Flüssige Mittel" of 380654 p45 had become the first cell of a table, while 2.2 to 2.13 stayed headings. A grid stays text when a cell holds the number of a heading and this number goes on from the numbered heading before the grid, or the one after it goes on from it (2.1 after 2; 2.2 after 2.1). It is the only condition that asks what a text says, because a heading must not leave the outline. Headings inside the grid do not count for each other (the rows of a budget go on like sections), a heading whose number stands above the grid may give its column titles to the table, and "§ 57a" in a synopsis (413288 p8) is no section number. In the four stores, the long documents and both blind samples this refuses one grid, that of p45, whose page reads as in 4.7.0. Three other headings with a number stand in cells there (bt-drs-19-25160 p42, 375322 pp. 44 and 51); they are paragraphs of synopses, fit no heading around them and stay in their tables.
- **A grid whose cell lost a text to a note is no table** (`DrawnGridRefusal::TextTakenOut`): `MarginGlossExtractor` took two cells of the last column of 23.1528.01 p45 for notes in the margin, and the table showed them empty. The draft keeps the lines of these notes now (`StructureDraft::$linesOfMarginNotes`), and they are asked together with those of the footnotes. All tables of the new stage in the four stores and in the long documents were compared with the lines of the layout: no other one lacks a line. Rotated words are another matter: eleven tables (ten of bl-afp, among them p137, and de-kindergeld-form p1) have turned titles that were never lines; they are listed as removed or read as a note, as in 4.7.0. The numbers of notes beside a grid (bs-budget-2027 pp. 313, 319) stay its last column.
- **A grid that joins several rows of its text is no table** (`DrawnGridRefusal::RowsJoinedInACell`, `JoinedGridRows`): two cells or more of a drawn row hold as many lines at the same heights, and a cell over several drawn rows has a line at each of these heights. Such a cell names every row, but it is never cut. In the four stores and the long documents this is one grid, the upper one of 26.1097.01 p51. Since the balance sheet of 410694 p75 a second sign refuses too: two cells or more still hold as many lines of numbers when the text has parted what it can. No grid of the corpora shows it.
- **Lines of amounts in one drawn row are rows** (`WrappedText::hasSeveralCellsOfNumbers()`): 410694 p75 draws lines above and below its totals only and writes an amount and its share in one cell, so the sign "a column of single words" failed, and four labels and four amounts stood in one cell each. Two cells or more with nothing but numbers in every line, none in brackets, are never wrapped text; a range ("01.01.2026 –" with the last day below it) is.
- **An amount stands in its own column** (`NumbersInTheirCells`): on 405350 p9 pdftohtml wrote two amounts as one piece with blanks behind it. `FusedCells` leaves these blanks out of its estimate, so the second amount came to stand in the next column, beside the amount of that column, in two rows. It goes back only into a cell of one row without any text, and only when it reaches over the side by more than 3 pixels, the distance at which two lines of a drawing still meet.
- **A line of dashes is no list item** in a cell of a drawn grid ("- - -", 390615 p8); the readers of 4.7.0 read it as before.
- **A text that leaves the frame makes the grid no table** (`DrawnGridRefusal::TextOverTheFrame`): the tinted parts of a formula (387610 p128), whose "1 -" and "= 0.25" stand outside the tint on the line of the fraction bars. No table of the corpora has a word outside its frame.
- **A word with lines between its letters is a drawing** (`DrawnGridRefusal::TextOverSeveralSides`): the only line of the grid has one piece of text over three cells or more. In the corpora this is the figure of thinkpython p95.
- **A list below a row of a drawn grid** begins with its first marker (`RowsOfDrawnGrids`), only in a grid that a table stage has read a part of and only when the marker stands in one cell alone and a second one of its kind stands further down in that cell (a dash inside a wrapped sentence starts no list): "Personalkosten" on 24.0805.01 p12.
- **A table inside a quote is a part of it** (`TextBlock::asQuote()`): 26.5305.02 p1. It holds where every line of the table is quoted; on uk-act-2023-1 p12 and bt-drs-19-25160 p91 only some are, and these pages did not change.
- **Links from a table of contents** end only when their heading went into a table (`StructureDraft::$openedHeadings`).

**Two blind samples** of documents of the site that nobody had looked at before showed what the corpora do not:

| Sample | Result |
|---|---|
| 139 documents | five kinds of loss found, all repaired (the points on 396709, 410694, 405350, 390615 and 387610 above) |
| 99 documents, 3,069 pages | 39 changed pages: 37 better, 2 slightly worse. One is repaired (380654 p45), the other is in `docs/open-points.md`, part 21 (403780 pp. 74 and 75) |

The conditions on titles, notes and joined rows leave the four stores byte for byte as they were. In the 14 long documents 42 tables of the new stage are text again; 23.1528.01 and 26.1097.01 read as in 4.7.0 throughout.

How it was checked: a tool of the task compared the blocks of all 247 documents with those of 4.7.0. In 18 documents a block is no longer found as it was. All these places were read: they are texts of two columns that 4.7.0 mixed into one paragraph, header rows glued to a heading, and markers that stand in one cell with their text now. Every other difference is on a page with a new or a changed table. One word is written worse than in the running text of 4.7.0: "SIREN du sous-" / "traitant" in one cell each of jorf-20230930-p000 pp. 127 and 141 is "soustraitant". In 4.7.0 the two halves stood several words apart in running text. The parser has no way to learn a hyphen from the rest of the document, and none was built. The list items and headings in the new tables are text of their cells, a list with its markers on lines of its own.

**The independent review of 53ad2b5..c2d13a1** (2026-12-30) looked for faults with made-up pages and found six important ones. None shows on a page of the four stores, the 14 long documents and the two blind samples (499 documents): each repair left all of them byte for byte as they were.

| Finding | Repair |
|---|---|
| A grid refused with all its lines became a table all the same when a heading in a cell was not opened, and the heading stood behind it (29 of 1,500 random pages) | `DrawnGridRefusal::HoldsAHeading`; 0 of 4,500 |
| The title was lost when a list item stood before a grid with the title | `BeginningOfADocument` |
| A grid refused for its place (a single row, the first paragraph, a cell of another table) changed the lists of its page | `DrawnGridRule::isReadInPart()` |
| The rule for lines of dashes also changed the readers of 4.7.0 | it holds for `DrawnGridRows` alone |
| The opener of the header rows asked the whole rule for each of the 635 grids of bl-afp, 1.9 seconds | only for the 4 with a line of a heading in a cell, 0.06 seconds |
| An amount could move beside a label over several rows, and once more when the text gave further columns | `NumbersInTheirCells` moves it once, before the rule and the table read the line |

Of the small points, ranges over two lines are wrapped text now, and a cell over several drawn rows that names several amounts of one column makes the grid no table (`JoinedGridRows`). What stays open is in `docs/open-points.md`, part 21.

## The comparison with poppler 20.11 (2026-12-30, 4.7.0 against 83704b4)

On the host, 205 documents recorded there: the 166 of bs-docs, 14 longer ones of bs-docs (62 to 161 pages, never in the recorded corpus: the fetch skips more than 60 pages), the 8 of the library and 17 of the general corpus, among them those with the most new tables.

- **Tables of 4.7.0:** 2,574, of which 3 changed, each because its header row came back into it (24.0805.01, 26.0541.01, 21.0412.01), as with poppler 26.10. Tables after: 2,779.
- **Text:** no letter lost or doubled in any document.
- **New tables:** byte for byte those of poppler 26.10, but for one cell of manual-midea ("25A" for "≥25A"; 4.7.0 loses the sign there too).
- **Times of a whole conversion:** 21.0412.01 27.9 → 18.0 s, 24.0790.01 35.4 → 22.4 s, 26.0543.01 45.2 → 44.9 s, jorf 74.3 → 72.9 s. The last two reach the time limits in both versions; read that way they lose nothing against 4.7.0 either.

## Times and memory

| | Before | After |
|---|---|---|
| Second pass, bl-afp-2027-2030 | 21.1 s | 4.7 s |
| Second pass, bs-budget-2027 | 20.8 s | 4.7 s |
| Second pass, jorf-20230930-p000 | stopped at page 167 of 233 | 3.5 s, complete |
| Whole conversion, bl-afp-2027-2030, both states at the same time | 47.3 s, 155 MB, 839 tables | 32.3 s, 164 MB, 882 tables |

24.0790.01 does not finish its graphics pass in time (38 s) and is read without grids. All on the developer machine with poppler 26.10; for 20.11 see "The comparison with poppler 20.11".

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
