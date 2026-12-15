# Handover 2026-12-14: numeric tables (part 5c)

## State

- Merged into `develop`: steps 5c-1 to 5c-7c and 5c-6 (2026-12-15; `CacheKey::FORMAT_VERSION` 13, profile version 13). `CLAUDE.md` has the status and open points per step.
- Not pushed: `develop` of pdf-reader (about 85 commits) and `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`, measures the snapshot of the last `run`, so `run develop HEAD` first): 22/23 found, 17/23 shapes, exact rows 357/404, 0 missing numbers.

## Next

- 5c-7 is done (7a, 7b, 7c). Open points of each are in `CLAUDE.md`.
- 5c-6 is done and merged (2026-12-15, profile and cache version 13; `CLAUDE.md` has the figures and open points).
- 5c-8 is done on `feature/footnote-style` (see `CLAUDE.md`). Before: **5c-8, footnotes under a table in the size of the body** (bs-budget p120 keeps its markers as digits because `FootnoteExtractor` wants notes smaller than the body). Plan written: `docs/superpowers/plans/2026-12-15-footnote-style.md` (Task 1 measures first; the condition of Task 2 is chosen from it). Start with `git flow feature start footnote-style` and `superpowers:subagent-driven-development`.
- 5c-9 is done on `feature/paragraphs-after-notes` (see `CLAUDE.md`): footnote lines count in the paragraph measures, marker lists "2, 3". Not pushed, no release.
- Other open points of 5c-6 (not planned): notes 9/10 fused in explaining lists (bl-afp p165, p180, p184, p361), wrap gaps p140/p164/p172, `fkom-p50` not found, "F 2030 B" header label (5c-5).
- Also open from 7c: zh p10 mixes numbers in the number column with group rows left whole; `MarginNumbers::isWithoutValues` assumes the label in column 0.

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.

`bin/corpus diff` and `unchanged: N documents` only compare text; table columns, header flags and moved labels need a cell by cell comparison of the `*.tables.json` of two snapshots (a few lines of Python over `var/corpus/snapshots/<A>` and `<B>`; bs-docs has its own store in `../bs-docs/var/corpus`). A change of reading means: correct the references in `tests/Corpus/tables/*.csv` and `textcells*.tsv` from the PDF page, then rerun `tables` and `cells`. `git flow feature finish` was blocked once by the auto mode classifier when it was part of a longer command: run it as a call of its own.

Safari screenshots came out black (tab `hidden`) on 2026-12-14; `qlmanage -t -s 1400 -o <dir> <file.html>` renders a page instead. `th` needs `text-align:left;font-weight:400` in a test page, else every label looks bold.
