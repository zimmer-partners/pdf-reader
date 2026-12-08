# Page Numbers and Running Headers Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking. Spec: `docs/superpowers/specs/2026-12-07-page-numbers-design.md` (read it first, with CLAUDE.md and `docs/coding-guidelines.md`).

**Goal:** `PageNumberReading::NumberingScheme` in the profile: find the page number scheme per document and remove page numbers and running headers with it; it became the standard on 2026-12-08 (`Pattern`, the old reading, stays until 2.0); bs-docs changes on 12 of 166 documents, the library corpus on 4 of 8.

**Architecture:** `PageNumberAnalysis` (internal) measures the fragments of the layout reader like `ColumnAnalysis` does and puts its result into the `PdfLayout`; a stage `PageNumberRemover` replaces `RunningHeaderRemover` in a `NumberingScheme` profile; the corpus worker writes `<id>.pages.json`, `bin/corpus pages` scores it against `tests/Corpus/pages.tsv`, `bin/corpus run --pages pattern|numbering-scheme` runs both readings.

**Tech Stack:** PHP ^8.4, PHPUnit 13, PHP-CS-Fixer, PHPStan level 8 (baseline of 26 entries must not grow), poppler 26.10, `composer check`.

**Rules for every task:** branch `feature/page-numbers` (git flow); test first; one commit per step group with `Prefix: imperative` and the two lines `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>` and `Claude-Session: https://claude.ai/code/session_019wWqDgoNi36bYNB4FvabuQ`; no push; `composer check` green at each commit; after each task `php bin/corpus run 1.3.0 HEAD` must show the 8 library documents unchanged (standard reading); fixtures are real pages under 42 KB with an entry in `tests/fixtures/SOURCES.md`; all new classes `@internal` except `PageNumberReading`. Work after the pattern of part 3 (`ColumnReading`, `ColumnAnalysis`, `ColumnJsonFormatter`, `SnapshotColumnScorer`, `ColumnMeasure*`, `run --columns`): copy its structure and names where they fit.

### Task 1: The switch in the profile
**Files:** create `src/Profile/PageNumberReading.php`; modify `src/Profile/Profile.php`, `src/Cache/CacheKey.php`, `tests/Unit/PublicApiTest.php`, profile and cache key tests.
- [ ] Enum `NumberingScheme` (standard since 2026-12-08), `Pattern`; `Profile` trailing parameter `$pageNumberReading`, kept by all `with…` methods; version `2` and suffix `+page-numbers-pattern` for `Pattern` (joined with `+columns-measured` when both); `CacheKey` carries the reading for both values (`FORMAT_VERSION` 2).
- [ ] Tests: default, suffixes (each alone and both), cache key separation, `PublicApiTest` lists the enum. Commit `Feat: add PageNumberReading to the profile`.

### Task 2: The analysis
**Files:** create `src/Layout/PageNumberAnalysis.php` and small value objects (`PageNumberingScheme`, `PageNumberSection`, `PageNumbers` per page; names after A1); tests with hand-made fragments and real-page fixtures (`tests/fixtures/layout/pages/*.xml`: budget report page with offset 2, Finanzkommission page `Seite n/72` and one of the restart part `Seite n/10`, EFD `n/5`, BVB spread, a page without number, a letter-spaced `1 0` if one exists in the corpus).
- [ ] Candidates in the fixed 12 % zone, forms from `Conventions` (`pageNumberPattern`, `labelledPageNumberPattern`, `Seite 040`, gaps in digits); sections with constant offset and same zone/side or alternating sides; restart starts a new section; pages without candidate inside a section allowed; spreads: use the gutter x of `ColumnAnalysis` (`Region::spreadGutterX`) to give each half its number; unclear sections give "none".
- [ ] Failing tests first for each rule, then code; a candidate that does not fit its section is dropped and never forces an offset. Commit per rule group.

### Task 3: Wire the analysis into the layout reader
**Files:** modify `src/Layout/PdfLayout.php`, `PopplerXmlLayoutReader.php`, `PopplerPdfTextExtractor.php`, `PdfReader.php` (trailing optional parameters as for `ColumnReading`), tests.
- [ ] Reader runs the analysis only with `PageNumberReading::NumberingScheme`; result in the `PdfLayout` (null without); `PdfReader` passes `$profile->pageNumberReading`; `Pattern` does not touch the analysis. Commit `Feat: measure the page number scheme when the profile asks for it`.

### Task 4: The stage and the page of a block
**Files:** create `src/Structure/PageNumberRemover.php`; modify `FlowItem` (internal fields `printedPage`), the draft builder that creates `FlowItem`s, `Profile::standard()` (stage list by reading), tests.
- [ ] Removes the marked fragments/lines; running header with number and title: removed when in the zone, the number is the expected number of the page, and the rest (digits ignored) recurs on neighbouring pages (at least two other pages within the section); otherwise kept; counter-example test: a table of contents entry "3.12 Titel 303" on another page stays. Lines without a number: repetition rule of `RunningHeaderRemover` unchanged (reuse, no copy).
- [ ] `FlowItem` carries PDF page and printed page internally; not written to output; `TextBlock` and the schema stay unchanged. Commit per step; proof: standard unchanged.

### Task 5: Measure, worker and report
**Files:** create `src/Corpus/PageReference*`, `PageMeasure*`, `PagesJsonFormatter`, `SnapshotPageScorer`, `PageMeasureReport`; modify `bin/corpus`, `bin/corpus-structure` (5th argument `pattern|numbering-scheme`, validated, always passed on; a git state without `PageNumberReading` runs with its own reading), `CorpusRun`, README help text.
- [ ] `<id>.pages.json` only when the layout has an analysis: per page printed number(s) and the header/footer lines that stay in the output; `bin/corpus pages [SNAPSHOT] [--pages FILE]` prints `pages right: scheme n/N` and the number of header/footer lines left; `run --pages pattern|numbering-scheme` (HEAD, BASE follows it unless `--base-pages`; snapshot name gets `-numbering-scheme`).
- [ ] Format of `tests/Corpus/pages.tsv`: `document id`, `PDF page`, `expected` (number, `-`, or `a+b` for a spread), `note`; loader test: committed file loads and its document ids are in the manifest. Commit.

### Task 6: Reference of pages (needs the user)
- [ ] Claude drafts `tests/Corpus/pages.tsv` (about 30 pages over the library corpus incl. restart, spread, no-number pages, EFD, Zürich) with page images in a review page in the scratchpad; the user confirms it; commit `Test: add the reference of pages`. Do not tune before it is confirmed.

### Task 7: Tuning and proof
- [ ] Tune the analysis constants only against the confirmed reference, each change one commit with before/after figures from `bin/corpus pages`.
- [ ] Proof (first plan; the standard changed later, see the goal): `Pattern` unchanged on the library corpus (8) and bs-docs (166: `--store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv`), tables baseline unchanged (3/20, 0/20, 0/391, 108); `run --pages numbering-scheme`: eye check of every removed line that is not a bare page number (list it), text and table guardrails; report remaining header/footer lines.
- [ ] README and CLAUDE.md (part 4 done on the branch, `NumberingScheme` standard since the flip, `Pattern` the old path to go in 2.0, old paths left standing, next part 5 incl. the replacement of the 12 % zone), commit `Docs:`.

### Task 8: Review and release
- [ ] Opus review of the whole branch; fix findings; ask the user; `git flow feature finish page-numbers`, `git flow release start 1.4.0`, `git flow release finish -m "Release 1.4.0" 1.4.0` (separate commands); ask before the push.
