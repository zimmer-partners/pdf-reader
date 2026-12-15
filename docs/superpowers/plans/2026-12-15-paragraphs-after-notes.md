# Paragraphs after the notes are taken, and marker lists (5c-9) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Test first (superpowers:test-driven-development), one commit per task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** (1) After step 5c-8 `ParagraphBuilder` glues table rows that stood as single paragraphs before (bvb p11, 26.0645.01 p15). Restore the old paragraph breaks. (2) A note whose marker is part of a marker list ("Statistik3, 4") is found, so one note without a marker no longer blocks its neighbours (bs-budget p50, p63, p235).

**Architecture:** Part 1 follows `linesOfExplainingLists`: the notes that `FootnoteExtractor` takes away from the foot of the page are kept as line items in `StructureDraft::$linesOfFootnotes`, and `ParagraphBuilder` counts them in `LinePitches::of()` and `usualLineWidthPerPage()` like the other taken lines. This is a hypothesis: Task 1 measures first which measure changed (pitch or usual width) and why; if the cause is another one, the fix of Task 2 is chosen from the measure and the plan is corrected before code is written. Part 2 only changes `FootnoteMarker::numbersAfterTheStart()` (or its caller in `FootnoteExtractor`), after the pages show the exact shapes.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Context: `CLAUDE.md`, step 5c-8 "Open"; `StructureDraft::$linesOfExplainingLists` and `ExplainingListDetector` as the model.

## Global Constraints

- Branch `feature/paragraphs-after-notes` (`git flow feature start paragraphs-after-notes`). Commit messages `Prefix: imperative` with the attribution lines of the session. No push, no release.
- Thresholds are named constants (A5). New code `@internal`.
- Standard profile version 14 becomes 15 and `CacheKey::FORMAT_VERSION` 14 becomes 15 (Task 4).
- `composer check` passes at the end. Judge on the pages: a change made for one case produced false results elsewhere more than once.
- Reference point for all comparisons: `develop` at b655ca3 (step 5c-8 merged).

---

### Task 1: measure (no code change)

Scratch scripts go into `/private/tmp/claude-501/s/694259475914/scratchpad`.

- [ ] **Step 1:** `php bin/corpus run <commit before 5c-8> develop` on the library corpus and on bs-docs (`--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`; find the commit before 5c-8 with `git log --oneline` — the one before `d0aee47`'s branch point). Compare the `.txt` snapshots with `cmp`/`diff`. List every page where two or more former paragraphs became one (start with bvb p11 and 26.0645.01 p15). Count them per document.
- [ ] **Step 2:** For bvb p11 and 26.0645.01 p15 print, with a throw-away script, what `ParagraphBuilder` sees before and after: `LinePitches` of the page (per size key), `usualLineWidthPerPage`, and for the first glued pair `isABlankLineApart`, `isMoreThanALineApart`, `$isShort`. Say which measure moved because the note lines left the draft.
- [ ] **Step 3:** Write the result into this plan (section "Measured"). If the hypothesis (taken note lines must count in the measures) is wrong, correct Task 2 before going on.
- [ ] **Step 4:** For the marker lists: list the shapes found on bs-budget p50, p63, p235 (`pdftotext -layout` and the layout line text: "Statistik3, 4", "Ertrag1,2", "3 4"?). List every shape the corpora hold (grep the line texts for a letter followed by digits separated by comma) and say which are markers and which are not (a year list "2025, 2026", "m2, 3" units, amounts). Write the shapes and the counter cases into the plan; Task 3 uses them as test data.

### Task 2: the taken notes count in the measures

**Files:**
- Modify: `src/Structure/StructureDraft.php` (property `$linesOfFootnotes`, `withLinesOfFootnotes()`, every `new self` call carries it)
- Modify: `src/Structure/FootnoteExtractor.php` (`apply()` and the two `take...` methods keep the line items of taken notes)
- Modify: `src/Structure/ParagraphBuilder.php` (`apply()`: `$takenLines` also holds `$draft->linesOfFootnotes`; docblock)
- Test: `tests/Unit/Structure/ParagraphBuilderTest.php`, `tests/Unit/Structure/FootnoteExtractorTest.php`, `tests/Unit/Structure/StructureDraftTest.php` if one exists

- [ ] **Step 1: write the failing tests.**
  1. `FootnoteExtractorTest`: a page with a note at the foot and one away from the foot; the result's `linesOfFootnotes` holds the line items of both notes (texts compared, in flow order), the note's continuation lines included.
  2. `ParagraphBuilderTest`: made-up geometry taken from the Task 1 measure (single table-row paragraphs on a page whose notes were taken; without `linesOfFootnotes` the rows glue, with it they stay separate). Use the exact numbers that Task 1 measured on bvb p11.
  3. Counter: a draft with `linesOfFootnotes` that stand on another page than the lines of the paragraph does not change the paragraphs of that page.
- [ ] **Step 2:** run `vendor/bin/phpunit --filter 'ParagraphBuilder|FootnoteExtractor'`; tests 1 and 2 fail.
- [ ] **Step 3:** implement. `StructureDraft` gets the property and `@param list<FlowItem> $linesOfFootnotes the line items that footnotes took, in flow order`, and the `@internal` text names it. `FootnoteExtractor` returns the line items next to the footnotes (the existing arrays carry `position`; keep the `FlowItem` per footnote line). `ParagraphBuilder::apply()` becomes `[...$this->findTakenLinesOfPagesThatAreMostlyTables($draft), ...$draft->linesOfExplainingLists, ...$draft->linesOfFootnotes]`.
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit` passes.
- [ ] **Step 5:** `php bin/corpus run b655ca3 HEAD` on both corpora: the glued pages of Task 1 are separate again; every other change in the `.txt` snapshots is listed and read beside its page (a footnote text that now sits in a measure and moves a paragraph break elsewhere is possible: judge it). `php bin/corpus tables`, `cells`, `columns`, `pages`, `frames`: figures unchanged (tables 22/23, shapes 17/23, exact rows 365/404, 0 missing; cells 235/235; ruled 448/448; columns 35/35; pages 53/53; frames 27/40).
- [ ] **Step 6:** commit `Fix: footnote lines count in the paragraph measures`.

### Task 3: marker lists

**Files:**
- Modify: `src/Structure/FootnoteMarker.php` (`numbersAfterTheStart()`) or its use in `FootnoteExtractor::takeFootnotesAwayFromTheFoot()`, as the shapes of Task 1 require
- Test: `tests/Unit/Structure/FootnoteMarkerTest.php`, `tests/Unit/Structure/FootnoteExtractorTest.php`

- [ ] **Step 1: write the failing tests** with the shapes of Task 1 step 4: each marker list gives all its numbers ("Statistik3, 4" gives 3 and 4); the counter cases of Task 1 (a year list, a unit with a raised 2, an amount list) give none; in the extractor, notes 3 and 4 under a table whose text holds "Statistik3, 4" are both footnotes and the neighbours are no longer blocked.
- [ ] **Step 2:** run the filter; the marker tests fail.
- [ ] **Step 3:** implement with named constants (maximum numbers in a list, separator pattern). No new rule beyond the measured shapes.
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit` passes.
- [ ] **Step 5:** both corpora against the result of Task 2: bs-budget p50, p63, p235 now have their notes as footnotes; every other change listed and read beside its page (the failure to look for: a number list in running text taken as markers, which turns a numbered line into a note). The measures of Task 2 step 5 unchanged.
- [ ] **Step 6:** commit `Feat: read marker lists as the markers of several notes`.

### Task 4: profile, proof, close (main session)

- [ ] Bump the standard profile version to 15 and `CacheKey::FORMAT_VERSION` to 15 (the pinned-version tests first).
- [ ] Both corpora against b655ca3: `diff` of the `.txt` snapshots and a cell by cell comparison of the `*.tables.json`; only paragraph breaks and notes may change; no word lost (compare the word multiset per document).
- [ ] Look at the HTML of bvb p11, 26.0645.01 p15 and bs-budget p50 in a browser page (`qlmanage -t -s 1400 -o <dir> <file.html>`; `th` needs `text-align:left;font-weight:400`).
- [ ] Opus review, `composer check`, `git flow feature finish` as a call of its own, record the step in `CLAUDE.md` and the session note `docs/session-notes/2026-12-14-numeric-tables.md`.
- [ ] Ask the user about 3.1.0 and the push. Neither happens without a yes.

## Not in this plan

- The raised unit on a table row ("m2 pro Arbeitsplatz", bs-budget p296): single case, left open unless Task 3 solves it on the way.
- A note whose continuation line starts with a number (p235), zh p1, plain-number notes smaller than their page (bvb p26): open as in `CLAUDE.md`.

## Measured

(Task 1 fills this in.)
