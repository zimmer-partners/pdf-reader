# Handover 2026-12-14: numeric tables (part 5c)

## State

- Steps 5c-1 to 5c-10 are merged into `develop` and `develop` is pushed (2026-12-15, up to c424e22; only this note's commit may be newer, local). `CacheKey::FORMAT_VERSION` 16, profile version 16. `CLAUDE.md` has the status and open points of every step (section "Step 5c-10" is the last).
- Not pushed: `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`, measures the snapshot of the last `run`, so `run develop HEAD` first): 23/23 found, 17/23 shapes, exact rows 375/404, 0 missing numbers. Cells 235/235, ruled tables 448/448 (needs `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`), columns 35/35, pages 53/53, frames 27/40.

## Next: brainstorming (superpowers:brainstorming), as the user decided on 2026-12-15

Start with part 6 of the roadmap (schema 2.0; `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md`): what goes into it (printed pages as data next to the PDF page, page references resolved to links, old paths removed, open block kinds or meta field from "Planned developments"), what is a major break. Ask the user first whether the brainstorm is part 6 or the release 3.1.0; the release only after an explicit yes.
Open points of 5c-10 (in `CLAUDE.md`): bvb p24 "Gebäude1, 2", "F 2030 B" without margin column (46 tables), three guards without a failing test (`rightEdgesOfWords` left-alignment check, letter taken off a non-header row, dash across two right edges), `TableBuilder::buildWithPlacedRows` size (A6), the leftovers of 5c-8/5c-9 (`LinePitches` without note lines in other stages), the HTML of changed pages not yet looked at in a browser (5c-9, 5c-10).
Method as before: plan in `docs/superpowers/plans/`, `git flow feature start <name>`, `superpowers:subagent-driven-development` (Sonnet implements, Opus reviews), measure first, both corpora cell by cell.

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.

`bin/corpus diff` and `unchanged: N documents` only compare text; table columns, header flags and moved labels need a cell by cell comparison of the `*.tables.json` of two snapshots (a few lines of Python over `var/corpus/snapshots/<A>` and `<B>`; bs-docs has its own store in `../bs-docs/var/corpus`). A change of reading means: correct the references in `tests/Corpus/tables/*.csv` and `textcells*.tsv` from the PDF page, then rerun `tables` and `cells`. `git flow feature finish` was blocked once by the auto mode classifier when it was part of a longer command: run it as a call of its own.

Safari screenshots came out black (tab `hidden`) on 2026-12-14; `qlmanage -t -s 1400 -o <dir> <file.html>` renders a page instead. `th` needs `text-align:left;font-weight:400` in a test page, else every label looks bold.
