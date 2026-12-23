# Handover: step 9Bb, implementation (2026-12-23)

## Where we stand

- `9Bb` (pages set sideways) is designed, approved by the owner and planned. Nothing of it is built; no branch exists yet.
- Spec: `docs/superpowers/specs/2026-12-23-part-9bb-sideways-pages-design.md` (with the measure and the results of the builder check).
- Plan: `docs/superpowers/plans/2026-12-23-part-9bb-sideways-pages.md`, tasks `9Bb.alpha` to `9Bb.iota`.
- Profile 35, `CacheKey::FORMAT_VERSION` 42 on `develop`.

## Next step

Execute the plan with subagent-driven development, without a go-ahead question: `git flow feature start sideways-pages` (the call standing alone), then task by task. Implementation by Opus subagents (`medium`; `high` for `9Bb.zeta` and `9Bb.theta`), review of each task and of the branch by Fable (`high`). The main session briefs, integrates, commits and looks at two HTML pages in a browser after `9Bb.eta`.

## Decided by the owner on 2026-12-23

- The page is turned first and then takes the same way as an upright page, with every reader.
- The row of totals in a drawn box of its own is read as the last row of its table, **only if no other table gets worse**; `9Bb.theta` has that gate and reverts otherwise.
- Header rows are not part of `9Bb`. They are part 21 (tinted areas and a bold first row, not the size of the type), next after part 9; its row stands below part 9 in `docs/quality-improvement-roadmap.md`, and the parts 10 to 20 keep their numbers.

## Keep in mind

- The sideways pages are private samples: no text of them enters the repository or a commit message; tests are made-up pages (`tests/Support/MadeUpSidewaysSheet.php` of `9Bb.zeta`), reports name numbers and shapes only.
- The upright page number keeps its place on the sheet. Turned with the page it stays in the text of p30, and in a row of its own it takes the bold first line with it when removed (spec, "What the spec of the part did not know").
- `bin/corpus losses` counts a text removed as `page-number` as read, so it cannot show a line removed with the number: read the list of removed text of pp. 30 to 35.
- The spike of the brainstorming rewrote the recorded XML outside the product code; its scripts lay in the scratchpad of that session and are not kept. Its results stand in the spec.
- `9Bb.theta` starts with a measure and has three gates; the subagent stops and reports at each.
