# Part 5c: numeric tables

Roadmap: `2026-12-04-table-reading-roadmap-design.md`. Goal: the tables of amounts of the budget documents are read as data.

## Where we start (develop, 2026-12-14)

`bin/corpus tables`: 12/20 found, 4/20 shapes, 62/391 exact rows (15.9 %), 8 missing numbers. A throwaway experiment with rough versions of steps 2 to 4 gave 16/20, 8/20, 123/391 (31.5 %), 0 missing. It was tuned on the 20 reference tables only and was not run on bs-docs.

## Decisions (2026-12-14)

1. **Margin numbers** (the small numbers beside a row that point to an explanation) are a column of their own in the table of amounts. The column has no header text where the PDF prints none. This replaces the rule of the foundations spec that margin references stay out.
2. **Lists of credits** (zh pages 3, 6, 9) are one table. Their group headings of two levels are rows of it.
3. **Account numbers** before a label ("30 Personalaufwand", "501 Strassen") are a column of their own.
4. **Lists that explain the margin numbers** ("Wichtigste Abweichungen": number, amount, text) are a table of their own below the table of amounts, with the number as first column. A list without amounts (number, text) is read the same way with two columns. Such a list is recognised only where its numbers are margin numbers of the table above, so that an ordinary numbered list stays a list.
5. **Space as thousands separator** belongs to the standard reading. Cells are told apart by the measured gap, never by the grammar of the number ("13 411 136" may be note 13 and 411 136).

## Steps

Each step is one feature branch with its own plan, proved on both corpora, all differences reviewed, and looked at in a browser.

| Step | Content | Causes it removes |
|---|---|---|
| 5c-1 | Reference: make the CSVs follow decisions 1 and 3 and record the source of each change | reference tables that disagree |
| 5c-2 | One column, one anchor: columns whose cells overlap and never share a row are one (`TableBuilder`) | empty columns, shapes |
| 5c-3 | Fragments and segments: drop a second layer of the same text in the same place, split at wide runs of spaces, space as separator inside one cell, split neighbouring numbers at a smaller gap | zh tables, fused narrow columns, missing numbers |
| 5c-4 | End a table at a line that does not fit: footnotes (smaller type), heading rows, a new header, paragraphs; shorten only a candidate with a column of amounts | tables lost whole, footnotes and headings inside bl-afp tables |
| 5c-5 | Headers: several header rows, a spanning header above its first column, fused header fragments split over their columns | header text in the wrong column |
| 5c-6 | Labels that wrap under their numbers; footnote markers inside cells | single rows |
| 5c-7 | Lists of credits with group rows; account number column; the explaining lists of decision 4 | zh pages 3, 6, 9 (153 rows), bl p154 and p164 |

## Risks

- Ending tables earlier creates false tables (a preface in two columns became a table in the experiment). 5c-4 needs counter cases from real pages before any threshold is chosen.
- Merging columns by overlap can join two narrow columns of which one is mostly empty.
- Dropping a second layer must stay limited to the same text within 2 px.
- Rotated text is dropped today, so a rotated table is lost without being measured. Not part of 5c; no reference holds one.

## Proof

`bin/corpus tables` per step; corpus runs on the library corpus and bs-docs; columns, cells, pages and frames references unchanged; `composer check`; a look at changed pages in a browser.
