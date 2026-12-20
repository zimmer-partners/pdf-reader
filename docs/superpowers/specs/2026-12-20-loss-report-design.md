# Part 8b: the library reports loss, fallback and scans by itself (design, 2026-12-20)

Part 8 of stage 2 (`docs/session-notes/2026-12-19-quality-review-report.md`, section 7) is split into 8a (general corpus and word measure, done) and 8b (this design). The starting numbers and the open points are in `docs/session-notes/2026-12-20-part-8a-word-measure.md`.

## Goal

A conversion says by itself what it did not deliver: which words of the PDF are missing from the result and why, which pages took the plain text path, and which pages are scans whose text layer the layout reading did not see. Pages of the last kind no longer lose their text.

## Decisions (owner, 2026-12-20)

| Topic | Decision |
|---|---|
| Scope | Groups A (list of removed text), B (check in every conversion) and C (messages; scan pages) are this design, built as three plans in this order. Group D (care of the corpus tool, see "Not part of 8b") is a small plan of its own without a design |
| Where the result goes | Only to reporters at conversion time. `Document` gets no field, the cache format gets no report. A project that needs the report later stores it itself |
| Form | A second, typed reporter beside `problemReporter`: one public value object per conversion. `problemReporter` stays `Closure(string): void` and gets sentences for the same findings |
| Scan pages | A page whose text pdftotext delivers and the layout does not gets the plain text of that page at its place; the other pages stay on the layout path. This changes the reading |
| `ext-intl` | Optional (`suggest`). Without it the report says "not checked" with the cause; path and scan pages are reported all the same |
| Removed text | An explicit list (page, text, reason) that every removing place writes to. Two classes of reasons: removed rightly (no loss) and dropped with a known reason (a loss, named) |

## 1. The list of removed text

Every place that throws text away writes an entry: PDF page, text, reason. New and `@internal`: a value object for the entry and an enum for the reason (working names `RemovedText`, `RemovalReason`, namespace `PdfReader\Completeness`). `PdfLayout` and `StructureDraft` carry the list as an `@internal` member, like the text frames; the reader fills the first, `DocumentStructurer` hands it to the draft, the stages add to it. `TextReflower` returns its entries beside the document it builds.

| Who removes | What | Class |
|---|---|---|
| layout reader | a text drawn twice on the same spot; characters written twice (`DoubledText`) | removed rightly |
| layout reader | a chapter label at the outer page edge that the edge cuts off; text outside the page | removed rightly |
| layout reader | rotated text; text of at most 5 px height | **loss with a reason** |
| `PageNumberRemover` | page numbers, running headers and footers | removed rightly |
| `TableOfContentsDetector` | the page number behind each entry | removed rightly |
| `VectorFigureStage` | the labels inside a detected graphic | **loss with a reason** |
| plain text path | page number lines and repeated first or last lines | removed rightly |

The class is a property of the reason. "Removed rightly" is text that does not belong to the reading text; "loss with a reason" is text a reader misses (the rotated wage tables of a collective agreement), dropped on purpose today. Part 9 starts from the numbers per reason.

The table is the known set. The plan finds the rest by measure: after the listed places write their entries, every stage that still loses words without an entry on the four corpora is looked at and either gets an entry or is a fault to note.

The list records, it adds no rule. In particular the plain path keeps its two rules as they are: a first or last line repeated on half of the pages (digits ignored, any language) and a lone page number with the page word of the conventions (`Conventions::$pageWord`, "Seite" by default). Making the second independent of language is part 14.

The corpus tool uses the list for git states that have it, in place of `WordsJsonFormatter::STAGES_THAT_REMOVE_ON_PURPOSE`; older states keep the old rule. Its report gets a column for the loss with a reason, per reason.

The reading does not change in this step.

## 2. Scan pages get the plain text

The converter calls pdftotext in every conversion (today only on the plain path) and splits its text into pages at the form feeds.

A page is **a page whose text layer was not read** when pdftotext holds a clear amount of text on it and the layout, together with the entries of the list for that page, holds almost none. The list matters: a page of rotated tables has almost no layout text either, but its words stand in the list as rotated, so it is no scan page.

The two bounds ("a clear amount", "almost none") are not fixed here. The plan first measures the ratio of layout characters (with the list) to pdftotext characters on every page of the four corpora and sets the bounds where ordinary pages and scan pages lie clearly apart; the known scan pages are `vd-payerne-pv` (nearly all), `22.0834.02` pages 18 to 33, `26.0321.01` and `26.0331.01` pages 9 to 11, `26.0555.01` page 22. The count uses characters without whitespace and needs only `mbstring`.

For such a page the text of pdftotext goes through the existing `TextReflower` and its blocks are put at the place of the page, with `pdfPage` set. What the layout held on that page (in Payerne the stamps "Annexe N") is dropped, since pdftotext holds it too; the drop is no entry of the list. All other pages are structured as today. A document whose every page is such a page, or whose layout has no text at all, takes the plain path as a whole, as today.

Not decided here, for the plan: whether the reflow runs per page or once over the scan pages in a row (a paragraph over a page break between two scan pages); the plan picks what reads better on `22.0834.02`.

`CacheKey::FORMAT_VERSION` rises. The standard profile version does not (the converter changes, not the stages).

## 3. The check and the report

At the end of a conversion the library compares, page by page, the words of pdftotext with the words of the result and the list. It reuses the core of 8a unchanged in its rules (`WordSplitter`, `WordBag`, `WordComparison`, `WordDifference`). The matching is by page: a word missing on page n may be found in what is left over on page n-1 or n+1 (a paragraph that runs over a page break stands on its first page), single letters and short pieces are taken from the same page.

The result is a public value object, working name `ReadingReport`:

- the path of every page (layout or plain text) and whether the whole document fell back to the plain path, with the cause;
- the words of pdftotext, the words found, the words removed rightly;
- the words lost per page, per reason where one is known (rotated, unreadably small, text of a graphic, text layer not read where the fallback failed) and without a reason else, with a few example words per page;
- or "not checked" with the cause: `ext-intl` is missing, pdftotext failed, or no time was left.

`ReaderSettings` gets a new optional closure (working name `readingReporter`, `Closure(ReadingReport): void`), called once per conversion that produced a document; never for a document read from the cache. `problemReporter` gets one sentence each for: the fallback of the document to the plain path (also the one case that is silent today: a structured layout with too little text), pages that got the plain text, and a loss above zero (count and pages).

The check never fails a conversion and never changes its result. Its pdftotext call shares the time budget of the conversion; the comparison runs only when time is left. `ext-intl` is added to `suggest` of `composer.json` and stays in `require-dev`.

New public API, additive: `ReadingReport` with its parts, the new setting. `PublicApiTest` lists them. Nothing is removed; nothing is noted for 5.0.0.

## 4. Order and proof

Three plans, each on its own branch.

1. **List of removed text.** Proof: HTML, Markdown and snapshots of the four corpora (library 8, bs-docs 166, general 65, private 5) byte-identical; in `bin/corpus words` the number lost at `reading` falls by what is removed rightly, and the loss with a reason is shown per reason. The sum found + removed rightly + lost stays the number of words.
2. **Scan pages.** Proof: `vd-payerne-pv` (13773 lost) and the four documents of bs-docs (5309) go towards zero; every other document that changes is read beside its PDF; documents without such pages are byte-identical.
3. **Check and report.** Proof: for every document of the four corpora the numbers of the report equal those of `bin/corpus words` for the same state (the tool takes the page-by-page matching too, so there is one way of counting); the extra time per conversion is measured and written into the README; unit tests for "not checked" in its three causes.

Then release 4.5.0 (additive; README section on the report and on what a project may show its readers). Before the release the comparison runs once on the host with poppler 20.11.

## Not part of 8b

- Reading rotated text and keeping text under graphics (part 9); reading scans well: hidden text through the layout path, word heights, lines (part 17); a line-true plain path (part 12). Scan pages are as plain as the plain path is today.
- A measure of reading order (interleaved columns count as found).
- Group D, a plan of its own: on the plain path the snapshot text and tables of the corpus tool show the layout reading; the worker of bs-docs writes no words files; `un-ar` dominates the sum of the kind `law`; the worker's peak memory; the five minor points of the last review of 8a.
- A report in the `Document` or in the cache.
