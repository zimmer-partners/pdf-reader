# Notes and their neighbours (5c-10) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans. Test first (superpowers:test-driven-development), one commit per task. Steps use checkbox (`- [ ]`) syntax.

**Goal:** Close the small open points about footnotes, explaining lists and table headers that the corpora show on real pages (spec: `docs/superpowers/specs/2026-12-15-notes-and-neighbours-design.md`).

**Architecture:** Five independent tasks, each measure first. Task 1 changes the continuation test in `FootnoteExtractor::takeFootnotesAwayFromTheFoot`. Tasks 2 to 5 start with a measure that decides whether a rule exists at all; a task whose measure shows no rule that is right on both corpora is dropped and written into `CLAUDE.md` as open. Where this plan gives code, it is the hypothesis; the measure of the task step 1 may correct it, and then the plan is corrected before code is written.

**Tech Stack:** PHP 8.4, PHPUnit. Follow `docs/coding-guidelines.md`. Context: `CLAUDE.md`, steps 5c-5 to 5c-9 ("Open" lines).

## Global Constraints

- Branch `feature/notes-and-neighbours` (`git flow feature start notes-and-neighbours`). Commit messages `Prefix: imperative` with the attribution lines of the session. No push, no release, no `git flow feature finish` without the user's yes.
- Thresholds are named constants (A5). New code `@internal`. No new public API.
- Reference point for all comparisons: `develop` at 0284692 (step 5c-9 merged plus spec). Run `php bin/corpus run 0284692 HEAD` for the library corpus and the same with `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus` for bs-docs. `php bin/corpus tables` measures the snapshot of the last `run`.
- Gate of every task (all must hold, else the task is reverted and its finding written into `CLAUDE.md` as open, as task 3 of 5c-4):
  - cells 235/235, ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40 unchanged or better;
  - tables not worse than 22/23 found, 17/23 shapes, exact rows 365/404, 0 missing numbers;
  - both corpora compared cell by cell (a few lines of Python over `*.tables.json` of two snapshots; `bin/corpus diff` sees neither header flags nor moved labels), no word lost, no false note or table;
  - the changed pages looked at: `qlmanage -t -s 1400 -o <dir> <file.html>` (Safari screenshots came out black). `th` needs `text-align:left;font-weight:400` in a test page.
- Test fixtures are real fragments of the page, source recorded next to them (exception to A11 and A13). Corpus references in `tests/Corpus/` are corrected only from the PDF page, never from the output.
- Scratch scripts go into the scratchpad directory of the session, not into the repository.
- If any task changes the reading, the standard profile version (`Profile::STANDARD_VERSION`, now `'15'`) and `CacheKey::FORMAT_VERSION` (now 15) go to 16 once, in Task 6.
- `composer check` passes at the end.

---

### Task 1: a continuation line that starts with a number

Case: bs-budget p235 "1 Ziff. 3 GOG)." ends a note early and becomes a stray paragraph.

**Files:**
- Modify: `src/Structure/FootnoteExtractor.php` (`takeFootnotesAwayFromTheFoot`, the continuation condition near `FootnoteMarker::leadingNumber($line->text) === null`)
- Test: `tests/Unit/Structure/FootnoteExtractorTest.php`; real page in `tests/Unit/Structure/FootnoteExtractorRealPagesTest.php` if the fixture of bs-budget p235 is small enough (no file over 1 MB)

- [ ] **Step 1: measure.** Print, with a scratch script, for p235 and for every line in both corpora that (a) has a leading number, (b) has no marker of that number on the page (`markers === []`) and (c) lies directly under an open away-from-the-foot note within `MAX_LINE_DISTANCE_IN_LINE_HEIGHTS` and the size of its first line: document, page, text. Read each against its page. Write into this plan, section "Measured 1", which are continuations and which are not (street list rows of 26.0939.01, numbered notes whose marker is missing, rows of lists).
- [ ] **Step 2: write the failing tests.**
  1. p235 shape: note "3 ... GOG" with marker 3, next line "1 Ziff. 3 GOG)." in the note's size, within the distance, no marker 1 on the page: one footnote whose text ends with "1 Ziff. 3 GOG).", no stray paragraph.
  2. Counter: the same next line, but a marker 1 exists on the page: it starts note 1 (as today).
  3. Counter: the line is further away than the distance, or in another size: it stays a paragraph.
  4. Counter: street list rows "23 Forellenweg", "24 Gartenweg" (26.0939.01 shape, `isBetweenNumberedLinesWithoutMarkers`): no note.
- [ ] **Step 3:** `vendor/bin/phpunit --filter FootnoteExtractor`; test 1 fails, 2 to 4 pass.
- [ ] **Step 4: implement.** Hypothesis: when `$start !== null` but `$markers === []`, the leading number is no note start, so the continuation test may run. Replace the condition `FootnoteMarker::leadingNumber($line->text) === null` by `($start === null || $markers === [])` combined with the existing `$openFootnote ... continuesFootnote(...)` conditions (`$start` and `$markers` are the variables above it; `$start` is only set for lines below the body size, so a line outside that branch is unchanged). Keep `continuesFootnote` as it is. Correct this if Step 1 shows other shapes.
- [ ] **Step 5:** `vendor/bin/phpunit tests/Unit` passes. Run the gate on both corpora. Every line that changed class is listed in the plan under "Measured 1" and read beside its page.
- [x] **Step 6:** commit `Fix: a numbered line continues the note above it when no marker fits`.

**Measured 1** (2026-12-15). A temporary probe in `takeFootnotesAwayFromTheFoot` logged every line with a leading number, no marker of that number left (`$markers === []`), under an open away-from-the-foot note and passing `continuesFootnote`, over the library corpus (8 documents) and bs-docs (166). Exactly one hit in both corpora: bs-budget-2027 page 235, "1 Ziff. 3 GOG)." under note 2 ("... (§ 98 Abs."). Read beside the page (`pdftotext -layout`): a true continuation, the note is "... (§ 98 Abs. 1 Ziff. 3 GOG)." Correction of the hypothesis: p235 does have a marker 1 ("Jugendanwaltschaft1, 5"), but note 1 ("1 Keine Prognose möglich") has claimed it already, so `$markers` is empty for the later "1 Ziff." line; the condition is the same. Two guards were added after review: a line that starts with a raised marker, or with the number after the open note's number, is a sign of a note start and never a continuation (p235 is unaffected: open note 2, line 1). The street list of 26.0939.01 is no hit (its rows are nulled as rows of a list, so `$start` is null and they cannot continue a note; the unit test `testStreetNamesBelowANoteStayParagraphs` covers a list directly under a note). Numbered notes whose marker is missing did not occur under an open note in either corpus.

Gate against 0284692: library corpus 1 of 8 changed (bs-budget-2027: one paragraph less, footnote 2 longer by "1 Ziff. 3 GOG)."), bs-docs 0 of 166; `*.tables.json`, columns, pages and frames files byte-identical; cells 235/235, ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40, tables 22/23 found, 17/23 shapes, exact rows 365/404, 0 missing.

### Task 2: markers in text-size fragments and units

Cases: bvb p24 "Gebäude1, 2" (the digits are part of a fragment of text size, so `PopplerXmlLayoutReader` sees no marker); bs-budget p296 "m2 pro Arbeitsplatz" (a unit with a raised 2 that a note numbered 2 claims).

**Files:**
- Modify: `src/Layout/PopplerXmlLayoutReader.php` and/or `src/Structure/FootnoteExtractor.php`, `src/Structure/FootnoteMarker.php` (decided by the measure)
- Test: matching unit tests with the real fragments

- [ ] **Step 1: measure.** For both cases print the raw `pdftohtml -xml` fragments of the line (font id, top, height, text) and the layout line (runs, sizes). List in both corpora every fragment that ends a word and carries digits only in the same fragment (shape `\p{L}\d{1,3}(, \d{1,3})*`) and every unit-like raised digit ("m2", "m3", "km2", "CO2"). Decide which are markers by the page (does a note with that number exist?). Write the shapes and counter cases into the plan, section "Measured 2".
- [ ] **Step 2:** decide: if a geometric rule (baseline offset or run height of a digit inside a fragment) separates markers from units on every listed case, write the failing tests with the real fragments and the counter cases (units stay text, years "2025, 2026" stay text) and implement the rule as a named constant. If no rule is right on both corpora, drop the task: skip Steps 3 to 6, write the finding under "Measured 2" and record it for `CLAUDE.md`.
- [ ] **Step 3:** run the new tests, see them fail. **Step 4:** implement the minimum. **Step 5:** gate. **Step 6:** commit `Fix: <what the measure decided>`.

**Measured 2** (2026-12-15). Scan of the raw `pdftohtml -xml` of both corpora (library 8, bs-docs 166 documents).

*bvb p24 "Gebäude1, 2" (DROPPED).* The digits are inside one fragment: `<text top="396" left="145" width="123" height="15" font="1">Darlehen für Gebäude1, 2</text>`; font 1 is size 11, and a plain row of the same font ("Garantie- und Haftungsfälle") has the same height 15. Nothing in the XML (height, top, font) tells the digits from the letters: no baseline offset, no run height. The same shape occurs in bvb p20 "Kursverluste1", p21 "Anlagen1", p22 "Zugänge1", "Umbuchungen2", "Abschreibungen3", p23, p24 "Fahrzeuge1", p25, p29 "Rollmaterial5" (markers, each with a note on the page), and as counter cases bl-afp p261/p421/p422 "Et1", "Etappe1", "Kriegackerstr30", "Bus80/81", bs-budget p339 "eSozial2", p362 "Planet13", p89 "HRMS2" (names, no note). A rule by text shape plus "a note with that number exists" would be a guess on names such as "HRMS2" or "eSozial2" when a page has a note 2; it is no geometric rule, so no code change. Would need word boxes of a second tool (`pdftotext -bbox` or the content stream), a larger change.

*Units ("m2", "m3", "km2").* In both corpora the exponent is a separate fragment, 8 to 10 px beside 14 to 19 px text, in the same shape as a marker (height below 0.85 of the row, middle above the row middle, gap 0): bl-afp p11 "km"+"2", bs-budget p296 and p305 "m"+"2", fkom none (p29 "500m2" is one fragment, stays text), bs-docs 23.5237.02 p27 "37 km"+"2" (and 3 copies), 24.5488.01 p20, 25.1827.01 (about 15 places), 26.0555.01 (about 15), 26.0543.01 p24 "Mio. m"+"3" (7 places), 26.0720.01 and bvb p27 "m2" inside the text, 26.1326.01 p29, 26.5100.02 p1, 26.5287.02 p4, 26.5307.02 p1 "CHF/m"+"2". Geometry is the same as a marker's in every case, so no geometric rule exists. What separates them is the word before: a length symbol of its own ("m", "km", "cm", "dm", "mm", not the end of "Gremium") directly followed by a raised "2" or "3". That is vocabulary, not geometry; it is right on every listed case (no marker of the corpora follows a bare length symbol) and cheap, so it was built (`EXPONENT_TEXT_PATTERN`, `UNIT_SYMBOL_PATTERN`, `PopplerXmlLayoutReader::isExponentOfAUnit`). Still open: "CO2" in one fragment, "m" with a space before the digit.

*Gate (against e9068e4).* Library corpus: 7 of 8 unchanged, bs-budget-2027 text -5: p296 "Flächeneffizienz: m{^2} pro Arbeitsplatz" is "m2 pro Arbeitsplatz" now and note 2 is no longer claimed by the unit (the line "Flächeneffizienz: m2 pro Arbeitsplatz{^120}" keeps its real marker); tables.json differs only there. bs-docs: 165 of 166 unchanged, 26.5100.02 p1 "600'000 m{^2} Flächen" is "600'000 m2 Flächen" now (a false marker on a page with a note 2). No word lost; tables 22/23, 17/23, 365/404, 0 missing; cells 235/235, ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40.

### Task 3: notes 9 and 10 fused into one row of an explaining list

Cases: bl-afp p165, p180, p184, p361 (two such lists are paragraphs now).

**Files:**
- Modify: `src/Structure/ExplainingListFinder.php` (259 lines), maybe `ExplainingListLine.php`
- Test: `tests/Unit/Structure/ExplainingListDetectorTest.php`

- [ ] **Step 1: measure.** For each of the four pages print the layout lines of notes 8 to 11 (runs with left edge, width, text) and the row the finder builds. Say why 9 and 10 fuse: same line, a number read as part of the text, or a missing break by gap. Write it into "Measured 3".
- [ ] **Step 2: failing test** with the real runs of one page (source recorded) and a counter case where two numbers belong to one amount ("1 500") and stay one row.
- [ ] **Step 3: implement** the split by gap and number sequence, in the way of `FusedCells` (a split only where both parts are a cell/row start of the expected next number). **Step 4:** unit tests pass. **Step 5:** gate; read the four pages and all changed lists beside their pages. **Step 6:** commit `Fix: split notes that were read as one row of an explaining list`.

### Task 4: wrap gaps and a table not found

Cases: bl-afp p140 (a wrapped line that is only a number), p164 ("FamZulagen NE" and a few wraps), p172 (the rest of a margin cell on the wrapped line); `fkom-p50` (the table is not found).

**Files:**
- Modify: `src/Structure/TableDetector.php` (`wrapsBelowItsRow`), `src/Structure/TableBuilder.php` (`cellOfTheLabelOf`) as the measure decides
- Test: `tests/Unit/Structure/TableDetectorTest.php`

- [ ] **Step 1: measure each page on its own.** For p140, p164, p172 print the lines around the gap with `top`, `height`, `left`, weight, run structure and the pitch rule values used by `wrapsBelowItsRow` (0.95 of the row pitch, 1.05 under a code). For `fkom-p50` print why the candidate is refused (`TableBuilder`, `TableMeasure`, `TableEnd`). Write each cause into "Measured 4".
- [ ] **Step 2:** each page with a rule that is clearly right gets a failing test with real fragments plus a counter case (a non-bold group title at the label's left edge tighter than the rows must stay a title where geometry can tell). A page without such a rule is dropped and written down.
- [ ] **Step 3 to 6:** implement per page, unit tests, gate, one commit per rule (`Fix: ...`).

### Task 5: header label "F 2030 B" and the number column of zh p10

Cases: "F 2030 B" stays one header label where the table has no margin numbers (5c-5); zh p10 mixes row numbers (9510 ...) in the number column and group rows (9690 ...) whole in the label column (5c-7c).

**Files:**
- Modify: `src/Structure/TableHeader.php`, `src/Structure/AccountNumberColumn.php` as the measure decides
- Test: `tests/Unit/Structure/TableHeaderTest.php`, `tests/Unit/Structure/AccountNumberColumnTest.php`

- [ ] **Step 1: measure.** List every header label with a trailing tab letter in both corpora ("F 2030 B", "Stellenplan B", with and without margin numbers) and read each beside its page; list the account number columns of zh p10 and every table of zh with group rows. Write into "Measured 5" what is right today and what the proposed rule would change.
- [ ] **Step 2:** only with a clear proof on the pages: failing tests (with the real texts and counter cases such as a year with a letter that is a real label), implement, gate. Without it: drop and write down. This task has the highest risk of wrong columns; run it last and review every changed table beside its page.
- [ ] **Step 3 to 6:** tests, implement, gate, commit `Fix: ...`.

### Task 6: profile, proof, review, close (main session)

- [ ] **Step 1:** if any task changed the reading: `Profile::STANDARD_VERSION` `'16'`, `CacheKey::FORMAT_VERSION` 16 (check the tests that pin them), commit `Chore: bump the standard profile and the cache format to 16`.
- [ ] **Step 2:** full run of both corpora against 0284692, `bin/corpus tables`, `cells`, `columns`, `pages`, `frames`; the figures go into `CLAUDE.md`. Cell by cell comparison of both corpora.
- [ ] **Step 3:** an Opus subagent reviews all differences beside their pages (list of changed pages from the comparison) and the code; fix its findings.
- [ ] **Step 4:** `composer check` passes. Update `CLAUDE.md` (a section "Step 5c-10" with figures, differences and open points; the status of dropped tasks as open) and the session note `docs/session-notes/2026-12-14-numeric-tables.md`; commit `Docs: record step 5c-10`.
- [ ] **Step 5:** ask the user before `git flow feature finish` (its own call) and before any push or release.

**Measured 3** (2026-12-15, DROPPED). Read at 7d7f1f7 (`bin/corpus run 7d7f1f7 HEAD`, snapshot `HEAD-7d7f1f7`) and at 0284692 (`tables.json` and `.txt` of bl-afp), with `pdftotext -layout` of the four pages.

*The fusion does not exist in either state.* In the layout of all four pages notes 8 to 11 are lines of their own (p165 at 34, 36, 38, 40; p180 at 8 to 11 and at 82 to 86; p184 at 39 to 44; p361 at 39 to 42; the number in its own run or at the start of the text, one note per line, text continues on the following line at the text edge). The finder builds:

- p165: one table, 13 rows; rows 8, 9, 10, 11 are separate, row 9 ends with "pro Fall zurückzuführen." (166 characters), row 10 starts with "Die Beiträge vom Bund" and ends with "Gesundheitskosten angenommen." (223 characters).
- p180 (first list, notes 7 to 11): one table of 5 rows; rows 8 ("... kein Wachstum abzeichnet."), 9 ("Es wird von einer stabilen ..."), 10 ("Die Anzahl der meldepfichtigen Rulings ...") and 11 are separate.
- p180 (second list, 8 "Transformation der Veranlagungsprozesse", 9 "Das Projekt wurde ..."): paragraphs `[PARAGRAPH] 8 ...`, `[PARAGRAPH] 9 ...`, separate, not a table (the table above it, the project list, holds the numbers 1 to 11 in a column of its own that `MarginNumbers` takes, the notes below are handled as footnotes of that table).
- p184: notes 4 to 12 are separate paragraphs (`[PARAGRAPH] 9 Die Veränderungsraten ...`, `[PARAGRAPH] 10 Auf den Steuern ...`), the margin numbers 10, 11, 12, 13, 14 stand at the end of the three tables above, which are 3x10 tables of text and amounts: the list stays paragraphs because the footnote rule of `ExplainingListFinder::holdsFootnotesOfTheTableAbove` (a label of the table names the note) holds, not because of a fusion.
- p361: one table, 10 rows, row 8 "Es ist mit stabilen Teilnehmendenzahlen zu rechnen." (51 characters), row 9 "Die Personenlektionen ..." (177), row 10 "Mit dem Programm Grundkompetenzen ..." (109).

A script over the `tables.json` of bl-afp, bs-budget, zh and bs-fkom (every table of two columns whose first cell is a note number in every row; a row whose text holds ". N Capital" with N the number of the row plus one) finds no fused row. The same rows are identical at 0284692, so none of tasks 1 and 2 removed it. The note in `CLAUDE.md` (step 5c-6, "notes 9 and 10 are fused into one row") is not reproducible: it came from reading the text snapshot where a long row looks like two notes, or from a state before 5c-9. The "two such lists are paragraphs now" (p180 second list, p184) have another cause: they are footnote-like notes below tables, not a missed row break.

Decision: no rule is needed, no code change. Task 3 is dropped; nothing to gate. Open for `CLAUDE.md`: remove the "notes 9 and 10 fused" point; the paragraph lists of p180 (second list) and p184 stay footnote-like paragraphs.

**Measured 4** (2026-12-15, task 4). Read at b831d26 (`bin/corpus run b831d26 HEAD`, both corpora), with `pdftotext -layout` of every page; the lines, candidates and refusals were printed with scratch scripts (candidate lines of `TableDetector::candidateAt`, the `return null` of `TableBuilder`).

*p140 (bl-afp, indicators of the Staatsarchiv), DONE, two causes.* (1) "2023" on the line below "A3 Gesamtumfang analoge Archivbestände ab" (left 108, 15 below a row, rows 16 apart) is a number, and `wrapsBelowItsRow` refused every number (`isNumberWithoutLetters`), so the candidate was cut at each such label. Rule: a bare number at the label text edge and tighter than the rows is the end of the label, but not under a row that starts with a number itself (the axis of a chart, bl-afp p36: "0,5" over "0,0" became "0,50,0"; found by the gate, own commit and test). (2) With that fixed the candidate was still refused: the units are set right-aligned ("Laufmeter" 352 to 404, "Gigabites" 357 to 404, "Anzahl" 371 to 404), `Gigabites` stands alone in its row and lay between the anchors L352 and L371 (`cellsAtAnchors` returns null). Rule: single words that line up at their right edge (at least two rows) and not at their left edge are a right-edge anchor (`TableBuilder::rightEdgesOfWords`); the columns of the three anchors merge as before (cells overlap, never share a row). This rule finds 18 more tables of indicators and their note lists in bl-afp, none in bs-docs.

*p164 (bl-afp, details of the transfer expense), DONE.* `rowPitchOf` took the smallest distance of two tabular rows, which was the pair of the two bold header lines (15), the rows are 19 to 20 apart; "Renten" (16 below), "Darlehen" (15), "Krankenversicherung", "Prämienverbilligung" and "FamZulagen NE" are 0.80 to 0.84 of the real pitch, but more than 0.95 of 15. Rule: pairs with a bold row do not count while others exist. The same fix joins 13 further wrapped labels of the details tables (bs-budget p354 and p361, bl-afp p105/p201/p251/p275/p315 and others), the two bs-docs copies of 24.1109.02 / 24.1110.02 ("(4 × 105’000)") included.

*p172 (bl-afp, indicators of the personnel office), DONE.* The references column ("1,10", "1,9,11") breaks at a narrow width: the rest ("0", ",11") stands on the line of the label's second line, two segments, so the line was a row of its own (`Weiterbildungsangebote) | | | 0`), and ",4" etc. were joined with a space ("2,3 ,4"). Rule: a line with two segments whose first wraps below its row and whose second is the rest of the references of the row above, at their left edge (`TableLine::isTheRestOfReferences`: starts with a comma, or the list above has a comma) is a continuation; the builder places the rest in the cell of the references and joins without a space ("1,10", "2,3,4"). First version without the comma condition read the page numbers of a table of contents (bl-afp p2: "39" under "39") as references and merged entries; found by the gate, test added. Only p172 changes in both corpora.

*fkom-p50 (bs-fkom page 50), DONE.* The candidate was right (9 lines), `TableBuilder::cellsAtAnchors` refused it: the dash of the missing value of the last year ("-" at 799 to 816) lies across the right edge of its column (amounts end at 810), 6 px from the anchor, so it was "between columns". Rule: a dash alone that lies across the right edge of exactly one column of amounts is the cell of that column (`rightEdgeOfAColumnBelowTheDash`). Table 12/20 reference now found, exact rows 8/9 (the first header row "Bu 01-09" is a paragraph above).

Counter cases (tests): two header lines closer than the rows do not set the pitch and a capitalised line at the row pitch stays out; a number at the full row pitch and a number under a numeric row stay no label; a page number under a page number (table of contents) and a value under the row (a real row) are no rest of a reference; a dash across no column stays out.

**Gate** (b831d26 against 30edc4d): library corpus 2 of 8 documents differ (bl-afp, bs-fkom), bs-docs 0 of 166 by `bin/corpus run`, 2 tables of 2 documents cell by cell (the copies of 24.1109.02, label joined). Tables 23/23 found (was 22/23), shapes 17/23, exact rows 373/404 (92.3 %, was 365/404), 0 missing numbers; cells 235/235 and ruled tables 448/448, columns 35/35, pages 53/53, frames 27/40 all unchanged. bl-afp tables 724 -> 742, bs-fkom 26 -> 27, bs-budget 467. No word lost (token comparison of the `.txt` snapshots: only the block labels and the split references "1,1"/"0" differ). Changed tables read beside their pages: about 38 changed or new tables of bl-afp, bs-budget and bs-fkom (the two bs-docs tables are right): 33 right, 5 partial, 0 wrong rows beyond the partial ones, no false table. Partial: the two indicator rows of bl-afp p236 (C1 and C2 "Eingereichte/Bewilligte Gesuche": poppler delivers the values as one fragment "3 2 8 3 2 4 2" that the layout marks as margin reference, so the values stand in the references cell; the words stay) and bl-afp p203 (C7 "Stand Kapital altersgerechtes Wohnen": the values stand in the unit cell as "CHF 13'014'400 11'893'333 ..."), the second code "2025-460" of a GWL row of bl-afp p410 is appended to the end of the label cell (it stood as a row of its own before), and the note "1 Der Minderertrag ..." of bl-afp p315 is a table of one row (an explaining list of one note; the paragraph before). All five are fused fragments or lists of the layout, not caused by the rules; the first two come into the table because the table is found now.

**Measured 5** (2026-12-15, task 5; baseline 62f85e9, snapshots `HEAD-62f85e9`, `HEAD-c12ecc6`, `HEAD-dc31de1`; pages read as PNG at 100 dpi).

*Header labels with a tab letter.* Only bl-afp has them (bs-budget, bs-fkom, zh, efd, bvb, synopsis and all 166 documents of bs-docs: none). 173 tables have a header cell "<year or Stellenplan> <capital letter>" ("F 2030 B", "Stellenplan B"):

- 126 stand beside footnote references in the margin (p201 upper and lower table, p141 "Personal", p231 and others): the layout reader marks those numbers as references (`LayoutRun::$isMarginReference`), `TableBuilder` takes them out of the body before the columns are measured, so `TableHeader::withoutJoinedTabLetter` finds no column of margin numbers and `withStrayTabLetterJoined` glued the letter back to the year. Wrong today: the page prints "F 2030" and "B" over the numbers 1, 2, 3. (The old rule of 5c-5 only worked where the numbers were no marked references.)
- 46 have no references beside them (p141 "Details Transferaufwand", p207 and others; "B" stands over an empty margin). Right as a conservative reading and no column exists for the letter; the stray letter stays with the label (existing test `testATabLetterOverNoColumnStaysWithTheLabelBeforeIt`). Proposed rule does not touch them.
- 1 (table 329, p236) has a reference column whose cells are not marked runs (cells such as "3 2 8 3 2 4 2"); stays as it is.

*Rule (DONE, commit c12ecc6).* A tab letter of a leading header row that lies over the extent of the marked references of the table (overlap of at least half of the narrower of the two) while the label before it does not is taken off the row; it heads the column of the references. Counter cases tested: "Gruppe A" / "Gruppe B" over values with a reference beside the table stay whole; no references: nothing changes; a letter taken off a row that is no header row makes the attempt fail and the table is built without the rule. Not needed and not built: a year with a letter that is a real label ("Gruppe A") never lies over the references; the code "2022-529" has no tab letter pattern.

Cell by cell against 62f85e9: 128 tables of bl-afp change (library corpus), 0 of bs-docs, `.txt` snapshots equal. By script every changed table differs only in its header row: 126 times "X B" became "X" and the empty last header cell became "B" (the last column of every one holds only reference numbers or is empty); 2 times (tables 316 on p231 and 540) "B" stood over an empty spacer column and moved over the references (the spacer column is older and stays). Read beside the pages: p201 (both tables), p141 (three tables), p231 (two tables): the letter stands over the numbers 1, 2, 3 / 3,4 in the PDF. Right 128 of 128 by the script, 8 read beside pages, none wrong. 46 tables keep "X B" (tab letter over no column), written down as the open part of 5c-5 and not changed: no column exists to take the letter, and dropping it would lose a printed letter.

*zh p10 (Budgetentwurf 2027, annex 2), DONE, commit dc31de1.* The table has 2 kinds of lines: bold group titles with the account number ("9690 Zentralbibliothek") and rows "Budgetkredit Erfolgsrechnung <amount>". Before: the first six groups were rows without value (number in the label), the last four ("9510 ... 9540") were glued to their first value row ("9510 Universitätsspital Zürich geplanter Gewinn (+) / Verlust (–)" with the amount) because `TableBuilder::withWrappedLabelsJoined` joins a single line to the row below when that row starts in lower case (`wrapsOnto`), without looking at the weight. So three rows had a number column filled, the rest empty, and the glued rows are wrong text. The cause is the glue, not `AccountNumberColumn`. Rule: the wrapped label above a row needs the weight of that row's label. Counter case tested: two lines of one weight stay one label ("Verband der Gemeinden für" / "die Landwirtschaft"). Result on p10: no number column (the group titles are no value rows, so fewer than three rows qualify), every group title is a row of its own with its number in the text, every value row has its own label; no word lost. Other tables of zh: none changed (the other 12 tables are unchanged cell by cell). Whole corpus: only this table (library 1 table, bs-docs 0 documents).

*Dropped.* A number column for the zh p10 groups ("9510" | "Universitätsspital Zürich") would need a second rule (group titles of bold lines with a four-digit number as account numbers) with no second table in either corpus; dropped. "F 2030 B" without references: see above, kept.

*Gate (all after both commits, library corpus and bs-docs against 62f85e9).* Cells 235/235 (7/7 tables on 9/9 pages); ruled tables 448/448 (9/9 pages); columns 35/35; pages 53/53; frames 27/40 (31/40, 38/40, 40/40, 32/40); tables 23/23 found, 17/23 shapes, exact rows 375/404 (92.8 %, the reference gate was 373), 0 missing numbers; unit tests 2081 pass, `composer check:style` and `check:analyse` clean. `bin/corpus run 62f85e9 HEAD` reports no change (it does not see header flags or label placement), so the changes above were counted cell by cell. bs-docs: 166 documents, 0 changed by `.txt` and `.tables.json`.
