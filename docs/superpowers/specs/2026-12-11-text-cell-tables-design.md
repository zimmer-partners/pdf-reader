# Part 5b-1: text cell tables (synopses) as tables

Part of the table roadmap (`2026-12-04-table-reading-roadmap-design.md`), part 5b. Parts of 5b in order: 5b-1 text cell tables (this spec), 5b-2 a paragraph versus a table header across a page break, 5b-3 a title with a hyphen over two lines, 5b-4 `ColumnReading::Measured` becomes the standard and the old splitter is deleted. Each part has its own branch and its own reference pages. The footnote "n)" of the synopsis pages (example 3) follows in this part only if it results from the table reading, otherwise as its own point afterwards.

## Problem

A synopsis (two or three columns "Geltendes Recht", "Version Ratschlag", "Antrag der WAK") puts paragraphs side by side that belong together: the paragraphs at the same height are the cells of one row. Today the standard reading glues the lines across the columns ("... in welcher1 Die Stimmberechtigten ..."); the splitter reads the page column by column and loses the relation between the cells. `TableDetector` looks for lines with amounts (`TableLine::isTabular`) and cannot find these tables.

## Decisions

- **Two cases, one decision in the layout layer.** Text that flows from one column into the next stays continuous text, read column by column. A page region whose columns start their paragraphs on the same rows is a text cell table. The decision exists today as a measure of the column analysis (`RowStartAlignment`, a helper of `ColumnAnalysis`); it stays in the layout layer (`Measured`) and gets a result type that says "flowing" or "cells".
- **A new stage builds the table:** `TextCellTableDetector` (`@internal`, `PdfReader\Structure`), next to `TableDetector`. The amount detection and `TableBuilder` stay as they are. Where the layout says "cells", the new stage builds the table; elsewhere it does nothing.
- **Columns stay columns.** Every column of the synopsis is a column of the table; the cells of one row are the paragraphs at the same height.
- **Rows.** A row ends where all columns have a gap at the same time (a gap of more than 1.5 pitches that is also more than 0.6 line heights larger than the pitch). Rule lines are no boundary: a row that only a rule separates from the one above (p. 11 of the synopsis) is not found; this is a known limit. A column may have an empty cell in a row (a new paragraph without text in the old law). If the rows cannot be told apart clearly, the region is not made a table and stays as it is read today: the failure is "as before", not "a wrong table".
- **Cell content is text.** The paragraphs of a cell are separated by a line break (HTML and Markdown already write it as a break). Schema 1 stays unchanged (`Document::SCHEMA_VERSION` stays), no renderer changes. Cells that hold blocks (paragraphs, lists) are part 6 (schema 2.0, a major).
- **Header row.** The column titles are the header row of the table. They repeat on every page; on a following page they are the header row of the continuation (a table never continues over a page break, as today: it becomes one table per page).
- **Public API unchanged**, all new classes `@internal`; the standard profile version and `CacheKey::FORMAT_VERSION` go up by one; release by semver (minor).

## Proof

- New reference pages from the three cases of the roadmap (23.5237.03, 23.5344.03, 24.1692.01) and the synopsis pages in the library corpus (`gr-23.5237.03-synopse`, pages 25 and 36 are in `tests/Corpus/columns.tsv`), each recorded in `tests/Corpus/` with a note; fixtures only from public documents, sources in `tests/fixtures/SOURCES.md`.
- The table measure (`bin/corpus tables`) for the table baseline must not get worse; a new measure for text cell tables counts rows, cells and glued cells on the reference pages.
- The comparison with the splitter follows the rule of CLAUDE.md: better semantics weigh more than agreement with the splitter.
- All differences against 2.1.0 (library corpus and the 166 documents of bs-docs) are read by Opus; the confidential budget appendix of bs-docs never enters the corpus or the fixtures.

## Not in this part

- Numeric tables, margin columns (5c), the paragraph versus table header across a page break (5b-2), the title with a hyphen (5b-3), `Measured` as the standard and the removal of the splitter (5b-4).
- Cells with blocks (part 6).

## Result (2026-12-11, `feature/text-cell-tables`)

Standard reading unchanged against cbb7368 (0 of 8 library documents, 0 of 166 of bs-docs). `bin/corpus cells` (Measured): 7/9 pages right, tables found 7/7, shapes 5/7, cells 226/235 (p11: the row that only a rule separates is missing; p26: the band ends early at row 602, the rest of the page is a Single region). Columns 35/35; tables (Measured) 12/20, 4/20, 62/391, 39 missing numbers. Measured differs in the synopsis of the library corpus and in 8 of 166 documents of bs-docs (four are the same synopsis PDF, three more synopses or comparison texts, one bilingual two-column text).

Known weaknesses: the thresholds (0.6 line heights, 0.8 share of one column, 150 px between columns, 20 px gutter overlap, bold title row, 3 pitches to the title) were tuned on these documents only; footnotes at the foot of a synopsis page (p. 44) are not read into the cells; 24.1692.01 p. 38 and the small comparison boxes are not found by the column analysis (the band has too few paragraph starts); the data grid of 26.0939.01 p. 28 is classified as text cells and only refused by TextCellRows (as a Table the margin cut would lose its narrow cells); the taxi tables of 26.5225.02 are refused (p. 2: pdftohtml delivers two cells as one fragment; p. 5: the cells hold hyphen lists, which the bullet rule refuses).
