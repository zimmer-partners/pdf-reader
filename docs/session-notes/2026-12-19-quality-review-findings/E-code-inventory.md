# E: What ties the reading to the corpus (code inventory)

Scope: `src/Layout` (70 files, 10,004 lines), `src/Structure` (81 files, 15,037 lines), `src/Profile`, `src/Poppler`, `src/PdfConverter.php`; `src/Render` only where it matters. The code was read and grepped, not run. State: `develop` at 01bdf68 (4.4.1).

**Unit.** `PopplerPdfTextExtractor.php:116` calls `pdftohtml -xml -i -stdout` with no `-zoom`, so poppler's default zoom of 1.5 applies. `LayoutPage::PIXELS_PER_INCH = 1.5 * 72` (`LayoutPage.php:10`) and `SvgDrawingReader::PIXELS_PER_POINT = 1.5` (`:48`) confirm it: **1 px = 1/108 in = 0.667 pt**. Font sizes come from `<fontspec size>`, so they are in the same px. `BodyTextStyle` rounds them to whole pixels. In the corpus the body text is about 14 to 17 px (9.5 to 11.5 pt), with a line height of about 17 to 20 px and a word space of about 4 to 5 px.

---

## 1. Absolute geometry

### Counts

| | Count |
|---|---|
| `const` declarations in Layout, Structure, Profile, Poppler and PdfConverter | ≈ 480 (525 incl. Render and Document) |
| of these numeric | 345 |
| technical, no reading threshold (byte limits, time budgets, column indexes of `pdfimages`, unit conversions, year bounds) | ≈ 30 |
| **thresholds** | **≈ 311** |
| absolute geometry (px, pt or font-size px) | **69** (67 distinct; two are aliases of `TextCellMeasures::SAME_EDGE_TOLERANCE_IN_PIXELS`) |
| relative geometry (line heights, line pitches, font sizes, shares of page, cell or column, letters) | **≈ 115** |
| counts, character and word limits, shares of rows or pages | **≈ 127** |
| inline literals outside constants | few: `SpreadGutterFinder.php:35` (middle third of the page), `FootnoteRowFinder.php:190` (`< 2`), `LinePitches.php:64` (`1.0` line height); otherwise the code names its constants |

Of the 69 absolute values, **≈ 37 are (a) harmless rendering tolerances** (1.5 to 6 px), **≈ 28 are (b) and should scale** with font size, line height or digit width, and **≈ 4 are (c) and should be measured** (column widths, distances between columns). The tolerances are small enough to survive 8 pt or 14 pt type. The real risk is about 20 large values between 12 and 200 px that stand for "an em", "a line" or "a column".

### Full table

Judgement: **a** = harmless as absolute, **b** = should scale with font size, line height or digit width, **c** = should be measured from the document. "≈ lh" is the value in corpus line heights (about 19 px).

| Class:line | Constant | Value | Decides | J |
|---|---|---|---|---|
| SpreadGutterFinder:15 | MIN_GUTTER_WIDTH_IN_PIXELS | 12 px | gutter between the two pages of a spread | b |
| SpreadGutterFinder:35 | (inline) | middle third of the width | where a spread gutter is looked for | a (page share) |
| SvgDrawingReader:49 | MIN_SIDE_POINTS | 2.5 pt | a drawn box below this is a rule | a |
| SvgDrawingReader:53 | JOIN_DISTANCE_POINTS | 6 pt | shapes this close are one graphic | a/b |
| SvgDrawingReader:54 | MAX_CONNECTOR_LENGTH_POINTS | 150 pt (or 25 % of the page side) | a connector line joins shapes | a (has a page share) |
| SvgDrawingReader:56 | MIN_GRAPHIC_SIDE_POINTS | 72 pt (1 in) | smallest graphic | a (b for slides) |
| SvgDrawingReader:61/63/65 | MAX_RULE_THICKNESS / MIN_RULE_LENGTH / MAX_SLANT | 2.5 / 3 / 1 pt | what counts as a rule | a |
| TextCellMeasures:16 | SAME_EDGE_TOLERANCE_IN_PIXELS | 6 px | same column edge (also ColumnAnalysis:32, TextBesideText:22) | a |
| TextCellMeasures:25 | MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS | **150 px** (1.39 in) | text-cell columns, columns beside a rule (RuledGridRefiner:474, TextBesideText:97) | **c** |
| TextCellMeasures:28 | REGION_TOP_TOLERANCE_IN_PIXELS | 3 px | region top | a |
| ColumnBandFinder:26 | MIN_GUTTER_WIDTH | **12 px** | gap that separates two columns | **b** |
| ColumnBandFinder:27 | MIN_COLUMN_TEXT_WIDTH | 60 px | narrowest column text | b |
| ColumnBandFinder:28 | SAME_START_TOLERANCE | 6 px | same column start | a |
| ColumnBandFinder:31 | MAX_GAP_BETWEEN_ROWS | **80 px** (≈ 4 lh) | a band ends | **b** (line pitch) |
| ColumnBandFinder:32 | MAX_GAP_TO_A_TRAILING_ROW | 40 px (≈ 2 lh) | trailing row belongs to the band | b |
| ColumnBandFinder:33 | NEAR_GUTTER_DISTANCE | 90 px | a row reaches the gutter | b |
| ColumnBandFinder:34 | MIN_TEXT_COLUMN_WIDTH_OF_ROW | **200 px** (1.85 in) | a text column (not a table column) | **c** |
| AmountGridFinder:34 | SAME_END_TOLERANCE_IN_PIXELS | 4 px | rule ends meet | a |
| AmountGridFinder:36 | MAX_HEIGHT_OF_A_GAP_IN_THE_BORDERS_IN_PIXELS | 60 px (≈ 3 lh) | gap in a grid border | b |
| AmountGridFinder:44 | MIN_LENGTH_OF_A_COLUMN_RULE_IN_PIXELS | 20 px | vertical rule of a grid | b |
| AmountGridFinder:46 | MIN_WIDTH_OF_A_COLUMN_IN_PIXELS | 20 px | grid column | b (digit width) |
| SideBySideTexts:25 | MIN_GUTTER_WIDTH_IN_PIXELS | 12 px | gutter of side-by-side texts | b |
| SideBySideTexts:35 | MIN_EXTRA_WHITE_OF_A_BREAK_IN_PIXELS | 2 px | paragraph break white | a/b |
| SideBySideTexts:51 | SAME_START_TOLERANCE_IN_PIXELS | 4 px | | a |
| MergedRules:17/19 | SAME_LINE / SAME_STRETCH_GAP | 4 / 4 px | rule merging | a |
| GridGeometry:16 | RULE_TOLERANCE_IN_PIXELS | 3 px | text against a rule (also alignment and amounts) | a |
| GridGeometry:19 | MIN_WIDTH_OF_AN_EMPTY_COLUMN_IN_PIXELS | 20 px | empty grid column | b |
| MeasuredRows:25 | MARGIN_GAP_IN_PIXELS | 3 px | margin reference beyond the body | a/b |
| MeasuredRows:31 | MAX_REFERENCE_WIDTH_IN_PIXELS | 25 px | margin reference ("1, 2") | **b** (digit width) |
| MeasuredRows:51 | SAME_EDGE_TOLERANCE_IN_PIXELS | 4 px | | a |
| RuledGridRefiner:51 | MIN_WIDTH_OF_A_GUTTER_SEARCH_IN_PIXELS | 12 px | | b |
| RuledGridRefiner:53 | ROW_RULE_MARGIN_IN_PIXELS | 30 px | row rules searched above and below a region | b |
| PageMarginLabels:22 | SAME_PLACE_TOLERANCE_IN_PIXELS | 6 px | | a |
| ColumnAnalysis:27 | BODY_FONT_SIZE_TOLERANCE | 0.5 px | same body size | a (rounding) |
| DoubledText:20/22 | MAX_GAP / MAX_SHIFT_BETWEEN_PIECES | 1.5 / 2 px | doubled text | a |
| GridCellFragments:21 | TEXT_BESIDE_A_RULE_IN_PIXELS | 3 px | | a |
| GridCellFragments:24/30 | MAX_ESTIMATE_ERROR(_OF_THE_WEIGHTED_ESTIMATE) | 30 / 40 px | cut of a fused cell by letter widths | **b** (em) |
| GridCellFragments:39–50 | CHARACTER_WIDTHS | Helvetica AFM | letter widths of every font | **c** (font assumption, see §4) |
| PopplerXmlLayoutReader:32 | GLUE_GAP_PIXELS | 2 px | fragments glued without space | b (half a word space at 6 pt) |
| PopplerXmlLayoutReader:50 | MAX_UNREADABLE_HEIGHT | 5 px (3.3 pt) | text below is dropped | a |
| PopplerXmlLayoutReader:53 | MAX_SHIFT_OF_A_SECOND_LAYER_PIXELS | 2 px | text drawn twice | a |
| TextCellColumns:19 | MIN_COLUMN_WIDTH_IN_PIXELS | 60 px | text-cell column | b |
| RowStartAlignment:20/22 | SAME_ROW / SAME_START | 3 / 4 px | | a |
| FootnoteExtractor:42, HeadingDetector:51, QuoteDetector:31 | SIZE_TOLERANCE | 0.5 px font size | "same size" / "smaller than the body" | a (3 to 4 % at 12 to 17 px) |
| MarginGlossFinder:49, MarginEdge:17, BodyEdges:23, StyleChangeStarts:22 | edge tolerances | 4 px | | a |
| TableLine:21 | MIN_COLUMN_GAP_PIXELS | 12 px, but `max(12, 1.2·lh)` (:88) | cell gap | a (floor only) |
| TableLine:27 | MIN_GAP_BETWEEN_NUMBERS_PIXELS | 4 px | two numbers are two cells | **b** (word space: 3.3 px at 8 pt) |
| AmountGridRows:56 | MAX_OFFSET_OF_A_TITLE_FROM_THE_COLUMN_EDGE | 3 px | spanning title | a |
| WrappedLabel:34 | ESTIMATED_EDGE_TOLERANCE_FACTOR × ANCHOR_TOLERANCE | 9 px | wrapped label edge | b |
| ListDetector:51 | INDENT_TOLERANCE | 2 px | hanging indent | a |
| ListDetector:53 | CLEARLY_FURTHER_RIGHT | 8 px | indented line | **b** (em) |
| TableBuilder:41 | ANCHOR_TOLERANCE | 4.5 px | column anchors, header placement (TableHeader:80/173, TableLine:275) | a/b |
| TableBuilder:53 | MIN_GAP_OF_A_TRAILING_REFERENCE_PIXELS | 3 px | | a |
| PageNumberRemover:33 | POSITION_TOLERANCE_PX | 1.5 px | | a |
| HeadingDetector:56 | SAME_LEFT_TOLERANCE | 2 px | | a |
| FusedValues:26/31 | MAX_DISTANCE_OF_THE_LAST / INNER_COLUMN | 5 / 10 px | split of fused values | **b** (digit width) |
| QuoteDetector:33 | CLEARLY_INDENTED | 8 px | a quote is indented | **b** (em) |
| FigureFilter:26 | MIN_PRINTED_INCHES | 1 in | smallest figure | a (physical, fine) |

Page-share geometry, which is already relative but assumes a portrait report: `PageMarginLabels:19` (`OUTER_MARGIN_START_SHARE` 0.96), `PopplerXmlLayoutReader:47` (a tab is cut off when it starts in the outer tenth), `PageNumberAnalysis:43-44` (centre band 0.4 to 0.6), `DocumentFrameMeasure:27` (`FULL_PAGE_SHARE` 0.8), `ColumnAnalysis:44,99` (a spread is about twice the width of a portrait page; only portrait pages count).

### The 15 most likely to break (8 pt or 14 pt body, US Letter, landscape, slides, A5)

| # | Where | Why it breaks |
|---|---|---|
| 1 | ColumnBandFinder:34 MIN_TEXT_COLUMN_WIDTH_OF_ROW 200 px | A5 two-column text or a three-column newsletter on Letter has columns of 130 to 190 px, so the columns are never found and the lines are woven. |
| 2 | TextCellMeasures:25 MIN_DISTANCE_BETWEEN_COLUMNS 150 px | Narrow synopses (A5, 8 pt) are left to `TableDetector`. Already a known weakness (26.0939.01). |
| 3 | ColumnBandFinder:26 MIN_GUTTER_WIDTH 12 px | On slides (24 to 32 pt, word space 9 to 14 px) and in justified 14 pt text, word spaces become "gutters" and give false columns. With 8 pt in tight columns, real gutters of 9 to 11 px are missed. |
| 4 | SideBySideTexts:25 and SpreadGutterFinder:15 (12 px) | Same as #3. |
| 5 | ColumnBandFinder:31 MAX_GAP_BETWEEN_ROWS 80 px | At 14 pt that is about 3 lines, on slides about 1.5 lines, so bands are cut at every paragraph. At 8 pt it is about 6 lines, so bands run over headings. |
| 6 | ColumnBandFinder:32/33 (40 / 90 px) | Same family as #5. |
| 7 | TableLine:27 MIN_GAP_BETWEEN_NUMBERS 4 px | At 8 pt a word space (≈ 3.3 px) is below it, at 14 pt (≈ 5.5 px) above it. Numbers that pdftohtml splits at a thin thousands space become two cells. |
| 8 | MeasuredRows:31 MAX_REFERENCE_WIDTH 25 px | At 14 pt, "1, 2" is about 30 px, so margin references are not seen. At 8 pt, a three-digit amount (≈ 20 px) looks like a reference. |
| 9 | FusedValues:26/31 (5 / 10 px) | Digit width scales with the type (8 pt ≈ 6.7 px, 14 pt ≈ 11.7 px): the split misplaces parts or refuses them. |
| 10 | GridCellFragments:24/30 (30 / 40 px) together with the Helvetica widths | At 14 pt or in another font family, the error bound is crossed and cells stay fused. With condensed fonts the cut goes in the wrong place. |
| 11 | AmountGridFinder:46 and GridGeometry:19 (20 px column) | At 8 pt, narrow grid columns (codes, "%") of 15 to 19 px are refused, so the whole grid is not read. |
| 12 | AmountGridFinder:36 (60 px) and RuledGridRefiner:53 (30 px) | They stand for about 3 and 1.5 lines. In large type, grids are split; in small type, rules of the next table are taken. |
| 13 | QuoteDetector:33 and ListDetector:53 (8 px "clearly indented") | At 14 pt or on slides (em 21 to 40 px), any jitter in the left edge (optical margin, bullets) exceeds 8 px and becomes an indent or a quote. |
| 14 | TextCellColumns:19 and ColumnBandFinder:27 (60 px) | Slides with 30 pt labels make each short label "a column". At 8 pt, real narrow columns are missed. |
| 15 | PopplerXmlLayoutReader:47, PageNumberAnalysis:43, ColumnAnalysis:99 (portrait shares) | On landscape or slide pages, the "outer tenth" and the page-number centre band apply, but the spread logic ignores a document without portrait pages. On landscape pages inside a portrait document, the frame and running-row measures mix two page geometries (`DocumentFrameMeasure` medians). |

---

## 2. Count and share thresholds tuned on the corpus

| Where | Value | What it says | General typography, or only these documents? |
|---|---|---|---|
| BodyEdges:20-22 | 8 runs ≥ 45 characters per page (3 to borrow) | a page has a body edge | **Corpus.** The 45 characters assume a single column of about 70 to 90 characters in German. Two-column, A5, slides and CJK pages never reach it, so margin notes stay woven. |
| MarginGlossFinder:41-56 | 6 words / 40 characters, continuation 10 / 44, 160 characters, 8 lines, beside ≥ 40 characters, digit share 0.5, wrap rule "more than half" | margin note | **Corpus.** Tuned on bs-fkom, bs-budget and bl-afp. Character counts depend on the language (German words are about 6.3 letters, English about 4.7). |
| GraphicRegionFilter:44 | average sentence line ≥ 35 characters | text versus chart labels | mixed: the idea is general, the value depends on the column width |
| TitleExtractor:18-19, TextReflower:38-42 | title 25 to 300, heading ≤ 80, following ≥ 40 characters | title and heading of the plain-text path | **Corpus** (Grosser Rat titles) |
| HeadingDetector:48, LetteredHeadingFinder:30 | ≤ 120 characters | heading length | roughly general |
| HeadingDetector:52 | MIN_STYLE_OCCURRENCES 2 | a heading style must recur | general, but fails short documents (the "Beilagen" case) |
| TableBuilder:42-49 | ≥ 3 rows, ≥ 2 columns, tabular share 0.6, running-text share 0.4, short cells ≤ 25 characters on average | a table | the structural rules are general; the 25 characters are a German label length |
| SparseColumnAnchors:21, RowHeaderColumn:23/29, TableDetector:45, TextCellTableDetector:31, GroupedAmountRow:19 | 25 / 80 / 130 / 70 / 80 / 120 characters | label and title lengths | **Corpus** |
| AmountGridFinder:22-31 | grid of ≥ 3 columns with 2 value columns, or ≥ 12 columns; 60 % values per column | ruled amount grid | financial-report specific |
| AmountPages:19 | ≥ 10 amounts per page before rules are drawn | performance gate | general (cost) |
| GroupedAmountListFinder:37-40 | 5 value rows, 1 group break, 3 grouped amounts | grouped credit list | specific (budget lists) |
| AccountNumberColumn:31-32 | 3 rows "NN Capitalised" (1 below "Kt. Bezeichnung") | account column | specific (Swiss public accounting, see §3) |
| RunningRows:22-28, RunningRowFinder:21, DocumentFrameMeasure:21, PageNumberAnalysis:31-47 | ≥ 3 pages, 25 % of pages, ≤ 3 rows, 12 pages without number per section, share 0.5 | running headers, page numbers, frames | general typography; fails on documents shorter than 3 pages (letters, forms, one-page notes): they get no frame, so the 12 % fallback is gone and the page number stays in the text |
| BodyTextStyle:24 | 10 rows to overrule a smaller page style | quoted passage | corpus (bs-docs answers) |
| QuoteDetector:34-35 | ≤ 400 lines, italic share ≤ 0.5 | quote | general |
| ListDetector:61 | ≤ 12 lines to the next marker | list continuity | general |
| FootnoteMarker:26-27, FootnoteRowFinder:25/28, PopplerXmlLayoutReader:59 | 1 to 3 digits, ≥ 8 characters of note text, ≤ 3 markers in a list | footnotes | general for numeric markers |
| FootnoteExtractor:45-47 | note ≤ 2 pages after the marker, ≤ 2 runs | notes away from the foot | corpus (bs-budget p120) |
| HintText:21 (Render) | 12 figures counted | rendering | neutral |

In short: **rules that count structure** (rows, columns, repeating pages) **describe typography in general**. **Character and word limits describe German Swiss government documents** and should be expressed in measured units: the share of the usual line width (`ParagraphStarts::findUsualLineWidthPerPage`), or a multiple of the document's median label length.

---

## 3. Language and locale

### What `Conventions` already holds (`src/Profile/Conventions.php:45-62`)

`pageWord` ('Seite'), `pageOfWords` ('/', 'von'), `maxPageNumberDigits`, `contentsTitles` ('inhalt', 'inhaltsverzeichnis', 'verzeichnis'), `defaultContentsTitle` ('Inhalt'), `businessNumberPattern` (`\d{2}\.\d{3,5}\.\d{1,3}`, a Grosser Rat number used by `TitleExtractor:26` and `HeadingDetector:71`), `thousandsSeparators` (Swiss apostrophes, '.', spaces), `currencyWords` and `currencyPrefixWords` (CHF, Fr., Franken, EUR), `millionWord` ('Mio.'), `pageNumberDashes`, `referencePattern`/`referenceUrlTemplate`/`referenceRules`, `pageReferencePatterns` (empty; `GERMAN_PAGE_REFERENCE` is offered), `bracketedAmountsAreNegative`.

Consumers: AmountText, CellValueReader, RowHeaderColumn, TableOfContentsDetector, HeadingDetector, TitleExtractor, TextReflower, PageNumberForm, InlineSpanBuilder, PageReferenceLinker. **No decimal sign** is a convention: `CellValueReader:49` infers per document whether '.' is decimal; ',' is always accepted as decimal.

`Labels` (`src/Render/Labels.php:40-48`, `german()` default, `english()` exists) holds the renderer texts. These are clean.

### Hard-coded outside `Conventions` and `Labels`

| File:line | What | Language-neutral option |
|---|---|---|
| Structure/LineJoiner:17 | hyphen kept before `und, oder, sowie, bzw, resp, bis, statt`; otherwise the hyphen is dropped before a lower-case word; kept before an upper-case one | per-language list in Conventions (en: and, or, to; fr: et, ou). Better: keep the hyphen when the joined word does not occur elsewhere in the document but the hyphenated form does (document lexicon). Dropping before lower case is wrong for English compounds ("well-known"). |
| Structure/TableLine:243 | a label wraps when it ends in `und`/`oder` | same list as above |
| Structure/PrintedTableOfContents:18 | `Abbildungs/Tabellen/Anhangs/Beilagen-verzeichnis` | move to Conventions (`figureListTitles`), or detect by structure (dot leaders plus page numbers after the ToC) |
| Structure/MissingValueMark:16 | `n.a., n.v., k.A., x` | Conventions list (en: n/a, –, N/A; fr: n.d., n.c.) |
| Structure/TableHeader:42,44 | `n.a.`, `X` as no value; `n.a.` as percentage | same list |
| Structure/RowHeaderColumn:32 | unit 'FTE' (the currencies come from Conventions) | Conventions `unitWords` |
| Structure/AccountNumberColumn:27-30, LabelCode:25, OpenParagraph:18 | number followed by **a capitalised word**; header "Kt. Bezeichnung" shape `\p{Lu}\p{L}{0,3}\. \p{Lu}\p{L}+` | Capitalisation is a German-noun signal. English labels are often capitalised too, but running text is not, which flips the evidence. Scripts without case never match (silently no column). Replace with "a letter" plus column geometry. |
| Layout/SideBySideTexts:44, Structure/TextCellRows:60, TextCellContinuation:21, TableLine:243 | a line starting in lower case continues the cell or sentence | works for any cased script, never fires for CJK, Arabic or Hebrew (falls back to geometry; acceptable) |
| Structure/SentenceEnd:18, TextReflower:23, SideBySideTexts:45 | sentence end `. ! ? : ; » "` | add `。！？` and `”` `’`; Spanish `¿¡` at the start is harmless |
| Structure/QuoteDetector:36-39 | quote starts with `« " „ “`; ends with `»` | Swiss/German guillemets first; add `‹ › ” ‚ 「」` or move to Conventions `quotationMarks` |
| Layout/RowMeasure:21 | page form `von|of` hard-coded (bypasses `pageOfWords`) | use `Conventions::pageOfWords` |
| Layout/PopplerXmlLayoutReader:38,41 | a raised 2 or 3 after `km cm dm mm m` is an exponent | metric is international, but add `ft in sq` and `CO2`. Vocabulary rule, documented as such. |
| Layout/FootnoteRowFinder:219, MeasuredRows:46,48 | a note text starts with a letter, `«` or `§` | `§` and `«` are German/Swiss; add `"` `“` `(`; otherwise neutral |
| Structure/ExplainingListLine:22, AmountList:23, Layout/DigitWidths:16, FusedCells:27 | amount patterns with `’'` as thousands and `.` as decimal **hard-coded** | build from `Conventions::thousandsSeparators` the way AmountText does. A comma-decimal document ("1.234,5") is misread here today. |
| Structure/AmountGridHeaderLines:31-34, TableHeader:33/40, ParagraphStarts:47, AmountGridRows:65, ColumnKinds:34-35, AccountNumberColumn:34-35 | years `(19|20)\d\d`, 1900 to 2100 (6 copies) | neutral enough. Fiscal years "2025/26" and "FY25" are not years; one shared `Year` helper |
| Structure/LetteredHeadingFinder:33, GroupedAmountListFinder:49, LabelCode:16 | `[A-Z]\.` and `[A-Z]\d{1,2}` (ASCII only) | `\p{Lu}`; roman numerals (I., II.) are missing everywhere |
| Structure/ListMarker:25-30, ParagraphStarts:27, TextReflower:24-25, HeadingDetector:50 | bullets `• – -`, the letter `o`, `1.` `1)` `a)` | add `▪ ◦ ‣ ●`, `(a)`, `i.` `ii.`, `*`; neutral in kind |
| Structure/ParagraphStarts:40 | entry code `\p{Lu}{2,5}-\d{2,4}` ("BVD-602") | bs-budget specific; drop it or move it to a profile |
| Structure/HeadingNumber:14 | `1.2.3 Title` | neutral |
| Structure/DotLeaderLine:15 | `\.{2,}` | add `…`, `·`, `_` leaders |
| Structure/AnchorGenerator:15 | ä→ae, ö→oe, ü→ue, ß→ss and French accents | use `Normalizer`/`iconv` transliteration for all |
| Structure/InlineSpanBuilder:44-50 | trailing punctuation incl. `» „ ‹ ›` | neutral (a superset) |
| Document/FootnoteMarker:34 | "10 118. Geschäftsbericht" exception: three digits after a note number are an amount unless followed by `. Letter` | a Swiss thousands-space assumption; fine with a space separator |
| Profile/Conventions defaults | all German or Swiss (see above) | see below |
| Render/Labels | German default, English available | fine |

Not found anywhere in the code: month names, `Art.`, `Abs.`, `Ziff.`, `ff.` (only in `GERMAN_PAGE_REFERENCE`, which is opt-in) and `§` rules other than the note start. Footnotes of the form `1)` are only half supported: FootnoteRowFinder:219 and TableEnd:30 accept `\d\)`, but the extractor's markers are raised digits only (known weakness 24.1692.01).

### Can the `Conventions` defaults be chosen automatically?

- **pageWord and pageOfWords:** yes. `PageNumberAnalysis` already finds the running rows with a number; the word in front of the number on most pages, and the word between two numbers, can be learned (`RunningRows`, `PageNumberForm`).
- **thousandsSeparators and the decimal sign:** yes, by statistics. Count digit groups `\d{1,3}(X\d{3})+` against `\d+Y\d{1,2}` per character X and Y over all amount cells. The decimal-point inference of `CellValueReader:49` is the start of this.
- **currency and million words:** partly. Take the most frequent non-numeric tokens directly beside amounts in table cells and headers. A word list per language is safer.
- **contentsTitles:** a per-language list, or the outline (`OutlineEntry`) plus dot leaders.
- **businessNumberPattern:** should default to *none*. Today a Grosser Rat pattern is the default of a general library.
- **Language:** a cheap detector (stop-word frequencies over the first 2,000 words) could pick a per-language `Conventions` preset. It must stay **opt-in** (`Conventions::forLanguage('en')` / `detect()`): a changed default changes the profile fingerprint and the readings of bs-docs.

---

## 4. Structural assumptions

| Assumption | Where | When it does not hold |
|---|---|---|
| Left-to-right, top-to-bottom reading order; rows sorted by `[top, left]` | `FragmentRows:24,39`, `MeasuredRows`, `ColumnAnalysis` (regions top to bottom, left half of a spread first) | **Silently wrong** for RTL scripts (Arabic, Hebrew): words and cells are reversed |
| Rotated text is noise | `PopplerXmlLayoutReader:418` (`isRotated`, width < 0.15·height·characters) drops the fragment; `liesOutside` drops cut-off tabs | **Silent loss:** rotated table headers and landscape-rotated tables on portrait pages disappear |
| One body text size per document (with per-page exceptions) | `BodyTextStyle`; also measured separately in `ColumnAnalysis::findBodyFontSizes`, `FootnoteExtractor::bodyFontSize(ByPage)`, `HeadingDetector::bodyStyle`, `GraphicRegionFilter::bodyFontSize`, `StyleChangeStarts::measureBodySizes`, `QuoteDetector`, `MarginGlossFinder::findDominantStyle`, `TableHeader` (smallestBodyType) | Slides and mixed reports (cover pages, tables at 7 pt, body at 11 pt): degrades gradually, but each stage may disagree about what "body" is |
| Headings are larger (`HEADING_SIZE_FACTOR` 1.25) or bold, or numbered, or in the outline | `HeadingDetector`, `BodyTextStyle:27`, `PrintedTableOfContents` | Documents with headings in body size and only a colour change: no headings (falls back to paragraphs, readable) |
| Footnotes at the foot inside the text frame, numeric raised markers 1 to 3 digits; symbols `* † ‡` only at the foot | `FootnoteRowFinder`, `FootnoteExtractor`, `PopplerXmlLayoutReader:56` | Endnotes, `a b c` markers, `[1]` brackets: left as paragraphs with digits in the text (readable, not structured) |
| Page numbers in a header or footer, ≥ 3 numbered pages | `PageNumberAnalysis`, `PageNumberRemover` | Short documents keep their page number as a paragraph |
| Portrait pages; a spread is twice the width of a portrait page | `ColumnAnalysis:99,140-160` | Landscape-only documents work as single pages. Slides: frame and running-row logic work, but the gloss, column and body-edge counts (45 characters × 8) never fire |
| Fonts are Helvetica-like (the fragments carry no font family) | `GridCellFragments:39-50` (Helvetica AFM), `BodyTextStyle` docblock | Wrong cuts of fused cells in Times or condensed fonts (only in ruled amount grids) |
| Tables of amounts with Swiss formats, account numbers, margin references, tab letters "F 2030 B" | AmountGridFinder, AmountGridRows, GroupedAmountList*, ExplainingList*, MarginNumbers, AccountNumberColumn, FusedValues, SparseColumnAnchors, TableHeader | Mostly **fall back**: a candidate that does not fit stays paragraphs. The risks are false positives: `AccountNumberColumn` on any "12 Capitalised" list, `ExplainingListDetector` on numbered notes |
| Margin glosses in the right or left margin of a single-column body | MarginGlossFinder, BodyEdges | Safe: no body edge, no gloss |
| Poppler ≥ 20.11 output shape (doubled text, fused fragments) | DoubledText, FusedCells, PopplerXmlLayoutReader | Versions differ; documented in CLAUDE.md |

Where the reading fails, it mostly fails **safe**: a refused table becomes paragraphs, a missing frame leaves running headers in the text. The failures that are **silently wrong** are RTL order, dropped rotated text, the hard-coded `’'.` amount patterns on comma-decimal documents, LineJoiner on English compounds, and false gutters from absolute px values on large type.

---

## 5. The chain

### Pipeline in plain words

1. **`PdfConverter::convert`** (`src/PdfConverter.php:63`): runs pdftohtml (XML), then reads the layout. If the layout has fewer than 20 characters (`:36`) it takes the **plain-text path** (`pdftotext` → `TextReflower` → spans) or throws `NoTextException`. Images (`pdfimages`) and vector regions (`pdftocairo -svg`, `SvgDrawingReader`) are read under their own time budgets.
2. **Layout reading** (`PopplerXmlLayoutReader::read`, `:80-119`), all **once per document**:
   - fragments per page: doubled layers, rotated and outside text dropped, fused cells split by `FusedCells` and `DigitWidths`, footnote markers marked;
   - `ColumnAnalysis` gives column regions, using `ColumnBandFinder`, `SpreadGutterFinder` and `TextCellColumns`;
   - on candidate pages the drawn rules are fetched (45 s budget), then `RuledGridRefiner` and `AmountGridFinder` with `RegionsAroundGrids`;
   - `MeasuredRows` turns fragments into lines per region, with margin references;
   - `TextFrameAnalysis` gives page frames, running rows and the footnote area (`BodyTextStyle`, `PageFrameMeasure`, `DocumentFrameMeasure`);
   - `PageNumberAnalysis` gives the page numbering scheme.

   Result: `PdfLayout` (pages, lines, frames, scheme, column regions).
3. **`DocumentStructurer::structure`** turns the layout into a `StructureDraft` (`FlowItem`s) and runs the 16 stages of `Profile::standard()` (`Profile.php:119-136`) in this order:

   | # | Stage | Kind |
   |---|---|---|
   | 1 | PageNumberRemover | generic |
   | 2 | MarginGlossExtractor | generic idea, tuned on reports |
   | 3 | HeadingDetector | generic |
   | 4 | TableOfContentsDetector | generic |
   | 5 | FootnoteExtractor | generic, numeric markers |
   | 6 | QuoteDetector | generic, Swiss quotes |
   | 7 | **AmountGridTableDetector** | financial |
   | 8 | TextCellTableDetector | synopses, semi-general |
   | 9 | **GroupedAmountListDetector** | budget lists |
   | 10 | TableDetector | generic core with financial add-ons: AccountNumberColumn, MarginNumbers, FusedValues, SparseColumnAnchors, tab letters in TableHeader |
   | 11 | **ExplainingListDetector** | margin-number explanations |
   | 12 | VectorFigureStage | generic |
   | 13 | ListDetector | generic |
   | 14 | ParagraphBuilder | generic |
   | 15 | FigureHintInserter | generic |
   | 16 | TitleExtractor | generic, but uses the business number |
4. **After the stages**: `InlineSpanBuilder` (links, markers, references), `PageReferenceLinker`, `TableSemantics` (column kinds, values, row headers).

### Shared measurements, and where the same thing is measured several ways

| Quantity | Measured in | Comment |
|---|---|---|
| Body font size | **≈ 9 places** (listed in §4) | Each stage has its own definition: by characters, by lines, per page, per document, smallest, dominant |
| Line pitch | `LinePitches::of` computed **separately in 9 stages** (MarginGlossExtractor, QuoteDetector, TextCellRegionFinder, ListDetector, TableDetector, ExplainingListFinder, GroupedAmountListFinder, LetteredHeadingFinder, ParagraphBuilder), plus `PageFrameMeasure::measureBodyLineHeight`, `AmountGridHeaderLines::findUsualPitch`, `RowStartAlignment::findUsualGap`, `TextCellRows` (its own pitch with the same 1.5 tolerance), `WrappedLabel` and `ParagraphStarts` row pitch | `LinePitches::of` merges `linesOfFootnotes` but other stages do not (noted in CLAUDE.md 5c-9) |
| Usual line width / right edge | `ParagraphStarts::findUsualLineWidthPerPage`, `ListDetector::usualRightEdgePerPage`, `TextReflower::usualLineWidth`, `BodyEdges` (45-character runs) | 4 definitions (90th percentile, long runs) |
| Text frame | `TextFrames`, once in the layout | used only by FootnoteExtractor, ZoneOfLine and PageNumberRemover |
| Digit width | `DigitWidths`, layout only | not available to `TableLine`, `FusedValues` or `MeasuredRows`, which use px instead |
| Column model | `ColumnAnalysis` regions in `PdfLayout::$columnRegions` | measured once (good) |
| Body edges | `BodyEdges` (Structure), versus the frames in Layout | two edge models |

### What a cleaner general structure would look like

1. **One measurements object, computed once** in the layout reader and carried as an `@internal` field of `PdfLayout` and `StructureDraft`, as `textFrames` already is (`DocumentMetrics`, with per-page `PageMetrics`):
   - body style (size, weight, line height, pitch);
   - em, word space and digit width (from `DigitWidths`);
   - usual measure (line width) and body edges;
   - text frame and column model;
   - page size and orientation.

   Starting points: `BodyTextStyle`, `LinePitches`, `DigitWidths`, `TextFrames`/`PageFrameMeasure`, `BodyEdges`, `ParagraphStarts::findUsualLineWidthPerPage` and `ColumnAnalysis::findBodyFontSizes`. Stages read it instead of measuring again.
2. **Thresholds in units of the measurements.** A small value type such as `Length::lineHeights(1.5)`, `::em(0.7)`, `::digits(2)` or `::measure(0.85)` that is resolved against the metrics of the page. The ≈ 28 constants judged **b** move first, together with the 45-character and 25-character limits (as shares of the measure). The ≈ 37 tolerances judged **a** stay in px.
3. **Phases and packs.** `OrderedStage` already gives the order (`runsBefore`, `runsAfter`). Group the stages as:
   - *cleanup*: 1, 2;
   - *block finding*: 3 to 6;
   - *tables*: 7 to 11;
   - *figures*: 12;
   - *flow*: 13, 14;
   - *finishing*: 15, 16.

   Split the tables phase into a **generic table core** (TableDetector without the financial add-ons, TextCellTableDetector) and a **financial-report pack** (AmountGridTableDetector, GroupedAmountListDetector, ExplainingListDetector, plus the AccountNumberColumn, MarginNumbers and FusedValues hooks inside TableBuilder). The pack can stay in `standard()`; a `Profile::general()` leaves it out.
4. **A cheap page and document classification** before the stages. It uses features that are already measured: aspect ratio, body size, characters per line, lines per page, numeric share (`NumericShare`, `AmountPages`), drawn rules (`PageRules`), image cover (`FigureFilter`). Kinds would be *running text*, *tabular report*, *form*, *slides*, *scan*. The kind selects packs and parameters, for example no column-band finding on slides and no gloss rules on two-column pages.
5. **Confidence instead of yes or no.** `TableBuilder` already refuses; let candidates carry a score, for example the share of rows that fit the anchors, header placement, `TableMeasure`-like checks. A low score falls back to *lines* (one paragraph per row) instead of a garbled table or glued paragraphs. This would address the known "paragraphs glued where tables appear" faults.

### Main risks

- **No byte-identical proof.** Converting a px constant to `k × em` is only identical where the corpus body size equals the calibration size. The corpora mix 14 and 17 px bodies, so every conversion changes some readings. Before touching the constants, a **second reference corpus** (English, US Letter, 8 pt and 14 pt bodies, two-column, slides, a form, a comma-decimal report) is needed. Otherwise the gain cannot be measured.
- **Public API.** The stage classes HeadingDetector, TableDetector, ListDetector, ParagraphBuilder, FootnoteExtractor, QuoteDetector, TableOfContentsDetector, TitleExtractor, VectorFigureStage and FigureHintInserter are public, as are `StructureDraft`, `StructureStage`, `OrderedStage`, `FlowItem`, `LayoutLine/Page/Run`, `PdfLayout`, `Conventions` and `Profile`. The metrics must arrive as an optional `@internal` draft field, not as new required constructor parameters. A `Profile::general()` and new `Conventions` presets are additive (minor release).
- **Defaults.** Changing the `Conventions` defaults (language, business number) changes the fingerprint and bs-docs output. Keep them, add presets, and make detection opt-in.
- **Overfitting moves.** The financial pack is where most of the 2026-12 work lies (tuned page by page). Separating it must not change its reading; it is a move, provable by the existing corpus runs.
