# Handover: step 9Ba is planned, build it (2026-12-23)

## Where we stand

- Measured, designed and planned in one session (Fable). Nothing is built; `develop` holds only docs.
- Spec (approved by the owner 2026-12-23): `docs/superpowers/specs/2026-12-23-part-9ba-rotated-text-geometry-design.md`.
- Plan: `docs/superpowers/plans/2026-12-23-part-9ba-rotated-text-geometry.md`, tasks `9Ba.alpha` to `9Ba.iota`.
- Open points: `docs/open-points.md`, section "Part 9".

## Next step

Execute the plan with subagents (skill `subagent-driven-development`): main session Opus `high`; implementers Opus (`medium`, `high` for `9Ba.beta` and `9Ba.zeta`), reviewers Fable `high`. Branch `feature/rotated-text-geometry` by git flow.

## Keep in mind

- Two tasks have a stop condition that goes to the owner: the gate of `9Ba.beta` point 5 (95 % of the rotated words of the six private sideways pages with a style) and the bound of squeezed text in `9Ba.gamma` point 1.
- The permission check of the session refused subagents a script that read all four stores; the owner then allowed the main session one script per run, absolute paths, no `cd`, numbers only from `var/corpus-private`. Subagents may be refused again: then the main session runs the measure itself or asks the owner.
- The measuring script of the design session stood in the scratch directory of that session and is gone after a restart; `tools/rotated-words.php` of `9Ba.beta` replaces it.
- Before the corpus runs: `fetch` the private store again, `Wasserzeichen.pdf` has twelve pages now (uncommitted in the private submodule; the owner's change).
- The owner sees the icon font as an exception: the rule for squeezed text stays as small as planned.
- Host (poppler 20.11): one page compared (`26.1326.01` p18, same words and fragments); the full comparison is part of the release after `9C`.
