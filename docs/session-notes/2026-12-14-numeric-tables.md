# Handover 2026-12-14: numeric tables (part 5c)

## State

- Merged into `develop`: steps 5c-1 to 5c-5, 5c-7a, 5c-7b and 5c-7c (2026-12-15; `CacheKey::FORMAT_VERSION` 12, profile version 12). `CLAUDE.md` has the status and open points per step.
- Not pushed: `develop` of pdf-reader (about 60 commits) and `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`, measures the snapshot of the last `run`, so `run develop HEAD` first): 21/23 found, 16/23 shapes, exact rows 344/404, 0 missing numbers.

## Next

- 5c-7 is done (7a, 7b, 7c). Open points of each are in `CLAUDE.md`.
- Next: **5c-6** (wrapped labels, footnote markers in cells; `bl-p154-indikatoren` belongs here: the table ends at a label that wraps under its numbers). No plan yet: write it with `superpowers:writing-plans`, as for 7c (`docs/superpowers/plans/2026-12-15-numeric-tables-7c.md` is the model).
- Also open from 7c: zh p10 mixes numbers in the number column with group rows left whole; `MarginNumbers::isWithoutValues` assumes the label in column 0.

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.

`bin/corpus diff` and `unchanged: N documents` only compare text; table columns, header flags and moved labels need a cell by cell comparison of the `*.tables.json` of two snapshots (a few lines of Python over `var/corpus/snapshots/<A>` and `<B>`; bs-docs has its own store in `../bs-docs/var/corpus`). A change of reading means: correct the references in `tests/Corpus/tables/*.csv` and `textcells*.tsv` from the PDF page, then rerun `tables` and `cells`. `git flow feature finish` was blocked once by the auto mode classifier when it was part of a longer command: run it as a call of its own.

Safari screenshots came out black (tab `hidden`) on 2026-12-14; `qlmanage -t -s 1400 -o <dir> <file.html>` renders a page instead. `th` needs `text-align:left;font-weight:400` in a test page, else every label looks bold.
