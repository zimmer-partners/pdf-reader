# Open faults after release 4.4.0 and the contents box fix (2026-12-18)

State: `develop` after `bugfix/bvd-contents-split` (profile 33, `CacheKey::FORMAT_VERSION` 38). Figures: tables 39/39 found,
36/39 shapes, exact rows 627/648, 0 missing numbers; columns 35/35, cells 9/9, pages 53/53, frames 27/40.

Fixed with the branch: the contents box of the BVD chapter page of bs-budget (p96) was torn into paragraph, table, margin
note and paragraph and its last entry was glued to the preface. Now every entry is a paragraph of its own and "VORWORT"
stands before the preface (`BodyEdges` takes the edges of the nearest page that agrees; `ParagraphStarts` ends a paragraph
at a row of three or more far apart runs that ends in a bare number, not a year, unless the next line is the wrapped rest of
the label: `WrappedLabel`, shared with `TableDetector`).

| Priority | Code / page | Short description | Risk |
|---|---|---|---|
| Must | bs-budget p96 and 10 more chapter pages | Contents boxes are single paragraphs, one per entry, not one table (needs a reader of ruled lists) | Medium |
| Should | bl-afp p183 | Three rests ("Säule", "Vorjahre", "Personen") of the tax table are torn off their rows (indent of the 8-digit account number) | Low |
| Should | bl-afp, about 75 lists (p165, p315, bs-budget p319 ...) | Explaining lists stay paragraphs because no table takes their numbers; counting the numbers would turn footnotes with margin markers into tables (bs-budget p340, p358) | Medium |
| Should | bl-afp, 46 tables | "F 2030 B" stays one header label (no margin column takes the letter) | Low |
| Should | zh p1 | Overview read as paragraph (9/24 rows); its marker line is as large as the note, a law has the same shape | Medium |
| Should | bl p141 transfer, bs p80 exhibitions, bl p431, bl p168, zh p3, zh p9 | One row each of the reference tables differs (fusion or wrap) | Low |
| Should | 26.5190.01 | The caption "Abb. 2" is glued to the paragraph below it where a margin note stands beside it | Low |
| Could | margin notes, left | Pages with only single-line notes stay woven (conservative, so that glossaries and forms are not read as notes) | Medium |
| Could | margin notes, left | The left rules are tuned on two corpora only; a glossary with wrapped labels would read as notes | Medium |
| Could | bs-budget p22 | A waterfall chart stays one table with empty columns | Low |
| Could | bs-budget p242 | Unit column in the label (poppler fuses the "%" into the label fragment) | Low |
| Could | bl-afp p258 | Gantt chart, not a table; only the figure hint stays | Low |
| Could | bvb p24 | "Gebäude1, 2" and "CO2" in one fragment; marker list and exponent cannot be told apart | Low |
| Could | bl-afp p410, p201, p251 | A second code or a year range at the end of a label (geometry cannot tell it from "2025-2028") | Low |
| Could | bl-afp charts (before p100) | Axis labels as paragraphs ("100 90 95 83 ...") | Low |
| Want | browser | HTML of bl-afp p40, bs-budget p14 and the BVD contents box not looked at in a browser | Low |
| Want | `TableBuilder::buildWithPlacedRows` | Seven parameters, about 110 lines, no mechanical seam; also long methods in `TableDetector`, `HeadingDetector`, `FootnoteExtractor` | Medium |
| Want | PHPStan baseline | 8 entries left (documented in CLAUDE.md) | Low |
| Want | `ParagraphStarts::find` | The grid is stripped from the result by a map, no value object | Low |
| Want | git | Early commits have the trailers in the subject line; an old stash of `bugfix/renderer-review` | Low |
| Want | bs-docs | README and release notes for the new library version | Low |
