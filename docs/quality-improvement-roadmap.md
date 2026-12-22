# Quality improvement roadmap

All parts of the library's plan. Stage 1, the table roadmap (parts 1 to 7, `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md`), is finished with release 4.4.1; its parts list their steps instead of improvements of the review. Stage 2 ("general documents") is parts 8 to 20, which carry out the improvements proposed by the quality review.

Sources: the report `docs/session-notes/2026-12-19-quality-review-report.md` (German) with the proposals in §6, the parts in §7.1, the decisions in §7.2 and the technical notes per part in §10. What is still open within a part stands in `docs/open-points.md`. The content of each part is fixed in its own brainstorming.

## The parts

| Part | Name | Improvements | Needs | Status |
| --- | --- | --- | --- | --- |
| 1 | Foundations | - Poppler limits<br>- Table measure | – | done, release 1.1.0 |
| 2 | Conventions | - Number format<br>- Page words | 1 | done, release 1.2.0 |
| 3 | Layout analysis | - Column analysis<br>- Column reference | 2 | done, release 1.3.0 |
| 4 | Page numbers and running headers | - Page numbering<br>- Running headers | 3 | done, release 2.0.0 |
| 5 | New table detection | - 5a: Text frame<br>- 5b: Synopsis tables<br>- 5c: Numeric tables | 4 | done, releases 3.0.0 and 3.1.0 |
| 6 | Schema 2.0 | - 6a: Inline spans<br>- 6b: Page marks<br>- 6c: Table semantics<br>- 6d: Custom kinds | 5 | done, release 4.0.0 (4.1.0: reference rules) |
| 7 | Small and sparse tables | - 7-1: Sparse columns<br>- 7-2: Missing values<br>- 7-3: Fused values<br>- 7-4: Ruled grids | 6 | done, releases 4.2.0 to 4.4.1 |
| 8 | General corpus and loss check | - F1: Loss measure<br>- 3: Loss report | – | done, release 4.5.0 (8a word measure, 8b list of removed text, scan pages and reading report); the reference pages of 8c moved into parts 9 to 16 |
| 9 | Nothing is lost | - 1: Rotated text<br>- 2: Covered text | 8 | next |
| 10 | Characters | - 5: Repaired characters | 8 | open |
| 11 | Measures per page, section and document | - F2: Measures per page<br>- 14: Number format | 8 | open |
| 12 | Line-true fallback and tables without rules | - F3: Line-true fallback<br>- 13: Unruled tables | 11 | open |
| 13 | Columns with indents | - 19: Indented columns | 11 | open |
| 14 | Page furniture | - 6: Running headers<br>- 7: Margin numbers | 11 | open |
| 15 | Text flow | - 8: Hyphenated words<br>- 9: List markers<br>- 16: Paragraph numbers<br>- 20: Footnote markers | 11 | open |
| 16 | Headings and table of contents | - 10: Heading recognition<br>- 11: Contents tables | 11 | open |
| 17 | Scans with OCR | - 4: OCR scans | 8, 12 | open; begun in 8b (scan pages get the plain text of pdftotext) |
| 18 | Sidebars and columns in parts of a page | - 12: Sidebars, blocks | 11, 13 | open |
| 19 | Emphasis and program code | - 21: Running emphasis<br>- 15: Program code | 15 | open; begun in 6c-2 (bold and italic inside table cells) |
| 20 | Page kinds, forms, slides, languages | - 18: Output language<br>- Goals 5, 6: Forms, slides | 11, 12 | open; begun with `Labels` (4.4.0); the decision on page kinds is made here |

## The improvements

F1 to F3 are the foundation (report §6.1), 1 to 21 the single improvements (report §6.2).

| No. | Improvement | Part | Status |
| --- | --- | --- | --- |
| F1 | Second corpus "general" with its own measure (lost words, suspicious forms, reference pages) | 8 | done (reference pages: parts 9 to 16) |
| F2 | Measures per page, section and document | 11 | open |
| F3 | Safety net: report the loss, line-true output where a structure is uncertain | 8, 12 | reporting done (8b); line-true output open (12) |
| 1 | Read rotated text instead of dropping it, watermarks excepted | 9 | open |
| 2 | A detected graphic swallows no running text | 9 | open |
| 3 | Report the fallback and the losses | 8 | done |
| 4 | Read scans with OCR: invisible text, heights from line geometry, words into lines, "holds text" per page, a line-true plain path | 17 | begun (scan pages, 8b) |
| 5 | Repair characters: accents, ligatures, overlapping bold text, raised numbers, letter spacing, soft hyphens, symbol fonts | 10 | open |
| 6 | Running headers and footers with text beside a changing number, page numbers over three digits, short documents, title block on page 1 | 14 | open |
| 7 | Margin and line numbers as a column of their own | 14 | open |
| 8 | Hyphenation without a word list | 15 | open |
| 9 | More list markers, found by repetition at the same indent | 15 | open |
| 10 | Headings: levels from number and type size, "Art. N" with its title, no sentence or amount as heading, colour, centring, underline, document title | 16 | open |
| 11 | Table of contents recognised by its form | 16 | open |
| 12 | Sidebars and blocks side by side: columns for parts of a page | 18 | open |
| 13 | Tables without rules: leader dots as a column gap, else line-true | 12 | open |
| 14 | Number format measured on the document (decimal comma or point) | 11 | open |
| 15 | Program code and monospaced text keep lines and indents | 19 | open |
| 16 | Raised paragraph numbers are no footnote markers | 15 | open |
| 17 | Right-to-left scripts in logical order | – | not planned (other scripts are out of scope) |
| 18 | Output texts in the language of the document, or neutral | 20 | begun (`Labels`, 4.4.0) |
| 19 | Two columns with indents split at the white gutter; footnotes per column | 13 | open |
| 20 | Footnote markers "(¹)" and "1)", found by marker and note matching | 15 | open |
| 21 | Bold and italic in running text | 19 | begun (in table cells, 6c-2) |

## Count

- Parts: 8 of 20 done (1 to 8), 12 open (9 to 20).
- Improvements: 24 (F1 to F3 and 1 to 21). Done: 2 (F1, 3; the reference pages of F1 are carried by parts 9 to 16). Begun: 4 (F3, 4, 18, 21). Open: 17. Not planned: 1 (17).

## Rules for every part

Report §7.3: measure first on the general corpus, prove a suspected cause before the design, new thresholds relative to the measures of part 11, no new German words in the code, correctness is the measure, breaking changes are collected for 5.0.0, the corpus comparison runs on the host with poppler 20.11 before every release.
