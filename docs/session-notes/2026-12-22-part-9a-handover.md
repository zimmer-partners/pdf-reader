# Handover: step 9A, reference pages and the measure per page (2026-12-22)

## Where we stand

- Part 9 is designed: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (agreed with the owner on 2026-12-22). It holds the decisions per case, what was measured, the two proved causes of the text under graphics, the split into the steps `9A`, `9Ba`, `9Bb`, `9Bc`, `9Ca`, `9Cb`, the design of `9A` and a sketch of the later steps.
- The plan of `9A` is written: `docs/superpowers/plans/2026-12-22-part-9a-reference-pages.md` (nine sub-steps, `9Aa` to `9Ai`). Nothing of it is built; no branch exists yet.
- Nothing in the library changed in the brainstorming. Profile 34 and `CacheKey::FORMAT_VERSION` 41 as in 4.5.0.

## Decisions to keep in mind

- A page set sideways is turned and read by the whole pipeline (not the plain text of its page).
- A single rotated label beside the text becomes a margin note; so does a sidebar on a tinted panel (one note per paragraph, its heading the first note). A panel that carries the body text of the page is body text.
- Repeated rotated text in the margin is page furniture (removed rightly); rotated labels inside a graphic and the labels of a real diagram stay out; text at another angle than a quarter turn never enters the text.
- The reference files belong to the corpus tool only. The conversion never reads them.
- 9B: watch the limits of time and output of the further `pdftotext -bbox-layout` call (measured: time is no concern, the output of a whole long document exceeds the 8 MB limit, so the call runs per page that needs it) and propose a higher limit to the owner if the measure of 9Ba asks for one.

## What the brainstorming did not do

- The store of bs-docs was not measured for part 9 (rotated text, text of a graphic). `9Af` of the plan runs it, `9Ag` picks its reference pages.
- No document with a watermark is in the corpora (`9Ag.delta` looks for one).
- The throwaway scripts of the measure (rotated fragments per page from `layout.xml`; the graphic regions of a page with the lines they take) were not kept. The spec holds their findings; the words file gets `removedTextsByPage` in `9Aa`, which replaces the second one for the hand check.

## Next step

Execute the plan of `9A` with `superpowers:subagent-driven-development`: branch `feature/loss-reference-pages`, `9Aa` to `9Ae` by subagents (`opus`, `medium`), the check of the reference pages (`9Ag`) and the reviews by `fable`, `high`. Name the unit by its full name (`9Aa`, `9Ag.delta`) in every message to the owner. At the end: the result into the plan, the session note, `docs/open-points.md` and `CLAUDE.md`, then the handover for `9Ba`.
