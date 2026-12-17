# Ruled grids of amounts, stage 1 (part 7, step 7-4b)

Approved on 2026-12-17.

## Problem

bl-afp prints wide tables as complete grids of drawn lines. The largest is the appendix "Ausgabenbewilligungen" (PDF pages 405 to 419, 13 columns); the holdings table before it (PDF pages 402 to 404) and the investment programme after it are ruled too. (The handover note of 7-4a gave the printed page numbers 403 to 418.)

The rules of these tables are not read: the pages have no column candidate, and `RuledGridRefiner` refuses tables of amounts. Today the appendix becomes tables of 4 to 11 columns: empty year columns are dropped, so an amount can no longer be assigned to its year; header rows and many rows stay paragraphs; pdftohtml joins texts across column lines ("LRV LRB Auftrag").

## Decision

Where a grid is complete, the drawn lines give the cells, also for amounts. This replaces the heuristic reading in two stages:

- **Stage 1 (this spec):** grids of at least 12 columns, with the whole reading path.
- **Stage 2:** all other complete grids (the standard finance tables, many of them read right today), with a review of every difference. The limit of 12 columns is deleted then.

Rejected: rules as column edges only (rows stay estimated, more special cases), and cutting texts at rules only (empty columns still dropped).

## Measure (library corpus, approximate, by word positions)

| Document | pages with rules | of them complete grid |
|---|---|---|
| bl-afp | 198 | 142 |
| bs-budget | 189 | 27 |
| bs-fkom | 5 | 4 |

Drawing a page takes about 0.06 s.

## Design

### 1. Which pages are drawn

Besides the pages drawn today, pages with at least 10 amounts. On bl-afp that is about 200 pages, about 12 s. The budget for the drawn rules (`PopplerPdfTextExtractor::RULED_LINES_BUDGET_SECONDS`) is raised from 30 to 45 seconds. As before it is all or nothing: a document whose rules were not read in time has none and is not cached.

### 2. When a grid counts

- Vertical rules separate at least 12 columns (stage 1 only).
- Horizontal rules separate the rows.
- After cutting the text at the rules, no cell holds two values beside each other.

Otherwise the page is read exactly as today.

Found on the real pages while building the finder (bl-afp):

- Every column must be at least 20 px wide. The charts of schedules ("PROJEKTE", 26 columns of 11 to 14 px) are drawn like grids and are no tables of amounts.
- Only vertical lines of at least 20 px are borders: bold text drawn as outlines has short vertical strokes (PDF page 435).
- A title that stands alone between two row rules, starts in the first column and holds no value runs over the borders there: the band of a group heading paints over them (PDF pages 420 to 430).
- Joined texts are cut at the rule, at the gap between words that lies nearest to it: the start of the column estimated from the text is wrong where most cells of a column are joined (PDF page 436).
- The borders of a grid may stop and start again: a band painted over them holds a group title, and a row of totals stands a little apart (PDF pages 420 to 436). The rows beyond such a gap belong to the grid when the gap is at most 60 px high and at least half of the grid's vertical rules run on beyond it (`MAX_HEIGHT_OF_A_GAP_IN_THE_BORDERS_IN_PIXELS`, `MIN_SHARE_OF_VERTICAL_RULES_THAT_GO_ON_BEYOND_A_GAP`). The extension repeats while it grows. If the rows beyond the gap do not keep their text in the cells, the grid is read without them instead of being lost.

### 3. How the table is built

A new stage before the table stages of today; new classes are `@internal`.

- **Columns** from the vertical rules; empty columns stay. Joined texts are cut at the rules.
- **Rows** from rule to rule. A wrapped text stays in its cell. A stretch between two full rules is cut into more rows where a rule across the columns at the right cuts it (partial rules, below), where the drawn borders between the columns change (a title written over columns has none), and, above the first full rule, where bold column titles end (a header need not be ruled off).
- **Which column a text goes to:** the column that holds the middle of the run. A text that stands alone between two drawn borders, over columns without a border, is a title over them and goes to the first of these columns (its cell spans them in a header row). Texts side by side keep their own columns where borders are missing.
- **Partial rules:** a rule that crosses only the columns at the right makes sub-rows. The merged text at the left stands in the first of them (the model has no `rowspan`).
- **Header:** the leading bold rows without values. A title over several columns without a rule between them gets `colspan`.
- Footnote markers, column kinds, values and the row header come from the existing steps, as for any table.

### 4. Page breaks

Each page stays a table of its own with its repeated header row, as today.

## Proof

- New reference tables from the appendix, the holdings table and the investment programme.
- Before and after comparison on both corpora; no word may be lost.
- An Opus review reads the changed tables beside their pages.
- Standard profile version and `CacheKey::FORMAT_VERSION` go up; the public API does not change.
