# Handover 2026-12-14: numeric tables (part 5c)

## State

- Merged into `develop`: steps 5c-1 to 5c-9 (2026-12-15; `CacheKey::FORMAT_VERSION` 15, profile version 15). `CLAUDE.md` has the status and open points per step.
- Not pushed: `develop` of pdf-reader (about 100 commits) and `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`, measures the snapshot of the last `run`, so `run develop HEAD` first): 22/23 found, 17/23 shapes, exact rows 365/404, 0 missing numbers. Cells 235/235, ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40.

## Next: 5c-10 (proposal, decide first with `superpowers:brainstorming`)

Theme "notes and their neighbours", the open points of 5c-8/5c-9 in `CLAUDE.md`. Candidates, by value:
1. A continuation line that starts with a number ends a note early (bs-budget p235: "1 Ziff. 3 GOG)." is a stray paragraph; also p120-like notes).
2. The other stages (`ListDetector`, `TableDetector`, `QuoteDetector`, ...) measure `LinePitches` without the lines of the taken notes (`StructureDraft::$linesOfFootnotes`, review point M3 of 5c-9); no corpus case yet, so only if a page shows one.
3. Notes 9 and 10 fused into one row of explaining lists (bl-afp p165, p180, p184, p361; two such lists are paragraphs now).
4. Smaller: bvb p24 "Gebäude1, 2" (digits inside a text-size fragment), raised unit "m2" claimed by a note (bs-budget p296), wrap gaps p140/p164/p172, `fkom-p50` not found, "F 2030 B" header label (5c-5), zh p10 number column (7c).
Alternatives: release 3.1.0 first (bundles 5c to 5c-9; needs an explicit yes, then push), or part 6 (schema 2.0, brainstorm what goes in: printed pages as data, old paths removed).
Method as before: plan in `docs/superpowers/plans/`, `git flow feature start <name>`, `superpowers:subagent-driven-development` (Sonnet implements, Opus reviews), measure first, both corpora cell by cell, look at the HTML of changed pages in a browser (not done in 5c-9).

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.

`bin/corpus diff` and `unchanged: N documents` only compare text; table columns, header flags and moved labels need a cell by cell comparison of the `*.tables.json` of two snapshots (a few lines of Python over `var/corpus/snapshots/<A>` and `<B>`; bs-docs has its own store in `../bs-docs/var/corpus`). A change of reading means: correct the references in `tests/Corpus/tables/*.csv` and `textcells*.tsv` from the PDF page, then rerun `tables` and `cells`. `git flow feature finish` was blocked once by the auto mode classifier when it was part of a longer command: run it as a call of its own.

Safari screenshots came out black (tab `hidden`) on 2026-12-14; `qlmanage -t -s 1400 -o <dir> <file.html>` renders a page instead. `th` needs `text-align:left;font-weight:400` in a test page, else every label looks bold.
