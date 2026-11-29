# Sources of the fixtures

All real fixtures are recorded from public documents of the Grosser Rat Basel-Stadt (https://grosserrat.bs.ch); the document number is in the file name. They were recorded for the web view of bs-docs and moved here with the code. Layout files are the output of `pdftohtml -xml -i -stdout`, drawings of `pdftocairo -svg` (glyphs removed with the recorder of bs-docs), image lists of `pdfimages -list`.

| File | What it is |
| --- | --- |
| `layout/motion-23.5123.01.xml` | layout of the motion 23.5123.01 (2 pages) |
| `layout/ratschlag-25.0711.01-pages-1-6.xml` | layout of pages 1 to 6 of the Ratschlag 25.0711.01 |
| `svg/anfrage-24.5111.02-page-2.svg` | drawing of page 2 of the Anfrage 24.5111.02 |
| `svg/ratschlag-25.0711.01-page-11.svg`, `svg/ratschlag-25.0711.01-page-12.svg` | drawings of pages 11 and 12 of the Ratschlag 25.0711.01 |
| `svg/planning-report-page-52-column-rule.svg` | drawing of page 52 of a planning report; its document number was not recorded when the fixture was made (bs-docs commit 6435e7b) |
| `images/anfrage-24.5111.02-list.txt`, `images/ratschlag-25.0711.01-list.txt` | image lists of those two documents |
| `pdf/motion-23.5123.01.pdf` | the motion 23.5123.01 itself (2 pages) |
| `pdf/vector-boxes.pdf` | **artificial**: a hand-written minimal PDF with two pages of drawn boxes, made for the vector graphics tests (bs-docs commit 882ec00); not a real document |
