# Handover: start of part 9 "Nothing is lost" (2026-12-22)

## Where we stand

- Release 4.5.0 is out (part 8 done); bs-docs 2.12.0 runs on it in production.
- The overview of all parts and improvements is `docs/quality-improvement-roadmap.md` (German, decided form). Part 9 is "läuft" there.
- Units of work are named by the scheme in `CLAUDE.md` (Rules): `9A`, `9Ab`, `9Ab.gamma`. Every message to the owner during implementation and review names the unit by its full name.
- Private documents are in the submodule `docs/private-artefacts` (private repository `pdf-reader-artefacts`, LFS); the private corpus manifest is `docs/private-artefacts/quality-review-samples/manifest.tsv` (commands in `tests/Corpus/general/README.md`). PDFs of this repository are in Git LFS.

## Part 9

- Content: improvements 1 (read rotated text instead of dropping it, watermarks excepted) and 2 (a detected graphic swallows no running text); report `docs/session-notes/2026-12-19-quality-review-report.md` §7.1 row 9 and §10 (technical notes per part).
- Open questions and the faults that belong here: `docs/open-points.md`, section "Part 9" (reference pages first, prove the cause of "text under graphics" on `ch-sz-stipendium-form` and the magazine page, the starting numbers of the word measure).
- Rules of every part (report §7.3): measure first on the general corpus, prove a suspected cause before the design, thresholds relative, correctness is the measure, compare the corpora before and after (8, 166, 65, 5 documents).

## Next step

Brainstorming of part 9 (`superpowers:brainstorming`): first the reference pages and the proof of the causes, then the split of part 9 into steps (`9A`, `9B`, ...), each with its spec and plan.
