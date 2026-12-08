# pdf-reader: part 4 of the table roadmap, page numbers and running headers

Date: 2026-12-08. Status: design agreed in the brainstorming, waiting for review. Context and the other parts: `2026-12-04-table-reading-roadmap-design.md`.

## Goal

Find the page numbering scheme of a document and remove page numbers and running headers on that basis. A page number is never invented: a section whose page numbering scheme is not clear counts as without one.

Release: major version 2.0.0 (decided 2026-12-08). The public class `RunningHeaderRemover` (the pattern reading of 1.0.0 to 1.3.0) is deleted and the page numbering scheme is the only reading, so the standard output changes; this breaks semantic versioning, hence the major. A switch between the two readings existed on this branch for a short time and was never released. Against the tag 1.3.0 the standard profile version becomes 2; bs-docs output changes on 12 of 166 documents (only page numbers, running headers, covered layers, `- n -` numbers and labelled footers are removed), the library corpus on 4 of 8.

## 1. Switch in the profile

- No new public type: the page number analysis and its result (`PageNumberAnalysis`, `PageNumberingScheme` and the value objects around it) and the stage `PageNumberRemover` are `@internal`; `PublicApiTest` no longer lists `RunningHeaderRemover`. `ListDetector` ranks list indentation per page, always.
- The standard profile version is `2` and `CacheKey::FORMAT_VERSION` is 2, so that cached results of release 1.x are not reused; the key holds the column reading for `Measured` only.
- The page number analysis always runs in the layout reader. The old path is gone, because it is not kept in the public API (see the roadmap, row Legacy).

## 2. The analysis (internal)

`PageNumberAnalysis` runs in the layout reader on the fragments, like `ColumnAnalysis`, and attaches its result to the `PdfLayout`.

- **Candidates:** fragments in the header or footer zone whose digits form a page number in a form of the `Conventions` (`n`, `Seite n/N`, `n/N`, `Seite 040`) or digits with gaps (`1 0`). The zone is the fixed share of the page height of today (12 %); part 5 replaces it by the text frame.
- **Sections:** a run of pages whose candidates share the zone, the side (always the same or alternating left and right) and a constant offset between PDF page and printed number. A restart of the count starts a new section (Finanzkommission: `Seite n/72`, then `n/10`). Pages without a candidate inside a section are allowed (budget report: 8 pages without a number).
- **Spreads:** on a spread (the gutter of `ColumnAnalysis`) each half has its own candidate and its own number.
- **Result per PDF page:** the printed number or numbers and the fragments that carry them, or "none". A section that is not clear (offsets that do not hold, too few candidates) gives "none" for its pages.

## 3. Removal with the page numbering scheme

A stage `PageNumberRemover` is the first stage of the standard profile (it replaced `RunningHeaderRemover`, which is deleted).

- It removes the fragments the analysis marked as page numbers.
- A running header with a page number and a title that changes per chapter ("3.12 Nichtzweckgebundene Positionen 303") is removed whole when all three hold: the line is in the header or footer zone, its number is the expected number of the page, and the rest of the line (digits ignored) recurs on neighbouring pages. Otherwise the line stays. A table of contents entry with the same text fails because its number does not match its page and its title does not recur.
- Lines without a page number are removed by the repetition rule of today (on at least three pages and a quarter of all pages), with one exception: a line that has words and ends or starts in a bare number that no mark names ("Anhang 2", a table of contents entry in the foot) is a page number line to the repetition rule only when the same text, number included, stands on enough pages ("Anhang 2" on every page of a part: exact repetition); a changing number ("Anhang 2", "Anhang 3") does not make it one.
- A footer line that ends in a labelled mark ("Publiziert am 3. Mai auf: grosserrat.bs.ch Seite 1/8") is removed whole: the note is part of the footer, the mark carries the page word, so it cannot be anything else.
- A line that consists of page numbers only is removed: the printed numbers of the halves of a spread, or the printed number and a covered number (the layer of the page before, drawn earlier in the same place and read as `coveredMarks`). A line that holds a covered number and other text stays.
- The page of a block (PDF page and printed page) is kept internally in `FlowItem`; it is not written out before schema 2.0.

## 4. Measure

- **Reference** `tests/Corpus/pages.tsv`: document id, PDF page, expected (the printed number, `-` for none, `a+b` for a spread, where `-` for a half means that half prints no number: `-+1`, `2+-`, `-+-`; the count may start on the right page), note. Claude drafts it from the page images, the user confirms it next to the PDF pages, as with the columns.
- `bin/corpus pages [SNAPSHOT]` prints `pages right: n/N` and the number of header and footer lines that stay in the output. The worker writes `<id>.pages.json` when the layout has an analysis; `bin/corpus run` has no option for it (the worker runs every git state with that state's own page number reading, a state without the analysis writes no page files).
- Documents: budget report (offset 2, 8 pages without a number), Finanzkommission (restart), EFD (`n/5`), BVB (spreads), Basel-Landschaft, Zürich.
- Every removed line that is not a bare page number is listed in the report of the tuning and looked at by eye.

## Tests and proof

- Test first. Unit tests: candidates and forms, sections with offset and restart, alternating sides, gaps, spreads, a section that is not clear, the three conditions of the running header with a counter example (table of contents entry), the profile version and cache key, `PublicApiTest`. Fixtures are real pages of the corpus with their source in `tests/fixtures/SOURCES.md` (each under 42 KB).
- Standard reading changed on purpose: bs-docs 12 of 166 documents differ from 1.3.0 and the library corpus 4 of 8, only in removed page numbers, running headers, covered layers, `- n -` numbers and labelled footers; `bin/corpus tables` baseline unchanged.
- `composer check` passes, the PHPStan baseline does not grow.
- Review of the branch by an Opus agent before the release.

## Not in this part

Writing the page into the schema, mapping the table of contents to pages, the appendix of the budget report (not public), text frame and fonts as inputs of the zones (part 5), and every change to the table stages. The old path (`RunningHeaderRemover`) is deleted in this part; no old path is left standing.
