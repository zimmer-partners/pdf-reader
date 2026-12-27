# Step 9Fb: The Figures Come from the Drawing Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every figure hint is judged by what the drawing of its page shows: images that touch count once, a picture that fills its page gets a hint unless it lies under the text, and a picture with a drawn graphic is one figure.

**Architecture:** `SvgDrawingReader` also places the images that stand inside a placed group of the definitions. A new helper joins the placed images of a page into pictures; `FigureFilter` judges pictures instead of entries of the image list and keeps the list only for what the drawing does not place. `VectorFigureStage` asks `FigureFilter` which of its graphics a picture touches, gives those no graphic hint and hands them on in the draft, so `FigureHintInserter` counts each as one figure. A new command `bin/corpus figures` measures every task against reference pages judged by eye.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-27-part-9fb-figures-from-the-drawing-design.md`, approved by the owner on 2026-12-27 (read it whole; "Decided by the owner" and "Measured" hold the decisions and the evidence). Measure: `docs/session-notes/2026-12-27-part-9fb-measure.md`. Open points: `docs/open-points.md`, gone through for the spec; since then only the point of part 11 on relative sizes was added, which this plan does not touch.

## Global Constraints

- Branch `feature/figures-from-the-drawing` (`git flow feature start figures-from-the-drawing`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are the tasks `9Fb.alpha` to `9Fb.zeta`; their points are plain numbers, always named with their task ("`9Fb.gamma`, point 3").
- Test first. Every condition is pinned: its test fails when the condition is taken out (do it once, and say so in the report of the task).
- No text may change. After every task from `9Fb.beta` on, the snapshot files of `develop` and `HEAD` differ in lines `[FIGURE-HINT …]` and `[GRAPHIC-HINT …]` only; any other difference is a fault: stop and find its cause.
- "Touch" is a distance of at most 6 pt between boxes, horizontally and vertically, a gap of exactly 6 pt included: `SvgDrawingReader::JOIN_DISTANCE_POINTS`, never written a second time. 1 pt is 1.5 pixels (`SvgDrawingReader::PIXELS_PER_POINT`), an inch 108 pixels.
- The bound of 12 lines is `GraphicRegionFilter::MAX_LINES_PER_SHAPE`, never written a second time; the lines are those of the layout page, the whole page.
- The rule never asks how an image is stored. No page is drawn a second time. A page whose drawing was not read reads as today.
- No new block kind, schema 2 unchanged, no new public member: `tests/Unit/PublicApiTest.php` stays green without an edit to its list. New classes and new members of `StructureDraft` and `PlacedImage` are `@internal`, not covered by semantic versioning.
- No words of a language in the code. Nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository but numbers and shapes; the private reference file is committed in the submodule.
- Fixtures are real pages of public documents with their source in `tests/fixtures/SOURCES.md`; no file over about 1 MB. The main session prepares them.
- A reference row is changed only after a look at the page, never to fit the measure.
- The names of classes, methods, properties and constants below are the interfaces between the tasks; inside a class the builder is free.
- Subagents, no forks: code of `9Fb.alpha` Sonnet (`medium`); the second reading Fable (`high`); `9Fb.beta` and `9Fb.delta` Opus (`medium`); `9Fb.gamma` and `9Fb.epsilon` Opus (`high`); the review of each task, the reading of the changed pages and the review of the branch Fable (`high`). The main session briefs, prepares fixtures, runs the corpus comparisons, integrates and commits.
- `composer check` is green at the end of every task.
- Corpus commands of the four stores: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"; `php bin/corpus run develop HEAD` and `php bin/corpus figures` take the same `--corpus`, `--store`, `--manifest` options. `run` compares committed states only. Each call stands alone. Scratch files go to `$TMPDIR`, never into the repository.

## Review Focus

1. A document in which some pages have a drawing and others have none (the drawing was too large): the pages without one must count from the list as today, the others by pictures; no page may be judged by the images of the page beside it (the list counts pages from 1, a drawing from 0). Tests in `9Fb.gamma` (point 1, `testAPageWithoutPlacedImagesCountsFromTheList`, `testLooksOnlyAtTheImagesOfItsOwnPage`).
2. Placed images without a usable list (the list is empty or holds no entry of their size): they are still pictures and never count as repeated. Test in `9Fb.gamma` (point 1, `testAPlacedImageWithoutAnEntryOfTheListIsAPicture`).
3. One image drawn several times on the same box, or one photograph in layers (the covers of `bl-afp-2027-2030`): one picture, counted once. Test in `9Fb.gamma` (point 1, `testAnImageDrawnOverItselfIsOnePicture`).
4. A page whose text is set sideways on its sheet: the graphics stand in the positions of the turned page, the pictures in those of the sheet; they touch only after the picture is turned. Test in `9Fb.epsilon` (point 1, `testOnAPageSetSidewaysThePictureIsTurnedBeforeItIsCompared`).
5. A page with very many placed images (pictograms, shadows): the joining compares pairs; it must end in reasonable time and the corpus run must not become noticeably slower. Test in `9Fb.gamma` (point 1, `testJoinsAPageOfTwoThousandImages`) and the run time of the corpus run of `9Fb.gamma`, compared with that of `9Fb.beta`.

## File Structure

- `src/Corpus/FigureReference.php`, `FigureReferenceSet.php`, `FigureScore.php`, `SnapshotFigureScorer.php`, `FigureMeasureReport.php` (new), `src/Corpus/CorpusCommand.php`: the measure, after the classes of `bin/corpus losses`.
- `tests/Corpus/figures.tsv`, `tests/Corpus/general/figures.tsv`, `tests/Corpus/figures-bsdocs.tsv`, `docs/private-artefacts/quality-review-samples/figures.tsv` (new): the reference.
- `src/Layout/DrawnShapes.php` (new): what one pass over a page drawing collects. `src/Layout/SvgDrawingReader.php`, `src/Layout/PlacedImage.php`: images inside placed groups, the size of the sheet.
- `src/Structure/Picture.php`, `src/Structure/PagePictures.php` (new): the picture and the joining.
- `src/Structure/FigureFilter.php`: the rule. `src/Structure/StructureDraft.php`: the lines per page, the page turns, the graphics that are part of a figure.
- `src/Structure/VectorFigureStage.php`, `src/Structure/FigureHintInserter.php`: one hint for a picture and a graphic that touch.

---

### Task 9Fb.alpha: The reference and its measure

**Files:**
- Create: the five classes of `src/Corpus` named above with a test each in `tests/Unit/Corpus/`; the four reference files
- Modify: `src/Corpus/CorpusCommand.php`, `tests/Unit/Corpus/CorpusCommandTest.php`, `README.md` (the list of commands), `docs/session-notes/2026-12-27-part-9fb-figure-reference/*.tsv` (corrections of the second reading)

**Interfaces:**
- Produces: `FigureReference::__construct(public string $documentId, public int $pdfPage, public string $case, public int $figures, public int $pictures, public string $note)`. `figures` is what the figure hint of the page must count, `pictures` what a reader sees.
- Produces: `FigureReferenceSet::fromFile(string $path): list<FigureReference>` and `FigureReferenceSet::CASES = ['picture', 'pieces', 'collage', 'full-page', 'mixed', 'background', 'decoration', 'scan']`. File: tab-separated `document id, PDF page, case, figures, pictures, note`, lines starting with `#` are comments; faults are reported with the line number, as `LossReferenceSet` does.
- Produces: `SnapshotFigureScorer::scores(string $snapshotDirectory, array $references): list<FigureScore>`; it reads `<id>.txt` and sums per page the `n` of the lines `[FIGURE-HINT pP nN]` and of `[GRAPHIC-HINT pP nN]`. `FigureScore::measured(FigureReference $reference, int $figuresHinted, int $graphicsHinted)`, `FigureScore::notMeasured(FigureReference $reference)` (no snapshot file of the document), `hasRightPresence(): bool` (a figure hint exactly when `figures` is above 0), `hasRightCount(): bool`.
- Produces: `FigureMeasureReport::render(array $scores): string`: the wrong and the unmeasured pages as a table (document, page, case, expected, measured, in the style of `LossMeasureReport`), then per case and in all: pages, presence right, count right, pages with a figure and no figure hint (and how many of these have a graphic hint instead), pages with a figure hint and no figure.
- Produces: the command `figures [A] [--figures FILE]`; default file `figures.tsv` beside the manifest; it reads the head of the last run when no snapshot is named, exits with 0, and names at most one snapshot, as `losses` does.

The cases name what makes the page hard: `picture` (pictures that stand apart), `pieces` (one picture the PDF holds in pieces), `collage` (pictures that touch or stand inside one image), `full-page` (a picture that fills its page), `mixed` (a picture with drawn shapes, or a drawn graphic with pixel parts), `background` (an image under the running text), `decoration` (logos, signatures, stamps, icons, cover art and nothing else), `scan` (a scanned page).

- [ ] **1 (main session). Choose the pages of the second reading** from the three reference files of the measure and the snapshots of the last run: every row marked `unsure:` (45 pages), every page whose figure hint of today differs from the `PAGE` row (60), every page that has a graphic hint today (30), every page with a group row of more than one picture (12); together 107 pages (library 19, general 53, bs-docs 35). Add the pages the measure names under "Still wrong". The main session reads the one private page itself.

- [ ] **2 (main session). Render** each of these pages (`pdftocairo -png`, from `pdf/<id>.pdf` of its store) with the boxes of its reference rows drawn in, by a throwaway script in `$TMPDIR`.

- [ ] **3. Two readers (Fable, `high`), half of the pages each.** For every page they give: the case; `figures`, by eye: pictures a reader sees touching count once, a picture and the drawn shapes on or around it that form one figure with it count once (a map with a drawn legend, a photograph with boxes drawn on it, a drawn diagram with a pixel panel or shadows), a drawing without any pixel part and decoration count 0, a picture under an inch counts; `pictures` as the first reader meant it; and every row of the first reading they would change, with the reason. They are told nothing of the rule and of what the hints of today say.

- [ ] **4 (main session). Write the four reference files.** For a page of the second reading: the values of its reader; where a reader contradicts the first reading, the main session looks at the page and decides, and corrects the reference file of the measure. For every other page: `figures` and `pictures` are the count of its `PAGE` row; the case is `picture` when that is above 0, else `scan` when it has a row of the kind `scan-page`, `background` when it has one of the kind `background`, else `decoration`. Each file starts with comment lines that explain the columns, the cases and how the values were set (after `tests/Corpus/losses.tsv`).

- [ ] **5. Write the failing tests** (builder, after the tests of the losses measure). Among them, in `SnapshotFigureScorerTest`: a snapshot with `[FIGURE-HINT p4 n6]` and `[GRAPHIC-HINT p4 n1]` against a reference of page 4 with 1 figure is measured as 6 figures and 1 graphic, presence right, count wrong; a page without hint lines against 0 is right in both; a document without a snapshot file is not measured. In `FigureMeasureReportTest`: five scores (right; count wrong; figure with a graphic hint only; figure hint without a figure; not measured) give the totals `presence right 2`, `count right 1`, `figure without a figure hint 1`, `a graphic hint instead 1`, `figure hint without a figure 1` and list four pages. In `CorpusCommandTest`: the default file beside the manifest, `--figures`, the head of the last run, two snapshot names refused, a missing file reported. One test reads the three committed public files and finds every document id in its manifest.

- [ ] **6. Run them; they fail. Implement. `composer check` green.**

- [ ] **7. Commit** `Feat: measure the figure hints against reference pages` (code and `README.md`), `Test: add the reference of figures` (the files; the private one in the submodule first), `Docs: correct the first reading of the figure reference` when rows changed.

- [ ] **8 (main session). `php bin/corpus run develop HEAD` on the four stores: no difference. Then `php bin/corpus figures` on the four stores.** The totals are the starting figures; they replace the targets of the spec ("at least 325", "at most 6"), which came from the trial against the first reading. Write them down for the session note.

---

### Task 9Fb.beta: The drawing reader places the images inside placed groups

**Files:**
- Create: `src/Layout/DrawnShapes.php`
- Modify: `src/Layout/SvgDrawingReader.php`, `src/Layout/PlacedImage.php`, `src/Profile/Profile.php` (`STANDARD_VERSION` `'41'` to `'42'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 48 to 49)
- Test: `tests/Unit/Layout/SvgDrawingReaderTest.php`, `tests/Unit/Layout/PlacedImageTest.php`; every test that builds a `PlacedImage`
- Fixtures: `tests/fixtures/svg/slides-cs231n-page-3.svg`, `tests/fixtures/SOURCES.md`

**Interfaces:**
- Produces: `final readonly class DrawnShapes` (`@internal`), `__construct(public float $pageWidth, public float $pageHeight, public array $boxes, public array $ruledLines, public array $placedImages)`: width and height in points, `list<DrawingBox>`, `list<RuledLine>`, `list<PlacedImage>`. `SvgDrawingReader::drawnShapes()` returns it.
- Produces: `PlacedImage::__construct(int $pageIndex, int $widthPixels, int $heightPixels, float $top, float $left, float $bottom, float $right, public float $sheetWidth, public float $sheetHeight)`: the size of the sheet of its drawing in pdftohtml pixels (page size in points times 1.5).
- Produces: `readDrawing()` gives a `PlacedImage` also for an image inside a group of the definitions that the page places.

How the drawing holds such an image (`slides-cs231n`, page 3): in the `<defs>` a `<g id="source-9" clip-path="url(#clip-1)">` holds, inside further groups that may carry a clip path or a mask, a `<use xlink:href="#source-7" transform="matrix(…)"/>` of an `<image id="source-7">`; the page places the group with `<use xlink:href="#source-9" transform="matrix(…)"/>`. The copy of the image inside a `<mask>` carries a `filter`.

- [ ] **1 (main session). The fixture**, commit `Test: add the pages for step 9Fb` together with those of `9Fb.gamma` and `9Fb.epsilon` (table in `9Fb.gamma`, point 1): the recorded `page-N.svg` without the glyph definitions, without the `<use>` that place glyphs, the data of every image replaced by `data:image/png;base64,AAAA`, path data rounded to one decimal where a file would pass 1 MB. Checked for each: `readDrawing()` gives the same regions and placed images for the stripped file as for the recorded one.

- [ ] **2. `Refactor:` `drawnShapes()` returns a `DrawnShapes`.** No test changes; `composer check` green; commit `Refactor: return the drawn shapes of a page as one value`.

- [ ] **3. Write the failing tests** in `SvgDrawingReaderTest` (made-up drawings of a page of 612 by 792 pt, an image of 100 by 50 pixels drawn 100 by 50 pt large, unless said otherwise):
  - `testAPlacedImageKnowsTheSizeOfItsSheet`: `sheetWidth` 918.0, `sheetHeight` 1188.0.
  - `testAnImageInsideAPlacedGroupOfTheDefinitionsIsPlaced`: the image used in the group with `matrix(1, 0, 0, 1, 10, 20)`, the group placed with `matrix(1, 0, 0, 1, 100, 200)`: one placed image of 100 by 50 pixels with left 165.0, top 330.0, right 315.0, bottom 405.0. The group has no clip path; `read()` gives no region more than without the image.
  - `testTheMatrixThatPlacesTheGroupScalesTheImage`: the group placed with `matrix(2, 0, 0, 2, 0, 0)`: left 30.0, top 60.0, right 330.0, bottom 210.0.
  - `testAnImageInAPlacedGroupIsCutToTheClipsOfItsGroups`: the group clipped to the rectangle 10, 20, 60, 70 (left, top, right, bottom in its own units): right 240.0 instead of 315.0; a clipped group inside it that cuts to a bottom of 45: bottom 367.5; a clip that leaves nothing: no placed image.
  - `testAGroupPlacedTwiceGivesItsImagesTwice`; `testAGroupThatThePageDoesNotPlaceGivesNone`.
  - `testAnImageDrawnThroughAFilterIsNotPlaced`: the `<use>` of the image inside the group carries `filter`; the `<use>` of the group on the page carries `filter`; the image stands inside a `<mask>` of the definitions: none each.
  - `testAnImageInAGroupUnderATransformTheReaderDoesNotFollowIsNotPlaced`: `rotate(…)` on the use of the image, on the use of the group, a group with a `transform` between them: none each.
  - `testAnImageInAClippedGroupIsPlacedAndTheGroupStaysOneRegion`: the clipped group of `testAClippedGroupThePagePlacesWithUseIsARasterRegionToo` with an image in it: the same regions as before and one placed image. `testAClippedGroupIsNoPlacedImage` stays (a group without an image).
  - `testReadsTheShadowsOfARecordedSlide`: `slides-cs231n-page-3.svg` gives 13 placed images more than `develop`, among them one of 506 by 410 pixels with left 141.2, top 79.3, right 900.2, bottom 694.3 (delta 1.0) and one of 727 by 46 pixels; its regions are those of `develop`.

- [ ] **4. Run them; they fail. Implement.** In the definitions every group with an id remembers the uses of images inside it (the id, the matrix, the clips of the groups between); the image of an id is looked up when the page places the group. The box is the image through its own matrix, cut to those clips, then through the placing matrix, then cut to the clips of the open groups of the page and to the page, as for an image placed directly. A group placed inside another group of the definitions is not followed. The class docblock says what is placed and what is not.

- [ ] **5. Raise the two versions** here, once for the whole step: this is the first task that can change a reading (the placed images of `slides-cs231n` change, so its hints may; the table of the spec names `9Fb.gamma`, its text the first task that changes a reading). Tests that pin the numbers follow.

- [ ] **6. `composer check` green.** Taken out once each: the clip of the group, the placing matrix, the check of `filter`; a test fails each time.

- [ ] **7. Commit** `Feat: give a placed image the size of its sheet` and `Feat: place the images inside a placed group of the definitions`.

- [ ] **8 (main session). `php bin/corpus run develop HEAD` on the four stores, the snapshot files compared with `cmp`.** Expected: no difference, or hint lines of `slides-cs231n` whose wide image now has a neighbour (the rule of `9Fa`). `bl-afp-2027-2030` (pp. 1 and 446) and one private document hold such images too; a difference there is looked at, any other is a fault. Then `php bin/corpus figures`.

---

### Task 9Fb.gamma: Images that touch are one picture (decision 1)

**Files:**
- Create: `src/Structure/Picture.php`, `src/Structure/PagePictures.php`, `tests/Unit/Structure/PagePicturesTest.php`
- Modify: `src/Structure/FigureFilter.php`, `src/Structure/FigureHintInserter.php`
- Test: `tests/Unit/Structure/FigureFilterTest.php`, `tests/Unit/Structure/FigureHintInserterTest.php`
- Fixtures: see point 1

**Interfaces:**
- Consumes: `PlacedImage` with `sheetWidth`, `sheetHeight` and `isNear()`; `StructureDraft::$images`, `$pageSizes`, `$placedImages`, `$emptiedPageIndexes`.
- Produces: `final readonly class Picture` (`@internal`), `__construct(public int $pageIndex, public float $top, public float $left, public float $bottom, public float $right, public float $sheetWidth, public float $sheetHeight)`, the union box of its images in pixels of the sheet; `widthInches(): float`, `heightInches(): float` (108 pixels an inch); `coversItsSheet(float $share): bool` (at least the share of the sheet in width and in height; false for a sheet without a size).
- Produces: `final readonly class PagePictures` (`@internal`), `PagePictures::of(array $placedImages, array $images): self` (`list<PlacedImage>`, `list<PdfImage>` without soft masks); `onPage(int $pageIndex): list<Picture>`, from top to bottom, then left to right; `placesTheSize(int $pageIndex, int $widthPixels, int $heightPixels): bool`, true also for a repeated image.
- Produces: `FigureFilter::figureCountsByPage(StructureDraft $draft): array<int, int>` (page from 1 => figures); `FigureFilter::MAX_PAGES_PER_OBJECT` is public.

The rule of this task. A placed image is repeated when the list holds entries of its size in pixels for its page and the object of every one of them stands on more than two pages; without such an entry it is not repeated. The pictures of a page are its placed images that are not repeated, joined when their boxes touch, directly or through a chain. A picture is a figure when it is at least an inch wide and high, the document is no scan (`isScan()`, unchanged), its page is not emptied, and it does not cover its sheet (90 %, `MIN_SCANNED_PAGE_COVER`). Beside the pictures, an entry of the list counts as today (an inch, at most two pages per object, at most four to one, not covering its page, once per object) when `placesTheSize()` is false for it. `standsAlone()` goes.

- [ ] **1 (main session). The fixtures**, in the commit of `9Fb.beta`, point 1. Drawings as `svg/<id>-page-N.svg`, lists (the recorded `images.txt`, whole) as `images/<id>-list.txt` where none is a fixture yet:

| Page | Source | What it shows, by the reference |
| --- | --- | --- |
| `newsletter-nhcf` p4 | general corpus | one photograph in 9 pieces: 1 figure (today 6) |
| `de-skript-ulm` p42 | general corpus | two sketches cut out of a scan: 2 figures (today 0) |
| `bl-afp-2027-2030` p11 | library corpus | a title photograph that fills the page: 1 figure from `9Fb.delta` on |
| `de-karlsruhe-ns` p1 | general corpus | letterhead paper under running text: 0 figures |
| `25.2044.01` p6 | bs-docs store | a map with its drawn legend: 1 figure from `9Fb.epsilon` on, no graphic hint |
| `slides-cs231n` p3 | general corpus | a drawn diagram with shadows (`9Fb.beta`) |

- [ ] **2. Write the failing tests.** A helper of `FigureFilterTest` builds the draft from images, page sizes, placed images and emptied pages, so the tests of today keep their values. The sheet is 918 by 1188 pixels; a photograph is a placed image of 600 by 400 pixels with the box top 100.0, left 100.0, bottom 300.0, right 400.0 and a list entry of its size on page 1, unless said otherwise. In `PagePicturesTest` and `FigureFilterTest`:
  - `testTwoImagesSixPointsApartAreOnePicture`: a second image of the same size with top 309.0 and bottom 509.0: one picture with top 100.0, left 100.0, bottom 509.0, right 400.0, and `[1 => 1]`; moved down by 0.1: two pictures, `[1 => 2]`.
  - `testAChainOfImagesIsOnePicture`: three images in a row, each 9.0 from the next: one picture.
  - `testPiecesUnderAnInchAreAFigureTogether`: three strips of 300 by 50 pixels one below the other without a gap: `[1 => 1]`; one strip alone: `[]`.
  - `testTheInchIsMeasuredOnWhatCanBeSeen`: an entry of 2000 by 3000 pixels at 200 ppi whose placed image shows a box of 200 by 150 pixels: `[1 => 1]`; a box of 200 by 100: `[]`.
  - `testARepeatedImageLeavesBeforeTheJoining`: a band between two photographs, 9.0 from each, the photographs 100 apart: with the object of the band on three pages `[1 => 2]`, on two pages `[1 => 1]`; with two entries of the size of the band of which one object stands on one page: `[1 => 1]`.
  - `testAPlacedImageWithoutAnEntryOfTheListIsAPicture`: the photograph with an empty list: `[1 => 1]`.
  - `testAnImageDrawnOverItselfIsOnePicture`: the same box three times: `[1 => 1]`.
  - `testAPictureCountsOnceWhateverTheListHolds`: two entries of the size of the photograph (an image and its hard mask) and one place: `[1 => 1]`.
  - `testAPictureOnAnEmptiedPageIsNoFigure`; `testAPictureThatCoversItsSheetIsNoFigure` (box 0.0, 0.0, 1188.0, 918.0; with a bottom of 1069.1, under 90 %: `[1 => 1]`); `testAScanShowsNoPictures` (the scan of `testADocumentWithOneImageOfItsOwnOnAlmostEveryPageIsAScan` with its images placed).
  - `testAnImageTheDrawingDoesNotPlaceIsJudgedFromTheList`: the photograph placed and a second entry of 800 by 800 pixels at 150 ppi without a place: `[1 => 2]`; the second entry 940 by 180 at 150 ppi: `[1 => 1]` (four to one holds there).
  - `testAPageWithoutPlacedImagesCountsFromTheList`: page 1 with the photograph placed, page 2 with two entries and no placed image: `[1 => 1, 2 => 2]`. `testLooksOnlyAtTheImagesOfItsOwnPage`: two images that would touch, on page indexes 0 and 1: two pictures; an entry of page 2 is not taken for placed by an image of page index 0.
  - `testJoinsAPageOfTwoThousandImages`: a grid of 2000 images of 20 by 20 pixels, 30 apart: 2000 pictures, `[]`.
  - The tests of `9Fa` on a wide image follow the rule: alone it stays `[9 => 1]`; touched by another image it is one picture with it and `[9 => 1]`; without a known place `[]`.
  - `testThePiecesOfARecordedPhotographAreOneFigure`: `newsletter-nhcf` with the drawing of page 4: page 4 counts 1. `testTheSketchesCutOutOfARecordedScanAreFigures`: `de-skript-ulm` with the drawing of page 42: page 42 counts 2. `testARecordedBackgroundIsNoFigure`: `de-karlsruhe-ns` with the drawing of page 1: no count for page 1.
  - In `FigureHintInserterTest`: a draft with three strips that touch gives one figure hint with count 1.

- [ ] **3. Run them; they fail. Implement.** `FigureHintInserter` passes the draft. The docblock of `FigureFilter` tells the rule and why the bound of four to one stays for the list only.

- [ ] **4. `composer check` green.** Taken out once each: the distance of the joining, the chain, the removal of repeated images, the check of the page index, `placesTheSize()`, the emptied pages; a test fails each time.

- [ ] **5. Commit** `Feat: count the images that touch as one figure`

- [ ] **6 (main session). The corpus run, `cmp`, `bin/corpus figures`, as in `9Fb.beta`, point 8.** Expected: hint lines only, among them the pieces of `newsletter-nhcf` pp. 3 to 9 and the maps of `25.2044.01` and `26.0555.01` counted once, hints for `de-skript-ulm` pp. 42 to 44. Every page that `figures` lists as worse than after `9Fb.beta` is looked at and explained or fixed. The run time is compared with that of `9Fb.beta`.

---

### Task 9Fb.delta: A picture that fills its page (decision 2)

**Files:**
- Modify: `src/Structure/StructureDraft.php`, `src/Structure/FigureFilter.php`
- Test: `tests/Unit/Structure/StructureDraftTest.php`, `tests/Unit/Structure/FigureFilterTest.php`

**Interfaces:**
- Produces: `StructureDraft::$lineCountsByPage` (`list<int>` by page index, the number of lines of each layout page; empty for a draft built by hand, which counts as no lines), a constructor parameter after `$placedImages`, filled by `fromLayout()`; `@internal`.
- Produces: in `FigureFilter`, a picture that covers its sheet, and an entry of the list without a place that covers its page, is a figure when at most `GraphicRegionFilter::MAX_LINES_PER_SHAPE` lines stand on its page, and none above.

- [ ] **1. Write the failing tests.** `StructureDraftTest`: `testCarriesTheNumberOfLinesOfEachPage` (a layout of pages with 3, 0 and 14 lines gives `[3, 0, 14]`). `FigureFilterTest`:
  - `testAPictureThatCoversItsSheetIsAFigureUnlessTextStandsOnIt` (replaces `testAPictureThatCoversItsSheetIsNoFigure`): with 12 lines on the page `[1 => 1]`, with 13 `[]`, with no line counts `[1 => 1]`.
  - `testAnEntryOfTheListThatCoversItsPageFollowsTheLinesToo`: the scan page of `testThePageOfAScanIsNoFigure` without a placed image: 12 lines `[1 => 1]`, 13 `[]`; turned by a quarter the same.
  - `testTheLinesOfAnotherPageDoNotCount`: 13 lines on page index 1, the picture on page index 0: `[1 => 1]`.
  - `testAScanAndAnEmptiedPageShowNoFigureWhateverTheirLines`: the scan document and the emptied page of `9Fb.gamma` with 0 lines: `[]`.
  - `testATitlePhotographOfARecordedPageIsAFigure`: `bl-afp-2027-2030` with the drawing of page 11 and 2 lines: page 11 counts 1. `testARecordedBackgroundIsNoFigure` gets the 43 lines of its page and stays without a count.
  - The tests of today that expect no figure for an image covering its page get 13 lines, so they keep saying what they said.

- [ ] **2. Run them; they fail. Implement. `composer check` green.** Taken out once each: the bound of the lines for a picture, for an entry of the list; a test fails each time.

- [ ] **3. Commit** `Feat: give a picture that fills its page its figure hint`

- [ ] **4 (main session). The corpus run, `cmp`, `bin/corpus figures`.** Expected: hints for the title photographs of `bl-afp-2027-2030` (pp. 149, 331 and 397 through the list), `gr-26.0720.01-bvb-gb` p4, `ch-efk-whistleblowing` pp. 1 and 5, `rpi4-brief` p6, the plan of `26.0555.01` p22; hints for cover art and for scanned pages the library does not read through a text layer (accepted: spec, "Non-goals"); none for `newsletter-nhcf` p1 (15 lines) and for the four backgrounds (16, 18, 19 and 43 lines by the builder check). A throwaway script lists every page on which a picture or an entry covers the page with 8 to 20 lines; each is looked at, and the margin between 15 and 16 is reported in the session note.

---

### Task 9Fb.epsilon: A picture and a graphic that touch are one figure (decision 3)

**Files:**
- Modify: `src/Structure/StructureDraft.php`, `src/Structure/FigureFilter.php`, `src/Structure/VectorFigureStage.php`
- Test: `tests/Unit/Structure/FigureFilterTest.php`, `tests/Unit/Structure/VectorFigureStageTest.php`, `tests/Unit/Structure/FigureHintInserterTest.php`, `tests/Unit/Structure/StructureDraftTest.php`

**Interfaces:**
- Produces: `StructureDraft::$pageTurns` (`array<int, PageTurn>` by page index, from `PdfLayout::$pageTurns`, filled by `fromLayout()`) and `StructureDraft::$graphicsInFigures` (`list<VectorRegion>`, the graphics that are one figure with a picture; empty before `VectorFigureStage`) with `withGraphicsInFigures(array $graphics): self`; both `@internal`, constructor parameters after `$lineCountsByPage` in this order.
- Produces: `FigureFilter::graphicsInFigures(StructureDraft $draft, array $graphics): list<VectorRegion>`: those of the given graphics that a picture of their page touches, the same objects in the order given.
- Produces: `VectorFigureStage::__construct(Conventions $conventions = new Conventions(), FigureFilter $figureFilter = new FigureFilter())`.
- Changes: `FigureFilter::figureCountsByPage()` counts every group of pictures and graphics of `$draft->graphicsInFigures` that touch, directly or through a chain, as one figure.

The rule of this task. A graphic is a region that `VectorFigureStage` would give a graphic hint: taken as a graphic, not raster-only, not part of a region that has its hint. A picture touches it when the box of the picture, turned with `PageTurn::turnBox()` when its page has a turn, and the box of the region overlap or lie at most 6 pt apart. Every picture of `PagePictures` counts for that, whatever its size, except the background of its page (it covers its sheet and more than 12 lines stand on the page); a repeated image is no picture. In a scan document and on an emptied page there are no pictures. Such a graphic gets no graphic hint and is not handed on in `$graphicsWithoutText`; its labels leave the flow and are listed as removed text as today. A figure of a graphic and its pictures counts once, without the conditions of the inch and of the cover; a picture that touches no graphic is judged as before.

- [ ] **1. Write the failing tests.** The graphic is a region of page index 0 with top 309.0, left 100.0, bottom 600.0, right 400.0, 6 paths and the page height 1188.0; the photograph as in `9Fb.gamma`. In `FigureFilterTest`:
  - `testAPictureAndAGraphicSixPointsApartAreOneFigure`: `graphicsInFigures()` gives the graphic, and with it in the draft `[1 => 1]`; the graphic at top 309.1: none, and `[1 => 1]` for the photograph alone. `testAPictureThatOverlapsAGraphicByAnyShareIsOneFigureWithIt`: the graphic at top 290.0.
  - `testAPictureUnderAnInchMakesAGraphicAFigure`: an image of 50 by 50 pixels on the graphic: the graphic is given, `[1 => 1]`; without the graphic `[]`.
  - `testARepeatedImageAndTheBackgroundOfThePageMakeNoGraphicAFigure`: the image on three pages: none, `[]`; a picture that covers its sheet with 13 lines: none, `[]`; with 12 lines: the graphic, `[1 => 1]`.
  - `testAPictureThatTouchesTwoGraphicsIsOneFigureWithBoth`: `[1 => 1]`; `testTwoPicturesOnOneGraphicAreOneFigure`: `[1 => 1]`; `testAPictureApartFromTheFigureCountsBesideIt`: `[1 => 2]`; a graphic in the draft that no picture touches adds nothing to the count.
  - `testAnEntryOfTheListWithoutAPlaceCountsBesideTheFigure`: `[1 => 2]`.
  - `testInAScanAndOnAnEmptiedPageNoGraphicIsPartOfAFigure`: none each.
  - `testOnAPageSetSidewaysThePictureIsTurnedBeforeItIsCompared`: a `PageTurn` of the page (values after `PageTurnTest`); the picture touches the graphic only in the turned positions: the graphic is given; without the turn in the draft: none.
  - `testAGraphicOfAnotherPageIsNotTouched`.
  - `testTheMapOfARecordedPageIsOneFigure`: `25.2044.01` with the drawing of page 6, its regions that are not raster-only given as graphics: all of them are given, and page 6 counts 1 (today a graphic hint and a figure hint of 2).

  In `VectorFigureStageTest`:
  - `testAGraphicWithAPictureOnItGetsNoGraphicHint`: a region with three labels and the photograph on it: the labels leave the flow and are listed as removed text of a graphic, no graphic hint stands in the flow, `$graphicsInFigures` holds the region; with the photograph 9.1 away the hint stands as today.
  - `testAGraphicWithoutTextAndWithAPictureIsNotHandedOnForAHint`: `$graphicsWithoutText` is empty, `$graphicsInFigures` holds it.
  - `testAPictureOnARasterOnlyRegionChangesNothing`; `testAPartOfAGraphicIsNotAskedAbout` (a region 80 % inside an accepted one: it is in neither list, as today).

  In `FigureHintInserterTest`: `testAFigureOfAGraphicAndAPictureIsCountedInTheFigureHint`: the standard order of both stages on a draft with a graphic and a photograph on it and a second photograph apart gives one figure hint of the page with count 2 and no graphic hint.

- [ ] **2. Run them; they fail. Implement.** `VectorFigureStage` first decides its graphics as today, then asks `graphicsInFigures()` once with those that would get a hint, then writes the hints of the others. The docblocks of `VectorFigureStage`, `FigureHintInserter` and `FigureFilter` say which hint a graphic with a picture gets and why.

- [ ] **3. `composer check` green.** Taken out once each: the turn of the picture, the exception of the background, the joining of two graphics through a picture, the skipped graphic hint for a region with text and for one without; a test fails each time.

- [ ] **4. Commit** `Feat: count a picture and a graphic that touch as one figure`

- [ ] **5 (main session). The corpus run, `cmp`, `bin/corpus figures`.** Expected: about 35 graphic hints go and the figure hints of their pages count them (the maps of `25.2044.01`, `26.0555.01` p6, `25.0711.01` pp. 17 and 19, `ch-hochdorf-hy23` pp. 1 and 6, `bl-afp-2027-2030` p1, the organigram of `26.0645.01` p19, slides of `slides-cs231n`, `bs-budget-2027` p212); no page keeps a graphic hint and a figure hint for one figure. A page that loses a hint of both kinds is a fault.

---

### Task 9Fb.zeta: Proof and records

**Files:**
- Create: `docs/session-notes/2026-12-27-part-9fb-figures-from-the-drawing.md` (with the date of the day it is written)
- Modify: `README.md`, `CLAUDE.md`, `docs/open-points.md`, `docs/quality-improvement-roadmap.md`

- [ ] **1 (main session). The whole step at once:** `php bin/corpus run develop HEAD` on the four stores; the snapshot files compared with `cmp`; the two states rendered with `tools/render-corpus.php` and compared with `diff -rq`. The list of every page whose hints changed, with the hints before and after.

- [ ] **2. Review subagents (Fable, `high`) read every changed page beside its rendered page** and say for each whether the new hints are right; they get the page, the hints before and after, and the three decisions, not the expected result. The main session looks at a sample in a browser, among them every page that lost its figure hint and every page with 8 to 20 lines under a picture that covers it.

- [ ] **3 (main session). The figures to hold:** `bin/corpus figures` on the four stores (the totals of the last task are the ones to hold; they must be better than the starting figures of `9Fb.alpha` in presence and in count, and every page that is worse is named with its reason); `tables`, `cells`, `columns`, `pages`, `frames`, `losses` unchanged.

- [ ] **4. The records.** The session note: what was built, the figures per task, the pages that stay wrong and why, the margin of the 12 lines, what was dropped. `README.md`: the upgrade note of `9Fa` extended (what "Abbildung" and "Grafik" stand for now, images that touch count once, a picture that fills its page), `bin/corpus figures` among the commands. `CLAUDE.md`: "State" replaced, the figures of `bin/corpus figures` among the figures to hold, the file under 20,000 characters. `docs/open-points.md`: the closed points of `9Fb` removed (the commit names what closed them), the points that stay reworded (pictures under an inch, signatures and logos of an inch, cover art, images drawn through a blending group, pages without a drawing, the point of `9E` on strips in its region half, the note of `8b-2` on `26.0555.01` p22 closed). The roadmap: `9Fb` done. Commit `Docs: record step 9Fb`.

- [ ] **5. Review of the branch (Fable, `high`), then `git flow feature finish figures-from-the-drawing` and the push of `develop`,** each call standing alone. The release with the comparison on the host is a step of its own.
