# D – Business, forms and designed documents

19 PDFs (17 downloaded, 2 generated), sources in `pdfs/business/sources.tsv`, output in `out/business/`.
Library at develop 01bdf68 (profile 33), standard profile, poppler 26.10.
Grades: 1 = unusable, 5 = reads like the original. "Verified" = checked against the page image and/or `pdftotext`.

| Document | Kind | Pages | s | Grade | Single worst fault |
|---|---|---:|---:|:-:|---|
| w9.pdf | US form (XFA), US Letter | 6 | 0.6 | 4 | Top of form: the three title columns are glued into one heading ("W-9 Request for Taxpayer Give form to the"); rotated "Print or type" lost |
| irs-f1040.pdf | dense US form (XFA) | 2 | 0.5 | 2 | Income lines 1a–11a are one 2×2 "table" whose cell holds the whole block as word salad, side labels woven in |
| de-kindergeld-form.pdf | German flat form, AcroForm | 3 | 0.5 | 3 | Check box labels woven into the questions ("Kindergeld bean- ja nein tragt") |
| ch-sz-stipendium-form.pdf | Swiss LiveCycle form | 5 | 0.8 | **1–2** | **About half the text lost** (494 of 954 words): whole form sections replaced by "2 Grafiken im PDF, Seite 1" |
| gen-filled-acroform.pdf | synthetic filled AcroForm | 1 | 0.1 | 4 | Filled values are there, but label/value lines glued into one paragraph; "Married: ✔" a heading |
| invoice.pdf | sample invoice | 1 | 0.1 | 3 | Line-item table missed, its header row became `# Hrs/Qty Service Rate/Price…`; "Total $93.50" a heading |
| berkshire-2023.pdf | English letter with tables | 16 | 1.0 | 4 | Every dotted-leader table (earnings, 59-year performance table) glued into one paragraph |
| rsm-ifrs-sme-ar.pdf | English financial statements (Word) | 34 | 5.2 | 2 | P&L statement missed as table; and **English 26,041 read as value 26.041** in all tables found |
| ch-hochdorf-hy23.pdf | Swiss company half-year report | 27 | 3.1 | 4 | Balance sheet table fine but its header row is a separate paragraph; values 7,802 TCHF stored as 7.802 |
| press-sika-de.pdf | Swiss press release (Word) | 7 | 0.9 | 4 | Letterhead block (date, contact, address, phone) interleaved into one paragraph; "MEDIENMITTEILUNG" lost |
| ch-sbb-timetable.pdf | timetable | 18 | 3.6 | **1** | No table; all departure times glued into paragraphs, "SBB SBB SBB…" as headings |
| slides-cs231n.pdf | slide deck (Keynote, 720×540) | 48 | 9.4 | 3 | No slide title is a heading; slide footer "Fei-Fei Li & … Lecture 1 - 10 4/4/2017" left on 47 slides |
| manual-midea.pdf | product manual (small page, 8 pt) | 20 | 1.3 | 4 | Drawn bullets not seen: bullet items are paragraphs and glue where a sentence end is missing |
| rpi4-brief.pdf | data sheet / product brief | 7 | 5.0 | 4 | Spec table ends early; "Operating temperature 0ºC to 50ºC", "List price 1GB $35 …" become h1 headings |
| newsletter-nhcf.pdf | magazine, InDesign spreads | 9 | 11.0 | 2 | **Whole Q&A page lost** (white text on photo, p5 right half); sidebar woven into body text |
| altacv.pdf | CV with sidebar | 2 | 0.4 | **1** | Main column and sidebar interleaved line by line ("EXPERIENCE MY LIFE PHILOSOPHY"); icon glyphs as "z", "È", "±" |
| awesome-coverletter.pdf | letter | 1 | 0.1 | 4 | Section titles "About Me", "Why Google?" are paragraphs while the signature "Claud D. Park" is an h1 |
| ocr-pricelist-1919.pdf | scan + invisible OCR layer | 14 | 11.6 | 1 | **Layout path gets no text at all** (pdftohtml skips invisible text), plain text path: 1146 one-line paragraphs |
| scan-noocr-berkshire-p1.pdf | scan, no text | 1 | 0.1 | – | `NoTextException: The PDF holds too little text, it is probably a scan.` (correct and useful) |

Speed: no problem anywhere. Everything ran in 0.1–12 s; the two slowest were the 14-page OCR scan (11.6 s, plain path) and the
9-page magazine with spreads (11 s, and "page 6 failed (pdftocairo wrote more than 8000000 bytes)"). The 48 slides took 9.4 s.

## Systematic weaknesses (most important first)

### 1. OCR'd scans lose all structure: invisible text is not read by the layout path (verified, high, systematic)
- ocr-pricelist-1919.pdf (Internet Archive, GlyphLessFont, render mode 3). `pdftohtml -xml -i` gives **0** `<text>` elements
  for page 6. With `-hidden` it gives **183**. The library therefore falls back to the pdftotext path (`pdfPage` is null in every block).
  That path makes 1146 paragraphs, mostly one line or one word each ("Lb.", "(Continued)", "ee eee"), and no tables.
- This hits *every* scan that has an OCR layer (archive.org, ocrmypdf, Adobe "searchable image", scanner software).
- Cheap fix (presumed): call `pdftohtml` with `-hidden`. Then the jitter of OCR baselines becomes the next question; I did not test it.
- To be fair: the OCR of this document is very poor at the source as well (`pdftotext -layout` reads "Barly Winite:S pines").
- The scan without any text layer gives a clear `NoTextException` ("…it is probably a scan."). That is useful.
  The message is in English while the labels are German, which is fine for an exception.

### 2. English number format is read as decimals (verified, high for data users, low for reading, systematic)
- rsm-ifrs-sme-ar.pdf p17: "26,041" gets `value {number: 26.041}`. p20: "585,406" becomes 585.406.
  p6: "3,420,157" (two commas) is typed `text`, and the note column "14, 15, 16" is typed `amount`.
- ch-hochdorf-hy23.pdf p16 (a Swiss company with English statements): "7,802" TCHF becomes 7.802.
- Cause: `Conventions::$thousandsSeparators` has no comma by default (`’ ' . space …`). `CellValueReader` then reads the comma
  as the decimal sign. The rendered text is unchanged, but the JSON `value` is wrong by a factor of 1000.
  The document does not detect its own number style. "12,725,726" or "(1,234)" next to "0.0%" would be cheap evidence.
- Not tested: whether brackets count as negative. They should not by default (`bracketedAmountsAreNegative` is false), but in
  English statements brackets always mean negative.

### 3. Tables without the Swiss budget look are missed (verified, high, systematic per kind)
- **Dotted leaders**: berkshire p10 "Insurance-underwriting . . . . . . $ 5,428 $ (30) Insurance-investment income . . . 9,567"
  is one paragraph. So are the 59-row performance table (p17) and the 1040 lines (". . . . 1a").
  Leaders are typical of US/UK financial texts and forms.
- **Statements with margin references**: RSM p5 (P&L) is glued into paragraphs. Bold total rows become headings
  ("# Profit before income tax expense 4,618,602 3,020,419"). The tiny "SME(5.5)(d)" refs fuse with numbers ("SME(5.5)(d)12").
  Some RSM statements were found (p6 balance sheet: good rows).
- **Timetable**: ch-sbb-timetable p2. There is no table at all. "5’Basel SBB 08 01 08 03 08 16 …" and the "SBB SBB SBB" operator row are headings.
  Unusable. (Times are "08 01" in the PDF, hour and minute as separate runs.)
- **Invoice line items**: the 5-column item table was missed. Its header became a heading. Meanwhile the "From:" address and the
  separate Invoice-Number box were wrongly merged into *one* 3-column table.
- Works well (verified): Sika key-figure table (13 rows, `’` and `‘` separators, ± percentages, footnote marker kept), the Sika date table,
  the Hochdorf balance sheet (41 rows, codes "3)" in their own column, minus signs "–5,704"), the RPi spec table (first 8 rows).

### 4. Sidebars and free layouts: no column split, so lines interleave (verified, high, systematic for designed documents)
- altacv p1: "EXPERIENCE MY LIFE PHILOSOPHY", "Job Title 1 “Something smart or heartfelt, prefer-", "Daytime job German ○ ○ ○".
  Main column, sidebar and chart labels are woven line by line. Unusable.
- newsletter-nhcf p5: the narrow statistics sidebar is woven into the article ("Percentage of Valley, he said. He found Twin Pines,
  Granite Staters — a nonprofit…").
- Letterheads: Sika p1 "DATUM 16. Februar 2024 KONTAKT Dominik Slappnig SEITE 1 / 7 Corporate Communications & SIKA AG Zugerstrasse 50…".
  The cover letter glues recipient and date ("Company Recruitment Team December 29, 2025").
  W-9 title: "W-9 Request for Taxpayer Give form to the".
- Presumed cause: the column analysis needs columns that run down a large part of the page (bands). A sidebar with a different
  line pitch and short blocks is not recognised. Forms and letterheads have side-by-side blocks of 2–6 lines.

### 5. Text lost under "graphics" (verified, high, looks systematic for forms and designed pages)
- ch-sz-stipendium-form: 494 of 954 words remain. Page 1 keeps the intro and then "*2 Grafiken im PDF, Seite 1*". The EINGABEFRIST box,
  section 1 with all labels (Name, Vorname, Wohnsitz, Zivilstand …) is gone. Page 2 is gone entirely, page 3 nearly so.
  Presumed: the field boxes and ruled lines make `VectorFigureStage` call the region a graphic and drop its text
  (CLAUDE.md already names "VectorFigureStage can drop the text of a few pages"; here it is most of a document).
- newsletter-nhcf p5 right half: the whole Q&A interview "WE ARE A HEALTHIER COMMUNITY", about 120 distinct words
  ("syringes", "Tell me about someone…") is missing. It is white text on a full-bleed photo. pdftohtml delivers it, the library drops it.
  p3 and p6 photo-credit captions are lost too ("Courtesy photo", "Zoey Knox NHPR").
- A form that loses half its labels without any warning is the worst outcome in this group. The problem reporter said nothing.

### 6. Headings in non-report documents (verified, medium, systematic)
- Slides: none of the 48 slide titles ("Block world", "Our philosophy", "Course Logistics") is a heading. All are paragraphs.
  Presumed cause: the title style repeats on every page, so it counts as a common style, not a rare large one.
- Short bold lines become false headings: RPi "Operating temperature 0ºC to 50ºC", "List price 1GB $35 2GB $67.50…".
  Invoice "Total $93.50". RSM total rows. The cover letter signature "Claud D. Park". Kindergeld's closing declaration
  "# Ich versichere, dass ich alle Angaben…". The Stipendium check box options "# Erstgesuch*", "# Erneuerungsgesuch*".
- Coloured or two-coloured section titles were missed: cover letter "About Me", "Why Google?" (red first letters + black rest).
- The Sika press title "REKORDRESULTATE FÜR UMSATZ…" is a paragraph while the smaller "Ergebnisse 2023" is h1.

### 7. Running footers that carry a changing slide/page number are kept (verified, medium, systematic for slides)
- cs231n: "Fei-Fei Li & Justin Johnson & Serena Yeung Lecture 1 - 10 4/4/2017" on 47 of 48 slides. On p10 the footer of the
  text-less p11 is appended to the p10 footer paragraph.
- RPi: "Overview 1", "Specification 2" (section name + number) kept. Cover letter: "December 29, 2025 Claud D. Park · Cover Letter".
- Invoice: "… admin@slicedinvoices.com Page 1/1" glued to the payment-terms paragraph (one page, so this is expected).
- The opposite fault: Sika's repeated title "MEDIENMITTEILUNG" is removed on **all** pages, including the first, so the document loses its kind.

### 8. Forms: readable line by line, but labels and check box options glue (verified, medium)
- Kindergeld is readable as a list of labels: "Name Titel", "Vorname Ggf. Geburtsname…", "Familienstand: ledig seit verheiratet…".
  The "ja nein" options are woven into wrapped questions ("Kindergeld bean- ja nein tragt oder erhalten?").
  "Bitte ver-" / "wenden Sie" is torn into two paragraphs and the hyphen is kept.
- Filled AcroForm values (generated test): poppler renders field values (with and without an appearance stream), and the library
  keeps them: "Name: Jane Example City: Basel Without Appearance", "Married: ✔". Values are present, but separate lines are glued into one paragraph.
  `pdftotext` gives the same values, so nothing is lost against it.
- XFA forms (W-9, 1040): only the static page content exists. The output is the same as `pdftotext`.
- Empty fields leave no trace (no "____"), which is acceptable.

### 9. Lists: drawn bullets and numbered items (verified, medium)
- Midea p4: bullets are drawn shapes, not characters. The items are paragraphs, and an item without a final full stop takes the next
  ("…less than 450mg/L (CaCO3) In time of lightning/thunder, switch…").
- W-9 p2: "1. Certify that…" to "5. …" are paragraphs, not list items. One bullet item swallowed the first line of the following paragraph
  ("…secured property). Use Form W-9 only if you are a U.S. person (including a resident" / "alien), to provide…").
- Works well: Keynote bullets with two levels (cs231n p41, p42) and the Sika and Midea numbered lists (p9) are correct.

### 10. Smaller points
- Rotation: the vertical W-9 label "Print or type. See Specific Instructions on page 3" is dropped (width 0 in pdftohtml).
  The diagonal invoice watermark "Paid" is kept and lands in "Tax $8.50 Paid". (verified, low)
- Icon fonts (FontAwesome in LaTeX CVs): "z Month 20XX", "È Another achievement", "± @x-handle". (verified, low–medium, systematic for CV templates)
- A U+2010 hyphen at the line end is not joined: cover letter "Ali‐ quam". (verified, low)
- Footnotes of a Swiss report and the RPi brief ("1 A good-quality 2.5A power supply…") stay paragraphs, and the markers fuse ("3A1"). (verified, low)
- Ω lost in the Midea manual ("＜4 ."). poppler drops it too. (low)
- False margin notes: the timetable legend ("S S-Bahn Bistro Cateringzone…") on p17. RSM's "SME(7.20)" margin refs are real margin notes, correctly found.

## What works well
- Running prose of letters and reports: Berkshire (11k words, headings correct, no loss), the W-9 instructions in two columns
  (reading order correct), Sika, Hochdorf narrative, the Midea manual body. Hyphenation joins are good.
- Repeated letterheads and page headers of Word documents are removed (Sika pages 2–7, Hochdorf "13 HOCHDORF Halbjahresbericht 2023").
- Tables of the "Swiss report" type are read very well even in English layout (Hochdorf balance sheet, Sika key figures).
- Small page sizes and type: the Midea manual (411×595 pt, about 8 pt body) and the US Letter, 720×540 slide and 1224-pt spread pages
  give no size-related faults. The pixel thresholds did not visibly misbehave at 8 pt or at slide sizes
  (the slide-title problem is about style frequency, not size; presumed).
- There are no crashes, all runs are fast, and the scan without text gives a clear exception.

## Goal 5: does a document kind need its own treatment?
- **Scanned + OCR**: needs no own profile, but a reading fix: `-hidden` for pdftohtml. Cheap to recognise: a GlyphLessFont,
  or text present in pdftotext but absent from pdftohtml.
- **Slide decks**: the standard reading copes with bullets. Two cheap rules would make it good: (a) the first large line of each page is a
  heading (each page is a unit), and (b) a footer that repeats except for a number is a running footer.
  Recognition is cheap: every page is landscape (width > height, 4:3 or 16:9), there are few lines per page, the producer is
  Keynote/PowerPoint, and the same title style stands at the top of almost every page.
- **Forms**: the standard reading is readable for flat forms with one column of labels. It fails badly when field boxes make
  the region a "graphic" (text lost) and for dense multi-column tax forms. A form profile would (a) never drop text under ruled boxes,
  (b) keep one block per visual line or label/value pair instead of joining paragraphs, and (c) not make headings from short bold option labels.
  Recognition is cheap: an AcroForm/XFA entry in the catalog (`pdfinfo` "Form:"), or many small closed rectangles with
  short text runs and few lines longer than half the text width.
- **CVs, magazines, letters with letterheads**: here the gap is in column/sidebar analysis, not in a kind. A page-local block
  segmentation (by whitespace gutters, as for text boxes) would help all three. A profile alone would not.
- **English financial statements**: a convention matter (decimal point, thousands comma, brackets negative) plus dotted-leader tables.
  The number style can be detected per document (values like 1,234,567 or 0.5% next to 1,234). Leaders should be read as a gap.
