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

## 5c-7 in three branches (decided 2026-12-14)

| Part | Content |
|---|---|
| 5c-7a | Grouped lists of amounts (zh pages 3, 6, 9): a stage of its own, `TableDetector` and `TableBuilder` stay as they are |
| 5c-7b | Explaining lists: a table (number, amount when there is one, text) only where its numbers go up and are margin numbers of the table before it, also across a page break (bs-budget p35 explains the table of p34) |
| 5c-7c | Account numbers before a label become a column of their own: at least three rows with values start with a number of two to four digits (no year) and a capitalised word; group rows such as "1000 Regierungsrat" stay whole. pdftohtml delivers "30 Personalaufwand" as one text, so only the pattern can tell. The reference `bs-p318-entgelte` is corrected |

`bl-p154-indikatoren` moves to 5c-6: the table ends at a label that wraps under its numbers.

### 5c-7a: grouped lists of amounts

A list is a run of lines of one page, each at most three line pitches below the one before, all starting at one left edge:

- **value row**: two segments, the second an amount that ends on the right edge of the list;
- **group row**: one bold segment;
- **note row**: one segment that is not bold, at most 120 characters, without a sentence end (the notes on indicators);
- a bold line that goes on a bold line above it (close below; hyphenated word, or lower case start) is part of that row;
- the label of an amount that wraps (a line of the same weight close above the value row, going on in the same way) is one value row with it.

A **section heading** is no row, so the list ends there, and `HeadingDetector` reads it as a heading: a line without amount with a section number of one or two digits ("3 Ausgaben", "3.2 Investitionen") or a capital letter ("A. Antrag"), with the rest of its text below; above the first amount also a line with a bookmark of the same text. Account numbers of three or more digits ("2201 Generalsekretariat") are no section numbers: such rows stay rows, as do bookmarked rows between amounts. Numbered entries of a printed table of contents are covered by the number; unnumbered ones make no headings.

It is a list only when it holds at least 5 value rows, at least one place where a group row follows a group or note row (that is what the standard table reading breaks on; two until page 4 of the Zurich budget showed that one is enough), and at least half of its amounts are grouped numbers, zero or a dash, at least 3 of them grouped. It starts at the first group or value row and ends at the last value row, or with the note rows that follow it at row distance (at most 1.4 line pitches) when no line follows them that closely: that would be running text. A legend set apart, or in bold, stays out. Group rows above the first value row belong to it, in the size of the rows. Lines above that end on the right edge of the amounts are its header, one header row of two cells.

The table has two columns (label left, amount right). Its group rows are no headings (`HeadingDetector` leaves them alone, as for tables of text cells), so the outline of the document loses them, as decision 2 wants. Each page is a table of its own.

### 5c-7b: explaining lists

An entry is a number 1 to 99 at the left edge of the list with its text, an amount before the text when there is one, and the continuation lines at the edge of the text. A line without a number that starts with a signed amount at the amount position of the entry (where that is unknown: between the numbers and the text) is a further amount of the entry: a row of its own with an empty number, with its own continuation lines. Further amounts and continuation lines follow at most two line pitches below the line before. The numbers increase from entry to entry.

A run of such lines on one page is a table (number, amount only when a row has one, text; no header row) only when every number is a margin number of a table above it, on the same page or the page before (all these tables count, a table can break at the page end). It needs no margin numbers when it goes on with a list over a page break: the item directly before it, on the page before, is that list, and its first number is the last number of the list plus one.

A run directly below a table on its page holds the footnotes of that table and stays text when a label of the table (any cell but the last of its row) ends in one of its numbers glued to a lower-case letter ("Laufbahnberatungen1"), or when the table is one of values whose last column names none of its numbers (alone or behind a value, "31.6 1") and whose row lines right above, which no table took, name none either; a heading line or a total row that no table took in between is enough to make it a list again.

`TableDetector` can read a part of such a list as a table: three cells per row (number or empty, signed amount, text) or two (signed amount, text). Such a table directly above or below a run on the same page is one table with it, when the numbers go on increasing; the margin and footnote checks still apply to the run. A run can start with further amounts, of an entry before it: it is read only when the item directly before it is that list (on the page before, a list read by this stage or such a table; on its page, such a table). So nothing but the list itself may stand between the two parts (page numbers and running headers are gone by then). The part on the next page is a table of its own.

Margin numbers are the rightmost column when it holds only numbers from 1 to 99, several in one cell allowed ("1,2"), a tab letter allowed. A long cell can wrap into a row without values, which then holds further numbers (",11") or the last digit of one ("1,1" and "0"); it is joined to the cell above. Only a table of values has margin numbers: a row, no header row, with two or more amounts left of that column, so that the page numbers of a printed table of contents are none. One entry is enough. Lists that `TableDetector` already reads as tables stay as they are, apart from the joining above. The stage runs after `TableDetector`.
