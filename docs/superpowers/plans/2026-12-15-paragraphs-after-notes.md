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

**Corrected 2026-12-15 (cause found):** the digits are not plain text in the PDF. `pdftohtml` delivers "2, 3" as one raised small fragment (height 8 beside 10), and `PopplerXmlLayoutReader::isFootnoteMarker()` only accepted a single number (`MARKER_TEXT_PATTERN` `^\d{1,3}$`), so the fragment stayed text. `FootnoteMarker::numbersAfterTheStart()` already finds every marker in a line; it was never given more than one. The fix is in the layout reader. Only bvb p24 ("Gebäude1, 2") stays open: there the digits are no separate fragment but part of one fragment of the size of the text.

**Files:**
- Modify: `src/Layout/PopplerXmlLayoutReader.php` (`MARKER_TEXT_PATTERN` accepts a list, `MAX_NOTES_IN_A_MARKER_LIST` 3, ascending numbers only; `encodedMarkers()` writes one marker per number, separated by ", ")
- Test: `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php` (positives "2, 3", "3, 4", "1, 3", "1, 4", "1, 2, 3"; counter cases "2025, 2026", "93, 3. Etappe", "1/10", "27/26", "2/3", "4, 3", five numbers, and a list of the size of the text)

- [x] **Steps 1 to 4:** tests first, implementation, `vendor/bin/phpunit tests/Unit` passes.
- [x] **Step 5:** both corpora against the result of Task 2 (`df0c289`): bs-budget p50, p63, p235 have their notes as footnotes; every other change listed and read beside its page. The measures of Task 2 step 5 unchanged.
- [x] **Step 6:** commit `Feat: read marker lists as the markers of several notes`.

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

Task 1, 2026-12-15. Base c795bd3 (before step 5c-8), head 20d87f1 (same `src/` as b655ca3). `php bin/corpus run c795bd3 20d87f1` on the library corpus and with `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus`; throw-away scripts built the draft up to `ParagraphBuilder` once with the old `src/` (`git archive c795bd3 src`) and once with the current one.

### Where paragraphs were glued

Library corpus: 2 of 8 documents differ (bs-budget-2027 paragraphs -104, footnotes +125; gr-26.0720.01-bvb-gb paragraphs -11, footnotes +2). bs-docs: 5 of 166 (24.1692.01, 25.5544.02, 26.0645.01, 26.0720.01, 26.5190.01). Most "paragraphs -N" are notes that became footnotes (wanted). Hunks where former paragraphs were joined into one (a new paragraph that holds the beginnings of two or more old ones, notes that became footnotes excluded):

| document | page | old -> new |
|---|---|---|
| gr-26.0720.01-bvb-gb (the same PDF is 26.0720.01 of bs-docs) | p11 | the 9 rows "1 Dreirosenbrücke ..." to "21 Bahnhof St. Johann ... Total" of the tram table: 9 paragraphs -> 1 |
| 26.0645.01 | p15 | "TOTAL ORK p.a." / "ORK-Sekretariat ..." / "TOTAL 2027-2030 ... (bisher6)": 3 -> 1 (the fourth change on the page, "Die unterschiedliche Beitragshöhe ...", is better now: the notes 4 to 6 no longer sit inside that paragraph) |
| bs-budget-2027 | p63 | notes "2 Das Statistische Amt ..." + "3 Kennzahlen ...", and "4 Anzahl thematische ..." + "5 Anzahl einzeln ...": 2 -> 1 twice (notes that stay paragraphs because notes 2, 3 and 4 have marker lists, see below) |

So 3 distinct pages in 3 documents (4 documents counting the bs-docs copy of bvb). 26.5190.01, 25.5544.02 and 24.1692.01 have no glued pair (only notes that became footnotes, 24.1692.01 three characters of text). The detection is by a script over the `.txt` snapshots; a glue that moved the first 25 characters of an old paragraph would be missed, the other hunks of bs-budget (about 20, all "1 ... 2 ..." note paragraphs -> 0 paragraphs) are notes that became footnotes.

### Which measure moved

Per page, printed with `LinePitches` (reflection on the per size key pitch), `usualLineWidthPerPage`, and for each consecutive pair `isABlankLineApart`, `isMoreThanALineApart`, `$isShort`.

| page | measure | old | new | cause |
|---|---|---|---|---|
| bvb p11 (index 10) | pitch of size 9 | 11 | 23 | The only size 9 lines that gave a distance were the four note lines (tops 1115, 1126, 1137, 1148, height 12, distance 11). Now they are footnotes; what is left of size 9 are the 9 table rows, 23 apart. Row to row `dy` 23: old `isABlankLineApart` true (23 > 1.4 * 11), new false (23 < 1.4 * 23), no blank line, no sentence end, rows are wide, so they run on into one paragraph. Usual width unchanged (692). |
| 26.0645.01 p15 (index 14) | pitch of size 15 | 18 | 22 | The note lines (tops 1130 ... 1216) were the size 15 lines with the small pitch; the table rows are 22 apart. `isABlankLineApart` (dy 30 > 1.4 * 18 = 25.2 old, 30 < 1.4 * 22 = 30.8 new) and `isMoreThanALineApart` (dy 21 or 22 > 1.15 * 18 old, < 1.15 * 22 new) both flip. Usual width unchanged (747). |
| bs-budget p63 (index 62) | usual width (90th percentile) | 723 | 545 | The long note lines (the first note is two and a half lines of full width) left the draft; what is left are table rows and short notes. For "2 Das Statistische Amt ..." (width 545) `$isShort` is true old (545 < 0.85 * 723) and false new (545 > 0.85 * 545): the note ends a sentence and is short, so it ended its paragraph; now it does not. Pitch unchanged (14). |

### Verdict on the hypothesis

Confirmed for the measure, but not for the way of counting named in the plan.

1. All three pages are caused by lines that `FootnoteExtractor` took and that the measures used to see. For p15 and p63 the existing route works: passing the lines taken from this state as `$furtherLines` of `LinePitches::of()` gives pitch 18 again and (with the lines added to the usual width) 731, `isShort` true again and the old breaks for every pair that changed on the page (blank / more / short as before).
2. For bvb p11 it does not: `LinePitches::of()` counts a distance between two `$furtherLines` only when it is at least one line height (`$isFurther ? 1.0 : 0.6`, written for cells side by side). The note lines are 11 apart and 12 high, so none counts and the pitch of size 9 stays 23 (checked: `pitchesWithTaken` size 9 = 23). Only when the note lines are merged into the items in page order (the 0.6 rule) the pitch is 11 again. Task 2 must therefore give the footnote lines their own parameter (or merge them into the sequence by position) and not reuse `$furtherLines` with the 1.0 rule.
3. The old pitch of 11 on bvb p11 is itself an accident (a table that is not detected, whose rows are separated because 23 > 1.4 * 11). It is the same kind of accident as before 5c-8, so restoring it is the stated goal ("restore the old paragraph breaks"), but a table whose rows are the only size-9 lines would glue again as soon as no note of that size stands on the page. A sturdier answer for later: a distance between two lines that are 23 apart with a line height of 12 is a pitch of about 2 lines only when something else shows it; do not pursue it in this step.
4. Counting the taken lines in `usualLineWidthPerPage` is needed for p63 and harmless elsewhere (bvb p11 and 26.0645.01 p15: usual width unchanged within 1 to 4 units).

Task 2 therefore stays as written, with one change: `LinePitches::of()` gets the footnote lines as a second parameter that counts like the lines of the draft (threshold 0.6 line heights, in flow order, the null item still keeps them apart from the last line of the draft), or `ParagraphBuilder` merges them by page and top into the item sequence before measuring. Test 2 of Task 2 uses the bvb p11 numbers: size 9 lines, height 12, note lines 11 apart, rows 23 apart, expected: the rows stay separate paragraphs.

### Marker lists

Layout line texts (private use characters written as `<` and `>`), checked on `pdftotext -layout` too. The numbers of a list are plain digits in the text, no marker is found in these lines by the layout reader, so the notes with these numbers have no marker and block their neighbours:

- bs-budget p50: `Durchgeführte Klimawirkungsabschätzungen2, 3 Anz. - - - 30 30` (notes 2 and 3 at the foot: "2 Kennzahlen werden seit 2025 systematisch erhoben." and "3 2024 und 2025 fanden noch keine Klimawirkungsabschätzungen statt (Inkraftsetzung)."; note 1 has the marker `<1>`).
- bs-budget p63: `Bewirtschaftete Datenbestände öffentliche Statistik3, 4 Anz. - 300 307 300 320` (notes 3 and 4; notes 1, 2, 5, 6 have the markers `<1>`, `<2>`, `<5>`, `<6>` on the lines above).
- bs-budget p235: `Rückstände1, 2 Anz. 3’329 3’446 4’045 - -`, `An das Strafgericht überwiesene Anklageschriften1, 3 Anz. 272 271 302 - -.`, and the wrapped label `und Staatsanwälten1, 4` and the label line `Jugendanwaltschaft1, 5` (the markers `1` of the other rows are `<1>`).
- Library bvb p24 and bs-docs 26.0720.01 p24 (same PDF): `Darlehen für Gebäude1, 2 76 020 600 64 553 6...` (a marker list, also in the page text of both corpora).

Shape: a letter or letter-like character directly followed by one or two digits, then one or more groups of `,` + one blank + one or two digits ("n1, 2", "k3, 4", "n1, 3"), at the end of a label or a label line, before the unit "Anz." or the figures. Always ascending. Two numbers in all cases found (never three). A line of this shape that is the row's label, so the numbers lie in the label cell.

Regex over every layout line of both corpora (`(?<![\d.,’'])([^\W\d_]|[)\]%])(\d{1,2})((?:,\s?\d{1,2})+)(?![\d’])`): 11 hits, 8 of them marker lists (the six bs-budget lines above and the two copies of bvb p24); counter cases, 3 hits:

- bl-afp p220 `*Realisierung AV93, 3. Etappe -0.068 -0.0...`, p408 `*Realisierung AV93, 2. Etappe` and `*Realisierung AV93, 3. Etappe` (the project name "AV93" followed by "3. Etappe": the second number is followed by a full stop and a word, so a list needs a second number that is not followed by `.` and a letter; the letter before the digits is upper case "V" there, the true lists have a lower case letter before them).
- Other shapes searched and not present as a list: marker followed by plain numbers (`<2> und 32%` is no list; `<17> /21` of 26.0939.01 p17 is a page reference), numbers separated by `/` or `und` ("Seite1/10", "B27/26", "Q2/3", "GRB19/2/9G": page, budget and project codes, no markers), units (no `m2, 3`), year lists (no hit with the 1 to 2 digit limit), amounts (the lookbehind and lookahead exclude `’` groups). Units written as `m2` or `m3` have no comma after the digit; the single raised-number-in-a-unit case of bs-budget p296 ("m2 pro Arbeitsplatz") is not a list.

Tests of Task 3 use exactly these strings: positives "Klimawirkungsabschätzungen2, 3" (3 and 2), "Statistik3, 4", "Anklageschriften1, 3", "Staatsanwälten1, 4", "Gebäude1, 2"; negatives "AV93, 3. Etappe", "Seite1/10", "B27/26", "Q2/3", a year list "2025, 2026".

### Open after Task 3

- bvb p24 "Gebäude1, 2" stays open: the digits are part of a fragment in the size of the text, the reader cannot tell them from text.
- The HTML writes the ", " between two superscript markers in text size (cosmetic).
- A raised list sticks to the word before it like a single marker (the rule "a marker belongs to the word before it"). `FootnoteMarker::strip` takes a whole list with its comma.
