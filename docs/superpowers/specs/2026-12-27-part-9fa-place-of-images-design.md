# pdf-reader: step 9Fa, the place of the images

Date: 2026-12-27. Status: approved by the owner on 2026-12-27, built on the same day ("Changed during the build" at the end). Plan: `docs/superpowers/plans/2026-12-27-part-9fa-place-of-images.md`; a builder check on 2026-12-27 found nothing that changes the plan and three things to say, all taken in ("The way to the stages"). The owner decided on 2026-12-27, after the measure at the start of `9F`, that `9F` is built whole and before part 21, in two sub-steps: `9Fa` (this spec) and `9Fb` (every figure is judged by what the page drawing shows; a spec and a measure of its own). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Where `9F` comes from: `docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md`, "Step `9F` is not built here". The points: `9F` of part 9 in `docs/open-points.md`.

## Intent

A figure of a PDF gets a hint in the text ("1 Abbildung" on its page), so a reader knows that the page shows something the text does not hold. The library finds figures in the list of images that `pdfimages -list` writes: page, size in pixels, resolution. An image counts as a figure when it is printed at least an inch wide and high and at most four times as long as it is wide (`FigureFilter`). The bound of four to one keeps strips out: a banner, the shadow under a title panel, one piece of a photograph that the PDF holds cut into pieces.

Two diagrams of the corpora are wider than that and get no hint, and nothing reports them: the flow diagram "Abbildung 1" of `24.1391.01` p9 (6.3 by 1.3 inches) and a table set as a picture on `25.1220.01` p4 (6.6 by 1.3 inches). No bound on the ratio tells them from the strips (measured on 2026-12-26). The owner decided on that day that an image is judged by its place on the page, and refused to judge it by how it is stored.

The list of images does not say where an image stands. The drawing of the page does: `pdftocairo -svg` writes every image with its size in pixels and the place it is put at, and the library reads these drawings already, for the drawn rules of tables and the regions of graphics.

`9Fa` makes the place of each image known to the stages and uses it for one rule: a wide image that stands alone is a figure. `9Fb` then builds the larger rule on the same ground.

## Goals

- The stages know where the images of a page are placed: for every image that the drawing of a page places, its size in pixels and the box of its visible part.
- A wide image (more than four times as long as wide) that meets every other condition of a figure is a figure when its place is known and no other image of the page touches it. The diagrams of `24.1391.01` p9 and `25.1220.01` p4 get their hint.
- Without a drawing of the page, or when the image is not found in it, everything is as today.
- No reading of the four corpora changes but the three pages named under "Measured", point 3.
- Additive: no new block kind, schema 2 unchanged, the public API grows by optional members only.

## Non-goals

- **Everything `9Fb` is for.** Images that touch counted as one figure (a photograph in pieces: `newsletter-nhcf` p4, "6 Abbildungen" for one photograph); a figure the PDF holds in strips under an inch (`25.2044.01` p20, no hint); a figure cut out of a scanned page, which the list gives with the size of the whole scan (`de-skript-ulm` pp. 42 to 44, no hint); the inch on an oversized sheet (`26.5331.01` p1); images inside a group that the page places as a whole (21 images of three documents). Each is measured, see "Measured", and none is built here.
- **Images that are at most four times as long as wide.** Their rule does not change, and their place is not asked.
- **Text that stands on an image.** The owner named it on 2026-12-26 as one of two signs of the place. The measure shows that it decides none of the ten wide images: text stands on two of them, and both touch other images as well. A condition without a page that needs it is not built (report, section 7.3); `9Fb` measures it again on all figures.
- **A release.** `9Fa` changes readings, so it raises the versions of the profile and the cache; it is released together with `9Fb`.

## Anti-goals

- A figure that has a hint today must not lose it, and no page may get a hint for a strip, a shadow or a piece of a photograph.
- The rule must not depend on how an image is stored (refused by the owner on 2026-12-26).
- A page whose drawing was not read (time budget, a drawing that cannot be read) must not fail or read differently from today.
- The search for the place must not draw a page a second time: the placed images come out of the pass that finds the regions of graphics.

## Measured (develop at 875c5a4, poppler 26.10; throwaway scripts of the session; the 261 recorded documents of the four stores, 247 of them in the manifests)

### 1. The place of an image can be found

The drawing of a page defines every image once (`<image id="…" width="941" height="189">`, the size in pixels) and places it with `<use xlink:href="#…" transform="matrix(…)">`. A list entry and a placed image of the same page with the same size in pixels are the same image.

- 36,167 list entries that are no soft masks stand on 923 pages; 17 of these pages have no recorded drawing (the limits of the recorder).
- Of the 805 entries of type `image` that are printed at least an inch wide and high and whose page has a drawing, 800 are found: 698 placed plainly, 81 under a matrix that turns them (scans of turned pages; the upright box of the turned image is taken, as `SvgDrawingReader` does for regions since `9Cb`), 21 inside a group of the definitions that the page places as a whole (`bl-afp-2027-2030`, `slides-cs231n`, one private sample). `SvgDrawingReader` does not look into such groups today; `9Fa` leaves it so, and these 21 count as not found.
- 5 are not found at all. Two of them are among the ten wide images: the soft shadows of the title panel of `ch-efk-whistleblowing` p1, which the page draws through a transparency group, so the drawing holds no image of their size.
- 19 entries of an inch or more are of type `stencil` (a mask of one colour, the black layer of a scan); the drawing places them as masks, not as images. They are not found either.
- A soft mask stands inside a `<mask>` of the definitions, on poppler 26.10 and on 20.11 (checked on the host for `24.1391.01` p9), so it is never taken for a placed image.
- Poppler 20.11 writes the same two elements with the same sizes in pixels and the same matrices (checked on the host for `24.1391.01` p9, `25.1220.01` p4 and `26.5331.01` p1; only the ids differ, `image6` for `source-6`).

### 2. The ten wide images

Ten images are at least an inch wide and high, stand on at most two pages and are left out by the ratio alone. "Touches" means: the visible boxes lie within 6 pt of each other.

| Image | What it is | Found | Another image touches it | Text on it |
| --- | --- | --- | --- | --- |
| `24.1391.01` p9 (ratio 4.98) | flow diagram | yes | no | no |
| `25.1220.01` p4 (5.01) | a table set as a picture | yes | no | no |
| `26.5331.01` p1 (4.86) | the second piece of a signature | yes | no (the first piece lies 26.6 pt to its left) | no |
| `25.0711.01` p31 (4.54) | a text box set as a picture | yes | yes: it lies on the large picture of the slide | no |
| `newsletter-nhcf` p4 (4.18), p7 (4.63) | a strip of a photograph in pieces | yes | yes: 5 and 5 images, gaps 0 to 0.2 pt | yes |
| `ch-hochdorf-hy23` p1 (8.23) | a strip of a photograph in pieces | yes | yes: the piece above overlaps it | no |
| one private sample, p2 (4.07) | a layer of a scanned page | yes | yes: three layers overlap it | no (the page has no text) |
| `ch-efk-whistleblowing` p1, twice (4.19, 4.27) | soft shadow of a title panel | no | | |

The images that touch a wide image are all placed plainly; none of them stands in a group that the reader does not look into.

The gaps of the images that touch are 0 to 0.2 pt, the smallest gap of an image that stands alone is 26.6 pt. Every bound between them gives the same answer. The design takes the 6 pt by which `SvgDrawingReader` joins the shapes of one graphic (`JOIN_DISTANCE_POINTS`), so the library has one notion of "belongs together" for drawn things and no new measure.

### 3. What the rule changes

"A wide image is a figure when it is found and no other image touches it" changes three pages of the 261 documents:

| Page | Today | With `9Fa` | Verdict |
| --- | --- | --- | --- |
| `24.1391.01` p9 | no hint | "1 Abbildung" | right |
| `25.1220.01` p4 | no hint | "1 Abbildung" | right |
| `26.5331.01` p1 | "1 Abbildung" (the first piece of the signature, 2.0 by 2.5 inches) | "2 Abbildungen" | wrong before and after: a letter with a signature and no figure |

`26.5331.01` p1 is a sheet of 34 by 48 inches, about four times a letter in each direction, and its text is as much larger. The signature is 12 by 2.5 inches there and would be 2.9 by 0.6 inches on a sheet of ordinary size. The fault is the inch, which is no measure on such a sheet, and it is older than this step; the place of the image does not cure it. It is listed for `9Fb` (`docs/open-points.md`). The owner was told on 2026-12-27 that this count rises from 1 to 2.

`25.0711.01` p31 keeps its count of 1: the text box lies on the picture that is the figure of the slide.

### 4. What `9Fb` will find (not built here)

Judging every figure by the drawing (images that touch are one figure, measured by its visible part) would change 44 pages of 14 documents against the hints of today: 7 gain a hint, 6 lose it, 31 change their count. The rule is not ready: four photographs that fill a double page (`gr-26.0720.01-bvb-gb` p12) cannot be told from one photograph in eight pieces (`newsletter-nhcf` p4), and a picture with a footer strip touching it fills its slide (`slides-cs231n` p11). The point `9F` of `docs/open-points.md` carries these figures.

One trap of the measure, for `9Fb`: the figures of `FigureFilter` alone are more than the hints of a reading, because scan pages are emptied before the stages run (`22.0834.02` pp. 18 to 29 have no hint today, whatever the filter says about their images). A measure compares with the hints in the snapshots (`[FIGURE-HINT p9 n1]`).

## Approaches

1. **The placed images come out of the page drawing and are joined to the list by size in pixels (chosen).** The drawing is read anyway, in one pass per page; the join is exact for 800 of 805 images; the visible box respects the clip paths, which `9Fb` needs. Costs: a new value that travels from the reader to the stages, and a rule that falls back to today's where no drawing exists.
2. **`pdftohtml -xml` without `-i`.** It writes an `<image top left width height>` for every image, in the units of the text. It also writes every image to a file, which the library must not do for documents of hundreds of pages, and it gives the box before clipping, so a figure cut out of a scanned page looks like the whole scan (`de-skript-ulm` pp. 42 to 44). Dropped.
3. **Figures from the drawing alone, without the list.** The drawing does not say that an image is the same object on many pages (the logo of a letterhead), and without a drawing there would be no figures at all. This is the direction of `9Fb`, with the list kept beside it; it is too large for the ground step. Not here.
4. **Judge the wide image by how it is stored.** Refused by the owner on 2026-12-26.

## Design

### The placed image (`PlacedImage`, new, `PdfReader\Layout`, `@internal`)

One image as the drawing of a page places it: the page index (from 0), the width and height of the image in pixels (the size the list gives), and the box of its visible part, in pdftohtml pixels of the sheet like `VectorRegion` (points times `SvgDrawingReader::PIXELS_PER_POINT`). The visible part is the box of the placed image, mapped through its matrix, inside the clip paths of its groups and inside the page: what `SvgDrawingReader::visibleBoxOfPlacedArea()` and `clippedTo()` compute today. An image with no visible part is no placed image.

It answers one question: whether another placed image lies within a given distance (as `DrawingBox::isNear()` does for shapes).

### `SvgDrawingReader`

In the pass that collects the drawn shapes, every `<use>` that places an `<image>` of the definitions also yields a `PlacedImage`. Not a `<use>` that places a clipped group (the reader takes such a group as an image for the regions, but it has no size in pixels and is none of the list), and, as today, not a `<use>` inside the definitions (the soft masks), under a transform that is no matrix, or in a group with a transform.

The reader gives the placed images of a page together with its regions, from one reading of the SVG: a new method beside `read()`, which stays as it is for its callers. How the two results are held together is left to the builder (see "Left to the builder").

### The way to the stages

- `VectorRegionScan` (public): a new optional last member, the placed images of the scanned pages. A page that was not scanned or failed has none.
- `PopplerPdfTextExtractor::extractVectorRegions()` and `RecordedPdfTextExtractor::extractVectorRegions()` fill it. The interface `PdfTextExtractor` does not change, so an extractor of a project that does not fill it reads as today.
- `PdfLayout` (public class, the new member `@internal` in meaning like its neighbours): the placed images, set by a new `withPlacedImages()`. They stay in the positions of the sheet and are not turned and not checked against the scale of the text: `9Fa` compares images only with images of the same drawing. The doc comment says so, because `9Fb` may compare them with text and must turn them then (`PageTurn`).
- `PdfConverter`: the scan of the vector graphics hands its regions and its placed images to the layout. As today the scan is skipped for a layout with too little text and may end early; then there are no placed images.
- `StructureDraft`: a new field, filled from the layout.
- `bin/corpus-structure`, `tools/render-corpus.php` and `tools/table-semantics.php` read the recorded drawings themselves; they pass the placed images as well, so the corpus tool tests the rule.

Three things the builder check of 2026-12-27 asked to be said (calls of the session):

- The worker and the two tools run with the classes of the state they structure. On an older state neither the new method of the reader nor `withPlacedImages()` exists, and the worker would catch the error and drop the regions of the whole document, so the comparison would show differences that are not real. They ask whether the method exists and fall back to `read()`, as `RecordedWordBoxes::isUnderstoodByTheLayoutReader()` does for the word boxes.
- A recorded drawing that cannot be read costs the regions of the whole document in `RecordedPdfTextExtractor` and in the worker, and of the one page in `PopplerPdfTextExtractor`. This stays, and the placed images follow the regions.
- `PdfLayout` gets its new member as one more positional argument of its three copies. Only `StructureDraft` is refactored (`9Fa.alpha`).

### The rule (`FigureFilter`)

`figureCountsByPage()` takes the placed images as a third, optional argument. An image is a figure when

- it is printed at least an inch wide and high, does not cover its page, its object stands on at most two pages, and the document is no scan (all as today), and
- it is at most four times as long as wide (as today), **or it stands alone**.

An image stands alone when the placed images of its page hold at least one of its size in pixels, and no other placed image of the page lies within 6 pt (9 pixels) of any of these. "Other" is every placed image of the page but the one asked, whatever its size and whether the list holds it. Two list entries of the same size share their candidates; each stands alone only when all of them do.

The 6 pt are `SvgDrawingReader::JOIN_DISTANCE_POINTS`, made readable for the filter instead of written a second time.

No upper bound on the ratio of an image that stands alone: the corpora hold none that needs one.

### Versions and records

`Profile::STANDARD_VERSION` 40 to 41, `CacheKey::FORMAT_VERSION` 47 to 48. `README.md`: the upgrade note says that a project's own reader of recorded drawings must pass the placed images, as the rules and word boxes before, and the line of `CLAUDE.md` on the corpus worker gets the same addition. Session note `docs/session-notes/2026-12-27-part-9fa-place-of-images.md`; the state in `CLAUDE.md` is replaced; the roadmap and `docs/open-points.md` are updated.

### Tasks

| Task | What | Commit |
| --- | --- | --- |
| `9Fa.alpha` | `StructureDraft`: one private helper copies the draft, the eleven copying methods name only what they change (the open point of `9E` taken in, see below). No reading changes | `Refactor:` |
| `9Fa.beta` | `PlacedImage`; `SvgDrawingReader` gives the placed images of a page with its regions | `Feat:` |
| `9Fa.gamma` | The way to the stages: `VectorRegionScan`, the two extractors, `PdfLayout`, `PdfConverter`, `StructureDraft`, the corpus worker and the two tools. No reading changes | `Feat:` |
| `9Fa.delta` | The rule in `FigureFilter`, the versions | `Feat:` |
| `9Fa.epsilon` | Proof on the four corpora, the look at the three pages, the records | `Docs:` |

`9Fa.alpha` to `9Fa.gamma` each end with a corpus run that shows no difference.

## Open points gone through (`docs/open-points.md`, 2026-12-27)

- `9F` (the three points of part 9): this step and `9Fb`. `9Fa` closes the first for its two diagrams; the third image named there as a figure, the text box of `25.0711.01` p31, lies on the picture of its slide and stays one figure with it. The point is worded anew for `9Fb` at the end of the step, with what "Non-goals" lists.
- `9E`, code: each `new StructureDraft(...)` passes 19 arguments by position. Taken in as `9Fa.alpha`, because `9Fa.gamma` adds a twentieth; a task and a commit of its own.
- `9E`: "an image the PDF holds in strips under an inch has no single large image … a way: join the images of a group". Same ground as `9Fb` (images that touch); put off to it.
- `9Cb`: an image placed with `<use>` under a slanted matrix counts with its larger upright box. The placed images take the same box; no reading of `9Fa` depends on it (the three images that stand alone are upright). Stays.
- From the note of `8b-2`: `26.0555.01` p22, a scanned map that keeps its figure hint. Not a wide image; untouched.
- bs-docs: its own corpus worker must pass the word boxes when it takes 4.6.0. A like point is added for the placed images.
- Looked for since and not found: points on `FigureHintInserter`, `PdfImage` or `VectorRegionScan`.

## Proof

- `composer check` is green before every commit.
- Every condition has a test that fails without it: a wide image without a placed image of its size is no figure; one that another placed image touches is no figure (a gap of 6 pt touches, a larger one does not); the other image may be of any size and need not be in the list; an image under four to one is a figure whatever touches it; without placed images every count is as today.
- Real pages as fixtures, the image data and the glyphs taken out of the drawings (the reader reads neither), sources recorded in `tests/fixtures/SOURCES.md`: `24.1391.01` p9 and `25.1220.01` p4 (stand alone), `newsletter-nhcf` p7 (touched), `ch-efk-whistleblowing` p1 (not found; its drawing is a fixture already), with their image lists.
- `bin/corpus run develop HEAD` on the four stores after every task. Expected: no difference after `9Fa.alpha` to `9Fa.gamma`; after `9Fa.delta` exactly the three pages of "Measured", point 3, and the snapshot files of every other document byte-equal (`cmp`, since `diff` of the tool does not see everything).
- The three pages are read beside their page, and the two diagrams are looked at in a browser with their hint.
- The figures to hold (`CLAUDE.md`, "State") are unchanged; `bin/corpus losses` is unchanged (a hint is no word).
- The host with poppler 20.11 is compared before the release, after `9Fb`. To check there: that the same three pages change.

## Left to the builder

- How `SvgDrawingReader` returns regions and placed images from one reading (a small result value, or the regions with the images beside them), and the name of the new method.
- Whether `withPlacedImages()` drops the images of pages the layout has emptied; nothing reads them there.
- Where the question "stands alone" lives (`FigureFilter` or a helper of its own), as long as `FigureFilter` stays readable and under the size the guidelines ask.
- The exact form of the helper of `9Fa.alpha`.

## Calls of the session, not decided by the owner

- The text on an image is not asked (no page needs it).
- "Touches" is 6 pt, the distance the reader uses for shapes.
- Images inside a group that the page places as a whole are not looked for in `9Fa`.
- The open point on `StructureDraft` is taken in as a task of its own.
- No release between `9Fa` and `9Fb`.

## Changed during the build

- `StructureDraft` has ten copying methods, not eleven.
- The worker and the two tools do not each ask for the newer methods: `RecordedDrawings` does it once for all three. It asks only the layout for `withPlacedImages()`. No git state has that method without `readDrawing()`, so a second question could not be pinned by a test.
- In the worker the hand-over of the regions and the placed images to the layout now stands inside the catch, because `RecordedDrawings::addTo()` is one step; `PdfConverter` makes it outside any catch. The comment there says so.
- The placed images of emptied pages are kept; nothing reads them.
- The placed images are grouped by page once: asked per wide image over the whole document, the rule took 17 s for a made-up scan of 2,000 pages held in strips.
- "Every bound between them gives the same answer" ("Measured", point 2) rests on one oversized sheet: the 26.6 pt of `26.5331.01` are 6.5 pt on a sheet of ordinary size. The two diagrams have no neighbour at all.
- "Found" is asked only of the image that is judged. A stencil, an image inside a placed group or one under a transform beside a wide image is not seen, so the wide image counts as standing alone. No page of the corpora.
- The sentence of "Open points gone through" that no point on `FigureHintInserter` exists was true; the look at the pages made one (the hint stands at the end of its page).
- The point for the corpus worker of bs-docs is not extended but closed: since its switch to the library that worker hands every newer state to `bin/corpus-structure` of the library.
