# Step 9Cb: A Background Is No Graphic Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The text that stands on a background (a photograph, a tinted panel, the tinted cells of a table) stays in the document, the borders of a table row are no shape of a graphic, and a ruled table with tinted cells is read as a table.

**Architecture:** `SvgDrawingReader` learns two things about a drawn path: that a filled path of nothing but thin rectangles draws rules and is no shape, and whether a shape is a background shape (an image, or a fill that fills its box). A region made of nothing but background shapes carries their boxes (`VectorRegion::$backgroundBoxes`). `GraphicRegionFilter` refuses such a region as a graphic when the text it holds stands on those boxes, for both stages that ask it; `GridGeometry::holdsAGraphic()` no longer lets such a region refuse a ruled grid.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-25-part-9cb-backgrounds-design.md` (read it whole; its section "Measured" holds the evidence for every rule and bound below). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Handover: `docs/session-notes/2026-12-25-part-9cb-handover.md`. Open points: `docs/open-points.md` (gone through for the spec on 2026-12-25; none was added since).

## Global Constraints

- Branch `feature/backgrounds-are-no-graphic` (`git flow feature start backgrounds-are-no-graphic`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are named `9Cb.alpha`, `9Cb.beta`, ...; their points are plain numbers, always named with their task ("`9Cb.gamma`, point 3").
- Test first. Every guard is pinned: its test fails when the guard is removed (check by removing it once, and say so in the report of the task).
- The bounds are those of the spec and are named constants with a docblock that says where they were measured: a background shape fills at least **95 %** of the box of its path data; a region stands under text when at least **90 %** of the characters of the text it holds stand on its backgrounds; a line or a block belongs to a region, and stands on the backgrounds, with at least **70 %** of its box (`GraphicRegionFilter::MIN_LINE_SHARE_INSIDE`, no new constant).
- No new block kind, schema 2 unchanged. The public API grows by exactly one optional constructor argument and property, `VectorRegion::$backgroundBoxes`; `tests/Unit/PublicApiTest.php` stays green without an edit to its list. Every new class is `@internal`.
- No words of a language in the code. Nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository.
- Fixtures are real pages of public documents with their source in `tests/fixtures/SOURCES.md`; no file over about 1 MB. The four new pages are cut and stripped by the main session and handed to the task that needs them (recipe: `9Cb.beta`, point 1).
- The names of classes, methods and constants below are the interfaces between the tasks; inside a class the builder is free.
- Each of `9Cb.alpha`, `9Cb.gamma` and `9Cb.delta` is one commit that changes a reading, so that the corpus comparison shows which change caused which difference; `9Cb.beta` changes no reading. The versions are raised once, in `9Cb.epsilon`.
- Implementation by Opus subagents (`medium`; `high` for `9Cb.gamma`), review of each task and of the branch by Fable (`high`); no forks. The main session briefs, runs the corpus comparisons, integrates and commits.
- `composer check` (it runs the integration tests) is green at the end of every task.
- Corpus commands for the four stores: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"; `php bin/corpus run A B` takes the same `--corpus`, `--store`, `--manifest` options and compares committed states only. Each `bin/corpus` call stands alone. Scratch scripts and rendered pages go to the scratchpad of the session, never into the repository.
- Forms are observed and no target: what a task does to the line `observed, no target` of `bin/corpus losses` and to the four forms is reported, and justifies nothing.

## Review Focus

1. A page turned upright (a sheet set sideways) with a region of backgrounds: the boxes are turned with the region, so the rule finds the text on them. Test in `9Cb.beta` (point 4).
2. Background shapes that overlap or are drawn twice (the tinted cells of the synopses): the covered share of a line is never counted twice and never exceeds 1, and a line across two cells side by side counts as covered. Test in `9Cb.gamma` (point 2).
3. A line or a block without height or width inside a region of backgrounds: no division by zero; its centre decides. Test in `9Cb.gamma` (point 2).
4. Path data that is no outline: one point, all points on one line, an unknown command, a subpath of more than 1000 points: the share of the box is 0, no exception, and the limit on the bytes of path data refuses as before. Tests in `9Cb.alpha` (point 1) and `9Cb.beta` (point 2).
5. Poppler 20.11 writes the paint into the `style` attribute (`style="fill:rgb(…);stroke:none"`): a row of borders and a background shape painted that way are read as with attributes. Tests in `9Cb.alpha` (point 3) and `9Cb.beta` (point 4).

## File Structure

- `src/Layout/` new: `PathOutline.php` (how much of its box a path fills). Modified: `PathSegments.php` (says how many subpaths it left out), `SvgDrawingReader.php` (rows of borders are no shape; background shapes), `DrawingBox.php` (carries the background shapes it is made of), `VectorRegion.php` (`$backgroundBoxes`), `PageTurn.php` (turns them), `GridGeometry.php` (`holdsAGraphic()`).
- `src/Structure/`: `GraphicRegionFilter.php` (the rule). `HeadingDetector.php` and `VectorFigureStage.php` are not changed: both ask `withoutRegionsOfText()`.
- `src/Profile/Profile.php`, `src/Cache/CacheKey.php`: the versions, in `9Cb.epsilon`.
- `tests/Unit/Layout/` new: `PathSegmentsTest.php`, `PathOutlineTest.php`, `GridGeometryTest.php`. Modified: `SvgDrawingReaderTest.php`, `VectorRegionTest.php`, `PageTurnTest.php`.
- `tests/Unit/Structure/` new: `GraphicRegionFilterBackgroundsTest.php` (the rule on built items), `BackgroundRegionsRealPagesTest.php` (real pages through the layout reader and the standard profile). Modified: `VectorFigureStageTest.php`, `HeadingDetectorTest.php`.
- `tests/fixtures/`: `svg/gr-24.1391.01-page-8.svg`, `layout/columns/gr-24.1391.01-p8.xml`, `svg/newsletter-nhcf-page-8.svg`, `layout/columns/newsletter-nhcf-p8.xml`, `svg/bl-afp-2027-2030-page-76.svg`, `layout/columns/bl-afp-2027-2030-p76.xml`, `svg/gr-23.5237.03-synopse-page-24.svg`, `layout/columns/gr-23.5237.03-synopse-p24.xml`; `SOURCES.md`. Already there and used: `svg/gr-26.1326.01-page-11.svg`, `-page-12.svg`, `layout/columns/gr-26.1326.01-p11-p12.xml`, `svg/bl-afp-2027-2030-page-18.svg`, `svg/ratschlag-25.0711.01-page-11.svg`.

---

### Task 9Cb.alpha: The borders of a table row are no shape

**Files:**
- Modify: `src/Layout/PathSegments.php`, `src/Layout/SvgDrawingReader.php`
- Test: `tests/Unit/Layout/PathSegmentsTest.php` (new), `tests/Unit/Layout/SvgDrawingReaderTest.php`, `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php` (new)

**Interfaces:**
- Produces: `PathSegments::of(string $pathData): \Generator` keeps what it yields and now **returns** (`Generator::getReturn()`) the number of subpaths it left out, as `int`: a subpath with a curve (`C`, `Q`) or with more than 1000 points counts, a subpath of fewer than two points (the lone `M x y` that pdftocairo writes after `Z`) does not; path data with an unknown command yields nothing and returns 0. Type: `\Generator<int, array{points: list<array{float, float}>, isClosed: bool}, mixed, int>`.
- Produces: `BackgroundRegionsRealPagesTest` with the helper `private function read(string $layout, array $drawings): Document` (`$layout` a file name in `tests/fixtures/layout/columns/` without extension, `$drawings` the file names in `tests/fixtures/svg/` by page index): it reads the layout with `PopplerXmlLayoutReader::read($xml, $rules)`, where `$rules` answers `SvgDrawingReader::readRuledLines()` of the drawing of each page asked, gives the layout the regions of `SvgDrawingReader::read()` with `withVectorRegions()` and structures it with `DocumentStructurer::forProfile(Profile::standard())`. `9Cb.gamma` and `9Cb.delta` add their pages to this class. Pattern: `tests/Unit/Structure/RotatedLabelReaderRealPagesTest.php::readPage()`.

The rule (spec, "The borders of a table row"): a path that paints a visible fill and **no stroke at all** (`visiblePaintOf()` gives `strokeWidth === null`; a white stroke is a stroke), that has **at least two** subpaths of straight lines, **all** of them thinner than a shape may be (the smaller side of the box of the subpath, after the transform of the path, under `MAX_RULE_THICKNESS_POINTS`), and of which `PathSegments` left **none** out, draws ruled lines and is no shape: `boxOfPath()` answers null for it. `readRuledLines()` reads its subpaths as rules already and is not changed.

- [ ] **Point 1: Write the failing tests of `PathSegments`**

`tests/Unit/Layout/PathSegmentsTest.php`, each test iterating the generator to its end and then asking `getReturn()`:

```php
public function testLeavesNothingOutOfAPathOfStraightSubpaths(): void
// 'M 0 0 L 10 0 L 10 1 L 0 1 Z M 0 0 M 0 5 L 10 5 L 10 6 L 0 6 Z M 0 5 ' yields 2 subpaths, returns 0

public function testCountsASubpathWithACurveAsLeftOut(): void
// 'M 0 0 L 10 0 L 10 1 L 0 1 Z M 20 0 C 25 0 30 5 30 10 L 20 10 Z ' yields 1, returns 1

public function testCountsASubpathOfTooManyPointsAsLeftOut(): void
// one subpath of 1001 points yields 0, returns 1

public function testAPathWithAnUnknownCommandGivesNothingAndLeavesNothingOut(): void
// 'M 0 0 A 5 5 0 0 1 10 10 ' yields 0, returns 0
```

- [ ] **Point 2: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout/PathSegmentsTest.php`
Expected: FAIL (`getReturn()` gives null).

- [ ] **Point 3: Write the failing tests of the reader**

In `SvgDrawingReaderTest`, with a new helper beside `box()`:

```php
/**
 * The borders of the cells of one table row as 26.1326.01 draws them: one path of thin rectangles (0.48 pt), the left
 * and the right border of a row $width wide and $height high, and whatever $more adds to the path data.
 */
private function rowBorders(float $left, float $top, float $width, float $height, string $more = '', string $paint = 'fill="rgb(0%, 0%, 0%)" fill-opacity="1"'): string
```

Four rows of 200 by 40 pt under each other (`rowBorders(100, 100 + 40 * $row, 200, 40)`) are one region today (four shapes, 200 by 160 pt). The tests:

```php
public function testTheBordersOfTableRowsDrawnAsOneFilledPathEachAreNoGraphic(): void
// four rowBorders: read() === []

public function testTheBordersOfTableRowsPaintedThroughTheStyleAttributeAreNoGraphicEither(): void
// $paint = 'style="fill:rgb(0%,0%,0%);fill-opacity:1;stroke:none;"': read() === []

public function testAPathOfBordersWithOneThickPartStaysAShape(): void
// $more = a 10 by 10 pt rectangle inside the row: one region, pathCount 4

public function testThinRectanglesWithAStrokeStayAShape(): void
// $paint adds stroke="rgb(100%, 100%, 100%)" stroke-width="0.5": one region

public function testThinRectanglesBesideACurvedPartStayAShape(): void
// $more = 'M 150 110 C 160 110 170 120 170 130 L 150 130 Z ' (left out by PathSegments): one region

public function testOneThinRectangleWithAStrayPointStaysAShape(): void
// a path of the left border only, with $more = 'M 300 140 ' so that its box is 200 pt wide: one region

public function testTheRowBordersOfARealTableAreNoGraphicAndStayRules(): void
// fixture gr-26.1326.01-page-11.svg: read($svg, 10) === []; readRuledLines($svg)->graphics === [] and 54 lines
```

In `BackgroundRegionsRealPagesTest`:

```php
public function testTheRowsUnderTheColourBoxesOfATableAreRead(): void
// read('gr-26.1326.01-p11-p12', ['gr-26.1326.01-page-11.svg', 'gr-26.1326.01-page-12.svg'])
// the text of the blocks holds 'VM1: Der Fahrzeugpark des Kantons ist 2030 fast vollständig emissionsfrei.'
// and 'MVM1-3: Erarbeitung und Umsetzung Mobilitätsmanagementkonzept'; no block is a BlockKind::GraphicHint
```

- [ ] **Point 4: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout/SvgDrawingReaderTest.php tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`
Expected: the first two, the fixture test and the real page FAIL (a region is found, a hint stands in the text); the four "stays a shape" tests pass already and are the guards.

- [ ] **Point 5: Implement**

`PathSegments::of()` returns the count. In `SvgDrawingReader`, a private `drawsOnlyRules(string $pathData, array $matrix): bool` asked by `boxOfPath()` for a path with a visible fill and no stroke, before the box is built. It may stop at the first subpath that is not thin (most shapes end there); `getReturn()` may only be asked of a generator that ran to its end. The class docblock gets the sentence on rows of borders.

- [ ] **Point 6: Run the tests, then take each guard out once**

Run: `vendor/bin/phpunit tests/Unit/Layout tests/Unit/Structure`
Expected: PASS. Then remove in turn the conditions "no stroke", "none left out", "at least two subpaths", "all thin": each time exactly its test of point 3 fails. `tests/Unit/Structure/TextCellContinuationTest.php` reads the same pages 11 and 12 through its own stages; if one of its tests changes, read page 11 of the PDF beside the result and decide by what the page means, and report it.

- [ ] **Point 7: `composer check`, commit**

```bash
git add src/Layout/PathSegments.php src/Layout/SvgDrawingReader.php tests/Unit/Layout/PathSegmentsTest.php tests/Unit/Layout/SvgDrawingReaderTest.php tests/Unit/Structure/BackgroundRegionsRealPagesTest.php
git commit -m "Fix: read the borders of a table row as rules, not as a shape"
```

- [ ] **Point 8 (main session): compare the four corpora**

`php bin/corpus run develop HEAD` on each store, then `diff` per store. Expected from the simulation of the spec ("Measured", point 4): `26.1326.01` (pp. 11, 18, 21, 22 get 282 words back and lose their hint; the empty region of p15 goes) and `26.5340.02` (two tables of 9 by 4 and 6 by 4 instead of 15 paragraphs; the empty regions of pp. 2 and 3 go) change; `26.1574.01` loses seven empty regions, which shows only where a hint stood. No other document. Any other difference is read beside its page before the next task starts.

---

### Task 9Cb.beta: Background shapes, carried by the region and turned with it

**Files:**
- Create: `src/Layout/PathOutline.php`
- Modify: `src/Layout/DrawingBox.php`, `src/Layout/SvgDrawingReader.php`, `src/Layout/VectorRegion.php`, `src/Layout/PageTurn.php`
- Test: `tests/Unit/Layout/PathOutlineTest.php` (new), `tests/Unit/Layout/SvgDrawingReaderTest.php`, `tests/Unit/Layout/VectorRegionTest.php`, `tests/Unit/Layout/PageTurnTest.php`
- Fixture: `tests/fixtures/svg/gr-24.1391.01-page-8.svg`, `tests/fixtures/SOURCES.md`

**Interfaces:**
- Produces: `PathOutline::shareOfBoxFilled(string $pathData): float` (`@internal`, static): the area of the largest subpath, taken as the polygon through its points (control points of curves included, every subpath closed), divided by the area of the box around all points of the path data; 0.0 for a box without area and for path data with another command than `M`, `L`, `C`, `Q`, `Z`. Measured on the path data itself, before transform, stroke and clipping.
- Produces: `DrawingBox::$backgrounds` (`?list<DrawingBox>`, last constructor argument, null by default): the background shapes the box is made of; null as soon as one of its shapes is none. `DrawingBox::asBackground(): self` gives the same box as one background shape. `intersectedWith()` (and so `clippedTo()`) of a background shape gives a background shape of the cut box; `joinedWith()` keeps the backgrounds of both when both have them, else null; `asConnector()` and `widenedBy()` give a box without.
- Produces: `VectorRegion::__construct(..., bool $rasterOnly = false, array $backgroundBoxes = [])` with `public array $backgroundBoxes`, type `list<array{top: float, left: float, bottom: float, right: float}>`, in pdftohtml pixels like the box of the region: the boxes of its shapes when every one of them is a background shape, else empty; always empty for a raster-only region.
- Produces: `SvgDrawingReader::MIN_SHARE_OF_ITS_BOX_A_BACKGROUND_FILLS = 0.95` (private).

- [ ] **Point 1 (main session): the fixtures**

The recipe for all four new pages, done once with a throwaway script and checked: the layout page is the `<page number="N">` element of the recorded `layout.xml` of the document, with the `fontspec` elements of earlier pages that the page uses put in front of its own, inside the root of the file and without the outline; the drawing is the recorded `page-N.svg` without the glyph definitions (`<g id="glyph-…">`), without the `<use>` elements that place glyphs and with the data of every image replaced by `data:image/png;base64,AAAA`. Checked for each drawing: `read()` and `readRuledLines()` give the same regions and rules for the stripped file as for the recorded one. `SOURCES.md` gets a row per page with the document, its address, the page, what it shows and "poppler 26.10; the glyphs and the image data are removed".

| Files | Source | Shows |
| --- | --- | --- |
| `svg/gr-24.1391.01-page-8.svg`, `layout/columns/gr-24.1391.01-p8.xml` | 24.1391.01 of the Grosser Rat (grosserrat.bs.ch), page 8 | a ruled table with a tinted head band and tinted rows: two regions of 14 and 20 background shapes |
| `svg/newsletter-nhcf-page-8.svg`, `layout/columns/newsletter-nhcf-p8.xml` | `newsletter-nhcf` of `tests/Corpus/general/manifest.tsv`, page 8 | headline, deck and caption on a photograph: one region of 10 background shapes (7 images, 3 panels) |
| `svg/bl-afp-2027-2030-page-76.svg`, `layout/columns/bl-afp-2027-2030-p76.xml` | `bl-afp-2027-2030` (see `SOURCES.md`), page 76 | a bar chart of nothing but rectangles: one region of 15 background shapes, its labels beside the bars |
| `svg/gr-23.5237.03-synopse-page-24.svg`, `layout/columns/gr-23.5237.03-synopse-p24.xml` | synopsis 23.5237.03, page 24 | a ruled table of two columns with tinted cells, drawn twice: one region of 17 background shapes |

This task commits the drawing of 24.1391.01 p8; the other files come with `9Cb.gamma`.

- [ ] **Point 2: Write the failing tests of `PathOutline`**

```php
public function testARectangleFillsItsBox(): void
// 'M 10 10 L 50 10 L 50 30 L 10 30 Z M 10 10 ' => 1.0 (delta 0.001); the lone point after Z changes nothing

public function testATriangleFillsHalfOfItsBox(): void
// 'M 0 0 L 40 0 L 0 30 Z ' => 0.5

public function testARectangleWithRoundedCornersStillFillsItsBox(): void
// 100 by 40 pt with corners of radius 3 drawn as C curves => at least 0.95

public function testAnEllipseDoesNot(): void
// four C curves around a box of 100 by 40 pt => under 0.95

public function testOfSeveralSubpathsTheLargestCounts(): void
// two rectangles side by side, each half of the box => 0.5

public function testPathDataThatIsNoOutlineFillsNothing(): void
// '', 'M 5 5 ', 'M 0 0 L 10 0 L 20 0 Z ' (no area), 'M 0 0 A 5 5 0 0 1 10 10 ' => 0.0 each
```

- [ ] **Point 3: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout/PathOutlineTest.php`
Expected: FAIL (class not found).

- [ ] **Point 4: Write the failing tests of the reader, the region and the turn**

In `SvgDrawingReaderTest` (points to pixels times 1.5; `fourBoxes(100, 100)` are four filled rectangles of 40 pt):

```php
public function testARegionOfNothingButFilledRectanglesCarriesTheirBoxes(): void
// fourBoxes(100, 100): backgroundBoxes has four boxes, among them
// ['top' => 150.0, 'left' => 150.0, 'bottom' => 210.0, 'right' => 210.0]; rasterOnly false

public function testOneTriangleAmongTheRectanglesEndsIt(): void
// the same with a filled triangle of 40 pt in the group: one region, backgroundBoxes === []

public function testAnOutlinedBoxAmongTheRectanglesEndsIt(): void
// the same with a box painted with a stroke only (fill="none", stroke black, 40 by 40 pt): backgroundBoxes === []

public function testAConnectorBetweenTheRectanglesDoesNotEndIt(): void
// two groups of rectangles joined by strokedLine(): one region, backgroundBoxes has the boxes of all rectangles

public function testImagesAndFilledPanelsTogetherAreBackgrounds(): void
// an image (imageUse) with two filled panels on it, as on a magazine page: rasterOnly false,
// backgroundBoxes holds the box of the image and of both panels

public function testARegionOfNothingButImagesCarriesNoBoxes(): void
// testAnImageIsARasterRegionOfItsOwn's page: rasterOnly true, backgroundBoxes === []

public function testABackgroundCutByAClipPathHandsOnWhatCanBeSeen(): void
// a rectangle in a group with a clip path half its width: its box in backgroundBoxes is the cut one

public function testABackgroundPaintedThroughTheStyleAttributeIsOne(): void
// the rectangles with style="fill:rgb(20%,40%,60%);fill-opacity:1;stroke:none;": backgroundBoxes as in the first test

public function testTheTintedCellsOfARealTableAreBackgrounds(): void
// fixture gr-24.1391.01-page-8.svg: two regions, 14 and 20 shapes, each with as many backgroundBoxes;
// readRuledLines() gives the same two regions with the same boxes

public function testTheBoxesOfAnOrganigramAreNoBackgrounds(): void
// fixture ratschlag-25.0711.01-page-11.svg: the region of 20 shapes has backgroundBoxes === []
```

In `VectorRegionTest`: a region built without the argument has `backgroundBoxes === []`. In `PageTurnTest`, beside `testTurnsTheBoxOfARegionAndKeepsWhatItIs`: a region with two background boxes on a sheet of 900 by 1200, turned in both directions; every box is what `turnBox()` makes of it, as an array with the four keys.

- [ ] **Point 5: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout`
Expected: the new tests FAIL (unknown named argument or property).

- [ ] **Point 6: Implement**

`PathOutline`; `DrawingBox` as in "Interfaces"; in `SvgDrawingReader` a box is marked with `asBackground()` where it is made: the box of a placed image or clipped group (`visibleBoxOfPlacedArea()`), and the box of a path whose fill shows and whose path data fills at least the bound of its box (`boxOfPath()`; ask `PathOutline` only for a path with a visible fill). `findGraphics()` hands `backgroundBoxes` on, empty for a group that is an image box or has no backgrounds. `PageTurn::turnRegion()` turns them. The docblocks of `SvgDrawingReader`, `DrawingBox` and `VectorRegion` say what a background shape is.

- [ ] **Point 7: Run the tests, then take each guard out once**

Run: `vendor/bin/phpunit tests/Unit/Layout`
Expected: PASS. Guards to take out once: the bound of 95 % (the triangle), "the fill must show" (the outlined box), "null as soon as one shape is none" (the triangle), "empty for a raster-only region", the turn of the boxes.

- [ ] **Point 8: `composer check`, commit**

```bash
git add src/Layout tests/Unit/Layout tests/fixtures/svg/gr-24.1391.01-page-8.svg tests/fixtures/SOURCES.md
git commit -m "Feat: let a region carry the boxes of its background shapes"
```

- [ ] **Point 9 (main session): compare the four corpora**

`php bin/corpus run <commit of 9Cb.alpha> HEAD` on each store. Expected: no difference in any document.

---

### Task 9Cb.gamma: A region of backgrounds under its text is no graphic

**Files:**
- Modify: `src/Structure/GraphicRegionFilter.php`
- Test: `tests/Unit/Structure/GraphicRegionFilterBackgroundsTest.php` (new), `tests/Unit/Structure/VectorFigureStageTest.php`, `tests/Unit/Structure/HeadingDetectorTest.php`, `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`
- Fixture: the layouts and drawings of `newsletter-nhcf` p8, `bl-afp-2027-2030` p76, `gr-23.5237.03-synopse` p24 and the layout of `gr-24.1391.01` p8 (`9Cb.beta`, point 1), `tests/fixtures/SOURCES.md`

**Interfaces:**
- Consumes: `VectorRegion::$backgroundBoxes` (`9Cb.beta`); `FlowItem::bounds(): ?FlowBounds`; `TextBlock::readableText()`; `BackgroundRegionsRealPagesTest::read()` (`9Cb.alpha`).
- Produces: `GraphicRegionFilter::standsUnderText(VectorRegion $region, array $items, float $bodyFontSize): bool` (public static, `@param list<FlowItem> $items`) and `GraphicRegionFilter::MIN_SHARE_OF_TEXT_ON_BACKGROUNDS = 0.9`. `withoutRegionsOfText()` leaves out a region that stands under text.

The rule (spec, "The rule"):

- A region without background boxes never stands under text.
- **The text it holds:** every line of its page that `holdsLine()` gives it, and every block of its page with a box (`bounds()` not null) of which at least 70 % lies in the region (`shareInside()`): a heading made of lines, a table. The characters of a line are those of its text, of a block those of `readableText()`.
- **Standing on the backgrounds:** a line or a block stands on them when at least 70 % of the area of its box is covered by the background boxes **taken together**. The covered area is exact for boxes that overlap or repeat (cut every background to the box, then sum the union: for every stretch between two neighbouring left and right edges, the merged vertical intervals of the backgrounds that span it). A box without area stands on them when its centre lies in one.
- The region stands under text when it holds at least one character and at least 90 % of the characters it holds stand on the backgrounds. A region that holds no text is not refused here: it stays a graphic without text and keeps its hint.

- [ ] **Point 1: Add the fixtures**

The seven files of the main session and their rows in `SOURCES.md`.

- [ ] **Point 2: Write the failing tests of the rule**

`GraphicRegionFilterBackgroundsTest`, items built with `LayoutBuilder::line()` and `FlowItem::ofLine()` / `FlowItem::ofBlock()`, one region over `top 400, left 90, bottom 700, right 700` on page 0 with `backgroundBoxes` as each test says (a private helper `region(array $backgroundBoxes)`; body size 11):

```php
public function testTextOnAPanelStandsOnABackground(): void
// one background over the whole region, three lines inside it: true

public function testARegionWithoutBackgroundBoxesNeverStandsUnderText(): void
// the same lines, backgroundBoxes []: false

public function testLabelsBesideTheBarsOfAChartDoNotStandOnThem(): void
// backgrounds are four bars (40 px wide, at left 150, 250, 350, 450), the lines are short labels left of the
// first bar and under the bars: false

public function testMostOfTheTextMustStandOnTheBackgrounds(): void
// one background over the upper half; lines of 85 characters in all on it and 15 characters below it: false
// (85 % < 90 %); with 95 and 5 characters: true

public function testALineAcrossTwoTintedCellsStandsOnBoth(): void
// two backgrounds side by side that meet at left 395, one line from 100 to 690: true

public function testCellsDrawnTwiceAreCountedOnce(): void
// the same background box four times, covering 40 % of the width of the only line: false
// (a sum that counts every box would give 160 %)

public function testAHeadingMadeOfTheLinesOfTheRegionIsItsText(): void
// no line item; a heading block (TextBlock::heading) with bounds inside the background: true;
// the same block with bounds that lie 50 % outside the region: false (the region then holds no text)

public function testATableInsideTheRegionIsItsText(): void
// a table block with bounds inside the background: true

public function testARegionWithoutTextDoesNotStandUnderText(): void
// lines only outside the region, and a block without bounds: false

public function testALineWithoutHeightIsDecidedByItsCentre(): void
// a line of height 0 whose centre lies on the background: true; no error
```

In `VectorFigureStageTest` (its helper `region()` gets an optional `array $backgroundBoxes = []`):

```php
public function testTextOnABackgroundStaysAndGetsNoHint(): void
// the three labels of the first test of the class, the region with one background over all of it:
// describe() gives the three lines in their order, no 'graphic 1 ×1'; removedTexts empty;
// $result->acceptedGraphics === [] and $result->graphicsWithoutText === []

public function testHeadingsMadeOfTheLinesOnABackgroundDoNotLeaveAGraphicWithoutText(): void
// the three texts as heading blocks with bounds (what HeadingDetector made of them), no line in the region:
// $result->graphicsWithoutText === [] and $result->acceptedGraphics === []

public function testARegionOfBackgroundsWithoutTextKeepsItsHint(): void
// lines only outside the region: $result->graphicsWithoutText holds the region
```

In `HeadingDetectorTest` (its helper `detect()` takes `vectorRegions`):

```php
public function testAHeadlineOnABackgroundCanBeAHeading(): void
// body lines and one large bold line inside a region: with a background over the region it is a heading,
// with backgroundBoxes [] it is none (the pair is the test)
```

In `BackgroundRegionsRealPagesTest` ("the text" is the `readableText()` of all blocks joined, every run of white space taken as one space, so that an assertion holds whether a sentence is a paragraph or a cell of a table):

```php
public function testTheHeadlineOnAPhotographIsRead(): void
// read('newsletter-nhcf-p8', ['newsletter-nhcf-page-8.svg']): the text holds 'GIVING WITH PURPOSE',
// '‘YOU DON’T HAVE TO' and 'BE A ROCKEFELLER’'; no block is a BlockKind::GraphicHint

public function testTheSentenceInTheTintedCellsOfASynopsisIsRead(): void
// read('gr-23.5237.03-synopse-p24', ['gr-23.5237.03-synopse-page-24.svg']): the text holds
// '(Stand 1. März 2024) wird wie folgt geändert:'; no GraphicHint (one stands there today)

public function testTheTintedRowsOfATableAreRead(): void
// read('gr-24.1391.01-p8', ['gr-24.1391.01-page-8.svg']): the text holds 'Phasenziele und' (the head band)
// and 'Machbarkeitsstudie' (a tinted row); no GraphicHint (two stand there today)

public function testTheLabelsOfABarChartOfRectanglesStayOut(): void
// read('bl-afp-2027-2030-p76', ['bl-afp-2027-2030-page-76.svg']): exactly one GraphicHint,
// and no paragraph is '20 –15' or holds '–10 41' (labels that enter the text without the bound on the text)
```

- [ ] **Point 3: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Structure`
Expected: the new tests FAIL (method not found; hints in the three real pages), but `testTheLabelsOfABarChartOfRectanglesStayOut`, `testARegionWithoutBackgroundBoxesNeverStandsUnderText` and the other "false" cases, which pass once the method exists and are the guards.

- [ ] **Point 4: Implement**

`standsUnderText()` and its private helpers in `GraphicRegionFilter`; `withoutRegionsOfText()` asks it beside the two refusals it has (the order is free; the cheap check on `backgroundBoxes` first). The class docblock gets the third reason a region is no graphic. `HeadingDetector` and `VectorFigureStage` are not touched.

- [ ] **Point 5: Run the tests, then take each guard out once**

Run: `vendor/bin/phpunit tests/Unit`
Expected: PASS. Guards to take out once, each with the test that must fail: the 90 % (the bar chart of p76 and `testMostOfTheTextMustStandOnTheBackgrounds`), the 70 % of a line on the backgrounds (`testLabelsBesideTheBarsOfAChartDoNotStandOnThem`), the union (`testCellsDrawnTwiceAreCountedOnce`), the blocks with a box (`testHeadingsMadeOfTheLinesOnABackgroundDoNotLeaveAGraphicWithoutText`), the 70 % of a block in the region, "a region without text is not refused".

- [ ] **Point 6: `composer check`, commit**

```bash
git add src/Structure/GraphicRegionFilter.php tests/Unit/Structure tests/fixtures
git commit -m "Feat: read the text that stands on a background"
```

- [ ] **Point 7 (main session): compare the four corpora**

`php bin/corpus run <commit of 9Cb.beta> HEAD` on each store. Expected (spec, "Measured", point 3): exactly `ch-efk-whistleblowing` (p1), `newsletter-nhcf` (pp. 3, 4, 5, 7, 8; p5 keeps 6 words out; two more photo credits of p3 are margin notes), `gr-23.5237.03-synopse`, `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02` (p24 each), `24.1391.01` (pp. 8, 9), `24.1692.01` (p45). No page of a form. `php bin/corpus losses` on the four stores; the line `observed, no target` stays form 1/5.

---

### Task 9Cb.delta: A region of backgrounds does not refuse a ruled grid

**Files:**
- Modify: `src/Layout/GridGeometry.php`
- Test: `tests/Unit/Layout/GridGeometryTest.php` (new), `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`

**Interfaces:**
- Consumes: `VectorRegion::$backgroundBoxes` (`9Cb.beta`); the layouts and drawings of `gr-24.1391.01` p8 and `gr-23.5237.03-synopse` p24 (`9Cb.gamma`).
- Produces: `GridGeometry::holdsAGraphic()` with the same signature; it does not count a region whose `backgroundBoxes` is not empty.

- [ ] **Point 1: Write the failing tests**

`GridGeometryTest`, a grid with the edges `[95.0, 270.0, 450.0, 806.0]` from top 436 to bottom 760 and one region inside it (top 436, left 95, bottom 564, right 806, the head band of 24.1391.01 p8):

```php
public function testARegionOfOtherShapesInsideTheGridIsAGraphicInIt(): void
// backgroundBoxes []: true

public function testARegionOfBackgroundsIsNoGraphicInTheGrid(): void
// the same region with one background box: false

public function testARasterImageInsideTheGridStaysAGraphicInIt(): void
// rasterOnly true (it carries no boxes): true

public function testARegionOfBackgroundsBesideAGraphicDoesNotHideTheGraphic(): void
// both regions in the list: true
```

In `BackgroundRegionsRealPagesTest`:

```php
public function testATableWithATintedHeadBandIsReadAsATable(): void
// read('gr-24.1391.01-p8', …): one table of 5 rows and 4 cells each; its first row is
// 'Phasen', 'Teilphasen', a cell that starts with 'Phasenziele und Kostengenauigkeit' and one that starts with
// 'Bsp.: USB K2 Phase 1 Turm';
// the cell of row 5, column 4 is '32.6'; no block is a heading that starts with 'Bsp.:'; no GraphicHint

public function testATableWithTintedCellsDrawnTwiceIsReadAsATable(): void
// read('gr-23.5237.03-synopse-p24', …): one table of 7 rows and 2 cells each; its first row is
// ['Geltendes Recht', 'Version Ratschlag = Antrag der WAK']; no GraphicHint
```

- [ ] **Point 2: Run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout/GridGeometryTest.php tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`
Expected: `testARegionOfBackgroundsIsNoGraphicInTheGrid` and the two real pages FAIL (paragraphs and headings, no table).

- [ ] **Point 3: Implement**

One condition in `holdsAGraphic()` and a sentence in its docblock on why (the tint of a cell is no picture in a cell; the text is not asked here, because the tint need not carry text).

- [ ] **Point 4: Run the tests, `composer check`, commit**

Run: `vendor/bin/phpunit tests/Unit`
Expected: PASS; without the condition the three tests of point 2 fail.

```bash
git add src/Layout/GridGeometry.php tests/Unit/Layout/GridGeometryTest.php tests/Unit/Structure/BackgroundRegionsRealPagesTest.php
git commit -m "Feat: keep the grid of a ruled table with tinted cells"
```

- [ ] **Point 5 (main session): compare the four corpora, the gate of the tables**

`php bin/corpus run <commit of 9Cb.gamma> HEAD` on each store. Expected (spec, "Measured", point 5): exactly `24.1391.01`, `24.1692.01`, `gr-23.5237.03-synopse`, `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02`, `bl-afp-2027-2030` (two tables with time bars, 7 by 26 and 3 by 25, take in their head rows), `bs-budget-2027` (the head cells of one table joined). Then `tables`, `cells`, `columns` and the ruled tables of bs-docs: every figure of `CLAUDE.md`, "Figures to hold", holds or gets better. Every table that changed is read beside its page. If a figure falls or a chart is read as a table, the commit of this task is reverted and the finding goes to `docs/open-points.md`; the other tasks stand without it.

---

### Task 9Cb.epsilon: Versions, measures, records

**Files:**
- Modify: `src/Profile/Profile.php`, `src/Cache/CacheKey.php`, `tests/Unit/Profile/ProfileTest.php`
- Modify: `docs/open-points.md`, `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`, `docs/quality-improvement-roadmap.md`, `CLAUDE.md`
- Create: `docs/session-notes/<date of the last task>-part-9cb-backgrounds.md`

This task is the main session's.

- [ ] **Point 1: Raise the versions**

`Profile::STANDARD_VERSION` to `'38'`, `CacheKey::FORMAT_VERSION` to `45`, the pins in `ProfileTest` with them (pattern: commit 56c8738). `composer check`, then:

```bash
git add src/Profile/Profile.php src/Cache/CacheKey.php tests/Unit/Profile/ProfileTest.php
git commit -m "Chore: raise profile and cache format for 9Cb"
```

- [ ] **Point 2: The measures of the step**

`php bin/corpus run develop HEAD` on the four stores, then `losses` on the four and `tables`, `cells`, `columns`, `pages`, `frames` as in "How to run it". Expected for `losses` (spec, "Measured", point 8, an estimate until now): panel text 4/5, sidebar 1/1, tables 5/9, diagrams 22/24, labels of graphics 8/11, 70 of 81 pages; `observed, no target` form 1/5. The other figures as in `CLAUDE.md`. Where `bin/corpus diff` shows nothing for a document expected to change, compare the snapshot files with `cmp`.

- [ ] **Point 3: Review of all differences**

A review subagent (Fable, `high`) reads every difference of the four comparisons beside its page (rendered from the PDF of the store) and reports: text that returned in a wrong place, labels of a real graphic that entered the text, a table that got worse, every change on a form. The main session looks at the changed pages of `newsletter-nhcf`, one synopsis, `24.1391.01` p8 and `26.1326.01` p18 in a browser (`tools/render-corpus.php`). What the review finds is fixed in a task of its own or goes to `docs/open-points.md`.

- [ ] **Point 4: Review of the branch**

A review subagent (Fable, `high`) reads the diff of the branch against `develop` with the spec and this plan: the guards and their tests, the docblocks, the guidelines, the public API (`PublicApiTest` unchanged but for nothing; `VectorRegion` grew by one optional argument).

- [ ] **Point 5: The records**

- Session note of the step: what was built, the figures before and after per store, the documents that changed per task, what the reviews found, what was dropped; for the release: the upgrade notes of 4.6.0 must name `VectorRegion::$backgroundBoxes`, profile version 38 and cache format 45, and the check on poppler 20.11 must look at whether the fills and the row borders are written as on 26.10.
- `docs/open-points.md`: remove the points this step closed (tinted cells and colour boxes; the sidebar that rests on one page; `newsletter-nhcf` p5 but for its 6 words), word anew the points it changed (data bars, with what the measure found; the stroke of text counted as shapes, without a target; the photo credit of `newsletter-nhcf` p3; part 21 and the fills of the page drawing), and add what it leaves, each with its target: the sidebars of `newsletter-nhcf` woven into the text beside them and the garbled head of the first note of p3 (part 18); text in a box as a section of its own (part 18, idea of the owner); the 6 words on the tint with icons (part 18); the bound of 90 % chosen and not measured; a chart of nothing but filled rectangles inside a ruled grid would be read as a table (no case in the corpora); `holdsRunningText()` and `holdsRowsOfValues()` count lines only; the new first point of part 9 with the figures of `losses`.
- Spec of part 9: a note "Changed on 2026-12-25" that sidebars as margin notes went to part 18 and why, and that `9Cb` is done.
- `docs/quality-improvement-roadmap.md`: part 9 done, part 21 next, what part 21 gets from `9Cb`.
- `CLAUDE.md`: the section "State" replaced (on `develop`: part 9 complete, profile 38, cache format 45; next: release 4.6.0 with the comparison on the host, then part 21); the file stays under 20,000 characters.

Commit as `Docs:` in the branch.

- [ ] **Point 6: Finish the branch**

`git flow feature finish backgrounds-are-no-graphic` and `git push`, each call standing alone. Then a handover note for release 4.6.0.
