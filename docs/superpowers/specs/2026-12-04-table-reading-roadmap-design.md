# pdf-reader: roadmap for reading tables and other PDF types

Date: 2026-12-04, extended 2026-12-20. Status: parts 1 to 7 are agreed (brainstorming of 2026-12-01 to 2026-12-04) and done up to release 4.4.1; parts 8 to 20 ("Stage 2: general documents", below) are **proposed** from the quality review of 2026-12-19/20 and not yet decided: each is confirmed in its own brainstorming before it is built. Each part gets its own spec, plan and branch; part 1 is specified in `2026-12-04-foundations-design.md`.

This document is the one roadmap of the library: stage 1 (tables, parts 1 to 7), stage 2 (general documents, parts 8 to 20) and the open faults of the existing corpora (track B). The history of what was built stands in `CLAUDE.md`.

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

## Stage 2: general documents (proposed 2026-12-20)

### Goal

Read PDFs outside the two corpora in fitting quality (owner's brief `docs/session-notes/2026-12-19-mz-quality-review.md`): other typography and page geometry, other languages, and document kinds such as scans with an OCR layer, forms and slides, without watering down the reading of the bs-docs documents. **Where a structure is ambiguous, readability of the content goes before format.**

### Evidence

The quality review converted 69 PDFs outside the corpora (5 private samples, 64 public documents) and read sampled pages beside the page image and `pdftotext`. Report: `docs/session-notes/2026-12-19-quality-review-report.md` (German, for readers without knowledge of the code; its numbers "Nr. 1" to "Nr. 21" and "F1" to "F3" are named in the parts below). Detail per group with pages, quotes and what is verified or presumed: `docs/session-notes/2026-12-19-quality-review-findings/` (`A-samples`, `B-academic`, `C-legal`, `D-business`, `E-code-inventory`, `F-journals`, `G-minutes`, and `sources-*.tsv` with the URL of each public PDF; 13 URLs of the second round are marked unconfirmed). The downloaded PDFs are not in the repository.

Findings that shape the plan:

1. **The worst faults are missing concepts, not thresholds.** Text over a scan, rotated text, margin and line numbers, code, sidebars, columns with indents, footnote markers of other shapes.
2. **Text is lost silently.** Rotated pages (6 pages of wage tables of the GAV), text replaced by a graphic hint (494 of 954 words of a form, a magazine page), an OCR layer hidden behind a few visible characters (99 % of a 39-page protocol). Nothing is reported.
3. **A detection that fails makes the result worse than no attempt** (a table as word salad in one cell, rows glued into a paragraph). There is no readable middle way.
4. **Fixed forms instead of measured evidence:** a column by its common line start, a footnote marker by its spelling, a heading by bold alone, a table of contents by its title word, hyphenation by a German word list.
5. **Thresholds** (inventory `E-code-inventory.md`): about 311, of which about 69 absolute in pixels (37 harmless tolerances, 28 should scale, 4 should be measured). The same quantity is measured many times (body size in about 9 places, `LinePitches::of` in 9 stages, the usual line width in 4 ways). Slides, US Letter and 8 pt text showed no threshold fault in the sample: a risk, not the main problem.
6. **Language:** French and Italian Swiss acts read as well as the German ones. Language shows in hyphenation, contents titles, number formats (English `26,041` gets the value 26.041), missing-value marks and the labels of the renderers.
7. **Robust and fast:** no crash on 69 documents, about 0.1 s per page.

### Decisions (proposed, to confirm)

| Topic | Proposal |
| --- | --- |
| Second corpus | a corpus "general" of public documents beside the two existing ones, with its own measures; the existing corpora stay the measure for bs-docs. Private samples stay outside the repository (a local third store) |
| First measure | **text completeness**: every word of `pdftotext` (which also reads invisible text) is in the output or reported as left out on purpose (running header, page number). It is checked on all three corpora and in the library itself at the end of a conversion |
| Measures | one set of measures, computed once and read by all stages, **in levels: page, section, document** (decided with the owner 2026-12-20: not one value per document, composite documents would fail). Measured per page with its sample size; consecutive pages whose measures agree form a section (a change of page size or orientation, body size or column model starts a new one); a lookup takes the finest level with enough evidence, else the next coarser one. Regions inside a page (sidebar, box) are a further level later (part 18). The absolute thresholds that should scale and the character limits are expressed in these units |
| Uncertain structure | a region whose structure is not certain is written **line-true**: one line of the original per line, in the order of the original. Never a guessed table, never text dropped |
| Choosing stages | **open, conflicts with the decision "pre-analysis: yes for measuring, no for choosing" above.** The review proposes a kind per page (running text, table page, form, slide, scan) that says which stages run, so that the financial stages run only where they fit. Proposal that keeps the old decision in spirit: the kind is a *measured fact per page* that stages read to stand aside (local, not one global choice per document, and the `Profile` stays the explicit recipe); no automatic choice of profiles. To decide in the brainstorming of part 20, after parts 11 and 12 show how far measures and the line-true fallback carry |
| Language | measure instead of word lists where the document shows it (decimal and thousands sign, the word beside a page number, a table of contents by its shape, hyphenation by the words of the document); small word lists per language stay in `Conventions` as an opt-in; the defaults of `Conventions` do not change for bs-docs without a corpus proof |
| New document kinds | OCR layers: yes, a reading path of its own. Forms: yes, modestly (readable line by line, nothing lost; no field model). Slides: yes, small. Minutes, gazettes, letters, CVs, magazines: no kind of their own, they need the general parts. Timetables and right-to-left scripts: only on demand |
| Public API | stage 2 is additive where it can be; measures arrive as `@internal` members of `PdfLayout` and `StructureDraft` (as the text frames did). A part that changes the raw data (code blocks, emphasis spans in running text are additive; a new `BlockKind` is not) names its version in its spec |
| Proof | as before: corpus comparison before and after on all corpora, every difference reviewed; correctness is the measure, not unchanged output |

### Parts

Order by: what makes everything measurable first, then lost and garbled text (a reader cannot repair it), then the foundation the larger parts need, then bounded reading faults, then the large parts. "Review" names the numbers of the report.

| # | Part | Review | Content | Depends on |
| --- | --- | --- | --- | --- |
| 8 | General corpus and text completeness | F1, Nr. 3 | corpus "general" from the 64 public documents (confirm the unconfirmed URLs first; add a two-column OJ L before 2014 and an A5 brochure if reachable); `bin/corpus` measure of lost words per document and of suspicious shapes (one-word paragraphs, repeated first lines of pages, split accents, letter-spaced words, headings ending in a hyphen); hand-checked reference pages per document kind; the silent fallback to the plain text path and every loss go to the problem reporter | none |
| 9 | Nothing is lost | Nr. 1, 2 | rotated text is read (pages set at 90°: the wage tables of the GAV), a watermark excepted; a graphic region never swallows running text (prove the presumed cause in `VectorFigureStage` first: the Schwyz form, the magazine page) | 8 |
| 10 | Characters | Nr. 5 | combine accents with their letter ("f¨ur"), resolve ligatures, overlapping bold fragments read once ("LLeitsätzeeitsätze", beside `DoubledText`), raised numbers marked (10⁹ is not 109), letter-spaced words joined ("b e s c h l i e s s t"), a soft hyphen at a line end is a hyphenation ("Aus schuss"), icon-font glyphs | 8 |
| 11 | Measures per page, section and document | F2, Nr. 14 | the measures object (starting points: `BodyTextStyle`, `LinePitches`, `DigitWidths`, `TextFrames`, `BodyEdges`, `ParagraphStarts`' usual width) with the level lookup; the stages read it instead of measuring; the 28 scaling thresholds and the character limits in its units; number format (decimal and thousands sign) measured per document and read by the four fixed amount patterns and `CellValueReader` | 8 |
| 12 | Line-true fallback and tables without rules | F3, Nr. 13 | a confidence for table, column and form regions and the line-true output where it is low; the plain text path line-true as well; dotted leaders read as a column gap; failed tables (timetable, IRS 1040 block, invoice lines) become readable lines. Unexplained and to trace first: the full-page ruled roll-call table of Zofingen p15 | 11 |
| 13 | Columns with indents | Nr. 19 | two columns are told by the white lane between them, not by a common line start (Bundesgesetzblatt: grade 1; prove the presumed cause in `ColumnBandFinder` first); footnotes under two columns are read per column | 11 |
| 14 | Page furniture | Nr. 6, 7 | running headers and footers with text beside a changing number ("Drucksache 20/6300 – 12 –", "Texte 10 sur 133", "Chapter K. Title", slide footers), page numbers of more than three digits (Bundesblatt), documents of fewer than three pages, a repeated title block stays on the first page; margin numbers and line numbers (court decisions, US bills) are a column of their own and leave the sentence; folio numbers | 11 |
| 15 | Text flow | Nr. 8, 9, 16, 20 | hyphenation without a word list (a word is joined when the document also holds it unbroken, else the hyphen stays; web addresses stay whole); list markers by repetition at one indent ("·", drawn bullets, "(a)", "(i)"); raised paragraph numbers of acts are no footnote markers; footnote markers "(¹)" and "n)" by the match of marker and note (example 3 of part 5) | 11 |
| 16 | OCR text layers | Nr. 4 | read invisible text (`pdftohtml -hidden`), heights from the line geometry (the OCR heights are about a third; `MAX_UNREADABLE_HEIGHT` drops them), words joined to lines before the column analysis, the "holds text" check per page (Payerne), style-based rules off. Three of five samples and three of twelve minutes are such scans | 8, 12 |
| 17 | Headings and contents | Nr. 10, 11 | levels from number and type step; "Art. N" joined with its title; no heading from a row with an amount or beside a table, none from a whole bold sentence (decisions and vote results in minutes) or a speaker line at the level of the agenda items; colour, centring and underline as evidence; run-in headings; the document title; a table of contents by its shape (entries, leaders, page number at the right), wrapped entries | 11 |
| 18 | Local columns and sidebars | Nr. 12 | columns for a part of a page (CV sidebar, letterhead, magazine box, signature block, form title block); text inside vector figures stays out of the body; measures per region | 11, 13 |
| 19 | Emphasis and code | Nr. 21, 15 | bold and italic spans in running text (today only in cells), so that a project can mark speaker turns and decisions with custom kinds; monospaced blocks keep their lines and indentation (a block kind or a flag: schema question for the spec) | 15 |
| 20 | Page kinds, forms, slides, languages | goal 5 and 6, Nr. 17, 18 | the decision on choosing stages (see decisions); forms line by line with check boxes and label/value pairs apart; slides: first large line is the title; the financial stages as a set that stands aside on other pages; labels of the renderers by document language or neutral; right-to-left lines in logical order (on demand) | 11, 12 |

Not in stage 2 unless a project needs it: a field model of forms, timetables as tables, speaker-turn and decision block kinds in the library (a project profile can add them after part 19).

### Rules for every part of stage 2

- Start with the measure: the part first shows its fault as a figure on the general corpus (part 8), then changes the reading.
- A presumed cause is proved on the page before a design is written (named above for parts 9, 12 and 13).
- A shared rule (parts 14, 15, 17, 18) is the risk for bs-docs: the corpus comparison on both existing corpora decides, every difference is reviewed.
- New constants are relative to the measures of part 11; a new absolute value in pixels needs a reason in its docblock.
- No new German word in the code outside `Conventions` and `Labels`.

## Track B: open faults of the existing corpora

The list of 2026-12-18 (`docs/session-notes/2026-12-18-open-faults.md`, priorities Must to Want) stays valid and runs beside stage 2. Where a part of stage 2 covers a point, it is done there:

| Open point | Taken up by |
| --- | --- |
| contents boxes of the chapter pages of bs-budget are paragraphs, not one table (a reader of ruled lists) | part 12 or its own step |
| explaining lists of bl-afp that stay paragraphs (about 75), bl-afp p183 label rests, "F 2030 B", single rows of the reference tables | own steps (tables of amounts) |
| footnotes "n)" (24.1692.01), marker lists and exponents in one fragment (bvb p24) | part 15 and part 10 |
| margin notes on the left with single lines, tuned on two corpora | part 18 |
| chart axes and labels as paragraphs or tables (bl-afp, bs-budget p22) | part 18 |
| caption glued to its paragraph (26.5190.01) | part 17 |
| frames right on 27/40 reference pages | part 11 |
| long methods (`TableBuilder::buildWithPlacedRows`, `TableDetector`, `HeadingDetector`, `FootnoteExtractor`), PHPStan baseline of 8 | with the part that touches the class (parts 11, 15, 17) |
| HTML of some pages not looked at in a browser | with the next release |

