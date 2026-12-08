# pdf-reader: part 4 of the table roadmap, page numbers and running headers

Date: 2026-12-07. Status: design agreed in the brainstorming, waiting for review. Context and the other parts: `2026-12-04-table-reading-roadmap-design.md`.

## Goal

Find the page number scheme of a document and remove page numbers and running headers on that basis. A page number is never invented: a section whose scheme is not clear counts as without a scheme.

Release: minor version 1.4.0. `NumberingScheme` is the standard reading (decision of 2026-12-08, after the first plan made it opt-in); `Pattern` is the old reading, kept for semantic versioning and removed in 2.0. The version of the standard profile becomes 2. bs-docs output changes on 12 of 166 documents (only page numbers, running headers and similar lines are removed), the library corpus on 4 of 8.

## 1. Switch in the profile

- New enum `PdfReader\Profile\PageNumberReading` (public API, pinned in `PublicApiTest`): `NumberingScheme` (the default since the decision of 2026-12-08; first it was opt-in) and `Pattern` (the old reading, today's `RunningHeaderRemover`, kept only for semantic versioning, removed in 2.0).
- `Profile` gets a trailing parameter `PageNumberReading $pageNumberReading` (`NumberingScheme` by default, also for a profile built by hand and for the layout reader and the extractor). Since the flip of 2026-12-08 the standard version is `2` and a `Pattern` standard profile gets the suffix `+page-numbers-pattern` (several suffixes are joined with `+`, as with `+columns-measured`); `CacheKey` carries the reading for both values and `FORMAT_VERSION` is 2, so that a `Pattern` and a `NumberingScheme` entry never collide and entries of 1.3.0 are not reused.
- The analysis runs only with `NumberingScheme`. This follows the legacy rule of the roadmap: the old path stays until the new one is proved, and both are removed in schema 2.0.

## 2. The analysis (internal)

`PageNumberAnalysis` runs in the layout reader on the fragments, like `ColumnAnalysis`, and attaches its result to the `PdfLayout`.

- **Candidates:** fragments in the header or footer zone whose digits form a page number in a form of the `Conventions` (`n`, `Seite n/N`, `n/N`, `Seite 040`) or digits with gaps (`1 0`). The zone is the fixed share of the page height of today (12 %); part 5 replaces it by the text frame.
- **Sections:** a run of pages whose candidates share the zone, the side (always the same or alternating left and right) and a constant offset between PDF page and printed number. A restart of the count starts a new section (Finanzkommission: `Seite n/72`, then `n/10`). Pages without a candidate inside a section are allowed (budget report: 8 pages without a number).
- **Spreads:** on a spread (the gutter of `ColumnAnalysis`) each half has its own candidate and its own number.
- **Result per PDF page:** the printed number or numbers and the fragments that carry them, or "none". A section that is not clear (offsets that do not hold, too few candidates) gives "none" for its pages.

## 3. Removal with the numbering scheme

A stage `PageNumberRemover` replaces `RunningHeaderRemover` in a `NumberingScheme` profile (the standard).

- It removes the fragments the analysis marked as page numbers.
- A running header with a page number and a title that changes per chapter ("3.12 Nichtzweckgebundene Positionen 303") is removed whole when all three hold: the line is in the header or footer zone, its number is the expected number of the page, and the rest of the line (digits ignored) recurs on neighbouring pages. Otherwise the line stays. A table of contents entry with the same text fails because its number does not match its page and its title does not recur.
- Lines without a page number are removed by the repetition rule of today (on at least three pages and a quarter of all pages), with one exception: a line that has words and ends or starts in a bare number that no mark names ("Anhang 2", a table of contents entry in the foot) is a page number line to the repetition rule only when the same text, number included, stands on enough pages ("Anhang 2" on every page of a part: exact repetition); a changing number ("Anhang 2", "Anhang 3") does not make it one.
- A footer line that ends in a labelled mark ("Publiziert am 3. Mai auf: grosserrat.bs.ch Seite 1/8") is removed whole: the note is part of the footer, the mark carries the page word, so it cannot be anything else.
- A line that consists of page numbers only is removed: the printed numbers of the halves of a spread, or the printed number and a covered number (the layer of the page before, drawn earlier in the same place and read as `coveredMarks`). A line that holds a covered number and other text stays.
- The page of a block (PDF page and printed page) is kept internally in `FlowItem`; it is not written out before schema 2.0.

## 4. Measure

- **Reference** `tests/Corpus/pages.tsv`: document id, PDF page, expected (the printed number, `-` for none, `a+b` for a spread, where `-` for a half means that half prints no number: `-+1`, `2+-`, `-+-`; the count may start on the right page), note. Claude drafts it from the page images, the user confirms it next to the PDF pages, as with the columns.
- `bin/corpus pages [SNAPSHOT]` prints `pages right: scheme n/N` and the number of header and footer lines that stay in the output. The worker writes `<id>.pages.json` when the layout has an analysis, and `bin/corpus run --pages pattern|numbering-scheme` runs HEAD with that reading (default `numbering-scheme`; BASE follows HEAD unless `--base-pages` names another, so `run X X --base-pages pattern` compares both readings of one state).
- Documents: budget report (offset 2, 8 pages without a number), Finanzkommission (restart), EFD (`n/5`), BVB (spreads), Basel-Landschaft, Zürich.
- Every removed line that is not a bare page number is listed in the report of the tuning and looked at by eye.

## Tests and proof

- Test first. Unit tests: candidates and forms, sections with offset and restart, alternating sides, gaps, spreads, a section that is not clear, the three conditions of the running header with a counter example (table of contents entry), the profile version and cache key, `PublicApiTest`. Fixtures are real pages of the corpus with their source in `tests/fixtures/SOURCES.md` (each under 42 KB).
- Standard reading changed on purpose: bs-docs 12 of 166 documents differ from 1.3.0 and the library corpus 4 of 8, only in removed page numbers, running headers, covered layers, `- n -` numbers and labelled footers; `bin/corpus tables` baseline unchanged.
- `composer check` passes, the PHPStan baseline does not grow.
- Review of the branch by an Opus agent before the release.

## Not in this part

Writing the page into the schema, mapping the table of contents to pages, the appendix of the budget report (not public), text frame and fonts as inputs of the zones (part 5), and every change to the table stages. Old path left standing: `RunningHeaderRemover` as the standard path (removed in schema 2.0).
