# Open points

The one list of what is still open in the library (started 2026-12-21, decided by the owner). Open points used to sit in the "Open" sections of many session notes and in the long status paragraphs of `CLAUDE.md` (since 2026-12-24 in `docs/history.md`; the points of those paragraphs that were missing here were added on that day). Several got lost after a `/clear` or quietly grew smaller. This file is where they live now.

Rules:

- One bullet per point: what is open, in one sentence, with an example document and page where one is known. Then its source, and the date when the owner decided where it belongs.
- A point is removed when it is closed. The commit message that removes it names the commit or note that closed it.
- Every session adds the open points it leaves to this file before a `/clear`.
- Before a spec is written, this file is searched for points of the same part, the same classes, the same cause or the same pages (rule in `CLAUDE.md`). The spec takes each one in or puts it off.
- Plans, specs and handovers link to this file. They do not copy points from it.
- Sources are files in `docs/session-notes/` and `docs/superpowers/specs/`, named without their folder. "report" means `2026-12-19-quality-review-report.md` (German), with the section number.
- The content of each part of the plan (parts 9 to 20) is in report §7.1 and §10; part 21 was added by the owner on 2026-12-23 and has only its section here. This file lists only what must not be lost beside it: open questions to settle first, and faults that a source puts into that part.
- A page is the page of the PDF unless "printed" is said (older points may mean either).
- "(check whether still open)" marks a point that later work may have closed without saying so.

## Part 9: Nothing is lost

Content: report §7.1 row 9 (rotated text, text under graphics). Decisions, split into steps (`9A`, `9Ba` to `9Bc`, `9Cb`; all done, the part is complete since 2026-12-25) and the design of `9A`: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Step `9Ca` (forms) was measured and dropped on 2026-12-25: `docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`.

- Figures of `bin/corpus losses` since `9Cb` (2026-12-25): 70 of 81 reference pages right (61 after `9Bc`); sideways pages 6/6, watermarks 6/6, margin furniture 8/8, side labels 5/5, not rotated 5/6, panel text 4/5, sidebar 1/1, tables 5/9, labels of graphics 8/11, diagrams 22/24. The five form pages are observed and no target since forms were dropped: `losses` names them apart (form 1/5) and counts them for no figure. Still wrong: `newsletter-nhcf` p5 (6 words on a tint with icons, part 18), `26.1326.01` pp. 18 and 21 and bl-afp p137 (turned column heads, part 21), bs-budget p23 (data bars, below), bl-afp p113 and `arxiv-resnet` p8 (diagrams), `arxiv-resnet` p5 (labels), `de-skript-ulm` p36, bs-budget pp. 26 and 330 (a blur of the measure, below). (source: `2026-12-25-part-9cb-backgrounds.md`)
- Part 9: slanted text that is no watermark has a width in pdftohtml and is read as upright pieces (labels of 26.0939.01 pp. 17 and 18, on a map); the word boxes alone do not name the angle. The watermarks are closed by `9Bc`. (source: `2026-12-22-part-9a-reference-pages.md`, section "Watermark", and spec of `9Ba`)
- Part 9: text turned by 180 degrees looks upright in the word boxes; no sample in the corpora. (source: spec of `9Ba`)
- Part 9: two rotated lines of one word each that pdftohtml joins to one fragment are not recognised (no case in the corpora); a page with thousands of rotated lines of one word is slow (3600 made-up lines 8 s; real pages 0.2 s; grouping and judging the labels adds 2.9 s since `9Bc`). (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- Next release: compare the word boxes and the rotated words on the poppler of the host (20.11) with those of 26.10, since pages set sideways and rotated labels are read from them; run `fetch` on the store of the host first, else its pages are read without word boxes. Since `9Bc` also check there: the colours and the `opacity` of the `fontspec` (if 20.11 does not write it, the watermark of `invoice` stays in the text), the watermark pages of the private samples, and the place of the note of de-kindergeld-form p1. Since `9Cb` also check there: whether the fills of panels and cells and the borders of table rows (one filled path of thin rectangles) are written as on 26.10 (20.11 writes the paint into the style attribute, which the reader knows), and whether it writes matrices that are upright only up to rounding noise for filled shapes (`SvgDrawingReader::keepsRectanglesUpright()` compares with exact zeros; on 26.10 only 25 stroked paths have such a matrix, no filled one). (source: `2026-12-23-part-9ba-rotated-text-geometry.md`, `2026-12-23-part-9bb-sideways-pages-design.md`, `2026-12-25-part-9cb-backgrounds.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Next release: the section "Upgrading from 4.5.0" of the README names the two new reasons `margin-furniture` and `watermark`, the margin notes in documents that had none, and how a project leaves the stage out (`withoutStage()`).; since `9Cb` also the new public property `VectorRegion::$backgroundBoxes` (a project that builds or copies `VectorRegion` objects itself must carry it, else text on backgrounds stays out as before while the ruled grids already act on their own regions; a region serialized by an older version cannot be read), profile version 38 and cache format 45, and that text on photographs, panels and tinted cells is now read. (source: `2026-12-25-part-9cb-backgrounds.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a rotated text that starts beyond the edge of the page and runs into it is listed as `outside-the-page` (rightly) and could hide a loss; no case in the stores. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- Part 9: a line of two upright words above each other with equal edges counts as rotated and is read as upright text at the same time (made-up case); since `9Bc` it could also be read a second time as a margin note. The turn of a sideways page leaves out a line that upright fragments cover; the labels do not. None of the 596 labels of the four stores is such a case. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: two short rotated lines of about 8 to 13 letters that pdftohtml joins to one fragment lie above the bound of 0.08 and would be read as upright text (estimated, no case in the stores). (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- Part 9: an icon set smaller than the text of its name is listed as a loss instead of `squeezed-text`. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- bs-docs: its own corpus worker must pass the recorded word boxes to the layout reader when it takes the next release, else it does not test rotated text. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- Corpus tool: the library, general and private stores do not record the poppler version of their word boxes (fetched before `fetch` noted it; all 26.10). (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- Part 9: a sheet with upright body text and a sideways table or block is not turned (below the bound of 0.8); no case in the corpora. (source: `2026-12-23-part-9bb-sideways-pages-design.md`)
- Part 9: a page whose only text is one rotated side label, and a full-page figure whose rotated labels far outweigh its upright caption, are turned (no case; no word is lost). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: the bound of 0.8 for a sideways sheet rests on six pages of one document; the clockwise turn is proved on made-up pages only. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: upright text near the middle of a sideways sheet that cannot clear the turned text stays inside it: it stands in a turned row as a run of its own, two upright lines across the middle can swap their order on a wider page, a word in two fragments exactly across the middle height can be torn between the halves, and a small raised upright number there is still read as a footnote marker of the turned word before it; a fragment of it that ends exactly at the top of the turned text can still be glued to a turned word when taller upright text leads its row, and the space flag set on such text is read by `GridGeometry::findRightEndOfText()` as a real trailing space (no case). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: a row of upright fragments wider than the turned page runs over its right edge, and a half of the upright rest is placed against the original position of the other half (no case). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: a word of the upright rest written in several fragments is placed across by the middle of its first fragment, so a right-aligned or centred running header stands up to a quarter of its width further left than the same header in one fragment (no word is affected). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: `MIN_GAP_TO_THE_TURNED_TEXT_IN_HEIGHTS` (0.5) and `MIN_GAP_IN_A_ROW_IN_HEIGHTS` (1.0) are chosen, not measured. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: rotated words with boxes beyond the edge of the sheet stay out of the turned page but count into the share of `SidewaysSheet::findTurn()`. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: a turned line that crosses the edge of the turned page in its outer tenth is removed as `tab-cut-by-the-page-edge`, a rightful reason (it was a `rotated` loss before). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: footnote markers inside turned text are unverified (a raised number that pdftotext puts into the line with the same style is read as a plain number). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: the sentences about missing word boxes and about pages not turned are reported before the reading path is known, so they are false when the layout falls back to the plain path. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: the rule for a row of totals in a box of its own rests on one private sample (the public bl-afp p404 was read before by the rule for wide boxes). The rule stays as it is, and no further cases are looked for (decided by the owner on 2026-12-24). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: bl-afp p436 keeps its box below a table out, because a grey band closes it, not two rules; boxes lower than 20 px are not seen by the finder. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: a one-row table of its own on the column borders of the table above would be taken as its row of totals, and a row of totals of nothing but years is refused. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: two wide one-row boxes (12 columns or more) could be chained by `appendTotalRow` (older than `9Bb`). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- Part 9: the measure of losses counts bs-budget p26 (63 of 64) and p330 (31 of 32) one word short, although their lists are complete: `PageWordMatching` lets a page take a spare word of a page nearby ("1.4" outside the page on p23, "0.5" of a paragraph over a page break on p331). References and measure stay. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: pdftohtml delivers the side tabs of bs-budget three times (two upright copies, one rotated); `PageMarginLabels` takes the third copy, an upright one, out of the lines without an entry in the list of removed text (older than `9Bc`, no word is lost). (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: watermarks that stay in the text: one that no text lies over on the only page that carries it, one of a document set sideways throughout (its text has no width and does not count as text over it), one of a document on the plain text path or of a scan page. A second copy on the same page without text over it stays too. No sample. A pale heading over four times the body size with a caption set over it would be removed. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: rotated text that stands at the same place on many pages, but not in the outer tenth of the width, is read as a margin note on every page since `9Bc`: a watermark turned by a quarter, or an upright-running stamp between the margin and the text (made-up document; before, it was a `rotated` loss). The rule for watermarks never judges text without a width, and no verdict of `RotatedLabelJudge` looks at repetition. No sample in 247 documents. A possible guard, to be measured first: a label with the same text at the same place on 3 pages or more is not read. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a margin note at a list item stands before that item and splits the list, as a gloss does, because `RotatedLabelReader` runs before `ListDetector` (no case in the stores). (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a side tab that pdftotext joins into the line of a label is read with the label (no case in the stores). (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a watermark can carry the status of a document ("Paid" on `invoice`), which now stands only in the list of removed text; open is whether a renderer should show it. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: the letters of a slanted watermark stay lost in the word account when the text of the page holds the word of the watermark, when the page lost another word of one or two letters, or when the comparison joined some of the pieces; the step `reading` of the words files does not know the rule at all. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a section label at the same place of the margin on 3 pages or more would be removed as furniture, and a side tab that is a bare number can stand in for a missing number of a run of turned page numbers (no case in 247 documents). (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Part 9: a watermark that is a pixel image has no sample yet. (source: spec of `9Ba`, "Measured")
- Part 9: the measure of losses does not see a level watermark that enters the text (it counts as found); the reference would need words that must not stand in the document. (source: `2026-12-22-part-9a-reference-pages.md`, section "Watermark")
- `9Ba` to `9Bc`: the measure of losses counts text that is wrongly "removed rightly" as read, and does not see garbage that enters the text (icon names of `awesome-coverletter`); such cases need unit tests and a look at the page, or the scorer must also bound the rightful entries. (source: `2026-12-22-part-9a-reference-pages.md`)
- `9Cb`, for the owner to decide: a block is judged by its one box, so the two stages that ask `GraphicRegionFilter` can answer differently once lines have become a table. Labels left and values right of one wide filled block: as lines the region is no background under its text, as the table made of them it is (the box around the lines is 81 % covered), and the table stays without a hint; labels on separate tinted chips are the other way round (a heading stays, the table goes out and is listed). Reach: regions whose tables cover under 60 % of them; no page of the 247 documents. A possible amendment: `VectorFigureStage` reuses the verdict `HeadingDetector` took on the lines. (source: `2026-12-25-part-9cb-backgrounds.md`, "Rulings")
- `9Cb`, for the owner to decide: two made-up page shapes let the labels of a figure into the text without a hint, by the rule as approved. An organigram of solid boxes linked by connectors (ten filled rectangles, a label on each: a connector does not end a group of backgrounds); the organigrams of the corpora draw outlined boxes and are untouched. An image with labels and a few filled marks on it (legend swatches, markers): alone it is raster-only and its labels go out, with three filled squares of 6 pt it is a region of backgrounds and they stay. Before anything is built: measure how many of the 20 regions the rule reads hold a connector or small marks. (source: `2026-12-25-part-9cb-backgrounds.md`, "Rulings")
- `9Cb`: the bound of 90 % of the text on the backgrounds (`GraphicRegionFilter::MIN_SHARE_OF_TEXT_ON_BACKGROUNDS`) is chosen, not measured; the corpora hold only regions with 100 % and regions far below. The bound of 95 % for a background shape lies where few shapes are (measured). (source: spec of `9Cb`)
- `9Cb`: a chart of nothing but filled rectangles, or an image grouped with filled rectangles, inside a ruled grid no longer refuses the grid and would be read as a table (no case in the corpora; the bar charts of bl-afp pp. 18 and 76 stand in no grid). (source: spec of `9Cb`, `2026-12-25-part-9cb-backgrounds.md`)
- `9Cb`: `holdsRunningText()` and `holdsRowsOfValues()` of `GraphicRegionFilter` count lines only, so a region they refuse first can be taken later once its lines are headings (no case seen). `VectorFigureStage` takes a table by `shareInside()`, which is 0 for a table whose box has no area. (source: spec of `9Cb`, `2026-12-25-part-9cb-backgrounds.md`)
- `9Cb`: a shape under a slanted matrix is no background shape (strict on purpose; the only filled ones of the corpora are 4 paths of `altacv` p1), but an image placed with `<use>` under such a matrix still counts, with its larger upright box (219 placements on 6 pages of `slides-cs231n` and bl-afp; no reading depends on it). A hollow frame (a filled ring) counts as a background by the rule of the largest subpath (`rfc9110` 585 paths, `manual-midea` 9; no region of them is all backgrounds). A filled path of thin pieces shorter than 3 pt is neither a shape nor a rule (made-up case). (source: `2026-12-25-part-9cb-backgrounds.md`)
- `9Cb`, code: the measure of the covered area in `GraphicRegionFilter` is quadratic in the boxes under one item (1000 boxes 0.36 s, 4900 boxes 9 s per item; the largest region of the corpora has 252, the cap is 5000 paths), a sweep over sorted edges would cure it; the path data tokenizer exists three times (`PathSegments::of`, `PathOutline`, `SvgDrawingReader::boxOfPathData`; they agree on everything pdftocairo writes); the new boolean methods follow their neighbours and not A1 (`standsUnderText`, `drawsOnlyRules`). For a `Refactor:` when the classes are touched. (source: `2026-12-25-part-9cb-backgrounds.md`)
- Data bars (bs-budget p23, 25 words out): the page draws the rules of its table as one stroked path of separate straight segments, which counts as a shape as large as the table. Taking such paths for rules turns the page right but removes the region of a real chart (`26.5190.01` p26), whose 33 words of labels enter the text: measured with `9Cb` and not built. No target. (source: spec of `9Cb`, "Measured", point 6)
- `SvgDrawingReader` counts the stroke of text drawn with a stroke (bold made by outlining the letters) as drawn shapes, about 1030 paths in the four stores. It bears only on the form (the deadline box of `ch-sz-stipendium-form` p1: 2 filled rectangles and 12 outlines, so its region is no set of backgrounds and stays out), and forms are no target: put off by `9Cb` without a target. How to tell the outlines from a drawing, what failed, and that poppler 20.11 is unchecked: the note. (source: `2026-12-25-part-9ca-forms-dropped.md`, spec of `9Cb`)
- `slides-cs231n`: the text in the slides' diagrams is dropped by `VectorFigureStage` (112 words). This is also part 20's starting number. (source: `2026-12-20-part-8a-word-measure.md`)
- `VectorFigureStage` drops the text of charts and figures in bs-docs (about 2460 words, listed as "text of a graphic"). (source: `2026-12-20-part-8b-1-removed-text.md`)
- Rotated labels inside or beside a graphic, in a row of labels or without a letter stay out as a counted loss (`rotated`) by the design of `9Bc`: the attention figures of `arxiv-attention` pp. 13 to 15, the map labels and chart axes of bl-afp and of bs-budget. What becomes of the text of a graphic is a question of part 18. (source: `2026-12-20-part-8a-word-measure.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)

## Part 10: Characters

Content: report §7.1 row 10.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- bverfg p1, p2: bold text drawn twice comes in pieces cut at different places, so it is glued ("LLeitsätze", about 160 words). (source: `2026-12-20-part-8b-1-removed-text.md`, `2026-12-20-part-8a-word-measure.md`)
- bverfg pp. 14, 47, 62, 104: the bold heading "I." is read since `9Ba`, but doubled and as a paragraph ("I.I."); the page and pdftotext have a single "I.", pdftohtml writes the bold text twice. "IV." and "V." come out the same way ("IVIV..", "VV.."), also before `9Ba`. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- de-skript-ulm: the stroke of the sign for not equal is read since `9Ba` as "6" ("x 6= 0"), as the font names it. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- de-skript-ulm: umlauts arrive as separate pieces ("f¨" + "ur"; 323 words), and formula subscripts too. (source: `2026-12-20-part-8b-1-removed-text.md`)
- Letter-spaced words stay apart: bt-drs-19-25160 (204), c-eesc-gdpr-deu and -eng (55, 46), bgbl-2020-jstg (31); oj-gdpr-deu headings. (source: `2026-12-20-part-8a-word-measure.md`)
- zh: the second text layer is drawn twice (82 words at reading); on p2 the layer 13 px higher stays doubled, so whole paragraphs stand twice, line by line (seen 2026-12-24). (source: `2026-12-20-part-8a-word-measure.md` "Starting point of each part")
- bl-afp: words that poppler delivers in two pieces keep the gap in margin notes ("Wahl system", "erar beiten"). (source: "Review of the margin glosses" in `docs/history.md`)
- bvb p24 "Gebäude1, 2" and "CO2": a marker list and an exponent in one piece of text cannot be told apart (together with part 15). Dropped in step 5c-10, open only with new evidence. (source: report §7.4, `2026-12-18-open-faults.md`)

## Part 11: Measures per page, section and document

Content: report §7.1 row 11.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- The text frames are right on only 27 of 40 reference pages. (source: report §7.4)
- The absolute thresholds were counted but never tested with very large or very small type. (source: report §9)
- `ParagraphBuilder` measures the line pitch with the lines of taken footnotes; the eight other places that call `LinePitches::of()` measure without them (seen 2026-12-24). (source: step 5c-9 in `docs/history.md`)

## Part 12: Line-true fallback and tables without rules

Content: report §7.1 row 12.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- Find out why the full-page vote table with rules of Zofingen is not read (it becomes one paragraph). (source: report §7.1, §9)
- Tables with rules between their rows only are read line by line and not by their drawn rows (21.1729.02 p12, two tables: of the upper one the first four questions are a table with every wrapped question cut into two rows, the last three one paragraph; the lower one stays paragraphs and lists). `TableDetector` ends the candidate at a line whose column gap is below 1.2 line heights, and with a smaller gap `TableBuilder::hasAColumnOfRunningText` refuses the whole table, because the wrapped lines of a cell look like running text. The page draws every row rule in two pieces that meet at the column border, so rows and columns stand in the drawing. The owner decided on 2026-12-25 that such tables belong to the work on reading tables. (source: `2026-12-25-part-9ca-forms-dropped.md`)
- 26.1326.01 p28: the table of goals and indicators stays paragraphs, only a piece of its header is a table (seen 2026-12-24). (source: part 5b-4 in `docs/history.md`)
- bvb p20 (PDF page): the small table of note 2 stays paragraphs, while notes 1 and 3 to 8 beside it are tables. (source: check of the old points on 2026-12-24)
- 23.5237.03 p13, lower box: two versions of a law side by side stay woven, because a list marker is set out over the rule between them (seen 2026-12-24). (source: "Columns beside a rule" in `docs/history.md`)
- A cell cut by a page break is joined only where no header row is repeated, and over three pages only where the third is drawn anyway (26.1326.01, a second table; check whether still open). (source: "Cells cut by a page break" and step 7-4b in `docs/history.md`)
- The contents boxes of the chapter pages of bs-budget (p96 and 10 more) are one paragraph per entry, not one table. The target is "part 12 or a step of its own". (source: report §7.4, `2026-12-18-open-faults.md` "Must")
- The plain path and the scan pages break paragraphs at hyphenated line ends and turn contents lines into loose paragraphs (22.0834.02). (source: `2026-12-21-part-8b-2-scan-pages.md` "Open", `2026-12-21-part-8b-2-open-points.md`)
- Documents on the plain path are full of one-word paragraphs: `ocr-pricelist-1919` 533, `zh-herrliberg-gv` 166, private `rahmenvereinbarung` 1935 and `einschreibebogen` 234. (source: `2026-12-20-part-8a-word-measure.md`)

## Part 13: Columns with indents

Content: report §7.1 row 13.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- Before the design, prove the suspected cause on the Bundesgesetzblatt: the right column must share a common line start. (source: report §7.1, §9)
- bgbl-2020-corona p1 weaves its two columns into one paragraph, line by line. The word measure does not see this (0.2 % lost). (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- ff-de and ff-it lose words in `ParagraphBuilder` (443 among the government reports; ff-de 205, ff-it 113). The cause is not yet proved. (source: `2026-12-20-part-8a-word-measure.md`)
- bvb: pdftotext glues the words of two columns ("MitarbeitendenperMitarbeiter"), 70 words lost in no step. (source: `2026-12-20-part-8a-word-measure.md`)

## Part 14: Page furniture

Content: report §7.1 row 14.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- rpi4-brief: the footers "Overview 1" to "Safety warnings 4" stay, the titles change weight (two regular, two bold), so neither text nor place-and-style repeats on two other pages. (source: fix of the running header by place, 2026-12-21)
- zh pp. 3, 5, 9: the tables have no header row, because `PageNumberRemover` takes their column titles for a running header (seen 2026-12-24). (source: step 5c-7a in `docs/history.md`)
- A chapter title page with its number in one line stays whole. (check whether still open) (source: part 4 in `docs/history.md`)
- Sections of fewer than three numbered pages have no page numbering scheme. (check whether still open) (source: part 4 in `docs/history.md`)
- Of two overlaid page numbers the covered one is chosen by drawing order. (check whether still open) (source: part 4 in `docs/history.md`)
- A page number at the left edge under a footnote without a sentence end is taken as the last line of the footnote. (check whether still open) (source: part 5a in `docs/history.md`)
- Lines repeated at the page top are still counted: 741 in the general corpus (jorf-20230930-p000 224, rfc9110 171, bt-drs-19-25160 159, bgbl-2020-jstg 105). (source: `2026-12-20-part-8a-word-measure.md`)
- newsletter-nhcf p5: the footer "FALL/WINTER 2024 PURPOSE 9" on the dark panel is a paragraph since `9Cb` reads the panel; the footers of every other page are removed. (source: `2026-12-25-part-9cb-backgrounds.md`)

## Part 15: Text flow

Content: report §7.1 row 15.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- bl-afp p3: the contents tiles ("S 129" in 16 px above "BKB" in 14 px, one tile per department, seven side by side) are one paragraph per line; the tile is not read as one entry ("S 129 BKB"). Before 6616742 each code was joined with the page reference of the next tile ("BKB S 147"), which was wrong; the column rule cannot pair them, since the reference stands above its code in the same column. (source: Fable review of 6616742, 2026-12-21)
- Footnote markers of the forms "1)" (24.1692.01) and "(¹)" (EU Official Journal) are not read. (source: report §7.4, §4.10)
- Words are lost in `ParagraphBuilder` at hyphenated line ends: library 117, bs-docs 82, bgbl-2020-jstg 186, ff-de 205. Headings that end in a hyphen: 41 general, 43 bs-docs. (source: `2026-12-20-part-8a-word-measure.md`)
- 25.1737.01 p3: clause paragraphs are read as headings, so their raised clause numbers are stripped as markers and listed as lost. (source: `2026-12-20-part-8b-1-removed-text.md`)
- Numbered notes below a table stay paragraphs when the reader finds no raised marker with their number on the page: bs-budget p358 "1 Mit dem Sommercasino ..." (seen 2026-12-24); p340, p354 and p363 were named with it (check whether still open). (source: step 5c-8 in `docs/history.md`)
- bl-afp p52: a paragraph is split where the line pitch inside it is larger ("... Angeboten für das" / "Wohnen und Arbeiten ..."). (source: "Margin glosses" in `docs/history.md`)
- bs-budget PDF p18, p22, p23 (the placed tables "Abweichungen ..."): the bold title and the smaller unit line "In Mio. Franken belastend entlastend" below it are mostly one paragraph (on p18 they were apart only while the printer's slug of 9 px set the body size of the page, removed 2026-12-21). (source: fix of the printer's slug, 2026-12-21)

## Part 16: Headings and table of contents

Content: report §7.1 row 16.

- Reference pages (the former 8c, moved here 2026-12-21 by the owner): before the design, pick and check by hand the reference pages of the kinds of documents this part changes, chosen by the numbers of the word measure. (source: `2026-12-20-general-corpus-and-word-measure-design.md`) decided 2026-12-21
- 26.5190.01: the caption "Abb. 2" is glued to the paragraph below it where a margin note stands beside that paragraph. (source: report §7.4, `2026-12-18-open-faults.md`)
- 26.0321.01 p7 (and 26.0331.01 p7): the heading "Beilagen" is a paragraph, because no other line of the document has its style (`MIN_STYLE_OCCURRENCES`; seen 2026-12-24 on 26.0321.01). (source: step 7-4b in `docs/history.md`)
- Two heading lines of the same style next to each other in the flow are one heading even when the second stands far above the first (over a column break): `HeadingDetector::continuesHeading()` only bounds the distance downwards. Older than `9Bc`, no case known. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Text that returned with `9Cb` and is cut wrongly into headings: on newsletter-nhcf p5 each question of the interview is an H1 for its first lines and a paragraph for its last, one line is a block quote, and the drop cap is an H1 of its own; on ch-efk-whistleblowing p1 the cover title is a paragraph and the document has no title. (source: `2026-12-25-part-9cb-backgrounds.md`)

## Part 17: Scans with OCR

Content: report §7.1 row 17.

- The text of scan pages is as plain as the plain path: OCR errors stay ("Ändemng", "tuenn"), and a footnote at the foot of a scan page swallows the start of the next page (22.0834.02 p21/p22). (source: `2026-12-21-part-8b-2-scan-pages.md` "Open", `2026-12-21-part-8b-2-open-points.md`)

## Part 18: Sidebars and columns in parts of a page

Content: report §7.1 row 18.

- Before the design, prove the suspected cause: the column analysis expects columns that run over most of the page. (source: report §7.1, §9)
- Left margin notes on a page where every note has only one line stay woven into the text (bs-budget). (source: report §7.4, `2026-12-18-open-faults.md`)
- `BodyEdges` takes any left edge that two long runs share, so the caption of a chart in two long lines moves the edges of the body text. A rule found by count alone is not safe: "only left edges with at least half the long runs of the most common one" was tried (2026-12-21) and found six more notes of bs-budget ("Legislaturziel ..." on the right, "GLOBALKREDIT BESCHLUSSANTRAG"), but lost the note "ZWECKGEBUNDENES BETRIEBSERGEBNIS" of p19 (two flush lines above many bullet lines), took table labels of the overlaid p23 and "ja nein" boxes of de-kindergeld-form and irs-f1040 for notes. (source: Fable review of `bugfix/browser-and-byte-faults`, 2026-12-21)
- Chart axes and labels become paragraphs: bl-afp charts before p100 ("100 90 95 83 ..."), and the lower chart of p34 as a table. (source: report §7.4, `2026-12-18-open-faults.md`)
- bs-budget p22: a waterfall chart stays one table with empty columns. (source: `2026-12-18-open-faults.md`, report §7.4 "charts as tables")
- A margin note in the middle of a paragraph stands before the whole paragraph, so it may be read away from its place; "VORWORT" beside a table of contents stands before the table. (check whether still open) (source: "Margin glosses" and "Second review of the margin glosses" in `docs/history.md`)
- zp-lebenslauf p3: the 32 turned names under the bars of its four charts (46 words) stay out as a row of labels, while the scales and legends of the charts stand in the text. The same on bs-fkom-budget-2027 p15: 16 turned values of the chart, without a letter. (source: `2026-12-20-part-8a-word-measure.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Five rotated labels at charts are read as margin notes because the region of their chart counts as the decoration of a table: the source lines of bl-afp pp. 28, 32, 36 and the upper one of p38, the axis title "error (%)" of arxiv-resnet p5. The table is a wrong one, made of the values of the axis and the text beside it; on bl-afp the note stands inside a sentence that was torn before. A measured repair: rule 4 of `RotatedLabelJudge` also counts regions refused as decoration of a table when the label stands beside them; exactly these five go out. Decided by the owner on 2026-12-24: noted for this part. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- Rotated labels of a chart that is not found, or only in part, are read as margin notes: the axis titles of arxiv-resnet p1 and "std" twice on p8, six source lines of bl-afp pp. 22, 24, 26 and 38. Some stand in the wrong column. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- newsletter-nhcf p6: all six photo credits are read, but four stand in a wrong article ("Zoey Knox / NHPR" in the festival article instead of the science article), because a photo has no place in the flow; since `9Cb` the two credits of p3 ("Photo by David J. Murray", "Courtesy photo"), which belong to photos of the right half of the spread, stand under "UP FRONT" of the left half. Decided by the owner on 2026-12-25: this part. (source: `2026-12-25-part-9cb-backgrounds.md`, `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- newsletter-nhcf pp. 3, 5 and 8: the text of the sidebars on a tint is read since `9Cb`, but woven into the text beside it, and the first note of the sidebar "KUDOS" of p3 is cut into a paragraph, a false H1 ("of Commerce has named Diane Fitzpatrick …") and a rest glued to the next note. Sidebars as margin notes were put off to this part by the owner on 2026-12-25 (way 1 of the brainstorming of `9Cb`); a sidebar stands in one document of the corpora, on three pages. (source: spec of `9Cb`, `2026-12-25-part-9cb-backgrounds.md`)
- newsletter-nhcf p5: 6 words of the sidebar of numbers stay out, because icons are drawn on its tint and cannot be told from the boxes drawn over an annotated photograph. On pp. 4 and 7 text is merged across the photo on one baseline ("FOCUS ON" with the first line of the caption, the byline "By Jim Graham" with the first paragraph). (source: spec of `9Cb`, `2026-12-25-part-9cb-backgrounds.md`)
- An idea of the owner (2026-12-25), put off to this part with `9Cb`: text in a box that is no table could be read as a section of its own (kept together, perhaps marked as a box). The blocks are flat today; a mark in `meta` or a custom block is additive, a nesting block would be a change of the schema for 5.0.0. (source: `2026-12-25-part-9ca-forms-dropped.md`, spec of `9Cb`)
- 26.1326.01 pp. 11, 18, 21 and 22: the column "Beurteilung" is a traffic light of three filled squares, one of them lit. Since `9Cb` the goals and measures are read, but nothing says that an assessment exists (four hints stood there before; three more tables of the document read this way already). bl-afp p173: the bars of the project plan are lost without a hint, 20 empty quarter cells per project. 24.1391.01 p9: "Abbildung 1", a placed image with its words inside the picture, has no hint (the hint of the table covered the page before). (source: `2026-12-25-part-9cb-backgrounds.md`)
- 25.0711.01 pp. 17 and 19: the section labels at the left edge are set in the middle of their band, so their upper end lies below the first block of the band: "Überblick" stands one block late, "National" and "Kantonal" further off (pp. 18 and 20 are right). Only the drawn rules of the band tell where it begins. The side hint of w9 p1 stands after lines 1 and 2 for the same reason. (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text.md`)
- 26.0939.01 p17, p18: map labels are cut into pieces at reading (101 words). The source gives "parts 9, 10, 18" for three faults together, so the part is not certain. (source: `2026-12-20-part-8b-1-removed-text.md`, `docs/history.md`, "Part 8b plan 1")

## Part 19: Emphasis and program code

Content: report §7.1 row 19.

- Decide whether program code needs a new block kind. That would change the data format and wait for 5.0.0. (source: report §7.1, §7.3)

## Part 20: Page kinds, slides, languages

Content: report §7.1 row 20, without forms: they are neither recognised nor converted, only observed in the corpus; what another change does to them is shown and makes no goal and no step (decided by the owner on 2026-12-25, `docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`).

- Decide whether the measured kind of a page (text, table page, slide) may decide which stages run. The decision was put off to this part; nothing before it may depend on it. (source: report §7.2) decided 2026-12-20

## Part 21: Header rows of tables

Content: decided by the owner on 2026-12-23, no part of the quality review. The header rows of a table are recognised by a tinted area behind them and by a bold first row; the size of the type is no good evidence in general. Its turn is right after part 9 (it needs the fills of the page drawing that `9C` learns to read). Overview: `docs/quality-improvement-roadmap.md`.

- Before the design: reference tables with their header rows marked by hand, chosen from the four corpora, and a measure of how many header rows of today are found by which sign (bold, smaller type, years), so that a sign can be weakened or dropped without losing headers. `bin/corpus tables` does not compare header flags today. (decided 2026-12-23)
- The wage tables of `gav-personalverleih` pp. 30 to 35 (private sample, set sideways, read since `9Bb`): the two header rows are not marked, all columns of the six tables are of kind `text` without cell values, and the label over the value columns stands over the first of them only. The header is regular, set larger than the body (18 and 15 against 14), has no years, and its second line holds amounts; the header cells stand on a tint. (source: `2026-12-23-part-9bb-sideways-pages-design.md`, `2026-12-23-part-9bb-sideways-pages.md`)
- A header that is neither bold, smaller nor with years is not marked (zh p1). (source: step 5c-5 in `docs/history.md`)
- A tint is not only a sign of a header: on the wage tables the column of labels and the label of the row of totals are tinted too, and finance tables tint rows of totals and groups. To measure: what sets the tint of a header apart (the first rows of the table, another tint than the body, across the columns of values). (source: `2026-12-23-part-9bb-sideways-pages-design.md`)
- The fills of the page drawing: since `9Cb` a region of nothing but background shapes (filled rectangles, placed images) carries their boxes (`VectorRegion::$backgroundBoxes`), which is the notion this part can build on. White and very light tints are still read as no drawing at all (`isBackgroundTint`); this part needs them and must read them itself. (source: `2026-12-23-part-9bb-sideways-pages-design.md`, spec of `9Cb`)
- The two readers of headers go by the same three signs and must change together: `TableHeader` (tables without a drawn grid) and `AmountGridHeaderLines` (ruled grids of amounts, "smaller than the body" among its signs). (source: `2026-12-23-part-9bb-sideways-pages-design.md`)
- Markdown writes further header rows as body rows, because GFM has only one header row (still so on 2026-12-24, by design of `MarkdownTableWriter`). (source: step 5c-5 in `docs/history.md`)
- bs-fkom p45: the first line of a header of two lines ("Veränderung") stays outside the table as a paragraph (seen 2026-12-24). (source: step 5c-5 in `docs/history.md`)
- bs-budget p80: the goal tables start below their header rows (label over an empty column) and split a wrapped label. (check whether still open) (source: step 7-2 in `docs/history.md`)
- Turned column heads of a table beside upright rows and turned row heads (44 pages: 41 of bl-afp, among them p137, de-kindergeld-form p1, 26.1326.01 pp. 18 and 21) belong to this part (decided by the owner on 2026-12-24); the tables of bl-afp they belong to are mostly not read with their upright header row either. Until then `9Bc` leaves them out as a counted loss (`rotated`); a single turned head, or two that touch, is read as a margin note (de-kindergeld-form p1). (source: `2026-12-24-part-9bc-rotated-text-beside-upright-text-design.md`, "Measured")
- 24.1391.01 pp. 8 and 9 (ruled tables with tinted rows, read since `9Cb`): the head row on the dark band is not marked as a header (its first cell is taken as a row header), and the head of p9 reads "Kostengenauigkeit4" with its footnote mark. (source: `2026-12-25-part-9cb-backgrounds.md`)

## Not assigned

Amount tables and earlier faults:

- Messages to the problem reporter are built from class and message of an unexpected fault (`PdfConverter`, `ReportSentences`), and the message of a TypeError can hold a file path, which the README rules out; the word boxes name only the class since `9Ba`. (source: `2026-12-23-part-9ba-rotated-text-geometry.md`)
- About 75 explaining lists of bl-afp stay paragraphs (p165, p315; bs-budget p319). Counting their numbers would turn footnotes with markers in the margin into tables (bs-budget p340, p358). The report names "steps of their own on amount tables" as the target. (source: report §7.4, `2026-12-18-open-faults.md`)
- In each of these reference tables one row differs (fusion or wrap): bl p141 transfer, bs p80 exhibitions, bl p431, bl p168, zh p3, zh p9. The target is as above. (source: report §7.4, `2026-12-18-open-faults.md`)
- In 46 tables of bl-afp "F 2030 B" stays one header label, because no margin column takes the letter. The target is as above. (source: report §7.4, `2026-12-18-open-faults.md`)
- bl-afp p183: three rests of the tax table ("Säule", "Vorjahre", "Personen") are torn off their rows, because of the indent of the 8-digit account number. (source: `2026-12-18-open-faults.md`)
- bl-afp p183: the table of indicators and most rows of the income statement are paragraphs, not only the three rests above (seen 2026-12-24). (source: step 7-3 in `docs/history.md`)
- bl-afp: about 30 rows of indicator tables are paragraphs ("A1 Verhältnis Prüfungstätigkeit zu Präsenzzeit % 66.66 60 ..."), not only on p183. (source: "Open after 5c-4" in `docs/history.md`)
- Explaining lists and grouped lists of amounts that run over a page break are one table per page. (check whether still open) (source: steps 5c-7a and 5c-7b in `docs/history.md`)
- 26.0543.01: a label wrapped above the line that holds its values is two table rows. (check whether still open) (source: release 4.1.0 in `docs/history.md`)
- bs-budget printed p340: the project number, not the name beside it, is the row header of the investment tables (`rowHeaderColumn` 0; seen 2026-12-24); the same was seen with BKP numbers. (source: release 4.0.0 in `docs/history.md`)
- A word cut at the edge of a cell of a ruled grid keeps a space, since no evidence independent of the language tells it from a whole word. (source: release 4.2.0 in `docs/history.md`)
- zh p1: the overview is read as paragraphs (9 of 24 rows). Its marker line is as large as the note, and a law has the same shape. (source: `2026-12-18-open-faults.md`)
- The rules for left margin notes are tuned on two corpora only; a glossary with wrapped labels would be read as notes. (source: `2026-12-18-open-faults.md`)
- A margin must be narrower than the body text, measured to the outermost text of the page on its side; a stray text far out (a label at the page edge) would make a real margin a column. No case in the four corpora. (source: `bugfix/browser-and-byte-faults`, 2026-12-21)
- bs-budget p242: the unit column lands in the label, because poppler fuses the "%" into the label's piece of text. Step 7-4d had dropped this point. (source: `2026-12-18-open-faults.md`)
- bl-afp p258: the Gantt chart of five projects is read in part since `9Cb` (rows 1 and 2 are a 3x25 table, the head and rows 3 to 5 paragraphs, the hint stays); before, all five were paragraphs. The 38 project grids of the document are read in at least four forms. Step 7-4d had dropped this point. (source: `2026-12-18-open-faults.md`, `2026-12-25-part-9cb-backgrounds.md`)
- 26.1326.01, the seven tables "Überblick über die Ziele und Massnahmen" (pp. 11, 15, 18, 21, 22, 23, 24): ruled grids of four columns (Scope, Z/M, Titel, Beurteilung) that are not read as tables. Their rows are paragraphs (on pp. 15 and 24 already before `9Cb`, on pp. 11, 18, 21 and 22 since their text returned with it), on p11 the cell "k.A." stands inside the sentence of the cell beside it, and a later detector makes a table of three rows of p18 and p21 (which one: not traced). Cause, measured on 2026-12-26: `RuledGridRefiner::findGridBesideRules()` finds each grid with its right four columns, no graphic and no text across a rule, and refuses it only by `isDataGrid()`: the columns "Scope" and "Z/M" are 48 and 51 pixels wide, closer than `TextCellMeasures::MIN_DISTANCE_BETWEEN_COLUMNS_IN_PIXELS` (150). The guard is older than `9Cb` (commit `855df44`); before `9Cb.alpha` the borders of the rows were a shape, so the grid was a graphic and its text a reported loss. Proof: without that one condition all seven are tables of four columns with every row (document: 22 tables become 27). Taking the condition out is no fix: 8 of 247 documents change (bs-docs 2, library 2, general 4, private 0), among them 22 pages of bl-afp with tables of 25 and 26 columns (the quarter cells of the project plans) and jorf p117, where a 3x4 table is lost; bgbl-2020-jstg pp. 84 to 86 and 94 and 25.2044.01 p36 gain tables of two and three columns (not read beside their pages yet). What tells a grid of narrow code columns beside a wide column of text from a grid of data is to be designed. (source: `2026-12-25-part-9cb-backgrounds.md`; measure of 2026-12-26)
- 24.1391.01 pp. 8 and 9: the sub-rows of a phase are folded into one row although rules separate them in columns 2 to 4, and the entries of column 3 (on p9 also of column 2, row 5) are joined with spaces while the other columns keep their line breaks. In the synopses (gr-23.5237.03-synopse p24) one printed cell comes as two rows, as paragraph rows do elsewhere in the document. (source: `2026-12-25-part-9cb-backgrounds.md`)
- bl-afp p410, p201, p251: a second code or a year range at the end of a label cannot be told from "2025-2028" by geometry. (source: `2026-12-18-open-faults.md`)

Code and repository:

- Long methods (`TableBuilder::buildWithPlacedRows` with seven parameters and about 110 lines; long methods of `TableDetector`, `HeadingDetector`, `FootnoteExtractor`) and the 8 entries of the PHPStan baseline. They are to be fixed by whichever part touches the class. (source: report §7.4, `2026-12-18-open-faults.md`)
- `AmountGridRows::find` strips the grid from its result by a map, not with a value object. (source: `2026-12-18-open-faults.md`)
- The fourteen free pairs of `StandardProfileOrderTest` were proved on the library corpus and bs-docs only, not on the general corpus and the private samples. (source: "Stage dependencies" in `docs/history.md`)
- `TableBuilder::rightEdgesOfWords` and other guards of step 5c-10 have no test that fails without them. (check whether still open) (source: step 5c-10 in `docs/history.md`)
- zp-lebenslauf p1: drawing the page takes longer than the page limit of 5 s, so the document is never cached. (check whether still open) (source: part 5b-1b in `docs/history.md`)
- The anchor of a printed page that starts inside a list stands before the whole list. (check whether still open) (source: part 6b in `docs/history.md`)
- Early commits carry their trailers in the subject line. (source: `2026-12-18-open-faults.md`)
- `src/Corpus/NarrowFragments.php` holds a copy of the white space pattern of `TextFragment::WHITE_SPACE_CHARACTER`. (source: `2026-12-23-part-9bb-sideways-pages.md`)
- bs-docs needs a README and release notes for the new library version. (source: `2026-12-18-open-faults.md`)
- Decide on new kinds of documents. The report proposes them in §8; they are not decided. (source: report §7.2)

Collected for the major 5.0.0 (breaking changes):

- `Conventions::$referencePattern` accepts what `ReferenceRule` refuses (`\Q`, `\K`, `(*`); to be made strict with 5.0.0. (check whether still open) (source: release 4.1.0 in `docs/history.md`)
- Short method names of public classes (`FootnoteMarker::strip`, `replace`, `encode`) and the thresholds of the stages as constructor parameters, both kept back for semantic versioning. (source: planned development 1 in `docs/history.md`)

Corpus tool (care of the corpus tool):

- The frame and column measures of the corpus worker read without word boxes and turns (`readFragments()`), so they describe the sheet, not the turned page; `.frames.json` and `.columns.json` of a turned page mix two pages (no reference holds a sideways page). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- The corpus worker answers missing drawn rules with a string where `PdfConverter` answers a `RulesShortfall`; an answer that is no array to the second call leaves refined regions without rules (as before `9Bb`). (source: `2026-12-23-part-9bb-sideways-pages.md`)
- `bin/corpus diff` does not count a change of list levels only, of header flags or of the column of a label. (source: part 4 and step 5c-5 in `docs/history.md`)

Reading report and list of removed text:

- Once the word check runs, it has no time limit of its own. `NoTimeLeft` only says that the budget was used up before it started. (source: `2026-12-21-part-8b-3-reading-report.md` "Open")
- The time and memory estimates of the check are measured on Latin texts and one Arabic text. A text with far more distinct words per byte could need more than the guard allows. (source: `2026-12-21-part-8b-3-reading-report.md` "Memory of the check", "Final Fable review")
- In the steps of the word measure a word hyphenated at a line end and joined by `ParagraphBuilder` inside a block over two or more page breaks counts as lost at that step (bs-docs `ParagraphBuilder` 112 lost, 16 documents, e.g. 23.5392.02). (source: `2026-12-21-corpus-tool-care.md` Result, task 6)
- Words of a block that runs over page breaks are still lost in four cases: a piece of a hyphenated word at a break inside such a block, a block longer than three pages, the last block of a document, and the table numbers of bvb p13 that page 11 used. (source: `2026-12-21-part-8b-3-reading-report.md` "Open")
- `InlineSpanBuilder::withoutMarkers` strips markers of headings and contents without an entry in the list of removed text (in a profile without `FootnoteExtractor`, and on its error path). (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- `RemovedFlowItem::of` lists a block by `readableText()`: a contents block only by its title, a list item without its marker. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- The bound "on purpose is a count per word" (at most 40 of 40 423) was measured before the list existed and was not measured again. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- `document-number-under-the-title` counts as removed rightly. A project that shows the number to its readers may see that otherwise. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- No test pins the byte offsets of `TitleExtractor` with multibyte text before the number (the code is right). (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- Blocks from scan pages get no page reference links and no `printedPage`, so they get no page anchors. (source: `2026-12-21-part-8b-2-scan-pages.md` "Open")
- 26.0555.01 p22, a scanned map whose OCR layer is noise, keeps its figure hint and loses its 160 characters of noise. (source: `2026-12-21-part-8b-2-scan-pages.md` "Open")

Word measure:

- Hand-checked reference pages for each kind of document (8c) are not made. `9A` made them for part 9, the parts 10 to 16 make their own (first point of each). (source: `2026-12-20-general-corpus-and-word-measure-design.md`)
- The page of a loss with a reason can be a neighbour of the page of its entry (30 pairs of page and reason in the four snapshots), so a change on one page can move the count of the next in `bin/corpus losses`. (source: `2026-12-22-part-9a-reference-pages.md`)
- `bin/corpus losses` counts a row 0/0 on a page the document does not have as right; the words file does not name the number of pages. (source: `2026-12-22-part-9a-reference-pages.md`)
- Six measure reports each have their own copy of `alignedLines`, and the `*ReferenceSet` classes and the `measure...` methods of `CorpusCommand` share a copied skeleton (rule A7). (source: `2026-12-22-part-9a-reference-pages.md`)
- No measure checks reading order, so interleaved columns count as found. "Part 9 or 8c" was suggested and is not decided. (source: `2026-12-20-part-8a-word-measure.md` "Known blur", `2026-12-20-loss-report-design.md` "Not part of 8b")
- Where pdftotext cuts a word differently (line ends, formulas, spaced headings), the word shows as lost with a surplus beside it. (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- A surplus of a word can hide a loss of the same word elsewhere in the document. (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- Chance matching remains: 2.3 % to 3.7 % of the unmatched words of unrelated documents still count as joined or split. (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- A spaced word of three letters or fewer ("D e r" in signatures) is not matched and counts as lost (bgbl-2020-corona p5, bgbl-2020-jstg p43). (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- Rotated chart labels written digit by digit are listed, but numbers of three digits cannot be rebuilt from single digits (bs-budget p16, p29 to p33, about 230 words). (source: `2026-12-20-part-8b-1-removed-text.md`)
- Some words are lost to the measure itself (blur, not a fault of the reading):
  - pieces of hyphenated words that break over a page;
  - broken numbers joined in amount grids (bl-afp p405 to p410);
  - markers glued to a year in headings (ff-de, ff-it, 71 each);
  - spaced drop caps.

  (source: `2026-12-20-part-8b-1-removed-text.md`)
- On the plain path the step `end` is the whole reflow. (check whether still open) (source: `2026-12-20-part-8a-word-measure.md` "Open for 8b")
