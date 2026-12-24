# Handover: build step 9Bc from its plan

Date: 2026-12-24. State: `develop`, nothing built. The design of `9Bc` is approved by the owner, the plan is written.

## Read first

1. Plan: `docs/superpowers/plans/2026-12-24-part-9bc-rotated-text-beside-upright-text.md` (tasks `9Bc.alpha` to `9Bc.kappa`).
2. Spec: `docs/superpowers/specs/2026-12-24-part-9bc-rotated-text-beside-upright-text-design.md` (section "Measured" is the evidence of every rule).
3. `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md` for the state of the reader after `9Bb`.

## How to work

- Before the branch: go once through `docs/open-points.md` for points that touch the same classes, cause or pages as `9Bc` (new rule in `CLAUDE.md`, made after this plan was written; points were added to the list on 2026-12-24). Name the ones that fit to the owner; do not widen the plan silently.
- Skill `superpowers:subagent-driven-development`. The main session runs on Opus `high`; it briefs, integrates and commits. Implementation by Opus subagents (`medium`; `high` for `9Bc.delta`, `9Bc.eta`, `9Bc.theta`), each task reviewed by a Fable subagent (`high`), no forks.
- Start with `git flow feature start rotated-text-beside-upright-text` (the call standing alone).
- Name every unit by its full name to the owner (`9Bc.beta`, point 3).

## Where the owner is asked

- `9Bc.gamma`, point 5: only if the slanted watermark pages do not come out right in `bin/corpus losses` because the pieces of pdftotext are not matched to the entry. The word measure is not changed without him.
- `9Bc.theta`, point 2: only if a kind of label changes sides against section 3 of the spec and no bound inside its measured gap repairs it.
- `9Bc.iota`, point 5: the main session looks at three HTML pages in a browser.

## Decisions of the owner behind the design (2026-12-24)

- Turned column heads and row heads go to part 21; `9Bc` leaves them out as a counted loss.
- A single rotated line inside the page at which no graphic is found is read as a margin note.
- Pale, very large text under other text is a watermark, slanted or level.
- The labels are read in a stage of its own after the graphics are decided (the builder check showed that the stage of the margin notes would tear tables); furniture and watermarks are decided in the layout reader.

## Keep in mind

- The watermark samples and the sideways pages are private: made-up pages in tests, numbers and shapes only in reports.
- The measure of section 3 of the spec used all drawn regions and a rough margin; `9Bc.theta` measures again with the real stage before it enters the profile.
- A sheet set sideways must come out exactly as after `9Bb`.
- The comparison on the host (poppler 20.11) before the next release also checks the font colours and the watermark pages.
- Part 21 comes after part 9 (`9Ca`, `9Cb` first).
- The scratch scripts of the measure were throwaway (scratchpad of the design session); nothing of them is in the repository.
