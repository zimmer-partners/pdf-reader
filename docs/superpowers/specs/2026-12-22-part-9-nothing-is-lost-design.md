# pdf-reader: part 9, nothing is lost

Date: 2026-12-22. Status: agreed in the brainstorming of 2026-12-22. Content of the part: report `docs/session-notes/2026-12-19-quality-review-report.md` §7.1 row 9 (improvements 1 and 2). This document fixes the decisions of the whole part, its split into steps, and the design of step 9A. Steps 9B and 9C get a spec and a plan of their own when their turn comes; each starts with its own measure.

Changed on 2026-12-25: the owner dropped step `9Ca` after its measure, forms are not converted (`docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`). What this document says about forms below is the state of 2026-12-22 and no goal any more; the forms of the corpus are only observed, and part 9 ends with `9Cb`.

Changed on 2026-12-25 (second note): step `9Cb` is done and with it the part (`docs/session-notes/2026-12-25-part-9cb-backgrounds.md`, design `docs/superpowers/specs/2026-12-25-part-9cb-backgrounds-design.md`). It builds only "nothing is lost": a region of nothing but background shapes under its text is no graphic, and its text is read where it stands. The sketch of `9Cb` below also made the text of a panel beside the body a sidebar of margin notes; the owner put that off to part 18 (way 1 of the brainstorming), because its measure found a sidebar on a tint in one document of the corpora only (three pages) and the place of a sidebar in the flow is the question of part 18.

## Problem

Two kinds of text leave a document without a trace in its blocks:

- **Rotated text is dropped at reading.** `PopplerXmlLayoutReader::isRotated` drops every fragment that is narrower than its letters need. The private sample `gav-personalverleih` loses the wage tables of six whole pages that way.
- **A detected graphic takes the text that stands on it.** `VectorFigureStage` replaces the lines inside a graphic region by a hint. A form loses half of its words, a magazine page its whole text.

Since 4.5.0 both are listed as a loss with a reason (`rotated`, `text-of-a-graphic`), so they are counted. Part 9 makes them readable.

## Decisions

Decided with the owner on 2026-12-22:

| Case | Result after part 9 |
| --- | --- |
| A page set sideways (its text is rotated, only a page number stands upright) | The page is turned and read by the whole pipeline: tables, headings, paragraphs |
| A single rotated label in the margin (a form hint, a stamp, a photo credit) | A margin note (`TextBlock::MARGIN_NOTE`) before the paragraph it begins beside |
| Rotated text that repeats in the margin of many pages (a printer's line, side tabs) | Removed as page furniture; removed rightly, no longer a loss |
| A rotated label inside a graphic (axis, bar, figure labels) | Stays out of the text, listed as text of a graphic as upright labels are (part 18 decides about labels) |
| Text at another angle than a quarter turn (watermarks) | Never in the text; removed rightly |
| Narrow upright characters that the rule takes for rotated | Read; the false detection goes |
| The boxes of a form, a background panel that carries the body text | No graphic; the text is read |
| A sidebar on a tinted panel | Margin notes, one per paragraph of the sidebar, kept together and not woven into the text beside it. The heading of a sidebar is its first note, no heading of the document |
| The labels of a real diagram | Stay removed, as today |

Further decisions:

- A page set sideways goes through the whole pipeline and not through the plain text of its page, because a wage table without the link between row and amount is of no use, and legal texts have priority.
- Forms: part 9 only makes sure their text is read line by line and nothing is missing. Check boxes and the like are part 20.
- The reference files of 9A belong to the corpus tool. The conversion (`PdfConverter`) never reads them.
- The further poppler call of 9B must respect the limits of time and output; see "Limits" below.

## Measured (develop at f64a222, release 4.5.0)

Measured on the library corpus (8 documents), the general corpus (65) and the private samples (5). **The store of bs-docs (166 documents, about 2460 words listed as text of a graphic) is not yet measured for this part; 9A does it.**

### Words lost with a reason

| Corpus | rotated | text of a graphic |
| --- | --- | --- |
| library | 1969 | 321 |
| general (63 in scope) | 1230 | 1463 |
| private | 504 | 0 |

By document:

- library: `bl-afp-2027-2030` rotated 1650, graphic 209; `bs-budget-2027` 242 and 67; `bs-fkom-budget-2027` rotated 32; `efd-oecd-qa-2023-04` graphic 25; `gr-23.5237.03-synopse` graphic 20; `zp-lebenslauf` rotated 45.
- general: `us-b` rotated 875; `arxiv-attention` rotated 256; `newsletter-nhcf` rotated 23, graphic 745; `ch-sz-stipendium-form` graphic 501; `slides-cs231n` graphic 112; `thinkpython` graphic 52; `manual-midea` graphic 34; `de-skript-ulm` rotated 31; `arxiv-resnet` rotated 17, graphic 14; `us-a` rotated 10; `w9` rotated 9; `ch-efk-whistleblowing` graphic 5; `bverfg` rotated 4; `de-kindergeld-form` rotated 4; `irs-f1040` rotated 1.
- private: `gav-personalverleih` rotated 504.

### Kinds of rotated text

1. **Whole pages set sideways.** Only `gav-personalverleih` pp. 30 to 35 in the 78 documents: ruled tables turned counter-clockwise, 66 to 146 rotated words per page, one upright word (the page number).
2. **Repeated margin furniture.** A printer's line on all 175 pages of `us-b`, the same in `us-a`; the side tabs of `bl-afp` (rotated text on 263 pages, most of it tabs) and `bs-budget` (180 pages).
3. **Labels of graphics.** The canton codes under the bar charts of `bl-afp` pp. 18 to 26 (about 100 words per page), a Gantt chart on p137, the axis labels of `arxiv-resnet`, the attention figures of `arxiv-attention` pp. 13 to 15 (word labels turned by a quarter).
4. **Single side labels and stamps.** The form hint of `w9`, "Form" of `irs-f1040`, `de-kindergeld-form`, the arXiv stamp on page 1, the photo credits of `newsletter-nhcf`.
5. **Not rotated at all.** Narrow upright fragments whose width is not 0: "I.I." in `bverfg` (4 pages), the fraction slash of `berkshire-2023`, icon font names in `awesome-coverletter`, fragments of white space in `ch-hochdorf-hy23`.

### How poppler reports rotated text

- `pdftohtml -xml` gives a rotated fragment `width="0"` and no direction. `left` is the x of the line, `top` the start of the fragment along its run, `height` the font height; font and bold are present. Fragments are cut at kerning pairs, and a few coordinates are far outside the page.
- `pdftotext -bbox-layout` gives the same text as words, lines and blocks with exact boxes. The order of the words along a line shows the direction. It carries no font.
- `pdftotext -layout` turns a page set sideways upright by itself.

So the geometry of rotated text comes from `pdftotext -bbox-layout` and its style from the `pdftohtml` fragment that starts inside the word.

### Text under graphics: two causes, proved

Traced with the standard stages up to `VectorFigureStage` on the recorded layouts:

- **The boxes of a form are grouped into one graphic.** `ch-sz-stipendium-form` p2: one region of 114 shapes over the whole page takes all 32 lines (100 % of the characters); p3: 109 shapes, 65 %. `GraphicRegionFilter::holdsRunningText` never refuses it: it allows 12 lines per shape, the text covers 12 to 41 % of the region, and form labels are short lines.
- **A background panel is a graphic.** `newsletter-nhcf` p5 (a spread): a dark panel of 13 shapes over the right half carries a three-column interview (92 lines, 591 words, 48 % of the characters of the page). It passes every test, because the width of a line is compared with the width of the region (a column line is narrow beside a panel), the text covers 41 % (limit 50 %) and holds 48 % of the characters (limit 70 %). The same holds for sidebars on a tint: p3 40 words, p4 36, p7 49, p8 18.

Removing is right for `slides-cs231n` pp. 3 and 4: the 27 words per page are labels of a real diagram.

### Limits

`pdftotext -bbox-layout` on the developer machine (poppler 26.10):

| Document | `pdftotext` | with `-bbox-layout` | size of the output |
| --- | --- | --- | --- |
| `bl-afp-2027-2030` (438 pages) | 0.8 s | 1.1 s | 28 MB |
| `bs-budget-2027` | 1.0 s | 1.2 s | 21 MB |
| `us-b` (175 pages) | 0.3 s | 0.4 s | 6 MB |

One page takes 0.04 s and about 40 kB. Time is no concern against the conversion budget of 45 s. The size is: the output limit of `pdftotext` is 8 MB. So the call runs only for the pages that need it, and repeated margin furniture is decided from the `pdftohtml` fragments alone (same text at the same place on many pages). 9Ba measures time and size again, also on the host with poppler 20.11, and proposes a higher limit to the owner if the measure asks for one.

## Steps

| Step | Content | Changes the reading |
| --- | --- | --- |
| `9A` | Reference pages and the measure per page | no |
| `9Ba` | Geometry of rotated text from `pdftotext -bbox-layout`, recorded by the corpus tool; narrow upright fragments are no longer rotated | yes (the false detections) |
| `9Bb` | Pages set sideways are turned (text, drawn rules, graphic regions, images) and read by the pipeline | yes |
| `9Bc` | Rotated text beside upright text: page furniture, labels of a graphic, margin notes, watermarks | yes |
| `9Ca` | The boxes of a form are no graphic (dropped on 2026-12-25, nothing built) | – |
| `9Cb` | A background panel with body text is no graphic; a sidebar on a tint becomes margin notes | yes |

Order: 9A, then 9B, then 9C. 9C does not depend on 9B; 9B goes first because legal texts have priority. The rule that tells a graphic from content (9C) is fixed only when the reference pages of 9A show what separates them.

## Rules of every step

From the report §7.3 and `CLAUDE.md`:

- Measure first, on the general corpus too; prove a suspected cause before the design.
- New thresholds are relative (to the page, the region, the font height), never tuned as absolute numbers on one document. No new words of a language in the code.
- Correctness is the measure. The four corpora are compared before and after (8, 166, 65 and 5 documents), and all differences are read beside their pages.
- Test first; real pages as fixtures (public documents only; the private samples stay in the private submodule, and no content of them is written into this repository).
- A step that changes the output raises the standard profile version and `CacheKey::FORMAT_VERSION`.
- Breaking changes are collected for 5.0.0. Part 9 needs none: no new block kind, the public API stays.

## 9A: reference pages and the measure per page

### Goal

A number per step that says on how many reference pages the right text is in the document and the right text is out. Today the word measure counts the loss with a reason per document only; a page that must be read in full and a page whose labels rightly stay out look the same in it.

### The measure

- `WordAccount` already counts the loss with a reason per page (`$lostWithReasonByPage`). `WordsJsonFormatter` writes it into the words file as `lossWithReasonByPage` (page, then reason, then count), beside the `lostCountByPage` of the loss without a reason. States without the list of removed text write none.
- The words file also names the list of removed text per page as `removedTextsByPage` (page, then every entry with its reason, whether it is a loss, and its text), for states that have the list. It is what a person reads when a reference page is checked by hand, and what the reviews of 9B and 9C read.

### The reference

One file per corpus:

- `tests/Corpus/losses.tsv` (library corpus),
- `tests/Corpus/general/losses.tsv` (general corpus),
- `tests/Corpus/losses-bsdocs.tsv` (the store of bs-docs),
- `losses.tsv` beside the manifest of the private samples in `docs/private-artefacts/quality-review-samples/`.

A row: document id, PDF page, case, words out, words lost, note.

- **case**: one of `sideways-page`, `margin-furniture`, `graphic-label`, `side-label`, `watermark`, `not-rotated`, `form`, `panel-text`, `sidebar`, `diagram`. It is for the reader and for the report by case; the check does not depend on it.
- **words out**: how many words of the page rightly stay out of the document with one of the two reasons of this part (`rotated`, `text-of-a-graphic`). 0 for a page that must be read in full; the number of label words for a page with a real graphic.
- **words lost**: how many words of the page may be lost without a reason (the known blur of the measure on that page; 0 as a rule).
- **note**: what stands on the page, as seen on the rendered page.

A page is right when the measured loss with the two reasons equals "words out" and the loss without a reason is at most "words lost". The second condition keeps a page from counting as right when its words merely vanish without an entry in the list.

The numbers are written by looking at the rendered pages (`pdftocairo`) and at the list of removed text of the page, never copied from the measure unseen: for a page with a real graphic, every removed text is checked to be a label of that graphic before today's count is taken as "words out".

### The pages

About 60 pages, chosen by the numbers above, every case with several documents where the corpora hold them:

- sideways pages: `gav-personalverleih` pp. 30 to 35 (private);
- margin furniture: two pages each of `us-b`, `us-a`, `bl-afp-2027-2030` and `bs-budget-2027`;
- graphic labels: `bl-afp-2027-2030` pp. 18, 20, 137; `arxiv-resnet` (the pages of its plots); `arxiv-attention` pp. 13 to 15; `bs-budget-2027` (two chart pages);
- side labels: `w9` p1, `irs-f1040` p1, `de-kindergeld-form`, `arxiv-attention` p1, two pages of `newsletter-nhcf` with photo credits, `zp-lebenslauf`, `de-skript-ulm` (the last two are looked at first; their case is not yet known);
- not rotated: one page each of `bverfg`, `berkshire-2023`, `awesome-coverletter`, `ch-hochdorf-hy23`;
- forms: `ch-sz-stipendium-form` pp. 1 to 5;
- panel text and sidebars: `newsletter-nhcf` pp. 3, 4, 5, 7, 8;
- diagrams: `slides-cs231n` pp. 3 and 4; `thinkpython` pp. 79, 130, 131; `manual-midea` pp. 7, 8, 10; `arxiv-resnet` pp. 5 and 8; pages of `bl-afp-2027-2030` and `bs-budget-2027` with removed text; `efd-oecd-qa-2023-04` p3; `gr-23.5237.03-synopse` p24;
- bs-docs: about ten pages, chosen after its store is measured, among them the documents with the most text of a graphic and `26.0939.01` (map labels).

No watermark is in the corpora yet. 9A looks for a public document with one and adds it to the general corpus; if none is found, the case rests on a unit test and the spec of 9Bc says so.

### Reference tables of the sideways pages

Words that are present do not show that a turned page is read as a table. Two of the six sideways pages of `gav-personalverleih` get a reference table each, written by hand from the page, in a `tables` directory beside the private manifest (`bin/corpus tables --tables DIR` with the private manifest and store). Their starting figure is "not found".

### The command

`bin/corpus losses [A] [--losses FILE]` reads the words files of a snapshot (the last run by default) and the reference, and reports:

- pages right of all pages, in total and per case;
- a line for every reference page with its case, the expected and the measured words out and the loss without a reason; a wrong page is marked.

It follows the existing commands `frames`, `pages` and `cells`: `LossReference` (a row), `LossReferenceSet` (reads and validates the file: unknown case, page not a number, a row twice), `LossScore`, `SnapshotLossScorer`, `LossMeasureReport`, all `@internal` in `PdfReader\Corpus`. A reference page of a document that the snapshot does not hold or did not measure is reported as not measured, not as wrong. With `--corpus general` and with `--manifest`/`--store` the default reference is the `losses.tsv` beside the manifest; the library corpus takes `tests/Corpus/losses.tsv`.

### Tests

Unit tests for the reference set (reading, the three refusals), the scorer (right, wrong by words out, wrong by loss without a reason, not measured), the report, and the two new keys of the words file (`lossWithReasonByPage`, `removedTextsByPage`; none of both for a state without the list).

### Proof at the end of 9A

- `bin/corpus run develop HEAD` on the four corpora: 0 documents changed (the reading is untouched; profile version and `CacheKey::FORMAT_VERSION` stay).
- `bin/corpus losses` on the four corpora gives the starting figures; they go into the session note and into `docs/open-points.md` under part 9, with the starting figure of the two reference tables.
- `composer check` is green.

### Not part of 9A

- Any change of the reading.
- A measure of the reading order (an open point of its own in `docs/open-points.md`).
- A guardrail on the reference pages in `bin/corpus run`: the figures are read at the end of each step, as with frames and cells.

### Changes during the implementation

- The list of removed text stands in the words file (`removedTextsByPage`), not in a file `<id>.removed.json` of its own: the measure reads the states of a document once, and one file per document is enough (decided when the plan was written, 2026-12-22).
- Plan: `docs/superpowers/plans/2026-12-22-part-9a-reference-pages.md`.
- An eleventh case `table`: a table whose cells a graphic took, or whose turned column heads are missing. It must be read (words out 0). Nine pages show it.
- Words out of a watermark is 0, not its words: it is removed rightly, so it is no loss with a reason (the plan said otherwise).
- Text inside the drawn frame of a graphic, its title and legend too, counts as words out for now; text outside the frame must be read. Part 18 decides about it.
- "Words lost" also allows labels of a graphic that need not be read (cut into pieces by pdftohtml).
- 80 pages instead of about 60. Against the list "The pages": bl-afp p137 is no Gantt chart but two ruled tables (`table`); newsletter-nhcf pp. 4, 7 and 8 lose text on photographs (`panel-text`), only p3 a sidebar; `irs-f1040` p1 and `ch-hochdorf-hy23` have no row (the loss of the first is counted on page 2, the second has no rotated entry any more).
- Watermarks: none was found in public documents; three private samples were added on 2026-12-23. They show that slanted text has a width in pdftohtml and that watermarks can be level, which the decision "text at another angle" does not cover; both are open points of 9Ba and 9Bc.

## Sketch of 9B and 9C

Not a design; each step fixes its own after its measure.

- **9Ba.** The layout reader names the pages with rotated fragments (`width="0"`) that are not repeated margin furniture. The extractor asks `pdftotext -bbox-layout` for those pages only; the corpus tool records the answer beside `layout.xml`, so that old stores get it by one more `fetch`. A fragment is rotated when `pdftohtml` reports no width, not when its letters are narrow.
- **9Bb.** A page whose text is rotated by one quarter turn almost throughout is turned in the layout: the words of the boxes become fragments with the style of their `pdftohtml` fragment, and the drawn rules, graphic regions and images of the page are turned with them. Everything after the layout reader sees an upright page. The measure is the six reference pages and the two reference tables.
- **9Bc.** On an upright page: repeated rotated text outside the text frame is page furniture; rotated text inside a graphic region is a label of it; a single rotated line beside the body is a margin note; text at another angle is a watermark.
- **9Ca.** A region made of many boxes that each hold or neighbour a short text is a form, no graphic. (Dropped on 2026-12-25.)
- **9Cb.** A region made of few large filled shapes is a background. Its text is body text when the panel carries the main text of the page, a sidebar (margin notes) when it stands beside it. Where the border lies is measured on the reference pages.

## Release

After 9C: release 4.6.0 (additive), with the comparison on the host (poppler 20.11) before it, which also checks that `-bbox-layout` reports rotated words there as on 26.10.
