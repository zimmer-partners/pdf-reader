# Open points

The one list of what is still open in the library (started 2026-12-21, decided by the owner). Open points used to sit in the "Open" sections of many session notes and in the long status paragraphs of `CLAUDE.md`. Several got lost after a `/clear` or quietly grew smaller. This file is where they live now.

Rules:

- One bullet per point: what is open, in one sentence, with an example document and page where one is known. Then its source, and the date when the owner decided where it belongs.
- A point is removed when it is closed. The commit message that removes it names the commit or note that closed it.
- Every session adds the open points it leaves to this file before a `/clear`.
- Plans, specs and handovers link to this file. They do not copy points from it.
- Sources are files in `docs/session-notes/` and `docs/superpowers/specs/`, named without their folder. "report" means `2026-12-19-quality-review-report.md` (German), with the section number.
- The content of each part of the plan (parts 9 to 20) is in report §7.1 and §10. This file lists only what must not be lost beside it: open questions to settle first, and faults that a source puts into that part.
- "(check whether still open)" marks a point that later work may have closed without saying so.

## Release 4.5.0

- Run the corpus comparison once on the host with poppler 20.11 before the tag. (source: `2026-12-20-loss-report-design.md` §4, `2026-12-20-part-8b-handover.md` "State after plan 3", report §7.2) decided 2026-12-20
- On the host, measure the extra time that pdftotext (from plan 2) and the word check add to each conversion. (source: `2026-12-20-part-8b-handover.md` "Decided by the owner" item 3, `2026-12-21-part-8b-3-reading-report.md` "Open") decided 2026-12-21
- The README ("Scan pages") gives the cost of pdftotext and the word check measured on the developer machine (poppler 26.10: median 4 ms per page, 2 % of a conversion, at most 1.1 s; the check below the scatter). Add the host figures there after the host measure. (source: `2026-12-20-loss-report-design.md` §4 item 3)

## Group D (care of the corpus tool)

- On the plain path the corpus snapshot still shows the layout's text and tables, while the words file measures the plain path. (source: `2026-12-20-loss-report-design.md` "Not part of 8b", `2026-12-20-part-8a-word-measure.md` "Open for 8b") decided 2026-12-20
- bs-docs' own corpus worker writes no words files. (source: `2026-12-20-loss-report-design.md` "Not part of 8b") decided 2026-12-20
- `un-ar` (Arabic, out of scope) makes up most of the lost words of the kind `law` (15869 of 16909) and hides the other law documents. (source: `2026-12-20-loss-report-design.md` "Not part of 8b") decided 2026-12-20
- The word measure doubles the worker's peak memory on the largest document (about 594 MB of a 1 GB limit). (source: `2026-12-20-loss-report-design.md` "Not part of 8b", `2026-12-20-part-8a-word-measure.md`) decided 2026-12-20
- The steps of the word measure (`bin/corpus words`, "the step that loses most") still compare whole states, not page by page, so a word that moves between pages within a step is not seen there. The step numbers are approximate. (source: `2026-12-20-part-8b-handover.md` "Decided by the owner" item 2, `2026-12-21-part-8b-3-reading-report.md`) decided 2026-12-21
- Minor point 1 of the last 8a review: spaced words of equal length are matched in order of first occurrence, so a stage that only reorders blocks can move `lost` by one. Break ties by the word itself. (check whether still open) (source: `2026-12-20-part-8a-word-measure.md` "Minor points") decided 2026-12-20
- Minor point 2: `SingleLetterPool` is not lowered per page by what the cuts took, so a spaced word can be spelled with a letter from another page. (check whether still open) (source: `2026-12-20-part-8a-word-measure.md` "Minor points") decided 2026-12-20
- Minor point 3: git states before 4.0.0 put every block on page 0, so their spaced words are never reconciled. A base older than 4.0.0 shows more lost words than the head. (source: `2026-12-20-part-8a-word-measure.md` "Minor points") decided 2026-12-20
- Minor point 4: a pdftotext text with an invalid byte fails the measure on the plain path (`hasEnoughText` of the worker throws), although `WordSplitter` accepts such bytes. (check whether still open) (source: `2026-12-20-part-8a-word-measure.md` "Minor points") decided 2026-12-20
- Minor point 5: "not measured" gives a vague reason when pdftotext could not write the text (`textFailed`; `fetch` does not retry it) and when a words file holds broken JSON. (source: `2026-12-20-part-8a-word-measure.md` "Minor points") decided 2026-12-20

## Part 9: Nothing is lost

Content: report §7.1 row 9 (rotated text, text under graphics).

- Before part 9: write one overview of the master plan (done, current, next, in plain words). Let the owner decide its form first. (source: `2026-12-20-part-8b-handover.md` "State after plan 3", owner's request of 2026-12-21)
- Before part 9: do 8c (hand-checked reference pages for each kind of document) or move it into the parts 9 to 16 that need it. (source: `2026-12-20-general-corpus-and-word-measure-design.md`, owner's request of 2026-12-21)
- Prove the cause of "text under graphics" before the design: `ch-sz-stipendium-form` and the magazine page. (source: report §7.1, §9)
- `gav-personalverleih` (private sample) loses its rotated wage tables on pages 30 to 35 (506 words, 469 of them in rotated pieces). (source: `2026-12-20-part-8a-word-measure.md` finding 1)
- `ch-sz-stipendium-form` loses 505 words (52.9 %) at `VectorFigureStage`, because the form's text over its boxes is taken as a graphic. This is also part 20's starting number. (source: `2026-12-20-part-8a-word-measure.md` finding 2)
- `newsletter-nhcf` p5: a full page of text over a photo is taken as a graphic (748 words). (source: `2026-12-20-part-8a-word-measure.md`)
- `slides-cs231n`: the text in the slides' diagrams is dropped by `VectorFigureStage` (112 words). This is also part 20's starting number. (source: `2026-12-20-part-8a-word-measure.md`)
- `VectorFigureStage` drops the text of charts and figures in bs-docs (about 2460 words, listed as "text of a graphic"). (source: `2026-12-20-part-8b-1-removed-text.md`)
- Rotated text is dropped at reading: the margin line on every page of `us-b` (875 words), the attention figures of `arxiv-attention` pp. 13 to 15, the map labels and chart axes of bl-afp (1579 words) and of bs-budget (494). (source: `2026-12-20-part-8a-word-measure.md`)

## Part 10: Characters

Content: report §7.1 row 10.

- bverfg p1, p2: bold text drawn twice comes in pieces cut at different places, so it is glued ("LLeitsätze", about 160 words). (source: `2026-12-20-part-8b-1-removed-text.md`, `2026-12-20-part-8a-word-measure.md`)
- de-skript-ulm: umlauts arrive as separate pieces ("f¨" + "ur"; 323 words), and formula subscripts too. (source: `2026-12-20-part-8b-1-removed-text.md`)
- Letter-spaced words stay apart: bt-drs-19-25160 (204), c-eesc-gdpr-deu and -eng (55, 46), bgbl-2020-jstg (31); oj-gdpr-deu headings. (source: `2026-12-20-part-8a-word-measure.md`)
- zh: the second text layer is drawn twice (82 words at reading); 5c-3 says that on p2 the layer 13 px higher stays doubled. (check whether still open) (source: `2026-12-20-part-8a-word-measure.md` "Starting point of each part")
- bvb p24 "Gebäude1, 2" and "CO2": a marker list and an exponent in one piece of text cannot be told apart (together with part 15). (source: report §7.4, `2026-12-18-open-faults.md`)

## Part 11: Measures per page, section and document

Content: report §7.1 row 11.

- The text frames are right on only 27 of 40 reference pages. (source: report §7.4)
- The absolute thresholds were counted but never tested with very large or very small type. (source: report §9)

## Part 12: Line-true fallback and tables without rules

Content: report §7.1 row 12.

- Find out why the full-page vote table with rules of Zofingen is not read (it becomes one paragraph). (source: report §7.1, §9)
- The contents boxes of the chapter pages of bs-budget (p96 and 10 more) are one paragraph per entry, not one table. The target is "part 12 or a step of its own". (source: report §7.4, `2026-12-18-open-faults.md` "Must")
- The plain path and the scan pages break paragraphs at hyphenated line ends and turn contents lines into loose paragraphs (22.0834.02). (source: `2026-12-21-part-8b-2-scan-pages.md` "Open", `2026-12-21-part-8b-2-open-points.md`)
- Documents on the plain path are full of one-word paragraphs: `ocr-pricelist-1919` 533, `zh-herrliberg-gv` 166, private `rahmenvereinbarung` 1935 and `einschreibebogen` 234. (source: `2026-12-20-part-8a-word-measure.md`)

## Part 13: Columns with indents

Content: report §7.1 row 13.

- Before the design, prove the suspected cause on the Bundesgesetzblatt: the right column must share a common line start. (source: report §7.1, §9)
- bgbl-2020-corona p1 weaves its two columns into one paragraph, line by line. The word measure does not see this (0.2 % lost). (source: `2026-12-20-part-8a-word-measure.md` "Known blur")
- ff-de and ff-it lose words in `ParagraphBuilder` (443 among the government reports; ff-de 205, ff-it 113). The cause is not yet proved. (source: `2026-12-20-part-8a-word-measure.md`)
- bvb: pdftotext glues the words of two columns ("MitarbeitendenperMitarbeiter"), 70 words lost in no step. (source: `2026-12-20-part-8a-word-measure.md`)

## Part 14: Page furniture

Content: report §7.1 row 14.

- bs-budget printed p13: the running header "1.2 Zusammenfassung 13" stays as a paragraph at the page top. (source: browser look before 4.5.0, 2026-12-21)
- bs-budget printed p16: the printer's slug "tabelle_wichtigste_abweichungen_bb_27.indd 2 19.08.2026 14:19:34" is a paragraph below the table. (source: browser look before 4.5.0, 2026-12-21)
- Lines repeated at the page top are still counted: 741 in the general corpus (jorf-20230930-p000 224, rfc9110 171, bt-drs-19-25160 159, bgbl-2020-jstg 105). (source: `2026-12-20-part-8a-word-measure.md`)

## Part 15: Text flow

Content: report §7.1 row 15.

- Footnote markers of the forms "1)" (24.1692.01) and "(¹)" (EU Official Journal) are not read. (source: report §7.4, §4.10)
- Words are lost in `ParagraphBuilder` at hyphenated line ends: library 117, bs-docs 82, bgbl-2020-jstg 186, ff-de 205. Headings that end in a hyphen: 41 general, 43 bs-docs. (source: `2026-12-20-part-8a-word-measure.md`)
- 25.1737.01 p3: clause paragraphs are read as headings, so their raised clause numbers are stripped as markers and listed as lost. (source: `2026-12-20-part-8b-1-removed-text.md`)

## Part 16: Headings and table of contents

Content: report §7.1 row 16.

- 26.5190.01: the caption "Abb. 2" is glued to the paragraph below it where a margin note stands beside that paragraph. (source: report §7.4, `2026-12-18-open-faults.md`)

## Part 17: Scans with OCR

Content: report §7.1 row 17.

- The text of scan pages is as plain as the plain path: OCR errors stay ("Ändemng", "tuenn"), and a footnote at the foot of a scan page swallows the start of the next page (22.0834.02 p21/p22). (source: `2026-12-21-part-8b-2-scan-pages.md` "Open", `2026-12-21-part-8b-2-open-points.md`)

## Part 18: Sidebars and columns in parts of a page

Content: report §7.1 row 18.

- Before the design, prove the suspected cause: the column analysis expects columns that run over most of the page. (source: report §7.1, §9)
- bs-budget printed p14: the margin note "WEITERHIN HOHES INVESTITIONSNIVEAU" stays woven into the paragraph below the chart ("WEITERHIN HOHES Im Jahr 2027 ... Investitionsniveau INVESTITIONSNIVEAU ist"). (source: browser look before 4.5.0, 2026-12-21)
- Left margin notes on a page where every note has only one line stay woven into the text (bs-budget). (source: report §7.4, `2026-12-18-open-faults.md`)
- Chart axes and labels become paragraphs: bl-afp charts before p100 ("100 90 95 83 ..."), and the lower chart of p34 as a table. (source: report §7.4, `2026-12-18-open-faults.md`)
- bs-budget p22: a waterfall chart stays one table with empty columns. (source: `2026-12-18-open-faults.md`, report §7.4 "charts as tables")
- zp-lebenslauf: rotated chart labels in its sidebar are lost (49 words). (source: `2026-12-20-part-8a-word-measure.md`)
- 26.0939.01 p17, p18: map labels are cut into pieces at reading (101 words). The source gives "parts 9, 10, 18" for three faults together, so the part is not certain. (source: `2026-12-20-part-8b-1-removed-text.md`, `CLAUDE.md` plan 1 paragraph)

## Part 19: Emphasis and program code

Content: report §7.1 row 19.

- Decide whether program code needs a new block kind. That would change the data format and wait for 5.0.0. (source: report §7.1, §7.3)

## Part 20: Page kinds, forms, slides, languages

Content: report §7.1 row 20.

- Decide whether the measured kind of a page (text, table page, form, slide) may decide which stages run. The decision was put off to this part; nothing before it may depend on it. (source: report §7.2) decided 2026-12-20

## Not assigned

Amount tables and earlier faults:

- About 75 explaining lists of bl-afp stay paragraphs (p165, p315; bs-budget p319). Counting their numbers would turn footnotes with markers in the margin into tables (bs-budget p340, p358). The report names "steps of their own on amount tables" as the target. (source: report §7.4, `2026-12-18-open-faults.md`)
- In each of these reference tables one row differs (fusion or wrap): bl p141 transfer, bs p80 exhibitions, bl p431, bl p168, zh p3, zh p9. The target is as above. (source: report §7.4, `2026-12-18-open-faults.md`)
- In 46 tables of bl-afp "F 2030 B" stays one header label, because no margin column takes the letter. The target is as above. (source: report §7.4, `2026-12-18-open-faults.md`)
- bl-afp p183: three rests of the tax table ("Säule", "Vorjahre", "Personen") are torn off their rows, because of the indent of the 8-digit account number. (source: `2026-12-18-open-faults.md`)
- zh p1: the overview is read as paragraphs (9 of 24 rows). Its marker line is as large as the note, and a law has the same shape. (source: `2026-12-18-open-faults.md`)
- The rules for left margin notes are tuned on two corpora only; a glossary with wrapped labels would be read as notes. (source: `2026-12-18-open-faults.md`)
- bs-budget p242: the unit column lands in the label, because poppler fuses the "%" into the label's piece of text. Step 7-4d had dropped this point. (source: `2026-12-18-open-faults.md`)
- bl-afp p258: a Gantt chart is not read as a table; only the figure hint stays. Step 7-4d had dropped this point. (source: `2026-12-18-open-faults.md`)
- bl-afp p410, p201, p251: a second code or a year range at the end of a label cannot be told from "2025-2028" by geometry. (source: `2026-12-18-open-faults.md`)

Code and repository:

- Long methods (`TableBuilder::buildWithPlacedRows` with seven parameters and about 110 lines; long methods of `TableDetector`, `HeadingDetector`, `FootnoteExtractor`) and the 8 entries of the PHPStan baseline. They are to be fixed by whichever part touches the class. (source: report §7.4, `2026-12-18-open-faults.md`)
- `ParagraphStarts::find` strips the grid from its result by a map, not with a value object. (source: `2026-12-18-open-faults.md`)
- Early commits carry their trailers in the subject line. (source: `2026-12-18-open-faults.md`)
- bs-docs needs a README and release notes for the new library version. (source: `2026-12-18-open-faults.md`)
- Decide on new kinds of documents. The report proposes them in §8; they are not decided. (source: report §7.2)

Reading report and list of removed text:

- Once the word check runs, it has no time limit of its own. `NoTimeLeft` only says that the budget was used up before it started. (source: `2026-12-21-part-8b-3-reading-report.md` "Open")
- The time and memory estimates of the check are measured on Latin texts and one Arabic text. A text with far more distinct words per byte could need more than the guard allows. (source: `2026-12-21-part-8b-3-reading-report.md` "Memory of the check", "Final Fable review")
- Words of a block that runs over page breaks are still lost in four cases: a piece of a hyphenated word at a break inside such a block, a block longer than three pages, the last block of a document, and the table numbers of bvb p13 that page 11 used. (source: `2026-12-21-part-8b-3-reading-report.md` "Open")
- `InlineSpanBuilder::withoutMarkers` strips markers of headings and contents without an entry in the list of removed text (in a profile without `FootnoteExtractor`, and on its error path). (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- `RemovedFlowItem::of` lists a block by `readableText()`: a contents block only by its title, a list item without its marker. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- The bound "on purpose is a count per word" (at most 40 of 40 423) was measured before the list existed and was not measured again. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- `document-number-under-the-title` counts as removed rightly. A project that shows the number to its readers may see that otherwise. (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- No test pins the byte offsets of `TitleExtractor` with multibyte text before the number (the code is right). (source: `2026-12-20-part-8b-1-removed-text.md` "Open")
- Blocks from scan pages get no page reference links and no `printedPage`, so they get no page anchors. (source: `2026-12-21-part-8b-2-scan-pages.md` "Open")
- 26.0555.01 p22, a scanned map whose OCR layer is noise, keeps its figure hint and loses its 160 characters of noise. (source: `2026-12-21-part-8b-2-scan-pages.md` "Open")

Word measure:

- Hand-checked reference pages for each kind of document (8c) are not made. See part 9, "before part 9". (source: `2026-12-20-general-corpus-and-word-measure-design.md`)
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
