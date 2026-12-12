# Part 5b-1b: tables from drawn rules

Follows `2026-12-11-text-cell-tables-design.md`. Active only with `ColumnReading::Measured`, like 5b-1.

## Problem

The cells of some tables of text abut without any vertical gap; only drawn lines separate them (the comparison boxes of 24.1692.01 p8, 17, 18, 21, 22 and 29, the stop tables of 26.0939.01, the boxes "Herausforderungen | Handlungsbedarf" of 26.1326.01). Today they are read as flowing text columns, and their rows cannot be found from the text. Measured on 8 + 166 documents (investigation of 2026-12-12): a text rule ("both columns hold the same line") rests on one document and cuts the rows wrongly; drawn rules separate these tables from interviews, CVs, organisation charts and picture tiles.

## Decisions

- **A ruled grid is the evidence.** A band of `TextColumns` or `Unclear` with a drawn vertical rule in the gutter that covers at least 0.6 of the band height, and at least two horizontal rules that cross both columns over the extent of that rule, is a table of text cells. (Hits of the investigation cover 0.86 to 1.0, non-tables 0 to 0.28.) The thresholds are chosen on this corpus and noted at the constants.
- **The horizontal rules are row boundaries.** In a region that has rules, a row ends at a rule or at a gap in all columns. This also separates the rows of synopsis p11 that only a rule separates.
- **Rules are read for the pages that need them.** The layout reader measures the columns first; the pages with a candidate band (a gutter in a `TextColumns` or `Unclear` region, or a `TextCells` region) need their rules. Only their SVG (`pdftocairo -svg`) is read, under the time budget that the drawings use already. The regions are refined with the rules before the lines are built.
- **All or nothing per document.** If the rules of any needed page cannot be read (timeout, budget, too many paths), no page of the document uses rules. A document is then read as in 5b-1, and never half with and half without rules. The same poppler and the same machine that is fast enough give the same result.
- **`SvgDrawingReader` returns the rules** (horizontal and vertical line segments, thin filled rules and stroked lines, in pdftohtml pixels) in addition to the graphic regions. The graphic regions do not change.
- **Public API unchanged.** New classes `@internal`; `CacheKey::FORMAT_VERSION` and the profile version go up only if the standard reading changes (it does not).

## Not in this part

- p38, 42, 43 and 45 of 24.1692.01: no band arises there at all (the splitter refuses the rows). Building bands from rules is a later step, measured separately.
- The data grid 26.0939.01 p28 (11 columns of codes): it stays refused by `TextCellRows`, and the margin cut of the old table path is not touched.
- Cells with blocks (part 6).

## Risks

- The host of bs-docs runs poppler 20.11; its SVG (older cairo, paint in the style attribute) must be checked on a fixture before the release, or the step is a no-op there.
- A page of map tiles with frames (25.0711.01 p17) could be taken as a grid; Opus reads every difference.

## Proof

Standard reading byte-identical (8 and 166 documents). Reference pages in `tests/Corpus/textcells.tsv`: the six boxes of 24.1692.01, one stop table of 26.0939.01, one box of 26.1326.01, synopsis p11, and counter-cases with rules but no grid (26.0645.01 p42, an interview, a CV). Opus reads every `Measured` difference of the library corpus and of bs-docs; `bin/corpus columns` stays 35/35, the table figures do not get worse.
