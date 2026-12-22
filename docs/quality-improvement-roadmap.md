# Quality improvement roadmap

All parts of the library's plan. Stage 1, the table roadmap (parts 1 to 7, `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md`), is finished with release 4.4.1; its parts carry no improvements of the review. Stage 2 ("general documents") is parts 8 to 20, which carry out the improvements proposed by the quality review.

Sources: the report `docs/session-notes/2026-12-19-quality-review-report.md` (German) with the proposals in §6, the parts in §7.1, the decisions in §7.2 and the technical notes per part in §10. What is still open within a part stands in `docs/open-points.md`. The content of each part is fixed in its own brainstorming.

Units of work from part 9 on are named `<part><step><sub-step>-<further>`: part as a number, step as a Latin capital letter, sub-step as a Latin lower-case letter, further division as a Greek letter name (`alpha`, `beta`, `gamma`, ...) after a hyphen, for example `9Ab-gamma` (rule in `CLAUDE.md`).

## The parts

| Part | Name | Improvements | Needs | Release | Status |
| --- | --- | --- | --- | --- | --- |
| 1 | Foundations | – | – | 1.1.0 | done |
| 2 | Conventions | – | 1 | 1.2.0 | done |
| 3 | Layout analysis | – | 2 | 1.3.0 | done |
| 4 | Page numbers and running headers | – | 3 | 2.0.0 | done |
| 5 | New table detection | – | 4 | 3.1.0 | done |
| 6 | Schema 2.0 | – | 5 | 4.0.0 | done |
| 7 | Small and sparse tables | – | 6 | 4.4.1 | done |
| 8 | General corpus and loss check | F1, 3 | – | 4.5.0 | done |
| 9 | Nothing is lost | 1, 2 | 8 | – | ongoing |
| 10 | Characters | 5 | 8 | – | open |
| 11 | Measures per page, section and document | F2, 14 | 8 | – | open |
| 12 | Line-true fallback and tables without rules | F3, 13 | 11 | – | open |
| 13 | Columns with indents | 19 | 11 | – | open |
| 14 | Page furniture | 6, 7 | 11 | – | open |
| 15 | Text flow | 8, 9, 16, 20 | 11 | – | open |
| 16 | Headings and table of contents | 10, 11 | 11 | – | open |
| 17 | Scans with OCR | 4 | 8, 12 | – | open |
| 18 | Sidebars and columns in parts of a page | 12 | 11, 13 | – | open |
| 19 | Emphasis and program code | 21, 15 | 15 | – | open |
| 20 | Page kinds, forms, slides, languages | 18 | 11, 12 | – | open |

## The improvements

F1 to F3 are the foundation (report §6.1), 1 to 21 the single improvements (report §6.2). "Version" is the release that brought the improvement, or its first piece where it is still ongoing.

| No. | Improvement | Part | Version | Status |
| --- | --- | --- | --- | --- |
| F1 | Second corpus "general" with its own measure (lost words, suspicious forms; the reference pages are carried by parts 9 to 16) | 8 | 4.5.0 | done |
| F2 | Measures per page, section and document | 11 | – | open |
| F3 | Safety net: report the loss (part 8), line-true output where a structure is uncertain (part 12) | 8, 12 | 4.5.0 | ongoing |
| 1 | Read rotated text instead of dropping it, watermarks excepted | 9 | – | ongoing |
| 2 | A detected graphic swallows no running text | 9 | – | ongoing |
| 3 | Report the fallback and the losses | 8 | 4.5.0 | done |
| 4 | Read scans with OCR: invisible text, heights from line geometry, words into lines, "holds text" per page, a line-true plain path (scan pages get the plain text since part 8) | 17 | 4.5.0 | ongoing |
| 5 | Repair characters: accents, ligatures, overlapping bold text, raised numbers, letter spacing, soft hyphens, symbol fonts | 10 | – | open |
| 6 | Running headers and footers with text beside a changing number, page numbers over three digits, short documents, title block on page 1 | 14 | – | open |
| 7 | Margin and line numbers as a column of their own | 14 | – | open |
| 8 | Hyphenation without a word list | 15 | – | open |
| 9 | More list markers, found by repetition at the same indent | 15 | – | open |
| 10 | Headings: levels from number and type size, "Art. N" with its title, no sentence or amount as heading, colour, centring, underline, document title | 16 | – | open |
| 11 | Table of contents recognised by its form | 16 | – | open |
| 12 | Sidebars and blocks side by side: columns for parts of a page | 18 | – | open |
| 13 | Tables without rules: leader dots as a column gap, else line-true | 12 | – | open |
| 14 | Number format measured on the document (decimal comma or point) | 11 | – | open |
| 15 | Program code and monospaced text keep lines and indents | 19 | – | open |
| 16 | Raised paragraph numbers are no footnote markers | 15 | – | open |
| 17 | Right-to-left scripts in logical order (not planned: other scripts are out of scope) | – | – | open |
| 18 | Output texts in the language of the document, or neutral (`Labels` since 4.4.0) | 20 | 4.4.0 | ongoing |
| 19 | Two columns with indents split at the white gutter; footnotes per column | 13 | – | open |
| 20 | Footnote markers "(¹)" and "1)", found by marker and note matching | 15 | – | open |
| 21 | Bold and italic in running text (in table cells since 4.0.0) | 19 | 4.0.0 | ongoing |

## Count

- Parts: 8 of 20 done (1 to 8), 1 ongoing (9), 11 open (10 to 20).
- Improvements: 24 (F1 to F3 and 1 to 21). Done: 2 (F1, 3). Ongoing: 6 (F3, 1, 2, 4, 18, 21). Open: 16, of which 17 is not planned.

## Rules for every part

Report §7.3: measure first on the general corpus, prove a suspected cause before the design, new thresholds relative to the measures of part 11, no new German words in the code, correctness is the measure, breaking changes are collected for 5.0.0, the corpus comparison runs on the host with poppler 20.11 before every release.
