# Handover: step 9Ca, the boxes of a form are no graphic (2026-12-25)

## Where we stand

- `9Bc` is done and merged into `develop` (pushed): margin furniture and watermarks leave the text rightly, rotated labels beside the text are margin notes. Figures, decisions and what the reviews found: `docs/session-notes/2026-12-24-part-9bc-rotated-text-beside-upright-text.md`.
- Design of the part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (sketch of `9Ca` and `9Cb`).
- Profile 37, `CacheKey::FORMAT_VERSION` 44. Nothing of `9Ca` is designed or built. No release since 4.5.0; after `9Cb` comes 4.6.0 with the comparison on the host (poppler 20.11).

## Next step

Brainstorming of `9Ca` (Fable, `high`), with its own measure first and `docs/open-points.md` gone through for the same classes, causes and pages. The sketch: a region made of many boxes that each hold or neighbour a short text is a form, no graphic.

To measure first:

1. The reference pages of `bin/corpus losses` that `9Ca` must turn right: forms 1/5 (`ch-sz-stipendium-form` pp. 1, 2, 3 and 5). Diagrams 22/24 and labels of graphics 8/11 must stay.
2. Which regions `VectorFigureStage` accepts or refuses on all four stores, and by which rule; `9Bc.theta` found that five charts of bl-afp and arxiv-resnet are refused as decoration of a wrong table (part 18).
3. Whether the cells of tables with tinted rows, colour boxes or data bars (tables 1/9) belong to the same cause or to `9Cb`.

## Keep in mind

- `StructureDraft::$acceptedGraphics` holds what `VectorFigureStage` took as a graphic, and `RotatedLabelReader` judges by it: a region that is no graphic any more lets its rotated labels be read as margin notes. Every change of that stage is checked against the 39 notes and the labels left out.
- Run each `bin/corpus` measure as a call of its own.
- Commands: note of `9A`, section "How to run it", and the note of `9Bc`.
