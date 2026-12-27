# Step 9Fa: the place of the images (2026-12-27)

Branch `feature/place-of-images`. Spec: `docs/superpowers/specs/2026-12-27-part-9fa-place-of-images-design.md` (with "Changed during the build"); plan: `docs/superpowers/plans/2026-12-27-part-9fa-place-of-images.md`.

## What was built

- `9Fa.alpha`: `StructureDraft` copies itself in one private method that takes the changed values by name. No reading changes.
- `9Fa.beta`: `SvgDrawingReader::readDrawing()` gives, from the one pass that finds the regions of graphics, also the images the page places (`PlacedImage`: page, size in pixels, box of the visible part; `PageDrawing` holds both). `read()` returns its regions as before.
- `9Fa.gamma`: the placed images travel beside the regions through `VectorRegionScan`, `PdfLayout` and `StructureDraft`. `RecordedDrawings` adds the recorded drawings to a layout of any git state and replaces the same loop in the corpus worker and two tools.
- `9Fa.delta`: `FigureFilter` counts an image more than four times as long as wide when it meets the other conditions of a figure and stands alone: the drawing of its page places it, and no other image lies within 6 pt. `Profile::STANDARD_VERSION` 41, `CacheKey::FORMAT_VERSION` 48.
- `9Fa.epsilon`: proof, README ("Upgrading from 4.6.0", not released yet), these records.

## Figures

Corpus comparison `develop` (`ad76d28`) against the branch, poppler 26.10, 247 documents, after each task and at the head (`7e8a6f2`), all snapshot files compared byte by byte: no difference up to `9Fa.gamma`; since `9Fa.delta` exactly the three pages the spec names:

| Page | Before | Now | Verdict of the review beside the page |
| --- | --- | --- | --- |
| `24.1391.01` p9 | no hint | one figure | better: the four steps of the flow diagram exist only as pixels |
| `25.1220.01` p4 | no hint | one figure | better: a whole table set as a picture is missing in the text; the hint stands 20 blocks below it |
| `26.5331.01` p1 | one figure | two figures | wrong before and after: a signature on a sheet enlarged 4.11 times |

`bin/corpus run` names only the first two; it does not see a count that changes.

Held: tables 39/39 found, 36/39 shapes, exact rows 627/648, 0 missing numbers (private 2/2, 14/14); cells 9/9 (235/235); ruled tables of bs-docs 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40; `bin/corpus losses` 70 of 81 (library 16/21, general 30/34, bs-docs 12/14, private 12/12). All parts of `composer check` green.

The two diagrams were looked at in Safari with their hint. The host with poppler 20.11 was not compared; that belongs to the release after `9Fb`.

## What the reviews found (Fable, high; one per task, one of the branch, two of fixes)

- `9Fa.alpha`, `9Fa.beta`, `9Fa.delta`: nothing serious.
- `9Fa.gamma`, important, fixed: the question whether an older state knows `readDrawing()` decided nothing and no test could pin it. Ruling 2.
- Branch: nothing serious, ready with fixes. Fixed: the rule filtered the images of the whole document for every wide image (made-up scan of 2,000 pages in strips: 16.7 s, now 0.03 s); the README named neither the new `@internal` members nor what handing them on costs a project; a test of the title page that an empty list would have passed; three comments. The reviewer took 26 conditions out one by one; 25 made a test fail, the last is a page index that is thrown away.

## Rulings

1. "Another" image is told by its place in the list, not by its values: an image drawn over itself is two drawings that touch. Cost if wrong: a missing hint.
2. `RecordedDrawings` asks only the layout for `withPlacedImages()`, against the wording of the plan. Cost if wrong: an error of the corpus tool on a state that does not exist.
3. In the corpus worker a fault in handing regions or placed images to the layout costs the hints and is reported, where `PdfConverter` would fail. Cost if wrong: such a fault shows as missing hints in a comparison.
4. No bound of its own on the number of placed images of a page: 20,000 on one page are read in 0.08 s, and a drawing has a limit in size. Cost if wrong: a slow page.
5. `PlacedImage` stays `@internal`, although a project may fill it; decided anew with the release after `9Fb`. Cost if wrong: a project adapts its extractor once more.
6. The point for the corpus worker of bs-docs was closed instead of extended: the worker hands newer states to that of the library. Cost if wrong: bs-docs would not test the hints of wide images.
7. Small findings left as they are: no test by reflection that every `with…()` method stands in the provider of the draft test, two older tests that the provider covers too, the name `standsAlone()`, `@internal` on the whole constructor of `VectorRegionScan`, a test that cannot fail as long as `read()` delegates. Cost: none for a reading.

## Left open

All in `docs/open-points.md`, part 9 (the group `9Fb`).
