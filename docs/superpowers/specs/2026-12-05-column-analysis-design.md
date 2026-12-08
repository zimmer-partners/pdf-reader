# pdf-reader: part 3 of the table roadmap, columns

Date: 2026-12-05. Status: design agreed in the brainstorming of 2026-12-05, waiting for review. Context and the other parts: `2026-12-04-table-reading-roadmap-design.md`.

## Goal

The layout reader cuts a row at a gutter when it takes it for a column of running text. In the financial reports it takes tables for text columns (budget report p. 103, Basel-Landschaft p. 97 and 154, Finanzkommission p. 7, Zürich p. 1) and cuts every row of them; at the same time it knows nothing of double-page spreads. Part 3 measures the columns of a page **before** the lines are built and builds the lines with the measured columns. The standard profile keeps today's reading until the new one is proved.

Release: minor version 1.3.0. bs-docs needs no change; its output stays byte for byte the same.

Scope (decided 2026-12-05): columns only. The page numbering scheme belongs to part 4; margin columns, the body style as an object, gaps and the primitives of the drawing reader belong to part 5. A measure is built when its user can prove it.

## 1. The analysis

`PdfReader\Layout\ColumnAnalysis` (internal) works on the fragments of one page (`TextFragment`, already read by the layout reader) and on document-wide facts, and returns per page a list of **regions** from top to bottom:

| Field | Meaning |
| --- | --- |
| `top`, `bottom` | vertical extent in pixels (the zoom of pdftohtml) |
| `columns` | list of `left`/`right` edges of the columns, from left to right (one entry for `Single`) |
| `kind` | `Single` (no columns), `TextColumns` (running text in n columns), `Table`, `Unclear` |
| `firstRow`, `rowCount` | the rows of the region among the rows of its section (the page, or the half of a spread), built with `FragmentRows::of`; `MeasuredRows` assigns rows to regions by this range, not by coordinates |
| `half` | `null`, or `left`/`right` for the half of a double-page spread the region lies in |
| `spreadGutterX` | the x of the gutter that cut a spread into halves (the same x for the analysis and for `MeasuredRows`); `null` for a page that is no spread |

How it measures:
- **Candidates** come from the criteria of today's `ColumnBandSplitter` (a gutter at least 12 px wide with wide text on both sides, right pieces that start at the same place, no fragment across the gutter, no large vertical gap), but over bands of any number of columns.
- **Document-wide evidence** decides the kind: text columns keep their edges over many pages, table columns change from table to table; the text of a text column is body text (the most frequent font size of the document) that fills its column; the pieces of a table column are narrow and mostly numbers (`AmountText`).
- With too little evidence the kind is `Unclear`: nothing is split there. A region is never guessed.
- **Double-page spreads** (planned in the roadmap): a page is a candidate only when its width is within 5 % of twice the most frequent width among the portrait pages (width < height) of the document; a landscape page of a portrait document (1262 x 892 px next to 892 x 1262 px) is therefore no spread. Of the candidates, a page with a gutter in the middle third through the whole text height (90 % of the rows, at least 12 px) is split into two halves at that gutter; without such a gutter it is not a spread. Each half is measured by itself; reading order is the left half, then the right half. Limit: a document made only of spreads has no portrait page and is not recognised.

All numbers of the heuristics are constants of `ColumnAnalysis` (parameters only when a profile needs them).

## 2. Lines with measured columns

`PopplerXmlLayoutReader` keeps the fragments of a page and builds the lines after the analysis (today `assembleLines` builds them first and `ColumnBandSplitter` cuts the rows). In a region of kind `TextColumns` each row is cut at the measured edges (pieces of the left column first, then the next column), in a spread the left half comes before the right half; in all other regions rows are built as without columns. The rows of a `Table` region stay whole except for narrow notes in its right margin (a footnote number, a tab letter: at most 25 pixels wide and right of the edge where most rows of the table end); they are moved after the table, so that they do not spoil its columns. A wider fragment is a cell and stays. Style, height and footnote markers still come from the fragments of the piece, as today.

`ColumnBandSplitter` stays as it is; the old reading uses it.

## 3. The switch lives in the profile

- New public enum `PdfReader\Profile\ColumnReading` with `Splitter` (today) and `Measured`.
- `Profile` gets `ColumnReading $columnReading = ColumnReading::Splitter` as a new trailing constructor parameter; every `with…` method keeps it. `Profile::standard(Conventions $c = new Conventions(), ColumnReading $r = ColumnReading::Splitter)`. Version `1` stays for the standard profile with defaults; with `Measured` the version is `1+columns-measured` (joined with the conventions fingerprint when both are set), so a cache never mixes the two readings.
- `PdfReader` builds its extractor with the reading of the profile (`PopplerPdfTextExtractor::forLimits($limits)` plus the reading, through a new parameter `ColumnReading`). A passed extractor keeps its own reading.
- `PopplerXmlLayoutReader` takes `ColumnReading` (default `Splitter`).

## 4. Reference and measure for columns

- `tests/Corpus/columns.tsv`: `document id`, `PDF page`, `expected`, `note`, one line per checked page. `expected` is the number of text columns (`1`, `2`, `3`), `table` for a page where a gutter is only a table, `spread 2+2` for a double-page spread of two pages of two columns, and so on. Roughly 40 pages from the 8 documents: CV (pages 1 to 4), BVB (editorial in three columns on a spread, tables, spreads), the synopsis (2 columns read row by row), and the table pages of the financial reports as the counter-test (budget p. 103, BL p. 97 and 154, Finanzkommission p. 7, Zürich p. 1).
- Claude drafts the lines from the page images and the probe, the user confirms them next to the PDF page (as with the reference tables). A line enters the reference only after that.
- The worker `bin/corpus-structure` also writes `<id>.columns.json` per document: for each page the regions of the analysis and, for the comparison, the number of columns of the old splitter on that page (repeated until it splits nothing more, as in the probe of 2026-12-05).
- `bin/corpus columns [SNAPSHOT] [--columns FILE]` compares a snapshot with the reference: per line expected, measured and splitter result, and the summary `pages right: analysis n/N, splitter m/N`.
- `bin/corpus run` gets `--columns measured` (default `splitter`): the worker structures with that reading and the snapshot is named for it. This is the minimum of planned development 11 that this part needs; other profiles stay for part 5.

## Tests and proof

- Test first. Unit tests: the analysis on recorded fragments of real pages (excerpts of the corpus, source in the index): a one-column page, a two-column text page, a table page (`Table`, not split), a three-column page with a narrow side column, a spread, an unclear page (not split); evidence across pages (the same edges on many pages); the reader with `Measured` (rows cut as measured, table rows whole); `ColumnReading` in the profile, its version and the cache key; the options of `bin/corpus`.
- The standard profile is identical before and after: bs-docs 166 documents unchanged, library corpus 8 unchanged, `bin/corpus tables` gives the baseline of part 2.
- **Proof for `Measured`:** `bin/corpus run --columns measured` on both corpora against the standard reading: the analysis matches the column reference on more pages than the splitter; no document loses text lines (`text` guardrail); the changed documents are listed and looked at by eye; the table measure shows whether more numbers land in table cells (the budget report p. 103 and Basel-Landschaft p. 97 are the cases to improve).
- `PublicApiTest` lists `ColumnReading`.

## Not in this part

Margin columns, the body style as an object, gaps, header and footer zones, the page numbering scheme, the primitives of the drawing reader, the new table detection, schema 2.0, other profiles for the corpus than the two readings, and making `Measured` the reading of the standard profile (a separate step after the proof, with its own profile version).
