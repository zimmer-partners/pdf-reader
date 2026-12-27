# pdf-reader: step 9Fb, the figures come from the drawing of the page

Date: 2026-12-27. Status: approved by the owner on 2026-12-27; plan `docs/superpowers/plans/2026-12-27-part-9fb-figures-from-the-drawing.md`. The owner decided the three questions of the measure on 2026-12-27 and revised the third on the same day ("Decided by the owner"). A builder check on 2026-12-27 asked four questions; all four are answered in the text and listed under "Calls of the session". Measure: `docs/session-notes/2026-12-27-part-9fb-measure.md`, with the reference by eye in `docs/session-notes/2026-12-27-part-9fb-figure-reference/`. Ground: `docs/superpowers/specs/2026-12-27-part-9fa-place-of-images-design.md` (`9Fa`, the place of the images). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. The points: `9Fb` of part 9 in `docs/open-points.md`.

## Intent

Where a page shows a picture that the text does not hold, the text gets a hint: "Abbildung im PDF, Seite 6" for pixel images (a figure hint), "Grafik im PDF, Seite 6" for drawings made of lines and areas (a graphic hint). A reader of the text learns from it that the page is worth a look.

The figure hints come from a rule on the list of images that `pdfimages -list` writes (`FigureFilter`): every image of an inch or more, at most four times as long as wide, that does not cover its page and is not repeated, is a figure. The list knows the size of an image and not its place. Against 344 pages judged by eye the rule is wrong on 60:

- A photograph that the PDF holds cut into pieces counts once per piece (`newsletter-nhcf` p4: "6 Abbildungen" for one photograph; 17 pages).
- A picture that fills its page has no hint, because the rule takes it for a scanned page (the title photographs of `bl-afp-2027-2030`; 16 pages).
- A picture with drawn shapes on or around it has two hints, one of each kind (`25.2044.01` p6: "Grafik" and "2 Abbildungen" for one map; 26 pages carry both).
- The soft shadows of drawn shapes count as figures (7 slides of `slides-cs231n`).
- A figure cut out of a scan has none, because the list gives the size of the whole scan (`de-skript-ulm` pp. 42 to 44).

Since `9Fa` the stages know where the drawing of a page places each image and how much of it can be seen. `9Fb` judges the figures by that.

## Decided by the owner (2026-12-27)

1. **Images that touch or overlap are one figure.** A collage of four photographs that touch then reads "Abbildung", not "4 Abbildungen": nothing in the PDF tells it from one photograph in four pieces.
2. **A picture that fills its page gets a hint, unless more than 12 lines of text stand on it.** Then it is the background of the page.
3. **A pixel image and a drawn graphic that touch or overlap are one figure.** "Grafik" is only what is drawn throughout; "Abbildung" is everything a pixel image is part of, alone or with drawn shapes. However little they overlap, they belong together, as images do by decision 1. (First decided as "the graphic hint only"; revised after the owner asked for words that are never wrong: a photograph with a small sketch on it would have read "Grafik".)

## Goals

- A page gets one figure per picture: the pixel images that the drawing places touching or overlapping count once, measured by what can be seen of them together.
- A picture that fills its page has a hint, unless the text of the page stands on it or the page is a scan that is read through its text layer.
- A picture and a drawn graphic that touch have one hint, a figure hint that counts them once; a graphic hint stands only for a graphic without any pixel image.
- The bound of four to one (`FigureFilter::MAX_ASPECT_RATIO`) no longer judges an image whose place is known (goal of the owner, 2026-12-27).
- A page without a drawing, and an image the drawing does not place, are judged from the list as today, so no figure of such a page is lost.
- A measure that stays: `bin/corpus figures` compares the hints of a run with reference pages checked by eye. Target, to be confirmed by the build: at least 325 of the 344 pages have a hint exactly where there is a picture (today 312), at most 6 pictures are without any hint (today 22).
- Additive: no new block kind, schema 2 unchanged, no new public member.

## Non-goals

- **Counting the pictures of a collage, or the pictures inside one image.** Decision 1. The reference keeps what a reader sees, so a later step can be measured.
- **Telling a signature, a logo or cover art from a figure.** Nothing in the drawing does; it would need a look into the image itself. Five pages keep a hint for a signature or logo of an inch or more, and four covers and empty pages get one by decision 2 (measure, "Still wrong").
- **Pictures under an inch.** The bound holds (175 of 181 signatures are under 0.8 inches, 282 of 292 pictures over an inch); ten pictures stay under it, seven of them on one page.
- **The oversized sheet** (`26.5331.01` p1, a letter enlarged four times). The inch and the 6 pt are no measures there; a measure of the page would be (part 11). One page of 247 documents.
- **Where the hint stands.** It stays after the last block of its page (decided by the owner on 2026-12-27).
- **Images drawn through a blending group** (`bl-afp-2027-2030` pp. 149, 331, 397). The drawing reader does not place them; they are judged from the list, which is enough for these three.
- **A release.** `9Fb` is released together with `9Fa` after it, with the comparison on the host.

## Anti-goals

- No text may change: the comparison of the corpora shows differences in hint lines only.
- A page that has a figure hint today for a real picture must keep one, except where decision 2 takes it (a picture that fills the page under more than 12 lines). A graphic that loses its graphic hint must be counted in the figure hint of its page.
- The rule must not depend on how an image is stored (refused by the owner on 2026-12-26).
- A page whose drawing was not read must not fail or read differently from today.
- No page is drawn a second time.

## Measured

Everything is in the session note of the measure. What the design rests on:

- 247 documents; 344 pages judged by eye (every page with a pixel image of half an inch or more that is not repeated and whose page is no scan read through its text layer); 204 of them show a picture.
- Today: 284 pages count right, 312 have a hint exactly where there is a picture, 22 pictures have no figure hint, 10 hints stand for no picture, 31 pages count too many.
- The rule of this spec, tried outside the library on the recorded poppler output: 325 pages with the right presence against the reference as it is, which does not yet count a drawn graphic with pixel parts as a figure (five such pages; 330 once the second reading counts them), 3 pictures without a hint, 20 pages that count too many. It changes the figure hint of about 64 pages of 19 documents: 27 gain one, 2 lose it (decision 2), 35 change their count; about 35 graphic hints become part of a figure hint, 33 of them touched by a picture of an inch or more. The trial took a region for accepted when its page has a graphic hint, and counted the text fragments of pdftohtml, not lines; the build measures with the library.
- 386 pages have images that together cover the page: 122 are scans read through their text layer, 235 one background repeated on every page; of the other 29, 17 are pictures (0 to 247 characters of text on them, one collage 700), 4 backgrounds under running text (604 to 3,524 characters, 26 to 54 fragments), 3 cover art, 5 scanned pages without a readable text layer.
- 538 images stand inside a group that the page places as a whole and are not placed by the reader of `9Fa`; 535 are soft shadows of `slides-cs231n`. Five pages with large photographs have no drawing at all (limits of 16 MB and 5 s per page).
- Stencils and inline images change nothing (measure, point 7).
- The lines of the layout on the pages that a picture covers, counted roughly by the builder check: the four backgrounds 16, 18, 19 and 43; the title photographs and plans 0 to 7; `slides-cs231n` p39 10, so it keeps its hint; `newsletter-nhcf` p1 15, so it loses it. The bound of 12 lies between, but one line separates the cover of `newsletter-nhcf` (15) from the background of `rsm-ifrs-sme-ar` p2 (16): the bound cannot be moved to save that cover.

## Approaches

1. **The figures are the pictures of the drawing, with the list beside them (chosen).** `FigureFilter` joins the placed images of a page into pictures, judges each by its visible box and its page, and counts a picture and a graphic that touch once; an image the drawing does not place is judged from the list as today. It builds on `9Fa`, keeps every page without a drawing as it is, and each of the three decisions is one condition with its own task.
2. **The figures are the raster regions of the drawing reader.** `SvgDrawingReader` already joins images at 6 pt into regions, and 214 of 279 pictures are exactly such a region. But a region is dropped when its scale differs from the text, has no notion of an image repeated on many pages, and its rules were tuned for the labels of graphics (`9Cb`, `9E`); bending them for the figures would risk those readings. Dropped.
3. **Only join the pieces, leave the rest.** It cures 17 pages and leaves the pictures that fill a page, the double hints and the shadows. Dropped: the owner decided all three questions.

## Design

### The picture (new, `@internal`, name and place left to the builder)

The placed images of one page, without those that are repeated, joined into groups: two images belong together when their visible boxes overlap or lie at most 6 pt apart (`SvgDrawingReader::JOIN_DISTANCE_POINTS`, the distance at which the drawing reader joins shapes and at which `9Fa` says "touches"), and so on through a chain of them. A picture is measured by the box around the visible boxes of its images.

A placed image is repeated when the list holds, for its page, entries of its size in pixels and the object of each of them stands on more than two pages (`MAX_PAGES_PER_OBJECT`, as today). Repeated images leave before the joining, so a photograph that touches the footer band of every slide is not joined to it.

### The rule (`FigureFilter`)

A picture is a figure when

1. its box is at least an inch wide and high (`MIN_PRINTED_INCHES`, as today, but measured on what can be seen, so a figure cut out of a scan counts by its cut);
2. the document is no scan (the rule of today on the list, unchanged) and its page was not emptied as a scan page (`StructureDraft::$emptiedPageIndexes`; today the images of such a page have left the list, the placed images have not). In a scan and on an emptied page there are no pictures at all, so nothing below applies there;
3. it does not cover its page, or at most 12 lines of text stand on the page. "Covers" is today's notion on the box of the picture: at least 90 % of the sheet in both directions, either way round. The sheet is the one of the drawing that places the images, so `PlacedImage` carries the width and height of its sheet (as `VectorRegion` carries the page height): the size of the layout page may be turned or at another scale. The lines are the lines of the layout on that page, as the draft receives them; the bound is `GraphicRegionFilter::MAX_LINES_PER_SHAPE`, the one that tells running text from the labels of a drawn shape;

The figures of a page are its pictures that pass, plus the images of the list that the drawing does not place: entries whose size in pixels no placed image of the page has, or all entries of a page without placed images. These are judged as today (an inch by the resolution of the list, at most two pages per object, at most four to one, one count per object), with one change that follows decision 2: an entry that covers its page is a figure when at most 12 lines stand on the page, where today it never is.

The condition "stands alone" of `9Fa` goes: an image with a known place is always part of a picture.

### A picture and a drawn graphic that touch (`FigureFilter`, `VectorFigureStage`, `FigureHintInserter`)

A graphic is a region that `VectorFigureStage` takes as one and that is not raster-only (`StructureDraft::$acceptedGraphics`); today it gets a graphic hint, from that stage where it holds text, from `FigureHintInserter` where it holds none. A picture touches a graphic when their boxes overlap or lie at most 6 pt apart; the picture may be of any size, also under an inch (the pattern fill of a pie chart, a shadow).

- Pictures and graphics that touch, directly or through a chain of them, are one figure. It counts once in the figure hint of its page, whatever the size of the pictures, and without conditions 1 and 3: the region is a graphic of an inch already.
- Such a graphic gets no graphic hint. Its labels leave the text as today and stay listed as text of a graphic; only the hint in their place is gone, and the figure hint of the page counts one more.
- A graphic that no picture touches keeps its graphic hint, and a picture that touches no graphic is judged by the conditions above. A raster-only region is no graphic in this sense; its picture is judged by itself, as today.
- Two kinds of images never make a graphic a figure: a repeated image (it left before the joining) and a picture that is the background of its page (it covers the page under more than 12 lines). Else one background would turn every chart of its page into one figure.

Both stages must give the same answer, so they ask one helper. The regions of the draft stand in the positions of the page (`PdfLayout::withVectorRegions()` turns them with a page set sideways and drops those of a drawing at another scale than the text), the placed images in those of the sheet. So the draft carries the turns of the pages (`PdfLayout::$pageTurns`), and the box of a picture is turned like the regions of its page before the two are compared. On a page whose regions were dropped for their scale there is no graphic to touch.

`figureCountsByPage()` needs the accepted graphics, the emptied pages, the turns of the pages and the number of lines per page in addition to what it gets today. At the time of the hints the lines have become blocks, so the draft must carry their number per page from `StructureDraft::fromLayout()` on; how is left to the builder.

### Images inside a placed group (`SvgDrawingReader`)

The drawing may place an image not directly but inside a group of its definitions that the page places as a whole (a picture with a soft edge, a shadow). `readDrawing()` gives these images too: for every `<use>` of an image that stands inside such a group, a `PlacedImage` whose box is the image mapped through its own matrix and then through the matrix that places the group, cut to the clip of the group, to the clips of the open groups and to the page. An image inside a `<mask>` stays out, as today. The regions of the page do not change: the group still counts with its clip box.

Not placed, as before: an image under a transform that is no matrix, and an image the page draws through a filter (a blending group).

### The measure (`bin/corpus figures`)

A file `figures.tsv` beside each manifest, as `losses.tsv`: per page the number of figures the hint must count, the number of pictures a reader sees, a case and a note. The number to count follows the decisions and is set by eye, never from the geometry the rule uses: pictures that a reader sees touching count once; a picture and the drawn shapes on or around it that form one figure with it count once (a map with a drawn legend, a photograph with boxes drawn on it, a drawn diagram with a pixel panel or shadows); a drawing without any pixel part counts 0.

`bin/corpus figures [A] [--figures FILE]` reads the hint lines of a snapshot (`[FIGURE-HINT p6 n2]`, `[GRAPHIC-HINT p6 n1]`) and reports, per case and in all: pages with the right presence (a figure hint exactly where the reference has a figure), pages with the right count, pages with a figure and no figure hint (named apart when a graphic hint stands there instead), and pages with a figure hint and no figure; and it lists the pages that are wrong. The targets under "Goals" come from the trial against the reference before its second reading; the starting figures of `9Fb.alpha` replace them, and every later task must be better than the task before or explain the page.

The files are made from the reference of the measure. Before that a second reader goes through the rows marked unsure, every page whose hints of today disagree with the first reader, every page that carries a graphic hint today and a pixel image, and the pages the measure names, beside the rendered page with the boxes of the reference drawn in. The scripts of the measure are not kept; nothing depends on them.

### Versions and records

`Profile::STANDARD_VERSION` 41 to 42 and `CacheKey::FORMAT_VERSION` 48 to 49, once, in the first task that changes a reading. `README.md`: the upgrade note of `9Fa` is extended (not released yet). Session note of the step; the state in `CLAUDE.md` is replaced, with the figures of `bin/corpus figures` among the figures to hold; the roadmap and `docs/open-points.md` are updated.

### Tasks

| Task | What | Commit |
| --- | --- | --- |
| `9Fb.alpha` | The reference is read a second time and becomes `figures.tsv` of the four stores; `bin/corpus figures` with its starting figures. No reading changes | `Feat:` |
| `9Fb.beta` | `SvgDrawingReader`: `drawnShapes()` returns one value instead of five (open point of `9Fa`), then the images inside placed groups are placed | `Refactor:`, `Feat:` |
| `9Fb.gamma` | The picture; `FigureFilter` counts pictures, with the list for what the drawing does not place (decision 1); a picture that covers its page is still none. The versions | `Feat:` |
| `9Fb.delta` | A picture that covers its page (decision 2), also for an entry of the list | `Feat:` |
| `9Fb.epsilon` | A picture and a graphic that touch are one figure, and that graphic has no graphic hint (decision 3) | `Feat:` |
| `9Fb.zeta` | Proof on the four corpora, the look at the pages, the records | `Docs:` |

Each of `9Fb.beta` to `9Fb.epsilon` ends with a corpus run and `bin/corpus figures`, so the comparison shows which change moved which page.

## Open points gone through (`docs/open-points.md`, 2026-12-27)

- `9Fb`, the goal of the owner (four to one): taken in, the rule.
- `9Fb`, the measure and the three decisions: this spec.
- `9Fb`, wrong today (pictures that fill a page, pieces, shadows, figures cut out of a scan, the map in strips): taken in; the map of `25.2044.01` p20, which has a graphic hint today, becomes a figure by decision 3.
- `9Fb`, one picture with two hints: taken in, `9Fb.epsilon`. The panel behind the organigram of `26.0645.01` p19 named there becomes one figure with it.
- `9Fb`, pages without a drawing: taken in as the rule on the list that stays; `newsletter-nhcf` p6 keeps counting 11 for 7 and stays in the list.
- `9Fb`, the reference was read once: taken in, `9Fb.alpha`.
- `9Fb`, stays wrong with any rule on the drawing (cover art, signatures and logos of an inch, pictures under an inch): put off, see "Non-goals"; the point stays.
- `9Fb`, the oversized sheet: put off, see "Non-goals"; the point stays, with part 11 as its target.
- `9Fb`, images the drawing does not name with their size: the groups are taken in (`9Fb.beta`); the blending groups stay in the list.
- `9Fb`, two entries of the list with one size share a place, and a hard mask: closed for images with a known place, which count per picture; it stays for the images judged from the list.
- With the release after `9Fb`, whether `PlacedImage` becomes public: not here.
- `9Fa`, code: the five values of `drawnShapes()` and the missing test on an image inside a clipped group are taken in with `9Fb.beta` (the test now pins that it is placed). The four copying places of `PdfLayout` are not touched and stay.
- `9E`, "an image the PDF holds in strips under an inch ... stays a background": that is the region reader, which asks the inch of one single image and so leaves the labels of such an image in the text. `9Fb` joins the images for the figures only and changes no region and no text; the point stays.
- `9E`, an image of an inch with nothing but small filled shapes is read as an image; `9Cb`, an image under a slanted matrix counts with its upright box: same classes, not touched; the pictures take the same boxes.
- Not assigned, "a hint per page is enough" and the wish to take the images into the results: untouched. The picture with its visible box is what that wish would start from.
- Corpus tool, `diff` does not see a count that changes: stays; `bin/corpus figures` shows the counts of the reference pages only.
- From the note of `8b-2`: `26.0555.01` p22, a scanned map that "keeps its figure hint". The readings of today have none there (the image covers the page); with decision 2 it gets one. The point is closed with `9Fb.delta`.

## Proof

- `composer check` is green before every commit.
- Every condition has a test that fails without it: two images 6 pt apart are one picture and two further apart are two; a chain joins; a repeated image leaves before the joining; the inch is measured on the visible box; a picture that covers its page counts with 12 lines on the page and not with 13; a picture on an emptied page does not count; a picture that overlaps a graphic or lies 6 pt from it is one figure with it and that graphic has no graphic hint, at a larger distance both keep their own; a picture under an inch makes a graphic a figure, a repeated image and the background of the page do not; a picture that touches two graphics makes one figure of the three; a picture on a raster-only region is judged by itself; in a scan document and on an emptied page every graphic keeps its graphic hint; an entry of the list without a placed image of its size is judged as today, and one that covers its page follows the lines; without placed images every count is as today except for that.
- A picture on a page set sideways is compared with the turned region (made-up boxes; the sideways pages of the corpora are private).
- Real pages as fixtures, image data and glyphs taken out of the drawings, sources in `tests/fixtures/SOURCES.md`: a photograph in pieces (`newsletter-nhcf` p4), a map with drawn shapes (`25.2044.01` p6), a title photograph (`bl-afp-2027-2030` p11), a background under text (`de-karlsruhe-ns` p1), shadows in placed groups (`slides-cs231n` p3), a figure cut out of a scan (`de-skript-ulm` p42).
- `bin/corpus run develop HEAD` on the four stores after every task from `9Fb.beta` on, and the snapshot files compared with `cmp`. Expected: nothing after `9Fb.alpha`; after `9Fb.beta` at most pages of `slides-cs231n` whose wide image now has a neighbour; then hint lines only.
- Every page whose hints change is read beside its page by a review subagent, and the session looks at a sample in a browser, among them every page that loses its figure hint.
- `bin/corpus figures` after every task; the figures of the last task are the ones to hold. A reference row is changed only after a look at the page, never to fit the measure.
- The other figures to hold (`CLAUDE.md`, "State") are unchanged; `bin/corpus losses` is unchanged (a hint is no word).
- The host with poppler 20.11 is compared before the release. To check there: that the same pages change.

## Left to the builder

- Name and place of the picture and of what joins the images; whether `FigureFilter` stays one class (it must stay readable and under the size the guidelines ask).
- How the number of lines per page reaches `FigureFilter`.
- The columns of `figures.tsv` and the cases, after the pattern of `losses.tsv`.
- Whether a placed image with entries of its size of which only some are repeated counts as repeated; no page of the corpora is known.

## Calls of the session, not decided by the owner

- "Touch" is 6 pt, as in `9Fa` and as the drawing reader joins shapes.
- The 12 lines are the lines of the whole page, not only those inside the box of the picture: a picture that covers its page lies under nearly all of them, and no position has to be turned on a page set sideways.
- An entry of the list that covers its page follows decision 2 as well, so the three title photographs the drawing reader cannot place get their hint.
- A picture of any size makes a graphic it touches a figure; measured, the size hardly matters (36 graphics are touched by an image, 35 of them by a picture of 0.4 inches or more).
- A repeated image and the background of a page make no graphic a figure.
- A figure of a picture and a graphic is counted in the figure hint at the end of its page, not where the graphic hint stood among the labels: one figure hint per page, as the owner decided for the place of the hint.
- In a scan document and on a page read as a scan nothing changes for the graphics.
- The images inside placed groups are taken in; the blending groups are not.
- The oversized sheet, signatures and logos of an inch and pictures under an inch stay open.
- Six tasks, each change of the rule with a commit and a comparison of its own.
- After the builder check: the reference values of `figures.tsv` are set by eye with the criterion named there; the draft carries the page turns and `PlacedImage` the size of its sheet; the point of `9E` on strips stays; the second reading chooses its pages without the scripts of the measure.

## Changed during the build

Rulings and figures: `docs/session-notes/2026-12-28-part-9fb-figures-from-the-drawing.md`.

- "Covers", section on the rule, condition 3: a picture is not compared either way round, because picture and sheet come from the same drawing. Only an entry of the image list is, as before.
- "Through a chain of them", section on graphics: a graphic must touch a picture itself. One that touches a figure only through another graphic keeps its graphic hint.
- The graphic hint of a graphic in a figure stays in the flow as a marked placeholder until `FigureHintInserter` takes it out, so that no stage between joins the text around it.
- When the image list could not be read, no placed images are handed on and the document has no figure hints. An empty list that was read is something else: then a placed image without an entry is a picture.
- Past the limit of 5000, the images inside groups (or those placed directly, together with the paths) are given up, not the drawing of the page.
- An entry of the image list with a resolution under one pixel per inch is read with resolution 0 instead of being skipped.
