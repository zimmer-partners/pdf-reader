# pdf-reader: step 9Ba, the geometry of rotated text

Date: 2026-12-23. Status: approach agreed with the owner on 2026-12-23 (way 1 below; slanted watermarks are left to `9Bc`). Part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`. Handover: `docs/session-notes/2026-12-22-part-9ba-handover.md`. Open points: `docs/open-points.md`, section "Part 9".

## Intent

Rotated text is dropped at reading because `pdftohtml` gives it no extent: a fragment with `width="0"`, no direction. `9Bb` (pages set sideways) and `9Bc` (side labels, labels of graphics, page furniture) can only read it when the layout knows where each rotated word stands, which way it runs and how it is set. `9Ba` gives the layout that knowledge and nothing more. On the way it removes the false detections of today's rule, which takes narrow upright text for rotated.

## Goals

- The layout holds every rotated word of a page with its box, its direction, its line and its style.
- A fragment is rotated because `pdftohtml` reports no width and a word box of `pdftotext -bbox-layout` confirms it, not because its letters are narrow.
- Narrow upright text is read ("I.I.", a fraction slash, ".."), the glyph names of icon fonts stay out.
- The further poppler call runs only for the pages that need it and stays inside the limits of time and output.
- The corpus tool records the answer of the call, so that corpus runs need no poppler.

## Non-goals

- Reading rotated text. After `9Ba` it is still out of the document and listed as `rotated`; `9Bb` and `9Bc` read it.
- Counting repeated margin furniture as removed rightly (`9Bc`). `9Ba` uses the repetition only to save calls.
- Slanted text (watermarks): it has a width in `pdftohtml` and is not found here. `9Bc` needs a sign of its own (decided 2026-12-23).
- Rotated words of scans that have no fragment at all (`vd-payerne-pv`, `ocr-pricelist-1919`): scan pages are part 8b.
- Text turned by 180 degrees: no case in the four corpora. A fragment with a negative width stays dropped and listed as `rotated`, without geometry.

## Anti-goals

- A conversion that fails, or loses upright text, because the further call failed.
- A cost for the 220 of 244 documents that hold no rotated text.
- Garbage entering the text (glyph names, invisible specks).

## Measured (develop at 1467488, poppler 26.10; script `survey.py` of the session, four stores, 244 documents, 5518 pages)

| Corpus | fragments without width | pages with them | pages left without repeated furniture | narrow with a width (false detections) |
| --- | --: | --: | --: | --: |
| library | 2760 | 445 | 104 (`bl-afp` 87, `bs-budget` 15) | 0 |
| general | 580 | 206 | 31 (`us-b` 0 of 175) | 71 (60 in `un-ar`, out of scope) |
| private | 427 | 6 | 6 | 9 |
| bs-docs | 451 | 14 | 14 | 8 |

- Every fragment without a width is flagged by today's rule (`MIN_LETTER_WIDTH_SHARE` 0.15), so the new rule loses none.
- Upright fragments without a width are single characters only (a third kind, signs that the page does not show, was found later: see the bullet on upright signs in "Decided during the build"): invisible specks of `bl-afp` (height 2 px, 70) and a zero-width stroke of TeX in `de-skript-ulm` ("6", 31 on 17 pages). Their `top` is the upper edge of their word box, as for upright text.
- False detections with a width: `bverfg` "I.I." (11 × 22 px, 4), `berkshire-2023` "⁄" (3 × 23, 3), `de-skript-ulm` ".." (5 × 21), and the glyph names of `awesome-coverletter` p1 ("HOUSE-CHIMNEY" 11 × 20 px, "GITHUB-SQUARE" 9 × 20, "LINKEDIN" 9 × 20, fonts FontAwesome). Width per letter and height: 0.12 to 0.13 for the first three, 0.035 to 0.056 for the glyph names. No other rule of the reader drops the glyph names.
- Coordinates: pixels of `layout.xml` = points of `-bbox-layout` × 1.5, same origin. For a fragment without width, `left` is the base line and `top + 0.8 × height` (0.73 to 0.87 measured) the start of the run. Text turned counter-clockwise starts at the lower edge of its word box with the base line near the right edge; clockwise text starts at the upper edge with the base line near the left edge.
- Direction: in a line of several words the words move up (counter-clockwise) or down (clockwise). A line of one word shows its direction only together with its fragment (the two signs above). The shape of the box is no test (a rotated "1" is wider than tall).
- Fragments are cut at kerning pairs, not at word gaps: a word can hold several fragments, and a fragment several words. A word takes the fragments that start inside it, else the last one that starts before it in its line. On the sideways pages of `gav-personalverleih` a rough matching gives 262 of 392 words a fragment starting inside, 70 one through their line, 60 none; 131 fragments lie outside the page (the table of the facing page).
- The word boxes spell the words whole ("Courtesy photo" from four pieces). One ligature is lost by `pdftotext` and kept by `pdftohtml` (`zp-lebenslauf` p3, "ﬃ").
- `<line>` of `-bbox-layout` is dependable (one cell or one run of text); `<block>` and `<flow>` are not.
- Repetition: "same text, same left and top on at least three pages" takes the printer's line of `us-b` and the side tabs of `bl-afp` and `bs-budget`. Without a condition on the place it would also take labels of the chart pages 18 to 38 of `bl-afp`.
- Cost: one page takes 0.03 to 0.09 s and 36 to 63 kB (largest page of the corpora 464 kB); the fixed cost of a call is about its one-page time. `bl-afp` whole: 1.2 s and 28 MB; one call per page for 158 pages: 13 s. `-f`/`-l` work.
- Host (poppler 20.11): `26.1326.01` p18 gives the same 483 words and the same 25 fragments without width as 26.10 (the output is 78 bytes shorter). The full comparison is part of the release.

- A watermark made of a graphic (private sample `wasserzeichen`, pages 10 to 12, added by the owner on 2026-12-23; pages 7 to 9 hold a drawn symbol): the pages read as six paragraphs each, as the pages before, with no fragment without width, no image in the list of `pdfimages` and no hint. Such a watermark leaves nothing in the text and is no concern of `9Ba`. The owner expects it to be more frequent than an icon font, so the rule for glyph names stays as small as it is here and gets no further work.

## Approaches

1. **The further call only for the pages that need it, in page ranges** (chosen). Cost only where rotated text stands; 24 of 244 documents call at all. Does not see slanted text.
2. **The call always, for the whole document in ranges under the limit.** Would also show slanted watermarks as chains of rising pieces, but every conversion pays up to 1.2 s and 28 MB of output to parse, and every document gains a new way to end uncached. Level watermarks need another sign anyway.
3. **No call, geometry estimated from the fragments.** Free, but word ends and the direction of single words would be guessed; not enough for the tables of `9Bb`.

The owner chose 1. The list of pages that get the call can grow later (`9Bc` may add pages with a suspected watermark).

## Design

### Which pages get the call

A page needs the word boxes when it holds a fragment without width that is visible text (not empty after trimming), stands inside the page, is taller than `MAX_UNREADABLE_HEIGHT`, and is not repeated margin furniture. Repeated margin furniture, for this purpose only: the same text at the same `left` and `top` on at least three pages of the document, in the outer tenth of the page width. A new `@internal` class of `PdfReader\Layout` decides it from the fragments of all pages.

### The call

`PopplerPdfTextExtractor::extractLayout` hands the layout reader a second callback beside the one for the drawn rules: page numbers in, word boxes per page or a shortfall out. No public interface changes.

- `pdftotext -bbox-layout -f A -l B` on the temporary file of the layout step, limits of `pdftotext` (8 MB, its time limit within the budget).
- Needed pages are grouped into ranges: neighbours and pages a few pages apart share a call, a range has a bounded number of pages (the builder fixes both numbers from the cost above; a range of 40 pages is about 2.5 MB).
- A range over the output limit is halved down to single pages. A single page over the limit has no word boxes; that is the same on every reading.
- A call that fails or runs out of time is a shortfall: the document is delivered as today (rotated fragments dropped and listed), the problem is reported, and the document is not cached, as with the drawn rules (`RulesShortfall`).

### Reading the answer

A new `@internal` reader turns the XHTML into pages of lines of words, boxes in pixels (× 1.5). Blocks and flows are ignored. Damaged XHTML is a shortfall of its pages, never an exception out of the conversion.

### Rotated or not

With the word boxes of a page:

- A fragment without width whose start lies in a line that runs up or down is rotated. The line's direction comes from its word order, for a line of one word from the place of the fragment's start and base line in the box.
- A fragment without width that lies in an upright word (its `top` at the upper edge) is upright and goes through the other rules of the reader: the specks are dropped as unreadably small, the stroke of TeX is read as `pdftotext` reads it (part 10 decides about characters).
- A fragment without width in a rotated line but in none of its words is text that `pdftotext` lost (the ligature); it is kept as a word of that line, placed by its start.
- A fragment without width in no line and outside the page is outside the page (the facing page of `gav-personalverleih`); any other stays `rotated` without geometry.

Without word boxes (furniture pages, a shortfall): a fragment without width, or with a negative one, is `rotated`, as today.

A fragment with a width is not rotated, with one exception (see "Decided during the build"). One far too narrow for its letters, below a share between the measured 0.056 and 0.12 of height times letters, is squeezed text (the glyph name of an icon) and removed rightly, with a new reason. The plan's first task measures the 9 private and 8 bs-docs false detections and the 60 of `un-ar` against that bound before it is fixed.

### What the layout holds

New and `@internal` in `PdfReader\Layout`: a rotated word (text, box, direction, index of its line on the page, and the style of its fragment: font size, bold, italic; null when no fragment covers it) and a direction (quarter turn left, quarter turn right). `PdfLayout` carries the rotated words per page; `StructureDraft` hands them on unread. The text of a word is that of `pdftotext`.

The list of removed text names rotated text of a page with word boxes line by line (the words of a line joined by a space), reason `rotated`; elsewhere fragment by fragment as today.

### Corpus tool

`fetch` records the raw answer per page beside `layout.xml`, for every page with a fragment without width (a superset that does not depend on the rule of a git state; `bl-afp` about 17 MB). An old store gets the files by one more `fetch`. `RecordedPdfTextExtractor`, the worker of `run` and `tools/render-corpus.php` pass them to the reader; a state without `9Ba` ignores them. A page that was not recorded is a shortfall.

### Versions

Standard profile version 35, `CacheKey::FORMAT_VERSION` 42. Public API unchanged; everything new is `@internal`.

## Proof

- Test first. Fixtures of real public pages: `w9` p1 (counter-clockwise, a bold blank fragment between words), `zp-lebenslauf` p3 (clockwise, the lost ligature), `bl-afp-2027-2030` p137 (specks, a tab drawn twice, turned column heads), `de-kindergeld-form` p1 (a fragment that starts with a space), `awesome-coverletter` p1, `de-skript-ulm` (the stroke), `bverfg` ("I.I."), a line of one word in each direction. Unit tests for the ranges, the halving, each shortfall and the uncached document.
- The private sideways pages are checked by numbers only (words with box, direction and style per page); nothing of them enters this repository.
- `bin/corpus run develop HEAD` on 8, 65, 5 and 166 documents; every difference is read beside its page. Expected: the false detections enter the text, nothing else changes in the documents.
- `bin/corpus losses`: the `not-rotated` rows; the seven rows with labels cut into pieces (bl-afp p18, p20, bs-budget p32, zp-lebenslauf p3, arxiv-resnet p1, 26.0939.01 p17, p18) are looked at on the page again and rewritten, never from the new measure.
- A script check on the four corpora: share of rotated words with a style, pages with a shortfall, time of the calls per document.
- `composer check` green.

## Settled after the builder check (calls of the design session, 2026-12-23)

- **What a rotated line is.** A line of several words that run up or down is rotated by its word order alone, also when no fragment lies in it (style null). A line of one word is rotated only when a fragment without width confirms it; without one it is not in the layout as rotated text.
- **Style of a word no fragment covers.** It takes the style of the nearest fragment of its line; null only when its line has none.
- **The early measure is a gate.** On the six sideways pages every word that `pdftotext` reports in a rotated line must have its box and direction, and at least 95 % a style. Below that, improving the matching is part of `9Ba` (for example a fragment that runs across two cells gives its style to both lines), not left to `9Bb`.
- **A shortfall is per page**, unlike the drawn rules: the pages that were read keep their word boxes, a page without them is read as today. A call that failed or ran out of time leaves the document uncached; a single page over the output limit, damaged XHTML and (in the corpus tool) a page that was not recorded are the same on every reading: reported, and the document is cached.
- **The bound of squeezed text has a stop condition.** If a false detection that is no glyph name falls below the bound, or one with a width turns out to be truly rotated, the task stops and the owner decides; no second sign is invented on the way.

## Decided during the build (2026-12-23)

- **A fragment with a width can be rotated (decided by the owner).** On the six sideways pages of `gav-personalverleih` `pdftohtml` delivers the two header lines as one fragment of 89 characters with a width of 18 px at a height of 18 px: the way from the base line of the first line to that of the second. A fragment that is far too narrow for its letters (below the bound of squeezed text) and starts in a line of several words that runs up or down is rotated; it gives its style to every line of that direction whose base line it crosses. It never confirms a line of one word. In the four stores this concerns these six fragments only.
- **The bound of squeezed text is 0.08** of height times letters. Measured: the rotated double lines 0.011, glyph names 0.035 to 0.056, upright text from 0.119 on (`un-ar`, out of scope, from 0.081 on). Pieces of labels set at a slant (0.122 to 0.136 on `26.0939.01` pp. 17 and 18) are above it and are read like the other slanted labels of that map today; `9Bc` decides about slanted text.
- **Squeezed text needs the word boxes.** Only they tell a glyph name from a rotated double line. A page with a fragment that is far too narrow therefore gets the call too (one public document), and without word boxes such a fragment is listed as `rotated`, as today, never as removed rightly. The final sign: the whole width of the fragment lies in an upright word, and the box of that word lies within the height of the fragment (1 px tolerance); every other such fragment on the page stays `rotated`.
- **A line of several words** that runs up or down is rotated when its words share the two edges of the line, or when a fragment confirms it. Word order alone also took a street name set at a slant and would take an operator over its limits.
- **An upright sign without a width is read only when it holds a letter, a digit or a combining mark.** The section "Measured" names only the specks and the stroke of TeX as upright fragments without a width; `26.5293.01` p1 (bs-docs) has two more, each a "_" of normal height that the page does not show (one inside "Chemikalien"). Such a sign stays out and is listed as `unreadably-small`; the stroke "6" is still read. Only a width of exactly 0 can be upright: a fragment with a negative width stays `rotated`, also where it starts in an upright word.

## Left to the builder

Names of the classes, the numbers of the ranges, the tolerances of the matching (start within the line box by about 1 px across and 0.15 of the height along), the name of the new removal reason, the file names of the recording.

## Risks

- The matching of word and fragment is measured roughly; the hit rate on the sideways pages is the number `9Bb` depends on, so the plan measures it early.
- poppler 20.11 may cut words or lines differently; checked at the release, one page agrees today.
- A page with rotated furniture and one other rotated label gets the call for the whole page; the furniture then has geometry too, which is harmless.
