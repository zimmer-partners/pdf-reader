# Sources of the fixtures

All real fixtures are recorded from public documents of the Grosser Rat Basel-Stadt (https://grosserrat.bs.ch); the document number is in the file name. They were recorded for the web view of bs-docs and moved here with the code. Layout files are the output of `pdftohtml -xml -i -stdout`, drawings of `pdftocairo -svg` (glyphs removed with the recorder of bs-docs), image lists of `pdfimages -list`.

| File | What it is |
| --- | --- |
| `layout/motion-23.5123.01.xml` | layout of the motion 23.5123.01 (2 pages) |
| `layout/ratschlag-25.0711.01-pages-1-6.xml` | layout of pages 1 to 6 of the Ratschlag 25.0711.01 |
| `layout/anfrage-24.5111.02-pages-1-2.xml` | layout of pages 1 and 2 of the Anfrage 24.5111.02 |
| `layout/anfrage-26.5151.02-pages-1-3.xml` | layout of pages 1 to 3 of the Anfrage 26.5151.02 |
| `layout/anzug-26.5405.01.xml`, `layout/anzug-26.5406.01.xml` | layouts of the Anzüge 26.5405.01 and 26.5406.01 |
| `layout/interpellation-26.5439.01.xml` | layout of the Interpellation 26.5439.01 |
| `layout/ratschlag-25.0711.01-pages-11-12.xml` | layout of pages 11 and 12 of the Ratschlag 25.0711.01 |
| `text/motion-23.5123.01.txt`, `text/schr-26.5413.02.txt`, `text/beschluss-1999.txt` | raw output of `pdftotext` for short documents (motion 23.5123.01, Schriftliche Anfrage 26.5413.02, a Beschluss of 1999) |
| `svg/anfrage-24.5111.02-page-2.svg` | drawing of page 2 of the Anfrage 24.5111.02 |
| `svg/ratschlag-25.0711.01-page-11.svg`, `svg/ratschlag-25.0711.01-page-12.svg` | drawings of pages 11 and 12 of the Ratschlag 25.0711.01 |
| `svg/planning-report-page-52-column-rule.svg` | drawing of page 52 of a planning report; its document number was not recorded when the fixture was made (bs-docs commit 6435e7b) |
| `svg/gr-24.1692.01-page-17.svg`, `svg/gr-24.1692.01-page-29.svg` | drawings of pages 17 and 29 of the Ratschlag 24.1692.01 (grosserrat.bs.ch), two boxes "Gesetz ... \| neu" with a border around every cell; poppler 26.10 |
| `svg/gr-23.5237.03-synopse-page-11.svg` | drawing of page 11 of the synopsis 23.5237.03, a table of two columns with rules |
| `layout/columns/zp-lebenslauf-p4.xml`, `svg/zp-lebenslauf-page-4.svg` | page 4 (projects in two columns) of the CV of the author (zimmer.partners), the current PDF with its drawing: the counter case of a ruled grid; poppler 26.10 |
| `images/anfrage-24.5111.02-list.txt`, `images/ratschlag-25.0711.01-list.txt` | image lists of those two documents |
| `corpus/worker-motion-23.5123.01.txt` | expected output of `bin/corpus-structure` for the layout `layout/motion-23.5123.01.xml` (one line per block); recorded with the worker itself and checked by reading it against the motion |
| `pdf/motion-23.5123.01.pdf` | the motion 23.5123.01 itself (2 pages) |
| `pdf/w9-page-1.pdf` | page 1 of Form W-9 (Rev. March 2024) of the IRS (https://www.irs.gov/pub/irs-pdf/fw9.pdf), `w9` in `tests/Corpus/general/manifest.tsv`, cut out with `pdfseparate`: a side label that runs from the bottom up beside upright text |
| `pdf/vector-boxes.pdf` | **artificial**: a hand-written minimal PDF with two pages of drawn boxes, made for the vector graphics tests (bs-docs commit 882ec00); not a real document |

The text files are the raw output of pdftotext and belong to the tests of the pdftotext fallback (TextReflower).

## Layout pages of the column analysis (`layout/columns/`)

Single pages cut out of the recorded `pdftohtml -xml` layouts of the corpus (`tests/Corpus/manifest.tsv`; document id and PDF page in the file name `<document id>-p<page>.xml`, the `fontspec` elements of the pages before it are kept). Poppler 26.10. The documents are public.

| File | Source and what it shows |
| --- | --- |
| `layout/columns/zp-lebenslauf-p2.xml`, `-p3.xml` | CV of the author (zimmer.partners), pages 2 (career in two columns) and 3 (loose layout with bar charts); cuts of the earlier version of the PDF (SHA-256 0b270e1c...), before the white version stamp and page number were added on pages 1 and 2 (page 3 is unchanged) |
| `layout/columns/gr-26.0720.01-bvb-gb-p5.xml`, `-p6.xml`, `-p10.xml` | annual report of the Basler Verkehrs-Betriebe to the Grosser Rat (grosserrat.bs.ch, 26.0720.01), double-page spreads: page 5 (key figures and editorial), 6 (interview in two columns on both pages), 10 (two tables) |
| `layout/columns/gr-23.5237.03-synopse-p25.xml` | synopsis 23.5237.03 of the Grosser Rat, page 25 (two columns read row by row, a table) |
| `layout/columns/gr-23.5237.03-synopse-p11.xml` | same document, page 11 (text above, then a table of two columns whose rows are aligned; only the fonts the page uses are kept) |
| `layout/columns/gr-23.5237.03-synopse-p36.xml` | same document, page 36 (synopsis of three columns whose left column is empty on the page; only the fonts the page uses are kept) |
| `layout/columns/gr-23.5237.03-synopse-p26.xml`, `-p34.xml` | same document, pages 26 (a list a) to e) in the left column, the right column empty) and 34 (three columns; a centred "unverändert" shifts the top of the line of its row); only the fonts the page uses are kept |
| `layout/columns/gr-23.5237.03-synopse-p37.xml`, `-p39.xml` | same document, pages 37 (a cell with several paragraphs, an empty left column) and 39 (the title row of the table lies outside the band of text cells); only the fonts the page uses are kept |
| `layout/columns/gr-26.0645.01-p45.xml`, `-p46.xml` | same document, pages 45 and 46 (the German and French text side by side in two columns; the region of text cells begins and ends inside a paragraph on p. 45 and is preceded by a two-run line that is no title on p. 46); only the fonts the page uses are kept |
| `layout/columns/gr-26.0645.01-p28.xml` | Leistungsauftrag IKRB of the Grosser Rat (grosserrat.bs.ch, 26.0645.01, https://grosserrat.bs.ch/dokumente/100412/000000412600.pdf), page 28: a form of labels and values with a bullet list in one value; only the fonts the page uses are kept |
| `layout/columns/gr-24.1692.01-p17.xml`, `-p29.xml` | Ratschlag 24.1692.01 of the Grosser Rat (grosserrat.bs.ch), pages 17 and 29: a box "Gesetz ... \| neu" with a border around every cell, the cells of the two columns abutting; only the fonts the page uses are kept, the link texts outside the page and the outline are cut |
| `layout/columns/bs-budget-2027-p103.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 103 (tables of the income statement) |
| `layout/columns/bl-afp-2027-2030-p154.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, page 154 (table of indicators) |
| `layout/columns/bl-afp-2027-2030-p405.xml` | same document, page 405 (landscape A4, 1262 x 892 px, a table of expenditure approvals with amounts; the document has 409 portrait pages) |
| `layout/columns/bl-afp-2027-2030-p406.xml` | same document, page 406 (landscape, a ruled table of expenditure approvals in 13 columns, amounts and empty year columns; the column analysis finds no band) |
| `svg/bl-afp-2027-2030-page-406.svg` | drawing of page 406 of the same document (the drawn grid of the table above); the glyphs are removed; poppler 26.10 |
| `svg/bl-afp-2027-2030-page-405.svg` | drawing of page 405 of the same document (the grid of the table of `layout/columns/bl-afp-2027-2030-p405.xml`, texts written over two cells such as "2022-1898 BL digital+ AB 2"); the glyphs are removed; poppler 26.10 |
| `layout/columns/bl-afp-2027-2030-p8.xml` | same document, page 8 (portrait; three ruled tables of the budget summary with 9 columns of amounts, two header lines each) |
| `svg/bl-afp-2027-2030-page-8.svg` | drawing of page 8 of the same document (the three grids of the tables above, text drawn as outlines stays as paths); the glyphs are removed; poppler 26.10 |
| `layout/columns/bs-budget-2027-p337.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 337 (investment table: id, name, status, date and four amounts per row) |
| `layout/columns/bs-fkom-budget-2027-p7.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), page 7 (one large table) |
| `layout/columns/bs-fkom-budget-2027-p43.xml` | same document, page 43 (two boxed tables of amounts one above the other, a blank of a few pixels between them) |
| `svg/bs-fkom-budget-2027-page-43.svg` | drawing of page 43 of the same document (the boxes of the two tables above); the glyphs are removed; poppler 26.10 |
| `svg/bs-fkom-budget-2027-page-9.svg` | drawing of page 9 of the same document (https://grosserrat.bs.ch/dokumente/100413/000000413995.pdf; the grids of the largest increases and decreases, signed amounts beside their labels); the layout of the page is in `layout/frames/bs-fkom-budget-2027-p8-p14.xml` (`Structure/BackgroundRegionsRealPagesTest.php`); the glyphs are removed, the rules and graphics read from it are those of the recorded drawing (poppler 26.10) |
| `layout/columns/efd-oecd-qa-2023-04-p1.xml` | questions and answers of the Swiss Federal Finance Department on the OECD tax project (admin.ch), page 1 (one column) |
| `layout/columns/gr-25.2044.01-p11.xml` | 25.2044.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412290.pdf), page 11: a caption beside a box of text, a short region without recurring edges |
| `layout/columns/bl-afp-2027-2030-p160.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, page 160: a table of projects (name, year, status marks) without rules |
| `layout/columns/gr-26.5225.02-p2.xml`, `-p5.xml`, `svg/gr-26.5225.02-page-2.svg`, `-page-5.svg` | 26.5225.02 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413102.pdf), pages 2 and 5: ruled tables with a narrow column, texts of two cells written as one fragment; the glyphs are removed from the drawings; poppler 26.10 |
| `layout/columns/gr-25.0711.01-p18.xml`, `svg/gr-25.0711.01-page-18.svg` | 25.0711.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100410/000000410143.pdf), page 18: drawn boxes of two columns of paragraphs and lists; the glyphs and images are removed from the drawing; poppler 26.10 |
| `layout/columns/gr-24.1391.01-p8.xml`, `svg/gr-24.1391.01-page-8.svg` | 24.1391.01 of the Grosser Rat (grosserrat.bs.ch), page 8: a ruled table with a head row on a dark band and two tinted rows; the tints are filled rectangles, two regions of 14 and 20 shapes; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/newsletter-nhcf-p8.xml`, `svg/newsletter-nhcf-page-8.svg` | newsletter "PURPOSE" fall/winter 2024 of the New Hampshire Charitable Foundation (https://www.nhcf.org/wp-content/uploads/2024/12/PURPOSE-fall-winter-2024-Final.pdf; `newsletter-nhcf` in `tests/Corpus/general/manifest.tsv`), page 8: headline, deck and caption on a photograph, one region of 10 background shapes (7 images, 3 panels); only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/bl-afp-2027-2030-p76.xml`, `svg/bl-afp-2027-2030-page-76.svg` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, page 76: a bar chart of nothing but rectangles, its labels beside the bars; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/gr-23.5237.03-synopse-p24.xml`, `svg/gr-23.5237.03-synopse-page-24.svg` | synopsis 23.5237.03 of the Grosser Rat, page 24: a ruled table of two columns with tinted cells, each drawn twice; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/gr-26.0720.01-bvb-gb-p18.xml`, `svg/gr-26.0720.01-bvb-gb-page-18.svg` | annual report of the Basler Verkehrs-Betriebe to the Grosser Rat (grosserrat.bs.ch, 26.0720.01), page 18 (a double-page spread): running text and ruled tables on a tinted page with a photograph, one region of 4 background shapes whose rules join nothing that did not lie together anyway; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/bs-budget-2027-p17.xml`, `svg/bs-budget-2027-page-17.svg` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 17: a table of amounts with a tinted head band and a tinted column, one region of 11 background shapes that hang together through a rule; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/ch-efk-whistleblowing-p1.xml`, `svg/ch-efk-whistleblowing-page-1.svg` | "Korruptionsprävention und Whistleblowing" of the Swiss Federal Audit Office (https://www.efk.admin.ch/wp-content/uploads/publikationen/wb/epa_korruptionspraevention-und-whistleblowing.pdf; `ch-efk-whistleblowing` in `tests/Corpus/general/manifest.tsv`), page 1: the title on panels over a photograph, one region of 3 images and one filled panel of 311 by 57 pt; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/ch-sz-stipendium-form-p3.xml`, `svg/ch-sz-stipendium-form-page-3.svg` | application for a scholarship of the canton Schwyz (https://www.sz.ch/public/upload/assets/93379/Antrag_fuer_ein_Stipendium_Studiendarlehen.pdf?fp=1; `ch-sz-stipendium-form` in `tests/Corpus/general/manifest.tsv`), page 3: a form with drawn fields, one region of 109 shapes without backgrounds; only the fonts the page uses are kept; the glyphs and the image data are removed from the drawing; poppler 26.10 |
| `layout/columns/made-up-organigram-tree.xml`, `svg/made-up-organigram-tree.svg` | made up for step `9E` (`docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md`, appendix), no document; recorded with poppler 26.10, the glyphs and the image data are removed from the drawing: an organigram of seven filled boxes as a tree, joined by six connectors, between two paragraphs |
| `layout/columns/made-up-organigram-rows.xml`, `svg/made-up-organigram-rows.svg` | made up for step `9E` (`docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md`, appendix), no document; recorded with poppler 26.10, the glyphs and the image data are removed from the drawing: an organigram of ten filled boxes in rows and columns, joined by nine connectors, between two paragraphs |
| `layout/columns/made-up-plan-with-marks.xml`, `svg/made-up-plan-with-marks.svg` | made up for step `9E` (`docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md`, appendix), no document; recorded with poppler 26.10, the glyphs and the image data are removed from the drawing: an image of 420 by 260 pt with six labels and three filled squares of 6 pt on it, between two paragraphs |
| `layout/columns/zh-budgetentwurf-2027-p1.xml` | Budgetentwurf 2027 of the canton Zurich (zh.ch), page 1: a table of amounts with a space as thousands separator, cells of neighbouring columns written as one text with two spaces between them, and texts drawn twice in one place |

## Pages of the right margin of tables (`layout/margins/`)

Whole pages of the recorded `pdftohtml -xml -i` layouts of the corpus (`tests/Corpus/manifest.tsv`), cut by page with the fonts they use; the links are removed. Poppler 26.10. The documents are public.

| File | Source and what it shows |
| --- | --- |
| `layout/margins/bs-budget-2027-p47-p49.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), pages 47 and 49: tables with footnote references right of the rows and the tab "PD" of the department in the right margin of both pages, drawn twice |
| `layout/margins/bs-budget-2027-p126.xml` | same document, page 126: a table of indicators whose last columns stand right of the edge where most rows of the region end |
| `layout/margins/gr-26.0720.01-bvb-gb-p5-p6-p11.xml` | annual report of the Basler Verkehrs-Betriebe (grosserrat.bs.ch, 26.0720.01), pages 5, 6 and 11 (spreads): page numbers of the table of contents at the right edge and tram line numbers at the left edge, each at its own place |
| `layout/margins/bs-budget-2027-p219.xml` | same document as `bs-budget-2027-p307.xml`, page 219: footnote marks beside values inside the table |
| `layout/margins/bs-budget-2027-p307.xml` | same document, page 307: two tables in shaded boxes (the boxes are those SvgDrawingReader finds in the drawing of the page) |
| `layout/margins/bl-afp-2027-2030-p234.xml` | same document, page 234: footnote references in the column "B" that repeat (1, 2, 2, 1) |
| `layout/margins/bl-afp-2027-2030-p356.xml` | same document, page 356: footnote references set as large as the text, in a narrow column "B" right of the values |
| `layout/margins/bl-afp-2027-2030-p403.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, page 403 (landscape): a table of participations whose last columns are filled in few rows |

## Layout pages of the page number analysis (`layout/pages/`)

Runs of pages cut out of the recorded `pdftohtml -xml` layouts of the corpus (`tests/Corpus/manifest.tsv`; document id and the PDF pages in the file name `<document id>-p<first>-p<last>.xml`). Only the text fragments in the header and footer zone (the top and bottom 12 % of the page height, as the analysis reads them) are kept, with the `fontspec` elements they use and the page elements as they are; the body text is cut away to keep the files small. Poppler 26.10. The documents are public.

| File | Source and what it shows |
| --- | --- |
| `layout/pages/bs-budget-2027-p1-p16.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), pages 1 to 16: the printed number is the PDF page minus 2, in the header, on alternating sides; pages 1 to 3 and 8 to 10 print no number |
| `layout/pages/bs-fkom-budget-2027-p70-p76.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), pages 70 to 76: `Seite n/72` ends on page 72, then a second report restarts with `Seite1/10` (no space after the word) |
| `layout/pages/efd-oecd-qa-2023-04-p1-p5.xml` | questions and answers of the Swiss Federal Finance Department on the OECD tax project (admin.ch), pages 1 to 5: `n/5` in the footer, `25.00%` in the header of page 3 |
| `layout/pages/gr-26.0720.01-bvb-gb-p1-p14.xml`, `-p26-p38.xml` | annual report of the Basler Verkehrs-Betriebe (grosserrat.bs.ch, 26.0720.01), merged from a letter (`Seite n/3`), a report of double-page spreads (numbers in the header of each half; page 5 prints only the right number, page 12 none) and a letter (`Seite n/8`); pages 4 and 30 are empty |
| `layout/pages/bl-afp-2027-2030-p148-p156.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, pages 148 to 156: numbers in the footer on alternating sides (page 149 prints none), `SEITE n` of the chapter in the header, table cells in both zones |
| `layout/pages/gr-23.5237.03-synopse-p30-p38.xml` | synopsis 23.5237.03 of the Grosser Rat, pages 30 to 38: `Seite n/44` up to page 33, a landscape page with a bare `34` on the left, then landscape pages with `- n -` in the header (a form the conventions do not know) |
| `layout/pages/zh-budgetentwurf-2027-p1-p6.xml` | budget draft 2027 of the canton Zürich (zh.ch), pages 1 to 6: every page carries two page numbers (of two printed pages laid on top of each other), so the page numbering scheme reads the number that is drawn last on each page as the visible one (the covered one is kept as a covered mark) |
| `layout/pages/zp-lebenslauf-p1-p4.xml` | CV of the author (zimmer.partners), pages 1 to 4: a document without page numbers; a cut of the earlier version of the PDF (SHA-256 0b270e1c...), the current PDF has a white version stamp and number on pages 1 and 2 only |

## Whole pages of the text frame analysis (`layout/frames/`)

Runs of whole pages (all text fragments, nothing cut away) of the recorded `pdftohtml -xml -i` layouts of the corpus (`tests/Corpus/manifest.tsv`; document id and the PDF pages in the file name `<document id>-p<first>-p<last>.xml`). Poppler 26.10. The documents are public.

| File | Source and what it shows |
| --- | --- |
| `layout/frames/efd-oecd-qa-2023-04-p1-p5.xml` | questions and answers of the Swiss Federal Finance Department on the OECD tax project (admin.ch), pages 1 to 5: a title page whose title block stands inside the text, one column of text, `n/5` in the footer, a page with a chart and little text |
| `layout/frames/bs-fkom-budget-2027-p8-p14.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), pages 8 to 14: a running header 70 px above the text, `Seite n/72` in the footer, a page that starts with a heading and a table, pages with tables and charts |
| `layout/frames/gr-26.0720.01-bvb-gb-p34-p38.xml` | annual report of the Basler Verkehrs-Betriebe (grosserrat.bs.ch, 26.0720.01), pages 34 to 38 (a letter of eight pages): a running header, `Seite n/8` in the footer, page 37 with a footnote in a small size 140 px below the last text and 50 px above the footer |
| `layout/frames/gr-26.0720.01-bvb-gb-p8-p12.xml` | same document, pages 8 to 12 (double-page spreads of 1785 px width): a large page number in the header, tables, page 11 with two footnotes in a small size under a table |
| `layout/frames/gr-26.0720.01-bvb-gb-p23-p27.xml` | same document, pages 23 to 27 (spreads of 1785 px width): page 25 with a table and five notes under it in a small size, the first at 61 % of the page height (72 KB) |
| `layout/frames/gr-26.5151.02-p4-p8.xml` | written question of the Grosser Rat (grosserrat.bs.ch, 26.5151.02), pages 4 to 8: page 7 with footnote 9 whose last line is only the number "37" (a page cited in the footnote, no page number) |
| `layout/frames/bs-budget-2027-p16-p20.xml` | budget 2027 of Basel-Stadt (bs.ch, the library corpus document), pages 16 to 20 (50 KB): page 18 with the header of the chapter drawn twice, "2 1 Übersicht" as a covered layer at 19 and "16 1 Übersicht" at 76 |
| `layout/frames/gr-23.5237.03-synopse-p10-p17.xml` | 23.5237.03 of the Grosser Rat Basel-Stadt (grosserrat.bs.ch, synopsis of the WAK), pages 10 to 17 (65 KB): page 12 with the numbered paragraphs of the two columns of the synopsis below the body text |
| `layout/frames/bl-afp-2027-2030-p123-p126.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft (bl.ch, the library corpus document), pages 123 to 126 (50 KB): page 124 with footnote 16 that splits at a link and at an italic title |
| `layout/frames/gr-26.0720.01-bvb-gb-p6-p8-p10-p11.xml` | Geschäftsbericht 2025 of the Basler Verkehrs-Betriebe (annex of Ratschlag 26.0720.01, grosserrat.bs.ch), the pages 6, 8, 10 and 11 (62 KB, not contiguous): page 11 with the section title row "12 Linienstatistik ... 13" above the running header |
| `layout/frames/gr-26.5287.02-p1-p6.xml` | answer of the Regierungsrat to an interpellation (grosserrat.bs.ch, 26.5287.02), pages 1 to 6: the quoted interpellation on pages 1 and 2 is set in 15 px, the answer in 17 px |
| `layout/frames/gr-26.5365.02-p1-p8.xml` | answer of the Regierungsrat to an interpellation (grosserrat.bs.ch, 26.5365.02), pages 1 to 8: the same layout, the quoted text on pages 1 and 2 in 15 px |
| `layout/frames/gr-21.1729.02-p13-p18.xml` | Grosser Rat, 21.1729.02, pages 13 to 16 (the document has 16): a date set smaller under the text, a reference footnote "1) SG 780.100" at the foot |
| `layout/frames/gr-24.1692.01-p6-p10.xml` | Grosser Rat, 24.1692.01, pages 6 to 10: a footnote with a superscript inside its line ("Zürich 2023"), `Seite n/33` in the footer |
| `layout/frames/gr-24.1692.01-p35-p39.xml` | Grosser Rat, 24.1692.01, pages 35 to 39: a print date set smaller under the text, a reference footnote "5) SG 162.300" at the foot |
| `layout/frames/gr-26.0508.01-p6-p10.xml` | Grosser Rat, 26.0508.01, pages 6 to 9 (the document has 9): a footnote with a page number set like the body directly under it |
| `layout/frames/bs-budget-2027-p10-p16.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), pages 10 to 16: a cover, a page with a heading standing 60 px above its first paragraph (page 12), tables and a chart page with small labels |
| `layout/frames/bs-budget-2027-p176-p182.xml` | same document, pages 176 to 182: pages that start with a heading and a bold lead paragraph before a table (page 180), tables of small type, a footnote set larger than the table type (page 181) |
| `layout/frames/gr-26.0720.01-bvb-gb-p2-p8.xml` | annual report of the Basler Verkehrs-Betriebe (grosserrat.bs.ch, 26.0720.01), pages 2 to 8: two letter pages, a cover and double-page spreads (1785 px wide) with a large page number in the header (page 5 is a spread of the report) |

## Layout pages of the page breaks (`layout/page-breaks/`)

Whole pages of the recorded `pdftohtml -xml -i` layouts of public documents of the Grosser Rat Basel-Stadt (grosserrat.bs.ch) and of the canton Basel-Stadt, cut by page with the fonts they use. Poppler 26.10.

| File | Source and what it shows |
| --- | --- |
| `layout/page-breaks/gr-26.1253.01-p22-p25.xml` | 26.1253.01, pages 22 to 25 (https://grosserrat.bs.ch/dokumente/100413/000000413289.pdf): the last cell of page 24 has no sentence end, page 25 starts with the bold column headings of a synopsis |
| `layout/page-breaks/gr-26.1253.01-p22-p23-p29.xml` | same document, pages 22, 23 and 29: column headings with "III." of the second column below them |
| `layout/page-breaks/gr-26.5190.01-p31-p34.xml` | report of the Geschäftsprüfungskommission, 26.5190.01, pages 31 to 34 (https://grosserrat.bs.ch/dokumente/100412/000000412873.pdf): a word hyphenated over a page break after a note in the margin in a smaller size |
| `layout/page-breaks/gr-26.0939.01-p13-p15-p20-p21.xml` | 26.0939.01, pages 13 to 15, 20 and 21 (https://grosserrat.bs.ch/dokumente/100412/000000412961.pdf): a paragraph that begins with a bold line and runs over a page break |
| `layout/page-breaks/bs-budget-2027-p355.xml` | budget 2027 of the canton Basel-Stadt (https://media.bs.ch/original_file/8e87be7e2b85ff0c0642d099e76549265c945e3b/budget-2027.pdf), page 355: column headings that are not bold |

## Layout pages of the headings (`layout/headings/`)

Whole pages of the recorded `pdftohtml -xml -i` layouts of public documents of the Grosser Rat Basel-Stadt (grosserrat.bs.ch), cut by page with the fonts they use; the links are removed. Poppler 26.10.

| File | Source and what it shows |
| --- | --- |
| `layout/headings/gr-25.2044.01-p1-p3.xml` | 25.2044.01, pages 1 and 3 (https://grosserrat.bs.ch/dokumente/100412/000000412290.pdf): a list of titles in large bold type, each over several lines, two of them broken at a hyphen |
| `layout/headings/gr-25.1428.01-p5-p6.xml` | 25.1428.01, pages 5 and 6 (https://grosserrat.bs.ch/dokumente/100412/000000412055.pdf): a word hyphenated between a regular and a bold line of one paragraph |
| `layout/headings/gr-26.1326.01-p6-p19.xml` | 26.1326.01, pages 6 and 19 (https://grosserrat.bs.ch/dokumente/100413/000000413733.pdf): the table of contents of the annex and "3.3.3 Herausforderungen und Handlungsbedarf" in a bold font that pdftohtml does not report |
| `layout/headings/gr-24.1692.01-p30.xml` | 24.1692.01, page 30 (https://grosserrat.bs.ch/dokumente/100413/000000413031.pdf): an article title in italics without a sentence end above clauses with raised numbers |

## Layout pages of texts side by side (`layout/columns/`)

Whole pages of the recorded `pdftohtml -xml -i` layouts of public documents, cut by page with the fonts they use; the links are removed. Poppler 26.10. The first pages of a fixture are there for the body text of the document.

| File | Source and what it shows |
| --- | --- |
| `layout/columns/gr-21.1729.02-p1-p2-p13.xml` | 21.1729.02, pages 1, 2 and 13: a check list, each question beside its answers |
| `layout/columns/gr-26.1326.01-p1-p28.xml` | 26.1326.01, pages 1 and 28 (https://grosserrat.bs.ch/dokumente/100413/000000413733.pdf): a goals table with thin rules between its rows |
| `layout/columns/bl-afp-2027-2030-p3.xml` | tasks and finance plan 2027–2030 of the canton Basel-Landschaft (address in `tests/Corpus/manifest.tsv`), page 3: captions of seven pictures side by side |
| `layout/columns/gr-26.0720.01-bvb-gb-p1-p3-p9.xml` | 26.0720.01 (bvb-gb), pages 1, 3 and 9 (a double-page spread): profiles of persons side by side |

## Pages of a table cell cut by a page break, and a synopsis cover

Whole pages of the layouts with their drawings (glyphs and images removed), of public documents of the Grosser Rat; poppler 26.10.

| File | Source and what it shows |
| --- | --- |
| `layout/columns/gr-24.1692.01-p30-p31.xml`, `svg/gr-24.1692.01-page-30.svg`, `-31.svg` | 24.1692.01, pages 30 and 31 (https://grosserrat.bs.ch/dokumente/100413/000000413031.pdf): a cell whose hyphenated word goes on in a box on the next page |
| `layout/columns/gr-26.1326.01-p11-p12.xml`, `svg/gr-26.1326.01-page-11.svg`, `-12.svg` | 26.1326.01, pages 11 and 12 (https://grosserrat.bs.ch/dokumente/100413/000000413733.pdf): a sentence of the left column that goes on over the page; on page 11 also a ruled grid of goals and measures with two narrow columns and turned column heads (`Structure/BackgroundRegionsRealPagesTest.php`); the rules and graphics read from the drawing of page 11 are those of the recorded drawing (poppler 26.10) |
| `layout/columns/gr-26.5225.02-p3-p4.xml`, `svg/gr-26.5225.02-page-3.svg`, `-4.svg` | 26.5225.02, pages 3 and 4 (https://grosserrat.bs.ch/dokumente/100413/000000413102.pdf): a list after a comma that goes on in the middle column |
| `layout/columns/gr-23.5237.03-p16-p17.xml`, `svg/gr-23.5237.03-page-16.svg`, `-17.svg` | 23.5237.03, pages 16 and 17 (https://grosserrat.bs.ch/dokumente/100409/000000409075.pdf): a box without row rules on the next page, its rows apart by white lines |
| `layout/columns/gr-23.5237.03-synopse-p11-p12-p13.xml`, `svg/gr-23.5237.03-synopse-page-13.svg` | same document, pages 11 to 13 (the library reads 12 and 13 as in the whole document only with a third page): a synopsis whose cells all go on in a box at the top of page 13 |
| `layout/columns/gr-24.1692.01-p38.xml`, `svg/gr-24.1692.01-page-38.svg` | 24.1692.01, page 38: the cover of a synopsis, a title block above a grid |

## Addresses of the documents of the Grosser Rat (grosserrat.bs.ch)

The fixtures named `gr-…` are extracts of these public PDFs (the same addresses as in `tests/Corpus/manifest.tsv` and the manifest of bs-docs):

| Document | Address |
| --- | --- |
| 21.1729.02 | https://grosserrat.bs.ch/dokumente/100403/000000403523.pdf |
| 23.5237.03 (synopsis) | https://grosserrat.bs.ch/dokumente/100409/000000409075.pdf |
| 24.1391.01 | https://grosserrat.bs.ch/dokumente/100412/000000412317.pdf |
| 24.1692.01 | https://grosserrat.bs.ch/dokumente/100413/000000413031.pdf |
| 25.1220.01 | https://grosserrat.bs.ch/dokumente/100410/000000410425.pdf |
| 26.0508.01 | https://grosserrat.bs.ch/dokumente/100412/000000412308.pdf |
| 26.0720.01 (bvb-gb) | https://grosserrat.bs.ch/dokumente/100412/000000412721.pdf |
| 26.1326.01 | https://grosserrat.bs.ch/dokumente/100413/000000413733.pdf |
| 26.5151.02 | https://grosserrat.bs.ch/dokumente/100412/000000412947.pdf |
| 26.5287.02 | https://grosserrat.bs.ch/dokumente/100413/000000413497.pdf |
| 26.5365.02 | https://grosserrat.bs.ch/dokumente/100413/000000413334.pdf |

The page range in the name of two fixtures is the range asked for, not the pages in the file: `layout/frames/gr-21.1729.02-p13-p18.xml` holds pages 13 to 16 (the document has 16 pages) and `layout/frames/gr-26.0508.01-p6-p10.xml` holds pages 6 to 9 (the document has 9 pages). `layout/frames/gr-26.0720.01-bvb-gb-p6-p8-p10-p11.xml` holds the pages 6, 8, 10 and 11, which are not contiguous.

## Lines of real pages in `Structure/TableDetectorTest.php` (where a table ends)

Positions and texts copied from pages of the documents in `tests/Corpus/manifest.tsv`, texts partly shortened; 26.0645.01 is https://grosserrat.bs.ch/dokumente/100412/000000412600.pdf.

| Lines | Source |
| --- | --- |
| footnotes under tables of the size of the rows, headings and their tables | bl-afp-2027-2030, pages 93, 164, 181, 213, 323, 342, 352 and 357 |
| prose in larger type, the second table of the headcount | bs-fkom-budget-2027, pages 43 and 50 |
| dates set off above further balance sheet items | 26.0645.01 (manifest of bs-docs), page 38 |

## Lines of real pages in `Structure/TableDetectorTest.php` (what is no table of its own)

The runs of the lines as they reach `TableDetector`, with their positions.

| Lines | Source |
| --- | --- |
| the total "Regalien und Konzessionen" below two rows | bs-budget-2027, page 317 |
| numbered notes below indicators, a bold total below the rows of a table | bl-afp-2027-2030, pages 154 and 141 |
| a bold opening balance above its rows | 26.0720.01 (manifest of bs-docs), page 17 |

## Lines of real pages in `Structure/TableBuilderTest.php` (header rows)

| Lines | Source |
| --- | --- |
| two header rows above the income statement, a second header line under the years | bs-budget-2027, pages 103 and 246 |
| a row of ratings below a bold header | bl-afp-2027-2030, page 163 |
| labels over pairs and groups of columns | bs-budget-2027, pages 46, 71 and 103 |
| a label over totals beside single amounts | 26.0555.01 (manifest of bs-docs), page 18 |
| column headings closer than a column gap, a tab letter joined to the last one or over no column | bl-afp-2027-2030, pages 147, 151 and 169 |

## Reference tables (`../Corpus/tables/`)

Cells read from the rendered pages of the documents in `tests/Corpus/manifest.tsv`; the number in the file name is the PDF page.

2026-12-14: the margin numbers are a column of their own (spec of part 5c); values read from the rendered pages.

## Layout pages of the margin glosses (`layout/margin-glosses/`)

| File | Source |
|---|---|
| `layout/margin-glosses/bs-fkom-budget-2027-p5-p14.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), pages 5 and 14: right-aligned glosses of one to three lines in the right margin beside the body text, the paragraph of page 14 above a table |
| `layout/margin-glosses/gr-26.5190.01-p23.xml` | 26.5190.01 (grosserrat.bs.ch), page 23: left-aligned glosses of up to four lines, one of them ends with the word rest "chen" |
| `layout/margin-glosses/gr-26.5190.01-p38.xml` | 26.5190.01 (grosserrat.bs.ch), page 38: two glosses beside neighbouring bullets (the second starts 1.8 gloss line heights below the first) |
| `layout/margin-glosses/bs-fkom-budget-2027-p50.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), page 50: three glosses and a table of numbers that reaches into the right margin (its numbers are no glosses) |
| `layout/margin-glosses/bs-budget-2027-p267-p273.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), pages 267 and 273: the tab "GERICHTE" in the right margin and tables whose rows are not glosses (the counter case) |
| `layout/margin-glosses/bl-afp-2027-2030-p41-p43.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft (basel-landschaft.ch), pages 41 to 43: glosses of up to seven lines in the LEFT margin beside the text, one of them "Kantonsjubiläum / 2032/33 «BL200»" |
| `layout/margin-glosses/bl-afp-2027-2030-p30.xml` | same document, page 30: three charts with their titles fill the left half of the page beside the text of the right half |
| `layout/margin-glosses/bl-afp-2027-2030-p26.xml` | same document, page 26: labels of the axes of charts that stand far from the text edge (counter case) |
| `layout/margin-glosses/bl-afp-2027-2030-p442.xml` | same document, page 442: a glossary of single-line terms left of their text (counter case) |
| `layout/margin-glosses/bs-fkom-budget-2027-p62-p63.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), pages 62 and 63: page 63 has few long lines and takes the text edge of the page beside it |
| `layout/margin-glosses/gr-25.2044.01-p36-p37.xml` | 25.2044.01 (grosserrat.bs.ch), pages 36 and 37: a glossary table with the header row "Begriff / Erläuterung" (counter case) |
| `layout/margin-glosses/gr-26.0720.01-bvb-gb-p9.xml` | 26.0720.01, annual report of the Basler Verkehrs-Betriebe (grosserrat.bs.ch), page 9: a list of persons in four columns (counter case) |
| `layout/margin-glosses/bs-budget-2027-p183-p184.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), pages 183 and 184: a left-margin gloss with a web address and an organisation chart whose boxes are no glosses |
| `layout/margin-glosses/bs-budget-2027-p28.xml` | same document, page 28: single-line labels left of their text (counter case) |
| `layout/margin-glosses/gr-25.2064.01-p2.xml` | 25.2064.01 (grosserrat.bs.ch), page 2: the labels of a form (counter case) |
| `layout/margin-glosses/gr-26.0645.01-p21.xml` | 26.0645.01 (grosserrat.bs.ch), page 21: table labels left of their rows (counter case) |
| `layout/margin-glosses/bs-budget-2027-p94-p98.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), PDF pages 94 to 98 (`pdftohtml -xml`, poppler 26.10): page 96 opens the chapter of the BVD (a gloss left of the lead text, the box "INHALT" with its list of contents, seven long runs, so it borrows the text edges of page 98 and not those of the table page 94); the preface with its tag "VORWORT" begins page 97; no drawn rules, and the pages before and after are only there for the edges |
| `layout/margin-glosses/bs-budget-2027-p206.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 206: glosses with a web address in the left margin (set smaller, far from the text), one of them woven into a line pair with a lead-in; a style change inside a paragraph |
| `layout/margin-glosses/bs-budget-2027-p216.xml` | same document, page 216: a gloss of three lines ("... Strafverfolgung starken und Justizvollzug modernisieren") beside a paragraph with a word split at the line end |
| `layout/margin-glosses/bs-budget-2027-p222.xml` | same document, page 222: glosses beside a paragraph whose lines change their style (a bold lead-in "HAUPTEREIGNISSE" in the margin) |
| `layout/margin-glosses/bs-budget-2027-p247.xml` | same document, page 247: a gloss beside a paragraph with a date ("12. Februar 2025") at a line start under a margin heading |
| `layout/margin-glosses/bs-budget-2027-p331.xml` | same document, page 331: tags of the left margin, one to two lines, up to 155 px from the text (INFORMATIK, BILDUNG) |
| `layout/margin-glosses/bs-budget-2027-p304-p306.xml` | same document, pages 304 and 306: one tag of two lines ("Hundesteuer / www.bs.ch/merkblatt-hundesteuer") 145 px from the text; page 304 gives the text edges |
| `layout/margin-glosses/bs-budget-2027-p36-p38.xml` | same document, pages 36 and 38: one tag of two lines ("Legislaturplan / www.bs.ch/regierungsrat/legislaturplan") 138 px from the text |
| `layout/margin-glosses/bs-budget-2027-p14-p16.xml` | same document, PDF pages 14 to 16: page 16 holds a chart whose title (48 characters) stands far left of the text and the gloss "WEITERHIN HOHES / INVESTITIONSNIVEAU" left of the text below the chart; page 14 is there for the edges |
| `layout/margin-glosses/bs-budget-2027-p327-p331.xml` | same document, PDF pages 327 to 331: a table of the largest projects ends in a bold row "Total 256.3 0.0 256.3" above the gloss "BUSSYSTEM 2027"; the four pages after it carry left glosses of two lines beside the text (pages 328 to 331) |
| `layout/margin-glosses/bs-budget-2027-p51-p53.xml` | same document, pages 51 and 53: tags of two lines beside the text of the Staatskanzlei |
| `layout/margin-glosses/bs-budget-2027-p349.xml` | same document, page 349: a tag of three lines and the tag GERICHTE 148 px from the text |

## Word boxes (`word-boxes/`)

Single pages as `pdftotext -bbox-layout -f <page> -l <page> <file> -` writes them (`.bbox.xhtml`) and the same page as `pdftohtml -xml -i -stdout -f <page> -l <page> <file>` writes it (`.xml`), both unchanged; poppler 26.10. The documents are public and stand in `tests/Corpus/manifest.tsv` and `tests/Corpus/general/manifest.tsv` (25.0711.01 in the store of bs-docs).

| File | Source |
|---|---|
| `word-boxes/w9-page-1.bbox.xhtml`, `.xml` | `w9`, Form W-9 of the IRS (https://www.irs.gov/pub/irs-pdf/fw9.pdf), page 1: a side label that runs from the bottom up beside upright text |
| `word-boxes/zp-lebenslauf-page-3.bbox.xhtml`, `.xml` | `zp-lebenslauf`, CV of the author (zimmer.partners), page 3: labels of bar charts that run from the top down; pdftotext loses the ligature "ﬃ" of "Office" and "Affinity" |
| `word-boxes/bl-afp-2027-2030-page-137.bbox.xhtml`, `.xml` | `bl-afp-2027-2030`, Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft (bl-api.webcloud7.ch), page 137: a side tab drawn twice, turned column heads, two invisible specks of upright text without a width |
| `word-boxes/de-kindergeld-form-page-1.bbox.xhtml`, `.xml` | `de-kindergeld-form`, application form for child benefit (www.mettmann.de), page 1, not filled in: a side note whose second line holds a fragment that starts with a space |
| `word-boxes/de-skript-ulm-page-7.bbox.xhtml`, `.xml` | `de-skript-ulm`, lecture notes of the university of Ulm (www.uni-ulm.de), page 7: the stroke of a "not equal" sign, an upright character without a width |
| `word-boxes/arxiv-attention-page-1.bbox.xhtml`, `.xml` | `arxiv-attention`, "Attention Is All You Need" (https://arxiv.org/abs/1706.03762), page 1: the stamp of arXiv in the left margin |
| `word-boxes/gr-25.0711.01-page-17.bbox.xhtml`, `.xml` | 25.0711.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100410/000000410143.pdf), page 17: three section labels in the left margin, beside a raster image and a map |
| `word-boxes/newsletter-nhcf-page-6.bbox.xhtml`, `.xml` | `newsletter-nhcf`, newsletter of the New Hampshire Charitable Foundation, page 6: six photo credits; its drawing is larger than the library reads |
| `word-boxes/bl-afp-2027-2030-page-18.bbox.xhtml`, `.xml` | `bl-afp-2027-2030` (see above), page 18: three bar charts with canton codes under the bars and a source line beside each |

Drawings of these pages (`pdftocairo -svg`, poppler 26.10; the glyphs are removed, the graphics and rules that the library reads from them are those of the recorded drawings):

| File | Source |
|---|---|
| `svg/w9-page-1.svg` | `w9`, page 1 |
| `svg/arxiv-attention-page-1.svg` | `arxiv-attention`, page 1 |
| `svg/gr-25.0711.01-page-17.svg` | 25.0711.01, page 17; the data of the images is removed and the path data rounded to one decimal, to stay under 1 MB |
| `svg/bl-afp-2027-2030-page-18.svg`, `svg/bl-afp-2027-2030-page-137.svg` | `bl-afp-2027-2030`, pages 18 and 137 |

Drawings and image lists for the place of the images (step 9Fa; `pdftocairo -svg` and `pdfimages -list`, poppler 26.10, the recorded output of the corpus). In the drawings the glyphs, the groups they leave empty and the data of the images are removed; the regions that the library reads from them are those of the recorded drawings. The lists are whole.

| File | Source |
|---|---|
| `svg/gr-24.1391.01-page-9.svg`, `images/gr-24.1391.01-list.txt` | 24.1391.01 of the Grosser Rat, page 9: the flow diagram "Abbildung 1", an image almost five times as long as wide that stands alone, with a soft mask of its own size |
| `svg/gr-25.1220.01-page-4.svg`, `images/gr-25.1220.01-list.txt` | 25.1220.01 of the Grosser Rat, page 4: a table set as a picture, about six times as long as wide in pixels and five times in print, that stands alone |
| `svg/newsletter-nhcf-page-7.svg`, `images/newsletter-nhcf-list.txt` | `newsletter-nhcf` (`tests/Corpus/general/manifest.tsv`), page 7: photographs that the PDF holds cut into strips, ten images that touch each other in groups |
| `images/ch-efk-whistleblowing-list.txt` | `ch-efk-whistleblowing` (`tests/Corpus/general/manifest.tsv`): two soft shadows of a title panel on page 1, which its drawing (`svg/ch-efk-whistleblowing-page-1.svg`, above) does not place |
| `svg/newsletter-nhcf-page-4.svg` | `newsletter-nhcf` (above), page 4: one photograph that the PDF holds in nine pieces |
| `svg/de-skript-ulm-page-42.svg`, `images/de-skript-ulm-list.txt` | `de-skript-ulm`, lecture notes of the university of Ulm (`tests/Corpus/general/manifest.tsv`), page 42: two sketches cut out of the scan of a whole page |
| `svg/bl-afp-2027-2030-page-11.svg`, `images/bl-afp-2027-2030-list.txt` | tasks and finance plan 2027–2030 of the canton Basel-Landschaft (`tests/Corpus/manifest.tsv`), page 11: a title photograph that fills the page |
| `svg/de-karlsruhe-ns-page-1.svg`, `images/de-karlsruhe-ns-list.txt` | `de-karlsruhe-ns`, minutes of the city of Karlsruhe (`tests/Corpus/general/manifest.tsv`), page 1: letterhead paper as an image under the running text |
| `svg/gr-25.2044.01-page-6.svg`, `images/gr-25.2044.01-list.txt` | 25.2044.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412290.pdf), page 6: a map in two pieces with a drawn legend |
| `svg/slides-cs231n-page-3.svg`, `images/slides-cs231n-list.txt` | `slides-cs231n`, lecture 1 of CS231n, Stanford 2017 (`tests/Corpus/general/manifest.tsv`), page 3: a drawn diagram whose soft shadows are images inside placed groups |

Drawings for the drawn grids (step 21A; `pdftocairo -svg`, poppler 26.10, the recorded output of the corpus). The glyphs, the groups they leave empty and the data of the images are removed; the regions, images and rules that the library reads from them are those of the recorded drawings.

| File | Source |
|---|---|
| `svg/ag-zofingen-er-page-15.svg` | `ag-zofingen-er`, minutes of the town council of Zofingen (`tests/Corpus/general/manifest.tsv`), page 15: a full grid of 28 rows and 6 columns, the vote table |
| `svg/bl-afp-2027-2030-page-211.svg` | `bl-afp-2027-2030` (`tests/Corpus/manifest.tsv`), page 211: a table of indicators without an outer frame and with a tinted year column, two plans with bars in their cells |
| `svg/bs-budget-2027-page-313.svg` | `bs-budget-2027` (`tests/Corpus/manifest.tsv`), page 313: two tables without an outer frame, a tinted title band, two values without a line between them in the last column |
| `svg/thinkpython-page-225.svg` | `thinkpython`, Think Python, 2nd edition (`tests/Corpus/general/manifest.tsv`), page 225: two rows and two columns drawn with double lines |
| `svg/gr-26.5190.01-page-24.svg` | 26.5190.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412873.pdf), page 24: two charts whose bars lie on their grid lines |
| `svg/gr-26.1574.01-page-10.svg` | 26.1574.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413735.pdf), page 10: a table with white lines in its header and tinted columns |
| `svg/gr-26.0720.01-bvb-gb-page-14.svg` | `gr-26.0720.01-bvb-gb` (`tests/Corpus/manifest.tsv`), page 14: a double page whose whole ground is one tint, with the line of the fold |
| `svg/bs-budget-2027-page-13.svg` | `bs-budget-2027` (above), page 13: a table on a page whose tinted ground is a clipped `<rect>`, white rules between its rows and one lighter column |
| `svg/de-kindergeld-form-page-2.svg` | `de-kindergeld-form`, application for child benefit (`tests/Corpus/general/manifest.tsv`), page 2: five grids whose lines are drawn cell by cell, with a gap at every corner |
| `svg/gr-26.0401.01-page-5.svg` | 26.0401.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412266.pdf), page 5: a table of five rows and two columns whose lines overlap at the corners |

Pages for the stage of the drawn grids (step 21A; poppler 26.10, the recorded output of the corpus). `layout/columns/<document>-p<page>.xml` is the page of the recorded layout with the fonts it uses, `svg/<document>-page-<page>.svg` its drawing, without glyphs as above.

| Page | Source |
|---|---|
| `ag-zofingen-er` p15, `bl-afp-2027-2030` p211, `bs-budget-2027` p313, `thinkpython` p225, `de-kindergeld-form` p2, `gr-26.1574.01` p10 | layouts of the pages whose drawings stand in the table above |
| `bl-afp-2027-2030` p173 | (`tests/Corpus/manifest.tsv`) two plans with bars across the lines of the quarters |
| `bt-drs-19-25160` p8 | printed paper 19/25160 of the German Bundestag (`tests/Corpus/general/manifest.tsv`): two full grids, a header cell over five columns and two over two rows |
| `jorf-20230930-p000` p116, p117, p121, p201 | Journal officiel de la République française of 2023-09-30 (`tests/Corpus/general/manifest.tsv`): grids side by side, a label beside three rows (p121), one full grid (p201); on p116 the "≤" of a row stands on a line of its own in the layout |
| `thinkpython` p95, p200 | Think Python (`tests/Corpus/general/manifest.tsv`): a word whose letters are parted by dashed lines, a state diagram of boxes joined by arrows, where the names beside the boxes stand in cells that are open on one side |
| `ag-zofingen-er` p14 and p15 | (above) the vote table on two pages: the layout of both in one file, with the drawing of p14; for p15 beside it the layout of the page alone |
| `gr-26.5190.01` p30 | (above) a chart whose labelled bars stand side by side on its grid lines |
| `gr-25.0711.01` p17 | 25.0711.01 of the Grosser Rat (`svg/gr-25.0711.01-page-17.svg` above): maps in the cells of a grid with text |
| `arxiv-resnet` p12 | "Deep Residual Learning for Image Recognition" (https://arxiv.org/abs/1512.03385; `tests/Corpus/general/manifest.tsv`): two tables whose body rows no line parts |
| `gr-23.5237.03` p13 | 23.5237.03 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100409/000000409075.pdf): a synopsis with one drawn cell per column and pairs of paragraphs in it |
| `bt-drs-19-25160` p46, p131 | (above) two full grids of two columns whose cells wrap to as many lines side by side, the first one indented |
| `de-kindergeld-form` p1 | application form for child benefit (https://www.mettmann.de/web/formulare/kindergeld_antrag.pdf; `tests/Corpus/general/manifest.tsv`): titles wrapped to two lines each in the only row below the first |
| `bl-afp-2027-2030` p296, p343 | financial plan of Basel-Landschaft (`tests/Corpus/manifest.tsv`): on p296 two dates of a law under each other in one cell, close together or with lines left out between them; on p343 titles of columns wrapped to two lines |
| `bgbl-2020-jstg` p93 | Bundesgesetzblatt 2020 I no. 65 (`tests/Corpus/general/manifest.tsv`): a cell whose sentences have a line of their own each |
| `bt-drs-19-25160` p31 | (above) a cell with a sentence in small letters below the end of a numbered item |
| `bt-drs-19-25160` p115 | (above) wrapped lines that end with an abbreviation, with room beside them |
| `jorf-20230930-p000` p124, p136 | (above) wrapped lines of a cell that stand further apart than the others |
| `ff-it` p221 | Foglio federale (`tests/Corpus/general/manifest.tsv`): a cell with a name and its explanation below it |
| `gr-24.1391.01` p12 | 24.1391.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412317.pdf): a synopsis with one drawn row whose two cells hold as many lines side by side |
| `manual-midea` p15 | manual of a Midea water heater (https://cdn.shopify.com/s/files/1/1097/6538/files/52992_-_Midea_DSF55EA1_W_User_Manual.pdf; `tests/Corpus/general/manifest.tsv`): a ruled table whose cells wrap, in one row to as many lines side by side |
| `gr-23.5237.03-synopse` p14, p38 | (`tests/Corpus/manifest.tsv`) p14: the same titles and paragraph in both cells of a drawn row; p38: three columns, several paragraphs in the cells of a drawn row |
| `gr-26.0645.01` p6 | 26.0645.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412600.pdf): amounts with the former amount in brackets on a second line of the cell |
| `ch-sbb-timetable` p11 | timetable 500 Olten - Basel (https://www.oev-info.ch/sites/default/files/fap/2024/pdf/500.pdf; `tests/Corpus/general/manifest.tsv`): two hours under each other in the grey rows, cells over two of them |
| `ch-sbb-timetable` p1 | (above) black boxes with a number that touch a line of the cell in which they stand beside a time; the lines of the trains begin and end beside a time: no table |
| `ch-sbb-timetable` p7 | (above) the lines between the trains end inside the row "Olten", in which such boxes stand side by side |
| `gr-26.1574.01` p26 | (above) a table whose cells have a frame each, with gaps between them, inside a common frame |
| `gr-25.2044.01` p37 and p38 | 25.2044.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412290.pdf): a grid of five rows and columns inside a cell of a grid of two, whose last cell goes on in a box at the top of p38 |
| `gr-24.0805.01` p10 and p11 | 24.0805.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100407/000000407949.pdf): two tables of the same columns, one at the foot of a page and one at the top of the next one |
| `gr-24.0805.01` p12 | (above) a row of the grid that no table takes, with a list in its left cell |
| `gr-26.5305.02` p1 | 26.5305.02 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413324.pdf): a table in the quoted question that the letter answers |
| `arxiv-resnet` p7, p8 | (above) small tables without lines between the rows of their body; on p7 the longest line of a column stands in the header, on p8 the columns are centred |
| `thinkpython` p224 | (above) three columns of numbers that end at the same place |
| `arxiv-resnet` p5, p11; `ag-zofingen-er` p7 | (above) for the columns from the text: a table with brackets of three lines beside a factor (p5), tables with twenty narrow columns (p11), two vote results whose label and number no line parts (p7) |
| `bt-drs-19-25160` p16 | (above) a numbered list of titles in each column of a full grid, one row per item: a gap at one place, and wrapped titles below it |
| `bs-budget-2027` p13 | layout of the page whose drawing stands in the table above: a label and two amounts in one drawn column, with titles of groups between the rows |
| `bs-budget-2027` p287 | (above) labels and their units in one drawn column; the longest label almost reaches its unit |
| `bs-budget-2027` p338 | (above) investments: code and name, status and date in one drawn column each; rows without a date, without a status, a total without a code |
| `gr-26.1326.01` p28, p29 | 26.1326.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413733.pdf), pages 28 and 29: a table of tinted cells with white gaps, no line, over two pages |
| `gr-24.5111.02` p2 | Anfrage 24.5111.02 (`svg/anfrage-24.5111.02-page-2.svg` above; here with the layout of the page alone): 16 cells with a frame each inside a common frame |
| `gr-26.5190.01` p26 | (above) a chart with a legend of five coloured squares in rows and columns, their labels beside them |
| `gr-26.1253.01` p8 and p19 | 26.1253.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413289.pdf): the layout of both in one file; a bold line in a cell of a grid (p8) in the style of the heading of a page without a grid (p19) |
| `gr-26.0541.01` p8 and p9 | 26.0541.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100412/000000412310.pdf): the layout of both in one file; the titles of the columns of a grid (p8) are set like a heading of p9 |
| `bt-drs-19-25160` p15 and p16 | (above) the layout of both in one file: the same bold titles over the columns of a grid that becomes a table (p15) and of one that another stage reads in part (p16) |
| `arxiv-resnet` p4, `thinkpython` p131 | (above) boxes joined by arrows and lines: a network figure and a call graph, no tables |
| `gr-24.0790.01` p115, p144 | 24.0790.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100407/000000407746.pdf): a tinted row of titles whose rows below have only lines across, once text for every stage (p115), once a table of another stage (p144) |
| `gr-23.1528.01` p45 | 23.1528.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413030.pdf): two cells of the last column that `MarginGlossExtractor` takes for notes in the margin |
| `gr-26.1097.01` p51 | 26.1097.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100413/000000413037.pdf): two rows of amounts in one drawn row, beside a cell with their names that reaches over the next drawn row |
| `gr-396709` p1 | 22.5113.01 of the Grosser Rat (https://grosserrat.bs.ch/dokumente/100396/000000396709.pdf): a frame around the title and the number of a motion, the first text of the document |
| `gr-410694` p75 | annual report of a foundation for the Grosser Rat (https://grosserrat.bs.ch/dokumente/100410/000000410694.pdf): a balance sheet with lines above and below its totals only, an amount and its share in one drawn cell |
| `gr-405350` p9 | report of the Regierungsrat (https://grosserrat.bs.ch/dokumente/100405/000000405350.pdf): a table with borders whose amounts of two columns pdftohtml writes as one piece with blanks behind it |
| `gr-387610` p128 | report of the Regierungsrat (https://grosserrat.bs.ch/dokumente/100387/000000387610.pdf): a formula of two fractions whose numerators and denominators are tinted, no table |
| `gr-380654` p45 | annual report 2014 of a hospital for the Grosser Rat (https://grosserrat.bs.ch/dokumente/100380/000000380654.pdf): the notes to a balance sheet; the numbered heading of the first one stands in the first row of its drawn grid |
