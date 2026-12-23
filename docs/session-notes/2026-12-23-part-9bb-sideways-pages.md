# Part 9, step 9Bb: pages set sideways

Date: 2026-12-23. Branch: `feature/sideways-pages`. Spec: `docs/superpowers/specs/2026-12-23-part-9bb-sideways-pages-design.md` (with "Changed during the build"). Plan: `docs/superpowers/plans/2026-12-23-part-9bb-sideways-pages.md` (with its Result). Step before: `docs/session-notes/2026-12-23-part-9ba-rotated-text-geometry.md`. Open points: `docs/open-points.md`.

## What was built

- **The turn.** A sheet with at least 0.8 of its characters in rotated words that run the same way is turned in `PopplerXmlLayoutReader` before anything is measured (`SidewaysSheet`, `SidewaysPageTurner` behind `SheetTurner`, `PageTurn`, `TurnedTextBuilder`, `ReadablePage`). Columns, rules, rows, frames, page numbers and every stage read an ordinary upright page. No further poppler call.
- **The upright rest** (such as the page number) keeps its place on the sheet (`SheetFurniture`, `SheetFurnitureColumns`, `FurnitureAmongTurnedText`), so it is removed as a page number like on the neighbouring pages.
- **Rules and regions** are turned as they arrive; `PdfLayout::$pageTurns` and `$pagesNotTurned` carry the turns. The closures of the reader and `withVectorRegions()` still take positions of the sheet, so callers do not change.
- **Faults.** A page that cannot be turned is read as before, the problem reporter gets one sentence with pages and reason, and the document is cached.
- **The row of totals** in a drawn box of its own below a table is its last row (`RowOfTotalsBox` in `AmountGridFinder`).

All new classes are `@internal`; the public API and schema 2 are unchanged. Standard profile version 36, `CacheKey::FORMAT_VERSION` 43.

## Figures

At 0eddfb3 against develop bd6ceec, poppler 26.10:

- `bin/corpus run`: library 0 of 8, general 0 of 65, bs-docs 0 of 166 changed; private 1 of 8 (`gav-personalverleih`: headings +7, paragraphs +1, tables +6; the guardrail names tables 8 -> 14, the intended change).
- `bin/corpus losses`: 43 of 86 pages right (37 before), `sideways-page` 6/6 (0/6 before).
- Private reference tables: 2/2 found, 2/2 shapes, 14/14 exact rows.
- Library and bs-docs: tables 39/39 found, 36/39 shapes, 627/648 rows, 0 missing numbers; cells 9/9 (235/235); ruled tables 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40. All unchanged.
- `tools/check-reading-report.php` on the private store: 0 of 8 differ. `composer check` (3786 tests) and `composer test:integration` (133) green.

The six pages were read beside their rendered pages, and the HTML of pp. 30 and 31 was looked at in Safari: the tables are right; unmarked header rows and amounts that are not right-aligned are left to part 21.

## Decisions

The ten decisions taken during the build stand in the Result of the plan. The ones that change the design: a space after a turned fragment only at a cut by style; a fuller rule for the place of the upright rest; the upright rest is judged on the sheet only; a row of totals only below a real grid. The row of totals passed the gate of the owner (6 tables better, 0 worse); its rule rests on one private sample.

## What the reviews found and what was fixed

Every task was reviewed, then the whole branch.

- Task reviews: white space in turned words not normalised like that of the reader; upright fragments overlapping on a narrower page and a half staying inside the turned text although a band was free; the upright rest judged at its moved place and so removable without a loss being shown; one-row boxes chaining as grids.
- Found by the proof of `9Bb.eta`: the reader threw on an answer of the rules closure that is no array, so one document lost its layout. `composer check` had been green: **run `composer test:integration` too.**
- Whole-branch review (three important points, fixed in one wave): a word in two touching fragments of the upright rest was torn on a wider page; upright text that cannot clear the turned text was glued to a turned word; no test pinned that words with word boxes beyond the edge stay out. The re-review of that wave found every point addressed and nothing that must hold the merge; its small points (limits of upright text that stays inside the turned text, the place of a word in several fragments) are open points.

## How to run the proof

The commands are in `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, section "How to run it". Beside them: `composer test:integration`, and `php tools/check-reading-report.php <store> <snapshot of HEAD>`. The sideways pages are in the private store; print numbers and shapes only.
