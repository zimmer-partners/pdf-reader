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

`meta.json` records no poppler times, so the share is of the conversion without poppler; with poppler it is smaller. Peak memory with and without the check: bl-afp 120 -> 210 MB, bs-budget 92 -> 154 MB, zh 10 -> 14 MB.

## Open

- **Memory**: the check raises the peak memory of a large document by about three quarters; with the default `memory_limit` of 128 MB, bl-afp converts without the check and dies with it (a fatal error, which no catch turns into `CheckFailed`). The default page limit is 100; a project that sets a problem reporter (bs-docs does) runs the check on every conversion. A guard (skip the check, say a new `UncheckedCause`, when the memory left is short, or count with smaller bags) is not built.
- **Time**: the check has no time limit of its own; `NoTimeLeft` only says the budget was used up before it. The extra time of pdftotext per conversion (plan 2) is still not measured on the host.
- **`FlowBounds` alternating worst case**: a word whose counts alternate between the two states from page to page (short in the document on one page, in pdftotext on the next) keeps both bounds open, so the dynamic programming of `NearPageMatching` can again try many flows over every break; no corpus has such a case and nothing guards it.
- **Steps of the word measure**: `bin/corpus words` counts the end-to-end numbers page by page, but the steps (which stage loses most) still compare whole states, so a word that moves between pages within a step is not seen there.
- A word of a block that starts two or more pages before it stands (a long paragraph over page breaks, a caption glued into an earlier paragraph) counts as lost (us-b, 25.2044.01).
- The HTML and the documents did not change, so nothing was looked at in a browser.

## Next

Release 4.5.0 (only after an explicit yes for the push), then the overview of the master plan before part 9.
