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
