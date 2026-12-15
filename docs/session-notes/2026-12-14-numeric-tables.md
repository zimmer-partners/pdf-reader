# Handover 2026-12-14: numeric tables (part 5c)

## State

- Steps 5c-1 to 5c-9 are merged into `develop`. 5c-10 (notes and their neighbours) is done on `feature/notes-and-neighbours` and NOT finished with git flow yet (ask the user first; `git flow feature finish` as a call of its own). `CacheKey::FORMAT_VERSION` 16, profile version 16. `CLAUDE.md` has the status and open points of every step.
- Not pushed: `develop` of pdf-reader (about 100 commits) and the feature branch, `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`, measures the snapshot of the last `run`, so `run develop HEAD` first): 23/23 found, 17/23 shapes, exact rows 375/404, 0 missing numbers. Cells 235/235, ruled tables 448/448 (needs `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`), columns 35/35, pages 53/53, frames 27/40.

## Next (decide with the user)

1. Finish the branch of 5c-10 (merge to develop), then either release 3.1.0 (bundles 5c to 5c-10; explicit yes, then push) or part 6 (schema 2.0: printed pages as data, old paths removed; brainstorm what goes in).
2. Open points of 5c-10 in `CLAUDE.md`: bvb p24 "Gebäude1, 2", "F 2030 B" without margin column (46 tables), three guards without a failing test, `buildWithPlacedRows` size (A6), the 5c-8/5c-9 leftovers (`LinePitches` without note lines in other stages).
Method as before: plan in `docs/superpowers/plans/`, `git flow feature start <name>`, `superpowers:subagent-driven-development` (Sonnet implements, Opus reviews), measure first, both corpora cell by cell, look at the HTML of changed pages in a browser (not yet done for 5c-9 and 5c-10).

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.

`bin/corpus diff` and `unchanged: N documents` only compare text; table columns, header flags and moved labels need a cell by cell comparison of the `*.tables.json` of two snapshots (a few lines of Python over `var/corpus/snapshots/<A>` and `<B>`; bs-docs has its own store in `../bs-docs/var/corpus`). A change of reading means: correct the references in `tests/Corpus/tables/*.csv` and `textcells*.tsv` from the PDF page, then rerun `tables` and `cells`. `git flow feature finish` was blocked once by the auto mode classifier when it was part of a longer command: run it as a call of its own.

Safari screenshots came out black (tab `hidden`) on 2026-12-14; `qlmanage -t -s 1400 -o <dir> <file.html>` renders a page instead. `th` needs `text-align:left;font-weight:400` in a test page, else every label looks bold.
