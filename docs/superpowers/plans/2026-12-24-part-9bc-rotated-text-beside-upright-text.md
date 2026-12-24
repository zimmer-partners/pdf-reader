# Step 9Bc: Rotated Text Beside Upright Text Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** On a page that stands upright, margin furniture and watermarks leave the text with a rightful reason, a rotated label at a graphic stays out as a counted loss, and every other rotated label is read as a margin note.

**Architecture:** The layout reader decides furniture and watermarks from the fragments of pdftohtml (five furniture rules in one class that also names the pages asked for word boxes; the font colour of a fragment is kept for the watermark rule). The rotated words of upright pages are handed on unlisted; a new stage after `VectorFigureStage` groups them into labels, leaves out those at a graphic or in a row of labels and places the others as margin notes with the placing shared with `MarginGlossExtractor`. An end step lists as `rotated` whatever no stage took.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-24-part-9bc-rotated-text-beside-upright-text-design.md` (read it whole; its section "Measured" holds the evidence for every rule below). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Steps before: `docs/session-notes/2026-12-23-part-9ba-rotated-text-geometry.md`, `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md`.

## Global Constraints

- Branch `feature/rotated-text-beside-upright-text` (`git flow feature start rotated-text-beside-upright-text`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are named `9Bc.alpha`, `9Bc.beta`, ...; their points are plain numbers, always named with their task ("`9Bc.beta`, point 3").
- Test first. Every guard is pinned: its test fails when the guard is removed (check by removing it once).
- The watermark samples and the sideways pages are private: nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository, no text, no fixture; tests use made-up pages, and what is printed about the private pages is numbers and shapes only.
- Every new class is `@internal`; the public API does not change (`tests/Unit/PublicApiTest.php` stays green without an edit to its list). Schema 2.
- Thresholds are named constants with a docblock that says where they were measured (spec, "Measured"); no words of a language in the code.
- A sheet set sideways is read exactly as after `9Bb`: nothing of this plan touches a turned page or a sheet that could not be turned, except the watermark rule.
- A stage only appends to the list of removed text (`StageTrace` refuses any other).
- The names of classes and methods below are the interfaces between the tasks; inside a class the builder is free.
- Implementation by Opus subagents (`medium`; `high` for `9Bc.delta`, `9Bc.eta` and `9Bc.theta`), review of each task and of the branch by Fable (`high`); no forks.
- `composer check` (it runs the integration tests) is green at the end of every task.
- Corpus commands for the four stores: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"; `php bin/corpus run A B` takes the same `--corpus`, `--store`, `--manifest` options. Scratch scripts and rendered pages go to the scratchpad of the session, never into the repository.

## Review Focus

1. A document of one page with a rotated label in its outer margin (an arXiv stamp on a one-page PDF): it is no furniture ("every page of a document of two pages" does not hold for one page) and is read. Test in `9Bc.alpha`.
2. A page asked for word boxes whose boxes are missing, with a side tab and another rotated text: the tab is listed as `margin-furniture` from the fragments alone, the other text as `rotated` as today, the page has no rotated words, the shortfall is reported as today. Test in `9Bc.beta`.
3. A page whose only text is a watermark, and a page without any text: no division by zero for the body size; the lone watermark stays unless the document has the watermark elsewhere. Test in `9Bc.gamma`.
4. A page with much rotated text and little upright text (the shape of `arxiv-attention` p14) after the reader stops listing its rotated lines: it is still no scan page. Test in `9Bc.delta`.
5. A rotated label on a page without any upright item, and a rotated word without a style: the note is placed (before the first item of a later page, else at the end), no exception. Test in `9Bc.eta`.

## File Structure

- `src/Layout/` new: `MarginFurniture.php` (the five rules), `Watermarks.php` (the watermark rule). Modified: `RotatedTextPages.php`, `RotatedTextOfPage.php`, `RotatedTextMatcher.php`, `NarrowTextOfPage.php`, `ReadablePage.php`, `DrawnPage.php`, `PopplerXmlLayoutReader.php`, `PdfLayout.php`.
- `src/Completeness/`: `RemovalReason.php` (two reasons), `ScanPages.php`.
- `src/Structure/` new: `UnreadRotatedText.php` (the end step), `RotatedLabel.php`, `RotatedLabelFinder.php`, `RotatedLabelVerdict.php`, `RotatedLabelReader.php` (the stage), `MarginNotePlacing.php`. Modified: `StructureDraft.php`, `DocumentStructurer.php`, `MarginGlossExtractor.php`, `VectorFigureStage.php`.
- `src/Corpus/WordMeasure.php`, `src/Profile/Profile.php`, `src/Cache/CacheKey.php`, `README.md`.
- Tests beside each class under `tests/Unit/`; real pages under `tests/fixtures/` with their source in `tests/fixtures/SOURCES.md`.

---

### Task 9Bc.alpha: The five rules of margin furniture

**Files:** Create `src/Layout/MarginFurniture.php`, `tests/Unit/Layout/MarginFurnitureTest.php`. Modify `src/Completeness/RemovalReason.php` (and its test), `src/Layout/RotatedTextPages.php`, `tests/Unit/Layout/RotatedTextPagesTest.php`.

**Interfaces:**
- Consumes: `PageFragments`, `TextFragment::isFarTooNarrow()`, `PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT`.
- Produces: `RemovalReason::MarginFurniture = 'margin-furniture'` and `RemovalReason::Watermark = 'watermark'`, both with `isLoss() === false`. `MarginFurniture::find(array $pages): self` (`list<PageFragments>`, all pages of the document with all their fragments) and `reasonsOfPage(int $pageIndex): array` (`array<int, RemovalReason>` by the index of the fragment in `PageFragments::$fragments`; `MarginFurniture` for rules 1 to 4, `PageNumber` for rule 5). `RotatedTextPages::find(array $pages, ?MarginFurniture $furniture = null): array` asks a page when one of its readable narrow fragments has no reason.

Spec, "Margin furniture". Only a far too narrow, readable fragment inside the page and in the outer margin (the two constants of `RotatedTextPages` move here with their docblocks) can be furniture. Rule 1: same text, `left` and `top` on at least 3 pages. Rule 2: the document has exactly 2 pages and the text stands at the same place on both. Rule 3: the text of furniture by rule 1 or 2, anywhere in the outer margin. Rule 4: the same `left` as a piece of furniture by rule 1 or 2 of the document, with its font size and weight. Rule 5: only digits, and the outer margins of the pages before and after hold narrow fragments with the numbers before and after it, in a run of at least 3 pages (`MIN_PAGES_OF_A_RUN_OF_NUMBERS = 3`); the place may differ from page to page (bl-afp pp. 405 to 436 alternate between x 14 and 20).

- [ ] 1. Failing tests on made-up fragments (page 900 wide), one per rule and per guard: rule 1 on 3 pages, none on 2 pages of a document of 5; rule 2 on a document of 2 pages, none on a document of 1 page (Review Focus 1) and none when only one of the two pages has it; rule 3 (a tab 6 px off its place on one page); rule 4 (a tab «2» on one page at `left` 884, size 10 bold, where tabs «1» stand at 884 on 3 pages; none in another size; none at another `left`); rule 5 (numbers 5, 6, 7 on three pages at alternating places are `PageNumber`; a lone number is none; 5, 7, 9 are none; a number with a letter is none); a fragment in the middle of the page is none by any rule; a fragment wide enough for its letters is none; the two labels of the shape of 25.0711.01 (each text at one place on 2 pages of 20) are none.
- [ ] 2. `vendor/bin/phpunit tests/Unit/Layout/MarginFurnitureTest.php`, expected red; implement; green.
- [ ] 3. `RotatedTextPages::find` uses `MarginFurniture` (built by itself when none is passed); its tests: a page whose only narrow text is furniture by rule 3, 4 or 5 is not asked; the existing tests stay green. Reasons: failing test for the two new cases and `isLoss()`, implement.
- [ ] 4. `composer check`; commit `Feat: name margin furniture by five rules`.

### Task 9Bc.beta: The reader removes margin furniture

**Files:** Modify `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/NarrowTextOfPage.php`, `src/Layout/RotatedTextOfPage.php`, `src/Layout/RotatedTextMatcher.php`; tests in `tests/Unit/Layout/PopplerXmlLayoutReaderRotatedTextTest.php`, `PopplerXmlLayoutReaderSidewaysTest.php`, `RotatedTextMatcherTest.php`.

**Interfaces:**
- Consumes: `MarginFurniture::find()`, `reasonsOfPage()`, `RotatedTextPages::find($pages, $furniture)`.
- Produces: `RotatedTextOfPage::$lineIndexesOfFragments` (`array<int, list<int>>`: for a narrow fragment that is a piece of rotated lines, the `lineIndex` of each; by the index among the narrow fragments). `NarrowTextOfPage::withMarginFurniture(array $reasonsByFragmentIndex): self` (`array<int, RemovalReason>` by the index on the page): these fragments get their reason and are no pieces of rotated lines any more; a rotated line all of whose fragments are furniture leaves `$rotatedWords`.

The reader finds the furniture once per document and uses the same object for the choice of pages. Furniture is applied only to a page that is not turned and has no `reasonNotTurned`, after the turn is decided: the simplest way is to decide the turns as today and to build the sheet again with `withMarginFurniture()` for the pages that stand as on their sheet and have furniture. A page without word boxes lists furniture with its reason instead of `rotated`.

- [ ] 1. Failing tests, reader level, made-up XML and word boxes: (a) a tab on 3 pages that are not asked: each page lists it as `margin-furniture`, not as `rotated`; (b) an asked page with a tab and a side label: the tab is listed as `margin-furniture` and is in no rotated word, the label's words are in `PdfLayout::$rotatedWords`; (c) a turned number run 5, 6, 7 is listed as `page-number`; (d) with `MadeUpSidewaysSheet`: three sideways sheets with a rotated running header at one place are turned with the header in their text, and nothing is listed as `margin-furniture` on them; (e) Review Focus 2.
- [ ] 2. Red; implement; green. `composer check`; commit `Feat: remove margin furniture by its rules in the layout reader`.
- [ ] 3. Gate: `php bin/corpus run develop HEAD` on the four stores: 0 documents changed (furniture was out before, as `rotated`). `php bin/corpus losses` on the four stores: margin furniture 8/8, every other figure as before (spec, "Measured" and the figures in `docs/open-points.md`). Check by a scratch script over `NarrowFragments::readPages` that no narrow margin fragment of bl-afp, bs-budget, us-a and us-b is left without a reason, and that the labels of 25.0711.01 pp. 17 to 20 have none. Report the figures.

### Task 9Bc.gamma: Watermarks

**Files:** Create `src/Layout/Watermarks.php`, `tests/Unit/Layout/WatermarksTest.php`. Modify `src/Layout/DrawnPage.php`, `src/Layout/PopplerXmlLayoutReader.php`; tests in `tests/Unit/Layout/PopplerXmlLayoutReaderRemovedTextTest.php`.

**Interfaces:**
- Produces: `DrawnPage::$fontColours` (`list<?string>`, the `color` of the `fontspec` of each fragment as pdftohtml writes it, `#rrggbb`, null without one; at the same indexes as `$rawTexts`). `Watermarks::findIndexes(array $pages): array` (`list<DrawnPage>` in, `array<int, array<int, true>>` out: page index, then the indexes of the fragments that are watermarks).

Spec, "Watermarks". Brightness is `(0.299 R + 0.587 G + 0.114 B) / 255`. Constants, each with the measure of section 2 in its docblock: `MIN_SIZE_AGAINST_THE_BODY = 4.0` (gap 3.5 to 4.8), `MIN_BRIGHTNESS = 0.67` (gap 0.59 to 0.75), `MAX_BRIGHTNESS = 0.95` (white is 1.0, the palest watermark 0.84). The body size of a page is the font size with the most characters among its fragments that are not far too narrow. "Over it": a fragment of a smaller font size whose box overlaps the box of the candidate. The second rule: a fragment with the first two signs and nothing over it is a watermark when a watermark by the full rule with the same text and font size stands on another page. The reader leaves a watermark out in `leaveOutUnreadableFragments()` with `RemovalReason::Watermark`, one entry per fragment, on every page (a turned one too).

- [ ] 1. Failing tests of `Watermarks` on made-up pages (body size 12): a level word of size 60, colour `#d5d5d5`, two body lines across it; the same slanted in one piece; five rising pieces of size 60, each with a line over it, all five found; a dark heading (`#707070`, brightness 0.44) of size 60 with a caption over it stays; a white heading over a line stays; a pale word of size 30 (2.5 times) stays; a pale word of size 60 with nothing over it stays, and is found when the same word and size is a watermark on another page; a fragment without a colour stays; Review Focus 3.
- [ ] 2. Red; implement `Watermarks` and the colour in `readPage()`; green.
- [ ] 3. Failing reader test: the watermark is in no line of the page and is listed as `watermark`; the lines across it are whole. Red, implement, green. `composer check`; commit `Feat: leave watermarks set as text out of the document`.
- [ ] 4. Gate: `php bin/corpus run develop HEAD` on the library, general and bs-docs stores: 0 documents changed by this task. On the private store: only the three watermark documents change; a scratch script checks for the 13 watermark pages that every `watermark` entry of the words file is absent from the blocks of its page and prints counts only. `php bin/corpus losses` on the private store: watermarks 6/6.
- [ ] 5. If the six slanted pages are not right because the one- and two-letter pieces of pdftotext are not matched to the entry: do not change the word measure. Report how many words per page stay unmatched and of what shape (numbers only), and stop for the owner.

### Task 9Bc.delta: Who lists rotated text

**Files:** Create `src/Structure/UnreadRotatedText.php`, `tests/Unit/Structure/UnreadRotatedTextTest.php`. Modify `src/Layout/RotatedWord.php`, `src/Layout/NarrowTextOfPage.php`, `src/Layout/PdfLayout.php`, `src/Layout/ReadablePage.php`, `src/Layout/PopplerXmlLayoutReader.php`, `src/Structure/StructureDraft.php`, `src/Structure/DocumentStructurer.php`, `src/Completeness/ScanPages.php`, `src/Corpus/WordMeasure.php`, and their tests.

**Interfaces:**
- Produces: `PdfLayout::rotatedWordsOfUprightPages(): array` (`array<int, non-empty-list<RotatedWord>>`: `$rotatedWords` without the pages in `$pageTurns` and `$pagesNotTurned`). `StructureDraft::$rotatedWords` holds exactly these; `StructureDraft::withRotatedWords(array $rotatedWords): self`. `UnreadRotatedText::apply(StructureDraft $draft): StructureDraft` appends one `RemovedText` with `RemovalReason::Rotated` per rotated line left in the draft (the words of the line joined by a space, PDF page = page index + 1, pages ascending, lines in the order of the words) and returns the draft without rotated words. `RotatedWord::textsOfLines(array $words): array` (static; `list<RotatedWord>` in, `list<string>` out, one text per `lineIndex` in the order of the words, the words joined by a space) is the one place that joins the words of a line; `NarrowTextOfPage::textsOfRotatedLines()` uses it.

Spec, "The list of removed text". The reader no longer lists the rotated lines of a page that stands as on its sheet; it still lists them on a turned page (what the turn left out) and on a sheet that could not be turned, and it still lists narrow text without rotated words (`unplacedFragmentIndexes`, a page without word boxes). `DocumentStructurer::structureWithRemovedTexts()` applies `UnreadRotatedText` after the last stage. `WordMeasure::wordsOfTheLayoutPath()` appends an `UnreadRotatedText` to the stages it traces when the class exists in the git state it measures (`class_exists`), so the words file of the worker holds the same entries. `ScanPages::find()` adds the characters of `rotatedWordsOfUprightPages()` of a page to the characters of the layout.

- [ ] 1. Failing tests: `UnreadRotatedText` (two lines on one page and one on another give three entries in order; a draft without rotated words is returned as it is); the reader (an upright page with a side label lists no `rotated` entry for it and has its words; a turned page and a sheet not turned list as today); `fromLayout` (the words of a turned page are not in the draft); `DocumentStructurer` with a chain of no stages lists the label as `rotated` (a profile without the stage loses nothing unlisted); `ScanPages` (Review Focus 4: a page with 20 upright characters and 400 rotated ones, pdftotext 420, is no scan page).
- [ ] 2. Red; implement; green. `composer check`; commit `Refactor: list unread rotated text at the end of the structuring`.
- [ ] 3. Gate (the document and the counts must not move): `php bin/corpus run` against the commit of `9Bc.gamma` on the four stores: 0 documents changed; `php bin/corpus losses` on the four stores equal to `9Bc.gamma`; `php tools/check-reading-report.php` on the four stores: 0 documents differ from the words files. In the words file of `arxiv-attention`, check that the rotated words of pp. 14 and 15 are counted with the reason `rotated` and not as lost without a reason; if the account of the steps needs a change of the measure for that, report before changing it.

### Task 9Bc.epsilon: Labels of rotated words

**Files:** Create `src/Structure/RotatedLabel.php`, `src/Structure/RotatedLabelFinder.php`, `tests/Unit/Structure/RotatedLabelFinderTest.php`.

**Interfaces:**
- Consumes: `RotatedWord`, `RotatedWord::textsOfLines()`, `TextDirection`, `LineJoiner`.
- Produces: `final readonly class RotatedLabel { public function __construct(public int $pageIndex, public string $text, public float $left, public float $top, public float $right, public float $bottom, public TextDirection $direction, public float $letterHeight, public array $textsOfLines) }` (`letterHeight`: the median thickness of its lines across their run; `textsOfLines`: `non-empty-list<string>`, one per rotated line, as `RotatedWord::textsOfLines()` gives them). `new RotatedLabelFinder(LineJoiner $lineJoiner)->findOnPage(int $pageIndex, array $rotatedWords): array` (`list<RotatedWord>` in, `list<RotatedLabel>` out, top to bottom, then left to right).

Spec, "Labels". Lines are the words of one `lineIndex`. Two lines of the same direction belong to one label when the gap between their boxes across the run is at most one letter height (`MAX_GAP_BETWEEN_LINES_IN_LETTER_HEIGHTS = 1.0`) and their extents along the run overlap. Reading order of the lines: left to right for `QuarterTurnLeft` (the text runs upwards), right to left for `QuarterTurnRight`. The text is the lines joined with `LineJoiner` as `MarginGlossFinder` joins the lines of a gloss (a hyphenated word is closed).

- [ ] 1. Failing tests: one line is one label with its box; two touching lines of each direction are one label with the text in the right order (w9 p1 has the shape: two lines turned left); two lines 3 letter heights apart are two labels; two lines side by side of opposite directions are two; two lines one above the other on the same base line (no overlap along the run) are two; a word hyphenated at the end of a line is joined; words without a style work.
- [ ] 2. Red; implement; green. `composer check`; commit `Feat: group rotated words into labels`.

### Task 9Bc.zeta: The placing of margin notes is shared

**Files:** Create `src/Structure/MarginNotePlacing.php`, `tests/Unit/Structure/MarginNotePlacingTest.php`. Modify `src/Structure/MarginGlossExtractor.php`.

**Interfaces:**
- Produces: `MarginNotePlacing::findParagraphStart(int $position, array $starts): int` (`array<int, true>` the positions that start a paragraph; the nearest start at or before the position, else the position), `MarginNotePlacing::noteAt(FlowItem $item, string $text): FlowItem` (a `TextBlock::MARGIN_NOTE` block with page index, page height and printed page of the item), `MarginNotePlacing::insert(array $itemsByPosition, array $notesBefore, array $notesAfter = []): array` (`array<int, FlowItem>` the items by position, holes allowed; `array<int, list<FlowItem>>` the notes by position; the flow as a list).

- [ ] 1. Failing tests of the three methods (a start two lines above; no start gives the position; notes before and after one position keep their order; a hole in the items is skipped but its notes stay).
- [ ] 2. Red; implement; `MarginGlossExtractor` uses the three methods and loses its own copies; its tests (`MarginGlossExtractorTest`, `MarginGlossGuardsTest`, `MarginGlossExtractorRealPagesTest`) stay green unchanged.
- [ ] 3. `composer check`; `php bin/corpus run` against the commit of `9Bc.delta` on the four stores: 0 documents changed. Commit `Refactor: share the placing of margin notes`.

### Task 9Bc.eta: The stage that reads rotated labels

**Files:** Create `src/Structure/RotatedLabelVerdict.php`, `src/Structure/RotatedLabelReader.php`, `tests/Unit/Structure/RotatedLabelReaderTest.php`, `tests/Unit/Structure/RotatedLabelGuardsTest.php`. Modify `src/Structure/VectorFigureStage.php`, `src/Structure/StructureDraft.php`, their tests.

**Interfaces:**
- Consumes: `RotatedLabelFinder`, `RotatedLabel`, `MarginNotePlacing`, `StructureDraft::withRotatedWords()`, `withAddedRemovedTexts()`, `FlowItem::bounds()`, `ParagraphStarts::find()` as `ParagraphBuilder::apply()` calls it.
- Produces: `StructureDraft::$acceptedGraphics` (`list<VectorRegion>`, last constructor parameter) with `withAcceptedGraphics(array $regions): self`; `VectorFigureStage` writes there every region it takes as a graphic: vector regions with and without text, and raster regions, each after its two refusals (decoration of a table, table of values). `enum RotatedLabelVerdict { InsideAGraphic; WithoutALetter; InARowOfLabels; BesideAGraphic; Read; }`. `final class RotatedLabelReader implements OrderedStage` with `__construct(LineJoiner $lineJoiner)`, `runsAfter(): [VectorFigureStage::class]`, `runsBefore(): [ListDetector::class, ParagraphBuilder::class]`, `judge(StructureDraft $draft): array` (`list<array{RotatedLabel, RotatedLabelVerdict}>`, `@internal`, used by `apply()`, the tests and the measure of `9Bc.theta`) and `apply()`.

Spec, "Rotated labels". The verdicts in this order, constants with their measure (section 3) in the docblock:

1. `InsideAGraphic`: at least `MIN_SHARE_OF_A_LABEL_INSIDE_A_GRAPHIC = 0.5` of the box of the label lies inside one accepted graphic of its page.
2. `WithoutALetter`: the text holds no `\p{L}`.
3. `InARowOfLabels`: the label has `MIN_LINES_OF_A_STACK = 3` lines or more, or another label of the page (whatever its verdict) starts or ends at the same height within `0.5` letter heights and stands no further away than `MAX_DISTANCE_IN_A_ROW_IN_LETTER_HEIGHTS = 12.0` (gap 6 to 32).
4. `BesideAGraphic`: the label is not in the margin and stands no further than `MAX_DISTANCE_BESIDE_A_GRAPHIC_IN_LETTER_HEIGHTS = 5.0` (gap 3.5 to 7.9) from an accepted graphic that is not `rasterOnly`.
5. `Read`.

In the margin: the label lies wholly left of the 5th percentile of the left edges, or wholly right of the 95th percentile of the right edges, of the bounds of the items of its page (`9Bc.theta` measures this again). A page without items has no margin.

`apply()`: every label that is not `Read` gives one `rotated` entry per text of `textsOfLines`; a `Read` label becomes a note. Its place: among the items of its page whose bounds hold the height `top` of the label, the horizontally nearest; a line item puts the note before the paragraph that holds it (`MarginNotePlacing::findParagraphStart` on the starts of `ParagraphStarts::find`), any block puts it before that block. Without such an item: before the first item of the page that begins below `top`, else after the last item of the page, and on a page without items before the first item of a later page, else at the end of the flow. Notes at one place stand top to bottom, then left to right. The draft comes back without rotated words.

- [ ] 1. Failing test of `VectorFigureStage`: the accepted graphics of a page with a chart (with text), a drawing without text, a photo (raster) and a table with a tinted header are the first three.
- [ ] 2. Failing tests of `judge()` on made-up drafts, one per verdict and per guard (`RotatedLabelGuardsTest`): 60 % inside a graphic and 40 % inside; digits only; a stack of three lines; two labels starting at the same height 6 letter heights apart and 40 apart; two labels ending at the same height; beside a vector graphic at 3 and at 9 letter heights inside the body; the same at 1 letter height in the margin is `Read`; beside a raster image at 1 letter height is `Read`; a decoration of a table is no graphic; a draft without accepted graphics reads the label.
- [ ] 3. Failing tests of `apply()` (`RotatedLabelReaderTest`): a note at the height of the third line of a paragraph stands before the paragraph and the paragraph's lines are unchanged; between two lines; at the height of a table block: before the table, and the draft holds the table as without the label; at the height of a heading block; two notes at one paragraph in order; a page without items at the label's height; Review Focus 5; a label left out is listed once per line and a read one not at all; the entries of the draft before are still the first entries after; the draft has no rotated words after.
- [ ] 4. Red; implement; green. The stage is not yet part of `Profile::standard()`. `composer check`; commit `Feat: read rotated labels as margin notes`.

### Task 9Bc.theta: Measure again, real pages, the standard profile

**Files:** Modify `src/Structure/RotatedLabelReader.php` (bounds and docblocks only, if the measure moves one), `src/Profile/Profile.php`, `tests/Unit/Profile/StandardProfileOrderTest.php`, `README.md` (section "Margin notes"). Create fixtures under `tests/fixtures/layout/`, `tests/fixtures/word-boxes/`, `tests/fixtures/svg/` with their sources in `tests/fixtures/SOURCES.md`, and `tests/Unit/Structure/RotatedLabelReaderRealPagesTest.php`.

This task has a gate of the owner; stop and report there.

- [ ] 1. **Measure.** A scratch script over the four stores: read each document as the corpus worker does, run the standard stages up to `VectorFigureStage`, call `RotatedLabelReader::judge()`. Print per store the number of labels per verdict, and for the public stores every `Read` label (document, page, text) and every label whose verdict differs from section 3 of the spec (the table and the list of the 30 notes there); for the private store numbers only.
- [ ] 2. **Gate.** Expected: the 30 notes of section 3 are `Read` (arXiv stamps, w9 p1, six credits of newsletter-nhcf p6, twelve labels of 25.0711.01 pp. 17 to 20, the axis titles of arxiv-resnet pp. 1 and 8, de-kindergeld-form p1, six source lines of bl-afp), no label inside or beside a chart of bl-afp, bs-budget, bs-fkom, zp-lebenslauf or arxiv-attention is `Read`, and no turned column head of bl-afp is `Read`. A bound may be moved inside its measured gap. If a kind of label changes sides and no bound inside its gap repairs it (labels of charts read, section labels not read, heads of bl-afp read), report the list and stop for the owner. Write the figures into the section "Result" of this plan.
- [ ] 3. Fixtures of real public pages, each one page cut out of the recorded poppler output as the existing fixtures are (see `SOURCES.md`), each file under 1 MB: w9 p1, arxiv-attention p1, 25.0711.01 p17, newsletter-nhcf p6, bl-afp p18, bl-afp p137. Failing tests through the reader and the stages of the standard profile with the new stage: the note of w9 p1 is one note of two lines before the block at its height; the stamp of arxiv-attention p1; the three labels of 25.0711.01 p17 are three notes in their order; the six credits of newsletter-nhcf p6; on bl-afp p18 no note, the labels and the source line are listed as `rotated`; on bl-afp p137 no note and the heads listed as `rotated`. The tab of bl-afp p137 and the single tab of bs-budget p39 need the other pages of their documents and are proved on the corpus (`9Bc.beta`, point 3), not by a fixture.
- [ ] 4. `Profile::standard()` places `RotatedLabelReader` right after `VectorFigureStage`; `StandardProfileOrderTest` knows the stage; a pair with another stage that its constraints leave free is proved by a corpus run with the two swapped (0 documents changed on the four stores), as the test's docblock asks, or closed by a constraint; the tests of point 3 green. README, "Margin notes": two sentences (a rotated label beside the text is a margin note; a label at a graphic or in a row of labels stays out and is listed as `rotated`). `composer check`; commit `Feat: read rotated labels in the standard profile`.

### Task 9Bc.iota: Versions and proof

**Files:** Modify `src/Profile/Profile.php` (`STANDARD_VERSION` `'37'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 44), the tests that pin both; `tests/Corpus/general/losses.tsv` (the row of arxiv-resnet p1, point 3).

- [ ] 1. Raise both versions with their tests; `composer check`; commit `Chore: raise profile and cache format for 9Bc`.
- [ ] 2. `php bin/corpus run develop HEAD` on the four stores. Every changed document is read beside its rendered pages (`pdftocairo -png -r 110`): each note at its place, no table torn, no paragraph split, no word lost (the non-space characters of a changed document differ only by the text of the notes; check by script). Expected to change: w9, arxiv-attention, arxiv-resnet, newsletter-nhcf, de-kindergeld-form, bl-afp (general and library), 25.0711.01 (bs-docs), the three watermark documents (private). Any other changed document is a fault to fix or to report.
- [ ] 3. `php bin/corpus losses` on the four stores: margin furniture 8/8, side labels 5/5, watermarks 6/6, sideways pages 6/6, labels of graphics 11/11, not rotated 5/6. The row of arxiv-resnet p1 is judged again on the page: its two axis titles are read now (spec, "Known weaknesses"); correct the row and its note. bl-afp p137 and de-kindergeld-form p1 stay wrong (part 21).
- [ ] 4. `php bin/corpus tables`, `cells`, `columns`, `pages`, `frames` on the library corpus, the ruled tables of bs-docs and the two private reference tables: unchanged against the figures in `CLAUDE.md`. `php tools/check-reading-report.php` on the four stores: 0 documents differ.
- [ ] 5. Render the HTML of w9, 25.0711.01 and newsletter-nhcf (`tools/render-corpus.php`) and report the paths, so that the main session looks at w9 p1, 25.0711.01 p17 and newsletter-nhcf p6 in a browser.
- [ ] 6. Report the figures of points 2 to 4 (for the private store numbers and shapes only).

### Task 9Bc.kappa: Records, review and merge

**Files:** Modify `CLAUDE.md` (section "State"), `docs/open-points.md`, `docs/quality-improvement-roadmap.md`, this plan (section "Result"); create `docs/session-notes/2026-12-24-part-9bc-rotated-text-beside-upright-text.md`.

- [ ] 1. Write the result into this plan and the session note: what there is now, the figures of `9Bc.beta`, `9Bc.gamma`, `9Bc.theta` and `9Bc.iota`, decisions during the build.
- [ ] 2. `docs/open-points.md`: remove the points that `9Bc` closed, update the figures of `bin/corpus losses`, add the points the spec lists under "Open points that this step leaves" and "Known weaknesses", and whatever the build left open.
- [ ] 3. `CLAUDE.md`: replace the section "State" (what is on `develop`, versions, next step, figures), add no status paragraph; the result itself stands in the session note; `docs/quality-improvement-roadmap.md`: the state of part 9.
- [ ] 4. `composer check`; commit `Docs: record the result of 9Bc`.
- [ ] 5. Whole-branch review (Fable, `high`) against the spec and this plan; fix what it finds, each fix test first.
- [ ] 6. `git flow feature finish rotated-text-beside-upright-text` and push `develop` (each call standing alone).

## Result

Built as planned, with the changes in the section "Changed during the build" of the spec. Decisions, figures and what the reviews found: `docs/session-notes/2026-12-24-part-9bc-rotated-text-beside-upright-text.md`.

- `9Bc.beta`: 0 documents changed; margin furniture 8/8. The labels of graphics fell from 11/11 to 9/11 (bs-budget pp. 26 and 330), a blur of the measure with a known cause; the references stay.
- `9Bc.gamma`: of the public documents only `invoice` changed (its nearly transparent watermark); 25 of 25 watermark entries of the 13 private pages are gone from the blocks; watermarks 6/6.
- `9Bc.iota`: 12 documents changed: the ten the plan names, `invoice` (opacity) and `irs-f1040` ("Form"), both known before the run; `losses` 62 of 86; all other measures unchanged.

### 9Bc.theta: the measure

Labels per verdict on the four stores, with the graphics that `VectorFigureStage` accepts and the two changes below:

| Store | inside a graphic | no letter | row of labels | beside a graphic | read |
| --- | --: | --: | --: | --: | --: |
| library | 111 | 169 | 179 | 24 | 10 |
| general | 12 | 0 | 0 | 4 | 17 |
| bs-docs | 52 | 0 | 6 | 0 | 12 |
| private | 0 | 0 | 0 | 0 | 0 |

- **All expected notes are read. They are 32, not 30**: the 34 lines of section 3 of the spec make 32 labels. No turned column head of bl-afp is read.
- **Read beyond section 3:** five labels at charts (the source lines of bl-afp pp. 28, 32, 36 and the upper one of p38, the axis title «error (%)» of arxiv-resnet p5) and «Form» of irs-f1040 p1, which is text of the form and rightly read. Cause of all six: tables cover at least 60 % of the region, so `VectorFigureStage` takes it for the decoration of a table; at the five charts these are wrong tables made of the axis values. No bound repairs it. **Decided by the owner (2026-12-24): the five stay read and are noted for part 18.**
- **Taken in (owner, 2026-12-24):** verdict 4 does not hold when a raster image stands nearer than the nearest vector graphic. One label changes: the photo credit of newsletter-nhcf p3 is read.
- **Taken in (main session):** an item that begins at most 1.5 letter heights below the upper edge of a label stands at its height. Three notes move, all to the better (arxiv-resnet p8 twice, de-kindergeld-form p1); the bound lies in the middle of the free gap 0.9 to 2.0.
- **No bound moved.** Free gaps: outermost edges 2.5 to 16.6 % (5), distance in a row 3.5 to 29.6 letter heights (12), distance to a graphic 3.1 to 7.9 (5).
- **Misplaced and left open:** «National» and «Kantonal» of 25.0711.01 pp. 17 and 19 (set in the middle of a band), «Zoey Knox» of newsletter-nhcf p6 (placed in an article of the other half of the spread).
- No label also stands in its document as upright text; the stage changes no other block of the 13 documents with rotated words.
