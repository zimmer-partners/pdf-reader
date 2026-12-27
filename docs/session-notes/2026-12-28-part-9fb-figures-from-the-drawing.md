# Step 9Fb: every figure judged by what the page shows (2026-12-28)

Branch `feature/figures-from-the-drawing`. Measure: `2026-12-27-part-9fb-measure.md`; spec: `docs/superpowers/specs/2026-12-27-part-9fb-figures-from-the-drawing-design.md` (with "Changed during the build"); plan: `docs/superpowers/plans/2026-12-27-part-9fb-figures-from-the-drawing.md`.

## What was built

- `9Fb.alpha`: the reference of figures (344 pages, judged by eye; 109 of them read a second time) in `tests/Corpus/figures.tsv`, `tests/Corpus/general/figures.tsv`, `tests/Corpus/figures-bsdocs.tsv` and one private page, and the command `bin/corpus figures`. No reading changes.
- `9Fb.beta`: `SvgDrawingReader::readDrawing()` also gives the images inside groups that the page places as a whole, and `PlacedImage` knows the size of its sheet. No reading changes. `Profile::STANDARD_VERSION` 42, `CacheKey::FORMAT_VERSION` 49.
- `9Fb.gamma`: images that touch (at most 6 pt apart) are one picture, and the picture is measured, not its pieces (`PagePictures`, `Picture`). The bound of four to one holds only for an entry of the image list that no drawing places.
- `9Fb.delta`: a picture that fills its page gets its hint unless more than 12 lines of text stand on the page.
- `9Fb.epsilon`: a picture and a drawn graphic that touch are one figure with one figure hint; "Grafik" stands only for what is drawn throughout (`FigureParts`).
- `9Fb.zeta`: proof, review of the branch with one wave of fixes, these records.

## Figures

`bin/corpus figures`, all four stores, poppler 26.10. "Presence right": a figure hint exactly where the page has a figure. "Count right": the hint also counts what the reference counts.

| After | Presence right | Count right | Figure without hint | Hint without figure |
|---|---|---|---|---|
| `develop` (`4b9c55f`), `9Fb.beta` | 315 of 344 | 277 | 23 | 6 |
| `9Fb.gamma` | 314 | 307 | 24 | 6 |
| `9Fb.delta` | 331 | 324 | 3 | 10 |
| `9Fb.epsilon` and the head (`0b8baa0`) | **332** | **326** | 2 | 10 |

At the head by store (presence / count): library 55 / 54 of 58, general 99 / 94 of 104, bs-docs 178 / 178 of 181, private 0 / 0 of 1.

74 pages of 247 documents have other hints than on `develop`. Nothing but hint lines differs: shown on the snapshots and on the rendered HTML, Markdown, plain text and raw data of both states. 35 graphic hints went on 27 pages, each because a picture touches the graphic. `tables`, `columns`, `pages`, `frames`, `cells` and `losses` print the same as on `develop`. The run times of the corpus did not change.

Two reviewers (Fable, high) read the 74 pages beside their pictures without knowing the reference: 62 right, 10 acceptable, 2 wrong; 62 better than before, 9 the same, 3 worse. A sample was looked at in Safari.

**The margin of the 12 lines**, on pages that a picture covers: those with a hint have 0 to 10 lines (`slides-cs231n` p39 10, `bl-afp-2027-2030` p397 6, the others at most 5), those without have 15 (`newsletter-nhcf` p1), 16 (`rsm-ifrs-sme-ar` p2), 18 (`de-karlsruhe-ns` p1), 19 (`jorf-20230930-p000` p1) and 43 (`26.5293.01` p1). None has 11 to 14.

## Pages that stay wrong, and pages that got worse

Worse than on `develop`:

- `newsletter-nhcf` p1: the cover photograph carries 15 lines, so it is a background by the rule and loses its hint (the hint counted 8 for 1).
- `bs-budget-2027` pp. 1 and 368, `rsm-ifrs-sme-ar` p1, one private cover: cover art that fills the page has a hint now (accepted by the spec; the page reader found the hint of `bs-budget-2027` right and that of `rsm-ifrs-sme-ar` superfluous).
- `slides-cs231n` p10: 3 for 1, the soft shadows of two drawn diagrams are pixel images of an inch.
- `slides-cs231n` p27: 3 where the reader of `9Fb.zeta` sees 4 photographs, two of them 3.6 pt apart; the reference says 3 by ruling 1.

Wrong before and now: `slides-cs231n` pp. 1, 21, 22, 33 (small or layered pictures, gaps of 6 pt and less, a small photograph on a diagram) and p35 for the page reader (5 pt gap, as p27); `bl-afp-2027-2030` p1 (a stamp of an inch counts) and p3 (seven pictures under an inch); `ag-zofingen-er` p33 and `26.0645.01` pp. 37 and 41 (signatures and logos of an inch); `26.5331.01` p1 (oversized sheet, part 11); `newsletter-nhcf` p6 (no drawing, 11 for 7); `arxiv-attention` p4 (1 for 2).

## Rulings

1. A hairline gutter of 3 to 5 pt between photographs counts as touching, 6.5 pt and more as apart. The readers disagreed (`26.5365.02` p8, `slides-cs231n` pp. 2, 27, 35), also after the build. **The owner may see it otherwise.** Cost if wrong: four rows of the reference; a smaller distance for images alone would have to be measured against photographs in pieces.
2. The graphic hint of a graphic in a figure stays in the flow as a marked placeholder until `FigureHintInserter` takes it out. Taken out at once it let two paragraphs of `26.0645.01` p19 run together, and no text may change. Cost: one flag on `FlowItem`; a profile without `FigureHintInserter` keeps the graphic hint.
3. A graphic that touches a figure only through another graphic keeps its hint. No page has the case. Cost: a hint too many.
4. An entry of the image list with a resolution under one pixel per inch is read with resolution 0 ("unknown") instead of being skipped. Skipped, a watermark on every page of a private sample had no entry, did not count as repeated and got a hint. Cost: none known.
5. `isScan()` leaves out entries whose printed size is unknown. Cost: one condition.
6. An image inside a group is looked up at the first place of the group, so the order of the definitions does not matter. Cost: a second short pass.
7. Entries on pages that the scan reading emptied are left out of the figures of the image list too. A scan document with some emptied pages may then give hints for the scans that are left (made-up, open point). Cost: superfluous hints there.
8. Images past the limit of 5000 cost a page its images, not its drawing; paths past the limit still refuse the page. Cost: such a page falls back on the image list.
9. When the image list could not be read, no placed images are handed on: no figure hints, as in 4.6.0. Cost: missing hints in a case that is reported.
10. `StructureDraft` built by hand without the lines per page reads as "no lines"; the README says so. Cost: a superfluous hint in a project that does it.
11. One private cover stays "decoration" in the reference, and `26.5190.01` pp. 49 to 53 are pictures, not scans. Cost: six rows.
12. The new reference reader shares its reading of files with `losses` only; six older copies in the corpus tool stay. Cost: none for a reading.
13. Two conditions in `SvgDrawingReader` that only save work have no test that fails without them. Cost: none for a reading.

Values of the plan that were wrong and are corrected in the tests: a box edge (240 instead of 255), the lines of `de-karlsruhe-ns` p1 (18, not 43) and of `bl-afp-2027-2030` p11 (4, not 2).

## Not checked

The host with poppler 20.11. The hints depend more on the drawing of `pdftocairo` than before, so the comparison there belongs to the release.

## Left open

All in `docs/open-points.md`, part 9 (the group `9Fb`).
