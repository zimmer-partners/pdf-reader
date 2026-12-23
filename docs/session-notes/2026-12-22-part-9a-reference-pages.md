# Step 9A: reference pages and the measure per page (2026-12-22)

Spec: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (section "9A"). Plan with the result: `docs/superpowers/plans/2026-12-22-part-9a-reference-pages.md`. Branch `feature/loss-reference-pages`. Opus implemented, Fable reviewed every task and the whole branch; the reference pages were judged by two Fable readers and checked by two others.

## What there is now

- The words file of a document names, for states with the list of removed text, `lossWithReasonByPage` and `removedTextsByPage`.
- `bin/corpus losses [A] [--losses FILE]` compares a snapshot with hand-checked reference pages: a page is right when exactly the expected number of its words is out as rotated text or text of a graphic, and no more than the allowed number is lost without a reason.
- 80 reference pages in four files: `tests/Corpus/losses.tsv` (21), `tests/Corpus/general/losses.tsv` (39), `tests/Corpus/losses-bsdocs.tsv` (14), and 6 beside the private manifest.
- Two reference tables of sideways pages (private samples, `gav-personalverleih` pp. 30 and 33).

The reading is unchanged: `run develop HEAD` 0 changed on 8, 65, 5 and 166 documents; profile 34, `CacheKey::FORMAT_VERSION` 41.

## How to run it

```sh
php bin/corpus losses
php bin/corpus losses --corpus general
php bin/corpus losses --store ../bs-docs/var/corpus --losses tests/Corpus/losses-bsdocs.tsv
php bin/corpus losses --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
php bin/corpus tables --tables docs/private-artefacts/quality-review-samples/tables --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
```

Each reads the head of the last `run` of its store.

## Starting figures

Pages right: 34 of 80. Reference tables of the sideways pages: 0/2 found.

| case | library | general | bs-docs | private | total |
|---|--:|--:|--:|--:|--:|
| sideways-page | | | | 0/6 | 0/6 |
| margin-furniture | 0/4 | 0/4 | | | 0/8 |
| graphic-label | 7/7 | 4/4 | | | 11/11 |
| side-label | | 0/4 | 0/1 | | 0/5 |
| not-rotated | | 2/6 | | | 2/6 |
| form | | 1/5 | | | 1/5 |
| panel-text | | 0/5 | | | 0/5 |
| sidebar | | 0/1 | | | 0/1 |
| table | 0/3 | 0/1 | 0/5 | | 0/9 |
| diagram | 3/7 | 9/9 | 8/8 | | 20/24 |
| all | 10/21 | 16/39 | 8/14 | 0/6 | 34/80 |

Words lost (rotated / text of a graphic / without a reason): library 1969 / 321 / 386; general 1233 / 1463 / 17944 (with `un-ar`, `un-ru`; rotated 1230 without them); private 504 / 0 / 0; bs-docs 133 / 2492 / 594. The store of bs-docs was measured for this part for the first time.

## Decided while the pages were checked

- **Text inside the drawn frame of a graphic stays out for now**, its title and legend too; text outside the frame must be read. Part 18 decides what becomes of the text of a graphic. So the numbers of efd-oecd p3 (a figure title inside the frame) and manual-midea p7 are no target if a later step can read a title.
- **A new case `table`**: a table whose cells a graphic took (tinted rows, colour boxes, data bars) or whose turned column heads are missing. It must be read.
- **Words out of a watermark is 0**: it is removed rightly, as margin furniture is.
- Words that must be read never stand in the tolerance, also when they come cut into letters.

## What the pages showed that the spec did not know

1. **`VectorFigureStage` takes tables.** Nine rows: tinted rows of synopses (`gr-23.5237.03-synopse` p24, `24.1692.01` p45), a table of phases (`24.1391.01` p8), tables with colour boxes (`26.1326.01` pp. 18, 21), a table with data bars (`bs-budget-2027` p23); the turned heads of `bl-afp-2027-2030` p137 and `de-kindergeld-form` p1 are lost at reading. `9C` needs a rule for them.
2. **Turned column heads beside upright rows** (bl-afp p137, de-kindergeld-form p1, 26.1326.01 pp. 18 and 21, three row heads of 25.0711.01 p17) are a kind of rotated text that the sketch of `9Bc` does not name. bl-afp p137 was listed as a Gantt chart; on the page these are the heads of two ruled tables.
3. **Only one page has a sidebar on a tint whose text is lost** (`newsletter-nhcf` p3). On pp. 4, 7 and 8 the lost text stands on photographs. The sidebar rule of `9Cb` rests on a single page.
4. **The text layer of the private pages 31, 33 and 35 also holds the table of the facing page**, outside the page edge. `9Bb` must drop it when it turns the page. `pdftotext` does not show it.
5. **Rotated labels are cut into pieces by pdftohtml**, so part of a label counts as rotated and part as lost without a reason. When `9Ba` reads rotated text as whole words, the numbers of these rows move although the page is right both times: bl-afp p18 (87/0), p20 (89/0), bs-budget p32 (57/0), zp-lebenslauf p3 (46/1), arxiv-resnet p1, 26.0939.01 pp. 17 and 18. Look at the page again then; never copy the new measure.
6. bs-budget pp. 22 and 23: each page clips one of two tables of a placed file, but the clipped one stands in the text layer and is woven into the paragraphs. The word measure cannot see it.
7. arxiv-resnet: labels of the charts are woven into paragraphs ("1010 20-layer10"); a surplus, which the measure does not see.

## Limits of the measure

- **"Removed rightly" counts as read.** A side label or a whole sideways page that a later step wrongly files as page furniture makes its page right. Only two sideways pages have a table as a second guard.
- **not-rotated pages that are right today** (`awesome-coverletter` p1, `berkshire-2023` p10) cannot turn wrong: the names of icons would enter the text as a surplus.
- **A count can stand on a neighbouring page** of its entry, when the word is also found there (30 pairs of page and reason in the four snapshots). `irs-f1040` p1 was dropped from the reference for that reason.
- A row 0/0 on a page the document does not have counts as right. All pages were checked to exist.

## Watermark

Before the merge no page was found: four drafts of IRS forms carry their "DRAFT" stamps in the margins, turned by a quarter, and the download of further candidates was denied by the permission check of the session and was not worked around.

Added on 2026-12-23: three private samples of the owner, `wasserzeichen` (nine pages, three each with a slanted word, a level word and a drawn symbol) `wasserzeichen-word` (the same pages exported to Word and from there to PDF) and `transcript-cas` (a level word over the title). Findings:

- **Every watermark set as text stands in the document today.** The slanted and the level word of `wasserzeichen` are headings in the middle of a paragraph, the word of `transcript-cas` is glued to the title. The drawn symbol leaves nothing in the text and no hint.
- **Slanted text has a width in pdftohtml** (625 px at about 25 degrees), so "no width" does not find it. pdftotext cuts the slanted word into twelve pieces, each with a box of its own that stands higher than the one before.
- **The program decides how the slanted word is cut.** In `wasserzeichen` pdftohtml reports one text, in `wasserzeichen-word` five ("Wa", "sse", "rze", "ich", "en"), each about 65 px higher than the one before and each a heading of its own that tears the paragraphs apart. The level word of that file is glued to the end of a body line. A rule must recognise the rising chain of pieces, not one long text.
- **Level words are as frequent as slanted ones in the samples**, and an angle does not find them. What sets them apart: a pale grey, a size several times that of the body, and a place under the lines of the text.
- **The measure sees only the slanted word** (12 lost words a page, the pieces of pdftotext). The level words count as found, although they must not be in the text. Only pages 1 to 3 of `wasserzeichen` and of `wasserzeichen-word` (13 lost words a page) therefore have reference rows (0/0); rows for the others would be right today and could not show their case.
- **Each watermark of `wasserzeichen` stands at the same place on its three pages**, so repetition can be a sign. The body text is the same on all nine pages too, so repetition alone must not decide: it would take the body as well. `transcript-cas` has one page, so repetition cannot be a condition either.

With these rows the reference has 86 pages: 34 right, private 0/12.
