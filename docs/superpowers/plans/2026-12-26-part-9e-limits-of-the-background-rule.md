# Step 9E: The Limits of the Rule for Backgrounds Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Three page shapes on which the rule of `9Cb` decides wrongly are guarded: an organigram of filled boxes joined by connectors is a graphic, an image with nothing but small marks is read like the image alone, and a region is judged once for the whole run.

**Architecture:** `SvgDrawingReader` learns two facts about a finished group of shapes (it came about through a connector that bridges a gap; it holds images and nothing but small marks) and hands them to the region: the first as a new mark on `VectorRegion` that only `GraphicRegionFilter::standsUnderText()` asks, the second by making the region raster-only. `StructureDraft` keeps which regions the first asking stage judged as graphics, and every later stage takes that answer.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md` (read it whole; "Measured" holds the evidence, the appendix the made-up pages). The rule it amends: `docs/superpowers/specs/2026-12-25-part-9cb-backgrounds-design.md`. Handover of the release: `docs/session-notes/2026-12-25-release-4.6.0-handover.md`. Open points: `docs/open-points.md` (gone through for the spec on 2026-12-26; none was added since).

## Global Constraints

- Branch `feature/limits-of-the-background-rule` (`git flow feature start limits-of-the-background-rule`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are the tasks `9Ea` to `9Ed` and their points `9Ea.alpha`, `9Ea.beta`, ...; in every message the full name.
- Test first. Every guard is pinned: its test fails when the guard is removed (check by removing it once, and say so in the report of the task).
- No new bound: a mark is a filled background shape under `SvgDrawingReader::MIN_GRAPHIC_SIDE_POINTS` (72.0 pt, one inch) in **both** directions; a connector **bridges** when the shapes it touches did not all belong to one group before the connectors were applied.
- No new block kind, schema 2 unchanged. The public API grows by exactly one optional constructor argument and property, `VectorRegion::$isJoinedByConnectors`; the new member of `StructureDraft` is marked `@internal not covered by semantic versioning` like `$acceptedGraphics`. `tests/Unit/PublicApiTest.php` stays green without an edit to its list.
- `GridGeometry::holdsAGraphic()` is not changed and never asks the new mark (spec, "Measured", point 3).
- No words of a language in the code. Nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository.
- Fixtures: real pages of public documents with their source in `tests/fixtures/SOURCES.md`, and three made-up pages (spec, appendix) that are named `made-up-…` and said to be made up in `SOURCES.md` and beside every test that uses them; no file over about 1 MB. All seven pages are prepared by the main session (`9Ea.alpha`).
- The names of classes, methods, properties and constants below are the interfaces between the tasks; inside a class the builder is free.
- Each of `9Ea`, `9Eb` and `9Ec` is one commit that may change a reading, in this order (spec, "Measured", point 4: `9Ec` without `9Ea` reads a page worse than `develop`). The versions are raised once, in `9Ed`.
- Implementation by Opus subagents (`medium`; `high` for `9Ec`), review of each task and of the branch by Fable (`high`); no forks. The main session briefs, prepares the fixtures, runs the corpus comparisons, integrates and commits.
- `composer check` (it runs the integration tests) is green at the end of every task.
- Corpus commands for the four stores: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"; `php bin/corpus run develop HEAD` takes the same `--corpus`, `--store`, `--manifest` options and compares committed states only. Each `bin/corpus` call stands alone. Scratch scripts and rendered pages go to the scratchpad of the session, never into the repository.
- Forms are observed and no target: what `9Ec` does to the line `observed, no target` of `bin/corpus losses` is reported, and justifies nothing.

## Review Focus

1. A sheet set sideways that holds an organigram of filled boxes: the mark is turned with the region, else the turned page reads its labels. Test in `9Ea` (`9Ea.gamma`).
2. Several connectors on one group, some bridging and some not, and a connector that touches three shapes of two groups: one bridging connector marks the whole group; a connector that touches one shape marks nothing. Test in `9Ea` (`9Ea.beta`).
3. An image with marks whose group is under an inch in one direction, and a mark of exactly one inch: the group is no region as before; a shape of 72 pt in one direction is no mark. Test in `9Eb` (`9Eb.alpha`).
4. A stored answer that no region is a graphic (an empty list) is an answer: the later stage does not ask again. And a profile without `HeadingDetector`: `VectorFigureStage` asks itself and reads as today. Tests in `9Ec` (`9Ec.alpha`, `9Ec.beta`).
5. The answer is lost when the draft is copied: it survives `fromLayout()` as "nobody asked" and every `with…()` method as it was stored. Test in `9Ec` (`9Ec.alpha`).

## File Structure

- `src/Layout/`: `DrawingBox.php` (two facts of a finished group), `SvgDrawingReader.php` (`groups()` finds them, `findGraphics()` and `backgroundBoxesOf()` act on them), `VectorRegion.php` (`$isJoinedByConnectors`), `PageTurn.php` (carries it).
- `src/Structure/`: `GraphicRegionFilter.php` (the guard in `standsUnderText()`, and `judgeRegionsUnlessAlreadyJudged()`), `StructureDraft.php` (`$regionsJudgedAsGraphics`), `HeadingDetector.php` and `VectorFigureStage.php` (ask through the draft).
- `src/Profile/Profile.php`, `src/Cache/CacheKey.php`, `README.md`: the versions and the upgrade notes, in `9Ed`.
- `tests/Unit/Layout/`: `SvgDrawingReaderTest.php`, `VectorRegionTest.php`, `PageTurnTest.php`.
- `tests/Unit/Structure/`: `GraphicRegionFilterBackgroundsTest.php`, `BackgroundRegionsRealPagesTest.php` (pages through the layout reader and the standard profile; its docblock then also names the made-up pages), `StructureDraftTest.php`, `HeadingDetectorTest.php`, `VectorFigureStageTest.php`; new: `GraphicRegionFilterJudgedOnceTest.php`.
- `tests/fixtures/`: the seven pages of `9Ea.alpha`; `SOURCES.md`.

---

### Task 9Ea: Boxes that hang together only through connectors

**Files:**
- Modify: `src/Layout/DrawingBox.php`, `src/Layout/SvgDrawingReader.php`, `src/Layout/VectorRegion.php`, `src/Layout/PageTurn.php`, `src/Structure/GraphicRegionFilter.php`
- Test: `tests/Unit/Layout/SvgDrawingReaderTest.php`, `tests/Unit/Layout/VectorRegionTest.php`, `tests/Unit/Layout/PageTurnTest.php`, `tests/Unit/Structure/GraphicRegionFilterBackgroundsTest.php`, `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`
- Fixtures: all seven pages, `tests/fixtures/SOURCES.md`

**Interfaces:**
- Produces: `DrawingBox::$isJoinedByConnector` (`bool`, constructor argument after `$backgrounds`, false by default). Only `SvgDrawingReader::groups()` sets it, on the finished group; the methods that copy a single box (`asBackground()`, `asConnector()`, `widenedBy()`, `intersectedWith()`, `joinedWith()`) give a box without it.
- Produces: `VectorRegion::__construct(..., array $backgroundBoxes = [], bool $isJoinedByConnectors = false)` with `public bool $isJoinedByConnectors`: the shapes of the region hang together only through at least one connector that bridges a gap. The region keeps its `$backgroundBoxes`.
- Produces: `PageTurn::turnRegion()` carries `isJoinedByConnectors` over.
- Produces: `GraphicRegionFilter::standsUnderText()` answers false for a region with `isJoinedByConnectors`.

- [ ] **9Ea.alpha (main session): the fixtures**

Done once for the whole step, with throwaway scripts, on the feature branch, in one commit `Test: add the pages for step 9E`.

Recipe for a real page (as in `9Cb.beta`, point 1, of `docs/superpowers/plans/2026-12-25-part-9cb-backgrounds.md`): the layout page is the `<page number="N">` element of the recorded `layout.xml`, with the `fontspec` elements of earlier pages that the page uses put in front, inside the root of the file and without the outline; the drawing is the recorded `page-N.svg` without the glyph definitions (`<g id="glyph-…">`), without the `<use>` elements that place glyphs and with the data of every image replaced by `data:image/png;base64,AAAA`. Checked for each drawing: `read()` and `readRuledLines()` give the same regions and rules for the stripped file as for the recorded one.

Recipe for a made-up page: the PDF is written from the appendix of the spec, recorded with `pdftohtml -xml -i -stdout` and `pdftocairo -svg -f 1 -l 1` (poppler 26.10), and the drawing is stripped as above. The PDF is not kept.

| Files (`svg/…`, `layout/columns/…`) | Source | Shows | Reading on `develop` |
| --- | --- | --- | --- |
| `gr-26.0720.01-bvb-gb-page-18.svg`, `gr-26.0720.01-bvb-gb-p18.xml` | `gr-26.0720.01-bvb-gb` (see `SOURCES.md`), page 18 | a tinted page of running text with a photograph and ruled tables: one region of 4 background shapes, 73 connectors, none bridging | read, no hint |
| `bs-budget-2027-page-17.svg`, `bs-budget-2027-p17.xml` | `bs-budget-2027` (see `SOURCES.md`), page 17 | a table of amounts with a tinted head band and a tinted column: one region of 11 background shapes that hang together through a bridging rule | a table of 7 rows and 6 columns, no hint |
| `ch-efk-whistleblowing-page-1.svg`, `ch-efk-whistleblowing-p1.xml` | `ch-efk-whistleblowing` of `tests/Corpus/general/manifest.tsv`, page 1 | a title on panels over a photograph: one region of 3 images and one filled panel of 311 by 57 pt | a heading and a paragraph, no hint |
| `ch-sz-stipendium-form-page-3.svg`, `ch-sz-stipendium-form-p3.xml` | `ch-sz-stipendium-form` of `tests/Corpus/general/manifest.tsv`, page 3 | a form with drawn fields: one region of 109 shapes, no backgrounds | 8 headings and one hint |
| `made-up-organigram-tree.svg`, `made-up-organigram-tree.xml` | made up (spec, appendix) | seven filled boxes as a tree that hang together only through their six connectors | the seven labels are one paragraph, no hint |
| `made-up-organigram-rows.svg`, `made-up-organigram-rows.xml` | made up (spec, appendix) | ten filled boxes in rows and columns that hang together only through their nine connectors | hint, labels out |
| `made-up-plan-with-marks.svg`, `made-up-plan-with-marks.xml` | made up (spec, appendix) | an image of 420 by 260 pt, six labels of 8 pt, three filled squares of 6 pt | the six labels are four paragraphs |

`SOURCES.md` gets a row per page; the rows of the made-up pages say "made up for step `9E` (spec, appendix), no document; recorded with poppler 26.10".

- [ ] **9Ea.beta: the failing tests of the reader**

`tests/Unit/Layout/SvgDrawingReaderTest.php`, with its helpers `svg()`, `box()`, `fourBoxes()`, `strokedLine()`, `fixture()`:

```php
public function testBoxesThatHangTogetherOnlyThroughAConnectorAreMarked(): void
// fourBoxes(100, 100) . strokedLine(184, 120, 284, 120) . fourBoxes(284, 100), the page of
// testAConnectorBetweenTheRectanglesDoesNotEndIt: one region, isJoinedByConnectors true, still 8 background boxes

public function testAConnectorBetweenBoxesThatLieCloseAnywayDoesNotMark(): void
// fourBoxes(100, 100) and a stroked line that touches two of its boxes: one region, isJoinedByConnectors false

public function testOneBridgingConnectorAmongOthersMarksTheGroup(): void
// the page of the first test plus a stroked line inside the left four boxes: true

public function testAConnectorAcrossThreeShapesOfTwoGroupsBridges(): void
// fourBoxes(100, 100) and fourBoxes(284, 100) with one stroked line that crosses two boxes of the left four and
// ends on a box of the right four: one region, isJoinedByConnectors true

public function testAConnectorThatTouchesOneShapeMarksNothing(): void
// fourBoxes(100, 100) and a stroked line that ends in the open: false

public function testAGroupWithoutAConnectorIsNotMarked(): void
// fourBoxes(100, 100): false

public function testTheRulesOfATintedPageBridgeNothing(): void
// fixture gr-26.0720.01-bvb-gb-page-18.svg: one region, 4 background boxes, isJoinedByConnectors false

public function testATableWithTintedBandsKeepsItsBoxesAndIsMarked(): void
// fixture bs-budget-2027-page-17.svg: one region, 11 background boxes, isJoinedByConnectors true

public function testAnOrganigramOfFilledBoxesIsMarked(): void
// fixture made-up-organigram-tree.svg (made up): one region, pathCount 7, 7 background boxes, isJoinedByConnectors true
```

`tests/Unit/Layout/VectorRegionTest.php`: a region built without the argument has `isJoinedByConnectors === false`.

- [ ] **9Ea.gamma: the failing tests of the turn and of the rule**

`tests/Unit/Layout/PageTurnTest.php`:

```php
public function testARegionJoinedByConnectorsStaysMarkedWhenItsPageIsTurned(): void
// a region with isJoinedByConnectors: true through turnRegion(), both directions: true; one without: false
```

`tests/Unit/Structure/GraphicRegionFilterBackgroundsTest.php` (its `region()` helper gets an optional `bool $isJoinedByConnectors = false`):

```php
public function testARegionJoinedByConnectorsNeverStandsUnderText(): void
// [self::WHOLE_REGION] under threeLinesInTheRegion(): true without the mark (as testTextOnAPanelStandsOnABackground), false with it
```

`tests/Unit/Structure/BackgroundRegionsRealPagesTest.php` (the docblock of the class then says that it also holds made-up pages of step `9E`, each said at its test):

```php
public function testAnOrganigramOfFilledBoxesJoinedByConnectorsIsAGraphic(): void
// made up: read('made-up-organigram-tree', ['made-up-organigram-tree.svg'])
// countGraphicHints === 1; the text holds neither 'Leitung Dienststelle' nor 'Fachbereich Hochbau';
// it holds 'Die Fachbereiche werden jährlich überprüft.'

public function testTextOnATintedPageWithRuledTablesStaysRead(): void
// read('gr-26.0720.01-bvb-gb-p18', ['gr-26.0720.01-bvb-gb-page-18.svg']): countGraphicHints === 0;
// the text holds 'Die Buchführung und Rechnungslegung erfolgt in Schweizer Franken (CHF).'

public function testATableWithTintedBandsAndABridgingRuleStaysATable(): void
// read('bs-budget-2027-p17', ['bs-budget-2027-page-17.svg']): countGraphicHints === 0; one table of 7 rows and 6
// columns whose third row begins with 'Betriebsaufwand' (the exact cells are taken from a run on develop)
```

The last two pass on `develop`; they pin pages that must not change.

- [ ] **9Ea.delta: run the new tests; all but the two pins fail**

Run: `vendor/bin/phpunit --filter 'SvgDrawingReaderTest|VectorRegionTest|PageTurnTest|GraphicRegionFilterBackgroundsTest|BackgroundRegionsRealPagesTest'`

- [ ] **9Ea.epsilon: implement**

`SvgDrawingReader::groups()`: after the shapes are joined by nearness and before the connectors are applied, note the group of every shape. A connector with at least two touched shapes bridges when these belong to more than one of the noted groups. After the connectors, a finished group that took in a bridging connector is built with `isJoinedByConnector: true`. `findGraphics()` passes it to the region. `GraphicRegionFilter::standsUnderText()` returns false first for a region without background boxes or with the mark. The class docblocks of `SvgDrawingReader`, `DrawingBox`, `VectorRegion` and `GraphicRegionFilter` say what the mark is and that the ruled grids do not ask it.

- [ ] **9Ea.zeta: `composer check` green; take the guard in `standsUnderText()` out once: `testARegionJoinedByConnectorsNeverStandsUnderText` and `testAnOrganigramOfFilledBoxesJoinedByConnectorsIsAGraphic` fail**

- [ ] **9Ea.eta: commit** `Fix: read an organigram of filled boxes joined by connectors as a graphic`

- [ ] **9Ea.theta (main session): `php bin/corpus run develop HEAD` on the four stores. Expected: no document changes.**

---

### Task 9Eb: An image with nothing but marks

**Files:**
- Modify: `src/Layout/DrawingBox.php`, `src/Layout/SvgDrawingReader.php`
- Test: `tests/Unit/Layout/SvgDrawingReaderTest.php`, `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`

**Interfaces:**
- Consumes: the fixtures of `9Ea.alpha`.
- Produces: `DrawingBox::$isImageWithMarksOnly` (`bool`, constructor argument after `$isJoinedByConnector`, false by default), set by `SvgDrawingReader::groups()` on the finished group: it holds at least one image, at least one other shape, nothing but background shapes (`$backgrounds !== null`), and every shape that is no image is under `MIN_GRAPHIC_SIDE_POINTS` in width **and** height.
- Produces: for such a group `findGraphics()` needs one shape, not `MIN_GRAPHIC_PATHS`, and builds a region with `rasterOnly: true` and no background boxes; `pathCount` still counts the marks.

- [ ] **9Eb.alpha: the failing tests of the reader**

`tests/Unit/Layout/SvgDrawingReaderTest.php`, with `imageDefinition()`, `imageUse()` and `box()`; the image is 200 by 150 pt:

```php
public function testAnImageWithThreeSmallMarksIsReadLikeTheImageAlone(): void
// the image and three boxes of 6 by 6 pt on it: one region, rasterOnly true, backgroundBoxes [], pathCount 4

public function testAnImageWithOneMarkIsARegion(): void
// the image and one box of 6 by 6 pt: one region, rasterOnly true, pathCount 2 (none on develop)

public function testAShapeOfAnInchInOneDirectionIsNoMark(): void
// the image, two boxes of 6 by 6 pt and one of 72 by 6 pt: rasterOnly false, 4 background boxes;
// the same with the third box 71.9 by 71.9 pt: rasterOnly true

public function testAMarkBesideAShapeThatIsNoBackgroundIsADrawing(): void
// the image, two boxes of 6 by 6 pt and an outlined box of 40 by 40 pt: rasterOnly false, backgroundBoxes []

public function testASmallImageWithMarksIsNoRegion(): void
// an image of 60 by 150 pt with three marks on it: no region (the group is under an inch wide)

public function testAPanelUnderAnInchHighBesideImagesStaysABackground(): void
// fixture ch-efk-whistleblowing-page-1.svg: one region, rasterOnly false, 4 background boxes

public function testAPlanWithThreeMarksIsReadLikeThePlanAlone(): void
// fixture made-up-plan-with-marks.svg (made up): one region, rasterOnly true, backgroundBoxes [], pathCount 4
```

- [ ] **9Eb.beta: the failing tests through the standard profile**

`tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`:

```php
public function testTheLabelsOnAnImageWithSmallMarksLeaveTheText(): void
// made up: read('made-up-plan-with-marks', ['made-up-plan-with-marks.svg'])
// the text holds none of 'Schulhaus A', 'Turnhalle', 'Velounterstand' (the three labels whose words the body text does
// not use); it holds 'Der Pausenplatz bleibt während der Bauzeit offen.'; countGraphicHints === 0

public function testATitleOnPanelsOverAPhotographStaysRead(): void
// read('ch-efk-whistleblowing-p1', ['ch-efk-whistleblowing-page-1.svg']): the text holds
// 'Korruptionsprävention und Whistleblowing' and 'Hinschauen, handeln, informieren und reagieren'; countGraphicHints === 0
```

The second passes on `develop`; it pins a page that must not change.

- [ ] **9Eb.gamma: run the new tests; all but the two pins of `ch-efk-whistleblowing` fail**

- [ ] **9Eb.delta: implement**

`groups()` sets `isImageWithMarksOnly` on the finished group from its parts. In `findGraphics()` and `backgroundBoxesOf()` such a group is treated where `$group->isImage` is asked today. The class docblock of `SvgDrawingReader` says what a mark is and why (the labels of a plan with a few legend swatches).

- [ ] **9Eb.epsilon: `composer check` green; take the new condition out of `findGraphics()` once: the tests of the made-up plan fail**

- [ ] **9Eb.zeta: commit** `Fix: read an image with nothing but small marks like the image alone`

- [ ] **9Eb.eta (main session): `php bin/corpus run develop HEAD` on the four stores. Expected: no document changes.**

---

### Task 9Ec: A region is judged once

**Files:**
- Modify: `src/Structure/StructureDraft.php`, `src/Structure/GraphicRegionFilter.php`, `src/Structure/HeadingDetector.php`, `src/Structure/VectorFigureStage.php`
- Test: `tests/Unit/Structure/StructureDraftTest.php`, `tests/Unit/Structure/GraphicRegionFilterJudgedOnceTest.php` (new), `tests/Unit/Structure/HeadingDetectorTest.php`, `tests/Unit/Structure/VectorFigureStageTest.php`, `tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`

**Interfaces:**
- Consumes: the guard of `9Ea` (without it this task reads `made-up-organigram-rows` worse than `develop`).
- Produces: `StructureDraft::$regionsJudgedAsGraphics` (`?list<VectorRegion>`, last constructor argument, null by default; `@internal not covered by semantic versioning`): the regions of the draft that the first asking stage judged as graphics; null as long as no stage has asked, an empty list when it found none. `StructureDraft::withRegionsJudgedAsGraphics(array $regions): self`. `fromLayout()` leaves it null; the nine existing `with…()` methods carry it on.
- Produces: `GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged(StructureDraft $draft, AmountText $amountText): StructureDraft`: the draft itself when it carries an answer, else the draft with the answer of `withoutRegionsOfText()`. `withoutRegionsOfText()` stays as it is and is called from nowhere else.
- Produces: `HeadingDetector::apply()` and `VectorFigureStage::apply()` call `judgeRegionsUnlessAlreadyJudged()` first and read `$draft->regionsJudgedAsGraphics`; every draft they return carries the answer.

- [ ] **9Ec.alpha: the failing tests of the draft and of the filter**

`tests/Unit/Structure/StructureDraftTest.php`, after the pattern of `testTheAcceptedGraphicsSurviveEveryChange`:

```php
public function testNobodyHasJudgedTheRegionsOfAFreshDraft(): void
// StructureDraft::fromLayout(...)->regionsJudgedAsGraphics === null

public function testTheJudgedRegionsSurviveEveryChange(): void
// a draft withRegionsJudgedAsGraphics([$region]) through every other with…() method: still [$region];
// an empty list survives as an empty list, not as null
```

`tests/Unit/Structure/GraphicRegionFilterJudgedOnceTest.php`:

```php
public function testJudgesTheRegionsOfADraftNobodyHasAsked(): void
// a draft with one region that holds three labels: regionsJudgedAsGraphics equals withoutRegionsOfText() of the draft

public function testKeepsTheAnswerADraftCarries(): void
// the same draft withRegionsJudgedAsGraphics([]): the same instance comes back (assertSame)
```

- [ ] **9Ec.beta: the failing tests of the two stages**

`tests/Unit/Structure/HeadingDetectorTest.php`:

```php
public function testStoresWhichRegionsItJudgedAsGraphics(): void
// a draft with a region of labels and no heading anywhere: the returned draft carries [$region]

public function testTakesAnAnswerThatIsAlreadyStored(): void
// the lines and the region $regionOfAGraphic of testAHeadlineOnABackgroundCanBeAHeading ('in a graphic the same line is a label'):
// with withRegionsJudgedAsGraphics([]) on the draft, 'Lenkungsausschuss' is a heading too
```

`tests/Unit/Structure/VectorFigureStageTest.php` (its `apply()` helper gets an optional stored answer):

```php
public function testLeavesARegionAloneThatWasJudgedAsText(): void
// region() with three labels, stored answer []: the items are unchanged, no hint, nothing removed

public function testTakesARegionThatWasJudgedAsAGraphicAlthoughItsTextStandsOnIt(): void
// regionOfABackground() with its text, stored answer [$region]: the text leaves, one hint, the text is listed

public function testJudgesItselfWhenNobodyHasAsked(): void
// region() with three labels, no stored answer: hint as today, and the returned draft carries [$region]
```

- [ ] **9Ec.gamma: the failing tests through the standard profile**

`tests/Unit/Structure/BackgroundRegionsRealPagesTest.php`:

```php
public function testAFormPageJudgedAsTextIsReadWhole(): void
// read('ch-sz-stipendium-form-p3', ['ch-sz-stipendium-form-page-3.svg']): countGraphicHints === 0; the text holds
// 'Waren Sie früher während mindestens zwei Jahren ununterbrochen erwerbstätig' and 'Sozialversicherungs-Nr. 756.';
// readTables()[0][0] === ['Lernendenlohn / Praktikumslohn (gemäss Vertrag)', 'Fr. (pro Jahr)']

public function testAnOrganigramInRowsAndColumnsKeepsItsHint(): void
// made up: read('made-up-organigram-rows', ['made-up-organigram-rows.svg']): countGraphicHints === 1;
// the text holds neither 'Leitung Dienststelle' nor 'Abteilung Betrieb'
```

The second passes on `develop` and after `9Ea`; it pins the dependency of the tasks.

- [ ] **9Ec.delta: run the new tests; all but the pin fail**

- [ ] **9Ec.epsilon: implement**

`StructureDraft`: the property, its `with…()` method, and the argument in `fromLayout()` and in every existing `with…()` method. `GraphicRegionFilter::judgeRegionsUnlessAlreadyJudged()`. In `HeadingDetector::apply()` and `VectorFigureStage::apply()` the draft is judged first and the stage works with `$draft->regionsJudgedAsGraphics` where it called `withoutRegionsOfText()`; `VectorFigureStage` keeps its early return for a draft without regions. The class docblocks of `GraphicRegionFilter`, `HeadingDetector` and `VectorFigureStage` say that a region is judged once and by whom.

- [ ] **9Ec.zeta: `composer check` green. Checks by taking out once: without the stored answer in `VectorFigureStage` the form page test fails; without the guard of `9Ea` in `standsUnderText()` the test of the organigram in rows and columns fails; with one `with…()` method not carrying the answer the test of the draft fails.**

- [ ] **9Ec.eta: commit** `Fix: judge a region once for all stages`

- [ ] **9Ec.theta (main session): `php bin/corpus run develop HEAD` on the four stores. Expected: `ch-sz-stipendium-form` in the general store and no other document. The snapshot of that document is compared with the simulation of the spec ("Measured", point 2): page 3 has its eight headings, 16 paragraphs and one table of three rows, and no hint.**

- [ ] **9Ec.iota (main session): a review subagent (Fable, `high`) reads `ch-sz-stipendium-form` p3 beside its page; the page is rendered for the owner to look at in a browser.**

---

### Task 9Ed: Versions and records

**Files:**
- Modify: `src/Profile/Profile.php` (`STANDARD_VERSION` `'39'` to `'40'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 46 to 47), the tests that pin the two numbers, `README.md`
- Create: `docs/session-notes/2026-12-26-part-9e-limits-of-the-background-rule.md`
- Modify: `docs/open-points.md`, `CLAUDE.md`, `docs/quality-improvement-roadmap.md`, `docs/session-notes/2026-12-25-release-4.6.0-handover.md`; the spec gets a section "Changed during the build" where the build departs from it

- [ ] **9Ed.alpha: raise the versions.** One commit `Chore: raise the profile version to 40 and the cache format to 47`. `composer check` green.

- [ ] **9Ed.beta: README, "Upgrading from 4.5.0".** The line "Version" and every place that names 39 and 46; under "What a project may have to change", beside `$backgroundBoxes`: `VectorRegion` has a second new optional property, `$isJoinedByConnectors`, which a project that builds or copies regions carries too. Under "What readers of the output see", one sentence: an organigram of filled boxes joined by lines keeps its hint, the labels on an image with a few small marks leave the text as they do without the marks, and a region is judged once, so a page is no longer read in part. Commit `Docs: say in the README what step 9E changes`.

- [ ] **9Ed.gamma (main session): the measures.** On the four stores: `losses`, `tables`, `cells`, `columns`, `pages`, `frames` against the figures to hold in `CLAUDE.md`; the line `observed, no target` with its new value; `tools/check-reading-report.php`.

- [ ] **9Ed.delta (main session): the review of the branch** (Fable, `high`), then the records: the session note (what was built, figures, what the reviews found, rulings, what was left out); `docs/open-points.md` (the two points `9E` and the first half of the point about `holdsRunningText()` removed, the point about a chart inside a ruled grid worded anew, the points of the spec, "Points this step leaves", added); `CLAUDE.md` "State" replaced; the roadmap; the handover of the release (points 4 and 5 are to be repeated at the new head). Commit `Docs: record step 9E`.

- [ ] **9Ed.epsilon: `git flow feature finish limits-of-the-background-rule`, then `git push` for `develop`, each call alone.**
