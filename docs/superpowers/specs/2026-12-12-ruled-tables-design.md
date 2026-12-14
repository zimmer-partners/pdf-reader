# Part 5b-1b: tables from drawn rules

Follows `2026-12-11-text-cell-tables-design.md`. Active only with `ColumnReading::Measured`, like 5b-1.

## Problem

The cells of some tables of text abut without any vertical gap; only drawn lines separate them (the comparison boxes of 24.1692.01 p8, 17, 18, 21, 22 and 29, the stop tables of 26.0939.01, the boxes "Herausforderungen | Handlungsbedarf" of 26.1326.01). Today they are read as flowing text columns, and their rows cannot be found from the text. Measured on 8 + 166 documents (investigation of 2026-12-12): a text rule ("both columns hold the same line") rests on one document and cuts the rows wrongly; drawn rules separate these tables from interviews, CVs, organisation charts and picture tiles.

## Decisions

- **A ruled grid is the evidence.** A band of `TextColumns` or `Unclear` with a drawn vertical rule in the gutter that covers at least 0.6 of the band height, and at least two horizontal rules that cross both columns over the extent of that rule, is a table of text cells. (Hits of the investigation cover 0.86 to 1.0, non-tables 0 to 0.28.) The thresholds are chosen on this corpus and noted at the constants.
- **The horizontal rules are row boundaries.** In a region that has rules, a row ends at a rule or at a gap in all columns. This also separates the rows of synopsis p11 that only a rule separates.
- **Rules are read for the pages that need them.** The layout reader measures the columns first; the pages with a candidate band (a gutter in a `TextColumns` or `Unclear` region, or a `TextCells` region) need their rules. Only their SVG (`pdftocairo -svg`) is read, under the time budget that the drawings use already. The regions are refined with the rules before the lines are built.
- **All or nothing per document.** If the rules of any needed page cannot be read (timeout, budget, too many paths), no page of the document uses rules. A document is then read as in 5b-1, and never half with and half without rules. The same poppler and the same machine that is fast enough give the same result.
- **`SvgDrawingReader` returns the rules** (horizontal and vertical line segments, thin filled rules and stroked lines, in pdftohtml pixels) in addition to the graphic regions. The graphic regions do not change.
- **Public API unchanged.** New classes `@internal`; `CacheKey::FORMAT_VERSION` and the profile version go up only if the standard reading changes (it does not).

## Not in this part

- p38, 42, 43 and 45 of 24.1692.01: no band arises there at all (the splitter refuses the rows). Building bands from rules is a later step, measured separately.
- The data grid 26.0939.01 p28 (11 columns of codes): it stays refused by `TextCellRows`, and the margin cut of the old table path is not touched.
- Cells with blocks (part 6).

## Risks

- The host of bs-docs runs poppler 20.11; its SVG (older cairo, paint in the style attribute) must be checked on a fixture before the release, or the step is a no-op there.
- A page of map tiles with frames (25.0711.01 p17) could be taken as a grid; Opus reads every difference.

## Proof

Standard reading byte-identical (8 and 166 documents). Reference pages in `tests/Corpus/textcells.tsv`: the six boxes of 24.1692.01, one stop table of 26.0939.01, one box of 26.1326.01, synopsis p11, and counter-cases with rules but no grid (26.0645.01 p42, an interview, a CV). Opus reads every `Measured` difference of the library corpus and of bs-docs; `bin/corpus columns` stays 35/35, the table figures do not get worse.

## Result (2026-12-12, `feature/ruled-tables`)

Standard reading byte-identical against d15e581 (`cmp` of all snapshot files, 8 library and 166 bs-docs documents). Measured: columns 35/35; tables 12/20, 4/20, 62/391, 39 missing numbers (unchanged); library cells 9/9 pages, shapes 7/7, 235/235 (before 7/9, 5/7, 226/235); the reference of ruled tables `tests/Corpus/textcells-bsdocs.tsv` 8/9 pages, tables 8/8, shapes 7/8, 200/426 cells (before 1/9, 6/8, 1/8, 42/426; the page not right is the stop table 26.0939.01 p19, 148/374). Measured differs from d15e581 in the synopsis of the library corpus and in 11 of 166 documents of bs-docs (21.1729.02, 23.5237.03, 23.5344.03, 23.5345.03, 24.0790.02, 24.1692.01, 25.0711.01, 26.0939.01, 26.1253.01, 26.1326.01, 26.1336.01).

Changes of the decisions above, from the implementation and its review:

- A grid takes rows of the candidate regions, and rows of one column right above or below them within its rules when no text crosses a rule; rows of a `Table` region are never taken.
- A grid that holds a graphic (smaller than 0.9 of the grid, at least half of it inside) is refused: the dashboard pages 25.0711.01 p17 and p19.
- A grid with columns closer than 150 pixels is left to the reading of amount tables.
- The header row of a grid needs no rule below it: it is bold, or stands above a bullet list in every column (26.1326.01 sets its titles in a bold font that pdftohtml does not report as bold).
- The line pitch of a region of text cells is measured within each column, and a taller character makes no gap (24.1692.01 p21).
- A document whose rules were not read for a reason that another reading may not meet (a page over its time limit, a used up budget, a program that failed) is not cached. A drawing over the size, path or line limit or a damaged one ends the same way on every reading: that document is cached like any other. A white or tinted stroke is no rule.
- Counter case of the CV: `zp-lebenslauf` p4 is tested with its drawing in a unit test only; the drawing of its page 1 is too large to be read, so the corpus reads no rules for this document. It has underlines and no vertical rule; the counter case with a vertical rule is 26.0645.01 p42.

Known weaknesses:

- 26.1326.01 p19: the header line of the box that stays text is joined with the headings above it. The line pitches are measured on the lines that the text cells leave, here mostly headings. Two other measures were tried and dropped: pitches of the whole layout without text cells change 18 bs-docs and 6 library documents, with a lost title and joined lines among them; the same only for pages with text cells changes 2 and 1, but joins further rows of amount tables in `bl-afp-2027-2030`.
- A ruled table of text with a narrow label column (26.5225.02 p5) is refused by the 150 pixel test.
- 26.0939.01: the stop tables are read by the reading of amount tables with up to 12 columns instead of 11, and as paragraphs where it refuses; the rows are in order.
- The rules budget of 30 seconds is a constant. A drawing over the size limit leaves a document without rules; it is cached like that. Page 1 of `zp-lebenslauf` is over the limit too, but takes about 8 seconds to draw (poppler 26.10), so with the defaults the 5 second page limit stops it first: a shortfall from time, not cached. With `pdftocairoPageTimeoutSeconds: 30` it ends at the size limit and is cached.
- The thresholds were chosen on these two corpora only; poppler 20.11 is covered by a fixture in the older style, not by a run.

## Addendum (2026-12-14): columns beside a rule without a band

The step "building bands from rules" of "Not in this part" is done. Decided 2026-12-13: parallel bilingual text is a table everywhere. A vertical rule with text on both sides makes a grid where rules cross all its columns at least twice, or where the paragraphs of the columns start on the same rows (the measure and thresholds of the column analysis). Columns at least 150 pixels apart, no amounts, no graphic, no text across the rules (a space at the end of a line may reach over one). The pages drawn are those with candidate columns or with three rows of words on both sides of a gutter. Measured before: without horizontal rules the only pages of both corpora whose paragraph starts align are pages 41 to 48 of 26.0645.01 (0.86 to 1.0); no page of flowing text beside a rule exists there, so the counter case is a unit test with made up fragments. The counter case 26.0645.01 p42 above is now a positive one.

The new constants of this addendum: at least 2 rows beside a rule (`MIN_ROWS_OF_TEXT_BESIDE_RULES`); a space at the end of a fragment is at most 0.5 of its height (`SHARE_OF_THE_HEIGHT_OF_A_TRAILING_SPACE`); a page is drawn for text side by side from 3 rows on each side (`TextBesideText::MIN_ROWS_ON_EACH_SIDE`), where a side counts only with two words of at least two letters (`TWO_WORDS_PATTERN`). The alignment and amount measures use the tolerance of 3 pixels of the rules, and the minimum width of 150 pixels is that of the text cells.

A grid of this way takes all rows within its rule except those of amount tables, also rows of text columns: on the two corpora only 26.0645.01 pages 41 to 48 have such rows, and there they are the table of the two languages. Refusing them would undo that reading; the synopses (23.5237.03 among them) take rows of text cells and single columns only.

## Addendum (2026-12-14): cells cut by a page break

A table stays one table per page, but no cell stays cut. The layout reader asks for the drawings of the pages after a grid (a second request with the same time budget; a shortfall there leaves the whole document without rules) and marks the box at the top of the next page whose columns end where those of the grid above end. It holds no graphic and no text across its rules. The region finder gives its first row back to the last row of the table above when a cell plainly goes on: a hyphenated word, no sentence end before a small letter, or a comma where the box has text in that one column only. The first row ends at the first row rule inside the box; where none runs inside it (rows apart by white lines only, as 23.5237.03 pages 15 and 17), at the first paragraph gap, so the further rows keep their pairing. The frame of the box is no rule inside it. A box that is no grid of its own is a table only when the table above ends directly before it in the flow.

Paragraphs of a page where text cell tables took more lines than are left are measured with those lines too (`ParagraphBuilder`), counting only distances of at least one line height; without this, the title blocks above synopses lost their line breaks. Measuring the taken lines on every page cut body text line by line and was dropped.

Result against 2fabd59: 8 of 166 documents of bs-docs and 1 of 8 of the library corpus differ, all rated on the rendered pages; hyphenated words are whole again, and synopsis pages that were loose paragraphs are tables. Reference figures unchanged (tables 12/20, 4/20, 62/391; columns 35/35; pages 53/53; frames 27/40; cells 9/9 and 9/9). Open: a repeated header row on the next page prevents the join; a box without a grid of its own on a third page in a row is not drawn; hyphenated words at the end of other cells (26.5190.01, 25.2064.01 and others) are older than this branch.

