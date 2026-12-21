# Care of the corpus tool (group D) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The word measure of the corpus tool tells the truth more plainly: the snapshot of a document on the plain text path shows that path, the reasons for "not measured" are exact, the result does not depend on the order of words, documents out of scope do not hide the others, the measure no longer doubles the worker's memory, and its steps are compared page by page.

**Architecture:** Only the corpus tool changes (`bin/corpus-structure`, `src/Corpus`) and the comparison helpers it shares with the conversion (`src/Completeness/WordComparison.php`). The reading of documents never changes: after every task `php bin/corpus run develop HEAD` reports 0 changed documents on the four corpora. The measure moves out of the worker script into an `@internal` class, so a project worker can call it and the plain path gets unit tests. Steps are streamed one by one instead of kept as a list, and compared with `PageWordMatching` instead of `WordComparison`.

**Tech Stack:** PHP 8.4, PHPUnit, `ext-intl`.

Source of the points: `docs/open-points.md`, section "Group D". Scoping report of 2026-12-21 (in the session; its findings are repeated in the tasks). Decisions taken in this plan (the owner may revise them, they are cheap to change): point 3 option (a), an explicit out-of-scope mark; point 9 the tool mirrors the converter; point 7 deferred to after task 6; point 8 only a README line.

## Rules for every task

- Test first (write the test, see it fail for the right reason, implement, see it pass).
- `composer check` is green before a task is committed.
- Commit messages: `Prefix: imperative`, ending with `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Every new class is `@internal`. The worker `bin/corpus-structure` loads files of `src/Corpus` and `src/Completeness` from the running library by `require` (see its list around line 120) because it runs against old git states: a new class it uses is required the same way and uses no class of the library outside `PdfReader\Completeness` and the duck-typed reading of `StateWords`.
- After tasks 2, 5 and 6: `php bin/corpus run develop HEAD` on the four corpora (library: no option; bs-docs: `--store=../bs-docs/var/corpus`; general: `--corpus=general`; private: `--store=var/corpus-private`) reports 0 changed documents in the reading (the `.txt` of the plain path documents changes in task 2 for both states alike, so it is not a change between them). Write the before and after numbers of `bin/corpus words` per corpus into the "Result" section at the end of this file.
- Branch: `feature/corpus-tool-care` (git flow).

## File structure

| File | Responsibility |
|---|---|
| `src/Corpus/CorpusCommand.php` | Exact reasons for "not measured" (task 1) |
| `src/Completeness/WordComparison.php` | Canonical order of words (task 3) |
| `src/Corpus/WordMeasure.php` (new) | The measure of one document, moved out of the worker script (task 2) |
| `bin/corpus-structure` | Chooses the path once, as `PdfConverter` does; writes the snapshot of the path taken; calls `WordMeasure` |
| `tests/Corpus/general/documents.tsv`, `src/Corpus/DocumentCatalogue.php`, `src/Corpus/WordMeasureReport.php` | Out-of-scope mark and its own row (task 4) |
| `src/Corpus/StageTrace.php`, `src/Corpus/WordsJsonFormatter.php` | Steps streamed (task 5), steps page by page (task 6) |
| `src/Corpus/StateWords.php`, `src/Completeness/DocumentWords.php` | Long-block words of a draft (task 6) |
| `README.md`, `docs/open-points.md`, `CLAUDE.md` | Documentation and the list (task 7) |

### Task 1: Exact reasons for "not measured" (point 10)

**Files:** Modify `src/Corpus/CorpusCommand.php` (`reasonWhyNotMeasured`, around line 569), test `tests/Unit/Corpus/CorpusCommandTest.php` (or the test file that covers `words` today; find it with `grep -rl reasonWhyNotMeasured\|not measured tests`).

- [ ] Write two failing tests: (a) a store whose `meta.json` of a document holds `textFailed` (see `CorpusStore::textFailureOf`) prints a reason that names the failure of pdftotext and says that `fetch` does not retry it until `textFailed` is deleted from `meta.json`; today it says "run fetch". (b) A snapshot with a words file `x.words.json` that holds `{broken` prints "words file unreadable" with the file name; today it says the snapshot was written by an older worker.
- [ ] Implement: `reasonWhyNotMeasured` gets the snapshot directory and the store; order of checks: text failed, no text file, words file present but not readable JSON, else the older-worker reason.
- [ ] `composer check`, commit `Fix: name the exact reason a document was not measured`.

### Task 2: Move the measure into `WordMeasure`, snapshot of the path taken (points 1, 9, library side of 2)

**Files:** Create `src/Corpus/WordMeasure.php`, modify `bin/corpus-structure` (`measureWords`, `writeWordsOf`, `statesOfTheLayoutPath`, `stateOfThePlainPath`, `hasEnoughText`, the main loop around lines 180-230, `readScanPagesInto` around 309), tests `tests/Unit/Corpus/WordMeasureTest.php` (new) and the worker test `tests/.../CorpusWorkerTest.php` (`testMeasuresThePlainTextPathWhenTheReadLayoutHoldsTooLittleText` around line 127, `testAPlainTextThatCannotBeCountedFailsTheMeasure`).

Today the worker always writes the snapshot `.txt` and `.tables.json` from the layout document; the plain path is chosen only inside the measure. So a document that the converter reads on the plain path shows the layout's text and tables in the snapshot, and a document whose layout cannot be structured shows `FAILED` although the converter reads its plain text.

- [ ] Change the worker test to expect, for a document whose layout holds too little text: `.txt` from the reflowed plain text document (title line and block lines as on the layout path), no `.tables.json`, the words file with path `P` as before. Add a test for a layout that cannot be structured: `.txt` does not start with `FAILED` when the plain text can be reflowed; it does when the plain text is missing too.
- [ ] Change `testAPlainTextThatCannotBeCountedFailsTheMeasure` (point 9): the converter (`PdfConverter::hasEnoughText`, `src/PdfConverter.php` around line 421) treats a text whose `preg_replace` with `/u` fails (an invalid byte) as no text; the tool does the same: path `-` (no text), no exception. A new open point records the fault of the converter (task 7).
- [ ] Create `WordMeasure` with one public entry, the measure of one document from: the path of the recorded text of pdftotext, the structured layout or null, the profile, the layout reading or null; it returns the JSON of the words file and the document of the path taken (or null). Move the five functions into it unchanged except for the two behaviour changes above. The choice of the path follows `PdfConverter` (read its code; do not duplicate a rule that differs). The worker calls it once per document and writes `.txt` and `.tables.json` from the returned document.
- [ ] Unit tests in `WordMeasureTest` for: layout path, plain path (too little text), plain path (layout failed), no text, invalid byte.
- [ ] `composer check`; corpus runs on the four corpora (0 changed in the reading; note how many `.txt` of plain path documents differ from the previous snapshot of develop, expected about 10). Commit `Refactor: measure the words of a document in WordMeasure` and `Fix: write the snapshot of the reading path the converter takes` (two commits if the move and the behaviour change can be separated cleanly, test first in each).

### Task 3: Canonical order of words (point 6)

**Files:** Modify `src/Completeness/WordComparison.php` (`compare()` around line 59, `collectSpaceableWordsLongestFirst` around line 188), test `tests/Unit/Completeness/WordComparisonTest.php`.

Reproduction: the missing words `abcd`, `abef`, `cdgh` against single surplus letters a to h give `lost 2` in one insertion order and `lost 1` in another.

- [ ] Failing test: the same two bags built in two different orders give the same `WordDifference` (all counts and the lost words by page).
- [ ] Implement: sort `$missing` and `$extra` by the word (`strcmp`, keys are strings; mind integer-like keys of PHP arrays, cast with `(string)`) at the start of `compare()`, and break length ties by the word in the longest-first order.
- [ ] `composer check`; corpus words of the four corpora before and after (counts may move by a few words; write them into the Result). Commit `Fix: compare words in an order that does not depend on the document`.

### Task 4: Documents out of scope (point 3)

**Files:** Modify `tests/Corpus/general/documents.tsv` (mark `un-ar` and `un-ru`), `src/Corpus/DocumentCatalogue.php`, `src/Corpus/WordMeasureReport.php` (`sumRows` around line 270), the test of the tsv format (`GeneralCorpusFilesTest`) and `WordMeasureReportTest`.

- [ ] Read the format of `documents.tsv` and its parser. Add the mark in the least disruptive way (a new last column `scope` with `out` for these two, empty otherwise, or a value the parser already allows; keep old files readable). Failing tests: the catalogue reads the mark; in the report a law document marked out of scope is not in the row of its kind nor in the total, and a row "out of scope (n)" lists it with its numbers.
- [ ] Implement; `bin/corpus words --corpus general` shows the law row without `un-ar` (the README names the starting numbers of 8a; leave those as history).
- [ ] `composer check`, commit `Feat: list documents out of scope apart in the word measure`.

### Task 5: Stream the steps (point 4)

**Files:** Modify `src/Corpus/StageTrace.php` (`run`, lines 45 and 58), `src/Corpus/WordsJsonFormatter.php` (`json`, `collectWordsRemovedOnPurpose` around line 266), `src/Corpus/WordMeasure.php`; tests `tests/Unit/Corpus/StageTraceTest.php`, `tests/Unit/Corpus/WordsJsonFormatterTest.php`.

Measured: bl-afp alone, worker peak 441 MB with the measure and 157 MB without; one `WordBag` of bl-afp is 13.4 MB and about 18 are kept at once.

- [ ] Failing tests: (a) the formatter fed with a generator of steps writes JSON byte-identical to the same steps given as a list; (b) a `WeakReference` to the bag of step 1 is dead once step 3 has been consumed (the formatter keeps only the source, the previous bag, the last bag, the small listed entries and the on-purpose bag of old states).
- [ ] Implement: `StageTrace::run` yields its steps (a generator); the formatter folds each step into an accumulator as it comes.
- [ ] Measure the worker's peak on bl-afp before and after (`/usr/bin/time -l` or `memory_get_peak_usage` printed to stderr in a scratch run; do not commit the print); expected about 200 MB. `composer check`; corpus runs on the four corpora (words files byte-identical to before this task). Commit `Refactor: compare the steps of the word measure as they come`.

### Task 6: Steps page by page (point 5)

**Files:** Modify `src/Corpus/WordsJsonFormatter.php` (the three uses of `WordComparison` around lines 125, 153, 178), `src/Corpus/StateWords.php` (`ofDraft`), `src/Completeness/DocumentWords.php` (`wordsOfLongBlocks` around line 231), the class doc comment of `WordsJsonFormatter` (line 42 says the steps compare whole states), tests `WordsJsonFormatterTest`, `StateWordsTest`.

- [ ] Failing test: a stage that moves the word "Haus" from page 2 to page 40 shows `lost 1` in its step (today 0).
- [ ] Failing test: a draft whose paragraph runs over two page breaks counts its words for the pages it spans (as `DocumentWords::wordsOfLongBlocks` does for a finished document), so the `ParagraphBuilder` step shows no false loss.
- [ ] Implement: consecutive states are compared with `PageWordMatching`; `ofDraft` adds the long-block words of its items the way the finished document does (share the code in `DocumentWords`, do not copy it).
- [ ] Measured cost before: whole comparison 0.01 s, page matching 0.09 s per comparison on bl-afp, about 3 s more per run of bl-afp; measure and write it into the Result. Corpus runs on the four corpora (0 changed in the reading; step numbers change: write the step that loses most per corpus before and after). `composer check`, commit `Feat: compare the steps of the word measure page by page`.
- [ ] Look again at point 7 (`SingleLetterPool` not lowered per page by the cuts): reproduce `earlier p1 {Bergs, Rast}; later p1 {Berg, s, R, a, t}, p9 {s}` through the step comparison. If the page matching now gives `lost 1`, the point is closed; else leave it open in the list with the result.

### Task 7: Documentation and the list

- [ ] README, corpus tool section: the snapshot of a plain path document; "not measured" reasons; the out-of-scope mark; steps compared page by page (remove "the number of a step is approximate" only as far as it is no longer true); one line that a base older than 4.0.0 has every block on page 0, so its spaced words and the step `end` match only page 0 (point 8).
- [ ] `docs/open-points.md`: remove the closed points of group D (name this plan); keep point 2 as "bs-docs switches its worker to `bin/corpus run --profile ... --bootstrap ...` or calls `WordMeasure`"; add under "Not assigned" the fault of `PdfConverter::hasEnoughText` (a text with an invalid byte is read as no text and the conversion throws `NoTextException`; `mb_scrub` the text first). Point 7 and point 8 as task 6 and 7 found them.
- [ ] `CLAUDE.md` status paragraph of group D (short), session note `docs/session-notes/2026-12-21-group-d.md`.
- [ ] Commit `Docs: record the care of the corpus tool`.

## Result

### Tasks 3 and 4

Before: the snapshot `HEAD-2eacdbc` (fresh `run develop HEAD` on all four corpora). After task 3: `HEAD-220f820`; `run develop HEAD` reported 0 changed documents on the library corpus (8), bs-docs (166), the general corpus (65) and the private samples (5). Sums of the words files (found, joined, split, lost, on purpose, with reason):

| corpus | words | found | joined | split | lost | on purpose | with reason |
|---|---|---|---|---|---|---|---|
| library before | 398127 | 390046 | 379 | 285 | 394 | 4730 | 2293 |
| library after | 398127 | 390046 | 379 | 285 | 394 | 4730 | 2293 |
| general before | 1269839 | 1228846 | 1872 | 2273 | 17939 | 16080 | 2829 |
| general after | 1269839 | 1228846 | 1875 | 2270 | 17944 | 16076 | 2828 |
| private before | 11809 | 11172 | 88 | 3 | 0 | 41 | 505 |
| private after | 11809 | 11172 | 88 | 3 | 0 | 41 | 505 |
| bs-docs before | 454729 | 439006 | 568 | 293 | 596 | 11634 | 2632 |
| bs-docs after | 454729 | 439006 | 568 | 293 | 595 | 11634 | 2633 |

The totals of four documents move (lost, on purpose and with reason also count with `WordComparison` through the account): `c-eesc-gdpr-deu` lost 17 -> 16, on purpose 86 -> 87; `oj-gdpr-eng` split 42 -> 41, lost 126 -> 127; `un-ar` joined 366 -> 369, split 44 -> 42, lost 16335 -> 16340, on purpose 249 -> 244, with reason 4 -> 3; `26.0939.01` lost 103 -> 102, with reason 1425 -> 1426. The words files of 6 (library), 17 (general), 1 (private) and 25 (bs-docs) documents differ, most only in the order of the lost words and in the numbers of single steps; the worst step of the general row `government-report` turns from `ParagraphBuilder 443` to `reading 302`.

Task 4 (`bin/corpus words --corpus=general` on `HEAD-220f820`): `un-ar` and `un-ru` are marked `out`. On `HEAD-2eacdbc` the law row was 168923 words, 16515 lost (9.8 %), 6885 on purpose, 896 with reason, 266 split, 15088 surplus.

| row | words | lost | lost % | on purpose | with reason | split | surplus | worst step |
|---|---|---|---|---|---|---|---|---|
| law (11) before (same snapshot; sum of the two rows below) | 168923 | 16520 | 9.8 | 6880 | 895 | 264 | 15092 | |
| law (9) after | 133142 | 178 | 0.1 | 5776 | 892 | 222 | 1032 | reading 159 |
| out of scope (2) | 35781 | 16342 | 45.7 | 1104 | 3 | 42 | 14060 | reading 15918 |
| total (65) before (same snapshot) | 1269839 | 17944 | 1.4 | 16076 | 2828 | 2270 | 16762 | |
| total (63) after | 1234058 | 1602 | 0.1 | 14972 | 2825 | 2228 | 2702 | reading 1441 |

### Task 5

The worker's peak memory (`memory_get_peak_usage(true)` printed at shutdown through `auto_prepend_file`, not committed) on a scratch store that holds only bl-afp, with the classes of f0d6d11 as the state: 411 MB before (the worker of f0d6d11), 195 MB after (d4c4922). `StageTrace::run` yields its steps, `WordsJsonFormatter::json` compares each as it comes and keeps only the bag before and the last bag (and the listed entries); `WordMeasure` measures again without the stages when a stage fails while traced. Byte identity: the worker of f0d6d11 and that of d4c4922, both on the classes of f0d6d11, write identical snapshot directories (all files, words files included) on the library corpus (8), general (65), private (5) and bs-docs (166); `run develop HEAD` reports 0 changed on all four, and the words files of the new snapshot `HEAD-d4c4922` equal those of the old worker.

### Task 6

`StepFold` compares consecutive states with `PageWordMatching`; `StateWords::ofDraft` gives the words of long blocks through `DocumentWords::wordsOfLongBlocksInTheFlow` (shared with `ofDocument`, which is unchanged). `run develop HEAD` (27e2f8e) reports 0 changed documents on the library corpus (8), general (65), private (5) and bs-docs (166). The end-to-end numbers of every words file (all keys but `steps`) are identical to `HEAD-d4c4922`; only the steps change.

Step that loses most (the worst step of the total row of `bin/corpus words`, before -> after) and the summed `lost` of the steps that change (out-of-scope documents left out):

| corpus | worst step | steps that change |
|---|---|---|
| library | reading 313 -> reading 238 | ParagraphBuilder 71 -> 51, TableDetector 4 -> 0 |
| general (63) | reading 1441 -> reading 1212 | ParagraphBuilder 500 -> 395, TextCellTableDetector 91 -> 0, ListDetector 17 -> 13 |
| general law row | reading 159 -> reading 150 | |
| private | - -> - | reading 17 -> 4 |
| bs-docs | reading 253 -> reading 234 | ParagraphBuilder 69 -> 112, TextCellTableDetector 8 -> 0 |

The rise of ParagraphBuilder in bs-docs (28 documents change, 16 up) was read on 23.5392.02 (0 -> 6): the lost words are the pieces of words hyphenated at a line end ("Pro-" / "zent", "ei-" / "nem", "wer-" / "den") that the builder joins inside a paragraph that runs over two or more page breaks. `PageWordMatching` takes only whole words from a long block (step 5), not reshaped ones, so such a join counts as a loss in the step; end to end the document is compared the same way. A limit of the page matching, not of the stage.

Run time of the worker on bl-afp alone (scratch store, state f0d6d11): about 13 s before, 15 to 17 s after (two runs each); peak memory 195 MB -> 217 MB.

Point 7 of group D (`SingleLetterPool` not lowered per page): `earlier p1 {Bergs, Rast}; later p1 {Berg, s, R, a, t}, p9 {s}` through `StepFold` gives `lost 1` now (`StepFoldTest::testAWordCutIntoLettersIsNotReconciledByALetterOfAFarPage`; 0 with the whole comparison): closed for the steps.
