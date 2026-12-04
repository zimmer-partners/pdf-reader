# pdf-reader: part 1 of the table roadmap, foundations

Date: 2026-12-04. Status: design agreed in the brainstorming, waiting for review. Context and the other parts: `2026-12-04-table-reading-roadmap-design.md`.

## Goal

Prepare the work on tables without changing what the library reads today:

1. large documents can be read and recorded (limits become settings),
2. a profile can do without the two-column splitter,
3. a corpus of public documents with tables exists, and
4. a measure says how well tables are read, against a reference of 20 hand-checked tables.

Release: minor version 1.1.0. bs-docs needs no change; its output stays byte for byte the same.

## 1. Limits become settings

### `PopplerLimits`

A new value object `PdfReader\Poppler\PopplerLimits` (readonly, public API) holds every resource limit of the poppler programs and of the drawing reader. Its defaults are today's values; every limit must be positive (`InvalidArgumentException` otherwise, as in `ReaderSettings`).

| Limit | Default | Today |
| --- | --- | --- |
| `pdfinfo` time / output | 20 s / 100,000 bytes | constants of `PopplerPdfTextExtractor` |
| `pdftotext` time / output | 60 s / 8,000,000 bytes | constructor parameters |
| `pdftohtml` time / output | 30 s / 10,000,000 bytes | constructor parameters |
| `pdfimages` time / output | 10 s / 1,000,000 bytes | constants |
| `pdftocairo` time / output per page | 5 s / 8,000,000 bytes | constant / constructor parameter |
| paths per drawing / path data per drawing | 5,000 / 1,000,000 bytes | constants of `SvgDrawingReader` |

- `ReaderSettings` gets a field `PopplerLimits $popplerLimits = new PopplerLimits()`.
- `PdfReader` builds its `PopplerPdfTextExtractor` from these limits when no extractor is passed. The constructor parameter becomes `?PdfTextExtractor $extractor = null`, which keeps every existing call valid.
- `PopplerPdfTextExtractor` takes `PopplerLimits`, `SvgDrawingReader` takes the two drawing limits. Their existing constructor parameters stay as they are: the extractor is public API.
- The time limits stay bounded by the conversion budget (`TimeBudget::limitFor`), as today.

### The corpus recorder

`PopplerRecorder` has its own fixed limits: at most 60 pages and 1 MB for the image list. It would skip the budget report (368 pages, image list 2.4 MB) and Basel-Landschaft (446 pages) entirely.
- It takes `PopplerLimits` and a page limit.
- `bin/corpus` gets two options for them: `--max-pages N` (default 60, as today) and `--limits FILE`, a JSON object with the fields of `PopplerLimits`.

## 2. The two-column splitter becomes a stage

**Today:** `PopplerXmlLayoutReader` calls `ColumnBandSplitter` on the rows of fragments of every page, before the lines exist. No profile can avoid it.

**Change:**
- The splitter moves to `PdfReader\Structure` as a `StructureStage`. It works on the lines of the draft and their runs, which carry the same positions.
- `Profile::standard()` runs it as its **first** stage, and the layout reader no longer calls it.
- A profile without it uses `withoutStage(...)`. The class name follows A1 and is fixed in the plan; the stage is public API and enters `PublicApiTest`.

**What changes for the stages:**
- The stage must split a line into one line per column piece and keep the reading order: the pieces of the left column first, then the right ones.
- Everything the reader derives per line after the split must give the same result: text, style, footnote markers, the joined runs.
- The plan checks this for each derived value.

**Proof:**
- The corpus of bs-docs (166 documents) gives the same snapshot, text file for text file, before and after.
- The library's unit tests of the reader and the stages stay green.

**Fallback, decided once during the implementation:** If a single document of that corpus changes, the stage is dropped. The splitter then stays in the layout reader with a switch that the profile sets, on by default. A profile can turn it off either way.

The cache key changes with the stage list, so cached documents of the standard profile are rebuilt once. `CacheKey::FORMAT_VERSION` stays.

## 3. Corpus

- **Manifest:** `tests/Corpus/manifest.tsv` (the default of `bin/corpus`, created now). Each document is listed with its public address and its SHA-256. That address is the recorded source of the document.
- **Storage:** PDFs and poppler recordings go to `var/corpus/`, which is ignored.
- **Local folder:** `docs/import/` is added to `.gitignore`. It holds local material such as unpublished documents and notes.

| Id | Document | Address |
| --- | --- | --- |
| `bs-budget-2027` | Budget report Basel-Stadt 2027 (368 pages, LaTeX) | https://media.bs.ch/original_file/8e87be7e2b85ff0c0642d099e76549265c945e3b/budget-2027.pdf |
| `bs-fkom-budget-2027` | Report of the Finanzkommission on the budget 2027, 26.5533.01 (82 pages, Word) | https://grosserrat.bs.ch/dokumente/100413/000000413995.pdf |
| `efd-oecd-qa-2023-04` | EFD, Q&A on the OECD minimum tax, April 2023 (5 pages, Word) | https://www.newsd.admin.ch/newsd/message/attachments/77411.pdf |
| `zh-budgetentwurf-2027` | Zürich, budget draft 2027, appendix 2 (11 pages, InDesign) | https://www.zh.ch/content/dam/zhweb/bilder-dokumente/themen/steuern-finanzen/kantonsfinanzen/konsolidierter-entwicklungs--und-finanzplan/kef/kef-2027/pdf/Budgetentwurf.pdf |
| `bl-afp-2027-2030` | Basel-Landschaft, Aufgaben- und Finanzplan 2027–2030 (446 pages, InDesign) | https://bl-api.webcloud7.ch/politik-und-behorden/direktionen/finanz-und-kirchendirektion/finanzverwaltung/aufgaben-und-finanzplan-1/pdf-afp/afp-2027-2030.pdf/@@download/file/AFP%202027%E2%80%932030.pdf |

Notes on the documents:
- The appendix of the budget report is not public yet and stays out of the corpus.
- The EFD document comes from its address, not from the local copy, which is another PDF build of the same text.
- The user adds more examples later.

## 4. Reference tables and the table measure

### Reference

The reference holds 20 tables, chosen for their variety:
- about 8 from the budget report, 4 from the Finanzkommission, 4 from Basel-Landschaft and 4 from Zürich
- together they cover headers of several rows, headers over several columns, margin references, indented sub-rows, empty cells, dashes for missing values and the minus signs `-`, `–` and trailing `-`

How the reference is written:
- **Files:** each table is `tests/Corpus/tables/<table id>.csv` (UTF-8, RFC 4180). `tests/Corpus/tables/index.tsv` lists for each table: table id, document id, PDF page, number of header rows, and a short description of what it tests.
- **Cell text:** as printed, with whitespace collapsed. A footnote marker in a cell is written `{^n}`, as in the snapshots.
- **Spanning cells:** a header over several columns stands in its first column, the others stay empty. This is the grid that part 5 must deliver; the meaning of the headers comes with schema 2.0.
- **Margin references:** they are not part of the grid and stay out of the reference until schema 2.0 gives them a place.

**Who does what:** Claude drafts each table from `pdftotext -layout` and the page image, and the user confirms or corrects it next to the PDF page. A table enters the reference only after that confirmation. More tables are added only if the new table reading fails on these.

### Measure

The worker `bin/corpus-structure` also writes `<id>.tables.json` for each document: for each table block, its rows with the cell texts and the header mark of each row. A footnote marker is written as `{^n}`. It uses only what `TextBlock` and `TableRow` already offer, so older git states can be measured too.

`bin/corpus tables [SNAPSHOT]` compares a snapshot with the reference. Without a name it takes the head of the last run. For each reference table:

- **found:** among the tables of the same document, the output table that shares the most non-empty cell texts with the reference (counted as a multiset). The reference counts as found when that table shares at least half of them.
- **shape:** after dropping fully empty rows and columns on both sides, the number of rows and columns is the same.
- **exact rows:** a row is exact when it appears in the output table with all its cells, in the same order and with the same number of columns. Rows are matched in order (longest common subsequence). The value is the share of the reference rows that are exact.
- **missing numbers:** the numbers of the reference cells that appear nowhere in the document's snapshot, neither in a cell nor in the text.

The summary gives:
- tables found
- shapes correct
- exact rows over all tables, which is the main figure
- missing numbers

A second snapshot name compares two runs table by table. That is the proof format of part 5.

The first measurement on the standard profile is the baseline. It is recorded in the plan of part 5.

## Tests and proof

- Development is test first. Unit tests cover:
  - `PopplerLimits`: defaults and invalid values
  - that the extractor, the drawing reader and the recorder use the limits (with the existing fakes of the process runner)
  - the splitter stage, moving the cases that cover the splitter through the reader today
  - the table measure: matching, shape, exact rows, missing numbers, and a document without tables
  - the new options of `bin/corpus`
- The fixtures of the measure are excerpts of the reference tables, from real public documents, with their source in the index.
- `composer check` passes, and `PublicApiTest` lists `PopplerLimits` and the splitter stage.
- The bs-docs corpus is identical before and after the splitter move (section 2).
- The library corpus is fetched and recorded with raised limits, and `bin/corpus tables` gives the baseline.

## Not in this part

Not part of this step: the conventions, the layout analysis, page numbers, any change of a table heuristic or of `VectorFigureStage`, the schema, and running the corpus with another profile than the standard one. That last one is needed in part 5, see planned development 11 in CLAUDE.md.
