# Step 9Fa: The Place of the Images Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** An image more than four times as long as wide gets its figure hint when the drawing of its page shows that it stands alone.

**Architecture:** `SvgDrawingReader` gives, from the one reading of a page drawing that finds the regions of graphics, also the images the page places, with their size in pixels and their visible box. They travel beside the regions (`VectorRegionScan`, `PdfLayout`, `StructureDraft`) to `FigureFilter`, which finds an image of the image list among them by page and size in pixels.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-27-part-9fa-place-of-images-design.md`, approved by the owner on 2026-12-27 (read it whole; "Measured" holds the evidence). Open points: `docs/open-points.md`, gone through for the spec on 2026-12-27; none was added since.

## Global Constraints

- Branch `feature/place-of-images` (`git flow feature start place-of-images`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are the tasks `9Fa.alpha` to `9Fa.epsilon`; their points are plain numbers, always named with their task ("`9Fa.beta`, point 3").
- Test first. Every condition is pinned: its test fails when the condition is taken out (do it once, and say so in the report of the task).
- "Touches" is a distance of at most 6 pt between the visible boxes, horizontally and vertically: `SvgDrawingReader::JOIN_DISTANCE_POINTS`, never written a second time. 1 pt is 1.5 pixels (`SvgDrawingReader::PIXELS_PER_POINT`).
- The rule never asks how an image is stored, nor whether text stands on it. The rule for images of at most four to one does not change and asks no place.
- Without placed images every figure count is as today.
- No new block kind, schema 2 unchanged. The public API grows by optional members only; `tests/Unit/PublicApiTest.php` stays green without an edit to its list. New members of public classes that hold `PlacedImage` are marked `@internal`, not covered by semantic versioning, as their neighbours are.
- The interface `PdfTextExtractor` does not change.
- No words of a language in the code. Nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository.
- Fixtures are real pages of public documents with their source in `tests/fixtures/SOURCES.md`; no file over about 1 MB. The main session prepares them (`9Fa.beta`, point 1).
- The names of classes, methods, properties and constants below are the interfaces between the tasks; inside a class the builder is free.
- Subagents: `9Fa.alpha` Sonnet (`medium`); `9Fa.beta` to `9Fa.delta` Opus (`medium`); reviews of each task and of the branch Fable (`high`); no forks. The main session briefs, prepares fixtures, runs the corpus comparisons, integrates and commits.
- `composer check` is green at the end of every task.
- Corpus commands of the four stores: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"; `php bin/corpus run develop HEAD` takes the same `--corpus`, `--store`, `--manifest` options and compares committed states only. Each call stands alone. Scratch files go to `$TMPDIR`, never into the repository.

## Review Focus

1. Page numbers: the image list counts pages from 1, a drawing from 0. An image must not be judged by an image of the page beside it. Test in `9Fa.delta` (point 1, `testLooksOnlyAtTheImagesOfItsOwnPage`).
2. The same wide image placed twice on a page: far apart it is one figure; drawn over itself it touches a copy and is none. Test in `9Fa.delta` (point 1).
3. An older git state in the corpus worker: the `develop` side has no `readDrawing()`; it must keep its regions, else the comparison shows differences that are not real. Test in `9Fa.gamma` (point 2) and the empty corpus run at its end.
4. The scan of the drawings stops early or a page fails: the images of the pages that were read are still there, the others give no hint and no error. Test in `9Fa.gamma` (point 1).
5. An image cut by a clip path, or lying outside the page: the visible part counts for "touches"; one with no visible part is no placed image and touches nothing. Test in `9Fa.beta` (point 2).

## File Structure

- `src/Layout/PlacedImage.php` (new): one image as the drawing of a page places it.
- `src/Layout/PageDrawing.php` (new): what one reading of a page drawing gives, regions and placed images.
- `src/Layout/SvgDrawingReader.php`: `readDrawing()`.
- `src/Layout/VectorRegionScan.php`, `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php`: carry the placed images.
- `src/Poppler/PopplerPdfTextExtractor.php`, `src/Corpus/RecordedPdfTextExtractor.php`, `src/PdfConverter.php`: fill and hand them on.
- `src/Corpus/RecordedDrawings.php` (new): adds the recorded drawings of a document to its layout, for any git state; replaces the same loop in `bin/corpus-structure`, `tools/render-corpus.php` and `tools/table-semantics.php`.
- `src/Structure/FigureFilter.php`, `src/Structure/FigureHintInserter.php`: the rule.

---

### Task 9Fa.alpha: One helper copies the draft

**Files:**
- Modify: `src/Structure/StructureDraft.php`
- Test: `tests/Unit/Structure/StructureDraftTest.php`

**Interfaces:**
- Produces: the ten `with…()` methods of `StructureDraft` keep their signatures. Each names only the property it changes.

- [ ] **1. Write the test that pins the copying.** With a data provider over the ten methods, on `draftWithEveryValueSet()`:

```php
/** @param \Closure(StructureDraft): StructureDraft $change */
#[DataProvider('changesOfOneValue')]
public function testEveryChangeTouchesItsOwnValueAlone(string $property, mixed $expected, \Closure $change): void
{
    $draft = $this->draftWithEveryValueSet();

    self::assertSame([$property => $expected] + get_object_vars($draft), [$property => $expected] + get_object_vars($change($draft)));
    self::assertSame($expected, $change($draft)->{$property});
}
```

The provider has one entry per method, with a value that differs from the one of the draft: `[]` for the lists (`withItems`, `withLinesOfTextCellTables`, `withLinesOfExplainingLists`, `withLinesOfFootnotes`, `withGraphicsWithoutText`, `withRotatedWords`, `withAcceptedGraphics`), `'Neu'` for `withTitle`, one made-up `VectorRegion` for `withRegionsJudgedAsGraphics`. `withAddedRemovedTexts` appends, so it gets a test of its own with the same first assertion and the expected list `[...$draft->removedTexts, $added]`. Another test: `withItems([3 => $a, 7 => $b])->items` is `[$a, $b]`.

- [ ] **2. Run it: green on the code as it is** (`vendor/bin/phpunit tests/Unit/Structure/StructureDraftTest.php`); it pins, it does not drive.

- [ ] **3. Refactor.** One private method that takes the changed properties by name and copies the rest with `new self(...[...get_object_vars($this), ...$changes])`; the constructor parameters are all promoted, so the names agree. `fromLayout()` names its arguments and leaves out those that have their default. The library supports PHP 8.4: no `clone with`.

- [ ] **4. `composer check` green.** Taken out once: a `with…()` method that names the wrong property fails the test.

- [ ] **5. Commit** `Refactor: copy the draft in one place`

- [ ] **6 (main session). `php bin/corpus run develop HEAD` on the four stores: no difference.**

---

### Task 9Fa.beta: The drawing gives the placed images

**Files:**
- Create: `src/Layout/PlacedImage.php`, `src/Layout/PageDrawing.php`, `tests/Unit/Layout/PlacedImageTest.php`
- Modify: `src/Layout/SvgDrawingReader.php`
- Test: `tests/Unit/Layout/SvgDrawingReaderTest.php`
- Fixtures: the three drawings and four lists of point 1, `tests/fixtures/SOURCES.md`

**Interfaces:**
- Produces: `final readonly class PlacedImage` (`@internal`), `__construct(public int $pageIndex, public int $widthPixels, public int $heightPixels, public float $top, public float $left, public float $bottom, public float $right)`; the box is the visible part in pdftohtml pixels of the sheet, in the order of `VectorRegion`.
- Produces: `PlacedImage::isNear(self $other, float $distanceInPixels): bool`, the rule of `DrawingBox::isNear()` (a gap of exactly the distance is near); it does not compare the pages.
- Produces: `final readonly class PageDrawing` (`@internal`), `__construct(public array $regions, public array $placedImages)`, `list<VectorRegion>` and `list<PlacedImage>`.
- Produces: `SvgDrawingReader::readDrawing(string $svg, int $pageIndex): PageDrawing`; throws `TextExtractionFailedException` as `read()` does. `read()` keeps its signature and returns `readDrawing(...)->regions`.
- Produces: `SvgDrawingReader::JOIN_DISTANCE_POINTS` is public.

- [ ] **1 (main session). The fixtures**, one commit `Test: add the pages for step 9Fa`. Drawings: the recorded `page-N.svg` without the glyph definitions (`<g id="glyph-…">`), without the `<use>` that place glyphs, the data of every image replaced by `data:image/png;base64,AAAA`. Checked for each: `read()` gives the same regions for the stripped file as for the recorded one. Lists: the recorded `images.txt`, whole.

| Files (`svg/…`, `images/…`) | Source |
| --- | --- |
| `gr-24.1391.01-page-9.svg`, `gr-24.1391.01-list.txt` | bs-docs store, `24.1391.01` |
| `gr-25.1220.01-page-4.svg`, `gr-25.1220.01-list.txt` | bs-docs store, `25.1220.01` |
| `newsletter-nhcf-page-7.svg`, `newsletter-nhcf-list.txt` | general corpus, `newsletter-nhcf` |
| `ch-efk-whistleblowing-list.txt` (its drawing of page 1 is a fixture already) | general corpus, `ch-efk-whistleblowing` |

- [ ] **2. Write the failing tests.** `PlacedImageTest`: boxes 9.0 pixels apart are near at 9.0, boxes 9.1 apart are not, in each direction; overlapping boxes are near; boxes apart in one direction only are not. `SvgDrawingReaderTest`, with the helpers `svg()`, `imageDefinition()`, `imageUse()`:

```php
public function testReadsThePlaceOfAnImage(): void
{
    $drawing = (new SvgDrawingReader())->readDrawing($this->svg($this->imageUse('source-7', 62.0, 666.0, 0.5), $this->imageDefinition('source-7', 940, 180)), 8);

    self::assertEquals([new PlacedImage(8, 940, 180, 999.0, 93.0, 1134.0, 798.0)], $drawing->placedImages);
}

public function testReadsThePlacedImagesOfRecordedPages(): void
// gr-24.1391.01-page-9.svg, index 8: exactly one, 941 x 189, left 93.5, top 999.2, right 769.5, bottom 1135.1 (delta 0.1)
// gr-25.1220.01-page-4.svg, index 3: exactly one, 1104 x 186
// newsletter-nhcf-page-7.svg, index 6: ten, the first 2268 x 490
// ch-efk-whistleblowing-page-1.svg, index 0: none of 956 x 228 or 956 x 224
```

One test each, by name:
  - `testAPlacedImageIsItsVisiblePart`: inside a `<g clip-path>` of half its width the box is cut there and the size in pixels stays; an image across the page edge is cut at the edge.
  - `testAnImageOutsideThePageOrItsClipPathIsNotPlaced`: none.
  - `testTheSoftMaskOfAnImageIsNotPlaced`: a `<use>` inside a `<mask>` of the definitions, none.
  - `testAClippedGroupIsNoPlacedImage`: the group of `testAClippedGroupThePagePlacesWithUseIsARasterRegionToo`: one region, no placed image.
  - `testEveryPlaceOfAnImageIsListed`: the same definition placed twice gives two, in the order of the drawing.
  - `testASmallImageIsPlacedToo`: 20 x 20 pixels at 0.5: no region, one placed image.
  - `testTheRegionsOfADrawingAreThoseOfRead`: for the four recorded pages `readDrawing()->regions` equals `read()`.

- [ ] **3. Run them; they fail** (`readDrawing` is not defined).

- [ ] **4. Implement.** The placed images are collected in the one pass of `drawnShapes()`, where `<use>` is handled; the definitions remember the size in pixels of an `<image>`, which tells it from a clipped group. The class docblock says what is given and what is not (a clipped group, a group with a transform, a soft mask).

- [ ] **5. `composer check` green.** Taken out once: without the clip the first of the named tests fails; with groups counted as images the fourth fails.

- [ ] **6. Commit** `Feat: read the place of the images from the page drawing`

- [ ] **7 (main session). `php bin/corpus run develop HEAD` on the four stores: no difference.**

---

### Task 9Fa.gamma: The way to the stages

**Files:**
- Create: `src/Corpus/RecordedDrawings.php`, `tests/Unit/Corpus/RecordedDrawingsTest.php`
- Modify: `src/Layout/VectorRegionScan.php`, `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php`, `src/Poppler/PopplerPdfTextExtractor.php`, `src/Corpus/RecordedPdfTextExtractor.php`, `src/PdfConverter.php`, `bin/corpus-structure`, `tools/render-corpus.php`, `tools/table-semantics.php`
- Test: `tests/Unit/Layout/VectorRegionScanTest.php`, `tests/Unit/Layout/PdfLayoutTest.php`, `tests/Unit/Structure/StructureDraftTest.php`, `tests/Unit/Corpus/RecordedPdfTextExtractorTest.php`, `tests/Unit/PdfConverterTest.php`, `tests/Integration/Poppler/PopplerPdfTextExtractorTest.php`

**Interfaces:**
- Consumes: `SvgDrawingReader::readDrawing()`, `PageDrawing`, `PlacedImage` of `9Fa.beta`.
- Produces: `VectorRegionScan::__construct(..., ?string $firstFailure = null, public array $placedImages = [])` and `VectorRegionScan::complete(array $regions, int $pageCount, array $placedImages = []): self`.
- Produces: `PdfLayout::$placedImages` (last constructor parameter, `[]` by default) and `PdfLayout::withPlacedImages(array $placedImages): self`, both `list<PlacedImage>`; `withImages()`, `withVectorRegions()` and `withoutTheContentOfPages()` carry them on.
- Produces: `StructureDraft::$placedImages` (last constructor parameter, `[]` by default), filled by `fromLayout()`.
- Produces: `RecordedDrawings` (`@internal`, final readonly), `__construct(CorpusStore $store, string $id)`, `addTo(object $layout): object`: the layout with the regions and, when the loaded state knows them, the placed images of all recorded drawings; throws what the reader throws.

- [ ] **1. Write the failing tests of the library.**
  - `VectorRegionScanTest`: a scan keeps the placed images it is given, through the constructor and `complete()`; without them the list is empty.
  - `PdfLayoutTest`: `withPlacedImages([$image])->placedImages` is `[$image]`; it survives `withImages([])`, `withVectorRegions([])` and `withoutTheContentOfPages([1])`; on a page with a `PageTurn` the box stays as given (positions of the sheet).
  - `StructureDraftTest`: `draftWithEveryValueSet()` gets a `placedImages` value (its own check asks for it); `fromLayout()` takes the images of the layout.
  - `RecordedPdfTextExtractorTest`: with `gr-24.1391.01-page-9.svg` recorded as page 2 the scan holds the one image with page index 1.
  - `PdfConverterTest`: a `Profile` with one recording stage and a `FakePdfTextExtractor` whose scan is `new VectorRegionScan([], 2, 1, placedImages: [$image])`, that is a scan that stopped early: the stage sees `[$image]` in `$draft->placedImages`, and the incomplete scan is reported once as today. When `extractVectorRegions` throws, the stage sees `[]`.
  - `PopplerPdfTextExtractorTest` (integration): the scan of a PDF of the test fixtures that holds an image gives one placed image with the size in pixels that `extractImages()` gives for the same page. If no PDF there holds an image, the test writes a one-page PDF with an image object of 8 by 2 pixels, as the class builds its other PDFs.

- [ ] **2. Write the failing tests of the corpus tool.** `RecordedDrawingsTest`, on a temporary store with `gr-24.1391.01-page-9.svg` as page 1:

```php
public function testAddsTheRegionsAndThePlacedImages(): void
// a real PdfLayout with one page of 1262.0: placedImages has one of 941 x 189, vectorRegions equals read() of the page

public function testAddsTheRegionsAloneToALayoutThatKnowsNoPlacedImages(): void
// a stub object with withVectorRegions() only: it got the regions, and nothing throws

public function testADrawingThatCannotBeReadFails(): void
// 'this is no drawing' as page 1: TextExtractionFailedException
```

- [ ] **3. Run them; they fail.**

- [ ] **4. Implement the library.** `PopplerPdfTextExtractor` keeps skipping a page that fails; its placed images follow its regions. In `PdfConverter` the method that returns the regions returns the scan, so that `withVectorRegions()` hands on both; a scan that throws gives neither. The docblock of `PdfLayout` says that the placed images are positions of the sheet, neither turned nor checked against the scale of the text, because they are compared only with images of the same drawing.

- [ ] **5. Implement `RecordedDrawings`** and use it in the worker and the two tools in place of their loops. It is loaded from this checkout with `require`, beside `RecordedWordBoxes.php`, in all three. An older state is told by `method_exists()` of `readDrawing` on `SvgDrawingReader` and of `withPlacedImages` on the layout; without either it uses `read()`. The worker keeps its catch: a drawing that cannot be read costs the hints of the document and is reported.

- [ ] **6. `composer check` green.** Taken out once: without the check for an older state the second test of `RecordedDrawingsTest` fails; without the hand-over in `PdfConverter` its test fails.

- [ ] **7. Commit** `Feat: hand the places of the images to the stages`

- [ ] **8 (main session). `php bin/corpus run develop HEAD` on the four stores: no difference.** This run also proves the older state: with the regions of `develop` lost, hints would differ.

---

### Task 9Fa.delta: A wide image that stands alone is a figure

**Files:**
- Modify: `src/Structure/FigureFilter.php`, `src/Structure/FigureHintInserter.php`, `src/Profile/Profile.php` (`STANDARD_VERSION` `'40'` to `'41'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 47 to 48)
- Test: `tests/Unit/Structure/FigureFilterTest.php`, `tests/Unit/Structure/FigureHintInserterTest.php`

**Interfaces:**
- Consumes: `StructureDraft::$placedImages`, `PlacedImage::isNear()`, `SvgDrawingReader::JOIN_DISTANCE_POINTS`, `SvgDrawingReader::PIXELS_PER_POINT`.
- Produces: `FigureFilter::figureCountsByPage(array $images, array $pageSizes = [], array $placedImages = []): array`.

- [ ] **1. Write the failing tests.** In `FigureFilterTest`, the wide image is `new PdfImage(9, 940, 180, 150, 150, 25)` (page 9, ratio 5.2, 1.2 inches high), its place `new PlacedImage(8, 940, 180, 999.0, 93.0, 1134.0, 798.0)`:

```php
public function testAWideImageThatStandsAloneIsAFigure(): void
{
    self::assertSame([9 => 1], (new FigureFilter())->figureCountsByPage([$this->wideImage()], [], [$this->placeOfTheWideImage()]));
}
```

By name, each with the counts it expects:
  - `testAWideImageWithoutAKnownPlaceIsNoFigure`: no placed images, and one of 941 x 180: `[]` both times.
  - `testAWideImageThatAnotherImageTouchesIsNoFigure`: another of 100 x 100 pixels whose top is 1143.0 (a gap of 9.0): `[]`; top 1143.1: `[9 => 1]`. The other image is not in the list.
  - `testLooksOnlyAtTheImagesOfItsOwnPage`: the touching image with page index 7 and with 9: `[9 => 1]`; the place of the wide image with page index 9 alone: `[]`.
  - `testAWideImagePlacedTwiceIsOneFigureWhenBothStandAlone`: a second place far above: `[9 => 1]`; a second place on the same box: `[]`; two places apart, one of them touched by a third image: `[]`.
  - `testAWideImageMeetsTheOtherConditionsOfAFigureToo`: alone, but 149 pixels high; alone, but on three pages; alone, but a soft mask: `[]` each.
  - `testAnImageThatIsNotWideIsAFigureWhateverTouchesIt`: 600 x 400 with a touching image: `[9 => 1]`.
  - `testTheWideDiagramsOfRecordedPagesAreFigures`: with the list and the drawing fixture of `9Fa.beta`, read with `PdfImageListReader` and `readDrawing()`: `gr-24.1391.01` `[9 => 1, 10 => 1]` (today `[10 => 1]`), `gr-25.1220.01` `[4 => 1, 8 => 1]` (today `[8 => 1]`).
  - `testTheStripsAndShadowsOfRecordedPagesAreNoFigures`: `newsletter-nhcf` with the drawing of page 7 keeps `8` on page 7; `ch-efk-whistleblowing` with the drawing of page 1 stays `[1 => 1, 5 => 1]`.

  In `FigureHintInserterTest`: `testAWideImageThatStandsAloneGetsItsHint`: a draft with the wide image and its place gives one figure hint of page 9 with count 1; without the place the draft stays as it is.

- [ ] **2. Run them; those that expect a wide figure fail.**

- [ ] **3. Implement.** An image is a figure when it meets the conditions of today, the ratio aside, and is at most four times as long as wide or stands alone. It stands alone when its page holds at least one placed image of its size in pixels and none of these has another placed image of the page, whatever its size, within the distance. The class docblock tells the rule and why the bound of four to one keeps strips out.

- [ ] **4. Raise the two versions.** Tests that pin the numbers follow.

- [ ] **5. `composer check` green.** Taken out once each: the check of the distance, the check of the page, the check that the image was found; a test fails each time.

- [ ] **6. Commit** `Feat: give a wide image that stands alone its figure hint`

- [ ] **7 (main session). `php bin/corpus run develop HEAD` on the four stores.** Expected: `24.1391.01` (a hint on p9), `25.1220.01` (a hint on p4), `26.5331.01` (p1, 1 to 2), nothing else; the snapshot files of every other document are byte-equal (`cmp`). `run` exits with 1 for these, because the number of hints changed; the change is wanted. Any other difference is a fault: stop and find its cause.

---

### Task 9Fa.epsilon: Proof and records

**Files:**
- Create: `docs/session-notes/2026-12-27-part-9fa-place-of-images.md`
- Modify: `README.md`, `docs/open-points.md`, `CLAUDE.md`, `docs/quality-improvement-roadmap.md`; the spec gets a section "Changed during the build" where the build departs from it

- [ ] **1 (main session). The three pages** are read beside their PDF page by a review subagent (Fable, `high`); the two diagrams are rendered with their hint and looked at in a browser.

- [ ] **2 (main session). The measures** on the four stores: `losses`, `tables`, `cells`, `columns`, `pages`, `frames` against the figures to hold in `CLAUDE.md`, all unchanged.

- [ ] **3. README**, a new section "Upgrading from 4.6.0" above the one from 4.5.0, marked as not released yet: the versions 41 and 48; readers see a figure hint for a wide diagram or a table set as a picture; an extractor of a project that builds its own `VectorRegionScan` may fill `$placedImages`, else its wide images stay without a hint; a project with its own corpus worker passes the placed images with `PdfLayout::withPlacedImages()`, `src/Corpus/RecordedDrawings.php` shows how. Commit `Docs: say in the README what step 9Fa changes`.

- [ ] **4 (main session). The review of the branch** (Fable, `high`), then the records in one commit `Docs: record step 9Fa`: the session note (what was built, figures, what the reviews found, rulings); `docs/open-points.md` (the points `9F` worded anew for `9Fb`, with the oversized sheet of `26.5331.01` and the images in groups; the point on `new StructureDraft(...)` removed, closed by `9Fa.alpha`; the point for the corpus worker of bs-docs extended by the placed images); `CLAUDE.md` ("State" replaced; the line on the corpus worker of a project names the placed images); the roadmap.

- [ ] **5. `git flow feature finish place-of-images`, then `git push` for `develop`, each call alone.** No release: it follows after `9Fb`.
