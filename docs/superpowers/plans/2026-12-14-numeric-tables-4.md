# Numeric tables, step 5c-4 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A table ends where it ends in the PDF: what follows or precedes it is neither taken into it nor makes it refused.

**Architecture:** `TableDetector::candidateAt` stops a candidate at lines that do not belong to a table of values; a refused candidate with a column of amounts is shortened from its end.

**Tech Stack:** PHP 8.4, PHPUnit, `bin/corpus`.

Spec: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`. Branch: `git flow feature start table-ends`. Each task: failing test first with lines from the real page named (also in `tests/fixtures/SOURCES.md`), `composer check`, its own commit. Baseline: 13/20 found, 10/20 shapes, 146/391 exact rows, 0 missing numbers.

---

### Task 1: collect the cases

- [ ] From snapshots of develop, list with page and first line: every table of both corpora that holds a footnote text, a heading, a second header or running text; every reference table that is not found or starts or ends wrong (fkom p43 and p50, bl p164, bl p135 and p93). These are the test pages.
- [ ] List counter cases that must stay as they are: the two column preface of bs-budget ("VORWORT"), a table with group titles, a table with a label wrapped over two lines, a table with a total row set bold, a table whose footnote markers stand in a margin column.

### Task 2: a candidate stops at what is not a row

In `candidateAt`, stop before a line (tabular or not) when, after at least three rows:

- [ ] it is set in clearly smaller type than the rows above and starts with a footnote number (footnote texts under a table; bl-afp p342, p357, p379);
- [ ] it is a heading: larger or set apart in weight and size from the rows, alone on its line, followed by a header row (bl-afp p162 "DETAILS TRANSFERAUFWAND", p135);
- [ ] it is a header row of another table: all labels, no values, with its labels at other positions than the header of this candidate (the test of the header guard of 5c-2 is the same question; share it).

The thresholds come from the test pages and the counter cases, named constants, stated in the docblock. A group title inside a table (bold, followed by rows that line up) does not stop it.

- [ ] Commit `Fix: end a table before footnotes, headings and the next header`

### Task 3: a refused candidate is shortened

- [ ] When the builder refuses a candidate, drop its last row line (with its continuation lines) and try again, only while the remaining lines hold a column of amounts and at least three rows. Accept a shortened table only when it has a column of amounts.
- [ ] Guard: a shortened table must not cut a sentence: refuse it when the first line left out continues the last cell (lower case or hyphen).
- [ ] The retry is bounded by the lines of one page.
- [ ] Commit `Fix: keep the table above a line that does not fit its columns`

### Task 4: proof

- [ ] `bin/corpus tables` (rough experiment: 2 more tables found); columns, cells, ruled tables, pages, frames unchanged.
- [ ] Both corpus runs. Count the new and the vanished tables per document. Read every new table of bs-docs and at least 40 spread over bl-afp and bs-budget beside their pages; a false table (text, preface, list) is a bug, not a known limit, until the guard fails on principle — then report with the numbers.
- [ ] No word lost. Two changed documents as HTML.
- [ ] Profile version and `CacheKey::FORMAT_VERSION` to 8. Status paragraph in `CLAUDE.md`; commit `Docs: record step 5c-4`.
