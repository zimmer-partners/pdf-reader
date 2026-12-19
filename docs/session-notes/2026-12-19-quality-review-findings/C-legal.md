# C – Legal, government and other languages

13 public PDFs, converted with `convert.php` (standard profile), all without exception. Sources: `pdfs/legal/sources.tsv`,
outputs: `out/legal/`, page images used: `img/legal/`. EUR-Lex could not be downloaded (AWS WAF challenge, HTTP 202 with an
empty body; not circumvented), so there is **no two-column Official Journal** in this sample. The Bundestag Drucksache
turned out to be single-column. No municipal minutes; a Geneva cantonal bill stands in for "other canton".

| Document | Kind | Lang | Pages | Seconds | Grade (1–5) | Single worst fault |
|---|---|---|---|---|---|---|
| fedlex-dsg-de | Swiss federal act (SR 235.1) | de | 32 | 4.6 | 4 | Raised paragraph numbers "²", "³" turned into footnote refs `[^2] Es ist nicht anwendbar` (p1) |
| fedlex-dsg-fr | same act | fr | 34 | 5.1 | 4 | same: `[^2] Elle ne s’applique pas`, `[^3] Les traitements` (p1) |
| fedlex-dsg-it | same act | it | 32 | 4.9 | 4 | same: `[^2] Non si applica` (p1) |
| ff-fr | Federal Council message (FF 2017 6565) | fr | 238 | 31.7 | 3.5 | 4-digit page numbers left in text, 49× glued to the start of a paragraph ("6643 afin d’évaluer …") |
| ff-de | Botschaft (BBl 2017 6941) | de | 252 | 30.7 | 3.5 | same, 45× ("7024 betroffene Person …") |
| uk-act-2023-1 | UK Act of Parliament | en | 14 | 3.2 | 3 | Running header "2 Finance Act 2023 (c. 1)" left 8× mid-sentence; (a)/(b) items glued into subsections |
| us-a | US Senate bill | en | 2 | 0.3 | 2 | Margin line numbers woven into the text: "Representa- 2 tives" |
| us-b | US House bill H.R.1 | en | 175 | 15.7 | 2 | same throughout; headings "# 1 DIVISION A—INCREASING AMER-" / "# 2 ICAN ENERGY …" |
| bt-drs | Bundestag Drucksache 20/6300 | de | 28 | 5.0 | 3.5 | Running header "Drucksache 20/6300 – 12 – Deutscher Bundestag – 20. Wahlperiode" left on all 28 pages |
| bverfg | BVerfG decision (Prince XML) | de | 106 | 10.0 | 2.5 | All bold text garbled: "LLeitsätzeeitsätze", "IM NAMEN DES VIM NAMEN DES VOLKESOLKES" |
| ge-pl13000 | Geneva cantonal bill | fr | 10 | 1.0 | 4.5 | Printer line "ATAR ROTO PRESSE – 100 ex. – 09.21" left; a quote torn at page end |
| un-ru | UN GA resolution A/RES/70/1 | ru | 44 | 4.9 | 4 | Footnotes 6, 7 on p5 stay paragraphs (with "_____" rule) and tear paragraph 13 |
| un-ar | same resolution | ar | 49 | 6.7 | 1 | Every Arabic line is reversed (visual order): "إعلان" → "نلاعإ" |

Speed: fine everywhere (~0.13 s/page; 238 pages in 32 s).

## Systematic weaknesses (most important first)

### 1. Right-to-left script comes out reversed — unusable (verified, un-ar p3)
Category: garbled characters / language-dependence. Hurts reading: **high**. Systematic for Arabic/Hebrew.
`pdftotext` gives logical order ("إعالن / مقدمة"; the odd letter order there comes from the PDF's font encoding), the library gives
each line mirrored: `# نلاعإ`, `ةمدقم`, paragraph numbers moved to the end (`… ،نر - 1`). Probably pdftohtml's XML fragments come
in visual order and nothing reorders them (presumed). No crash, text is all there, but nobody can read it. The Cyrillic
document (un-ru) on the other hand reads well: headings, numbered paragraphs "10. …", SDG targets "1.1", "1.a", 17/17
footnotes on most pages, page numbers "5/44" removed.

### 2. Margin line numbers (US bills) and margin numbers (German court decisions) are woven into the text (verified)
Category: lost structure / paragraphs / hyphenation. Hurts reading: **high**. Systematic for both kinds of document.
- us-a p1: "Be it enacted by the Senate and House of Representa- 2 tives of the United States"; us-b p27: "7 (B) COMMENTS;
  RECORD.—The Commis- 8 sion shall not, …". Hyphenation is never resolved because a number stands between the halves, and
  whole sections ((A), (B), (i) …) are glued into one paragraph. Headings get the line numbers too:
  `# 1 TITLE I—ONSHORE AND OFF-` / `# 2 SHORE LEASING AND OVER-` / `# 3 SIGHT` (one title as three H1s).
  The GPO slug "VerDate Sep 11 2014 18:05 Jan 23, 2025 Jkt 059200 PO 00000 Frm 00001 …" and "•S 2 IS" stay as paragraphs in us-a.
- bverfg p30: "Der durch Menschen verursachte Klimawandel lässt sich nach derzeitigem Stand nur 31 durch die Reduktion …",
  "indem der An- 32 stieg der Konzentration". Every Randnummer seen lands inside the first line of its
  paragraph. Cause (presumed): the margin gloss rule refuses runs with numbers, and nothing else knows a column of
  margin numbers beside running text (only `MarginNumbers` for tables).

### 3. Running headers that carry text beside the page number are not removed (verified)
Category: running headers. Hurts reading: **medium** (interrupts sentences). Systematic.
- bt-drs: 28/28 pages keep "Drucksache 20/6300 – 12 – Deutscher Bundestag – 20. Wahlperiode" (alternating
  "Deutscher Bundestag – 20. Wahlperiode – 13 – Drucksache 20/6300"). Every Bundestag Drucksache has this header, so this is
  German, not language-dependent.
- uk-act: "2 Finance Act 2023 (c. 1)" left 8× (every even page), splitting "(3) … as if so much … th" from "(b) …".
- Federal Gazette (ff-fr/ff-de): page numbers are 4 digits (6565–6802). About 59 of 238 (fr) and 49 of 252 (de) remain,
  45–49 of them glued to the first word of the next page's paragraph: "6643 afin d’évaluer certaines caractéristiques",
  "7024 betroffene Person erkennbaren Zweck". Probable cause: `Conventions::$maxPageNumberDigits = 3` (used by
  `PageNumberForm` and `PageNumberRemover`), so 4-digit gazette pages are never page numbers. This hits every FF/BBl/FF
  message of the Swiss Confederation, i.e. a Swiss convention mismatch.

### 4. Raised paragraph numbers of Swiss laws become footnote references (verified, all three languages, p1)
Category: footnotes. Hurts reading: **medium** (paragraph "2" disappears from the text and a wrong footnote "FF 2017 6565"
is attached). In fedlex-dsg the paragraph numbers "²", "³" of Art. 2 are set raised; page 1 has footnotes 1–3, so
`[^2] Elle ne s’applique pas` and `[^3] Les traitements …` point to "FF 2017 6565" and "RS 192.12". Only where a footnote with
the same number is on the page (3 cases fr, 2 de, 2 it), but it will hit the first page of most consolidated Swiss acts.
Identical in de/fr/it, so not language-dependent.

### 5. Bold text of Prince XML PDFs is garbled (verified, bverfg p1–4 and every bold heading)
Category: garbled characters. Hurts reading: **high** where it occurs (guiding principles "Leitsätze", the operative part,
the court's name). pdftohtml emits overlapping, partly repeated fragments for this fake bold
(`LLeitsätze` + `eitsätze`, `zum Beschluss des Er` + `zum Beschluss des Ersten Senats v` + …); the library concatenates
them: "1. Der Schutz des L1. Der Schutz des Lebens und der kebens und der körperlichen Unörperlichen …". `pdftotext` reads
the same page cleanly. `DoubledText` only handles doubled characters, not overlapping chunks. The regular-weight body
text of the decision is clean. All BVerfG decisions are made with Prince, so this is systematic for that source.

### 6. Tables of contents in other forms (verified)
Category: headings / lists / language-dependence. Hurts reading: low–medium.
- uk-act p3: "CONTENTS" is not a contents title (`contentsTitles` = inhalt, inhaltsverzeichnis, verzeichnis), so the
  entries are paragraphs and wrapped neighbours glue: "5 Basic rate limit … 2027-28 6 Threshold at which additional
  rate is charged 7 Dividend nil rate". Language-dependent (English title).
- ff-fr "Table des matières" and ff-de "Inhaltsverzeichnis" are **both** read as two-column tables (title | page),
  indented, readable, but wrapped entries break the table ("1.2.5 Lignes directrices … protection de" stands as a
  paragraph between two tables). Not language-dependent: de and fr come out the same.
- bt-drs p2: the column title "Seite" becomes `# Seite`, and the two-line entries 4 and 5 become H1 headings
  ("# 4 Stärkung der Widerstandsfähigkeit (Resilienz) gegenüber") while their second lines open the contents list.

### 7. Lettered sub-items "(a)", "(b)" are not lists (verified, uk-act p5, us-b)
Category: lists. Hurts reading: medium. "(3) In the case of an accounting period … — (a) the Energy (Oil and Gas) Profits
Levy Act 2022 is to apply … (b) …" is one paragraph, although the image shows (a) indented on its own line. Swiss acts
with "a." "b." and "1." "2." nested lists, in contrast, come out as perfect nested lists in all three languages.

### 8. Minor
- French compounds broken at a line-end hyphen lose the hyphen: "celuici", "avantprojet" (3×), "soustraitant" (3×),
  "luimême" (ff-fr; 8 of ~90 such words). pdftotext does the same; general dehyphenation, not a German word list. Low.
- Title blocks: fedlex "Loi fédérale 235.1 sur la protection des données" (SR number from the right margin glued
  into the title, then only "(LPD)" is the H1; same de/it). uk-act: the long enacting formula "An Act to grant certain
  duties …" is an H1; drop cap "W E , Your Majesty’s" glued after "Most Gracious Sovereign". US: "118 CONGRESS S. 2 TH 2D
  SESSION" (superscript "TH" moved).
- bt-drs: figure captions "Abbildung 4: Titelblatt …" become H2 headings.
- ff-fr p80 (one-off): the commentary sub-headings "Art. 5 Principes / Al. 2 Bonne foi et proportionnalité / Al. 3 …"
  (label left, title in a second column) became a garbled 2-column table; the German page reads them as clean
  paragraphs. In bverfg, centred section numbers "III." are paragraphs (0 headings in 106 pages).
- un-ru p5: footnotes 6 and 7 not recognised (markers 1–5 found), they and the "_______________" rule sit as
  paragraphs between paragraph 13 and its continuation on p6.
- Number formats: French "200 000.–", "0,5", "~ 60 %" and German values in the FF tables come out right-aligned and
  intact (ff-fr personnel table of section 11.1.1.1 is a clean table). English 1,234.56 not tested in a table of amounts.

## What works well (verified)
- No crash, no exception, no lost text seen in 13 documents incl. Arabic and Cyrillic; speed ~0.1–0.15 s/page.
- Swiss consolidated acts in de/fr/it: article headings "Art. 6 Principes" with chapter/section levels, numbered
  paragraphs, nested letter/number lists (a. → 1.–6.), footnotes with "RS 235.1"/"FF 2017 6565", page numbers "3 / 34"
  removed. Practically identical in all three languages — no visible penalty for French or Italian.
- Federal Council message fr vs de: almost the same block counts (1520 vs 1540 paragraphs, 314 vs 313 footnotes, 18
  tables each); headings "1.1.5 Interventions parlementaires" with levels, footnotes reliable.
- UK act: the two tables of car percentages are clean; numbered subsections "(1)", "(2)" are separate paragraphs.
- Geneva bill: headings, "Art. 158, al. 2 (nouveau)", block quotes with «…», header "PL 13000 3/10" removed.
- Russian UN resolution: headings, numbered paragraphs, footnotes; the page numbers "5/44" are removed.

## Verified vs presumed
Verified on page images or `pdftotext`: all examples quoted above. Presumed (not traced in code): the RTL cause (visual
order from pdftohtml), the 4-digit cause (`maxPageNumberDigits = 3`, the setting exists and is used by the page number
remover; not stepped through), the Randnummer cause (number rule of the margin gloss finder).
