# Handover 2026-12-14: numeric tables (part 5c)

## State

- Merged into `develop`: steps 5c-1 to 5c-5 (`CacheKey::FORMAT_VERSION` 9, profile version 9). `CLAUDE.md` has the status and open points per step.
- Not pushed: `develop` of pdf-reader (about 40 commits) and `develop` of bs-docs (session note 0e1ff8a). Ask before any push.
- Released: pdf-reader 3.0.1, bs-docs 2.9.0. No release of 5c yet (would be 3.1.0, only after an explicit yes).
- Table measure (`php bin/corpus tables`): 15/20 found, 11/20 shapes, exact rows 166/391, 0 missing numbers. By document: bs 102/110, fkom 28/49, bl 27/55, zh 9/177.

## Next

- 5c-7 is split into three branches (agreed with the user on 2026-12-14): 7a grouped lists of amounts, 7b explaining lists, 7c account number column. Rules in `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`.
- **7a:** plan `docs/superpowers/plans/2026-12-14-numeric-tables-7a.md` is written, branch `feature/grouped-amount-lists` is started, no code yet. Run Tasks 1 and 2 with one Sonnet subagent, Task 3 in the main session, then an Opus review.
- Then 7b, 7c (no plans yet), then 5c-6 (wrapped labels, footnote markers in cells; `bl-p154` belongs here).

## How the steps were run

Plan in `docs/superpowers/plans/`, feature branch with `git flow`, one Sonnet subagent implements (test first), one Opus subagent reviews, both corpora compared and pages viewed. A change made for one case produced false tables elsewhere more than once (5c-4): judge new tables on the pages.

The user writes German; answer in German.
