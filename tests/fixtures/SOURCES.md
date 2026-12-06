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
| `images/anfrage-24.5111.02-list.txt`, `images/ratschlag-25.0711.01-list.txt` | image lists of those two documents |
| `corpus/worker-motion-23.5123.01.txt` | expected output of `bin/corpus-structure` for the layout `layout/motion-23.5123.01.xml` (one line per block); recorded with the worker itself and checked by reading it against the motion |
| `pdf/motion-23.5123.01.pdf` | the motion 23.5123.01 itself (2 pages) |
| `pdf/vector-boxes.pdf` | **artificial**: a hand-written minimal PDF with two pages of drawn boxes, made for the vector graphics tests (bs-docs commit 882ec00); not a real document |

The text files are the raw output of pdftotext and belong to the tests of the pdftotext fallback (TextReflower).

## Layout pages of the column analysis (`layout/columns/`)

Single pages cut out of the recorded `pdftohtml -xml` layouts of the corpus (`tests/Corpus/manifest.tsv`; document id and PDF page in the file name `<document id>-p<page>.xml`, the `fontspec` elements of the pages before it are kept). Poppler 26.10. The documents are public.

| File | Source and what it shows |
| --- | --- |
| `layout/columns/zp-lebenslauf-p2.xml`, `-p3.xml` | CV of the author (zimmer.partners), pages 2 (career in two columns) and 3 (loose layout with bar charts) |
| `layout/columns/gr-26.0720.01-bvb-gb-p5.xml`, `-p6.xml`, `-p10.xml` | annual report of the Basler Verkehrs-Betriebe to the Grosser Rat (grosserrat.bs.ch, 26.0720.01), double-page spreads: page 5 (key figures and editorial), 6 (interview in two columns on both pages), 10 (two tables) |
| `layout/columns/gr-23.5237.03-synopse-p25.xml` | synopsis 23.5237.03 of the Grosser Rat, page 25 (two columns read row by row, a table) |
| `layout/columns/gr-23.5237.03-synopse-p11.xml` | same document, page 11 (text above, then a table of two columns whose rows are aligned; only the fonts the page uses are kept) |
| `layout/columns/bs-budget-2027-p103.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 103 (tables of the income statement) |
| `layout/columns/bl-afp-2027-2030-p154.xml` | Aufgaben- und Finanzplan 2027-2030 of the canton Basel-Landschaft, page 154 (table of indicators) |
| `layout/columns/bl-afp-2027-2030-p405.xml` | same document, page 405 (landscape A4, 1262 x 892 px, a table of expenditure approvals with amounts; the document has 409 portrait pages) |
| `layout/columns/bs-budget-2027-p337.xml` | budget 2027 of the canton Basel-Stadt (media.bs.ch), page 337 (investment table: id, name, status, date and four amounts per row) |
| `layout/columns/bs-fkom-budget-2027-p7.xml` | report of the Finanzkommission on the budget 2027 (grosserrat.bs.ch), page 7 (one large table) |
| `layout/columns/efd-oecd-qa-2023-04-p1.xml` | questions and answers of the Swiss Federal Finance Department on the OECD tax project (admin.ch), page 1 (one column) |
