# Step 9Ca measured and dropped: forms are not converted (2026-12-25)

## Decision

The owner decided on 2026-12-25 that the library does not recognise or convert forms. Step `9Ca` ("the boxes of a form are no graphic") is dropped after its measure, before any design. The item "forms line by line with separated check boxes" of part 20 and the "form areas" of part 12 go with it.

Reasons:

- A form whose text is taken as a graphic is a bearable result: nothing wrong is written, the text is missing and the library says so (`RemovalReason::TextOfAGraphic`, `ReadingReport`).
- The fault sits in forms with drawn field boxes only: one of the 247 documents of the four corpora, none of the 166 of bs-docs.
- The rule that would turn it right rests on that one document.

**Observed, no target** (settled with the owner the same day). The forms stay in the corpus and are observed: what other improvements make better or worse on them as a side effect is shown. No goal and no step of their own comes from that. Three things hold: nothing is built for forms; no result on a form is a figure to reach; a form that gets worse is shown and weighed in the review like any other change, but does not stop a change alone.

Nothing was built. This note keeps what the measure found, so that a later project that needs forms starts from it. The scripts of the measure were throwaway copies of the readers and are not kept; the definitions below are enough to write them again.

## What stays as it is

- `ch-sz-stipendium-form` loses 505 of its 954 words at `VectorFigureStage` (pp. 1, 2, 3 and 5; p4 is read in full). The words are listed as text of a graphic.
- The four forms stay in the general corpus (`ch-sz-stipendium-form`, `de-kindergeld-form`, `irs-f1040`, `w9`), so that every change of their reading shows in the corpus comparison and in the word measure. The five reference pages of `ch-sz-stipendium-form` stay in `tests/Corpus/general/losses.tsv` with the case `form`, which is observed (`LossReferenceSet::OBSERVED_CASES`): `bin/corpus losses` measures and marks them, names them apart in the summary (`observed, no target: form 1/5`) and counts them for no figure of the pages right. Their expected numbers are still those of a right reading (0 words out).
- What `9Bc` built for forms stays: the side hints of `w9` and `irs-f1040` are margin notes.

## The measure

All four stores were measured with `SvgDrawingReader` and the standard stages of profile 37 up to and including `VectorFigureStage`.

### The reference pages

`php bin/corpus losses --corpus general`: forms 1/5. Words wrongly out as text of a graphic: p1 132, p2 139, p3 164, p5 66; p4 right.

### All regions of the four stores

748 regions in 247 documents. Verdict of `VectorFigureStage` and the rule behind it (regions, words inside):

| Store | Raster only | Graphic with text | Graphic without text | Refused: decoration of a table | Refused: rows of values | Refused: running text |
| --- | --- | --- | --- | --- | --- | --- |
| library | 70 (15) | 18 (305) | 41 | 305 (557) | 5 (528) | 2 (801) |
| general | 70 (3) | 34 (1455), 1 part of another | 28 | 7 (500) | – | 4 (600) |
| bs-docs | 93 | 37 (2366) | 11 | 8 (18) | – | 5 (1082) |
| private | 9 | – | – | – | – | – |

So 89 vector regions are taken as a graphic with text (about 4100 words). Among the regions refused as decoration of a table are `irs-f1040` pp. 1 and 2 (332 and 167 words) and the chart of `arxiv-resnet` p5; p4 of the form is refused by the page share of `holdsRunningText`.

### Two causes at the form

Only both together turn pp. 1, 2, 3 and 5 right.

1. **The stroke of text drawn with a stroke counts as drawn shapes.** The form makes its bold words by drawing the letters of the regular font a second time with a thin stroke (text render mode "fill and stroke"). `pdftocairo -svg` writes this as a group of glyphs (`<g fill="X"><use xlink:href="#glyph-…"/>…</g>`) directly followed by a `<path fill="none" stroke="X" stroke-width="0.27…0.33" d="…"/>` with the outlines of the same letters. `SvgDrawingReader` reads that path as a stroked shape. On p2, 46 of the 114 "shapes" of the region are such outlines, the other 68 are rectangles; the outlines inflate the count and join boxes that stand apart into one region. The deadline box of p1 (55 words) is 2 grey filled rectangles and 12 outlines: without the outlines it has too few shapes to be a region at all.
2. **A region made of the fields of a form is taken as a graphic.** Without the outlines the regions of the form are nothing but rectangles, most of them empty, unfilled, with a label beside or above. `GraphicRegionFilter::holdsRunningText` never refuses such a region: its numbers (lines per shape, share of text area, wide lines) lie inside the range of real diagrams.

### How the outline of text can be told from a drawing

From the SVG alone: a path without a fill, directly after a closed group of glyph `<use>` elements, whose stroke paint equals the fill of the group, and whose box equals (within 1 pt per edge) the union of the boxes of the glyphs placed at their origins (the glyph paths stand in `<defs>`, in points at the size of the font).

- Found: about 1030 such paths in the four stores (general 857, library 147, bs-docs 30, private 0). Nearly all sit in five documents: `ag-zofingen-er` 565, the form 195, `bl-afp-2027-2030` 114, `de-karlsruhe-ns` 68, `21.1729.02` 21.
- Known miss: 81 outlines of `ag-zofingen-er` are not found, probably slanted (synthesised italics) beyond the tolerance. No region of that document is affected.
- Tests that failed before this one: "a stroked shape that is no rectangle and is covered by text for half its area" also took a legend polygon of bl-afp p107 (32 words of a pie chart would have entered the text), the rounded tag frames of `altacv`, a brace of `irs-f1040` p2 and a logo of `plos-one`. "Follows a glyph group and holds the origins of its glyphs" took frames drawn right after text in the same colour (the form p2, `manual-midea` p7).
- In running text the fault has no effect. Three pages were read beside their result: `ag-zofingen-er` p5 (54 outlines, bold words inside sentences), `de-karlsruhe-ns` p1 (71, bold catchwords), `21.1729.02` p12 (21, bold catchwords in table cells). All text is there and no region is found on them.
- Not checked: whether poppler 20.11 writes these paths the same way.

### The rule for fields that was simulated

Definitions (text runs of the layout against the rectangles of the region):

- **field**: an axis-aligned rectangle without a visible fill that holds no text (no run with half of its box inside);
- **labelled**: a run on the row of the field within 12 text heights to the left or right, or right above it within 1.5 text heights;
- **the rule**: a region is a form when it has at least 3 fields, the fields are at least half of its shapes, and at least 3 fields and half of them are labelled.

Words taken as text of a graphic per page of the form:

| Page | Today | Outlines left out | Field rule alone | Both |
| --- | --- | --- | --- | --- |
| 1 | 129 | 74 | 55 | 0 |
| 2 | 144 | 144 | 0 | 0 |
| 3 | 169 | 169 | 0 | 0 |
| 5 | 68 | 68 | 68 | 0 |

- With both, no page of the other 246 documents changes its words, and no other graphic changes (totals of words: general 1458 to 948, library 320 and bs-docs 2366 unchanged).
- Without the condition "labelled", the figure of `thinkpython` p231 (30 empty squares, no label) loses its hint.
- Regions that meet the rule (shapes: fields, labelled): the form p1 (31: 29, 29), p2 (68: 61, 55), p3 (74: 58, 34), p4 (30: 15, 9), p5 (5: 3, 3) and (7: 5, 5); `irs-f1040` p1 (71: 58, 58) and p2 (49: 26, 26), both refused today anyway as decoration of a table.
- Nearest regions that are no form: `plos-one` p11 (25 fields of 101 shapes, none labelled), p14 (10 of 32), `manual-midea` p7 (11 of 62), bs-budget p96 (8 of 29), p159 (7 of 23), `slides-cs231n` p20 (7 of 30), p17 (6 of 17), p33 (4 of 69, 3 labelled). In forms the fields are 50 to 94 % of the shapes and 59 to 100 % of them are labelled; elsewhere no field is labelled, but for p33 of the slides.

### Ways considered

- **A, both causes where they arise** (was recommended): `SvgDrawingReader` leaves the outline of text out of the shapes; a rule for fields in `GraphicRegionFilter`, so that `HeadingDetector` and `VectorFigureStage` agree. It needs the region to carry its rectangles (`VectorRegion` carries only its box and the number of paths today).
- **B, the field rule alone**: pp. 1 and 5 stay wrong.
- **C, "a region of nothing but rectangles is no graphic"**: it would also read bar charts (bl-afp p76, pp. 102 to 104) and organisation charts.
- **D, other bounds in `holdsRunningText`**: the numbers of the form lie inside the range of real diagrams.

### Weak points

- The rule rests on two documents, and only one shows the fault. Two or three more public forms with drawn fields would be needed before a design.
- A diagram of empty boxes with a label beside each would be taken for a form. Grids without labels, bar charts drawn as outlines and tinted fields were not looked at.
- With its regions refused, the form is read line by line and in full, but some labels become headings ("Vorname", "Nur von Personen ohne …", "(Bei Erneuerungsgesuch: …)").
- `StructureDraft::$acceptedGraphics` is what `RotatedLabelReader` judges by: a region that is no graphic any more lets its rotated labels be read as margin notes. A change of the stage is checked against the 39 notes and the labels left out.

## What the measure found beside forms

- **Tables with tints, colour boxes or data bars are not the cause of the form.** None of these pages has a field. Tinted cells are filled rectangles under text, the cause of `9Cb`: `gr-23.5237.03-synopse` p24 (17 filled rectangles, 5 hold text), 24.1391.01 p8 (14 of 14 and 20 of 20 hold text) and p9, 24.1692.01 p45 (9 of 19 and 8 of 26). Colour boxes (26.1326.01 pp. 11, 18, 21 and 22: filled rectangles without text and other shapes spread over the table) and data bars (bs-budget p23: 5 filled empty rectangles, 2 polygons, 1 tinted title) are a third cause, neither a field nor a tint under text.
- **The outline of text may matter to `9Cb`.** Its sketch tells a background by "few large filled shapes"; bold text drawn with a stroke on a tint adds shapes to exactly that count (the deadline box of the form).
- **A table with rules between its rows only is read half as a table, half as text** (`21.1729.02` p12, found by chance while looking at the outlines). The cause was followed up:
	- `TableDetector` takes a text line as a row of a table when it has a column gap of at least 1.2 line heights (16.8 px here). In the first four questions the gap between the question and the check boxes is 24 to 40 px; in the lines "Raumnutzung …" and "Abfall/Abwasser …" the text ends further right and the gap is 12 and 10 px. The candidate ends before "Raumnutzung".
	- What follows cannot become a table: "Raumnutzung" with its second line is a candidate of two lines (refused), and the candidates after it run over the title "2) Hilfestellung …" into the lower table, whose columns stand elsewhere (refused).
	- A smaller gap does not help. With it all seven questions are rows, and then `TableBuilder::hasAColumnOfRunningText` refuses the whole table: every text line is a row of its own, so the wrapped questions look like running text set in columns ("Verkehrs-" / "aufkommen"). Up to "Raumnutzung" 3 of 8 neighbouring cells go on (3.2 needed), with "Abfall/Abwasser" 4 of 10 (4.0), with all questions 5 of 12 (4.8). The half table of today exists only because the candidate ends early.
	- The lower table of the page is refused also when it is tried alone; why was not looked at.
	- The page draws 26 pieces of rules. Every rule between two rows is drawn in two pieces that meet at the border of the columns; there are no vertical rules. Rows and columns of both tables stand in the drawing, and the stage does not use it. The owner decided on 2026-12-25 that such tables belong to the work on reading tables (open point at part 12).
	- The check boxes of that page are characters of a symbol font ("☐"), no drawing, so they are kept by themselves.
