# Step 5c-10: notes and their neighbours

Date: 2026-12-15. Branch: `feature/notes-and-neighbours` (git flow). Follows 5c-9; the open points are those of 5c-8, 5c-9, 5c-5, 5c-6 and 5c-7c in `CLAUDE.md`.

## Goal

Close the small open points about footnotes, explaining lists and table headers that the corpora show on real pages. Correctness is the measure: a task stays only if it is better on its reference pages and creates no false note or table anywhere; otherwise it is dropped and recorded as open.

## Method

- One branch, tasks one after the other. Each task: measure the affected pages first (what the reading does today, from the PDF page), write the test with real fragments (test first), implement, run both corpora.
- Gate of every task:
  - references unchanged or better: cells 235/235, ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40;
  - table measure not worse than 22/23 found, 17/23 shapes, exact rows 365/404, 0 missing numbers;
  - both corpora compared cell by cell (`*.tables.json` of two snapshots; `bin/corpus diff` is not enough), no word lost, no false note or table;
  - changed pages looked at (`qlmanage -t -s 1400`), not only read as text.
- A task that fails the gate is reverted and its finding goes to `CLAUDE.md` as open (as task 3 of 5c-4).
- Sonnet implements, Opus reviews the differences. If any task changes the reading, the standard profile version and `CacheKey::FORMAT_VERSION` go to 16 once, at the end.

## Tasks

1. **Continuation line that starts with a number** (`FootnoteExtractor::takeFootnotesAwayFromTheFoot`, bs-budget p235 "1 Ziff. 3 GOG)."). Today a continuation needs `FootnoteMarker::leadingNumber($line->text) === null`. A line with a leading number continues the open note when no marker of the page fits that number (`$markers === []`) and the geometry of `continuesFootnote` holds (same page, size of the note's first line, distance within `MAX_LINE_DISTANCE_IN_LINE_HEIGHTS`). Measure first how many lines in both corpora change; the street list of 26.0939.01 and the notes with a marker must stay as they are.
2. **Markers in text-size fragments and units** (bvb p24 "Gebäude1, 2"; bs-budget p296 "m2 pro Arbeitsplatz" claimed by a note). Measure first whether a geometric rule (fragment height or baseline against its line) separates a marker from a digit that belongs to the word or the unit. If no rule is right on both corpora, drop.
3. **Notes 9 and 10 fused into one row** (`ExplainingListFinder`, bl-afp p165, p180, p184, p361). Measure the cause first (probably a two-digit number read as one segment with the next). A fix splits by gap and number sequence, in the way of `FusedCells`.
4. **Wrap gaps and a table not found** (`TableDetector::wrapsBelowItsRow` on p140 a wrapped line that is only a number, p164 "FamZulagen NE", p172 the rest of a margin cell; `fkom-p50`). Each page is examined on its own; a rule stays only if it is better on both corpora.
5. **Header label "F 2030 B" and zh p10** (header label of 5c-5 and the number column of 5c-7c). Last, because of the risk of wrong columns; only with a clear proof on the page.

## Not part of this step

- `LinePitches` without the note lines in the other stages (`ListDetector`, `TableDetector`, `QuoteDetector`): no corpus case, stays open until a page shows one.
- Release 3.1.0 and any push: only after an explicit yes of the user.

## Tests

Unit tests per task with real fragments of the page (exception to A11 and A13, source recorded next to the fixture). Reference files in `tests/Corpus/` are corrected only from the PDF page, never from the output.

## Documentation

At the end: a section "Step 5c-10" in `CLAUDE.md` with figures, differences and open points, and the session note updated.
