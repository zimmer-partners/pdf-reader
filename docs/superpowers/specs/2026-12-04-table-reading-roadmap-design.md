# pdf-reader: roadmap for reading tables and other PDF types

Date: 2026-12-04, extended 2026-12-20. Status: parts 1 to 7 are agreed (brainstorming of 2026-12-01 to 2026-12-04) and done up to release 4.4.1; what comes next (stage 2, parts 8 to 20) is planned in the report of the quality review, see "What comes next" at the end. Each part gets its own spec, plan and branch; part 1 is specified in `2026-12-04-foundations-design.md`.

This document is the record of stage 1 (tables, parts 1 to 7). The history of what was built stands in `CLAUDE.md`.

## Goal

Make the library useful beyond the documents of the Grosser Rat: first for financial reports with many complex tables (the budget report of Basel-Stadt 2027 is the trigger), then for other kinds of tables. The aim is **data**: a table is read correctly when every value stands in the right row and column, with its title, unit, headers over several rows and columns, the structure of its rows, the references and footnotes of each row, and the **value of each number** (decision C of the brainstorming: `-5’190.4` becomes −5190.4).

bs-docs stays the first user: the standard profile must keep its output byte for byte until a change is proved better on both corpora.

## Findings that shaped the plan (budget report 2027, poppler 26.10, `develop` at 0b06fb3)

The layout is good: pdftohtml delivers one line per table row and one run per cell with exact positions. The tables are lost afterwards, by three faults that add up. Measured as the share of the 18,534 numbers of the report that land in a table cell:

| Run | Numbers in table cells |
| --- | --- |
| standard profile | 30 % |
| without `ColumnBandSplitter` | 30 % (rows become plausible, 7 to 10 cells instead of 2) |
| and without the margin references | 71 % |
| and without `VectorFigureStage` | 76 % |

1. `ColumnBandSplitter` (inside the layout reader) takes a table for two columns of running text and cuts every row at its second value column.
2. The margin references (small digits right of a row that point to "Wichtigste Abweichungen") stand 9 px from the last column, below the column gap of 12 px; they glue to the last cell, the right edges no longer line up, and `TableBuilder` refuses the whole table.
3. `VectorFigureStage` takes the shaded box of an undetected table for a graphic and removes its numbers (a consequence of 1 and 2: it keeps a box only when detected tables cover 60 % of it).

Remaining after the fixes: headers of several rows that are not bold become body rows, spanning headers ("Abweichungen" over two columns) land in one column, right-aligned numbers of different widths and the dashes of missing values create columns that do not exist, and tables with empty cells, indented sub-rows or headers of several lines are still refused (2,600 numbers in 145 paragraphs).

Other findings: running headers that carry the page number with a title that changes per chapter ("3.12 Nichtzweckgebundene Positionen 303") stay in the text; blocks do not know their page; the image list of the report (2.4 MB) is over the fixed limit of 1 MB, so all figure hints are lost; pages 1 and 368 are over the drawing limit of 8 MB.

Page numbers seen so far (test script of the first session, the most frequent offset between PDF page and a number at the page edge):
- budget report: offset 2 on 360 of 368 pages, found without a given value; the other 8 pages carry no number (PDF 8 to 10 checked by eye)
- report of the Finanzkommission: `Seite n/72` on PDF pages 1 to 72, then a **new count** `Seite n/10` in the co-report of the Bildungs- und Kulturkommission
- EFD: `n/5` on all five pages
- a draft election platform (not public, not in the corpus): the simple method chose a wrong offset, partly because the digits from page 10 on are letter-spaced (`1 0`)

Columns as the current splitter sees them (probe of 2026-12-05: `ColumnBandSplitter` repeated until it splits nothing more, per page; nine pages checked by eye):
- bs-docs corpus: 144 of 166 documents without columns, the rest with 1 to 11 pages of two columns; two documents with apparently three or four
- budget report 199 pages of two and 3 of three, Basel-Landschaft 218 of two, 43 of three and 1 of four, Finanzkommission 5, Zürich 2, EFD none
- most of these in the financial reports are **tables taken for text columns** (budget p. 103, Basel-Landschaft p. 97 and 154, Finanzkommission p. 7, Zürich p. 1)
- real text columns: the annual report of the BVB (26.0720.01), whose PDF pages are **double-page spreads** (two printed pages, two page numbers on one PDF page; an editorial in two text columns with a narrow side column, so three columns); a synopsis of the Grosser Rat (23.5237.03, "Geltendes Recht" next to the proposal), two text columns that are read row by row, like a table; tables of the bs-docs corpus are taken for columns too (26.0720.01 p. 11, 26.0939.01 p. 19)
- so no document of the corpus has more than two columns of running text, but three columns with a side column, spreads and synopses exist, and the analysis must tell them from tables

Open question for part 4 and schema 2.0: paragraphs and tables that run over a page break (which page does the block carry).

Other documents of the corpus show more conventions: the appendix of the budget report writes `1,567,806-` (comma, minus at the end) and `Seite 040`, Zürich writes `–45 587` (space, en dash), and the standard profile finds no table at all in the Zürich document.

## Decisions

| Topic | Decision |
| --- | --- |
| Columns | the layout analysis finds the columns **per region of a page** before the lines are built: their number, their edges and their kind (text column, table, margin column), or "unclear", in which case nothing is split. It uses the whole page and the whole document (text columns keep their edges over many pages, table columns change from table to table) and the body style (a text column is filled with body text, a table column is narrow, numeric, often right-aligned). Order: read the fragments of pdftohtml, measure, build the lines with the measured columns, run the stages (decided 2026-12-05) |
| Pre-analysis | **yes for measuring, no for choosing.** A layout analysis measures the geometry of the document once (text frame, margin columns, column bands per region, body style, gaps, header and footer zones, page numbering scheme) and the stages read it. It does **not** choose stages, their parameters or their order: differences are local (one document is one-column, has margin columns and tables at the same time), a wrong global choice would fail silently for a whole document, and every combination would need its own corpus proof. The recipe stays the explicit, versioned `Profile`; a project that wants to pick profiles automatically does it outside the library |
| Page numbers | the layout analysis finds the page numbering scheme per section (zone, alternating sides, format such as `n`, `Seite n/N`, `Seite 040`, letter-spaced digits, offset to the PDF page, sections that restart the count) or reports that there is none; without a page numbering scheme the detection does not run. A section whose scheme is not clear counts as without one: a page number is never invented |
| Limits | resource limits of the poppler programs and the drawing reader become settings (`PopplerLimits` in `ReaderSettings`); geometric thresholds in pixels are **not** settings, they are derived from the layout analysis; language and document conventions go into a `Conventions` object of the profile; ratios of the heuristics become constructor parameters of the stages only when a profile needs them |
| Components moved out | `ColumnBandSplitter`: not moved into a stage (a stage on finished lines cannot rebuild the style, height and footnote markers the reader derives from the fragments of each column piece); part 3 replaces it by line building that uses the measured columns, the standard profile keeps today's splitter until the new one is proved; `SvgDrawingReader` split into a reader of primitives (lines, rectangles, fills) and the grouping into regions; the Grosser Rat specifics of the standard stages (business number pattern) into `Conventions`. Candidate for later: the footnote marker detection of the layout reader (only when the tables suffer from it) |
| Legacy | (page numbers: the old `RunningHeaderRemover` reading is deleted in release 2.0.0, decided 2026-12-08, without a released switch.) every new reading comes in as a switch of the profile; **it becomes the standard as soon as the review of all its differences on the corpora shows it is semantically and structurally better, not when its results equal the old ones** (revised 2026-12-08: unchanged results across releases are no goal, correctness and consistency are; see CLAUDE.md rules). The old path stays only as long as the public API forces it (semantic versioning) and carries a profile version suffix. **The roadmap removes all old paths again:** at the latest in schema 2.0 (part 6) the old column splitter (`ColumnBandSplitter` as a reading path), `ColumnReading` and the other switches of this kind are deleted, and the standard profile has one reading. Since only the author uses the library at this time, the removal may come earlier, as soon as the new reading is standard and bs-docs is switched; every part ends with a list of the old paths it left standing |
| New table detection | a new stage in a new profile, not a change of `TableDetector`/`TableBuilder`; the standard profile takes it over only when it is better on both corpora |
| Schema | all breaking changes in **one** major version 2.0: table semantics, number values per cell, PDF page and printed page per block |
| Measure | a corpus of public documents with tables and a reference of 20 hand-checked tables; more only if the new table reading fails on them |
| Corpus documents | budget report Basel-Stadt 2027, report of the Finanzkommission on it (26.5533.01), Q&A of the EFD on the OECD minimum tax (April 2023), budget draft 2027 of Zürich, AFP 2027–2030 of Basel-Landschaft, the CV of zimmer.partners (two columns, charts in a loose layout), the annual report of the BVB (26.0720.01) and a synopsis (23.5237.03) of the Grosser Rat (real text columns); more examples from the user later. The appendix of the budget report is not public yet and stays out until it is published |

## Parts

| # | Part | Version | Content |
| --- | --- | --- | --- |
| 1 | Foundations | 1.x | `PopplerLimits` in `ReaderSettings` and in the corpus recorder; corpus manifest; reference tables and the table measure in `bin/corpus` |
| 2 | Conventions | 1.x | `Conventions` of a profile: number format, page words, titles of a table of contents, business number pattern; the standard profile keeps today's values |
| 3 | Layout analysis | 1.x | the layout reader keeps the fragments and builds the lines after the analysis; columns per region (number, edges, kind), double-page spreads, text frame, margin columns, body style, gaps, header and footer zones, page numbering scheme; the drawing reader delivers primitives |
| 4 | Page numbers and running headers | 2.0.0 | uses the page numbering scheme as the only reading (the old pattern reading is deleted, hence the major release); the page of a block is kept internally, not yet written out |
| 5 | New table detection | major or minor by semver: the removal of the public `ColumnReading` makes it a major | **goal (decided 2026-12-08): `ColumnReading::Measured` becomes the standard and the old splitter is deleted at the end of this part, because the measured reading must read text-cell tables (synopses, goals and measures) at least as well as the splitter does; it is judged by review of all differences, not by equal results;** own stage in a new profile; uses the analysis, lines, fills and conventions; delivers today's grid model; **also** text frame, margin columns, body style, gaps and header/footer zones from the frame (they replace the fixed 12 % zone of part 4 and make a heading inside the text frame immune to the removal of running headers) |
| 6 | Schema 2.0 | major (breaking change of the raw data format; `Document::SCHEMA_VERSION` 1 to 2, counted separately from the package version) | table semantics, number values, PDF page and printed page per block (page marks and anchors in HTML and Markdown, text references like "siehe Seite 16" become links by the printed page; decided 2026-12-08); JSON, HTML and Markdown; bs-docs follows; **removal of all old paths** (old splitter, old running header remover, switches like `ColumnReading`) |
| 7 | Small and sparse tables (decided 2026-12-16: no profile of its own, the standard profile reads them; spec `2026-12-16-part-7-small-and-sparse-tables-design.md`) | done, 4.2.0 to 4.4.1 | steps 7-1 to 7-4d: sparse columns, missing values, fused values and cells, ruled grids of amounts, header rows by drawn rules. Round C (other kinds of tables) is taken up by stage 2 below |

Part 5 is built in three sub-parts, in this order (scope from `2026-12-10-text-frame-design.md`; version "by semver at release": a minor while the public API only grows, a major with the removal of the public `ColumnReading`):

| Sub-part | State | Content |
| --- | --- | --- |
| 5a Text frame | done on `feature/text-frame` (2026-12-11) | measured text frame per page (`TextFrameAnalysis`, `TextFrames`, `PageFrame`, `BodyTextStyle`, `FootnoteRowFinder`); running headers, footers and page numbers outside the frame replace the 12 % zone, footnotes at the foot by the footnote area replace the 30 % zone; `bin/corpus frames`; version by semver at release |
| 5b-1 text cell tables | done on `feature/text-cell-tables` (2026-12-11): synopses are read as tables with `Measured` (spec `2026-12-11-text-cell-tables-design.md`) |
| 5b-1b ruled tables | done on `feature/ruled-tables` (2026-12-12): with `Measured`, tables whose cells only drawn lines separate are read from the rules of the page drawings (spec `2026-12-12-ruled-tables-design.md`). Weaknesses: narrow columns are left to the reading of amount tables, grids with a graphic are refused, the line pitch of pages full of such tables can join paragraphs, a drawing over the size limit leaves a document without rules and uncached |
| 5b-2 paragraphs and column headings | done on `feature/page-break-headers` (2026-12-13), both readings: over a page break a paragraph continues only into a line of the size and weight of its last or first line (the first, because a note in the margin can come last on a page); a bold line cut into columns far apart ends at a blank line measured by its own height (example 2) |
| 5b-3 headings | done on `feature/headings` (2026-12-13), both readings: a line that continues the line above (rest of a hyphenated word, next line of a bullet item) is no heading (example 4), and a numbered line that the printed table of contents lists is a heading (example 5); no line inside a table of contents is a heading, and a raised clause number starts a paragraph (spec `2026-12-13-headings-design.md`) |
| 5b `Measured` as standard | done on `feature/measured-standard` (2026-12-13): the measured reading is the only one, the old splitter and `ColumnReading` are deleted (release 3.0.0) | `ColumnReading::Measured` becomes the standard and the old splitter is deleted; synopses as tables (done, 5b-1), a paragraph versus a table header across a page break (example 2, done, 5b-2), footnote "n)" (example 3), title with a hyphen over two lines and headings that are bold only (examples 4 and 5, done, 5b-3); version by semver at release |
| 5c Numeric tables | done, steps 5c-1 to 5c-10 (2026-12-15, releases 3.0.0 to 3.1.0; `2026-12-14-numeric-tables-design.md`) | margin columns and margin footnote numbers, whitespace as thousands separator, and the other weaknesses of the table baseline; version by semver at release |

Reasons for the order: the measure comes first, so that "better" is proved and not guessed; conventions and the analysis come before the parts that use them; page numbers come before tables because they are smaller, test the analysis on a simple case and remove the running headers the tables suffer from; the detection comes before the schema, so that the schema carries what can be detected reliably; one major version takes all breaking changes.

## Examples for part 5 from the review of release 2.0.0 (2026-12-09)

Real cases that part 5 must cover; the same structures occur in many other places of the corpora, so each case stands for a class and gets reference pages:

1. **Synopses as tables:** `23.5237.03` (three columns "Geltendes Recht", "Version Ratschlag", "Antrag der WAK"), `23.5344.03` pages 24 to 28 (two columns) and 34 to 44 (three columns), `24.1692.01` (two columns "Geltendes Recht", "Arbeitsversion (5. Stempel)"): cells of running text, rows aligned, today read across and glued ("... in welcher1 Die Stimmberechtigten ...").
2. **A paragraph must not run over a page break into a table header:** `23.5344.03`, "§ 5k Fonds für Innovation ... Geltendes Recht Version Ratschlag" was one line shorter before the page number "- 41 -" was removed; the removal must not join the text with the column header of the next page.
3. **Footnote "n)" on synopsis pages:** `24.1692.01`, "1) Von der Bundeskanzlei genehmigt am 2. 12. 1994." stays a paragraph (marker "Wahlgesetz 1)" with a space before the bracket, columns woven). **Still open (checked 2026-12-16 on 4.1.0):** the columns are read as a table now, but the note stays a paragraph; footnotes of the form "n)" are not read.
4. **Title over two lines with a hyphen is one element:** `25.2044.01` page 1, "Lea Steinle und Konsorten betreffend «Tempo 30 in der Er-lenstrasse»" is one title or list item, not a paragraph plus the heading "lenstrasse»" (part of the body style and heading detection of part 5).

5. **A numbered heading that is bold only is a heading** (recorded 2026-12-13, part 5b-3): `26.1326.01` page 19, "3.3.3 Herausforderungen und Handlungsbedarf" (also 3.3.1, 3.3.2, 3.3.4) has the size of the body text and a font whose boldness pdftohtml does not report, so it is no heading. Proposed evidence: the printed table of contents lists number and title; the number gives the level.

Weaknesses of 5b-1b noted on 2026-12-13 and left open: the one-line boxes of `26.1326.01` page 19 (VB1, VB3) stay text with their columns mixed; the line pitch measured on what the text cells leave joins the lines above such a box (left as it is, decided 2026-12-13); struck-through words are read as normal text (`24.1692.01` page 17, as before).

## State after stage 1 (release 4.4.1, 2026-12-18)

All parts 1 to 7 are done. Figures on the reference pages: tables 39/39 found, 36/39 shapes, exact rows 627/648 (96.8 %), 0 missing numbers; columns 35/35, cells 9/9, pages 53/53, frames 27/40. The open points of stage 1 are track B below.

## What comes next

Stage 2 (general documents, parts 8 to 20) and the open faults of the existing corpora are planned in **one** document, the report of the quality review: `docs/session-notes/2026-12-19-quality-review-report.md` (German; section 7 is the plan, section 10 the technical notes). This roadmap stays as the record of parts 1 to 7.

One decision of this roadmap is questioned there and still open: "pre-analysis: yes for measuring, no for choosing" against a measured page kind that lets stages stand aside (section 7.2 of the report).
