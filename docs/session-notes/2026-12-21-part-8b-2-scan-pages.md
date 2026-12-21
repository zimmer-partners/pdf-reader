# Part 8b, plan 2: scan pages get the plain text (2026-12-21)

Branch `feature/scan-pages-plain-text`. Spec `docs/superpowers/specs/2026-12-20-loss-report-design.md` section 2, plan `docs/superpowers/plans/2026-12-21-scan-pages-plain-text.md` (with the measure of the bounds). Implementation by Opus subagents, a Fable review of the first four commits and one of the whole branch; every finding fixed or written down below.

## What was built

- `TextReflower::reflowPages()`: the reflow of given pages of pdftotext (no title, page numbers and running lines removed and listed, every block with the PDF page it starts on). `reflow()` and `reflowWithRemovedTexts()` are byte-identical (differential check over 250 texts).
- `ScanPages` (`@internal`, `PdfReader\Completeness`): a page is a scan page when pdftotext holds at least 20 characters there, the layout with every text the reader lists as removed on it holds less than a tenth of them, and at least a tenth of the characters of pdftotext stand in words of three or more letters (the third condition was added after the corpus run: the OCR layer of a scanned map, 26.0555.01 p22, became 87 paragraphs of noise).
- `PdfLayout::withoutTheContentOfPages()` (`@internal`): lines, images, column regions and removed-text entries of the scan pages go; vector regions stay.
- `ScanPageInsertion` (`@internal`, `PdfReader\Structure`): each run of consecutive scan pages is reflowed as one text, gets the spans of the plain path and stands before the first block (not a footnote) of a later page.
- `PdfConverter`: layout, images, pdftotext, scan pages out of the layout, vector regions, structure, scan pages in. The plain text is extracted once. A layout that is too thin without the scan pages (Payerne: only stamps) takes the plain path as a whole. A failure of pdftotext beside the layout (any throwable, or no time left) is reported, the document comes from the layout alone and is not cached, unless the failure is the output limit. `CacheKey::FORMAT_VERSION` 39, profile version 33 unchanged.
- `bin/corpus-structure` and `tools/render-corpus.php` take the same steps (behind `class_exists`, so old git states run as before). Where the converter takes the plain path as a whole, the snapshot keeps the reading of the whole layout as before and the words file takes the plain path.
- README paragraph "Scan pages".

## Measure of the bounds

On 5499 pages of the four corpora, the share of the pdftotext characters that the layout (with the list) holds is at most 0.015 on scan pages (the stamps of Payerne) and at least 0.81 on all others; nothing lies in between. The share of characters in words of three or more letters is at most 0.03 on OCR noise and at least 0.25 on real OCR text (a contents page with dot leaders).

## Proof

- `bin/corpus run develop HEAD`: library 0 of 8, private 0 of 5, general 0 of 65 changed (vd-payerne-pv changes its path from layout to plain), bs-docs exactly 22.0834.02, 26.0321.01, 26.0331.01 (the guardrail names the 12 figure hints of the scan images of 22.0834.02 that are gone: their text stands there now).
- HTML, Markdown, plain text and JSON of all four corpora identical to develop except those three documents.
- Lost words: bs-docs 6052 -> 600 (22.0834.02 4658 -> 0, 26.0321.01 and 26.0331.01 397 -> 0 each), vd-payerne-pv 13773 -> 0; library, general without Payerne and private unchanged.
- Read beside the PDF: 26.0321.01 p9 to p11 (the law text, the form of the regulation impact) and 22.0834.02 p18 to p33 (the expert opinion): the text stands at its page after the last block of the layout, before the footnotes.

## Open

- The scan text is as plain as the plain path: OCR errors stay ("Ändemng", "tuenn"), paragraphs break at hyphenated line ends, a footnote at the foot of a scan page swallows the start of the next page (22.0834.02 p21/p22 "4 Botsch;ft … auch tuenn diese"), contents lines become loose paragraphs. Reading scans well is part 17.
- 26.0555.01 p22 (a scanned map whose OCR layer is noise) keeps its figure hint and loses its 160 characters of noise, as before.
- Closed on `bugfix/scan-page-open-points` (2026-12-21): a paragraph, list item, italic quote, contents run or two-column margin table no longer continues over an emptied scan page (`PdfLayout::$emptiedPageIndexes`, `EmptiedPages`; `CacheKey::FORMAT_VERSION` 40; no corpus case, proved by unit tests, the four corpora unchanged).
- Vector regions of scan pages are kept on purpose: measured on the four corpora, no graphic hint stands on a scan page (only three private scanned forms have regions there, frames the size of the page, without a hint); said in the docblock of `withoutTheContentOfPages()`.
- Scan blocks get no page reference links and no `printedPage` (no page anchors).
- Closed: the catches around finding and inserting the scan pages are tested through the `@internal` seam `ScanPageReading` (`PlainTextOfScanPages`): reported, the layout document delivered, the reading not marked incomplete (a fault of own code is the same on every reading; a fix of such a fault must raise `CacheKey::FORMAT_VERSION`).
- The extra time of pdftotext per conversion is measured in plan 3.

## Next

Plan 3 of part 8b: check and report (spec section 3), then release 4.5.0. Line to paste after /clear:

```
Part 8b umsetzen gemäss docs/session-notes/2026-12-20-part-8b-handover.md: Plan 3 (Prüfung und Bericht) schreiben und selbständig ausführen, Opus implementiert, Fable reviewt. Stand von Plan 2: docs/session-notes/2026-12-21-part-8b-2-scan-pages.md.
```
