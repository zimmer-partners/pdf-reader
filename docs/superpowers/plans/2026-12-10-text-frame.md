# Text frame Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Measure the text frame of a document and replace the fixed 12 % header/footer zone and the fixed 30 % footnote zone by it (part 5a of the table roadmap).

**Architecture:** The layout reader measures the body text style, then the text frames (a document frame for even and odd pages, a page frame where a page has enough body text and deviates), and passes the result `TextFrames` to the page number analysis, to `PdfLayout` and so to `StructureDraft`. The stages (`PageNumberRemover`, `RepeatedLines`, `FootnoteExtractor`) ask `TextFrames` for zones. `HeaderFooterZone`, `PageNumberAnalysis::ZONE_SHARE` and `FootnoteExtractor::FOOT_ZONE_SHARE` are deleted.

**Tech Stack:** PHP ^8.4, PHPUnit, PHP-CS-Fixer, PHPStan level 8 (baseline of 26 entries must not grow), `composer check`, poppler, `bin/corpus`.

Spec: `docs/superpowers/specs/2026-12-10-text-frame-design.md`. Rules of the project (CLAUDE.md) apply: coding guidelines `docs/coding-guidelines.md` (explicit names, no bare words such as "scheme" or "frame" alone where a longer name is clearer), test first, commits `Prefix: imperative` with the two attribution lines, git flow only, no push without the user's yes, `git flow` and `git push` as separate commands.

## Decisions of the plan (they refine the spec)

- **Body text style** (as built, 2026-12-11) is per page: `BodyTextStyle::ofPage` is the style (the font size rounded to whole pixels, as `LayoutLine::styleKey()` rounds it) with the most characters on that page; `BodyTextStyle::ofPages` is the style of the whole document, and it overrules a smaller page style when at least 10 rows of the page are set in the document style (a quoted passage before the answer). The spec said "per section"; per page needs no page numbering scheme, which does not exist yet when the frames are measured. A fragment *matches* the style by its rounded size only: bold text of the same size is body.
- **Rows.** The analysis works on rows of fragments (`FragmentRows::of`). A **body row** is a row of which at least half of the characters match the page's body style (`RowMeasure::isMostlySetIn`).
- **Runs.** Rows are cut into runs where the gap (top of a row minus bottom of the previous) is larger than `MAX_GAP_BETWEEN_RUNS_IN_LINE_HEIGHTS` = 3.0 body line heights (the gap after a heading, a row at least `HEADING_SIZE_FACTOR` = 1.25 times the body size, counts double), so a run reaches over paragraph and heading gaps. A run **counts** with at least `MIN_BODY_ROWS_OF_A_RUN` = 2 body rows (the plan said 3; a heading with a two-line paragraph is text). The **text area** runs from the first row of the first run that counts to the last row of the last run that counts: a short run between two that count belongs to it, one at the edge does not. Rows below the last body row belong to it only while they follow within `MAX_GAP_TO_THE_BODY_ROW_AT_THE_EDGE_IN_LINE_HEIGHTS` = 1.5 line heights; rows at the top set smaller than the body (a running header) are cut when they stand further than that from the next row. A page has *enough body text* if its text area holds at least `MIN_BODY_ROWS` = 5 body rows.
- **Page frame** (`PageFrame`, as built): `top`, `bodyBottom` (bottom of everything above the first footnote row; without footnotes the bottom of the last row of the text area), `textBottom` (`bodyBottom`, or the bottom of the footnote rows), `left`, `right`, and `bodyLineHeight` (median height of the body rows, the unit of every gap). Footnotes (`FootnoteRowFinder`): the first row below the last body row that is set smaller than the body style, has at least `MIN_FOOTNOTE_START_CHARACTERS` = 8 characters and starts with a footnote number (1 to 3 digits, optional `)`) or a symbol `* † ‡`; it may stand **at any distance** below the body text (gr-26.0720.01 p37: 140 px below, 50 px above the footer). Rows set smaller that follow within 1.5 line heights join it. Guards: a row whose text (digits as 0, case ignored) stands at the same height on three or more pages (`RepeatedRowPositions`) is a footer or header, never a footnote; the chain ends before a row that is only a number or a page form ("12", "Seite 7/8"); a row with a gap wider than 3 line heights between two fragments (a table row) or with two number fragments (two columns of a synopsis) does not start a footnote.
- **Document frame**: per parity of the page index (even, odd), the median of the measured frames of that parity (at least `MIN_PAGES_FOR_DOCUMENT_FRAME` = 3 of them; if a parity has fewer, the median of all; if all are fewer, the document has no document frame and the pages with enough body text keep their own frame, the others have none). The lateral edges are medians the same way and are recorded only.
- **Which frame a page gets** (the plan said "deviates, then own frame"): the **envelope** of the document frame and the measured frame of the page (top = smaller, `bodyBottom` and `textBottom` = larger, lateral edges widened), never shrunk. A page without a measured frame takes the document frame of its height group. The pages are grouped by height: a page belongs to the group of the first page whose height it equals within `PAGE_HEIGHT_TOLERANCE_SHARE` = 2 %; each group with at least three measured pages of a parity has its own document frame. A page of a group without a document frame takes only its own measured frame, or none.
- **Zones.** `TextFrames` answers, with the page index and the box of a line (top and height): `isInHeaderZone` (centre of the line above `top`), `isInFooterZone` (centre below `textBottom`), `isInFootnoteArea` (the frame measured on the page itself only, centre between its `bodyBottom` and `textBottom`), `hasFrame($pageIndex)` and `frameOfPage($pageIndex)`. A page without a frame answers `false` for the footnote area, and for the header and footer zone only through the running lines found by the identity of their text (`RunningRows`). A line is never in the footer zone and the footnote area at once.
- **Starting values** of the constants, tuned in task 2 against the reference `tests/Corpus/frames.tsv` and written down with the reason: see the docblocks of `TextFrameAnalysis` and `FootnoteRowFinder`.
- **Tests that build layouts by hand** get frames through `TextFrames::ofPages(list<?PageFrame>)` (an explicit constructor, `@internal`) and a helper `LayoutBuilder::withFrames(PdfLayout, ...)`; no test computes a percentage.

## File structure

| File | Responsibility |
| --- | --- |
| Create `src/Layout/BodyTextStyle.php` | the body style of a document and of a page |
| Create `src/Layout/PageFrame.php` | value object: the edges of one page frame |
| Create `src/Layout/TextFrames.php` | the result; the zone questions |
| Create `src/Layout/TextFrameAnalysis.php` | measures the frames from the fragments |
| Create `src/Layout/FootnoteRowFinder.php`, `RepeatedRowPositions.php`, `RowMeasure.php` | the footnote rows with their guards; rows that repeat at one height on many pages; measures of one row |
| Modify `src/Layout/PopplerXmlLayoutReader.php` | measure body style and frames, pass them on |
| Modify `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php` | carry `?TextFrames $textFrames` (`@internal`) through every `with…` |
| Modify `src/Layout/PageNumberAnalysis.php` | `analyse(array $pages, TextFrames $textFrames)`; zone from `TextFrames`; delete `ZONE_SHARE` |
| Modify `src/Structure/PageNumberRemover.php`, `src/Structure/RepeatedLines.php` | zone from `$draft->textFrames` |
| Delete `src/Structure/HeaderFooterZone.php` | replaced by `TextFrames` |
| Modify `src/Structure/FootnoteExtractor.php` | footnote area from `$draft->textFrames`; delete `FOOT_ZONE_SHARE` |
| Modify `bin/corpus-structure` | zone from `$layout->textFrames` (states without it keep their own reading); `frames` output |
| Create `src/Corpus/Frame*.php`, `tests/Corpus/frames.tsv` | `bin/corpus frames`, modelled on `pages` (`PageReference`, `PageReferenceSet`, `PageMeasure`, `PageMeasureReport`, `PageScore`, `PagesJsonFormatter`, `SnapshotPageScorer`) |
| Modify `src/Profile/Profile.php`, `src/Cache/CacheKey.php` | version bump (task 7) |

---

### Task 0: Branch

- [ ] `git flow feature start text-frame`
- [ ] Commit the spec update of this plan (the "Open for the plan" section of the spec now points to the decisions above: `HeaderFooterZone` is deleted; the measure of "enough body text" is `MIN_BODY_ROWS` rows in runs) as `Docs: record the decisions of the text frame plan`.

### Task 1: `BodyTextStyle`, `PageFrame`, `TextFrames`, `TextFrameAnalysis`

**Files:** the four files of the table above; tests `tests/Unit/Layout/BodyTextStyleTest.php`, `TextFramesTest.php`, `TextFrameAnalysisTest.php`; fixtures in `tests/Fixtures/layout/` from real pages (the fragments of a page as `PopplerXmlLayoutReader::readFragments` reads them from `pdftohtml -xml`; take pages of the library corpus: `bs-budget-2027` p12 and p180 (header and footer, body), `gr-26.0720.01-bvb-gb` p5 (spread), a table page and a page with footnotes of the other documents); record their source in `tests/Fixtures/SOURCES.md`. Look at how existing fixtures in `tests/Fixtures/layout/` are stored and loaded (`tests/Support/LayoutFixture.php`) and follow that.

Interfaces (names are fixed, parameters may be refined while tests are written):

```php
final readonly class PageFrame
{
    public function __construct(
        public float $top,
        public float $bodyBottom,
        public float $textBottom,
        public float $left,
        public float $right,
    ) {}
}

final readonly class TextFrames
{
    /** @param list<?PageFrame> $frameOfPage by page index; null = the page has no frame */
    public static function ofPages(array $frameOfPage, array $footnoteAreaOfPage = []): self;
    public function hasFrame(int $pageIndex): bool;
    public function isInHeaderZone(int $pageIndex, float $lineTop, float $lineHeight): bool;
    public function isInFooterZone(int $pageIndex, float $lineTop, float $lineHeight): bool;
    public function isInFootnoteArea(int $pageIndex, float $lineTop, float $lineHeight): bool;
}

final class TextFrameAnalysis
{
    /** @param list<PageFragments> $pages */
    public function analyse(array $pages): TextFrames;
}
```

`TextFrames` stores per page the frame that applies (own or document) and, separately, the own footnote area (`bodyBottom`, `textBottom` of a qualified page, else null). `TextFrameAnalysis::analyse` uses `BodyTextStyle`.

- [ ] **Step 1: Write the failing tests**, in this order, each with fragments built by a small test helper that makes rows of fragments at given tops:
  1. `BodyTextStyleTest`: the style with the most characters wins (a long body style over a short bold heading style); per page the page's own dominant style wins over the document's; sizes within the rounding of `styleKey()` count as one style; an empty page has no style.
  2. `TextFramesTest`: `ofPages` with a frame (top 100, bodyBottom 1000, textBottom 1100): a line with centre 50 is in the header zone, 1150 in the footer zone, 500 in neither, 1050 is in the footnote area only if the footnote area is given and the page frame is own; a page with `null` frame answers `false` to all four; unknown page index answers `false`.
  3. `TextFrameAnalysisTest` (fixtures of real pages plus small built cases): (a) twelve pages of body rows with a header 60 px above the text and a page number 50 px below: frame edges are those of the body rows, header and number are in the zones; (b) a one-line header set in the body style 80 px above the text is **not** text area (run of one row); (c) a header set in the body style directly above the text (gap below `MAX_GAP_IN_LINE_HEIGHTS`) **is** inside the frame and is never in the header zone (the rule of the spec: content in the frame is never removed); (d) a page with footnotes in a smaller size: `textBottom` includes them, `bodyBottom` does not, the footnote area answers true for them; (e) a bare page number in a smaller size 40 px below the last body row is **not** swallowed into the footnote area (`MIN_FOOTNOTE_START_CHARACTERS`); (f) even and odd pages with different top edges get different document frames; (g) a table page with little body text inherits the document frame; (h) a qualified page whose text reaches 3 line heights further down than the document frame takes its own frame; (i) a page of another height (landscape) without enough body text has no frame; (j) a document with fewer than `MIN_PAGES_FOR_DOCUMENT_FRAME` qualified pages has no document frame and pages without own frame have none; (k) a spread page (two text blocks side by side with a gutter) gets the vertical edges of both halves together.
- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Layout` — new tests fail (classes missing).
- [ ] **Step 3: Implement** the four classes with the constants named in the decisions above, each constant with a docblock saying what it is and that it is tuned in task 2. Keep every method short (guideline A6/A7); split the analysis into small private methods named for what they find (`findBodyRows`, `findRuns`, `measurePageFrame`, `medianOfParity`, `decideFrameOfPage`).
- [ ] **Step 4: Run** the new tests: pass. Run `composer check`: green, PHPStan baseline unchanged.
- [ ] **Step 5: Commit** `Feat: measure the text frame of a document` (tests and fixtures with it).
- [ ] **Step 6: Opus review** of the diff (correctness of the rules above, names, tests prove what they claim, guidelines); fix findings; re-review until clean.

### Task 2: The reference of frames and `bin/corpus frames`; tuning

**Files:** `tests/Corpus/frames.tsv`; `src/Corpus/` classes for frames modelled on the `pages` classes; `bin/corpus-structure` (writes `<id>.frames.json` when the layout has `textFrames`); `src/Corpus/CorpusCommand.php` (command `frames [A] [--frames FILE]`, default `tests/Corpus/frames.tsv`, help text of the command and of the README section on the corpus tool); tests next to the existing tests of the `pages` command.

Format of `frames.tsv`, one line per page: `document id<TAB>PDF page<TAB>frame<TAB>header<TAB>footer<TAB>footnotes<TAB>note` with `frame` as `top-bottom` in per mille of the page height (coarse, compared with the tolerance named below), `header` and `footer` as `y`/`n` (is there a running header / footer line outside the frame), `footnotes` as `y`/`n` (footnote area below the text). A page without a frame (title page, table-only page, picture) is `-` in the frame column and `n` in the others. Tolerance of the comparison: edges count as equal within 15 per mille of the page height (about one and a half body lines); state it in the command help.

- [ ] **Step 1: Choose about 40 pages** from the 8 library documents (`tests/Corpus/manifest.tsv`), among them the pages of `tests/Corpus/pages.tsv` that are edge cases, and per document at least: a plain text page, a page with header and footer, a title or chapter page, a table page, a page with footnotes, a landscape or spread page where the document has one. Render each page (`pdftocairo -png -r 50 -f N -l N`) into the scratchpad, **look at it** (Read the PNG), and write the line. Do not take the values from the analysis.
- [ ] **Step 2: Write the failing tests** for the corpus classes (parsing of the reference, scoring: right, wrong frame, wrong flag; JSON formatter) following the tests of `PageReferenceSet`, `SnapshotPageScorer`, `PagesJsonFormatter`.
- [ ] **Step 3: Implement** the corpus classes, the worker output and the command.
- [ ] **Step 4: Run** `bin/corpus run` (a snapshot of the branch head) and `bin/corpus frames <snapshot>`; look at every page that is wrong, decide by the page whether the reference or the analysis is wrong (a wrong reference line is corrected, with the reason in the commit message), and tune the constants of task 1 until the reference reads right on all pages that are not a documented weakness. Record the final constants with their reason in the docblocks.
- [ ] **Step 5: `composer check`** green; commit in two commits: `Feat: add bin/corpus frames and the reference of frames`, then `Fix: tune the text frame constants against the reference` if tuning changed task 1 code.
- [ ] **Step 6: Opus review**; report to the controller the final score and every page that stays wrong with the reason.

### Task 3: Carry the frames and replace the zone of the page number analysis

**Files:** `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/PdfLayout.php` (new last constructor parameter `public ?TextFrames $textFrames = null`, marked `@internal` like `$pageNumberingScheme`, kept in `withImages` and `withVectorRegions`), `src/Structure/StructureDraft.php` (same parameter, kept in every `with…`, set by `fromLayout`), `src/Layout/PageNumberAnalysis.php`, `src/Structure/PageNumberRemover.php`, `src/Structure/RepeatedLines.php`, delete `src/Structure/HeaderFooterZone.php`; tests `PageNumberAnalysisTest`, `PageNumberRemoverTest`, `PopplerXmlLayoutReaderTest`, `StructureDraftTest`, `PdfLayoutTest` (if it exists), the tests of `RepeatedLines`, `tests/Support/LayoutBuilder.php` (`withFrames`).

- [ ] **Step 1: Write the failing tests**: the reader gives `PdfLayout::$textFrames` and the page numbering scheme is computed with it (a fixture where a page number stands at 8 % of the page height outside the frame is found; one that stands inside the frame, between body rows, is not a candidate); `StructureDraft::fromLayout` and every `with…` keep `textFrames`; `RepeatedLines::of` counts only lines in the zones of the draft's frames, and counts nothing without frames; `PageNumberRemover` removes a running header outside the frame and keeps a heading inside the frame that repeats on three pages (the case that 2.0.0 got wrong with the 12 % zone: build it from the real page of 23.5344.03 or from a built case with the same geometry); without frames nothing is removed through a zone.
- [ ] **Step 2: Run**, see them fail.
- [ ] **Step 3: Implement.** `PageNumberAnalysis::analyse(array $pages, TextFrames $textFrames)`: `findZoneOf` asks `isInHeaderZone` / `isInFooterZone` with the page index (pass it in). In `PageNumberRemover` and `RepeatedLines` replace `HeaderFooterZone::contains($item)` by `$draft->textFrames?->isInHeaderZone(...) || ...isInFooterZone(...)` (give `FlowItem` no new method; add one private method in each class with an explicit name, or one shared `@internal` helper `ZoneOfLine` only if the duplication is real), and `isInFooter` by `isInFooterZone`. Adapt the existing tests of these classes to frames (`LayoutBuilder::withFrames`), not by a percentage.
- [ ] **Step 4: `composer check`** green, baseline unchanged; `bin/corpus pages` on a snapshot of the branch head: report the score (must stay 53/53; if not, decide by the page whether the reference or the frame is wrong and tune in task 2's constants).
- [ ] **Step 5: Commit** `Feat: find page numbers and running headers outside the text frame`.
- [ ] **Step 6: Opus review**; fix; re-review.

### Task 4: The footnote area

**Files:** `src/Structure/FootnoteExtractor.php`, `tests/Unit/Structure/FootnoteExtractorTest.php`.

- [ ] **Step 1: Write the failing tests**: a footnote in smaller size inside the footnote area is taken (as today); the same line in smaller size **above** `bodyBottom` (a small-print paragraph inside the text) is not taken as a footnote at the foot; a page without own frame (a table page) takes no footnote at the foot; a page with a footnote area that starts at 62 % of the page height is found (the old 30 % band would have missed a footnote block of more than 30 %: build the case with a footnote block of 35 % of the page).
- [ ] **Step 2: Run**, see them fail.
- [ ] **Step 3: Implement**: `isInFootnoteStyle` asks `$draft->textFrames?->isInFootnoteArea($item->pageIndex, $line->top, $line->height)` plus the existing size test; delete `FOOT_ZONE_SHARE`. Pass the draft (or the `TextFrames`) to the method that needs it; keep the method signatures short.
- [ ] **Step 4: `composer check`** green. Run the footnote-related corpus checks: `bin/corpus run`, then `bin/corpus diff` against 2.0.0 and list every document whose footnotes change.
- [ ] **Step 5: Commit** `Feat: find footnotes at the foot by the text frame`.
- [ ] **Step 6: Opus review**; fix; re-review.

### Task 5: Worker and documentation

- [ ] `bin/corpus-structure`: `measurePages` takes the zone from `$layout->textFrames` when present (a state before this branch has none: it keeps its own reading through its own `ZONE_SHARE` constant, read with `defined(PageNumberAnalysis::class . '::ZONE_SHARE')` and `constant(...)`, and nowhere else); no reference to the deleted constants remains in `src/` (`grep -rn "ZONE_SHARE" src bin` finds only that fallback in the worker).
- [ ] README: section "Upgrading from 2.0.0" (internal changes only, public API unchanged: say so), the corpus tool section gets `frames`; CLAUDE.md status: part 5a done on `feature/text-frame`, planned development 13 marked done; roadmap: decomposition 5a/5b/5c with the order and the wish list for 5b/5c from the summary of the brainstorming (protocol: synopses, paragraph vs table header across a page break, footnote "n)", title with hyphen, margin columns).
- [ ] `tests/Unit/PublicApiTest.php` passes unchanged (all new classes are `@internal`).
- [ ] Commit `Docs: describe the text frame and the corpus command frames`.

### Task 6: Proof

- [ ] `bin/corpus run` on the library corpus (base: tag 2.0.0, head: the branch) and on bs-docs with `--store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv`; compare the `.txt` snapshots with `cmp` (list-level changes are not counted by `diff`).
- [ ] An **Opus** subagent reads **all** differences (every changed document, every changed block), sorted by cause: (a) a header or footer that now stays or now goes, (b) a footnote zone change, (c) anything else. For each difference it decides by what the document means whether the new reading is better, and it checks the PDF page (`pdftocairo -png`) for every doubtful one. Report as a table: document, page, before, after, verdict. Equality with 2.0.0 is not the goal (CLAUDE.md "Correctness is the measure").
- [ ] Table baseline (`bin/corpus tables`) and `bin/corpus pages` (53/53) and `bin/corpus frames` recomputed and written into CLAUDE.md.
- [ ] If the review finds a regression, fix it in the matching task's classes (test first with the real page as fixture), run the proof again.

### Task 7: Versions and finish (controller, with the user)

- [ ] `Profile::STANDARD_VERSION` to `3`, `CacheKey::FORMAT_VERSION` to `3`, tests that pin them; `composer check` green.
- [ ] Final Opus review of the whole branch.
- [ ] `git flow feature finish text-frame`, then ask the user before the release (2.1.0 expected, derived from semver at that time) and before every push.
