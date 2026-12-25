# Part 9, step 9Cb: a background is no graphic

Date: 2026-12-25. Branch: `feature/backgrounds-are-no-graphic`. Spec: `docs/superpowers/specs/2026-12-25-part-9cb-backgrounds-design.md` (with "Changed during the build"). Plan: `docs/superpowers/plans/2026-12-25-part-9cb-backgrounds.md`. Last step of part 9; the part is complete with it.

The owner chose way 1 in the brainstorming: `9Cb` builds only "nothing is lost". Sidebars as margin notes and the idea "text in a box as a section of its own" went to part 18.

## What was built

- **`9Cb.alpha`, the borders of a table row are no shape.** A filled path without a stroke that is made of two or more thin straight rectangles and nothing else (the borders of the cells of a row, drawn in one path) gives ruled lines and no shape as large as the row (`SvgDrawingReader::drawsOnlyRules()`; `PathSegments::of()` returns how many subpaths it left out).
- **`9Cb.beta`, background shapes.** A placed image, or a path with a visible fill whose largest subpath covers at least 95 % of the box of its path data (`PathOutline`), is a background shape. A region of nothing but background shapes carries their boxes: `VectorRegion::$backgroundBoxes`, new and public, turned with the page by `PageTurn`. A raster-only region carries none.
- **`9Cb.gamma`, the rule.** A region whose text stands on its backgrounds is no graphic (`GraphicRegionFilter::standsUnderText()`, asked first in `withoutRegionsOfText()`, so `HeadingDetector` and `VectorFigureStage` get the same answer): at least 90 % of the characters of the text the region holds (lines, and blocks with a box) stand on the backgrounds, a line standing on them when 70 % of its box is covered by the exact union of the boxes. A region without text stays a graphic.
- **`9Cb.delta`, ruled grids.** `GridGeometry::holdsAGraphic()` does not count a region with background boxes, so a ruled table with tinted cells keeps its grid.
- Standard profile version 38, `CacheKey::FORMAT_VERSION` 45. `PathOutline` is `@internal`; the public API grows by the one property (an optional last constructor argument), schema 2 is unchanged.

## Figures

At f7c445c against develop 7e0fe5d, poppler 26.10 (the measures were taken at d06adf4; the four commits after it change no document in any store):

- `bin/corpus run`: library 3 of 8 (bl-afp, bs-budget, gr-23.5237.03-synopse), general 2 of 65 (ch-efk-whistleblowing, newsletter-nhcf), bs-docs 8 of 166 (23.5237.03, 23.5344.03, 23.5345.03, 24.0790.02, 24.1391.01, 24.1692.01, 26.1326.01, 26.5340.02), private 0 of 8. The guardrail hits are the intended ones: 21 graphic hints gone and 13 tables more (the five documents of one content counted each).
- Per task: `9Cb.alpha` changes 26.1326.01 and 26.5340.02; `9Cb.beta` nothing; `9Cb.gamma` the synopses (five documents of one content), 24.1391.01, 24.1692.01, ch-efk-whistleblowing and newsletter-nhcf; `9Cb.delta` the synopses, 24.1391.01, 24.1692.01, bl-afp (one table more) and bs-budget (a header joined). After every task each changed document was byte-equal to the simulation the spec was written from.
- `bin/corpus losses`: 70 of 81 pages right (61 before): panel text 4/5 (0), sidebar 1/1 (0), tables 5/9 (1), diagrams 22/24, labels of graphics 8/11, the rest as before; `observed, no target`: form 1/5, unchanged. Per store: library 16/21, general 30/34, bs-docs 12/14, private 12/12. The estimate of the spec held.
- Unchanged: tables 39/39 found, 36/39 shapes, 627/648 rows, 0 missing numbers (private 2/2, 14/14); cells 9/9 (235/235); ruled tables of bs-docs 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40.
- `tools/check-reading-report.php`: 0 documents differ in all four stores. `composer check` green: 4136 unit, 133 integration tests.
- Text that returned: newsletter-nhcf +4247 characters (the article on the dark panel of p5, the headlines on the photographs of pp. 4, 7 and 8, the sidebars of p3), 26.1326.01 +2075, 24.1391.01 +470, 24.1692.01 +419, the synopses +126 each, ch-efk-whistleblowing +86.

## What the reviews found

Every task was reviewed (spec, then quality), then the whole branch, each by a subagent of its own.

- **All differences beside their pages** (13 documents): nothing that stops the merge. No label of a chart, map or diagram entered the text, no hint was added, no word was lost. Ten readings better, one equal, three mixed: 26.1326.01 (the goals are read, the traffic-light assessment beside them is silently missing, and three of the four grids are not read as tables), bl-afp p258 (a project plan read as a table in part), newsletter-nhcf p3 (text gained, the first note of the sidebar cut wrongly). bs-budget "text -6" and the 16 characters 24.1391.01 loses between `9Cb.gamma` and `9Cb.delta` are line-break hyphens, no loss.
- **The branch**: one measured slowdown (a box was built for every item of the document for every region with backgrounds: 0.97 s per call on bs-budget against 0.18 s, 0.25 s after the fix) and one gap (a block without area was held by no region, while its line was held by its centre). Both fixed in the branch, with stale docblocks and one more assertion; no document changes by them.
- **Two limits of the rule** that the reviews reproduced on made-up pages and that no page of the 247 documents shows; both wait for a decision of the owner, see "Rulings".
- The rendered pages were not looked at in a browser: the browser automation of the session did not start. The reviewer read the Markdown, the block lists and the HTML source. To be made up before the release.

Everything the reviews left is in `docs/open-points.md`: parts 9, 14, 16, 18, 21 and "Not assigned", each with this note as its source.

## Rulings

Calls of the main session during the build, not decided by the owner:

1. **A shape under a slanted matrix is no background shape.** The spec did not say; the upright box of a tilted rectangle is larger than the shape. Strict on purpose: where it is wrong, text stays reported as lost as before. Four filled paths of `altacv` p1 are the only ones it meets. An image placed with `<use>` under such a matrix still counts (219 placements in the corpora, no reading depends on it).
2. **A block is judged by its one box** (review of `9Cb.gamma`), as the spec says, although `HeadingDetector` judges the lines and `VectorFigureStage` the table made of them, so they can disagree: labels left and values right of one wide filled block stay as a table without a hint; labels on separate tinted chips go out as a table while a heading stays. Reach: regions whose tables cover under 60 % of them; no page in the corpora. Not changed; a possible amendment is that `VectorFigureStage` reuses the verdict taken on the lines.
3. **An organigram of solid boxes linked by connectors, and an image with labels and a few filled marks, keep their labels in the text without a hint** (final review). It is the rule as approved ("a connector does not end this"). Not changed, because a guard without a measured case would be built unmeasured (report §7.3); first measure how many of the regions the rule reads hold a connector or small marks.
4. Seven existing whole-object assertions on `VectorRegion` were adapted to the new property (`9Cb.beta`); no other existing test was edited.
5. The centre decides for a block without area too (final review), and two docblock wordings were corrected by the main session after the re-review.

## Dropped or left out

- **Data bars** (bs-budget p23): the rule that turns the page right lets the 33 label words of a real chart into the text (`26.5190.01` p26). Measured, not built.
- **The outline of text drawn with a stroke**: bears only on the form; forms are no target.
- **Sidebars as margin notes**, **text in a box as a section**: part 18.
- **Light tints**: still no drawing; part 21 reads them itself.
- A hollow frame (a filled ring) counts as a background shape by the rule of the largest subpath (`rfc9110` 585 paths, `manual-midea` 9); no region of them is all backgrounds.

## For release 4.6.0

- README, "Upgrading from 4.5.0": `VectorRegion::$backgroundBoxes` (a project that builds or copies regions itself must carry it; a region serialized by an older version cannot be read), profile version 38, cache format 45, text on photographs, panels and tinted cells is read, ruled tables with tinted cells are tables; and what `9Bc` left for that section (`docs/open-points.md`, part 9, "Next release").
- On the host with poppler 20.11: whether the fills of panels and cells and the borders of table rows are written as on 26.10, and whether filled shapes come with matrices that are upright only up to rounding noise (the test for an upright matrix compares with exact zeros).
- The look at the rendered pages in a browser: newsletter-nhcf, one synopsis, 24.1391.01 p8, 26.1326.01 p18.
