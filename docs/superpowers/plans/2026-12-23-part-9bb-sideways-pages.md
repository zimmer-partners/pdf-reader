# Step 9Bb: Pages Set Sideways Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A page whose content is set sideways on its sheet is turned upright inside the layout reader and read by the whole pipeline; the row of totals in a drawn box of its own below a table becomes its last row, unless another table gets worse by it.

**Architecture:** Between finding the narrow texts and selecting the readable fragments, the layout reader replaces a sideways sheet by a turned page: fragments built from its rotated words, the upright rest kept at its place on the sheet, width and height swapped. The reader turns the drawn rules when they arrive and hands the turns to the `PdfLayout`, which turns the graphic regions. Everything after that is unchanged.

**Tech Stack:** PHP ^8.4, PHPUnit, the recorded poppler output of the four corpus stores, the corpus tool `bin/corpus`. No new poppler call.

**Spec:** `docs/superpowers/specs/2026-12-23-part-9bb-sideways-pages-design.md` (read it whole; its section "Measured" holds the evidence for every rule below). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Step before: `docs/session-notes/2026-12-23-part-9ba-rotated-text-geometry.md`.

## Global Constraints

- Branch `feature/sideways-pages` (`git flow feature start sideways-pages`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are named `9Bb.alpha`, `9Bb.beta`, ...; their points are plain numbers, always named with their task ("`9Bb.beta`, point 3").
- Test first. The sideways pages of the corpora are private: nothing of `docs/private-artefacts` and `var/corpus-private` enters this repository, no text, no fixture; tests use made-up pages, and what is printed about the private pages is numbers and shapes only.
- Every new class is `@internal` in `PdfReader\Layout`; the public API does not change (`tests/Unit/PublicApiTest.php` stays green without an edit to its list).
- Thresholds are named constants with a docblock that says where they were measured; no words of a language in the code.
- A fault in turning a page costs only the turn of that page, never the conversion and never upright text.
- The names of classes and methods below are the interfaces between the tasks; inside a class the builder is free.
- Implementation by Opus subagents (`medium`; `high` for `9Bb.zeta` and `9Bb.theta`), review of each task and of the branch by Fable (`high`); no forks.
- `composer check` is green at the end of every task.

## Review Focus

1. A page with much rotated text below the bound (the shape of `arxiv-attention` p14: 108 single rotated words, an upright caption, share 0.61): read exactly as on `develop`, its rotated words stay in the layout. Tests in `9Bb.beta` and `9Bb.zeta`.
2. A sideways sheet without word boxes (a shortfall): read exactly as on `develop`, reported as today. Test in `9Bb.zeta`.
3. Text of the text layer outside the edge of the sheet (the table of the facing page): never a fragment of the turned page, listed as `outside-the-page`. Test in `9Bb.zeta`.
4. A sideways sheet whose rules cannot be read (`RulesShortfall`) or whose drawing has another scale: turned and read without a grid, no exception. Test in `9Bb.zeta`.
5. An exception while a page is turned: the page is read as on `develop`, one sentence reaches the problem reporter, the document is cached. Tests in `9Bb.zeta` and `9Bb.eta`.

## File Structure

New in `src/Layout/` (all `@internal`): `PageTurn.php` (the geometry), `SidewaysSheet.php` (decides whether a sheet is set sideways), `TurnedText.php` and `TurnedTextBuilder.php` (fragments from rotated words), `SheetFurniture.php` (the place of the upright rest), `TurnedPage.php` and `SidewaysPageTurner.php` (one sheet in, one turned page out). Modified: `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/NarrowTextOfPage.php`, `src/Layout/PdfLayout.php`, `src/Report/ReportSentences.php`, `src/PdfConverter.php`, `src/Profile/Profile.php`, `src/Cache/CacheKey.php`; for the row of totals `src/Layout/AmountGridFinder.php` or `src/Structure/AmountGridRows.php`. New test support: `tests/Support/MadeUpSidewaysSheet.php`. Tests beside the existing ones in `tests/Unit/Layout/`, `tests/Unit/Structure/`, `tests/Unit/Report/` and the converter tests.

---

### Task 9Bb.alpha: The turn

**Files:** Create `src/Layout/PageTurn.php`, `tests/Unit/Layout/PageTurnTest.php`.

**Interfaces:**
- Consumes: `TextDirection`, `RuledLine`, `PageRules`, `VectorRegion`.
- Produces: `final readonly class PageTurn { public function __construct(public TextDirection $direction, public float $sheetWidth, public float $sheetHeight) }` with `pageWidth(): float` (the sheet height), `pageHeight(): float` (the sheet width), `turnBox(float $left, float $top, float $right, float $bottom): array{float, float, float, float}` (left, top, right, bottom on the turned page), `turnRuledLine(RuledLine $line): RuledLine`, `turnRules(PageRules $rules): PageRules`, `turnRegion(VectorRegion $region): VectorRegion`.

Geometry (spec, "The turn"), W and H the size of the sheet: `QuarterTurnLeft`: x' = H − y, y' = x. `QuarterTurnRight`: x' = y, y' = W − x. A horizontal rule becomes a vertical one and the reverse. `turnRules` turns lines and graphics; `turnRules` and `turnRegion` give the result the page height `drawing height × W ÷ H`: it keeps the ratio of the drawing to the sheet, so the three existing checks of the scale (`AmountGridFinder`, `RuledGridRefiner`, `PdfLayout::withVectorRegions()`, each 2 %) drop a drawing at another scale as today without knowing about the turn.

- [ ] 1. Failing tests, both directions each: a box (sheet 600 × 900, box 100, 200, 130, 500: left gives 400, 100, 700, 130; right gives 200, 470, 500, 500); a horizontal and a vertical rule; `turnRules` of a drawing as high as the sheet has the page height 600, of one 10 % higher 660; a region with its path count and `rasterOnly` kept; a box turned left and then turned right by a `PageTurn` of the turned size is the box again.
- [ ] 2. `vendor/bin/phpunit tests/Unit/Layout/PageTurnTest.php`, expected red; implement; green.
- [ ] 3. `composer check`; commit `Feat: turn boxes, rules and regions of a page by a quarter`.

### Task 9Bb.beta: Which sheet is set sideways

**Files:** Create `src/Layout/SidewaysSheet.php`, `tests/Unit/Layout/SidewaysSheetTest.php`.

**Interfaces:**
- Consumes: `PageTurn`, `RotatedWord`, `TextFragment`.
- Produces: `SidewaysSheet::findTurn(float $sheetWidth, float $sheetHeight, array $uprightFragments, array $rotatedWords): ?PageTurn` (static; `list<TextFragment>` the upright fragments the sheet would read, `list<RotatedWord>` its rotated words); constant `MIN_SHARE_OF_TEXT_SET_SIDEWAYS = 0.8`.

Rule (spec, "Which page is set sideways"): characters without white space; the share is the characters of the rotated words of one direction divided by those of all rotated words and all given upright fragments; at least 0.8 gives the turn of that direction, else null. No rotated words, or a sheet without a size, gives null. The docblock of the constant names the measure: 0.99 to 1.00 on the six sideways pages, 0.61 on the next page.

- [ ] 1. Failing tests: 80 rotated characters of one direction and 20 upright give a turn of that direction and the sheet size; 79 and 21 give null; 50 left and 50 right give null; 85 left, 10 right and 5 upright give a left turn; no rotated words give null; 108 single rotated words of 4 characters beside an upright caption of 270 characters give null (Review Focus 1); white space in a text is not counted.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: find the sheets whose text is set sideways`.

### Task 9Bb.gamma: Fragments from the rotated words

**Files:** Create `src/Layout/TurnedText.php`, `src/Layout/TurnedTextBuilder.php`, `tests/Unit/Layout/TurnedTextBuilderTest.php`.

**Interfaces:**
- Consumes: `PageTurn`, `RotatedWord`, `RotatedWordStyle`, `TextFragment`, `TextDirection::startOf()` and `endOf()`.
- Produces: `TurnedText(list<TextFragment> $fragments, list<RotatedWord> $wordsLeftOut)`; `TurnedTextBuilder::build(array $rotatedWords, PageTurn $turn, array $uprightFragments): TurnedText` (static; `list<RotatedWord>`, `list<TextFragment>`); constant `MAX_GAP_IN_A_FRAGMENT_IN_THICKNESSES = 1.0`.

Rules (spec, "Fragments from the rotated words"):
- Words of one `lineIndex` in reading order; a word joins the fragment of the word before while the gap along the line is below 1.0 × the thickness of that word's box (its extent across the line) and font size, bold and italic are equal.
- Text: the words joined by single spaces, U+00AD removed; a word that is empty then is dropped.
- Box: the box around the words, turned by `PageTurn::turnBox()`; `height` is the turned box's height, `fontSize`, `bold`, `italic` come from the style. A word without a style takes that of the nearest word of its line that has one, else the most frequent style of the given words.
- A fragment cut by a change of style alone (the next fragment of the line starts below the join bound) has `spaceAfter` true; every other space flag is false, also at a cut by distance (changed during the build, see "Result").
- Words of the other direction than `$turn->direction` are `wordsLeftOut`.
- A line all of whose words are covered by an upright fragment (the middle of the word lies in the box of the fragment) is `wordsLeftOut` as well: its text is read upright already.
- The fragments are ordered by the top of their turned box, then by its left edge.

- [ ] 1. Failing tests (made-up words, sheet 600 × 900, left turn unless said): two words 0.2 thicknesses apart are one fragment with one space and the box around both; 1.0 thicknesses apart they are two; a bold word after a regular one starts a fragment and the first has `spaceAfter` true, also when they stand 1 px apart; the last fragment of a line has `spaceAfter` false; a soft hyphen inside a word and a word that is only a soft hyphen; the box of a word 40, 300, 52, 360 becomes left 540, top 40, right 600, height 12; a word without a style in a line with one, and in a line without any; a word of the other direction; a line covered by an upright fragment; two lines come out top first; a right turn gives the mirrored boxes.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: build the fragments of a turned page from its rotated words`.

### Task 9Bb.delta: The upright rest keeps its place on the sheet

**Files:** Create `src/Layout/SheetFurniture.php`, `tests/Unit/Layout/SheetFurnitureTest.php`.

**Interfaces:**
- Consumes: `PageTurn`, `TextFragment`.
- Produces: `SheetFurniture::place(array $uprightFragments, PageTurn $turn, array $turnedFragments): list<TextFragment>` (static; both lists `list<TextFragment>`; the result holds the upright fragments at their place on the turned page, in the order given); constant `MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS = 0.5`.

Rules (spec, "The upright text of the sheet"):
- Middle in the upper half of the sheet: same distance to the upper edge as on the sheet. If the lowest fragment of the upper half would then end less than 0.5 of its height above the top of the turned text, all fragments of the upper half move up by one offset until it does.
- Lower half: the same from the lower edge, below the bottom of the turned text.
- Across: the middle keeps its share of the width (x ÷ sheet width × page width).
- Text, style, width, height and the flags `isMarginReference` and `isDrawnTwice` are kept.
- No room (the offset would put a fragment above the upper edge, or below the lower one): the group goes to the other side of the turned text, beyond the group that stands there; if neither side has room it stays at its sheet distance to its own edge. It is never dropped.
- Without turned fragments every fragment keeps its sheet distance to its edge.

- [ ] 1. Failing tests (sheet 600 × 900, page 900 × 600, turned text from top 43 to 509): a number 24 wide and 28 high at left 43, top 20 on the sheet stands at top 1 (43 − 14 − 28) with its middle at 82.5 of the width; the same number over a turned text that starts at 100 keeps top 20; one at left 533 keeps the share on the right; a fragment 28 high at top 850 of the sheet (its top 50 above the lower edge) stands at top 550 of the page; with a turned text that reaches down to 560 it stands at top 574 (560 + 14); two upright lines of the upper half keep their distance and order when moved; turned text from top 5: the group stands below the turned text; turned text over the whole height: the fragments keep their sheet distances; flags and style are kept; no turned fragments.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: keep the upright text of a sideways sheet at its place`.

### Task 9Bb.epsilon: The layout carries the turns

**Files:** Modify `src/Layout/PdfLayout.php`, `src/Report/ReportSentences.php`; tests in `tests/Unit/Layout/PdfLayoutTest.php` and beside the existing tests of `ReportSentences`.

**Interfaces:**
- Consumes: `PageTurn`.
- Produces: `PdfLayout::$pageTurns` (`array<int, PageTurn>` by page index) and `PdfLayout::$pagesNotTurned` (`array<int, string>`: by page index the reason why a sideways sheet was not turned), both new last constructor parameters with default `[]`, `@internal` in the docblock list, carried by every `with…` method; `withoutTheContentOfPages()` keeps both for an emptied page; `withVectorRegions()` turns the regions of a page that has a turn (`PageTurn::turnRegion()`) before its check of the scale; `ReportSentences::sentenceOfThePagesNotTurned(array $reasonsByPageIndex): string` (non-empty array), built like `sentenceOfTheMissingWordBoxes`: "The text is set sideways and could not be turned, so it is missing on page 30 (reason); pages 31 and 32 (other reason)".

- [ ] 1. Failing tests: the two properties survive `withImages()`, `withVectorRegions()` and `withoutTheContentOfPages()` (also for the emptied page itself); a region on a turned page (sheet 600 × 900, drawing height 900) comes out turned with page height 600 and is kept; a region of a drawing 10 % higher than the sheet is dropped; a region on a page without a turn is untouched; the sentence for one page and for two reasons.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: carry the turns of the pages in the layout`.

### Task 9Bb.zeta: The layout reader turns the sideways sheets

**Files:** Create `src/Layout/TurnedPage.php`, `src/Layout/SidewaysPageTurner.php`, `tests/Support/MadeUpSidewaysSheet.php`, `tests/Unit/Layout/SidewaysPageTurnerTest.php`, `tests/Unit/Layout/PopplerXmlLayoutReaderSidewaysTest.php`. Modify `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/NarrowTextOfPage.php`.

**Interfaces:**
- Consumes: everything of `9Bb.alpha` to `9Bb.epsilon`.
- Produces: `TurnedPage(DrawnPage $page, PageTurn $turn, list<RotatedWord> $wordsLeftOut)` (as built it also carries `$uprightFragments`, the placed upright rest, apart from the turned text; see "Result"); `SidewaysPageTurner::turn(DrawnPage $sheet, array $readableUprightFragments, array $rotatedWords): ?TurnedPage` (null for a sheet that is not set sideways; the `DrawnPage` holds the turned fragments and the placed upright ones, its raw texts are the texts of the fragments, its size is swapped); `NarrowTextOfPage::ofATurnedPage(array $wordsLeftOut): self` (no reasons, no pieces, the given rotated words); the layout of `PopplerXmlLayoutReader::read()` has `pageTurns` and `pagesNotTurned`.
- `MadeUpSidewaysSheet` (test support): built from an upright page (cells with text, box, style; rules; an upright page number on the sheet), it gives the `pdftohtml` XML of the sheet (rotated fragments with `width="0"`, placed as `RotatedLine` expects them: `left` the base line, the text starting 0.8 of the height below `top`), its `PageWordBoxes` and its `PageRules`, for both directions. Its own test: `RotatedTextMatcher::match()` on its output gives every word back, rotated the right way and with its style.

The flow in `read()` (spec, "Where it happens"), after `findNarrowTexts()` and before `selectReadableFragments()`:
1. For every page with rotated words: select the readable fragments of the sheet as today (`selectReadableFragmentsOfPage()`), which gives its upright fragments and its entries of removed text.
2. `SidewaysPageTurner::turn()`. Null: the page stays as it is.
3. A turned page replaces the `DrawnPage` and gets `NarrowTextOfPage::ofATurnedPage()`. It then runs through `selectReadableFragmentsOfPage()` like every page, with its turned size. Of the sheet's entries of removed text, all but the `rotated` entries of the lines that were read are kept (outside the page, squeezed, unreadably small, drawn twice, written twice, rotated lines left out); `$rotatedWords` of the page holds the words left out only.
4. Any `Throwable` in points 1 to 3 for a page: the page is read as without the turn and `pagesNotTurned[$pageIndex]` gets `WordBoxShortfall::reasonOfAnUnexpectedFault($error)`.
5. Both answers of `$readRules` (the candidate pages, the pages after a grid) pass through `PageTurn::turnRules()` for a turned page before anything reads them. The closure itself is unchanged and answers in sheet coordinates.

`readFragments()` stays as it is (no word boxes, no turns).

- [ ] 1. Failing tests of `SidewaysPageTurnerTest`: a made-up sideways sheet gives a `TurnedPage` whose fragments are the cells of the upright page it was built from (text and boxes within 2 px), with the number above the turned text; a sheet below the bound gives null; a sheet without rotated words gives null.
- [ ] 2. Failing tests of `PopplerXmlLayoutReaderSidewaysTest`, each through `read()` with closures for word boxes and rules:
  - a made-up sideways sheet with a ruled table of amounts (bold first line at the height where the turned number would stand, a heading line, three rows of a label and three amounts, an upright page number in the header corner): the page of the layout has the swapped size, its lines are the rows of the upright page with one run per cell, the page has a region of kind `AmountGrid`, `pageTurns` holds the page, `rotatedWords` does not, no entry `rotated` is listed for it, and the number is a line of its own above the first line;
  - the same sheet through `DocumentStructurer::forProfile(Profile::standard())->structureWithRemovedTexts()`, placed between two made-up upright pages with page numbers in the same header corners: the first line is a heading and no removed text, the table has its rows and cells, the number is removed with reason `page-number`, and the blocks of the page carry its printed page;
  - the same for a sheet turned clockwise;
  - Review Focus 1: a page below the bound gives the same pages, removed texts and rotated words as on `develop` (compare with a reading where the turner is not reached: the shape of the existing test `testRotatedWordsDoNotChangeTheLinesOfThePage`);
  - Review Focus 2: the sideways sheet with a shortfall instead of word boxes: pages and removed texts as without the closure, `pageTurns` empty;
  - Review Focus 3: rotated fragments that start beyond the edge of the sheet are listed `outside-the-page` and stand in no line;
  - Review Focus 4: `$readRules` answering a `RulesShortfall`, and rules with a page height 10 % above the sheet's: the page is turned, has its lines, and no `AmountGrid` region;
  - Review Focus 5: a turner that throws (inject it through the constructor of the reader as an optional last parameter marked `@internal`, default `new SidewaysPageTurner()`; `SidewaysPageTurner` is not `final` or gets an interface for that, as the guidelines prefer): the page equals the reading without the turn, `pagesNotTurned` names it with `unexpected RuntimeException`, the other pages are untouched;
  - a document without rotated text never reaches the turner (a turner that throws changes nothing).
- [ ] 3. Red, implement, green. Run the whole suite: no existing test changes.
- [ ] 4. `composer check`; commit `Feat: turn pages set sideways in the layout reader`.

### Task 9Bb.eta: The conversion, versions and the proof of the turn

**Files:** Modify `src/PdfConverter.php`, `src/Profile/Profile.php` (`STANDARD_VERSION` `'36'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 43), the tests that pin both, the converter tests beside those of the missing word boxes; `bin/corpus-structure` only if point 3 shows a need.

**Interfaces:**
- Consumes: `PdfLayout::$pagesNotTurned`, `ReportSentences::sentenceOfThePagesNotTurned()`.

- [ ] 1. Failing tests (Review Focus 5), with the fake extractor of the tests for missing word boxes: a layout with `pagesNotTurned`: the document is delivered, `problemReporter` gets the sentence, the document is cached; without: nothing reported. Red, implement beside `reportMissingWordBoxes()`, green.
- [ ] 2. Raise both versions with their tests; `composer check`; commit `Feat: report sideways pages that could not be turned` and `Chore: raise profile and cache format for 9Bb`.
- [ ] 3. `php bin/corpus run develop HEAD` on the four stores (library; `--corpus general`; `--store ../bs-docs/var/corpus` with its manifest; `--manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private`; commands in `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"). Expected: only `gav-personalverleih` differs. Any other changed document is a fault to fix or to report before going on. Check that the worker reports no page as not turned.
- [ ] 4. `php bin/corpus losses` on the four stores: the six `sideways-page` rows are right, every other figure as before (37 of 86 becomes 43 of 86). Read the list of removed text of pages 30 to 35 in the words file: it holds the page number with reason `page-number` and nothing of the turned text.
- [ ] 5. `php bin/corpus tables --tables docs/private-artefacts/quality-review-samples/tables --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private`: 2/2 found, exact rows 12/14. `php bin/corpus tables`, `cells`, `columns`, `pages`, `frames` on the library corpus and the references of bs-docs: unchanged against the figures in `CLAUDE.md`.
- [ ] 6. Read the six pages beside their rendered pages (`pdftocairo -png -r 110 -f 30 -l 35` into the scratchpad of the session), block for block: every label and amount in its cell, the headings, the printed pages 30 to 35, `PageNumberAnalysis` marks all six (the pages file of the snapshot). Render the HTML of the document (`tools/render-corpus.php`) and report the path of the file, so that the main session can look at two pages in a browser.
- [ ] 7. `php tools/check-reading-report.php` on the private store: 0 documents differ from the words files.
- [ ] 8. Report the figures of points 3 to 7 (numbers and shapes only, no text of the pages).

### Task 9Bb.theta: The row of totals in a box of its own

**Files:** Modify `src/Layout/AmountGridFinder.php` or `src/Structure/AmountGridRows.php` (decided at point 2), tests in `tests/Unit/Layout/AmountGridFinderTest.php` and beside the tests of `AmountGridRows`; a fixture of a public page if point 1 finds one.

**Interfaces:**
- Consumes: `AmountGridRows::appendTotalRow()` as it is (the box of more than 12 columns of bl-afp p404 must keep working).

Spec, "The row of totals in a box of its own". The evidence required, all of it: a drawn box that holds exactly one line of text; it is the next item after the table of a drawn grid; it stands within `MAX_GAP_BELOW_THE_TABLE_IN_LINE_HEIGHTS` of the last line of that table; the line holds at least two values; the vertical rules of the box stand where column borders of the grid above stand (within the tolerance the finder uses for the ends of rules), and two horizontal rules close it. A line of values without a drawn box is never taken. Measured on the six turned pages: the vertical rules of the box are second stretches of the grid's own column rules, about 30 px below the first; the box stands 2.1 line heights below the last line; its region is of kind `Table` on two pages and `Single` on four.

This task has three gates; stop and report at each.

- [ ] 1. **Measure.** A throwaway script (scratchpad, not committed) over the four stores at the state after `9Bb.eta`: every one-line item right below a table of a drawn grid that the evidence above would take, by document and page, with the kind of its region; and every such line that would not be taken, by the piece of evidence that fails. Report the list. Gate: if no page but the six sideways ones is taken, say so (the rule then rests on one document) and go on.
- [ ] 2. Decide where to build it from the measure (the box becomes a region that `appendTotalRow` is asked for, or `AmountGridRows` looks at the rules below its table itself) and report the choice with its reason before building.
- [ ] 3. Failing tests on made-up pages: the box with matching column rules is the last row of the table and each value stands under its column; a box whose vertical rules stand elsewhere is not taken; a line of values below the table without a box is not taken; a box of two lines is not taken; a box further below than the gap is not taken; another item between table and box prevents it; the wide box of bl-afp p404 is still read (the existing test stays green). Each guard is pinned: the test fails when the guard is removed (check by removing it once).
- [ ] 4. Red, implement, green; `composer check`; commit `Feat: read the row of totals in a box of its own below a table`.
- [ ] 5. **Gate of the owner.** `php bin/corpus run` against the commit of `9Bb.eta` on the four stores; read every changed table beside its page (`pdftocairo`), also those of bs-docs. The table figures of the library corpus may only rise. If one table is worse and the rule cannot be narrowed by evidence of the drawing so that none is: revert the commit of point 4 (`git revert`, the commit message says why), and report; the row then becomes an open point in `9Bb.iota`.
- [ ] 6. If it stays: `php bin/corpus tables` with the two private reference tables gives 2/2 shapes and 14/14 exact rows; report all figures.

### Task 9Bb.iota: Records, review and merge

**Files:** Modify `CLAUDE.md` (status paragraphs of `9Bb`), `docs/open-points.md`, `docs/quality-improvement-roadmap.md` (only if a state changes), `README.md` only if a sentence about rotated text needs it, this plan (section "Result"); create `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md`.

- [ ] 1. Write the result into this plan and the session note: what there is now, the figures of `9Bb.eta` and `9Bb.theta`, decisions during the build, what the measure of the row of totals showed.
- [ ] 2. `docs/open-points.md`: remove the points that `9Bb` closed (the loss of the wage tables of `gav-personalverleih`, the facing-page table, the two `9Bb` points of `9Ba` as far as closed), update the figures of `bin/corpus losses`, and add the points the spec lists under "Open points that this step leaves", the row of totals if it was dropped, and whatever the build left open.
- [ ] 3. `CLAUDE.md`: replace the paragraph "Step `9Bb` ... is designed and approved" by the status of the finished step in the form of the paragraphs before it.
- [ ] 4. `composer check`; commit `Docs: record the result of 9Bb`.
- [ ] 5. Whole-branch review (Fable, `high`) against the spec and this plan; fix what it finds, each fix test first.
- [ ] 6. `git flow feature finish sideways-pages` and push `develop` (each call standing alone).

## Result

The tasks `9Bb.alpha` to `9Bb.iota` are done (2026-12-23, branch `feature/sideways-pages`; the checkboxes above are not ticked one by one). Session note: `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md`. Open points: `docs/open-points.md`.

### What there is now

A page set sideways (at least 0.8 of its characters in rotated words that run the same way) is turned upright in the layout reader and read by the whole pipeline: its rotated words become fragments, the upright rest keeps its place on the sheet, width and height are swapped, the drawn rules and graphic regions are turned too. A closed box of one row directly below a drawn grid, on the borders of that grid, is the last row of its table. A page that cannot be turned is read as before and named to the problem reporter.

Standard profile version 36, `CacheKey::FORMAT_VERSION` 43, schema 2, public API unchanged. New `@internal` classes in `PdfReader\Layout`: `PageTurn`, `SidewaysSheet`, `TurnedText`, `TurnedTextBuilder`, `SheetFurniture`, `SheetFurnitureColumns`, `FurnitureAmongTurnedText`, `TurnedPage`, `SheetTurner`, `SidewaysPageTurner`, `ReadablePage`, `RowOfTotalsBox`.

### Figures (at 0eddfb3 against develop bd6ceec, poppler 26.10)

| Measure | Result |
| --- | --- |
| `bin/corpus run develop HEAD` | library 0 of 8, general 0 of 65, bs-docs 0 of 166 documents changed; private 1 of 8 (`gav-personalverleih`: headings +7, paragraphs +1, tables +6; the guardrail names its tables 8 -> 14, the intended change) |
| `bin/corpus losses` | 43 of 86 pages right (37 before; library 10/21, general 19/39, bs-docs 8/14, private 6/12); `sideways-page` 6/6 (0/6 before) |
| list of removed text, pp. 30 to 35 | one `page-number` per page, 134 `outside-the-page` on pp. 31, 33, 35 (the table of the facing page), no `rotated` |
| private reference tables | 2/2 found, 2/2 shapes, 14/14 exact rows (0/2 found before; 12/14 and 0/2 shapes after the turn alone) |
| library and bs-docs | unchanged: tables 39/39 found, 36/39 shapes, 627/648 rows, 0 missing numbers; cells 9/9 (235/235); ruled tables 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40 |
| `tools/check-reading-report.php`, private store | 0 of 8 differ |
| tests | `composer check` green (3786 tests), `composer test:integration` green (133) |

The spike of the spec expected 7 missing numbers on the reference tables after the turn alone; 0 were measured. The difference is not explained and has no effect at 14/14.

The six pages were read beside their rendered pages: each holds a heading (p30 also a bold first line as a heading and a line of text) and a table of 7 rows and 5 or 4 columns with every label and amount in its cell and the row of totals last. The printed pages are 30 to 35 and `PageNumberAnalysis` marks all six.

### The row of totals (`9Bb.theta`)

Measure first: of the 585 tables of drawn amount grids in the four stores the evidence takes bl-afp p404 (read before through the path for wide boxes) and the six sideways pages, nothing else. Short of one piece of evidence: nine pages of bs-fkom (a second table of two lines with the same column rules) and bl-afp p436 (a grey band closes its box, not two rules). Built in `AmountGridFinder` with `RowOfTotalsBox`: a closed box of one row directly below a real grid (more than one row), every vertical rule inside the box on a border of that grid, closed above and below by a rule, not only years, needs one value per column; `AmountGridRows::appendTotalRow()` is unchanged and judges the rest (next item, gap of 3 line heights, two values). Gate of the owner: 6 tables better, 0 the same, 0 worse, no other document of the four stores changed. The task is kept.

### Browser look

The HTML of pp. 30 and 31 was looked at in Safari: heading, paragraph, heading, table, amounts in their columns, row of totals last. The header rows are not marked, the label over the value columns stands over the first of them only and the amounts are not right-aligned (part 21).

### Decisions during the build

1. The test value for the lower half of the sheet in `9Bb.delta` was corrected (550/564 instead of 560/574): the number of the plan contradicted its own rule for a half without room.
2. `SidewaysPageTurner::turn()` is an instance method behind the `@internal` interface `SheetTurner`, so a test can inject a turner that fails.
3. `spaceAfter` of a turned fragment is true only at a cut by a change of style alone (gap below the join bound), not at a cut by distance.
4. The white space of word boxes is normalised as the reader normalises its fragments (tabs, thin spaces; 58 such words in the recorded word boxes).
5. The upright rest: fragments of one sheet row keep the smaller of their gap on the sheet and one height, and each is clamped to the page on its own; fragments that the reader would write together move as one block; a half shrinks its gap to 0 before it leaves its side, then tries the other side beyond the other half, then the band between the turned text and the other half, then stays; furniture that stays inside the turned text gets space flags, so that it is a run of its own.
6. The placed upright fragments are judged on the sheet only (`TurnedPage::$uprightFragments`, merged by `ReadablePage::asTurnOf()`); the second selection sees the turned text alone.
7. A page emptied as a scan page is not named in the sentence about pages not turned.
8. An answer of `$readRules` that is no array is taken as before. The first form of `readRulesOf()` threw on it and `zp-lebenslauf` lost its layout; only the corpus run and the integration tests saw it.
9. The row of totals is taken only below a real grid, and a box of nothing but years is refused.
10. That the rotated words hold no text outside the page is a measurement, not a property of the code: words with boxes beyond the edge are kept out by the second selection (pinned by a test), but they count into the share of `SidewaysSheet::findTurn()`.
