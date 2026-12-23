# Step 9Ba: Geometry of Rotated Text Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The layout knows every rotated word of a page (box, direction, line, style), narrow upright text is no longer taken for rotated, and the corpus tool records the word boxes.

**Architecture:** The layout reader names the pages with rotated fragments that are not repeated margin furniture and asks, through a second callback beside the one for the drawn rules, for the word boxes of `pdftotext -bbox-layout` of those pages. A matcher joins word boxes and `pdftohtml` fragments into rotated words. Rotated text stays out of the document; later steps (`9Bb`, `9Bc`) read it.

**Tech Stack:** PHP ^8.4, PHPUnit, poppler 26.10 (`pdftotext -bbox-layout`, `pdftohtml -xml`), the corpus tool `bin/corpus`.

**Spec:** `docs/superpowers/specs/2026-12-23-part-9ba-rotated-text-geometry-design.md` (read it whole, with its section "Settled after the builder check"). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`.

## Global Constraints

- Branch `feature/rotated-text-geometry` (`git flow feature start rotated-text-geometry`, the call standing alone). Commits `Prefix: imperative`; code after `docs/coding-guidelines.md` (A1 to C4).
- Units of work are named `9Ba.alpha`, `9Ba.beta`, ...; their points are plain numbers, always named with their task ("`9Ba.beta`, point 3").
- Test first. Fixtures are real public pages; record the source of each beside it. Nothing of the private samples (`docs/private-artefacts`, `var/corpus-private`) enters this repository: no text, no fixture; print numbers only.
- Every new class is `@internal`; the public API does not change (`tests/Unit/PublicApiTest.php` stays green without an edit to its list).
- Thresholds are relative (page width, font height), named constants with a docblock that says where they were measured.
- Pixels of `layout.xml` = points of `-bbox-layout` × 1.5, same origin.
- The further call never fails a conversion and never loses upright text.
- Implementation by Opus subagents (`medium`, `high` for `9Ba.beta` and `9Ba.zeta`), review of each task and of the branch by Fable (`high`); no forks.
- `composer check` is green at the end of every task.

## Review Focus

1. A page whose word boxes are missing (shortfall) but which has fragments without width: it must read exactly as on `develop` (fragments dropped, listed as `rotated`). Test in `9Ba.zeta`.
2. A line of one upright word that is taller than wide ("II.", "(i)") on a page with word boxes: never a rotated word. Test in `9Ba.beta`.
3. A fragment without width that is a single upright character (the stroke of TeX, a speck): read or dropped by the other rules, never listed as `rotated`. Test in `9Ba.zeta`.
4. A document whose call ran out of time: delivered, reported, not cached; one whose single page is over the output limit: delivered, reported, cached. Tests in `9Ba.eta`.
5. An old corpus store without recorded word boxes: `run` works and reports the pages as a shortfall, it does not crash. Test in `9Ba.theta`.

## File Structure

New in `src/Layout/` (all `@internal`): `TextDirection.php` (enum), `BoxedWord.php`, `BoxedLine.php`, `PageWordBoxes.php`, `WordBoxReader.php`, `WordBoxShortfall.php`, `WordBoxScan.php`, `RotatedWord.php`, `RotatedWordStyle.php`, `RotatedTextOfPage.php`, `RotatedTextMatcher.php`, `RotatedTextPages.php`. New in `src/Poppler/`: `WordBoxCollector.php`. Modified: `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php`, `src/Completeness/RemovalReason.php`, `src/Poppler/PopplerPdfTextExtractor.php`, `src/PdfConverter.php`, `src/Corpus/{CorpusStore,PopplerRecorder,PdfRecorder,RecordedPdfTextExtractor,CorpusCommand}.php`, `bin/corpus-structure`, `tools/render-corpus.php`, `tools/check-reading-report.php`, `src/Profile/Profile.php`, `src/Cache/CacheKey.php`. New tool: `tools/rotated-words.php`. Fixtures: `tests/Fixtures/word-boxes/` (one `-bbox-layout` page and the matching `pdftohtml` page per case, with a `SOURCES.md`).

---

### Task 9Ba.alpha: Word boxes read from the XHTML

**Files:** Create `src/Layout/{BoxedWord,BoxedLine,PageWordBoxes,WordBoxReader}.php`, `tests/Unit/Layout/WordBoxReaderTest.php`, fixtures `tests/Fixtures/word-boxes/w9-page-1.bbox.xhtml` (and `SOURCES.md`).

**Interfaces:**
- Produces: `BoxedWord(string $text, float $left, float $top, float $right, float $bottom)`; `BoxedLine(float $left, float $top, float $right, float $bottom, list<BoxedWord> $words)` (never without words); `PageWordBoxes(list<BoxedLine> $lines)`; `WordBoxReader::readPages(string $xhtml, int $firstPageIndex): array<int, PageWordBoxes>` keyed by page index (0-based, as the layout reader counts), boxes in pixels (points × `WordBoxReader::PIXELS_PER_POINT` 1.5). A page element that cannot be read is left out of the result; the method never throws.

- [ ] 1. Record the fixture: `pdftotext -bbox-layout -f 1 -l 1 var/corpus-general/pdf/w9.pdf -`; note command, poppler version and the URL of the manifest in `SOURCES.md`.
- [ ] 2. Failing tests: the fixture gives one page at the given index; the line that holds "Specific" has its words in order and a box 1.5 times the points of the file; entities are decoded; blocks and flows do not matter (a line directly under `<page>` is read too); `readPages('', 0)`, text that is no XML, and a page whose `<word>` lacks `yMax` give no page and no exception; two `<page>` elements give indexes `first` and `first + 1`.
- [ ] 3. Run: `vendor/bin/phpunit tests/Unit/Layout/WordBoxReaderTest.php`, expected red.
- [ ] 4. Implement with `XMLReader` or `DOMDocument` (libxml errors silenced and cleared; no external entities).
- [ ] 5. Green, `composer check`, commit `Feat: read the word boxes of pdftotext`.

### Task 9Ba.beta: Rotated words from boxes and fragments, and the gate

**Files:** Create `src/Layout/{TextDirection,RotatedWord,RotatedWordStyle,RotatedTextOfPage,RotatedTextMatcher}.php`, `tests/Unit/Layout/RotatedTextMatcherTest.php`, `tools/rotated-words.php`; fixtures (bbox and `pdftohtml` page each) for `w9` p1, `zp-lebenslauf` p3, `bl-afp-2027-2030` p137, `de-kindergeld-form` p1, `de-skript-ulm` p7.

**Interfaces:**
- Consumes: `PageWordBoxes`, `TextFragment`, `PageSize`.
- Produces: `enum TextDirection { QuarterTurnLeft; QuarterTurnRight }` (left: counter-clockwise, read from the bottom up); `RotatedWordStyle(float $fontSize, bool $isBold, bool $isItalic)`; `RotatedWord(string $text, float $left, float $top, float $right, float $bottom, TextDirection $direction, int $lineIndex, ?RotatedWordStyle $style)`; `RotatedTextOfPage(list<RotatedWord> $words, list<int> $uprightFragmentIndexes, list<int> $outsideFragmentIndexes, list<int> $unplacedFragmentIndexes)`; `RotatedTextMatcher::match(PageWordBoxes $boxes, list<TextFragment> $fragmentsWithoutWidth, PageSize $page): RotatedTextOfPage`. Every given fragment index stands in exactly one of: covered by a rotated word's line, upright, outside, unplaced.

Rules (spec, "Rotated or not" and "Settled after the builder check"): start of a fragment = (`left`, `top + START_SHARE_OF_THE_HEIGHT × height`), `START_SHARE_OF_THE_HEIGHT` 0.8; it lies in a line when within 1 px across and 0.15 × height along. A line of two or more words is rotated when its words move more along y than along x (up: left, down: right), with or without a fragment. A line of one word is rotated only when a fragment's start lies in it at the lower edge with `left` nearer the right edge (left turn) or at the upper edge with `left` nearer the left edge (right turn); a fragment whose plain `top` is the upper edge of an upright word is upright. A word's style: the fragment that starts inside it, else the last that starts before it in its line, else the nearest of its line, else null; where several start inside, the first. A fragment in a rotated line but in none of its words becomes a word of that line, placed at its start with a box of the line's thickness and the length `height × 0.5 × letters` (the lost ligature). A fragment in no line: outside when its start is outside the page, else unplaced.

- [ ] 1. Record the fixtures (`pdftotext -bbox-layout -f P -l P` and `pdftohtml -xml -i -stdout -f P -l P`), sources noted.
- [ ] 2. Failing tests, one per rule, with the real pages: `w9` p1 gives the words of its side label in order, all `QuarterTurnLeft`, "Specific" italic and not styled by the bold blank fragment; `zp-lebenslauf` p3 gives `QuarterTurnRight` and a word "ﬃ" placed in its line; `bl-afp` p137: the two specks are upright fragments, "BKB" drawn twice is two words of two lines, the turned column heads are words with a style; `de-kindergeld-form` p1: the fragment that starts with a space styles its own word, not "="; `de-skript-ulm` p7: the "6" is an upright fragment and the page has no rotated word; made-up boxes: a line of one upright word taller than wide ("II.") with no fragment is no rotated word (Review Focus 2); a line of one word in each direction with its fragment; a line of two words running up with no fragment has words with style null; a fragment with a start left of the page is outside.
- [ ] 3. Red, implement, green.
- [ ] 4. `tools/rotated-words.php <store> [--document ID]`: for every recorded document, per page with fragments without width, call `pdftotext -bbox-layout` for that page, match, and print numbers only: rotated words, words with a style, lines by direction, upright, outside and unplaced fragments, and words of `pdftotext` in up/down lines that got no `RotatedWord`. No text of any document is printed.
- [ ] 5. **Gate.** Run the tool on `var/corpus-private` (document `gav-personalverleih`, pages 30 to 35) and on the other three stores. Required on the six sideways pages: every word of an up/down line is a rotated word with a direction, at least 95 % have a style. Below that, improve the matching inside this task (for example a fragment that runs across two cells styles both lines) and repeat. Write the table of results under "Result" at the end of this plan. If 95 % cannot be reached by a rule that holds on the other corpora, stop and report to the owner.
- [ ] 6. `composer check`, commit `Feat: match rotated words with their fragments`.

### Task 9Ba.gamma: Narrow upright text is read, squeezed text is not

**Files:** Modify `src/Layout/PopplerXmlLayoutReader.php`, `src/Completeness/RemovalReason.php`; tests in `tests/Unit/Layout/` beside the existing reader tests, `tests/Unit/Completeness/RemovalReasonTest.php`.

**Interfaces:**
- Produces: `RemovalReason::SqueezedText = 'squeezed-text'` (`isLoss()` false); in the reader `isRotated()` becomes "width ≤ 0", and a fragment with a width below `MAX_WIDTH_SHARE_OF_SQUEEZED_TEXT × height × letters` is left out as squeezed text. `MIN_LETTER_WIDTH_SHARE` is deleted.

- [ ] 1. **Measure first** (scratch script, numbers only for the private store): for every fragment that today's rule flags and that has a width > 0, the share `width / (height × letters)`, per document; list the public texts. Expected from the spec: glyph names 0.035 to 0.056, the others 0.12 to 0.13. **Stop condition:** if a fragment that is no glyph name lies below the bound, or one with a width is truly rotated on its page (look at the page), stop and report to the owner. Else fix the bound at the geometric middle of the two groups and write the measure under "Result".
- [ ] 2. Failing tests: "I.I." 11 × 22 px, "⁄" 3 × 23 and ".." 5 × 21 are read; "HOUSE-CHIMNEY" 11 × 20 is left out and listed as `squeezed-text`, not a loss; a fragment with width 0 is still `rotated`; one with a negative width too.
- [ ] 3. Red, implement, green; `composer check`; commit `Fix: read narrow upright text, drop squeezed glyph names`.

### Task 9Ba.delta: Which pages need the word boxes

**Files:** Create `src/Layout/RotatedTextPages.php`, `tests/Unit/Layout/RotatedTextPagesTest.php`.

**Interfaces:**
- Produces: `RotatedTextPages::find(array<int, list<TextFragment>> $fragmentsByPageIndex, array<int, PageSize> $sizesByPageIndex): list<int>` (page indexes, ascending). Constants `MIN_PAGES_OF_REPEATED_FURNITURE` 3, `SHARE_OF_THE_WIDTH_OF_THE_OUTER_MARGIN` 0.1; the height bound is the reader's `MAX_UNREADABLE_HEIGHT` (make it reachable, do not copy the number).

- [ ] 1. Failing tests (made-up fragments): a page with one fragment without width inside the page is named; the same text at the same `left` and `top` on three pages in the outer tenth names none of them; the same on two pages names both; repeated on three pages but in the middle of the page names all three; a page with furniture and one other fragment without width is named; a fragment of height 2 px, one outside the page and one with a width name no page.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: name the pages whose rotated text needs word boxes`.

### Task 9Ba.epsilon: The call in page ranges

**Files:** Create `src/Layout/{WordBoxShortfall,WordBoxScan}.php`, `src/Poppler/WordBoxCollector.php`, `tests/Unit/Poppler/WordBoxCollectorTest.php`; modify `src/Poppler/PopplerPdfTextExtractor.php` and its integration test.

**Interfaces:**
- Produces: `WordBoxShortfall` with `onEveryReading(string $reason)`, `ofThisReading(string $reason)`, `$reason`, `$isSameOnEveryReading` (the shape of `RulesShortfall`); `WordBoxScan(array<int, PageWordBoxes> $boxesByPageIndex, array<int, WordBoxShortfall> $shortfallsByPageIndex)`: every asked page index is in exactly one of the two; `WordBoxCollector::__construct(WordBoxReader $reader, \Closure(int $firstPage, int $lastPage): string $runPdftotext)` and `collect(list<int> $pageIndexes): WordBoxScan`. Constants `MAX_PAGES_PER_CALL` 40, `MAX_GAP_BETWEEN_PAGES_OF_ONE_CALL` 2.
- The closure throws what `ProcessRunner::run` throws; read there and in `PageRulesCollector` how output over the limit is told from a timeout and a failed program, and tell them apart the same way.

- [ ] 1. Failing tests with a fake closure: pages 0, 1, 4 are one call `-f 1 -l 5` and page 2, 3 are not in the result; pages 0 and 9 are two calls; 100 consecutive pages are three calls of at most 40; a range over the output limit is halved until it fits, and a single page over the limit is a shortfall `onEveryReading`; a timeout or a failed program makes the pages of that range and of all ranges not yet read a shortfall `ofThisReading`, pages already read keep their boxes; a page missing from a readable answer (damaged XHTML) is a shortfall `onEveryReading`; no page asked, no call.
- [ ] 2. Red, implement, green.
- [ ] 3. Extractor: `extractLayout` passes `$this->layoutReader->read($xml, $readRules, $readWordBoxes)`; the closure runs `[pdftotext, '-bbox-layout', '-enc', 'UTF-8', '-f', A, '-l', B, $file, '-']` with `limitWithin($budget, timeoutSeconds)` and `maxTextBytes`. (The reader ignores the third argument until `9Ba.zeta`; add the parameter there or here as `?\Closure $readWordBoxes = null`, unused, so this task compiles.) Integration test (needs poppler, as the existing ones): `w9` gives boxes for page index 0.
- [ ] 4. `composer check`; commit `Feat: ask pdftotext for word boxes in page ranges`.

### Task 9Ba.zeta: The layout holds the rotated words

**Files:** Modify `src/Layout/PopplerXmlLayoutReader.php`, `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php` (and whatever builds the draft from the layout); tests beside the existing reader tests.

**Interfaces:**
- Consumes: `RotatedTextPages::find`, `RotatedTextMatcher::match`, `WordBoxScan`.
- Produces: `PopplerXmlLayoutReader::read(string $xml, ?\Closure $readRules = null, ?\Closure $readWordBoxes = null)` with `$readWordBoxes: \Closure(non-empty-list<int>): WordBoxScan`; `PdfLayout::$rotatedWords` (`array<int, list<RotatedWord>>` by page index) and `PdfLayout::$wordBoxShortfalls` (`array<int, WordBoxShortfall>`), both new last constructor parameters with default `[]`, carried by every `with…` method and emptied for a page by `withoutTheContentOfPages()`; `StructureDraft::$rotatedWords`, handed on unread.

The decision about a fragment without width moves behind the parsing of all pages (the pages must be known before the call). The reader may need a small restructure for that; keep the order of the other rules (`findReasonForLeavingOut`) as it is.

- [ ] 1. Failing tests: with a closure that answers the `w9` p1 fixture, the layout has the rotated words of page 0, the document text is unchanged against a reading without the closure, and the list of removed text names the side label line by line (words joined by a space, reason `rotated`) instead of fragment by fragment; with the `de-skript-ulm` fixture the "6" is a fragment of its line and no `rotated` entry exists (Review Focus 3), and the specks of `bl-afp` p137 are listed as `unreadably-small`; a fragment the matcher calls outside is listed `outside-the-page`, an unplaced one `rotated`; with a closure that answers a shortfall, and with no closure, fragments, lines and removed texts equal those of `develop` for the same XML (Review Focus 1) and the shortfall stands in the layout; a document without a fragment without width never calls the closure; a document whose only rotated text is repeated margin furniture never calls it.
- [ ] 2. Red, implement, green.
- [ ] 3. `composer check`; commit `Feat: keep rotated words with their geometry in the layout`.

### Task 9Ba.eta: Shortfalls in the conversion

**Files:** Modify `src/PdfConverter.php` (and the place where `ruledLinesShortfall` decides about caching and the problem report; follow it); tests beside the existing converter tests for the rules shortfall.

**Interfaces:**
- Consumes: `PdfLayout::$wordBoxShortfalls`.

- [ ] 1. Failing tests (Review Focus 4), with a fake extractor as the rules-shortfall tests use: a shortfall `ofThisReading` on any page: the document is delivered, `problemReporter` gets one sentence naming the pages, and the document is not cached; only `onEveryReading` shortfalls: delivered, reported, cached; none: nothing reported.
- [ ] 2. Red, implement, green; `composer check`; commit `Feat: report pages without word boxes and keep them out of the cache`.

### Task 9Ba.theta: The corpus tool records the word boxes

**Files:** Modify `src/Corpus/{CorpusStore,PopplerRecorder,PdfRecorder,RecordedPdfTextExtractor,CorpusCommand}.php`, `bin/corpus-structure`, `tools/render-corpus.php`, `tools/check-reading-report.php`, `README.md` (section of the store); tests beside the existing ones of these classes.

**Interfaces:**
- Produces: `CorpusStore::wordBoxesPath(string $id, int $page): string` (`poppler/<id>/words-<page>.xhtml`, page 1-based as `svgPath`); `PdfRecorder::recordWordBoxes(string $id): void` (records `pdftotext -bbox-layout -f P -l P` for every page whose `layout.xml` holds a `<text>` with `width="0"`, and notes `wordBoxes: true` in `meta.json` so that a second `fetch` records nothing again); `fetch` calls it for new and for old recordings, as it does `recordText`; `RecordedPdfTextExtractor::extractLayout` passes a closure that reads the recorded pages through `WordBoxReader` and answers a page without a file as a shortfall `onEveryReading`.
- The worker runs old git states: it passes the third argument only when the state's reader accepts it (check by reflection, as the worker does for other differences between states).

- [ ] 1. Failing tests: the path; the recorder writes one file per page with a fragment without width and none for other pages (fake process runner); a second call writes nothing; the recorded extractor gives rotated words for a recorded page and a shortfall for a page without a file (Review Focus 5), and a layout equal to before for a document without such pages.
- [ ] 2. Red, implement, green; `composer check`.
- [ ] 3. Run `php bin/corpus fetch` for the four stores (library; `--corpus general`; `--manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private`; the bs-docs manifest with `--store ../bs-docs/var/corpus`, one call each, as the note of `9A` shows). Report the number of files and bytes per store.
- [ ] 4. Commit `Feat: record the word boxes of pages with rotated text`.

### Task 9Ba.iota: Versions, proof and records

**Files:** Modify `src/Profile/Profile.php` (`STANDARD_VERSION` `'35'`), `src/Cache/CacheKey.php` (`FORMAT_VERSION` 42), the reference files `tests/Corpus/losses.tsv`, `tests/Corpus/general/losses.tsv`, `tests/Corpus/losses-bsdocs.tsv`, `CLAUDE.md` (status paragraph), `docs/open-points.md`, `docs/quality-improvement-roadmap.md`, a session note `docs/session-notes/2026-12-23-part-9ba-rotated-text-geometry.md`, this plan ("Result").

- [ ] 1. Raise both versions with the tests that pin them; commit `Chore: raise profile and cache format for 9Ba`.
- [ ] 2. `php bin/corpus run develop HEAD` on the four stores. Read every changed document beside its page (`pdftocairo`). Expected: `bverfg` ("I.I." on four pages), `berkshire-2023` (three slashes), `de-skript-ulm` (".." and the stroke on 17 pages), the 9 private and 8 bs-docs false detections; no other change of a document. Anything else is a fault to fix or to report.
- [ ] 3. `php bin/corpus losses` on the four stores. Look again at the pages of the seven rows with labels cut into pieces (bl-afp pp. 18, 20; bs-budget p32; zp-lebenslauf p3; arxiv-resnet p1; 26.0939.01 pp. 17, 18) and at the `not-rotated` rows, and rewrite their numbers from the page and the list of removed text, never from the measure alone. Check on `awesome-coverletter` p1 that no glyph name stands in the text (the measure cannot see it).
- [ ] 4. `php tools/rotated-words.php` on the four stores through the recorded files: share of rotated words with a style, pages with a shortfall. Time of the call per document with the real extractor on `bl-afp-2027-2030`, `bs-budget-2027`, `us-b` and `gav-personalverleih`.
- [ ] 5. `composer check`; `php bin/corpus tables`, `cells`, `columns`, `pages`, `frames` unchanged against the figures in `CLAUDE.md`.
- [ ] 6. Write the result into this plan, the session note, the status paragraph of `CLAUDE.md`, and move the open points (`docs/open-points.md`: close the points of `9Ba`, add what stays open: slanted text for `9Bc`, 180 degrees, the host comparison at the release, a watermark as a pixel image has no sample). Commit `Docs: record the result of 9Ba`.
- [ ] 7. Whole-branch review (Fable, `high`), fixes, then `git flow feature finish rotated-text-geometry` and push.

## Result

All tasks are built; the measures of the gate and of the bound stand first, the proof of `9Ba.iota` last.

### `9Ba.beta`, point 5: the gate (2026-12-23, poppler 26.10)

**The gate is reached: all 400 words of the private pages have a style, 95 % were required.** The first run reached 340 of 400 (85.0 %): `pdftohtml` joins the two lines at the head of each page (10 words) to one fragment with a width of 18 px for 89 characters, and a fragment with a width did not reach the matcher; the spec ("Decided during the build") now lets it in.

`php tools/rotated-words.php <store>`, pages with a fragment that is far too narrow for its letters:

| | library | general | bs-docs | private (`gav-personalverleih` pp. 30 to 35) |
| --- | --: | --: | --: | --: |
| far too narrow fragments | 2760 | 583 | 451 | 436 |
| of them with a width, several rotated lines joined to one | 0 | 0 | 0 | 6 |
| rotated words (all with a direction) | 2158 | 1237 | 102 | 400 |
| of them made of a fragment (lost by `pdftotext`) | 3 | 0 | 0 | 0 |
| with a style | 2158 (100 %) | 1237 (100 %) | 102 (100 %) | **400 (100 %)** |
| style of a fragment that starts in the word | 2053 | 507 | 102 | 277 |
| style of a fragment before it in the line | 102 | 730 | 0 | 123 |
| style of the nearest fragment of the line | 0 | 0 | 0 | 0 |
| no style (no fragment in the line) | 0 | 0 | 0 | 0 |
| words of the first two rows of styles whose text agrees with the fragment | 2155 | 1237 | 102 | 400 |
| lines turned left / right | 1926 / 64 | 484 / 0 | 91 / 2 | 196 / 0 |
| `against`: base line on the other side | 0 | 0 | 0 | 0 |
| `missed`: words above each other in a line that is not rotated | 0 | 2 | 2 | 0 |
| `tall`: a tall line of one word that is not rotated | 0 | 0 | 0 | 0 |
| fragments upright / outside / unplaced / squeezed | 72 / 1 / 0 / 0 | 31 / 0 / 0 / 3 | 2 / 0 / 0 / 0 | 0 / 134 / 0 / 0 |

Words with a style per private page: 82, 72, 60, 63, 60, 63, all of them. The words counted as `missed` are rightly not rotated: a piece of a large brace with the full stop behind it (`de-skript-ulm` p49) and two words of a street name set at a slant of about 60 degrees (`26.0939.01` p17), which the first run took for turned. The three squeezed fragments are the names of glyphs on `awesome-coverletter` p1.

Seen beside the rendered pages (`pdftocairo`) after the first run: directions and bold or italic are right on `w9` p1, `zp-lebenslauf` p3, `bl-afp` pp. 34, 137, `newsletter-nhcf` p6, `26.1326.01` p11 and `26.0939.01` p17; the rotated lines of the three public stores are the same since, but for the slanted street name. The turned "5" at the left edge of `bl-afp` p405 (as on the 32 landscape pages 405 to 436) is not visible on the rendered page.

### `9Ba.gamma`, point 1: how narrow upright text is (2026-12-23, poppler 26.10)

The fragments with a width that the rule before this step (0.15) took for rotated, by the share width / (height x letters):

| Share | Text | Place | Read now |
| --- | --- | --- | --- |
| 0.011 | two rotated lines joined to one (9 fragments, 3 of them outside the page) | `gav-personalverleih` | no, `rotated` |
| 0.035, 0.042, 0.056 | the glyph names "GITHUB-SQUARE", "HOUSE-CHIMNEY", "LINKEDIN" | `awesome-coverletter` p1 | no, `rotated` until `9Ba.zeta` |
| 0.081 to 0.150 | 60 fragments in Arabic | `un-ar` (out of scope) | yes |
| 0.119 | ".." | `de-skript-ulm` p43 | yes |
| 0.122 | a zero-width space and "." | `25.0711.01` p22 | yes |
| 0.125 | "I.I." | `bverfg` pp. 14, 47, 62, 104 | yes |
| 0.125 to 0.136 | "fein", "eld", "ing", "1/2", "/15"; "5/4", "32" (pieces of slanted labels, `9Bc` decides) | `26.0939.01` pp. 17, 18 | yes |
| 0.130 | "⁄" | `berkshire-2023` pp. 10, 11, 15 | yes |

The bound is 0.08 (`TextFragment::isFarTooNarrow()`): the geometric middle of 0.056 and 0.119 is 0.082. The layout reader has no word boxes before `9Ba.zeta`, so it lists every far too narrow fragment as `rotated`; the reason `squeezed-text` exists and gets its texts there.

The matcher calls a fragment with a width squeezed when its whole width lies in an upright word and the box of that word lies within the height of the fragment (1 px): on `awesome-coverletter` p1 the fragments reach from 107 to 127 px, their words from 114.8 to 126.7, and they stand at 587 to 598, 711 to 720 and 785 to 794 px in words from 586.9 to 688.0, 710.8 to 761.8 and 784.6 to 835.6. Everything else on the page stays unplaced. Counted again: 3 squeezed there; `gav-personalverleih` 400 of 400 words with a style, none squeezed.

### `9Ba.iota`: the proof (2026-12-23, poppler 26.10, develop b9544d6 against 29c3459)

**Documents.** `bin/corpus run develop HEAD`: library 0 of 8 changed, private 0 of 8, general 4 of 65, bs-docs 1 of 166. Every change was read, those of `bverfg` and `25.0711.01` beside the rendered page:

| Document | What came in | Judgement |
| --- | --- | --- |
| `berkshire-2023` | three fraction slashes ("1⁄3" instead of "1 3") | right |
| `bverfg` | the heading "I." of four pages, as a paragraph "I.I." | the text was lost before; doubled and no heading is the known fault of bold text drawn twice (part 10) |
| `de-skript-ulm` | the stroke of the sign for not equal, as "6" ("x 6= 0" instead of "x = 0"), and ".." | the sentence no longer says the opposite; the font names the stroke "6" (part 10); on two lines of page-wide formulas the "6" stands apart from its "=" |
| `un-ar` | 60 pieces in Arabic | out of scope |
| `25.0711.01` | the full stop at the end of a sentence (p22) | right |

One guardrail violation, `words un-ar` (16343 to 16349 with a reason or without), out of scope. `26.0939.01` keeps its document: the slanted pieces read now lie inside the map.

**Words lost without a reason**: library 386 to 239, general 17944 to 17950 (`un-ar` +9, `arxiv-resnet` -2, `newsletter-nhcf` -1), bs-docs 594 to 557. The numbers over the bars of bs-budget and the labels of the network maps are listed as whole words now instead of pieces (bs-budget 158 to 21, 26.0939.01 102 to 73).

**Reference of losses**: 37 of 86 pages right (34 before): library 10/21, general 19/39, bs-docs 8/14, private 0/12. The rows of the seven pages with labels cut into pieces were counted again on the rendered pages; `not-rotated` 5/6 (2/6 before), the one left (`de-skript-ulm` p36) loses "für" and "über" to loose accents (part 10). On p17 and p18 of `26.0939.01` only labels set at a slant are still in pieces. No glyph name stands in the text of `awesome-coverletter`.

**Rotated words in the layout** (`PdfLayout::$rotatedWords`, real reader and real `pdftotext`): 2462 words on 137 pages (library 1598, general 362, bs-docs 102, private 400), each with a direction and a style. The reader asks for the word boxes of 156 pages (`RotatedTextPages`); the other 19 hold only narrow upright signs, squeezed glyph names or nothing visible.

**Pages with margin furniture only are not asked** (by design, see the spec): their side tabs and printer's lines (`bl-afp` 176 pages, `bs-budget` 165, `us-b` 175) have no rotated words in the layout, only `rotated` entries, fragment by fragment, in the list of removed text. `9Bc` has to start from that.

`tools/rotated-words.php` counts more: every recorded page with a fragment that is far too narrow (672 pages), the furniture included. There, too, every one of the 3897 words has a style and no page is without word boxes.

**Time of the calls** (real `pdftotext`, the pages the reader asks for):

| Document | Pages asked | Calls | Time | Whole layout reading |
| --- | --: | --: | --: | --: |
| `bl-afp-2027-2030` | 87 | 31 | 1.6 s | 21.4 s |
| `bs-budget-2027` | 15 | 7 | 0.4 s | 19.2 s |
| `us-b` | 0 | 0 | 0 s | 6.4 s |
| `gav-personalverleih` | 6 | 1 | 0.06 s | 1.0 s |

No shortfall. A budget of its own is not needed: the calls run within the budget of the conversion. Asking for all 263 recorded pages of `bl-afp` would take 1.9 s. Peak memory of the layout reading: `bl-afp` 83 MB, `bs-budget` 62 MB (with the PDF itself, 10 and 4 MB).

**Unchanged figures**: tables 39/39 found, 36/39 shapes, 627/648 rows, 0 missing; cells 9/9 (235/235) and bs-docs 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40. `composer check` and `composer test:integration` are green.

### `9Ba.iota`, point 7: the review of the whole branch (2026-12-23)

Fable found no fault of the reading on the four stores. Fixed: a text of several letters without a width could be read as an upright character (no case in the stores); `bin/corpus run` now shows the messages of its workers, so pages read without word boxes are named; a fault in the matching costs the rotated words of its page, never the conversion; the reason of such a fault holds no path. Corrected: this record had named the counts of the tool as those of the layout. The rest stands in `docs/open-points.md`.
