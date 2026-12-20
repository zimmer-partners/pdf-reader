# Part 8a: general corpus and word measure (2026-12-20)

Branch `feature/general-corpus-word-measure` (not merged). Spec `docs/superpowers/specs/2026-12-20-general-corpus-and-word-measure-design.md`, plan `docs/superpowers/plans/2026-12-20-general-corpus-and-word-measure.md`. The reading is unchanged: profile version 33, `CacheKey::FORMAT_VERSION` 38; `bin/corpus run develop HEAD` shows 0 changed documents on the library corpus (8), bs-docs (166), the general corpus (65) and the private samples (5).

## What was built

- **General corpus** `tests/Corpus/general/` (65 public documents of eleven kinds, addresses and checksums only, `documents.tsv` with kind and language; page limit 1000; `--corpus general`).
- **Text of pdftotext in the store**: `fetch` records `<store>/poppler/<id>/text.txt` and adds it to old stores without recording again; a text that fails is noted once as `textFailed` in `meta.json`.
- **Word measure** (`PdfReader\Completeness`: `WordSplitter`, `WordBag`, `WordComparison`, `WordDifference`; `PdfReader\Corpus`: `StateWords`, `StageTrace`, `SnapshotWordScorer`, `WordsJsonFormatter`, `WordScore`, `WordMeasureReport`, `WordGuardrail`, `DocumentCatalogue`, `SuspiciousForms`, `SuspiciousForm`, `SingleWordParagraphs`, `RepeatedPageLines`, `LooseAccents`, `SpacedLetters`, `HyphenEndedHeadings`; all `@internal`). The worker writes `<id>.words.json`: words of pdftotext against the layout (`reading`), each stage and the end; found, joined, split, lost, on purpose, surplus; five suspicious forms.
- **`bin/corpus words [A [B]] [--document ID]`**, the option `--corpus NAME`, the guardrail kind `words` (`--accept words:ID`; documents whose path changed, whose stages are not traced, without text or with a failed measure are named, not compared). Needs `ext-intl` (require-dev).
- Review findings 1 to 9 of the first review fixed (commits `c8c0648` to `d8bd88c`). Findings of the final review fixed (commits `d00d975` to `3c17b38`): letter-spaced words are reconciled page by page and the longest first, a cut has at most one part of a single character, a measure that fails or vanishes in the head is a violation, the report names the right reason for a document without a measure, a failed pattern fails the measure, `run` says once when `intl` is missing. The numbers below are those after these fixes.

## Starting numbers

### General corpus (65 documents, all measured; poppler 26.10)

| kind | documents | words | lost | lost % | on purpose | split | surplus | worst step | 1w | rep | acc | spc | hyp |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| academic | 8 | 197150 | 803 | 0.4 | 1722 | 450 | 578 | reading 734 | 218 | 171 | 325 | 4 | 3 |
| annual-report | 3 | 29522 | 38 | 0.1 | 835 | 4 | 10 | reading 22 | 4 | 0 | 0 | 0 | 0 |
| form | 4 | 10379 | 534 | 5.1 | 12 | 8 | 24 | VectorFigureStage 508 | 4 | 4 | 0 | 0 | 2 |
| government-report | 7 | 416796 | 335 | 0.1 | 1982 | 362 | 302 | ParagraphBuilder 443 | 62 | 183 | 0 | 204 | 8 |
| law | 11 | 168923 | 16909 | 10.0 | 6903 | 294 | 14734 | reading 16923 | 65 | 23 | 0 | 1 | 5 |
| letter-cv | 2 | 682 | 60 | 8.8 | 0 | 3 | 11 | reading 60 | 2 | 0 | 0 | 0 | 1 |
| minutes | 12 | 68697 | 13796 | 20.1 | 750 | 40 | 5 | reading 13778 | 201 | 0 | 1 | 12 | 18 |
| official-journal | 9 | 344941 | 527 | 0.2 | 3468 | 1068 | 721 | reading 476 | 181 | 329 | 0 | 142 | 3 |
| other | 7 | 24656 | 841 | 3.4 | 326 | 7 | 10 | VectorFigureStage 790 | 13 | 0 | 0 | 0 | 1 |
| scan | 1 | 5279 | 2 | 0.0 | 0 | 0 | 0 | end 2 | 533 | 0 | 0 | 0 | 0 |
| slides | 1 | 2814 | 116 | 4.1 | 0 | 0 | 0 | VectorFigureStage 112 | 4 | 31 | 0 | 0 | 0 |
| **total** | **65** | **1269839** | **33961** | **2.7** | **15998** | **2236** | **16395** | reading 32487 | 1287 | 741 | 326 | 363 | 41 |

Without `un-ar` (Arabic, out of scope: 15869 lost, 13755 surplus, the measure is meaningless for a right-to-left script) and `vd-payerne-pv` (13773, see finding 3) the other 63 documents lose 4319 of 1237523 words (0.3 %; 3995 before the final review fixes: the 324 more are words that chance letters and cuts of single characters had reconciled, see the known blur). Paths: 62 layout, 3 plain (`de-budenheim-ns`, `zh-herrliberg-gv`, `ocr-pricelist-1919`).

### The other three corpora

| corpus | documents | words | lost | lost % | on purpose | split | surplus | worst step | 1w | rep | acc | spc | hyp |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| library (`tests/Corpus/manifest.tsv`) | 8 | 398127 | 3092 | 0.8 | 4322 | 273 | 234 | reading 2698 | 943 | 8 | 0 | 0 | 8 |
| bs-docs (`--max-pages 60`) | 166 | 454729 | 9752 | 2.1 | 10521 | 276 | 398 | reading 5798 | 320 | 8 | 7 | 1 | 43 |
| private samples (local, ignored) | 5 | 11809 | 519 | 4.4 | 29 | 3 | 0 | reading 515 | 2218 | 12 | 0 | 0 | 1 |

bs-docs: 180 in the manifest, 14 longer than 60 pages not recorded; `fetch` added 166 texts and loaded nothing. Three documents of bs-docs and three of the private samples take the plain path.

Private samples (ids and numbers only): `gav-personalverleih` (other, layout) 6627 words, 506 lost (7.6 %); `rahmenvereinbarung` (other, plain) 3652, 13; `einschreibebogen` (form, plain) 1106, 0; `einsatzvertrag` (other, plain) 228, 0; `datenblatt-cas` (form, layout) 196, 0. Manifest and `documents.tsv` lie in the ignored folder `docs/session-notes/2026-12-19-mz-quality-review/`, the store in `var/corpus-private`.

## The three findings and their step

1. **`gav-personalverleih`**: 506 lost (7.6 %) at `reading`, all on pages 30 to 35 (landscape tables set rotated; 469 of the words stand in rotated fragments of pdftohtml). Part 9.
2. **`ch-sz-stipendium-form`**: 505 lost (52.9 %) at `VectorFigureStage` (508): the form's text stands over its drawn boxes and the stage takes the whole page as a graphic. Part 9.
3. **`vd-payerne-pv`**: 13773 lost (99.9 %) at `reading`: a scan whose text layer is invisible; pdftohtml writes only the nine visible stamps "Annexe N", so the layout has text, the converter stays on the layout path and the plain fallback never starts. The same cause in bs-docs: `22.0834.02` pages 18 to 33 (4515 of its 4658 lost), `26.0321.01` and `26.0331.01` pages 9 to 11 (377 each), `26.0555.01` page 22 (40); each such page is a 300 dpi JPEG with an unembedded Helvetica text layer and 0 fragments in pdftohtml. Parts 8b and 17.

## Worst ten documents (general corpus, without `un-ar`)

| document | lost | step | cause |
|---|---|---|---|
| vd-payerne-pv | 13773 | reading | invisible OCR layer (finding 3) |
| us-b | 875 | reading | rotated margin line of every page (bill name, job id, user) |
| newsletter-nhcf | 782 | VectorFigureStage 748 | a full page of text over a photo/drawing (p5) taken as graphic |
| ch-sz-stipendium-form | 505 | VectorFigureStage 508 | form text over its boxes (finding 2) |
| de-skript-ulm | 355 | reading | formulas: pdftotext and pdftohtml cut indices and fractions differently (blur), some rotated |
| arxiv-attention | 283 | reading | rotated words of the attention figures (pp 13 to 15) |
| bgbl-2020-jstg | 208 | reading 178, ParagraphBuilder 186 | words broken at line ends that pdftohtml and pdftotext cut differently (with 481 and 93 surplus: mostly blur); the three-letter words of the spaced signatures ("D e r") |
| bverfg | 150 | reading 165, ParagraphBuilder 96 | doubled initial letters ("LLeitsätze", surplus 935) and line end cuts |
| oj-gdpr-deu | 119 | reading | spaced words of the headings cut into letter groups differently by the two programs |
| slides-cs231n | 116 | VectorFigureStage 112 | text in diagrams of the slides |

## Counts per cause

Sorted with a scratch script (not committed): a word lost at `reading` counts as *rotated* when the same page holds it in a fragment of `width="0"` (or a rotated fragment holds it as a substring), *dropped by the reader* when pdftohtml wrote it on that page more often than the reading holds it (text drawn twice, a tab cut by the page edge), *no text in pdftohtml* when pdftohtml wrote no fragment on the page, else *other*. The 205 words that the worst ten of the general corpus lose more after the final review fixes (all at `reading`: de-skript-ulm 126, bgbl-2020-jstg 49, oj-gdpr-deu 17, arxiv-attention 12, bverfg 1) were sorted by the same rules from their changed pages: 15 dropped by the reader, the rest other. Stage numbers are the step numbers of `words --document`, which are approximate (a step compares two states, and a word cut at a line end can be lost in one step and surplus in the next), so the columns do not add up to `lost`.

| cause | library (all 8) | bs-docs (29 documents over 20 lost; 9310 of 9752) | general worst ten (17166) | private |
|---|---|---|---|---|
| page without text in pdftohtml (invisible OCR layer) | 0 | 5309 | 13773 | 0 |
| rotated text at reading | 2150 | 89 | 1183 | 469 |
| chart, figure and form text dropped by `VectorFigureStage` | 329 | 2643 | 1368 | 0 |
| dropped by the reader (drawn twice, side tabs, organisation chart labels) | 277 | 64 | 74 | 33 |
| contents page numbers (`TableOfContentsDetector`, by design) | 26 | 616 | 0 | 0 |
| other at reading (pdftotext cuts, glues or orders differently) | 279 | 359 | 768 (without Payerne) | 13 |
| `ParagraphBuilder` | 117 | 82 | 282 | 0 |
| plain path, page lines "Seite N" (`end`, 26.1546.01) | 0 | 39 | 0 | 0 |
| other stages | 25 | 18 | 10 | 1 |

Library by document: bl-afp 1911 (rotated map labels and chart axes 1579, `VectorFigureStage` 208), bs-budget 756 (rotated 494, organisation chart and side tabs 163, `VectorFigureStage` 76), bvb 136 (pdftotext glues the words of two columns, "MitarbeitendenperMitarbeiter": 70 in no step), zh 104 (a second text layer drawn twice is read once, 82; pdftotext glues column headers and numbers, 22), gr-23.5237.03 71, zp-lebenslauf 49 (rotated chart labels 45), bs-fkom 40, efd 25 (chart text, `VectorFigureStage`).

`26.1546.01` (worst step `end` 39, on purpose 0) is no measure fault: it takes the plain path (the layout has no text), where `end` is the whole reflow; the 39 are the page lines "Seite N von 13" that `TextReflower` removes. The plain path has no account of words removed on purpose (8b).

## Highest form counts

- `1w`: rahmenvereinbarung 1935 (private, plain path), ocr-pricelist-1919 533 (plain), bl-afp and bs-budget (library 943 in all), einschreibebogen 234, zh-herrliberg-gv 166 (plain), de-skript-ulm 121.
- `rep`: jorf-20230930-p000 224, rfc9110 171, bt-drs-19-25160 159, bgbl-2020-jstg 105.
- `acc`: de-skript-ulm 258, plos-one 64, arxiv-resnet 3; bs-docs 7.
- `spc`: bt-drs-19-25160 204, c-eesc-gdpr-deu 55, c-eesc-gdpr-eng 46, bgbl-2020-jstg 31.
- `hyp`: bs-docs 43, ag-obersiggenthal-er 12, library 8.

## Known blur of the measure

- Text that the reading drops on purpose (drawn twice, a tab cut by the page edge, rotated text) shows as lost at `reading`; only `PageNumberRemover` (and `RunningHeaderRemover` of old states) count as on purpose.
- pdftotext cuts some words differently (line ends, formulas, spaced headings); the reconciliation absorbs most, the rest shows as lost with a surplus beside it.
- A surplus of a word can hide a loss of the same word elsewhere in the document.
- Contents page numbers are lost at `TableOfContentsDetector` by design.
- The numbers of a step are approximate; `rep` is 0 for git states before 4.0.0 (no page per block).
- The measure needs `ext-intl`.
- Chance reconciliation remains, smaller: a cut may hold one part of a single character, and a spaced word takes the open single letters of its own page. Measured on four pairs of unrelated documents (the pdftotext words of one against those of the other), 2.3 % to 3.7 % of the unmatched words still count as joined or split (before the final review fixes 3.2 % to 12.5 %).
- A spaced word of three letters or fewer ("D e r", "D i e" of a signature) is not reconciled and counts as lost with its letters as surplus (bgbl-2020-corona p5, bgbl-2020-jstg p43).
- The measure counts words, not their order: text read in the wrong order counts as found. bgbl-2020-corona page 1 weaves its two columns line by line into one paragraph (the opening formula, the end of § 7 Absatz 2 of the right column and the contents "I n h a l t s ü b e r s i c h t" with its twelve articles), yet loses only 8 of 3203 words (0.2 %); only the counter `spaced-letters` pointed at it, by chance. Interleaved columns need a measure of order (part 9 or 8c).

## Open for 8b

- The library itself should account for the words it drops on purpose (reading: drawn twice, side tabs, rotated; stages: contents page numbers, page lines of the plain path), so that the measure can count them as on purpose instead of lost.
- The plain path: no on-purpose account, and its `end` step is the whole reflow.
- Scans with a text layer: a page whose text pdftohtml does not write while pdftotext does is a clear failure; the converter should notice it per page (Payerne, 22.0834.02) instead of trusting a layout that holds a few stamps.
- `ext-intl` is a dev requirement now; a check in every conversion (8b) would need it at runtime or a fallback.
- Single letters and short pieces are matched per document except for spaced words (the cuts of joined and split words take their pieces from the whole document). 8b puts the comparison into every conversion and should match page by page.
- On the plain path the snapshot text and the tables still show the layout reading, while the words file measures the plain path.
- The measure doubles the worker's peak memory on the largest document (about 594 MB of a 1 G limit).
- bs-docs' own worker writes no words files yet.
- `un-ar` dominates the sum of the kind `law` (15869 of its 16909 lost).
- bgbl.de builds `bgbl-2020-corona` anew for every download, so its checksum changes each time; the manifest pins the copy of 2026-12-20 (the second download; text identical to the first, layout differs only in the width of the footer stamp, word numbers identical).

Minor points of the last review (2026-12-20), not fixed:

- Spaced words of equal length are matched in the order of their first occurrence, and the cuts are greedy in that order: a stage that only reorders blocks can move `lost` by one (17 of 20 000 fuzz cases). Break ties by the word itself.
- The page rule of the spaced letters leaks through the cuts: `SingleLetterPool` is not lowered per page by what the cuts took, so a spaced word can in effect be spelled with a letter of another page.
- States before 4.0.0 put every block on page 0, so their spaced words are never reconciled and count as lost; the same holds for a block that starts on the page before its spaced word. A base older than 4.0.0 therefore shows more lost words than the head.
- A pdftotext text with an invalid byte fails the measure on the plain path (`hasEnoughText` of the worker throws), although `WordSplitter` tolerates such bytes.
- "Not measured" has an imprecise reason for a document whose text pdftotext could not write (`textFailed` in `meta.json`; `fetch` does not retry it) and for a words file with broken JSON.

## Starting point of each part

| part | number to start from |
|---|---|
| 9 (nothing lost) | rotated text at reading: library 2150, bs-docs 89, general worst ten 1183, private 469; `VectorFigureStage`: library 329, bs-docs 2643, ch-sz-stipendium-form 508, newsletter-nhcf 748, slides-cs231n 112 |
| 10 (characters) | `acc` 326 and `spc` 363 of the general corpus; doubled letters of bverfg (surplus 935); zh second text layer 82 |
| 11 (measures) | no word number; the per-kind table above is its baseline |
| 12 (line-true fallback) | the plain path documents: 3 general, 3 bs-docs, 3 private (`1w` 533, 166, 1935, 234) |
| 13 (columns) | bvb words of two columns glued by pdftotext (70 in no step); `ParagraphBuilder` 443 of the government reports (ff-de 205, ff-it 113; cause not yet proved) |
| 14 (page furniture) | `rep` 741 of the general corpus; on purpose 15998 (general), 4322 (library), 10521 (bs-docs) |
| 15 (text flow) | `ParagraphBuilder` losses (library 117, bs-docs 82, bgbl-2020-jstg 186, ff-de 205); `hyp` 41 and 43 |
| 16 (headings, contents) | `TableOfContentsDetector` 616 in bs-docs; `hyp` |
| 17 (scans) | vd-payerne-pv 13773, bs-docs 5309 on 4 documents |
| 18 (sidebars) | zp-lebenslauf 49 (rotated chart labels in its sidebar) |
| 20 (forms, slides) | ch-sz-stipendium-form 505 (52.9 %), slides-cs231n 116 |
