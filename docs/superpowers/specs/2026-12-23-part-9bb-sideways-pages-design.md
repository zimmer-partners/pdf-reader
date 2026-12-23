# pdf-reader: step 9Bb, pages set sideways

Date: 2026-12-23. Status: approach agreed with the owner on 2026-12-23; a builder check corrected the place of the upright rest, the space at a change of style and the turn of an emptied page; approved by the owner on 2026-12-23. Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Handover: `docs/session-notes/2026-12-23-part-9bb-handover.md`. Builds on `9Ba`: `docs/superpowers/specs/2026-12-23-part-9ba-rotated-text-geometry-design.md`. Open points: `docs/open-points.md`, section "Part 9".

## Intent

A page whose content is set sideways on its sheet (a wide table turned by a quarter, only the page number upright) leaves no text in the document today: its words are rotated, so they stay out and are listed as a loss. The private sample `gav-personalverleih` loses the wage tables of six whole pages that way. Since `9Ba` the layout knows every rotated word with its box, direction, line and style. `9Bb` uses that to turn such a page upright inside the layout reader, so that everything after it (columns, drawn rules, rows, frames, page numbers, every structure stage, among them the table readers) sees an ordinary upright page and reads it as it reads any other.

A wage table is of use only with the link between row and amount, and legal texts have priority; so the page goes through the whole pipeline and not through the plain text of its page (decided 2026-12-22).

## Goals

- A page set sideways is read like an upright page: headings, paragraphs, tables with their cells.
- Its page number is found and removed like that of any other page, and its blocks carry the printed page.
- Nothing that stands on such a page is lost; nothing that stands outside its edge enters the text.
- The row of totals that stands in a drawn box of its own right below a table belongs to that table, on turned pages and on upright ones, as long as no other table of the four corpora gets worse by it (decided by the owner 2026-12-23).
- No further poppler call, no new public API, no cost for a document without such a page.

## Non-goals

- Rotated text beside upright text (side labels, labels of graphics, margin furniture, turned column heads, watermarks): `9Bc`.
- A sideways table that shares its sheet with upright body text. No such page is in the four corpora; such a page is not turned (see "Which page is set sideways") and stays as it is today until `9Bc`.
- Text turned by 180 degrees and slanted text.
- Marking the header rows of the turned tables. Their header is regular, set larger than the body and has no years, so none of the three signs of a header applies; an upright table set like that is read the same way (zh p1). The owner decided on 2026-12-23 that header rows get a part of their own, part 21, which goes by tinted areas and a bold first row and not by the size of the type (`docs/quality-improvement-roadmap.md`, `docs/open-points.md`).
- A change of what `pdfPage` and `printedPage` mean. A hint at a figure or graphic still names the PDF page.

## Anti-goals

- A page that is not set sideways gets turned and its upright text is lost or torn.
- A conversion that fails because the turn failed. A fault in turning a page costs only the turn of that page: the page is read as today, and the problem reporter gets a sentence.
- The table of the facing page, which the text layer of pp. 31, 33 and 35 holds outside the page edge, enters the text.
- The row of totals is won at the price of other tables.

## Measured (develop at dc2d30a, poppler 26.10; throwaway scripts of the session, four stores, 247 documents)

### 1. Which pages are rotated almost throughout

Share of the characters of a page that stand in rotated words (of all characters read on it, white space not counted):

| Pages | share | what they are |
| --- | --: | --- |
| `gav-personalverleih` pp. 30 to 35 (private) | 0.99 to 1.00 | set sideways; one upright word, the page number |
| `arxiv-attention` pp. 14, 15 | 0.61 | attention figures: 108 single rotated words, a caption upright |
| `arxiv-attention` p13 | 0.47 | the same |
| `zp-lebenslauf` p3 | 0.34 | rotated labels beside upright text |
| all other 127 pages with rotated words | at most 0.24 | labels of charts, side labels, column heads |

On the six pages all rotated words run the same way (turned counter-clockwise, read from the bottom up). No page of the corpora is turned clockwise throughout. Natively landscape pages (a page with `/Rotate`, or a wide media box, such as `bl-afp` p427) arrive upright from poppler and are not concerned.

### 2. What the turned page looks like to the stages

A spike outside the product code rewrote the six pages in the recorded `pdftohtml` XML (fragments made of the turned word boxes, width and height of the page swapped), turned the drawn rules that the reader asked for, and ran the real layout reader and the standard profile:

- Every page gives clean rows and runs; the reader asks for the drawn rules of all six by itself and finds a grid of amounts on each. Example of the rows of p30 (shape only): a bold line, a line of text, a large line, then rows of one label run and four value runs.
- Every page becomes: heading, table of 6 rows and 5 or 4 columns with every amount in its column, and one paragraph (the row of totals, see below). The printed pages 30 to 35 are assigned.
- `bin/corpus tables` on the two reference tables: 2/2 found, 0/2 shapes, exact rows 12/14, 7 missing numbers (the two rows of totals). Today: 0/2 found.
- The gaps between consecutive words of one `pdftotext` line are 0.12 to 0.23 heights on the six pages; the cells of a table row are separate `pdftotext` lines.

Calibration on upright text (all 137 pages of the four stores that have recorded word boxes, 143 234 pairs of consecutive words of one `pdftotext` line): `pdftohtml` holds two such words in one fragment up to a gap of about one height of the word box (99.9 % of the joined pairs lie below 0.99 heights, the largest at 1.36; justified text reaches 0.77), and the height of a fragment is the height of the word box (ratio 0.93 to 1.03, median 0.99). So fragments built from word boxes by the rule "join below one height" are what `pdftohtml` would have delivered.

### 3. Rules, graphic regions, images

- Drawn rules: axis-parallel lines in pixels of the page (`RuledLine`), read from the SVG of the page in sheet coordinates. Turned by plain geometry they gave the grid on every page.
- Graphic regions: none on the six pages. Their turn is the same geometry on a box (`VectorRegion`); it can only be tested on made-up input. `PdfLayout::withVectorRegions()` drops a region whose drawing height differs from the page height by more than 2 %, so a region of a turned page must be turned before that check.
- Images: none on the six pages. `PdfImage` holds no place on the page (page, pixel size, resolution, object id), so there is nothing to turn.

### What the spec of the part did not know

- **`pdftotext` writes soft hyphens (U+00AD), `pdftohtml` does not** (none in the whole recorded XML of the document, two in the word boxes of p30). With them two labels differ from the reference; without them 12/14 rows are exact.
- **The upright page number must not be turned to its true place.** On the sheet the number stands in the header, at the outer corner (top 20, left 43 or 564), exactly where the upright pages before and after have theirs. Three placements were run through the real pipeline (the builder check of this document repeated and extended the spike):
  - *Turned with the page.* The number lands in the right margin, at the top on pp. 30, 32, 34 and at the bottom on pp. 31, 33, 35. `PageNumberAnalysis` marks it on none of the six pages (wrong zone and side for the section); on five pages it is removed all the same, as the outermost row standing alone (`RunningRowFinder`), and the printed pages come from the section. On p30 it stands at the height of the bold first line, joins its row and stays in the text; the line is no heading.
  - *Turned, in a row of its own.* Kept apart only in `MeasuredRows`, the number is still not removed, because `TextFrameAnalysis` builds its own rows from the fragments. Kept apart in every row grouping, it is removed, but the bold first line of p30 is removed with it as `page-number`: a running row mark matches by height alone (`RunningRowMark`, `TextFrames`, `ZoneOfLine`). `bin/corpus losses` would not show that, since `page-number` counts as removed rightly.
  - *Kept at its place on the sheet* (same distance to the upper edge, same share of the width, above the turned text). `PageNumberAnalysis` marks all six pages as it marks their neighbours (header, left and right in turn), the number is removed as a page number, the first line of p30 is a heading, the printed pages are 30 to 35, and nothing else changes.
- **The row of totals stands in a drawn box of its own** below the table (one row, the column rules of the table go on in it). `AmountGridFinder` takes a box for a grid of amounts only when at least two columns hold two values each (`MIN_VALUES_IN_A_COLUMN_OF_VALUES`), unless it has 12 columns; a box of one row never does. So the box is a region of kind `Table` (pp. 30, 31) or `Single` (pp. 32 to 35), `AmountGridRows::appendTotalRow` (built for bl-afp p404, a box of more than 12 columns) is never asked, and the row is a paragraph. This is a weakness of the upright reading, not of the turn. The drawing holds the evidence on all six pages: the vertical rules of the box are second stretches of the grid's own column rules (the same x, a gap of about 30 px between the stretches), two horizontal rules close the box, it holds one line of text, and it stands 2.1 line heights below the last line of the table.
- **The table of the facing page is already out.** The 134 fragments of pp. 31, 33 and 35 outside the page edge are listed as `outside-the-page` by `9Ba`; none of them is among the rotated words.
- The header rows of the turned tables are not marked as header (see non-goals; part 21).

## Approaches

1. **Turn the page in the layout reader, before anything is measured (chosen).** Right after the narrow texts of the pages are known, a sideways page gets new fragments made of its turned words and its size swapped; the rules that the reader asks for are turned when they arrive; the layout remembers the turn so that graphic regions are turned too. Columns, rules, grids, rows, frames, page numbers and every stage work unchanged. Proved by the spike.
2. **Turn late, in a structure stage, from `StructureDraft::$rotatedWords`.** The stage would have to build rows, columns, cell regions and grids a second time, all of which live in the layout reader. Rejected: it doubles the reading and the two would drift apart.
3. **Let poppler deliver the page upright.** No poppler tool turns a page (`pdftohtml` and `pdftocairo` have no such option); `pdftotext -layout` turns it but gives plain text without geometry, which contradicts the decision that the page goes through the whole pipeline. A further program (qpdf) would be a new dependency. Rejected.

The owner agreed to approach 1 on 2026-12-23: the page is turned first and then takes the same way as an upright page, with every reader, the table readers among them.

## Design

All new classes are `@internal` in `PdfReader\Layout`. The names below are proposals (rule A1); the builder may choose better ones.

### Which page is set sideways

A page is set sideways when at least **0.8** of its characters stand in rotated words that run the same way (`MIN_SHARE_OF_TEXT_SET_SIDEWAYS`). Counted are the characters of the rotated words of the page (`NarrowTextOfPage::$rotatedWords`, which hold no text outside the page) and the characters of the upright fragments that the page would read (not those left out as drawn twice, outside the page, squeezed or unreadably small); white space is not counted. The bound is the middle of the measured gap (0.61 below, 0.99 above). The direction of the page is that of these words.

Not turned:

- a page without word boxes (a shortfall of `9Ba`): it has no rotated words; it is read as today and reported as today;
- a page below the bound, whatever it holds. In particular a sheet with upright body text and a sideways table is not turned (non-goal).

Known and accepted (no case in the corpora, see "Open points"): a page whose only text is one rotated side label is turned and the label is read as a line of text; a full-page figure whose rotated labels outweigh an upright caption nine to one is turned. In both cases no word is lost, because the upright rest is kept (below).

### The turn

A sheet of width W and height H becomes a page of width H and height W. A point (x, y) of the sheet goes to:

- text turned counter-clockwise (`TextDirection::QuarterTurnLeft`, read from the bottom up): x' = H − y, y' = x;
- text turned clockwise (`QuarterTurnRight`, read from the top down): x' = y, y' = W − x.

A box is turned by its corners. A small value object (proposal: `PageTurn`, made of the direction and the size of the sheet) is the one place of this geometry; it turns a box, a `RuledLine` (a horizontal rule becomes a vertical one and the reverse), a `PageRules` (its lines, its graphics, its page height becomes W) and a `VectorRegion` (its box, its page height becomes W).

### Fragments from the rotated words

The turned page gets one `TextFragment` per run of words that `pdftohtml` would have written as one text:

- The words of one rotated line (`RotatedWord::$lineIndex`), in reading order, are joined while the gap along the line to the word before is below **1.0** times the thickness of that word's box (its extent across the line) and both have the same style (font size, bold, italic). Otherwise a new fragment starts. The bound is `pdftohtml`'s own (measured above).
- The text of a fragment is its words joined by single spaces. Soft hyphens (U+00AD) are removed; a word that holds nothing else vanishes.
- The box of a fragment is the box around its words, turned. Its height is therefore the thickness of the words, which equals the height `pdftohtml` gives upright text.
- Font size, bold and italic come from the `RotatedWordStyle`. A word without a style (none on the six pages) takes the style of the nearest word of its line that has one, else the most frequent style of the rotated words of the page.
- A fragment that another fragment of the same rotated line follows (the cut at a change of style) has `spaceAfter` true, as `pdftohtml` writes the space at such a joint (190 of 192 joints on the upright pages of the document). Otherwise `PopplerXmlLayoutReader::touch()` would write the two together when they stand less than 2 px apart; on pp. 34 and 35 four such joints each are 2.6 to 2.7 px apart. Every other `spaceBefore` and `spaceAfter` is false. The raw text of the fragment (for `FusedCells` and `DigitWidths`) is its text.
- Words of the other direction than that of the page (none in the corpora) are not turned into fragments; they stay out and stay listed as `rotated`.
- A rotated line whose words upright fragments of the page cover is not turned into fragments: its text is read as upright text already (the made-up case of two upright words above each other with equal edges, open point of `9Ba`).

The fragments of a turned page are ordered as rows from top to bottom, left to right within a row, since later code relies on a document order close to reading order; `MeasuredRows` builds the real rows.

### The upright text of the sheet

What stands upright on a sheet set sideways is the furniture of the sheet (on the six pages: the page number in its header). It is kept, and it **keeps its place on the sheet instead of being turned**: header stays header, footer stays footer.

- An upright fragment whose middle lies in the upper half of the sheet goes above the turned text, at the distance to the upper edge that it has on the sheet. If it would reach into the turned text there, all upright fragments of the upper half are moved up together, by one offset, until the lowest of them ends above the first turned line with a gap of half its height; their order among each other stays.
- A fragment of the lower half goes below the turned text in the same way, measured from the lower edge.
- Across, the middle of a fragment keeps its share of the width (x / W of the sheet becomes the same share of H).
- It keeps its text, its style and its own width and height (it stays an upright fragment, no tall narrow box).

Why not turned to its true place, and why not dropped: see "Measured". Turned, it stands beside the turned text, and every measure of page furniture goes by the height on the page (zones, running rows); kept on its sheet place, the page number reaches `PageNumberAnalysis` and `PageNumberRemover` exactly as on an upright page, with no change to these analyses. Kept at all, no word is lost on a page turned by mistake.

Required outcome on the six pages: `PageNumberAnalysis` marks the number on each of them, it is removed as a page number, the first line of p30 is a heading and is not removed, and the printed pages are 30 to 35.

Left to the builder, with a made-up test: a sheet whose turned text leaves no room above or below for the upright rest (it must still not join a turned row, and no word may be lost), and a wide sheet turned into a narrower page, where two upright fragments side by side could touch.

### Rules, graphic regions, images

- **Rules.** The closure `$readRules` of `PopplerXmlLayoutReader::read()` keeps answering in sheet coordinates (callers do not change: `PdfConverter`, the corpus worker, the workers of projects). The reader turns the `PageRules` of its turned pages as soon as they arrive, in both calls (the candidate pages and the pages after a grid). A turned page is a candidate by the usual analyses, which run on the turned fragments.
- **Graphic regions.** `PdfLayout` gets a property with the turns of its pages by page index (proposal: `$pageTurns`, `@internal`, last constructor parameter, carried by every `with…` method). `withoutTheContentOfPages()` keeps the turn of an emptied page: the page keeps its turned size and its vector regions, and `PdfConverter` empties scan pages before it adds the regions. `withVectorRegions()` turns the regions of a turned page. Callers do not change.
- **Scale.** A drawing at another scale than its sheet is dropped as today. The three existing checks compare the page height of a drawing with the height of the page (2 %), so a turned `PageRules` or `VectorRegion` gets the page height `drawing height × sheet width ÷ sheet height`: the ratio of the drawing to the sheet is kept, and the checks work unchanged on the turned page (settled in the plan; a turned drawing with the plain sheet width as its height would pass every check).
- **Images.** Nothing to turn (no place on the page). `withImages()` is unchanged.

### List of removed text, rotated words, shortfalls

- The rotated words that became fragments are read: they leave `PdfLayout::$rotatedWords` of their page, and no `rotated` entry is written for their lines.
- Every other entry of the page is written as today: the fragments outside the page (`outside-the-page`, the table of the facing page among them), drawn twice, squeezed, unreadably small; words of the other direction stay `rotated`.
- The checks that the reader runs on the fragments of a page (outside the page, a tab cut by the page edge, unreadably small, drawn twice, written twice, fused cells) run on the turned fragments with the turned size of the page, as on any page.

### Where it happens

In `PopplerXmlLayoutReader::read()`, between `findNarrowTexts()` and `selectReadableFragments()`: a new step decides which pages are set sideways (from the drawn page and its `NarrowTextOfPage`) and replaces their `DrawnPage` by the turned one. Two things follow from the code as it is: the share counts the upright fragments that the page would read, and which are drawn twice or written twice is only known inside `selectReadableFragmentsOfPage()`, so the sheet is selected once for the count; and `NarrowTextOfPage` answers by the fragment indexes of the sheet, writes the `rotated` entries and feeds `$rotatedWords`, so it is replaced together with the `DrawnPage` (the turned page keeps the reasons of the sheet's fragments that stay out, and no rotated words but those of the other direction). From there on the reader holds the turns by page index, uses them for the rules, and hands them to the `PdfLayout`. A fault while a page is turned (any `Throwable`) leaves that page as it was and adds a sentence to the problems that the conversion reports, in the way `9Ba` reports a page without word boxes (`ReportSentences`); such a fault is the same on every reading, so the document is cached.

`readFragments()` (used by the column and frame measures of the corpus worker) reads without word boxes and so without turns, as it reads without rotated words today. Whether the worker should pass the word boxes there is left to the builder; the measures `columns` and `frames` hold no sideways page.

### The row of totals in a box of its own

Independent of the turn, built and proved as its own task after the turn, with its own corpus comparison.

Goal: the one-row box right below a table read from a drawn grid, whose column rules go on those of the grid, is the last row of that table; its values stand under their columns.

Evidence that is required (all of it): a drawn box of exactly one line of text; the box follows the grid with no other item between; it stands within `MAX_GAP_BELOW_THE_TABLE_IN_LINE_HEIGHTS` of the last line of the table (as in `appendTotalRow`); the line holds at least two values (as today); and the vertical rules of the box stand where column borders of the grid above stand (the new evidence, which replaces the 12 columns that bl-afp p404 needed). A line of values below a table without a drawn box is never taken.

Where to build it (in `AmountGridFinder`, so that the box becomes a region that `appendTotalRow` is asked for, or in `AmountGridRows`) is left to the builder, after a measure.

Order of the task, each a gate:

1. Measure on the four corpora: every one-row box below a grid of amounts that the rule would take, listed by document and page.
2. Build it test first.
3. Compare the four corpora before and after and read **every** changed table beside its page. The gate of the owner: if one table gets worse and the rule cannot be narrowed by evidence of the drawing so that none does, the task is dropped, its code removed, and the row stays an open point in `docs/open-points.md`.

## Versions

Standard profile version 36, `CacheKey::FORMAT_VERSION` 43 (the reading changes). No public API changes: `PublicApiTest` stays green; the new property of `PdfLayout` is `@internal` like `$rotatedWords`. Schema stays 2.

## Tests

Test first. The sideways pages are private: no text of them enters this repository, so the fixtures are made-up pages (fragments, word boxes and rules written by hand in the tests, as `9Ba` did).

- Which page is set sideways: at the bound, below it, two directions on one page, a page without word boxes, a page of rotated labels with an upright caption (the shape of `arxiv-attention` p14: not turned).
- The geometry: a box, a horizontal and a vertical rule, a region, both directions; turning a page twice the same way and twice back gives the sheet again (a property that pins the formulas).
- Fragments: the join at the bound of one thickness, a change of style starts a fragment and leaves a space between the two (also when they stand less than 2 px apart), soft hyphens, a word without style, words of the other direction, a line covered by upright fragments.
- The upright rest: a number in the header of the sheet whose turned place would be the height of a turned line stands above the turned text, at its share of the width; one in the footer below; two upright lines keep their order; no room above. End to end through the layout reader and the standard profile on a made-up sideways page with a ruled table and a bold first line: the first line is a heading and is not removed, table with its cells, the number marked by `PageNumberAnalysis` and removed as a page number, printed page.
- Rules and regions: the reader turns what `$readRules` answers; `withVectorRegions()` turns the regions of a turned page and keeps those of other pages; a drawing of a turned page at another scale than its sheet is dropped; `withoutTheContentOfPages()` keeps the turn of an emptied page.
- A page turned clockwise (made-up), end to end.
- A fault in the turn: the page is read as today and the problem is reported.
- The row of totals: the box with matching column rules is the last row; a box whose rules do not match, a line of values without a box, and a box of two lines are not taken; each guard pinned by a test that fails without it.

## Proof

- `bin/corpus run develop HEAD` on the four stores (8, 166, 65, 8 documents). Expected after the turn: only `gav-personalverleih` differs. After the row of totals: every further difference is read beside its page.
- `bin/corpus losses` on the private store: the six `sideways-page` rows right (0/6 today); the other figures of the four stores unchanged. The measure counts a text removed as `page-number` as read, so it cannot show a line removed with the number: the list of removed text of the six pages is read, and it holds the page number and nothing else of the turned text.
- `bin/corpus tables` with the two reference tables: 2/2 found; after the row of totals 2/2 shapes and 14/14 exact rows (12/14 without it).
- The figures of tables, cells, ruled tables, columns, pages and frames of the library corpus and of bs-docs unchanged by the turn; after the row of totals the table figures may only rise.
- The six pages are read beside their rendered pages (`pdftocairo`), block for block, and the HTML of two of them is looked at in a browser.
- `composer check` green.
- The word check of the conversion (`tools/check-reading-report.php`) agrees with the words files on the private store.

Commands: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, section "How to run it".

## Left to the builder

- Names and the cut into classes (a finder of sideways pages, the turn, the builder of fragments).
- The cases without room for the upright rest (see there).
- The order in which the fragments of a turned page are stored.
- Where the row of totals is built.
- Whether `readFragments()` and the measures of the corpus worker take the turns.
- The split into tasks `9Bb.alpha`, `9Bb.beta`, ... of the plan; the row of totals is the last task.

## Open points that this step leaves (to add to `docs/open-points.md` at its end)

- `9Bc`: a sheet with upright body text and a sideways table or block is not turned (no case in the corpora).
- A page whose only text is one rotated side label, and a full-page figure whose rotated labels far outweigh its upright caption, are turned (no case; no word is lost).
- The bound of 0.8 rests on six pages of one document.
- The header rows of the turned wage tables are not marked as header rows: part 21 (already in `docs/open-points.md`).
- Before the next release: on the poppler of the host (20.11) the word boxes of the sideways pages must give the same fragments (already an open point of `9Ba`).

## Changed during the build

The text above is the design as approved. Where the code differs, this section counts (details: "Result" of `docs/superpowers/plans/2026-12-23-part-9bb-sideways-pages.md`).

- **Space at a cut** ("Fragments from the rotated words"): a turned fragment has `spaceAfter` true only when it is cut from the next one by a change of style alone (the gap is below the join bound), not at every cut; a cut by distance sets no flag.
- **The upright rest**: fragments of one sheet row keep a gap and stay on the page, fragments written together move as one block, and a half that would reach into the turned text also tries the other side and the free band between the turned text and the other half. Upright text that stays inside the turned text gets space flags and is a run of its own.
- **Where the upright rest is judged** ("List of removed text"): on the sheet only. The checks of the turned page see the turned text alone, and the placed upright fragments are merged in afterwards.
- **Row of totals**: taken only below a real grid (more than one row), and a box of nothing but years is refused.
- **Text outside the page** ("Which page is set sideways"): that the rotated words hold none was measured, the code does not make sure of it. Words with boxes beyond the edge stay out of the turned page, but they count into the share of the sheet.
