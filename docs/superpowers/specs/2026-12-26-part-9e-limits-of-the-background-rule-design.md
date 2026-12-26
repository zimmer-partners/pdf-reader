# pdf-reader: step 9E, the limits of the rule for backgrounds

Date: 2026-12-26. Status: the three ways were shown to the owner on example pages and agreed on 2026-12-26; a builder check found one limit of the first guard, places the design had not named and the need to write the made-up pages down, all taken in; approved by the owner on 2026-12-26. Plan: `docs/superpowers/plans/2026-12-26-part-9e-limits-of-the-background-rule.md`. Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. The rule it amends: `docs/superpowers/specs/2026-12-25-part-9cb-backgrounds-design.md` and `docs/session-notes/2026-12-25-part-9cb-backgrounds.md`, "Rulings" 2 and 3. Handover: `docs/session-notes/2026-12-25-release-4.6.0-handover.md`.

## Intent

Since `9Cb` a region of drawn shapes is either a graphic (its text leaves the document, a hint takes its place) or the background of its text (the text is read, no hint). A region is a background when it consists of nothing but background shapes (filled rectangles, placed images) and its text stands on them.

The reviews of `9Cb` built three page shapes on which this rule decides wrongly. No page of the 247 documents shows them, but each is an ordinary way to draw a page, and each lets the labels of a figure into the text without a hint, or reads a figure in part. The owner decided on 2026-12-26 that they are guarded before release 4.6.0.

`9E` builds the three guards.

## Goals

- An organigram of filled boxes that hang together only through connecting lines is a graphic: its labels leave the text and are listed, and it gets its hint. One limit stays, older than `9Cb`: where the labels line up so well that the tables made of them cover 60 % of the region or more, the region counts as the decoration of a table and the labels stay as a table (see "Measured", point 4).
- An image with labels and nothing but small filled marks on or beside it is read like the image alone: its labels leave the text and are listed, other text stays.
- A region is judged once. What the first stage that asks decides (graphic, or text) holds for every later stage of the same run, whatever the stages between have made of its lines.
- No region of the four corpora changes its reading but the one the owner approved: `ch-sz-stipendium-form` p3.
- Additive: no new block kind, schema 2 unchanged, the public API grows by optional members only.

## Non-goals

- **Step `9F`** (wide figures get their hint). Measured in this session and put off by the owner to a step of its own after the release: see "Step `9F` is not built here".
- **Ruled grids.** `GridGeometry::holdsAGraphic()` keeps its rule of `9Cb` (a region that carries background boxes refuses no grid). The mark of `9Ea` is not asked there: 277 regions of nothing but backgrounds hold a connector that bridges a gap, 272 of them the tinted bands of the tables of `bs-budget-2027`, which must keep their grids.
- **Forms.** They are observed and no target (decision of 2026-12-25). `9Ec` changes one page of a form as a side effect, which the owner has seen and approved; it is reported, and no other form page is worked on.
- **The bound of 90 %** of the text on the backgrounds, chosen and not measured: untouched.
- **What the text of a real graphic becomes**: part 18.

## Anti-goals

- A tinted table, a panel or a photograph with a headline that is read today is taken as a graphic.
- A ruled table with tinted cells loses its grid.
- A figure is read in part: some of its labels in the text, the rest listed.
- The guard of one case is built without the guard of another and makes a page worse than today (see "Measured", point 4).

## Measured (develop at 142a54e, poppler 26.10; throwaway scripts of the session, four stores, 247 documents)

The scripts were a copy of `src/` that writes down every group of shapes `SvgDrawingReader` builds (its parts, the connectors that join it) and every answer of `GraphicRegionFilter::withoutRegionsOfText()` with the stage that asked, and three patched copies for the simulations, all run through `tools/render-corpus.php`. The copy that only writes down gives the output of `develop` byte for byte.

### 1. The two stages get different answers for 312 of 734 regions

`HeadingDetector` and `VectorFigureStage` both ask for 734 regions. For 312 of them at least one of the three questions is answered differently, always the same way round: text at the first asking, graphic at the second, because the lines that carried the first answer have become tables in between.

| Question | Answers that differ | Where |
| --- | --- | --- |
| Rows of values (`holdsRowsOfValues()`) | 293 | `bs-budget-2027` 284, `bl-afp-2027-2030` 7, `26.1574.01` 1, `26.5197.02` 1 |
| Running text (`holdsRunningText()`) | 9 | `bs-budget-2027` 3, `irs-f1040` 2, `zh-budgetentwurf-2027` 1, `26.1574.01` 1, `26.5197.02` 1, `ch-sz-stipendium-form` 1 |
| Background under text (`standsUnderText()`) | 10 | the tinted tables of `9Cb`: the five synopses, `24.1391.01` pp. 8 and 9, `24.1692.01` p45 |

On all pages but one the later checks of `VectorFigureStage` give the right result anyway (the region is the decoration of a table, or holds a table of values). The one page is `ch-sz-stipendium-form` p3: the first stage refuses the region as running text and makes headings of some of its lines, the second takes it as a graphic and removes the rest. The page is read in part: eight headings and one hint.

### 2. Simulation: the first answer holds

- For the question about backgrounds alone: no document of the 247 changes.
- For the whole answer (all three questions): one document changes, `ch-sz-stipendium-form`. Its page 3 is read whole (the eight headings, 16 paragraphs and one table of three rows), and the hint of the page goes. Nothing else changes in any store.

### 3. Connectors

- 23 regions are read as the background of their text. Two of them hold connectors (`26.0720.01` p18 in two stores, 73 each: the rules of its tables), and none holds a connector that bridges a gap, that is, one that joins shapes which do not lie close enough to be joined by themselves.
- Of the 354 graphics of nothing but background shapes, 277 hold a bridging connector: 272 regions of `bs-budget-2027`, the tinted bands of its tables (p17 looked at; one or two of their many rules bridge a gap between two bands), and five graphics of `bl-afp-2027-2030` (pp. 76, 125, 173, 258, 377, among them the bar chart of p76 and the project plan of p258; every connector bridges). None of the 277 is read as a background, so a guard in the rule for text changes none of them; a guard in the reader that took their background boxes away would hand the 272 regions back to `GridGeometry::holdsAGraphic()` as graphics.

### 4. The cases depend on each other

Two made-up pages, read with `develop`, with the first answer holding (point 2) alone, and with all three guards:

| Page | `develop` | First answer alone | All three guards |
| --- | --- | --- | --- |
| Organigram of seven filled boxes as a tree, joined by connectors | the seven labels are one paragraph, no hint | the same | hint, labels listed |
| Organigram of ten filled boxes in rows and columns, joined by connectors | hint, labels listed | the box on top a paragraph, the nine others a table of 3 by 3, no hint | hint, labels listed |

The second page is right today only by the fault of point 1: its lines stand on the boxes, the table made of them does not (its one box spans the gaps between the rows). So the guard for connectors must be in place before the first answer holds.

A second condition makes that page a graphic, found by the builder check: its table covers 57.8 % of the region, just under the 60 % from which `VectorFigureStage::isDecorationOfATable()` leaves a region without effect. The same page with five rows of three boxes (the table covers 71.6 %) is read as a paragraph and a table of 5 by 3 without a hint, by `develop` and with all three guards alike. That rule is older than `9Cb` and stays: the mark of `9Ea` cannot lift it, because the 272 regions of tinted bands of `bs-budget-2027` (point 3) carry the same mark and are kept as tables by exactly this check.

### 5. Images with marks

- 79 groups of at least an inch in both directions hold an image and another shape. In none of them are all other shapes filled marks under an inch in both directions.
- The ten regions with an image that are read as a background all hold a filled shape of at least an inch in one direction; the smallest is the title panel of `ch-efk-whistleblowing` p1 (311 by 57 pt). `slides-cs231n` p29 holds two small filled shapes (41 by 32 and 37 by 26 pt) beside one of 137 by 113 pt, and is no background today.
- Made-up page (a plan as an image of 420 by 260 pt, six labels of 8 pt, three filled squares of 6 pt; body text 11 pt): without the squares the six labels leave the text, with them they stay as four loose paragraphs. With the guard both read alike.

### 6. All three together

The copy with the three guards changes `ch-sz-stipendium-form` and no other document of the four stores; its output for that document equals the simulation of point 2.

## Approaches

For the three cases one way each was laid before the owner on 2026-12-26, with the made-up pages of points 4 and 5 and the form page side by side (page, reading today, reading after). The owner chose "after" for the organigram and the image with marks, and "wide" for the first answer.

**The first answer.** Two widths:

1. Narrow: the first answer holds for the question about backgrounds only. Changes no document; leaves `ch-sz-stipendium-form` p3 read in part and the open point about `holdsRunningText()` and `holdsRowsOfValues()` open.
2. **Wide (chosen):** the first answer holds for the whole verdict. One rule ("a region is judged once"), one more page read whole.

Weighed and dropped: judging a table by the boxes of its cells instead of its one box. It would cure the two page shapes of "Rulings" 2 only, needs geometry that table blocks do not carry, and leaves the two stages asking twice.

**Connectors.** Where the guard sits:

1. **In the rule for text (chosen):** the region carries a mark, and `standsUnderText()` refuses a marked region. Ruled grids are untouched.
2. In the reader: a group joined through a bridging connector carries no background boxes. Simpler (no new member), but it turns the 272 regions of tinted bands into graphics for the ruled grids (point 3).
3. In the rule, from the background boxes alone (group them again by nearness and see whether they fall apart). No new member, but it copies the grouping of the reader into a second place and cannot know which connectors there were.

**Marks.** What a mark is:

1. **A filled shape under an inch in both directions (chosen).** An inch is the measure the reader already has for "large enough to be a graphic" (`MIN_GRAPHIC_SIDE_POINTS`); no new bound. The corpora leave the space between 6 pt (made-up) and 57 pt (the smaller side of the smallest panel that carries text) empty, and that panel passes by its width.
2. A new bound in points near the size of a legend swatch (14 pt, the largest mark of `bs-budget-2027` p13). A new absolute value without a real case on either side (report §7.3).
3. By the text: a shape no line stands on. The reader does not know the text, and the rule for text does not know which boxes are images.

## Design

### `9Ea`: boxes that hang together only through connectors (`SvgDrawingReader`, `DrawingBox`, `VectorRegion`, `PageTurn`, `GraphicRegionFilter`)

- `SvgDrawingReader::groups()` first joins the shapes that overlap or lie at most 6 pt apart, then the shapes a connector touches. A connector **bridges** when the shapes it touches did not all belong to one group after the first step. A group that came about through at least one bridging connector is **joined by connectors**.
- The group hands this on (`DrawingBox`; the fact belongs to the finished group, since the methods that copy a single box, `asBackground()`, `asConnector()`, `widenedBy()`, `intersectedWith()`, `joinedWith()`, build a new box and would drop it), and the region made of it carries it: `VectorRegion` gets one more optional constructor argument after `backgroundBoxes`, a boolean, false by default. `PageTurn::turnRegion()` carries it over.
- `GraphicRegionFilter::standsUnderText()` answers no for a region joined by connectors, as it does for a region without background boxes. Nothing else asks the mark: the region keeps its background boxes, and `GridGeometry::holdsAGraphic()` is unchanged.
- The region is then judged like any graphic: `holdsRunningText()` and `holdsRowsOfValues()` may still refuse it, and in `VectorFigureStage` the decoration of a table and a table of values still stand. So a tinted table with a bridging rule that was never read by the rule for backgrounds stays what it is.

### `9Eb`: an image with nothing but marks (`SvgDrawingReader`, `DrawingBox`)

- A **mark** is a background shape that is no image and is under an inch (`MIN_GRAPHIC_SIDE_POINTS`) in both directions.
- A group that holds at least one image, at least one other shape, nothing but background shapes, and no other shape than marks, is read **like a group of images alone**: its region is raster-only, carries no background boxes, and needs one shape to be a graphic, not four (so an image with one or two marks is a region too; today it is none, and its labels stay in the text).
- Everything that holds for a raster-only region holds for it: only labels leave the text (`GraphicRegionFilter::looksLikeALabel()`), the region gets no hint of its own (the figure hint counts the image), no table is taken for it (`VectorFigureStage::holdsATableOfValues()`, `liesInside()`), a turned label beside it is judged as one beside an image (`RotatedLabelJudge::standsBesideAVectorGraphic()`), and it refuses a ruled grid and a grid of amounts (`GridGeometry::holdsAGraphic()`, asked by `RuledGridRefiner` and `AmountGridFinder`). Its count of shapes still includes the marks, which `GraphicRegionFilter::holdsRunningText()` reads (12 lines per shape).
- A group with a filled shape of an inch or more in one direction beside its images is unchanged (the panels on the photographs of `newsletter-nhcf`, the title panel of `ch-efk-whistleblowing`), and so is a group with a shape that is no background.

### `9Ec`: a region is judged once (`GraphicRegionFilter`, `StructureDraft`, `HeadingDetector`, `VectorFigureStage`)

- The answer of `GraphicRegionFilter::withoutRegionsOfText()` (which regions of the draft are graphics) is kept in the draft: `StructureDraft` gets one more optional property and its `with…()` method, empty of an answer by default ("nobody has asked yet" must differ from "no region is a graphic"). `StructureDraft::fromLayout()` and each of the nine existing `with…()` methods build a new draft argument by argument; every one of them must carry the answer on, else it is lost at the first `withItems()`, which `HeadingDetector` calls itself.
- The first stage that asks stores the answer; in the standard profile that is `HeadingDetector`, which runs while every line is still a line. A later stage finds the answer in the draft and takes it instead of asking again; `VectorFigureStage` does so. A profile without `HeadingDetector` behaves as today: `VectorFigureStage` asks and is the first.
- The later checks of `VectorFigureStage` are unchanged and still see the tables: the decoration of a table, a table of values, a region inside an accepted one.
- `HeadingDetector::apply()` returns a draft that carries the answer also when it finds no heading.

### `9Ed`: versions and records

- `Profile::STANDARD_VERSION` 40 and `CacheKey::FORMAT_VERSION` 47 in one `Chore:` commit, because a reading changes (the cache holds documents only, no region and no draft).
- README, "Upgrading from 4.5.0": the new member of `VectorRegion` beside `backgroundBoxes` (a project that builds or copies regions itself carries both), the new member of `StructureDraft` (a project that builds drafts itself need not set it; a stage of a project is not affected), the versions, and one sentence each for the three guards.
- The session note of the step, `docs/open-points.md` (the two points `9E` removed, the commit names what closed them; what the step leaves added), `CLAUDE.md` "State", the roadmap and the handover of the release.

### Tasks

The plan names their points. Their cut and order, so that the corpus comparison shows which change caused which difference, and so that no state between two commits reads a page worse than `develop` (point 4 of "Measured"):

- `9Ea`: the mark for groups joined by connectors and its guard in the rule. Commit, then the four corpora compared (expected: no document changes).
- `9Eb`: an image with nothing but marks is read like the image alone. Commit, then the four corpora compared (expected: no document changes).
- `9Ec`: a region is judged once. Commit, then the four corpora compared (expected: `ch-sz-stipendium-form` and no other).
- `9Ed`: versions, README, measures, records.

## Step `9F` is not built here

Measured on 2026-12-26: ten images of the four stores are at least an inch high, stand on at most two pages and are left out by `FigureFilter::MAX_ASPECT_RATIO` alone. The session looked at all ten:

| Image | What it is | A figure |
| --- | --- | --- |
| `24.1391.01` p9 (ratio 4.98) | flow diagram "Abbildung 1" | yes |
| `25.1220.01` p4 (5.01) | a table set as a picture | yes |
| `25.0711.01` p31 (4.54) | a text box set as a picture, on a slide | yes |
| `newsletter-nhcf` p4 (4.18), p7 (4.63), `ch-hochdorf-hy23` p1 (8.23) | one strip of a photograph that the PDF holds cut into pieces | no |
| `ch-efk-whistleblowing` p1, twice (4.19, 4.27) | the soft shadow under a title panel | no |
| `26.5331.01` p1 (4.86) | the second piece of a signature, on a sheet of 34 by 48 inches | no |
| one private sample, p2 (4.07) | one layer of a scanned page | no |

No bound on the ratio separates the two groups. What does in these ten: the three figures are stored without loss (the column `enc` of `pdfimages -list` says `image`), the seven others as JPEG, JPEG 2000 or JBIG2. A simulation of "an image stored without loss is not bound by the ratio" changes exactly the three pages, each rightly.

The owner refused that way on 2026-12-26: how an image is stored is a sign of what it holds, not the thing itself. `9F` shall judge an image by its place on the page (text of the page stands on it; another image adjoins it). That needs what the library does not have today, the place of each image of the image list in the page drawing, and is a step of its own after release 4.6.0. The release appears without a hint for the diagram of `24.1391.01` p9. The point `9F` of `docs/open-points.md` carries the measure and the decision.

## Open points gone through (`docs/open-points.md`, 2026-12-26)

Points with the target `9E`:

- A block is judged by its one box, so the two stages can answer differently ("Rulings" 2): taken in as `9Ec`. Both page shapes of the point are read consistently once the first answer holds (labels and values beside a wide filled block: a graphic at both stages; labels on separate tinted chips without connectors: text at both).
- An organigram of solid boxes with connectors, and an image with a few filled marks ("Rulings" 3): taken in as `9Ea` and `9Eb`. What the point asked to be measured is measured (points 3 and 5).

Points that touch the same classes, causes or pages:

- `9Cb`: `holdsRunningText()` and `holdsRowsOfValues()` count lines only, so a region they refuse first can be taken later: taken in, closed by `9Ec` (the case the point had not seen is `ch-sz-stipendium-form` p3). The second half of the point (`VectorFigureStage` takes a table by `shareInside()`, which is 0 for a table whose box has no area) stays.
- `9Cb`: a chart of nothing but filled rectangles, or an image grouped with filled rectangles, inside a ruled grid no longer refuses the grid: the second half is cured in part by `9Eb` (an image with nothing but marks refuses a grid again), the rest is put off. The mark of `9Ea` cannot serve there as it is (point 3); the point is worded anew with both.
- `9Cb`: the bound of 90 % is chosen, not measured: put off, untouched.
- `9Cb`: a shape under a slanted matrix, hollow frames, thin pieces: untouched.
- `9Cb`, code (the quadratic measure of the covered area, the three tokenizers, names that do not follow A1): put off; `standsUnderText()` is touched by one condition only.
- `SvgDrawingReader` counts the stroke of outlined text as shapes (bears on the form): put off, no target.
- `9F`: not built here, see above; the point is worded anew.
- `slides-cs231n` (112 words) and the charts of bs-docs (about 2460 words) taken as text of a graphic: untouched, parts 18 and 20.
- Part 20, forms observed: `ch-sz-stipendium-form` p3 changes; reported with the line `observed, no target` of `bin/corpus losses`.

Points this step leaves, to be added: an organigram of filled boxes whose labels form tables that cover 60 % of its region or more stays a table without a hint (made-up page of five rows of three boxes; older than `9Cb`); an organigram of filled boxes that touch or lie within 6 pt of each other, without a bridging connector, is still read as a background (made-up; no case); a filled mark of an inch or more in one direction beside an image (a long thin legend bar) still makes the region a background; a profile whose first asking stage runs after tables exist judges with fewer lines than the standard profile. Found on the way and not part of the step: a photograph that the PDF holds cut into pieces is counted as several figures (`newsletter-nhcf` p4: "6 Abbildungen" for one photograph); `26.5331.01` p1 has a figure hint although the letter holds only a signature (its first piece counts as a figure; the sheet is 34 by 48 inches, so an inch is no measure there); layers of a scanned page counted as figures (one private sample).

## Proof

- Test first. Every condition has a test that fails without it:
  - `9Ea`: a bridging connector marks the group; a connector between shapes that are joined anyway does not; the mark survives the turn of a page; a marked region with all its text on its boxes is no background; the same region without the mark is.
  - `9Eb`: an image with three marks is raster-only and carries no boxes; an image with one mark is a region; an image with a filled shape of an inch in one direction is unchanged; an image with a mark and a shape that is no background is unchanged.
  - `9Ec`: the second stage takes the stored answer although its own answer would differ (in both directions); a stage that asks first stores it; `VectorFigureStage` alone asks itself; `HeadingDetector` hands the answer on when it finds no heading; the answer survives every `with…()` method of the draft.
  - The dependency of "Measured", point 4: the organigram in rows and columns of the appendix keeps its hint through the standard profile (it fails with `9Ec` alone).
- Fixtures. The three page shapes have no real page, so their tests use made-up drawings and lines (as the reviews of `9Cb` did); this is said beside each. The pages that must stay as they are and the one that changes are real pages of public documents, with their source beside them: `26.0720.01` p18 (connectors, none bridging: stays a background), one tinted table of `bs-budget-2027` with a bridging rule (keeps its background boxes and its grid), `ch-efk-whistleblowing` p1 (a panel under an inch high beside images: stays a background), `ch-sz-stipendium-form` p3 (read whole). The plan may choose others that show the same; a drawing over the size a file may have is cut down as in `tests/fixtures/svg/gr-25.0711.01-page-18.svg`.
- `composer check` green before every commit.
- `bin/corpus run develop HEAD` on the four corpora after `9Ea`, `9Eb` and `9Ec`; snapshot files compared with `cmp`. `losses` on the four, `tables`, `cells`, `columns`, `pages`, `frames` against the figures to hold in `CLAUDE.md`. The line `observed, no target` (form 1/5) is reported with its new value.
- `ch-sz-stipendium-form` p3 is read beside its page by a review subagent and looked at in a browser by the owner (the session's browser did not start on 2026-12-26).
- After the step the points 4 and 5 of the handover of the release are repeated: the comparison on the host with poppler 20.11 (expected there as here: one document more than at 864e31b) and the four comparisons against 4.5.0.

## Left to the builder

- The names of the new members and methods (guideline A1), and the type in which the draft keeps the answer.
- How the group hands the two facts of `9Ea` and `9Eb` to the region (`DrawingBox` is internal).
- How a later stage tells "no answer yet" from "no region is a graphic".
- Whether `GraphicRegionFilter` or the stages write the answer into the draft, as long as every stage that asks goes the same way.

## Changed during the build

- `9Eb`: an image with marks needs at least one image that is itself an inch (`MIN_GRAPHIC_SIDE_POINTS`) wide and high. "At least one image" alone turned a table of tinted cells with a pictogram, and an organigram with a small portrait, into an image. The condition "at least one other shape" fell away: it changes no region.
- "An image with one or two marks is a region too" therefore holds for an image of an inch or more in both directions.
- "Always the same way round" ("Measured", point 1) is a measure of the 734 regions of the corpora. The code allows the other way round (footnotes, the body size on an image): `docs/open-points.md`, part 9.
- The anti-goal "a panel … that is read today is taken as a graphic" holds for every page of the corpora, not for every page that can be drawn: panels with a few sentences each that short lines join are a graphic (made-up pages of the branch review; ruling 5 of the session note, `docs/open-points.md`, part 9).
- `SvgDrawingReader::groups()` was split into named steps in a `Refactor:` commit between `9Ea` and `9Eb`; the facts of a finished group are set in `buildFinishedGroups()`.
- Rulings and what the reviews found: `docs/session-notes/2026-12-26-part-9e-limits-of-the-background-rule.md`.

## Calls of the session, not decided by the owner

- The guard for connectors sits in the rule for text and leaves the ruled grids alone (measured, point 3).
- A mark is measured by the inch the reader already uses; an image with one or two marks becomes a region, which it is not today.
- The order of the tasks (connectors before the first answer), from point 4.
- One raise of the versions for the step, in a commit of its own, as in `9Cb`.
- `9F` keeps its name. Its place was left to the owner, who set it on 2026-12-26: right after release 4.6.0, before part 21.
- The limit of the first guard (labels that form a table over 60 % of the region or more) is left as it is and listed as an open point; lifting it with the mark of `9Ea` would turn the tinted tables of `bs-budget-2027` into graphics.

## Appendix: the made-up pages

Sheets of 595 by 842 pt, origin at the lower left as in PDF, Helvetica. Each has a title of 16 pt at (70, 770), body text of 11 pt in lines 15 pt apart (two or three full lines from y = 740 down above the drawing, three below it from y = 450 on the organigrams and from y = 410 on the plan, so that 11 pt is the size of the body text), and nothing else. Rectangles are given as x, y, width, height and filled with one `re f` each; connectors are single stroked lines 0.75 pt wide, black; a label is 9 pt and starts 10 pt right of and 11 pt above the lower left corner of its box. The fill is the RGB colour 0.62 0.77 0.92.

**Organigram as a tree** (seven boxes, six connectors). Boxes: (207, 640, 180, 30), (100, 590, 180, 30), (315, 590, 180, 30), (70, 540, 142, 30), (226, 540, 142, 30), (382, 540, 142, 30), (226, 490, 142, 30). Vertical connectors, x from y to y: 243 from 640 to 620, 351 from 640 to 620, 150 from 590 to 570, 250 from 590 to 570, 440 from 590 to 570, 297 from 540 to 520.

**Organigram in rows and columns** (ten boxes, nine connectors). One box (70, 640, 454, 30); three rows at y = 590, 540 and 490 of three boxes each at x = 70, 227 and 384, 140 by 30. Vertical connectors at x = 140, 297 and 454, each from 640 to 620, from 590 to 570 and from 540 to 520. With two more rows at y = 440 and 390 and their connectors (the body text below moved down accordingly) it is the page of the limit that stays.

**Plan with marks.** An image of 420 by 260 pixels placed 420 by 260 pt at (87, 440). Six labels of 8 pt on it, each at a height of its own: at (147, 630), (372, 615), (362, 510), (349, 472), (319, 680), (132, 495). Three filled squares of 6 by 6 pt in three colours at (309, 679), (339, 471), (137, 629). Without the squares it is the page of comparison.

The generator of the session (Python, writes the PDFs byte by byte) and the readings shown to the owner lay in the scratchpad of the session and are not kept; the plan decides whether the tests build these pages as drawings and lines by hand or keep generated files with a note that they are made up.
