# pdf-reader: step 9Bc, rotated text beside upright text

Date: 2026-12-24. Status: approach agreed with the owner on 2026-12-24; a builder check moved the reading of the labels from the stage of the margin notes to a stage of its own after the graphics, fixed who lists what, and set the sideways pages apart; approved by the owner on 2026-12-24. Plan: `docs/superpowers/plans/2026-12-24-part-9bc-rotated-text-beside-upright-text.md`. Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Handover: `docs/session-notes/2026-12-23-part-9bc-handover.md`. Builds on `9Ba` (`docs/superpowers/specs/2026-12-23-part-9ba-rotated-text-geometry-design.md`) and `9Bb` (`docs/superpowers/specs/2026-12-23-part-9bb-sideways-pages-design.md`).

## Intent

On an upright page, rotated text still leaves the document without a trace in its blocks: a side tab, a form hint set sideways, a photo credit, the label of an axis. All of it is listed as a loss with the reason `rotated`, whether a reader misses it or not. And a watermark set as text enters the document as a heading in the middle of a paragraph or glued to a title.

`9Bc` sorts this text by what it is. What a reader misses is read. What belongs to the furniture of the page or lies under the text as a watermark is removed rightly and no longer counted as a loss. What labels a graphic stays out, as its upright labels do.

## Goals

- Rotated text that repeats in the margin (side tabs, the line of a printer, a hidden page number) is page furniture: removed rightly, on every page, also on the pages that are not asked for word boxes.
- A rotated label that is neither furniture nor the label of a graphic is read as a margin note (`TextBlock::MARGIN_NOTE`) before the paragraph it begins beside. This holds in the margin and inside the page (decided by the owner on 2026-12-24).
- Rotated labels of a graphic stay out and stay listed, as today.
- A watermark set as text never enters a document read on the layout path, slanted or level: pale, very large text that other text lies over (decided by the owner on 2026-12-24).
- No further poppler call, no new public API, schema 2 unchanged.

## Non-goals

- Turned column heads and row heads of tables (bl-afp 41 pages, de-kindergeld-form p1, 26.1326.01 pp. 18 and 21): part 21, header rows (decided by the owner on 2026-12-24). They stay a counted loss; see "Known weaknesses" for the few that become notes.
- A watermark that is a pixel image or a drawn symbol. Neither leaves text.
- A watermark in text that comes from pdftotext (the plain text path, scan pages): that text has no size and no colour to decide by. All watermark samples are read on the layout path.
- Text turned by 180 degrees. No sample.
- A sheet with upright body text and a sideways table or block. Measured: no such page in the four stores.
- What becomes of the text of a graphic (titles, legends, source lines): part 18.
- Regions that are wrongly taken for a graphic (form boxes, tinted panels): `9Ca`, `9Cb`. A rotated label inside such a region stays out until then.

## Anti-goals

- Body text or a heading is removed as a watermark or as furniture.
- The labels of an axis or the values on the bars of a chart enter the text as margin notes.
- A profile without the stage of the margin notes loses rotated text without listing it.
- A conversion fails because of this step.

## Measured (develop at 8de6fa6, poppler 26.10; throwaway scripts of the session, four stores, 247 documents)

### 1. Margin furniture

Today `RotatedTextPages` takes a far too narrow fragment in the outer tenth of the page width for furniture when the same text stands at the same place on 3 pages or more. That covers 852 of 898 such fragments of the three documents with furniture. The 46 others, all furniture on the page:

| Fragments | What | Sign |
| --- | --- | --- |
| bl-afp p133 `BKB`, pp. 398 and 400 «Anhang», bs-budget pp. 22 and 23 `PD`, p43 «3» | a tab that stands a few pixels off its usual place, or at one place on two pages only | the same text is furniture elsewhere in the document |
| bs-budget p39 «2» | the tab of a chapter of one page | it stands on the base line of the other tabs (x 884), in their size and weight |
| bl-afp pp. 405 to 436, the numbers 5 to 36 | a number turned at the left edge, not visible on the rendered page | a bare number that rises by one from page to page |
| us-a pp. 1 and 2 | the line of the printer, document of two pages | the same text at the same place on every page |
| bl-afp p154 `FKD` | far outside the page (x 1762 on a page 892 wide) | listed as outside the page already |

With these four additions no narrow margin fragment of bl-afp, bs-budget, us-a and us-b is left over. The side labels of 25.0711.01 («Überblick», «National», «Kantonal» on pp. 17 to 20) stand twice each at a place and are no furniture by any of the rules; they are section labels and must be read.

Everything is decided from the fragments of pdftohtml alone. Pages with furniture only stay unasked for word boxes (bl-afp 176 pages, bs-budget 165, us-b 175).

### 2. Watermarks

All large texts of a page were measured: at least twice the size of the body text of the page (the size with the most characters), with the colour pdftohtml names for the font and the number of smaller fragments that overlap the box.

| Text | size against the body | brightness of the colour | smaller fragments over it |
| --- | --- | --- | --- |
| watermarks of the private samples, 13 pages (`wasserzeichen` and `wasserzeichen-word` pp. 1 to 6, `transcript-cas` p1), level and slanted, in one piece or in five | 4.8 to 7.2 | 0.75 to 0.84 | 1 to 6 |
| large headings of `gav-personalverleih` (private) | 2.8 to 3.5 | 0.56 | 0 |
| 623 large texts of 33 public documents | 2.0 to 9.9 | any | |
| of these, overlapped by smaller text and not white (21) | | at most 0.59 | 1 or more |
| of these, overlapped and white (9: chapter numbers on a colour page of bs-budget, headings on photos of newsletter-nhcf) | 4.0 to 9.9 | 1.0 | 1 or 2 |
| of these, pale and not white (5, slides-cs231n) | 2.2 to 2.7 | 0.65 to 0.89 | 0 |

Brightness is the luma of the font colour between 0 (black) and 1 (white). The three signs together (much larger than the body, pale but not white, other text over it) find every watermark page and none of the 623 public texts. The angle is not needed: the five rising pieces of the slanted word of `wasserzeichen-word` each carry the three signs.

White text is no watermark: on white paper nobody sees it, and on a dark ground it is a heading.

pdftotext cuts a slanted watermark into pieces of one or two letters (100 such tokens on page 1 of `wasserzeichen`, 12 or 13 of them counted as lost words per page today).

### 3. Rotated lines that are no furniture

The candidate rules of the design below, applied to every rotated line of the upright pages (lines of `PdfLayout::$rotatedWords`). The regions of this measure are all that `SvgDrawingReader` finds, not only the ones the stages accept as graphics, and the margin was measured by the outermost upright lines; so the figures show that the rules separate the kinds, and the plan measures them again with the graphics of the design before the new stage enters the profile:

| Result | library | general | bs-docs | what |
| --- | --: | --: | --: | --- |
| furniture | 102 | 2 | 0 | tabs on pages that are asked for other reasons |
| inside a graphic | 113 | 285 | 73 | attention figures, map labels, chart values |
| no letter | 171 | 0 | 0 | values on the bars of bs-budget and bs-fkom |
| row of labels | 1067 | 0 | 8 | canton codes under bars, skills under bars (zp-lebenslauf), turned column heads |
| beside a graphic, inside the body | 28 | 6 | 0 | axis titles, source lines of charts |
| **margin note** | 6 | 16 | 12 | see below |

The 34 lines that become 30 notes: the arXiv stamps of arxiv-attention and arxiv-resnet p1; the form hint of w9 p1 (two lines, one note); six photo credits of newsletter-nhcf p6; the twelve section labels of 25.0711.01 pp. 17 to 20; the axis titles «test error (%)» and «training error (%)» of arxiv-resnet p1 and «std» twice on p8 (charts the library does not find); the two turned heads of de-kindergeld-form p1 (one note); six source lines «Quelle: …» of bl-afp pp. 22, 24, 26 and 38 whose chart is found only in part.

Distances measured:

- Axis titles and source lines stand 13 to 21 px beside the region of their chart, which is 1.6 to 3.5 times the height of their letters (bl-afp p18, p113, arxiv-resnet pp. 5 and 8). The six source lines above stand 7.9 to 66 heights away.
- Labels of one row start at the same height within half a letter height. The turned heads of one table stand up to 69 px apart (6 letter heights); photo credits that happen to start at the same height stand 385 px or more apart (32 heights).
- The section labels of 25.0711.01 stand 10 px beside a picture, but left of all upright text of the page; «Finanzielle Auswirkung» of bl-afp p113 stands 21 px beside its chart and inside the width of the body text.

### 4. A sheet with upright text and a sideways block

The share of rotated characters of a page that is not turned is at most 0.61 (arxiv-attention pp. 14 and 15, the labels of the attention figures) and 0.34 (zp-lebenslauf p3, labels of bar charts). No page holds a rotated table or block of running text beside upright text.

### What the spec of the part did not know

- Turned column heads are frequent (44 pages) and the tables they belong to are mostly not read with their header row today. They are moved to part 21.
- Charts are found as regions, but their rotated labels stand beside the region, not inside it. "Inside a graphic region" alone would miss nearly all of them.
- newsletter-nhcf p6 has no drawing (the drawing of the page fails), so the photos of the page are unknown. A rule that needs the photo could not read its credits.

## Approaches

1. **Furniture and watermarks in the layout reader, the labels in the stage of the margin notes.** The stage can place notes before paragraphs already. The owner chose this on 2026-12-24. The builder check showed two faults: the stage runs before every table stage, so a note set between the lines of a table tears the table (`RegionLines::findPositionsInRegion`, `TableDetector`), and it runs before the graphics are decided, so it would take the decoration of a table for a graphic.
2. **Rotated lines as ordinary lines of the layout, with a mark.** They would share the fate of upright text by themselves. But every measure of the page (columns, text frame, line pitch, tables) would see narrow, tall lines across several rows. Too large a risk for 247 documents.
3. **Furniture and watermarks in the layout reader, the labels in a stage of its own after the graphics are decided (chosen after the builder check).** The stage knows the tables with their boxes and the graphics as `VectorFigureStage` accepted them. It runs before lists and paragraphs are built, so its notes are placed like glosses; the placing is shared with `MarginGlossExtractor`, not written twice.

Furniture and watermarks belong to the reader in every approach: both are decided from the fragments of pdftohtml, and a watermark must be gone before it is glued to a title.

## Design

### Principle

Rotated text shares the fate of the upright text around it. At a graphic it stays out with the labels of the graphic. Elsewhere it is read. Furniture and watermarks are no reading text at all.

### Margin furniture (layout reader)

A far too narrow, readable fragment in the outer margin of its page (the outer tenth of the page width, as today) is furniture when one of these holds. The counts run over all pages of the document:

1. The same text stands at the same place on at least 3 pages (today's rule).
2. The same text stands at the same place on every page of a document of two pages.
3. Its text is the text of furniture by rule 1 or 2, wherever it stands in the outer margin.
4. It stands on the base line of furniture by rule 1 or 2 (the same `left`, in whole pixels as pdftohtml writes it) in the same font size and weight.
5. It is a bare number, and the margins of the neighbouring pages hold the numbers before and after it, in a run of at least 3 pages. It is listed as a page number.

Furniture is listed with a new reason `margin-furniture` (rule 5: `page-number`), both removed rightly. The pages asked for word boxes are named with the same rules, so a page whose only rotated text is furniture by rule 3, 4 or 5 is no longer asked. On a page that is asked, the rotated lines made of furniture fragments leave the rotated words of the page.

Furniture is removed only on a page that is not turned, and only after the turn is decided: a sheet set sideways is turned with all its rotated words as in `9Bb`, and its running header and page number are judged by the stages on the turned page.

`RotatedTextPages` holds rule 1 today. The rules move into one class that both the choice of pages and the listing use.

### Watermarks (layout reader)

The reader keeps the colour of the font of a fragment (`color` of the `fontspec` of pdftohtml), which it drops today.

A fragment with a width is a watermark when all of these hold:

- Its font size is several times the body size of its page (the size with the most characters).
- Its colour is pale and not white.
- At least one fragment of a smaller size overlaps its box.

A fragment that carries the first two signs and no text over it is a watermark too when a watermark with the same text and size is found on another page of the document.

Bounds: the builder sets them inside the measured gaps (size 3.5 to 4.8 times the body; brightness 0.59 to 0.75 below, white above) and writes the measure into the docblock of each constant.

A watermark is left out before rows are built and listed with a new reason `watermark`, removed rightly. The pieces of a slanted watermark are separate fragments and separate entries.

A watermark is upright text for pdftohtml, so this rule is independent of the rotated words.

### Rotated labels (a stage of its own)

The draft carries the rotated words of the pages that are not turned and that are no furniture. On a turned page the words that the turn left out are listed by the reader as today and are not looked at again; so are all rotated lines of a sheet set sideways that could not be turned.

A new stage reads them page by page. It runs after `VectorFigureStage` (so after all table stages) and before `ListDetector` and `ParagraphBuilder`, and declares so as an `OrderedStage`. It is part of the standard profile.

**Labels.** Rotated lines of the same direction that touch side by side (no further apart than one letter height) and overlap along their run are the lines of one label. Its text is the lines in reading order of the turned text, joined with `LineJoiner` like the lines of a gloss.

**What stays out**, in this order:

1. A label that lies with at least half of its box inside a graphic: a region that `VectorFigureStage` took as a graphic, vector or raster, with or without text. The decoration of a table and a region of running text are no graphic.
2. A label without a letter (values on bars).
3. A label in a row of labels: a stack of 3 or more lines, or another label beside it that starts or ends at the same height (within half a letter height) no further away than a bound between 6 and 32 letter heights. These are axis labels and turned column heads.
4. A label inside the body of the page that stands beside a vector graphic, no further from the region than a bound above 3.5 letter heights. These are axis titles and source lines. A label beside a raster image is a photo credit and is read.

A label is **in the margin** when it stands left of or right of all upright text of the page (the outermost lines aside, as the builder measures them). Rule 4 does not apply there: a section label in the margin stands beside whatever fills the page (25.0711.01).

**What is read.** Every other label becomes a margin note. Its place is found by the item of the flow at the height of the upper end of the label; among several at that height, the nearest one:

- a line: before the paragraph that holds it, as a gloss is placed;
- a table, a heading or another block: before that block. A note never stands inside a table.

On a page without such an item the note goes before the next item below, else after the last item of the page. Notes at one place keep the order top to bottom, then left to right.

The search for the paragraph start is the one `MarginGlossExtractor` uses; it is taken out of that class and shared. A rotated note changes no upright line.

### The list of removed text

A stage may only append to the list (`StageTrace` of the corpus tool refuses a stage that loses an entry). So:

- Furniture and watermarks are listed by the reader as described.
- The reader no longer lists the rotated lines that it hands on as rotated words. It still lists rotated text that has no rotated words: on a page whose word boxes are missing, and what a turn left out.
- The new stage appends an entry `rotated`, a loss, for every label it leaves out, and none for a label it reads.
- At the end of the structuring, `DocumentStructurer` lists as `rotated` the rotated lines that no stage took. In the standard profile there are none; a profile without the stage loses nothing unlisted. The corpus worker takes the same end step, guarded for git states without it.
- `ScanPages` counts the rotated words of a page as text of the layout, as it counted their entries before.
- The turned "5" of bl-afp pp. 405 to 436 is furniture by rule 5 and can no longer become a note.

### Where it happens

- `PdfReader\Layout`: the furniture rules, the colour of fragments, the watermark rule; all `@internal`.
- `PdfReader\Structure`: the new stage with its finder of labels, the shared placing; `@internal`. How the draft carries the graphics that `VectorFigureStage` accepted is left to the builder.
- `PdfReader\Completeness\RemovalReason`: `MarginFurniture` and `Watermark`, both no loss.
- `bin/corpus-structure` and `tools/render-corpus.php`: the end step of the list; nothing else, they read through the layout reader and the profile.

## Changed during the build (2026-12-24 to 2026-12-25)

- **Watermarks:** brightness is that of the letters as they appear on white paper, the colour mixed with white by the `opacity` of the font (owner). Where the watermark is the most text of its page, the proof by another page is enough without the sign of the size. The word account counts the letters of a slanted watermark as removed rightly when they spell exactly the watermarks of the page (owner).
- **Labels:** rule 4 does not hold when a raster image stands nearer than the nearest vector graphic (owner). The stage declares that it runs after `VectorFigureStage`, `ExplainingListDetector` and `QuoteDetector`. An item that begins at most 1.5 letter heights below the upper edge of a label stands at its height.
- **Furniture:** a furniture piece of a rotated line that stays belongs to the line and is not listed.
- The 34 lines of "Measured", section 3, are 32 notes, not 30. Read beyond them: five labels at charts whose region counts as the decoration of a table (bl-afp pp. 28, 32, 36, 38, arxiv-resnet p5; noted for part 18 by the owner) and "Form" of irs-f1040 p1, which is right.
- Result and figures: `docs/session-notes/2026-12-24-part-9bc-rotated-text-beside-upright-text.md`.

## Known weaknesses (accepted)

- Section labels in the margin that stand at the same place on 3 pages or more would be removed as furniture. Running headers are judged the same way.
- A single turned column head, or two that touch, cannot be told from a note and is read as one (de-kindergeld-form p1; «Scope» alone on 26.1326.01 pp. 23 and 24 if its region is no graphic). Part 21 moves them into their tables.
- The axis title of a chart that the library does not find is read as a note (arxiv-resnet pp. 1 and 8), and so is the source line of a chart found only in part (bl-afp, six lines). The upright labels of such charts stand in the text as paragraphs already. Part 18 ends both.
- A watermark that no text lies over, on the only page that carries it, stays in the text. So does a watermark of a document read on the plain text path or of a scan page.
- Rotated text at the same place of many pages outside the outer tenth of the width, such as a watermark turned by a quarter, is read as a note on every page (found by the review of the branch). No case in 247 documents.
- A pale coloured heading far larger than the body, with a caption set over it, would be removed as a watermark. No case in 247 documents.
- A label of two rotated lines of one word each that pdftohtml joins to one fragment is still not recognised (open since `9Ba`).

## Versions

Standard profile version 37, `CacheKey::FORMAT_VERSION` 44. Schema 2 and the public API are unchanged (`PublicApiTest`).

## Tests

Test first. Unit tests on made-up fragments and words for every rule and every guard, each checked to fail without its guard:

- furniture: each of the five rules; a text at one place on two pages of a longer document is none; a number without neighbours is none; a label outside the outer margin is none;
- watermark: level, slanted in one piece, slanted in rising pieces; a large dark heading with a caption over it stays; a white heading stays; a pale large text without text over it stays unless the document has the watermark elsewhere;
- labels: lines of one label are joined in the order of the turned text, for both directions; inside a graphic; without a letter; a stack of three; two labels that start at the same height near each other and far apart; beside a vector graphic inside the body and in the margin; beside a raster image;
- placing: at the height of a line, between lines, on a page without lines, two notes at one paragraph;
- the list: a note is not listed, a label that stays out is, also in a profile without the stage; no stage loses an entry;
- sideways sheets: a rotated running header at one place on three sheets is turned and not removed as furniture;
- tables: a label at the height of a table row stands before the table, and the table is read as without it.

Real pages as fixtures (public documents only): w9 p1, arxiv-attention p1, 25.0711.01 p17, newsletter-nhcf p6, bl-afp p18 (labels and a source line stay out), bl-afp p137 (heads stay out). The tab of bl-afp p137 and the single tab of bs-budget p39 need the other pages of their documents; they are tested on made-up pages with the measured values and proved on the corpus. Watermarks are tested on made-up pages; no text of the private samples enters the repository.

## Proof

- Before the new stage enters the profile, a task measures section 3 again with the graphics of the design and writes the result into the plan; a kind of label that changes sides against section 3 is reported to the owner before the build goes on.
- `bin/corpus run develop HEAD` on the four stores; every changed document is read beside its pages.
- `bin/corpus losses`: margin furniture 8/8, side labels 5/5, watermarks 6/6; sideways pages 6/6, labels of graphics 11/11 and not rotated 5/6 as before. The reference row of arxiv-resnet p1 is judged again on the page (its two axis titles are read now, by the decision on labels at no detected graphic). bl-afp p137 and de-kindergeld-form p1 stay wrong (part 21).
- The level watermarks are not seen by that measure. For the 13 private pages the proof counts the blocks that changed and checks by script that each watermark entry of the list is absent from the blocks of its page; numbers and shapes only.
- Tables, cells, ruled tables, columns, pages and frames unchanged.
- `composer check` (with the integration tests) green; the HTML of w9 p1, 25.0711.01 p17 and newsletter-nhcf p6 is looked at in a browser.

## Left to the builder

- The class names, the name of the new stage, and how the five furniture rules are split between the choice of pages and the listing.
- Where a fragment keeps its colour (`TextFragment` has twelve parameters already).
- The bounds inside the measured gaps, each with its measure in the docblock.
- How the 12 or 13 pieces that pdftotext makes of a slanted watermark come to count as removed rightly. The task of the watermarks measures it; if the word account cannot match them to the entry, the plan asks the owner before the measure is changed.
- The exact measure of "left of or right of all upright text".

## Open points that this step leaves (to add to `docs/open-points.md` at its end)

- The weaknesses above.
- Turned column heads and row heads: part 21.
- Text turned by 180 degrees, a watermark as an image: no sample.
- The comparison on the host (poppler 20.11) before the next release also checks the colours of the fonts and the watermark pages.
