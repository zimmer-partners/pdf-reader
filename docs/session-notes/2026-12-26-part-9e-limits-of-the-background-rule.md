# Step 9E: the limits of the rule for backgrounds (2026-12-26)

Branch `feature/limits-of-the-background-rule`. Spec: `docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md` (with "Changed during the build"); plan: `docs/superpowers/plans/2026-12-26-part-9e-limits-of-the-background-rule.md`.

## What was built

- `9Ea`: a group of shapes that hangs together through at least one connector bridging a gap is marked (`VectorRegion::$isJoinedByConnectors`), and `GraphicRegionFilter::standsUnderText()` never takes it for the background of its text. The ruled grids do not ask the mark; a test pins it.
- A `Refactor:` commit of its own splits `SvgDrawingReader::groups()` into named steps: same results on all fixture drawings and on thousands of random pages, same time on pathological input.
- `9Eb`: an image with nothing but marks (filled shapes under an inch in both directions) is read like the image alone: raster-only, no background boxes, one shape is enough. At least one image of the group must itself be an inch wide and high.
- `9Ec`: a region is judged once. The first stage that asks stores the answer in the draft (`StructureDraft::$regionsJudgedAsGraphics`, `@internal`), every later one takes it (`GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged()`).
- `9Ed`: `Profile::STANDARD_VERSION` 40, `CacheKey::FORMAT_VERSION` 47, README.

## Figures

Corpus comparison `develop` (`9ada49f`) against the branch, poppler 26.10, after each task and at the head: `9Ea` and `9Eb` change none of the 247 documents, `9Ec` changes `ch-sz-stipendium-form` and no other, as the spec expected (page 3: eight headings, 16 paragraphs, one table of three rows, no hint; before: eight headings and a hint).

Held: tables 39/39 found, 36/39 shapes, exact rows 627/648, 0 missing numbers (private 2/2, 14/14); cells 9/9 (235/235); ruled tables of bs-docs 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40; `bin/corpus losses` 70 of 81 (library 16/21, general 30/34, bs-docs 12/14, private 12/12); `observed, no target`: form 2/5 (1/5 before; p3 is right now). `tools/check-reading-report.php`: 0 documents differ in all four stores. All parts of `composer check` green: 4192 unit, 133 integration tests.

`ch-sz-stipendium-form` p3 was read beside its page by a review subagent: 217 of its 220 words are in the text (49 before), the other three are the foot of the page; nothing is worse than before. The page was put before the owner as a comparison in the browser.

## What the reviews found (Fable, high; one per task, one of the branch)

- `9Ea`: nothing serious. Taken in: the pin that the ruled grids do not ask the mark; the `Refactor:`.
- `9Eb`, important, fixed: by the definition of the spec a pictogram of 14 pt in a table of tinted cells, or a small portrait on a box of an organigram, turned the whole group into an image. Ruling 1.
- `9Ec`: nothing serious. Taken in: sharper tests and two comments that had become untrue. Its point on the reverse order of the answers is an open point.
- Branch: the new member of `StructureDraft` was missing in the README (fixed). Made-up pages that read worse than on `develop`: ruling 5 and the open points.

## Rulings

1. An image with marks needs one image that is itself an inch wide and high; the single image counts, not the box around several. The goal of the spec is "read like the image alone", and a smaller image alone is no region. Cost if wrong: a photograph that the PDF holds in strips under an inch, with marks on it, stays read as on `develop`.
2. The condition "at least one other shape" of the plan was dropped: a group of images only is read the same either way, so no test can pin it. Cost: none.
3. The labels of the made-up organigram are not asserted to be listed (the plan did not ask for it; the listing is the unchanged path of every graphic). Cost if wrong: a gap in the tests.
4. The first answer can be "graphic" where a later one would have been "text" (footnotes that became blocks; the body size once tables took their lines). "Always the same way round" in the spec is a measure of the 734 regions, not a law. Recorded, not guarded. Cost if wrong: text of such a page is listed as text of a graphic.
5. Panels with whole sentences that short lines join (the steps of a procedure) become a graphic again. No page of the corpora shows one, and by the code such a page was a graphic in 4.5.0 too. Recorded, not guarded. Cost if wrong: the text of such a page is listed behind a hint.
6. Fixes after a review were amended into the unpushed commit of their task, so that each commit is one change of the reading. Cost: the course of the fixes stands only here.

## Left open

All in `docs/open-points.md`, part 9 (the group `9E`), and the faults seen on the form page in parts 15 and 16.
