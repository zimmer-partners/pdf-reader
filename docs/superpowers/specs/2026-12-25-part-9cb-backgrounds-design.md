# pdf-reader: step 9Cb, a background is no graphic

Date: 2026-12-25. Status: approach agreed with the owner on 2026-12-25 (way 1 of three: nothing is lost, sidebars go to part 18); a builder check found that the rule must count headings and tables made of the lines of a region, and a third place that asks whether a region is a graphic (the ruled grids), both measured since; the document awaits approval. Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Handover: `docs/session-notes/2026-12-25-part-9cb-handover.md`.

## Intent

`VectorFigureStage` takes the text of a region of drawn shapes out of the document and puts a hint in its place. That is right for a diagram. It is wrong where the shapes are only what the text stands on: a photograph with a headline set on it, a dark panel that carries a whole article, the tinted cells of a table. A magazine page loses 591 of its words that way, a synopsis of a law the sentence that says which law is changed.

`9Cb` tells a background from a graphic and reads the text that stands on a background. It also stops counting the borders of a table row as a shape, a second cause that the measure found on the tables with colour boxes. And it lets a ruled table keep its grid when the only drawing inside it is the tint of its cells, so that such a table is read as a table and not as loose paragraphs.

## Goals

- A region that consists of nothing but backgrounds, and whose text stands on them, is no graphic: its text stays in the document and it gets no hint.
- The borders of the cells of a table row, drawn as one filled path, are no shape of a graphic.
- A ruled grid is not refused because of a region that consists of nothing but backgrounds: a table with tinted cells or with time bars is read as a table.
- The places that ask whether a region is a graphic agree: `HeadingDetector` and `VectorFigureStage` through `GraphicRegionFilter`, also when lines of the region have become headings or tables in between, and the ruled grids of the layout reader (`GridGeometry::holdsAGraphic()`).
- No other region of the four corpora changes its verdict, and no other ruled grid.
- Additive: no new block kind, schema 2 unchanged, the public API grows by one optional property at most.

## Non-goals

- **Sidebars as margin notes, kept apart from the text beside them** (decision of 2026-12-22). Put off to part 18 by the owner on 2026-12-25. The measure found sidebars on a tint beside body text in one document of 247 (`newsletter-nhcf` pp. 3, 5 and 8), and their main fault is not the lost text (29 words) but that their lines are woven into the column beside them today, which is the subject of part 18. After `9Cb` the text of these sidebars is in the document and still woven.
- **Text in a box as a section of its own** (idea of the owner, 2026-12-25): part 18, with the sidebars.
- **Data bars** (`bs-budget-2027` p23). The rule that would turn the page right lets the labels of a real chart into the text; see "Measured", point 6.
- **The outline of text drawn with a stroke.** It changes only the form (`ch-sz-stipendium-form`), and forms are observed and no target. Its deadline box stays out.
- **A tint with icons drawn on it** (`newsletter-nhcf` p5, the sidebar of numbers: 6 words stay out). Icons on a tint cannot be told from the boxes drawn over an annotated photograph by what the reader knows.
- **Light tints.** `SvgDrawingReader` still reads no drawing from white and very light fills. Part 21 (header rows) needs them and reads them itself; what it gets from `9Cb` is the notion of a background shape.
- **How the returned text is structured.** Headlines on photographs become headings, and so do the questions of an interview set in bold. These are faults of part 16 that were hidden behind the hint.
- What becomes of the text of a real graphic: part 18.

## Anti-goals

- The labels of a diagram, a chart or an annotated photograph enter the text.
- A figure is read in part: some of its labels in the text, the rest listed as lost.
- A region is refused as a graphic by `HeadingDetector`, its lines become headings, and `VectorFigureStage` then takes it as a graphic without text and gives it a hint.
- A chart inside a ruled frame is read as a table.
- A conversion fails because of this step.

## Measured (develop at 710f8b0, poppler 26.10; throwaway scripts of the session, four stores, 247 documents)

The scripts were a copy of `SvgDrawingReader` that also notes the paint and the outline of every shape, a spy stage in place of `VectorFigureStage`, and a patched copy of `src/` for the simulation, run through `PdfConverter` with `RecordedPdfTextExtractor`. Its baseline equals the snapshot of `develop` byte for byte and gives the figures of the measure of `9Ca` (words taken as text of a graphic: general 1458, library 320, bs-docs 2366, private 0).

### 1. The sketch of the part does not separate

"A region made of few large filled shapes is a background": the regions on the photographs of the newsletter have 6 to 13 shapes, the tinted cells of the synopses 17 to 26, bar charts 10 to 15. Neither the number nor the size of the shapes tells them apart.

### 2. What separates: what the shapes are, and where the text stands

A **background shape** is a placed image, or a filled path whose outline fills its box (a rectangle, also with rounded or clipped corners). Of the 89 regions taken as a graphic with text:

| Region | Shapes that are no background | Text that stands on background shapes |
| --- | --- | --- |
| The 20 target regions (see point 3) | 0 | 100 % |
| Bar chart of nothing but rectangles (`bl-afp-2027-2030` p76) | 0 | 0 % |
| Pyramid of four tinted bars under a triangle (`bl-afp` p69, a figure) | 1 | 87 % |
| Annotated photographs (`slides-cs231n` pp. 17, 21, 29, 35) | 3 to 20 | 76 to 100 % |
| Organisation chart on a blue panel (`26.0645.01` p19) | 14 | 88 % |
| Map with a legend (`25.2044.01` p21) | 3 | 100 % |
| All other diagrams and charts | 1 or more | 0 to 5 % |

Both conditions are needed, and together they leave no region between the two groups.

### 3. Simulation of the rule

"Every shape of the region is a background shape, and at least 70 % of its text stands on them", with a background shape filling 90 % of its box. Exactly 14 pages of the 247 documents change, all of them targets, and each but one loses all its words taken as text of a graphic:

| Page | Words out before | after |
| --- | --- | --- |
| `ch-efk-whistleblowing` p1 (title on panels over a photograph) | 8 | 0 |
| `newsletter-nhcf` p3 (tag and caption on a photograph, head and first note of the sidebar) | 40 | 0 |
| `newsletter-nhcf` p4, p7, p8 (headline, deck and caption on a photograph) | 36, 49, 18 | 0 |
| `newsletter-nhcf` p5 (interview on a dark panel) | 591 | 6 |
| `gr-23.5237.03-synopse` p24 and `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02` p24 (tinted cells) | 20 each | 0 |
| `24.1391.01` p8 and p9 (head band and tinted rows of a table) | 44, 28 | 0 |
| `24.1692.01` p45 (tinted cells) | 56 | 0 |

- With the bounds 95 % (fill) and 90 % (text) the result is the same in every document. These are the bounds of the design.
- With loose bounds (50 % and 50 %) the reference diagrams of `slides-cs231n` pp. 3 and 4 and the pyramid of `bl-afp` p69 enter the text. So the bounds carry weight; between 50 and 90 % the corpora hold no region that would place them more exactly.
- Outlines that fill their box: 6849 of the filled shapes fill it fully, 158 fill 95 to 100 %, 1768 fill 85 to 95 % (near-rectangles of maps and charts). 95 % lies where few shapes are.
- Two more photo credits of the newsletter are read as margin notes (p3), because their photographs are no graphic any more: right by the decision of `9Bc`. The 39 notes and the labels left out of all other documents are unchanged.
- The photographs keep their hint: the images of a page are counted by the figure hint, which does not depend on the region. Only the second hint, that of the region, goes.
- **Found by the builder check:** on `newsletter-nhcf` p8 that second hint stayed, moved to the end of the page. `HeadingDetector` refuses the region and makes headings of its three lines; `VectorFigureStage`, which asks again after the tables, then finds no line in it and takes it as a graphic without text. Simulated anew with the rule counting every item that carries a box (a line, a heading made of lines, a table): the hint of p8 goes, and nothing else changes in the 247 documents.
- Forms: no page of the four forms changes. `observed, no target` stays form 1/5.

### 4. Colour boxes are another cause

In `26.1326.01` the borders of the cells of every table row are one filled path made of thin rectangles (0.48 pt wide). `SvgDrawingReader` reads thin filled rectangles as ruled lines, subpath by subpath, but takes the box of the whole path as a shape as large as the row. Eight such "shapes" and the colour boxes make a region over the whole table.

Simulation ("a filled path whose subpaths are all thinner than a ruled line may be is no shape"): `26.1326.01` pp. 11, 18, 21 and 22 lose their region and get their 282 words back. 9 more regions without text vanish (`26.1326.01` p15, `26.1574.01` 7 pages, `26.5340.02` pp. 2 and 3), all of them refused as the decoration of a table before. On `26.5340.02` two tables that were read as 15 paragraphs become tables (9 by 4 and 6 by 4), because their rules no longer lie inside a graphic. No other document changes.

### 5. Ruled grids: a third place asks

`GridGeometry::holdsAGraphic()` refuses a ruled grid that holds a region (unless the region covers most of the grid). It reads the regions of the page drawing at layout time, before any stage, and knows nothing of `GraphicRegionFilter`. So a ruled table with tinted cells loses its grid, and after the rule of point 3 its text comes back as paragraphs, the head cells of `24.1391.01` p8 even as headings.

Simulation ("a region that consists of nothing but background shapes does not refuse a grid"), on top of points 3 and 4: 9 documents change and no other.

- `24.1391.01` pp. 8 and 9: two tables (5 by 4 and 3 by 4, with their head row) instead of three headings and seven garbled paragraphs.
- `24.1692.01` p45: a table of 10 by 2 instead of eleven paragraphs. `gr-23.5237.03-synopse` p24 and the four synopses of bs-docs: a table of 7 by 2 instead of two headings and six paragraphs.
- `bl-afp-2027-2030`: two tables with time bars (7 by 26 and 3 by 25) take in their head rows and rows that were paragraphs. The bars are filled rectangles without text; the rule of point 3 does not concern them, this one does.
- `bs-budget-2027`: the head cells of one table are joined rightly ("Beitragsperiode" for "Beitrags- periode").

The text is not asked at this place (the layout reader has only fragments, and the tint of a cell need not carry text). What keeps a chart out is that its region is no set of backgrounds, or that it stands in no ruled grid. The data bars of `bs-budget` p23 are drawn with strokes and stay as they are.

### 6. Data bars: measured and left out

`bs-budget-2027` p23 draws the rules of its table as one stroked path of separate straight segments, which counts as a shape as large as the table. Taking such paths for rules turns the page right (24 words) but removes the region of the chart "Anteil aufgehobener Entscheide des BGI" (`26.5190.01` p26), whose 33 words of labels enter the text. One page won, one chart lost: not built.

### 7. Sidebars and boxes in the corpora

Filled rectangles of at least an inch in both directions, light tints included, with text on them: 434 in 17 documents. 314 are tinted columns of the tables of `bl-afp`, 30 the bands of a timetable, 29 the code boxes of `rfc9110`. A panel beside body text that is a sidebar stands only in `newsletter-nhcf` (pp. 3, 5, 8). Boxes over the width of the column, read today: `24.1109.01`, `26.1336.01`, `25.0711.01`, `26.1326.01` p28, `thinkpython` p143.

### 8. Expected figures of `bin/corpus losses`

Estimated from the simulation, not measured with the command: panel text 0/5 to 4/5 (`newsletter-nhcf` p5 keeps 6 words out), sidebar 0/1 to 1/1 (the measure counts words; the sidebar is still woven), tables 1/9 to 5/9 (`gr-23.5237.03-synopse` p24, `23.5237.03` p24, `24.1391.01` p8, `24.1692.01` p45; `26.1326.01` pp. 18 and 21 get their cells back and stay wrong by their turned column heads, part 21; `bs-budget` p23 and `bl-afp` p137 stay). Diagrams 22/24 and labels of graphics 8/11 stay. 61 of 81 becomes 70 of 81 if all of it holds.

## Approaches

Three ways were laid before the owner on 2026-12-25:

1. **Nothing is lost** (chosen): the rule for backgrounds and the rule for the borders of table rows. Sidebars get their text back and stay woven; margin notes for sidebars and the box as a section go to part 18.
2. The same, and sidebars now: cut the lines at the edge of a tinted panel and read its text as margin notes. It reaches into the reading of lines, takes part 18 ahead of its turn, and rests on three pages of one document.
3. The same, and a mark in `meta` on blocks that stand on a tinted panel. Additive, but a new meaning without a reference or a measure.

Chosen: 1, because the evidence for sidebars is one document and their fault is the weaving, which belongs to the columns of a part of a page.

Ways of telling a background that were weighed and dropped:

- **By the number and size of the shapes** (the sketch): does not separate, point 1.
- **Line by line** ("a line that stands on a background shape is read"): it reads figures in part. The four bars of the pyramid of `bl-afp` p69 would be read and its triangle not; a number printed on a bar enters the text (`bl-afp` pp. 66 and 108).
- **The rule for labels on a raster image** (`GraphicRegionFilter::looksLikeALabel`) applied to text on backgrounds: the captions of the newsletter are 13 px beside a body of 14 px and pass by a hair (the bound is 85 %); narrow captions of several short lines look like labels line by line.
- **"A region of nothing but rectangles is no graphic"** (way C of the measure of `9Ca`): it reads bar charts. The second condition, that the text stands on the shapes, is what keeps them out.

## Design

### Background shapes (`SvgDrawingReader`, `DrawingBox`)

- A shape is a **background shape** when it is a placed image (what the reader takes as an image box today), or a path that paints a visible fill (by today's test: not white, no very light tint, not nearly transparent) and whose largest subpath covers at least 95 % of the box of the path. Both are measured on the points of the path data itself: the area of a subpath is that of the polygon through its points, control points of curves included, and the box is the one around all points, before the transform, the widening by the stroke and the clipping. An estimate is enough, since the bound lies where few shapes are. A path painted with a stroke only is never one.
- The box that a background shape hands on is its visible box, after transform and clipping, as for every shape.
- The box of a group of shapes keeps the boxes of its parts as long as every part is a background shape. A connector (a thin stroked line that links shapes but counts as none) does not end this: it is no shape.
- A region made from such a group carries these boxes, in pdftohtml pixels like its own box. A region of nothing but images stays a raster-only region as today and carries none: its rule (only labels leave the text) is unchanged.

### The region (`VectorRegion`, `PageTurn`)

- `VectorRegion` gets one more optional constructor argument after `rasterOnly`: the boxes of its background shapes, empty by default. It is empty unless every shape of the region is a background shape. `VectorRegion` is part of the public API; the argument is additive.
- `PageTurn::turnRegion()` turns these boxes with the region.

### The rule (`GraphicRegionFilter`)

- A new question beside `holdsRunningText()` and `holdsRowsOfValues()`: the region **stands under text** when it carries background boxes and, of the characters of the text it holds, at least 90 % stand on the backgrounds.
- The text it holds: the lines of the page that belong to the region (`holdsLine()`), and the blocks of the page that carry a box of which at least 70 % lies in the region: a heading made of lines, a table. So the stage that asks later finds the same text as the stage that asked first, whatever the stages between have made of the lines. A block without a box is not seen, as today.
- A line or a block stands on the backgrounds when at least 70 % of its box (`MIN_LINE_SHARE_INSIDE`, the share that makes a line belong to a region) is covered by the background boxes taken together; a line of the head of a table may lie across several tinted cells.
- A region that holds no text at all is not asked: it stays a graphic without text and keeps its hint.
- `withoutRegionsOfText()` leaves such a region out, so `HeadingDetector` and `VectorFigureStage` refuse it alike. Nothing else changes in the stage: a refused region takes no line, gets no hint and is not handed on in `StructureDraft::$acceptedGraphics`, so `RotatedLabelReader` reads a rotated label on it as it reads one beside no graphic.
- The 90 % is chosen, not measured: the corpora hold only 100 % and regions far below. It is strict on purpose. Where it fails, the text is taken as today and listed as a loss; a loose bound would let the labels of a chart into the text unlisted.

### Ruled grids (`GridGeometry`)

- `holdsAGraphic()` does not count a region that carries background boxes, that is, one that consists of nothing but background shapes. Everything else in it stays: a raster-only region and a region with any other shape refuse the grid as today.
- The regions it sees come from `SvgDrawingReader::readRuledLines()`, which builds them as `read()` does; they carry their background boxes the same way.

### The borders of a table row (`SvgDrawingReader`)

- A path that paints a visible fill and no stroke at all, that has at least two subpaths, and all of whose subpaths are thinner than a ruled line may be (the smaller side of the box of the subpath under `MAX_RULE_THICKNESS_POINTS`, after the transform of the path), draws ruled lines and is no shape. A path with a painted stroke, even a white one, a path with a curve, and a path with a subpath that `PathSegments` leaves out (a curve, too many points) are judged as today; `PathSegments::of()` leaves such subpaths out without a word today, so the rule must learn of them.
- `readRuledLines()` is unchanged: it reads these subpaths as rules already. What changes is that the graphics it hands on with the rules no longer hold the false region, so the ruled tables under it can be found (`26.5340.02`).
- A single thin filled rectangle is unchanged too: it is thinner than a shape may be anyway.

### Tasks

The plan names them. Their cut, so that the corpus comparison shows which change caused which difference:

- `9Cb.alpha`: the borders of a table row are no shape. Commit, then the four corpora compared (expected: `26.1326.01` and `26.5340.02` change).
- `9Cb.beta`: background shapes in the reader, carried by the region and turned with it. No reading changes.
- `9Cb.gamma`: the rule in `GraphicRegionFilter`. Commit, then the four corpora compared (expected: `ch-efk-whistleblowing`, `newsletter-nhcf`, `gr-23.5237.03-synopse`, `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02`, `24.1391.01`, `24.1692.01`).
- `9Cb.delta`: ruled grids do not count a region of backgrounds. Commit, then the four corpora compared (expected: the seven documents with tinted cells of `9Cb.gamma`, `bl-afp-2027-2030`, `bs-budget-2027`). Its gate is the table measures: `tables`, `cells` and the ruled tables of bs-docs hold their figures or get better, and every table that changes is read beside its page.
- `9Cb.epsilon`: profile version 38 and `CacheKey::FORMAT_VERSION` 45 in one `Chore:` commit; the measures; the records.

## Open points gone through (`docs/open-points.md`, 2026-12-25)

Points with the target `9Cb`:

- Tinted cells of tables, colour boxes, data bars: tinted cells and colour boxes are taken in (two causes, two tasks). Data bars stay open, with what the measure found.
- The stroke of text counted as shapes: put off; it bears only on the form. The point stays without a target of its own.
- Text in a box as a section of its own: put off to part 18 by the owner.
- The sidebar rests on one page: answered by the measure (one document, three pages); the sidebar goes to part 18.

Points that touch the same classes, causes or pages:

- `newsletter-nhcf` p5, a full page of text over a photo (748 words): closed by `9Cb.gamma` but for 6 words.
- `slides-cs231n` (112 words) and the charts of bs-docs (about 2460 words) taken as text of a graphic: untouched, part 18 and part 20.
- `newsletter-nhcf` p6 and p3, photo credits in a wrong place (part 18): the credit of p3 stood before the hint of the tinted column; that hint goes, the point is worded anew.
- Part 21, "the fills of the page drawing are thrown away at reading": still so for light tints. The point is worded anew with what `9Cb` built.
- Five rotated labels read as margin notes because their chart counts as the decoration of a table (part 18): untouched.
- `26.1326.01` p28, a table of goals that stays paragraphs, and the turned column heads of pp. 18 and 21 (part 21): untouched.

Points this step leaves, to be added: the sidebars of `newsletter-nhcf` woven into the text beside them and the garbled head of the first note of p3 (part 18); the 6 words on the tint with icons (part 18); the bound of 90 % chosen and not measured; a chart of nothing but filled rectangles inside a ruled grid would be read as a table (no case in the corpora); `holdsRunningText()` and `holdsRowsOfValues()` still count lines only, so a region they refuse first can be taken later once its lines are headings (no case seen); the check on poppler 20.11.

## Proof

- Test first. Every condition has a test that fails without it: the fill of the box (a triangle is no background), the stroke (an outlined box is none), one shape that is no background in the group, the share of the text on the backgrounds (the bar chart), the raster-only region, the region without text, the headings made of the lines of a region (the hint of `newsletter-nhcf` p8), the grid with a region of backgrounds against a grid with a region of other shapes, the path of thin rectangles against a path with one thick subpath, with a stroke and with a subpath left out.
- Fixtures are real pages of public documents, with their source beside them: `26.1326.01` p18 for the borders, `newsletter-nhcf` p8 and `gr-23.5237.03-synopse` p24 for backgrounds, `24.1391.01` p8 for the grid, `bl-afp-2027-2030` p76 for the bar chart. The plan may choose others that show the same. A page drawing with photographs is far over the size a file may have; its image data and glyphs are taken out, as in `tests/Fixtures/gr-25.0711.01-page-18.svg`.
- `composer check` green before every commit.
- `bin/corpus run develop HEAD` on the four corpora after `9Cb.alpha` and after `9Cb.gamma`; `losses` on the four, `tables`, `cells`, `columns`, `pages`, `frames` against the figures to hold in `CLAUDE.md`. Snapshot files compared with `cmp` where `diff` does not see a change.
- All differences are read by a review subagent beside their pages, and the changed pages of `newsletter-nhcf`, one synopsis, `24.1391.01` p8 and `26.1326.01` p18 are looked at in a browser.
- The forms are reported: the line `observed, no target` and the four forms in the comparison.
- Before release 4.6.0, on the host with poppler 20.11: whether the fills and the borders of a table row are written as on 26.10 (20.11 writes the paint into the style attribute, which the reader knows).

## Left to the builder

- The type of the background boxes on `VectorRegion` and the names of the new methods and constants (guideline A1).
- How the covered share of a line is computed. It must be exact for boxes that overlap (the tinted cells of the synopses are drawn twice), not sampled.
- The order of the three refusals in `withoutRegionsOfText()`.

## Changed during the build

- **A shape under a slanted matrix is no background shape** (call of the session, `9Cb.beta`). The fill share is asked only when the matrix of the path keeps a rectangle upright (b = c = 0, or a = d = 0 for a quarter turn); under any other matrix the upright box is larger than the shape. Strict on purpose; the only filled paths of the corpora it meets are four of `altacv` p1. An image placed with `<use>` under such a matrix still counts.
- **The centre decides for a block without area too** (final review). "The rule" names it for a line; a heading made of a line without height was held by no region, so the two stages that ask could disagree.
- **The borders of a table row**: a path with a curve is left early, and a path beside a part of very many points stays a shape (review of `9Cb.alpha`).
- The figures of `losses` estimated in "Measured", point 8, were measured as estimated: 70 of 81.
- Found by the reviews and not built, in `docs/open-points.md`: a block is judged by its one box, so `HeadingDetector` and `VectorFigureStage` can disagree once lines have become a table; an organigram of solid boxes with connectors and an image with a few filled marks let labels into the text. Both are limits of this rule, with no case in the 247 documents, and wait for a decision of the owner.

## Calls of the session, not decided by the owner

- The bounds: 95 % of the box for a background shape, 90 % of the text on the backgrounds.
- Images count as backgrounds only in a group with at least one filled shape; a group of images alone keeps today's rule for raster regions.
- Data bars and the outline of text are left out.
- The ruled grids (`9Cb.delta`) were not part of the way the owner chose. They are taken in because the same regions are asked about at this third place, and because the measure shows that without it the tinted tables come back as paragraphs and headings. It is a task and a commit of its own and can be struck without touching the others.
- The rule counts headings and tables made of the lines of a region, so that both stages find the same text.
- One raise of the versions for the step, in a commit of its own, as in `9Ba` to `9Bc`.
