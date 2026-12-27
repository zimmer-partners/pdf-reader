# Step 9Fb: the measure before the design (2026-12-27)

`develop` at `fdec263`, poppler 26.10, the readings of the last corpus run (`HEAD-7e8a6f2`, the state of `9Fa`). No code changed. The points this measure answers: `9Fb` of part 9 in `docs/open-points.md`. The design is not written yet: three decisions are the owner's ("Decisions the design needs").

## What was measured

- The 247 documents of the four stores. 912 pages carry an entry of the image list, 874 an image the drawing places; 192 pages have a figure hint today (391 figures counted).
- A rebuild of today's rule (`FigureFilter` of `9Fa`) outside the library gives the hints of the snapshots on all 192 pages. It gives 18 hints more on pages that have none: 12 pages read as scans (`22.0834.02` pp. 18 to 29) and 6 pages of three private documents on the plain text path.
- **A reference by eye.** Every page with a pixel image of half an inch or more that is not on three pages or more of its document, and that the library did not read as a scan with a text layer: 344 pages of 129 documents (140 more pages are such scans and were left out). Four readers (Fable, high) looked at each page with the images drawn in and wrote, per group of images that touch, what it is (`photo`, `map`, `chart`, `screenshot`, `text-picture`, `scan-page`, `signature`, `logo`, `stamp`, `decoration`, `background`, `icon`, `part`) and how many separate pictures it holds, and per page the number of pictures a reader sees. 657 rows; 204 pages show a picture, 364 pictures in all.
- The reference of the public stores lies in `docs/session-notes/2026-12-27-part-9fb-figure-reference/` (`library.tsv` 58 pages, `general.tsv` 104, `bs-docs.tsv` 181; the one private page is 0 figures and stays out). A group (`g1`, `g2`, ...) is a set of placed images whose visible boxes lie within 6 pt of each other, with its box in points; `u1`, ... are images of the list that the drawing does not place.
- **Limits of the reference.** One reader per page, no second reading yet; the session looked at about 30 of the pages itself and found no verdict to change. 61 rows carry `unsure:`. The count is what a reader sees: four photographs that touch count 4, two panels inside one image may count 1 or 2. The same document stands in two stores twice (`gr-26.0720.01-bvb-gb` and `26.0720.01`, `gr-23.5237.03-synopse` and `23.5237.03`).

## Starting figures (today against the reference, 344 pages)

| | pages |
| --- | --: |
| count right | 284 |
| a hint where there is a picture, none where there is none | 312 |
| a picture and no figure hint | 22 |
| a figure hint and no picture | 10 |
| counts too many | 21 |
| counts too few | 7 |

What the 60 wrong pages are:

- **No hint for a picture that fills its page (16 pages):** the title photographs of `bl-afp-2027-2030` (pp. 11, 129, 131, 149, 193, 241, 291, 331, 389, 397), of `gr-26.0720.01-bvb-gb` p4 (twice, it stands in two stores), `ch-efk-whistleblowing` pp. 1 and 5, `rpi4-brief` p6, and the plan of `26.0555.01` p22. The rule takes an image that covers 90 % of its page for a scanned page.
- **Pieces counted one by one (17 pages):** `newsletter-nhcf` pp. 1, 3 to 9 (6 to 11 for one photograph), the maps of `25.2044.01` pp. 6, 9, 12 and `26.0555.01` pp. 8, 12 (2 for 1), the tables set as pictures of `bs-fkom-budget-2027` pp. 70 and 71, the covers of `bl-afp-2027-2030` pp. 1 and 446 (three layers of one photograph).
- **Soft shadows and other decoration counted (7 pages of `slides-cs231n`):** pp. 3, 4, 14, 19, 21, 33, 36. The shadows of drawn shapes are images of an inch or more.
- **Too small or cut out (6 pages):** the sketches of `de-skript-ulm` pp. 42 to 44 (cut out of a scan), seven pictures of 0.8 by 1.0 inches on `bl-afp-2027-2030` p3, `ch-hochdorf-hy23` p6, the map in ten strips of `25.2044.01` p20 (it has a graphic hint, see below).
- **Signatures, logos, a background (6 pages):** `26.5331.01` p1 (the oversized sheet), `ag-zofingen-er` p33 (two signatures side by side, 3.3 by 1.2 inches), the logos of `26.0645.01` pp. 37 and 41, `slides-cs231n` pp. 1 and 22.
- **A picture that is only part of a drawn graphic (1 page):** `26.0645.01` p19, the tinted panel behind an organigram.
- **More pictures than images (7 pages):** several pictures inside one image or touching (`slides-cs231n` pp. 13, 17, 20, 31, 40, `arxiv-attention` p4, `plos-one` p3). No rule on the drawing can count these.

## What was not known before

1. **One picture gets two hints.** `SvgDrawingReader` joins an image with the drawn shapes near it into a region, and `VectorFigureStage` gives the region a graphic hint; `FigureHintInserter` counts the image again. `25.2044.01` p6 reads "1 Grafik" and "2 Abbildungen" for one map; so do pp. 9 and 21, `26.0555.01` p6, `25.0711.01` pp. 17 and 19, `ch-hochdorf-hy23` p1, `bl-afp-2027-2030` p1 and eight slides. 26 pages carry both hints; 37 of the 279 groups a size rule would count lie inside a region with drawn shapes. The map of `25.2044.01` p20 is not without a hint, as the open point said: it has the graphic hint of its region.
2. **A page with a large photograph may have no drawing.** `newsletter-nhcf` p6, `plos-one` p3, `rpi4-brief` pp. 2 and 6 and `zp-lebenslauf` p1 have none (the limits of the recorder: 16 MB, 5 s per page; the converter has the same limits). Their pictures are known from the list alone. A rule on the drawing needs the rule of today beside it.
3. **Images the drawing holds but the reader does not place.** 538 images stand inside a group of the definitions that the page places as a whole: 535 are the shadows of `slides-cs231n`, each under a soft mask. With their places known, the shadows of a drawn shape lie inside its graphic region. The full-page photographs of `bl-afp-2027-2030` pp. 149, 331 and 397 are drawn through a blending group (a filter) and are not placed either; the list gives them with the size of the page.
4. **What covers a page.** 386 pages have a group of images that covers 90 % of the page. 122 are scans the library reads through their text layer; 235 are one background on every page (`jorf-20230930-p000`). Of the other 29 the readers call 17 a picture (0 to 247 characters of text on it; the collage of `slides-cs231n` p39 has 700 in 41 pieces of text), 4 a background or scan under visible running text (`de-karlsruhe-ns` p1, `jorf-20230930-p000` p1, `rsm-ifrs-sme-ar` p2, `26.5293.01` p1: 604 to 3,524 characters in 26 to 54 pieces), 3 cover art (`bs-budget-2027` pp. 1 and 368, `rsm-ifrs-sme-ar` p1), 4 pages of a scanned document whose text layer is noise (`vd-payerne-pv`), one an empty scanned page.
5. **The inch holds.** The smaller side of the 181 signatures: 175 under 0.8 inches, 3 between 0.8 and 0.9, 3 over an inch. Of the 292 pictures: 10 under an inch (8 of them between 0.8 and 0.9), 282 over. The bound of one inch (`FigureFilter::MIN_PRINTED_INCHES`) was never measured; it lies where the two meet.
6. **No sign tells pieces from neighbours.** The four photographs of `gr-26.0720.01-bvb-gb` p12 are placed at one resolution and overlap by a point, as the pieces of one photograph do. Text on a picture decides nothing outside the pages of point 4: 269 of 314 groups of an inch carry none, and the 45 that do are photographs with a title or caption on them.
7. **Stencils and inline images change nothing.** All 19 stencils of an inch stand on pages read as scans. 25,483 inline images (`bs-budget-2027`, pictograms) are not in the list the library reads; none is an inch.
8. **A page that is an image without a text layer** is named nowhere: the library reads nothing there and says nothing. Outside the documents that are scans throughout, the corpora hold one such page, and it is empty (`ocr-pricelist-1919` p2).

## What a rule on the drawing would do (tried outside the library, against the reference)

| rule | count right | presence right | picture without hint | hint without picture | too many |
| --- | --: | --: | --: | --: | --: |
| today | 284 | 312 | 22 | 10 | 31 |
| images that touch are one picture, measured by its visible part; a picture that covers its page is none | 292 | 309 | 24 | 11 | 17 |
| a picture that covers its page counts unless more than 12 pieces of text stand on it | 304 | 322 | 6 | 16 | 22 |
| images on three pages or more leave before the joining | 306 | 324 | 4 | 16 | 22 |
| the images inside placed groups are known | 305 | 324 | 4 | 16 | 21 |
| a picture inside a region that has a graphic hint is not counted again | 300 | 329 | 4 | 11 | 13 |

"Presence right" counts a page as right when its picture has a hint of either kind. The last row counts fewer pages exactly right because a picture inside a graphic leaves the figure count on purpose.

Still wrong with the last row, and why:

- Collages count 1: `gr-26.0720.01-bvb-gb` p12 (4 photographs), `slides-cs231n` pp. 2 (12), 16 (6), 27, 35, 40, `25.0711.01` p29, `26.5365.02` p8.
- Hint without a picture (11): cover art that fills the page (`bs-budget-2027` pp. 1 and 368, `rsm-ifrs-sme-ar` p1, one private page), the empty scanned page of `ocr-pricelist-1919` p2, the signatures of `26.5331.01` p1 and `ag-zofingen-er` p33, the logos of `26.0645.01` pp. 37 and 41 and `slides-cs231n` p1, the backdrop of `slides-cs231n` p22.
- Picture without a hint (4): `newsletter-nhcf` p1 and `slides-cs231n` p39 (a picture that covers the page with 16 and 41 pieces of text on it), `bl-afp-2027-2030` p3 and `ch-hochdorf-hy23` p6 (under an inch).
- `newsletter-nhcf` p6 counts 11 for 7: no drawing, so the rule of today.

The figures come from throwaway scripts on the recorded poppler output. "Pieces of text" are the fragments of pdftohtml, not the lines of the layout; the scripts took a region for accepted when its page has a graphic hint. The build measures again with the library itself.

## Decisions the design needs (the owner's)

1. Whether images that touch count as one figure, although a collage of four photographs then reads "1 Abbildung".
2. Whether a picture that fills its page gets a hint (today none does), and what keeps the background of a page of text out.
3. Which hint a picture inside a drawn graphic gets, now that it has two.

## Left open

The points are in `docs/open-points.md`, group `9Fb`.
