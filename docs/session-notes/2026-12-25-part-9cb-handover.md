# Handover: step 9Cb, background panels and sidebars on a tint (2026-12-25)

## Where we stand

- `9Bc` is done and on `develop`. Profile 37, `CacheKey::FORMAT_VERSION` 44. No release since 4.5.0.
- `9Ca` (the boxes of a form are no graphic) was measured and then dropped by the owner: forms are neither recognised nor converted. Nothing was built. Decision, measure and the rule that was simulated: `docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`. Roadmap, the spec of part 9, the report of the quality review and `docs/open-points.md` say so; the forms stay in the corpus and are observed, no target: the five form pages stand in `tests/Corpus/general/losses.tsv`, and `bin/corpus losses` names them apart (`observed, no target: form 1/5`) without counting them as pages right.
- `9Cb` is the last step of part 9. Nothing of it is designed or built. After it comes release 4.6.0 with the comparison on the host (poppler 20.11).

## Next step

Brainstorming of `9Cb` (Fable, `high`), with its own measure first and `docs/open-points.md` gone through for the same classes, causes and pages. The sketch of the spec of part 9: a region made of few large filled shapes is a background; its text is body text when the panel carries the main text of the page, a sidebar (margin notes) when it stands beside it.

To measure first:

1. The reference pages of `bin/corpus losses` that `9Cb` must turn right: panel text 0/5, sidebar 0/1, and of tables 1/9 the pages with tinted cells. Diagrams 22/24 and labels of graphics 8/11 must stay.
2. The three points with the target `9Cb` in `docs/open-points.md` that the measure of `9Ca` left: tinted cells of tables are the cause of `9Cb`, colour boxes and data bars are a third cause; the stroke of text drawn with a stroke counts as drawn shapes and adds to the count of a tint that carries such text; the owner's idea to read text in a box that is no table as a section of its own.
3. The sidebar rests on one page (newsletter-nhcf p3): look for more before the design.

## Keep in mind

- Design nothing for forms, but report what `9Cb` does to them as a side effect: the line `observed, no target` of `bin/corpus losses --corpus general` (today form 1/5; words wrongly out p1 132, p2 139, p3 164, p5 66) and the four forms in the comparison. The deadline box of `ch-sz-stipendium-form` p1 is a tint that carries text and may come back by the rule for panels.
- The measure of `9Ca` covers all 748 regions of the four stores with the verdict of `VectorFigureStage` and its rule; the figures are in its note and need not be measured again.
- `StructureDraft::$acceptedGraphics` holds what `VectorFigureStage` took as a graphic, and `RotatedLabelReader` judges by it: a region that is no graphic any more lets its rotated labels be read as margin notes. Every change of that stage is checked against the 39 notes and the labels left out.
- `GraphicRegionFilter` is shared by `HeadingDetector` and `VectorFigureStage`; a rule about regions belongs there, so that both agree.
- Run each `bin/corpus` measure as a call of its own. Commands: note of `9A`, section "How to run it", and the note of `9Bc`.
