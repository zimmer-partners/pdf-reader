# Part 9, step 9Bc: rotated text beside upright text

Date: 2026-12-24 to 2026-12-25. Branch: `feature/rotated-text-beside-upright-text`. Spec: `docs/superpowers/specs/2026-12-24-part-9bc-rotated-text-beside-upright-text-design.md` (with "Changed during the build"). Plan: `docs/superpowers/plans/2026-12-24-part-9bc-rotated-text-beside-upright-text.md` (with its Result). Step before: `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md`. Open points: `docs/open-points.md`.

## What was built

- **Margin furniture** (`MarginFurniture`, five rules over all pages of the document) leaves the text with the reason `margin-furniture`, a turned run of page numbers with `page-number`. The same rules choose the pages asked for word boxes. A sheet set sideways is not touched. A furniture piece of a rotated line that stays is not listed.
- **Watermarks** (`Watermarks`, `FontColour`): at least 4 times the body size, brightness 0.67 to 0.95 as it appears on white paper (colour mixed with white by the `opacity` of the `fontspec`), smaller text over it, or the same watermark proved on another page. Reason `watermark`. The word account counts the letters into which pdftotext cuts a slanted watermark as removed rightly when they spell exactly the watermarks of the page.
- **Rotated labels**: the reader hands the rotated words of upright pages on (`StructureDraft::$rotatedWords`). `RotatedLabelReader` runs after every table stage and `VectorFigureStage`, groups them (`RotatedLabelFinder`), judges them (`RotatedLabelJudge`) and reads what is no label of a graphic as a margin note, placed with `MarginNotePlacing`, which `MarginGlossExtractor` uses too. What stays out is listed as `rotated`. `UnreadRotatedText` lists at the end of the structuring what no stage took, so a profile without the stage loses nothing unlisted.
- Headings and tables of contents keep their box in the flow, so that a note finds its place before them.

All new classes are `@internal`; the public API and schema 2 are unchanged. Standard profile version 37, `CacheKey::FORMAT_VERSION` 44.

## Figures

At 56c8738 against develop 7877236, poppler 26.10:

- `bin/corpus run`: library 1 of 8 (bl-afp), general 7 of 65 (arxiv-attention, arxiv-resnet, de-kindergeld-form, invoice, irs-f1040, newsletter-nhcf, w9), bs-docs 1 of 166 (25.0711.01), private 3 of 8 (the watermark documents). One guardrail hit, intended: invoice tables 1 -> 2 (its totals, once the watermark is gone).
- 39 margin notes. In the nine documents with notes every other block is identical.
- `bin/corpus losses`: 62 of 86 pages right (43 before): margin furniture 8/8 (0), side labels 5/5 (0), watermarks 6/6 (0), sideways pages 6/6, not rotated 5/6, diagrams 22/24 (20), labels of graphics 8/11 (11), tables 1/9 (0). The three labels of graphics: bs-budget pp. 26 and 330 (a blur of the measure, one word each) and arxiv-resnet p5 (one of the five chart labels below).
- Unchanged: tables 39/39 found, 36/39 shapes, 627/648 rows, 0 missing numbers (private 2/2, 14/14); cells 9/9 (235/235); ruled tables 9/9 (448/448); columns 35/35; pages 53/53; frames 27/40.
- `tools/check-reading-report.php`: 0 documents differ in all four stores (the library store needs `php -d memory_limit=2G`). `composer check` green: 4050 unit, 133 integration tests.

A review subagent read all 34 changed pages beside the PDF: 25 better, 7 of the same value, 4 worse (the chart labels of bl-afp below); nothing lost, doubled or torn. The notes of w9, 25.0711.01 and newsletter-nhcf were checked in the rendered HTML in Safari by its document tree; no usable screenshot was made.

## Decisions during the build

By the owner:

- The word account gets the narrow rule for the letters of a slanted watermark (gate of `9Bc.gamma`).
- The opacity of a font counts into its brightness. Found on the public `invoice`, which the measure of the spec had missed because it looked at the colour alone.
- Five labels at charts that count as the decoration of a table stay read and are noted for part 18 (gate of `9Bc.theta`).
- A label is read when a raster image stands nearer than the vector graphic (photo credit of newsletter-nhcf p3).
- The credits of newsletter-nhcf p6 that stand in a wrong article are noted for part 18.

By the main session:

- `RotatedLabelReader` declares that it runs after `ExplainingListDetector` and `QuoteDetector` too; the plan named `VectorFigureStage` only, and the result depended on the order.
- An item that begins at most 1.5 letter heights below the upper edge of a label stands at its height (free gap 0.9 to 2.0).
- A note never stands inside a paragraph, however its place was found.
- The references of bs-budget pp. 26 and 330 stay as they are.
- Where the watermark is the most text of its page, the size is not asked if another page proves it.

## What the reviews found and what was fixed

- `9Bc.alpha`: two guards of the run of numbers without a test. `9Bc.beta`: a furniture piece of a line that stays was listed although its text was handed on. `9Bc.eta`: the declared order above. `9Bc.theta`: three README sentences said the opposite of the new standard profile.
- Whole branch: a watermark turned by a quarter in the middle of the page is read as a note on every page (no sample, open point); scans over all items of the document for every page with labels; README sentences on the internal stages.
- The spec's list of notes adds up to 32 labels, not 30. Its 898 narrow margin fragments are 894 by the count of `9Bc.alpha`; the cause of the difference is not known, all but the one outside the page are named.
- A measure by the colour of the font misses transparent text; a measure by the lists of removed text missed that the regions of five charts are refused as decoration of tables. The second measure with the real stage (`9Bc.theta`, before the profile) found both kinds of surprise in time.

## How to run the proof

The commands are in `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, section "How to run it". Beside them: `php bin/corpus cells --cells tests/Corpus/textcells-bsdocs.tsv --store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv` for the ruled tables, and `php -d memory_limit=2G tools/check-reading-report.php <store> <snapshot of HEAD>`. The watermark samples are private: numbers and shapes only.
