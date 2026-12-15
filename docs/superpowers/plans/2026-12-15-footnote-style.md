# Footnotes under a table set in the size of the body (5c-8) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Test first (superpowers:test-driven-development), one commit per task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** The notes under a table whose numbers match the footnote markers of its page are footnotes, also when their type is not smaller than the body text, so that the markers of `bs-p120-kennzahlen` ("design»{^1}", "-{^2}", "(Index){^3}") stay markers and the notes are footnote blocks.

**Architecture:** Only `FootnoteExtractor` changes. Today a note at the foot needs `isInFootnoteStyle()` (in the footnote area of the text frame **and** `fontSize < bodySize - SIZE_TOLERANCE`) and `isSmallOnItsPage()` (smaller than the body size of its page). The size condition is the evidence that stops the numbered paragraphs of a law from becoming footnotes. A second kind of evidence replaces it where the size says nothing: the line is in the footnote area, starts with a number that is a marker of its page, and every number 1..n of the markers of the page has such a line or the numbers go up from 1 without a gap. Which of the two readings is right is measured first (Task 1).

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Context: `CLAUDE.md`, step 5c-6 "Open"; spec of the roadmap row 5c in `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`.

## What is known (measured 2026-12-15)

- bs-budget p120 (`bs-p120-kennzahlen`, 12/19 exact rows): the table is set in 8 to 10 px, the three notes below ("1 Bei dieser Kennzahl ...", "2 Eine Prognose ...", "3 Aufgrund einer Systemumstellung ...") are in the footnote area but not smaller than the body text (`pdftotext -layout`: a wrapped note "gestal-/terische" at an indent of two spaces). `FootnoteExtractor::withRewrittenMarkers` therefore turns the three markers back into plain digits ("design»1", "-2", "(Index)3"), and the notes stay paragraphs.
- zh p1: the real note "1 Die Konsolidierung ..." is a paragraph as well (older than 5c-6; check whether the same cause).
- Counter cases to keep: numbered paragraphs of laws (raised number in the size of the text, `FootnoteExtractor` docblock), explaining lists of margin numbers (`ExplainingListDetector` runs later and takes lists whose numbers are margin numbers of a table; a footnote has its number in the marker of the *text*, not of a table row), numbered list items, the notes of bl-afp that are set in the size of the rows (bl-afp p154: the notes 1 to 3 under the indicator table, which the table end already treats as footnotes by geometry: `TableEnd`).

## Global Constraints

- Branch `feature/footnote-style` (`git flow feature start footnote-style`). Commit messages `Prefix: imperative` with the attribution lines of the session. No push.
- Thresholds are named constants (A5). New code `@internal` where it is a new class; prefer methods of `FootnoteExtractor` unless it grows over the file size limit (`composer check` fails then; split a `FootnoteStyle` class out in that case).
- Standard profile version 13 becomes 14, `CacheKey::FORMAT_VERSION` 13 becomes 14 (Task 3).
- `composer check` passes at the end. A change made for one case produced false results elsewhere more than once: judge on the pages, not only on the table measure.

---

### Task 1: measure (no code change)

- [ ] **Step 1:** For bs-budget p120 and zh p1 print, with a throw-away script in the scratchpad (`/private/tmp/claude-501/s/184242759289/scratchpad`), the `LayoutLine` of each note line: `fontSize`, `height`, `top`, `isInFootnoteArea`, the `bodyFontSize()` of the document and `bodyFontSizeByPage()` of the page, and `markerNumbersByPage()` of the page. Say which condition rejects each note (`isInFootnoteStyle` size, `isSmallOnItsPage`, or `markersByPage` missing).
- [ ] **Step 2:** Over both corpora (`var/corpus/pdf`, `../bs-docs/var/corpus` via the manifest) count the lines that are in the footnote area, start with a number that is a marker of their page, are **not** smaller than the body, and are not taken today. List 30 of them with document and page, and read at least 15 beside the PDF: footnote or not. Write the result into the plan (section "Measured") before Task 2; the condition of Task 2 is chosen from it.

### Task 2: second evidence for a footnote at the foot

**Files:**
- Modify: `src/Structure/FootnoteExtractor.php` (`isInFootnoteStyle()`, `isSmallOnItsPage()`, `takeFootnotesAtTheFoot()`)
- Test: `tests/Unit/Structure/FootnoteExtractorTest.php`

**Rule (to confirm with Task 1):** a line in the footnote area of the frame that starts with the number `n` of a marker on its page, whose size is within `SIZE_TOLERANCE` of the body size of its page (not larger: `fontSize <= pageBodySize + SIZE_TOLERANCE`), is a footnote when the footnote area of that page holds a run of notes numbered `1, 2, ...` or the marker numbers of the page that start there and go up without a gap (a single note "1 ..." counts when the marker `1` is on the page). The continuation lines follow `continuesFootnote()` as before (size of the first line, below the previous line).

- [ ] **Step 1: write the failing tests** (made-up geometry like the neighbouring tests, the p120 numbers as data: body 10, notes 10, markers 8 raised; notes "1 Bei dieser Kennzahl ...", "2 Eine Prognose ...", "3 Aufgrund ..."):
  1. three notes of the body size in the footnote area with markers 1, 2, 3 in a table above: three footnotes, the markers stay markers (`FootnoteMarker::hasMarker` in the table cell text), the text of note 1 holds its wrapped second line;
  2. counter: a numbered paragraph "1 Der Rat beschliesst ..." of a law in the body area (not in the footnote area) stays a paragraph;
  3. counter: a note whose number has no marker on the page ("4 ...", markers 1 to 3) stays a paragraph;
  4. counter: a numbered line larger than the body text stays a paragraph;
  5. counter: notes in the footnote area whose numbers do not start at a marker of the page or have a gap ("2 ..." and "5 ...", markers 2 and 5 only) follow the old rule (stay paragraphs if not smaller).
- [ ] **Step 2:** run `vendor/bin/phpunit --filter FootnoteExtractor`; test 1 fails, counters pass.
- [ ] **Step 3:** implement with named constants; the old small-size path is untouched.
- [ ] **Step 4:** `vendor/bin/phpunit tests/Unit/Structure` passes.
- [ ] **Step 5:** `php bin/corpus run develop HEAD` (library) and `php bin/corpus tables`, `cells`, `columns`, `pages`, `frames`: expect `bs-p120` 12/19 to 19/19 or close, nothing else worse; figures of the other measures unchanged. List which documents changed (counts per kind of block).
- [ ] **Step 6:** commit `Feat: read the notes under a table in the size of the text as footnotes`.

### Task 3: profile, references, proof (main session)

- [ ] Bump `Profile::STANDARD_VERSION` to '14', `CacheKey::FORMAT_VERSION` to 14 (pinned-version tests first). Correct no reference unless the page shows it wrong.
- [ ] Both corpora: `php bin/corpus run develop HEAD` and, for bs-docs, `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`. Cell by cell comparison of `*.tables.json` and a text comparison of `*.txt`: only notes that become footnotes and markers that stay markers may change; no word lost.
- [ ] Read every changed footnote in bs-docs and at least 30 in the library corpus beside their pages: a numbered paragraph taken as a footnote is the failure to look for (laws, `Art.` lists, numbered recitals), and a marker pointing to the wrong note (the number is rewritten document-wide, see `withRewrittenMarkers`).
- [ ] Check the HTML of bs-budget p120 and zh p1 in a browser page (`qlmanage -t -s 1400 -o <dir> <file.html>`): footnote links go to the right note.
- [ ] Opus review, `composer check`, `git flow feature finish` as a call of its own, record the step in `CLAUDE.md` and the session note.

## Open decisions to check during Task 3

- zh p1: if its note is still a paragraph after Task 2, the cause is another one (frame, no footnote area, page 1): record it, do not tune for it.
- If Task 1 shows that the notes of p120 are rejected by `markersByPage` (the markers are in a table cell and `markerNumbersByPage()` does not read table cells), the fix is in `markerNumbersByPage()`, not in the size test: then Task 2 is rewritten from the measure, with the same counter cases.
