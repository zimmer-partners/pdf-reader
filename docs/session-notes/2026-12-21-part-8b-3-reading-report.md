# Part 8b, plan 3: the reading report (2026-12-21)

Branch `feature/reading-report`. Spec `docs/superpowers/specs/2026-12-20-loss-report-design.md` section 3 and section 4 item 3, plan `docs/superpowers/plans/2026-12-21-reading-report.md` (the section "Result" holds the figures and every deviation). Implementation by Opus subagents, a Fable review of the page matching (tasks 1 to 3); its findings are fixed (f1986c5).

## What was built

- **One way of counting** (tasks 1 to 3): the words of a finished document and of pdftotext moved from the corpus tool into `DocumentWords` (`PdfReader\Completeness`). `PageWordMatching` compares two word bags page by page (own page, neighbour pages through `NearPageMatching`, unknown page, reshaped words); `WordAccount` puts the words of the rightful entries back, then those of each loss reason, and gives found, joined, split, removed rightly, lost by reason and page, lost without reason by page. The corpus tool (`WordsJsonFormatter`) and the conversion use them. All `@internal`.
- **The list of removed text reaches the end of the conversion** (task 4): `DocumentStructurer::structureWithRemovedTexts()`, `ReflowedText` renamed `DocumentWithRemovedTexts`, `ScanPageReading::withTheScanPages()` takes and returns it (the entries of the reflow of the scan pages are appended), the plain path uses `reflowWithRemovedTexts()`.
- **The public report** (task 5, namespace `PdfReader\Report`): `ReadingReport` (path, fallback cause, page count, plain text pages, a word check or the cause why there is none; `pathOfPage()`), `ReadingPath`, `FallbackCause`, `UncheckedCause`, `WordCheck`, `PageLoss`; listed in `PublicApiTest`.
- **The check** (task 6): `ReadingCheck` (`@internal`) gives a `WordCheckOutcome` (`@internal`): intl missing, plain text not read, no time left, else the account turned into `WordCheck` and `PageLoss` (up to five examples per page, the most frequent first). A fault is `CheckFailed`, never thrown.
- **The converter reports** (task 7): `ReaderSettings::$readingReporter` (last parameter). `PdfConverter` collects `ConversionFacts` (`@internal`) and, when a reading or a problem reporter is set, builds the report once per conversion that produced a document; `ReportSentences` (`@internal`) writes the sentences for the problem reporter (the silent fallback "The layout holds too little text …", the scan pages as ranges, the lost words with the five pages that lost most, a failed check). `TooLittleTextInTheLayout` covers both silent fallbacks (a thin layout, and a layout thin once its scan pages are out). No report for a cached or refused document.
- **The proof tool** (task 8): `RecordedPdfTextExtractor` (`@internal`, `PdfReader\Corpus`) serves the recorded poppler output of a store, `tools/check-reading-report.php <store> <snapshot directory>` runs the real converter and compares each report with the words file of the snapshot, and times the check.
- README sections "Reading report" and "Upgrading from 4.4.1", `ext-intl` in the runtime table and in the suggestion of `composer.json`.

## Deviations from the plan (details in its "Result")

- `NearPageMatching` instead of the page-by-page order of task 2 (that order cost the general corpus 3827 words); the Fable review bounded its flows (`FlowBounds`) and its reshaping (one page around).
- `ReadingCheck::check()` returns `WordCheckOutcome` (the result object the plan allowed); the account is replaceable by a closure (fault injection); `PdfConverter` takes an optional `?ReadingCheck`; `ReadingCheck` is not `final` (the proof tool times it in a subclass).
- `ScanPageInsertion::insertInto()` still takes a `Document`; `bin/corpus-structure` and `tools/render-corpus.php` needed no change (they never name the renamed class).
- The proof tool calls `PdfConverter`, not `PdfReader` (the timing seam and no page limit); `readRecordedRules` stays in the tools that load old git states.
- Sentences: two neighbouring pages are "Pages 9 and 10", ranges from three pages; singular forms for one page and one word.
- Existing converter tests with a problem reporter see the new sentences where they apply (the "FallsBackQuietly…" tests are renamed).

## Proof

- The reading never changed: `php bin/corpus run develop HEAD` 0 changed of 8, 166, 65 and 5 documents after task 4 (47646e0), task 7 (246d9f3) and task 8 (d9e0c7b), guardrails ok.
- `tools/check-reading-report.php` against the HEAD snapshot of d9e0c7b: 8, 166, 65 and 5 documents, 0 differ (also 0 against the snapshots of f1986c5). The report of the converter and the words file of the worker agree in path, words, found, removed rightly, lost by reason, lost without reason and its pages.
- `composer check` green (3167 tests after task 8).

## Time and memory of the check

| corpus | median | 95th percentile | maximum | share of the conversion without poppler (median / 95th / max) |
|---|---|---|---|---|
| library | 0.042 s | 0.782 s | 0.782 s (bl-afp, 446 pages) | 7.5 % / 17.8 % / 17.8 % |
| bs-docs | 0.003 s | 0.041 s | 0.073 s | 5.6 % / 7.8 % / 59.6 % |
| general | 0.013 s | 0.324 s | 1.336 s (un-ar) | 7.0 % / 50.9 % / 71.4 % |
| private | 0.003 s | 0.034 s | 0.034 s | 18.1 % / 38.5 % / 38.5 % |

`meta.json` records no poppler times, so the share is of the conversion without poppler; with poppler it is smaller. Peak memory with and without the check (memory the process took from the system): bl-afp 120 -> 210 MB, bs-budget 92 -> 154 MB, zh 10 -> 14 MB before the fixes below; 120 -> 128 MB, 92 -> 92 MB (94 with 4 GB of limit), 10 -> 12 MB after them.

## Open

- **Memory** (closed, see "Memory of the check" below): with the default `memory_limit` of 128 MB, bl-afp died in the check before; now the check is skipped there (`NotEnoughMemory`) and the conversion succeeds.
- **Time**: the check has no time limit of its own; `NoTimeLeft` only says the budget was used up before it. The extra time of pdftotext per conversion (plan 2) is still not measured on the host.
- **`FlowBounds` alternating worst case** (closed before 4.5.0): above `NearPageMatching::MAX_STEPS_OF_A_WORD` (200 000 steps, twice the largest measured on the corpora) a word is matched in one pass that counts every word once and may find fewer on neighbouring pages; 1000 pages x 300 alternating take under 2 s (about 9 s before). Below the bound nothing changed (differential test).
- **Steps of the word measure**: `bin/corpus words` counts the end-to-end numbers page by page, but the steps (which stage loses most) still compare whole states, so a word that moves between pages within a step is not seen there.
- A word of a block that starts two or more pages before it stands (closed before 4.5.0): a block counts its words also up to the page of the next block (no footnote, no hint), at most `PageWordMatching::MAX_PAGES_A_BLOCK_RUNS_ON` (3) pages after its start, as a last step that only takes whole words lost otherwise. Lost without reason: library 410 -> 394, bs-docs 618 -> 596, general 17955 -> 17939, private 0; four documents changed, none lost more. Still open: a piece of a hyphenated word at a page break within such a block (only whole words are taken), a block more than three pages long, the last block of a document (no next block says where it ends), and the table numbers of bvb p13 that its own page 11 used. Details in the plan's "Result".
- The HTML and the documents did not change, so nothing was looked at in a browser.

## Next

Release 4.5.0 (only after an explicit yes for the push), then the overview of the master plan before part 9.

## Memory of the check

Measured on bl-afp (446 pages, plain text 1.3 MB) with `memory_get_usage()` around each part: at the start of the check the conversion holds 31 MB (the document, the removed texts, the plain text; `gc_collect_cycles()` frees nothing, layout and draft are gone). The bag of the plain text took 13 MB, the bag of the document 41 MB, of which 27 MB stayed on the blocks: `get_object_vars()` leaves a table of all properties on every object it reads, for as long as the object lives. Each comparison of `PageWordMatching` peaked at 35 MB above its bags, half of it a second copy of both bags by word (`pagesByWordOf`). The memory the process took from the system grew more than the use: the memory manager kept the pages the structuring freed for other sizes.

Fixes, no number changed (proof tool 0 differ on 8, 166, 65, 5; corpus runs 0 changed):

- `DocumentWords` reads the properties it needs one by one (`READ_PROPERTIES`), no `get_object_vars()`: -27 MB that lived as long as the document.
- `PageWordMatching` reads the pages of a word from the bags, no second copy by word: check peak 102 -> 81 MB above zero.
- `ReadingCheck` calls `gc_mem_caches()` before it counts: the real peak of bl-afp 182 -> 128 MB.
- `WordAccount` was left as it is: it keeps the first comparison (a few hundred kB) and the current one; the peak is in one comparison, not in the account.

Real peaks (`memory_get_peak_usage(true)`) without -> with the check: bl-afp 120 -> 128 MB, bs-budget 92 -> 92 MB (94 MB when the check runs), zh 10 -> 12 MB.

Guard: `ReadingCheck::estimateMemoryOfTheCheckInBytes()` = 4 MB + 60 bytes per byte of plain text (80 after the final review, so that un-ar is covered by the factor alone), measured on 244 documents of the four corpora (peak of `memory_get_usage()` during the check less the use before it): Latin documents over 100 kB need at most 39 bytes per byte (bl-afp 38.7, bs-budget 37.9), the Arabic un-ar 78; 60 with 4 MB covers all (largest rest 3.6 MB, un-ar). The check is skipped when `memory_limit` less `memory_get_usage(true)` is smaller (`UncheckedCause::NotEnoughMemory`, sentence "The words were not checked: too little memory left (needs about N MB)."). With `memory_limit=128M`: bl-afp and bs-budget convert and skip the check (needs about 81 and 56 MB with 60, 106 and 73 MB with 80), zh is checked; with 256M bl-afp and bs-budget are checked.

Open: the estimate is linear in the size of the plain text and measured on these corpora; a document whose words fall into far more distinct words per byte (another script) could need more than 60 bytes per byte (un-ar needed 78 with only 0.2 MB of plain text, covered by the 4 MB base). The check is still not cut at its own time limit.

## Final Fable review (2026-12-21)

Closed: a throwing reading reporter is caught and reported, the document is cached; the problem reporter stays unguarded. A report that cannot be built is a failed check without pages; the guards of the check cannot throw out of it. The value objects of the report refuse inconsistent values (the four corpora hold none). The check is also skipped as `NoTimeLeft` when the time left is below 8 microseconds per byte of plain text (Latin documents need at most 1.1, un-ar 6.4). `ReadingCheck` is final, the proof tool times it through its intl question and the reporter. Details in the plan's "Result". Both estimates are measured on Latin texts and one Arabic text; they are no guarantee.
