# F – Official journals and gazettes (two-column and others)

11 public PDFs, converted with `convert.php` (standard profile), none failed. Sources: `pdfs/journals/sources.tsv`
(URLs of EUR-Lex and Légifrance unconfirmed: EUR-Lex answers with a bot challenge, not tried or circumvented; the
Bundestag and OffeneGesetze URLs confirmed by HEAD with identical size). Outputs: `out/journals/`, page images:
`img/journals/`.

**What turned out to be two-column:** the modern OJ L (GDPR 2016), the OJ C Commission guidelines (2011), the
electronic JORF (2023) and the consolidated EU text are **single column**. Two columns below a full-width head:
the OJ C EESC opinion (en, de) and both Bundesgesetzblatt issues. The Bundestag Drucksache 19/25160 holds a
two-column synopsis (a table by design). A pre-2014 two-column OJ L could not be fetched (EUR-Lex).

| Document | Kind | Lang | Pages | Seconds | Grade (1–5) | Single worst fault |
|---|---|---|---|---|---|---|
| bgbl-2020-jstg | BGBl. I 2020 Nr. 65 (OffeneGesetze copy), 2 columns | de | 112 | 13.4 | 1 | Columns interleaved line by line, every line its own paragraph: "18\. § 52 wird wie folgt geändert: recht zuständigen oder von der Landes-" (p5) |
| bgbl-2020-corona | BGBl. I 2020 S. 1512, 2 columns | de | 5 | 1.2 | 1.5 | Columns interleaved: "Der Bundestag hat mit Zustimmung des Bundes- der Absetzung für Abnutzung in gleichen Jahresbe…" (p1) |
| c-eesc-gdpr-deu | OJ C 229 EESC opinion, 2 columns | de | 8 | 2.1 | 2.5 | Footnotes of both columns fused into a false table: "\| ( 2 ) COM(2012) 9 final. ) COM(2012) 10 final. \| Europäischen Parlaments …" (p2) |
| c-eesc-gdpr-eng | same | en | 8 | 2.0 | 3 | Footnote area of two columns interleaved: "( ) These communications … ‘establish a 5 comprehensive … ( 1 ) COM(2012) 11 final. protection is …" (p2) |
| c-horiz-eng | OJ C 11 Commission guidelines, 1 column | en | 72 | 13.6 | 3 | Footnote digits displaced: "( 1 ) OJ L 24, 29.1.2004, p. 1. ) See Article 3(4) … the ( 2 Commission examines" (p4); ToC as tables with dot leaders |
| jorf-20230930-p000 | JORF complete issue, 1 column | fr | 233 | 80.6 | 3 | Running header "30 septembre 2023 JOURNAL OFFICIEL DE LA RÉPUBLIQUE FRANÇAISE Texte 10 sur 133" left 232× |
| oj-1995-dir46-eng | consolidated EU directive (CONSLEG) | en | 25 | 1.8 | 3 | Header "1995L0046 — EN — 20.11.2003 — 001.001 — 2" left 25×, once glued into the amending-acts list |
| oj-gdpr-eng | OJ L 119 GDPR, 1 column | en | 88 | 12.9 | 3.5 | OJ footnotes never footnotes, two glued ("(3) Position … (4) Directive 95/46/EC …"); recitals torn by them (7×) |
| oj-gdpr-deu | same | de | 88 | 13.2 | 3.5 | same; plus letter-spaced section titles "# Infor m ationspf lic ht und Re cht auf A uskunf t" |
| bt-drs-19-25160 | Bundestag Beschlussempfehlung with synopsis | de | 214 | 25.9 | 3.5 | Running header with page number "Deutscher Bundestag – 19. Wahlperiode – 3 – Drucksache 19/25160" left on every page, 50× glued into a paragraph |
| bt-drs-16-1 | Bundestag Antrag, 1 column | de | 2 | 0.2 | 3.5 | Five signature lines one false heading "# Dr. Angela Merkel, Michael Glos und Fraktion Franz Müntefering …" |

Speed: 0.1–0.15 s/page, except JORF 0.35 s/page (233 pages in 81 s; many short texts, 576 headings). Acceptable.

## Systematic weaknesses (most important first)

### 1. Two-column gazettes with indented legal amendments are not split into columns (verified, both BGBl)
Category: columns / reading order. Hurts reading: **high** (text unreadable). Systematic for the Bundesgesetzblatt
(and presumably any two-column amending-act gazette: Swiss AS before 2019, Austrian BGBl before 2004).
- bgbl-2020-corona p1: the first line of the left column is joined with the first of the right one; the Inhaltsübersicht
  ends as "Kinderbonus Artikel 12 Inkrafttreten"; § 110 (1) runs into "(52) § 110 … (BGBl. I S. 1512) ist Vorauszahlungen
  für den Veranlagungszeitraum 2019 zugrunde gelegte …" (p2). Page 3 is mostly right, so it is not total.
- bgbl-2020-jstg p5: the same interleaving, and in addition every printed line is its own paragraph with its hyphen
  kept ("Fassung des Artikels 1 des Gesetzes vom" / "21\. Dezember 2020 …", "Arti-" / "kels 1"). The running header
  "Bundesgesetzblatt Jahrgang 2020 Teil I Nr. 65, ausgegeben zu Bonn am 28. Dezember 2020 3099" stays on all 111 pages.
- The poppler fragments are clean per column (verified in `pdftohtml -xml`: left column ends at x≈440, right starts at
  481–523, gutter ≥ 40 px), so the cause is the library. **Presumed cause:** `ColumnBandFinder` requires that "the right
  piece starts at the same place in all [rows]"; in an amending act the right column's lines start at 481, 499, 523, …
  (a), aa), quoted text indented). The EESC opinion, whose paragraphs are flush left, is split correctly. Rows of the two
  columns are also not baseline-aligned in the BGBl. Why jstg gets one paragraph per line is not clear (Ghostscript
  re-distilled copy; line pitch measured on interleaved rows?).

### 2. Footnotes of the EU Official Journal are never read as footnotes (verified, all 5 OJ documents)
Category: footnotes / paragraphs torn. Hurts reading: **medium**, in two-column pages **high**. Systematic for every OJ
(and probably for any publisher that writes a raised digit inside text-size parentheses "(¹)").
- oj-gdpr-eng: 0 footnotes. Markers stay "(1)" in the text, notes are paragraphs; notes 3 and 4 of p1 are one paragraph;
  7 recitals are torn at a page break by the notes standing between their halves (e.g. "… household activities could
  include" after "(1) OJ …"; de: 6).
- c-horiz-eng p4: "( 1 ) OJ L 24, 29.1.2004, p. 1. ) See Article 3(4) of the Merger Regulation. … the ( 2 Commission
  examines": the raised digit of note 2 is placed on another line; markers in the text become "( 6 )".
- c-eesc (two columns): the note areas at the foot of both columns are read across: en p2 "… ‘establish a 5 comprehensive …
  ( 1 ) COM(2012) 11 final. protection is consistently applied’ …"; de p2 the notes 1–6 become a two-column table.
- **Presumed cause:** `FootnoteMarker`/`PopplerXmlLayoutReader` expect a bare raised number; "(", raised digit, ")" as three
  fragments is not a marker, so `FootnoteExtractor` never links the notes; the foot area across two columns is then
  treated as one block of rows (one row = left note line + right note line).
- Confirms C-legal's general finding that numbered note formats other than the Basel ones are missed (C-legal: UN "____"
  notes; here OJ "(¹)").

### 3. Running headers without a plain page number stay (verified, JORF, BT-Drs, consolidated EU, jstg)
Category: running headers. Hurts reading: **medium** (noise on every page; **high** where glued mid-sentence).
- JORF: "30 septembre 2023 JOURNAL OFFICIEL DE LA RÉPUBLIQUE FRANÇAISE Texte 10 sur 133" 232× (the page number is
  replaced by "Texte N sur 133").
- bt-drs-19-25160: "Deutscher Bundestag – 19. Wahlperiode – 3 – Drucksache 19/25160" on all 214 pages, 50× glued into a
  paragraph. **Confirms C-legal** (bt-drs 20/6300): the "– n –" number between two text runs on one line is not taken.
- oj-1995-dir46-eng: "1995L0046 — EN — 20.11.2003 — 001.001 — 2" on all 25 pages (number at the end of a code line).
- Works well: the OJ header "4.5.2016 EN Official Journal of the European Union L 119/1" and "C 229/90 EN …" is removed
  on every page of all 5 OJ documents (0 left), and "1512 Bundesgesetzblatt …" in the corona BGBl.
- **Presumed cause:** the page number analysis needs a number it can read as the page number; repeated lines whose
  only varying part is "Texte N" or a dash-framed number between two texts are not covered by `RepeatedLines`.

### 4. Soft hyphens (U+00AD) at line ends become a space (verified, OJ and C series)
Category: hyphenation. Hurts reading: **medium** (in HTML the soft hyphen is invisible, so the reader sees "Aus schuss",
"technolo gically"). Systematic for the Arbortext/PDFlib OJ (all languages).
- Counts of "U+00AD + space": oj-gdpr-de 134, oj-gdpr-en 39, c-eesc-de 196, c-eesc-en 19, c-horiz-en 65.
- `pdftotext` shows the line ending in U+00AD ("communi­"), so poppler delivers it; the line joiner only knows "-".

### 5. Real hyphens at a line end are dropped in English and French compounds (verified)
Category: hyphenation / language-dependence. Hurts reading: **low**, but systematic outside German.
- "vis-àvis" (GDPR recital 173), "rapporteurgeneral" (EESC), "sousdirecteur/-direction/-directrice" 5× against 80 right,
  "sapeurspompiers" (JORF sommaire). German compounds ("Bundes-rates") come out right.
- **Presumed cause:** the joiner treats a line-end hyphen before a lower-case word as a syllable break (right for German
  word division, wrong for hyphenated compounds); no dictionary.

### 6. Structure of EU acts: labels and levels (verified, GDPR en/de)
Category: headings / lists. Hurts reading: **low to medium**.
- "CHAPTER I", "Section 1", "Article 1" are paragraphs; the titles below them are all `#` (level 1), so chapter, section
  and article titles have the same level and the article number is detached from its title.
- Recitals: (1)–(3) of p1 are a two-column table, (4)–(173) plain paragraphs (inconsistent within one document).
- The citations "Having regard to …" (six short paragraphs) are glued into one paragraph with "Whereas:".
- Numbered paragraphs of articles: "1. … 2. …" sometimes list items, sometimes paragraphs "3\. …" in the same article.
- Letter-spaced bold section titles come from poppler in pieces and stay so: "Transparency and modali t ie s",
  "# R ig ht to ob je ct an d automated individu a l de c is i o n -maki ng", EESC "4.23 A r t i c l e 1 9 ( 1 )"
  (`pdftohtml` already gives "modali t ie s"; a repair would need joining of single-letter runs).

### 7. Smaller points
- c-horiz-eng: the table of contents is read as 5 tables with the dot leaders kept ("1.1. Purpose and scope . . . . | 4"),
  not as a table of contents.
- JORF sommaire: entries 9 and 10 glued ("… autonomie financière 10 Décision du 27 septembre 2023 …").
- bt-drs-16-1: "# 16. Wahlperiode 18. 10. 2005" and the signature block are false headings; printer imprint kept.
- oj-1995-dir46-eng: amending-acts table on p1 not read ("Official Journal No page date" / "►M1 Regulation … L 284 1
  31.10.2003 Council of 29 September 2003 1995L0046 — EN …").
- "u n v e r ä n d e r t" in the BT synopsis (letter-spaced in the PDF; same cause as 6).

## What works well (verified)
- **Two-column reading order below a full-width head** where columns are flush (c-eesc en/de p1): the head, then the left
  column, then the right; paragraph 1.5 continues correctly across the column break ("never­ theless").
- **Two-column synopsis** of the Bundestag (bt-drs-19-25160 p20, p80): one table "Entwurf | Beschlüsse des 7. Ausschusses"
  per page, rows aligned by item, bold changes kept bold — very readable. 1136 table rows.
- OJ running header removed in all OJ documents; paragraphs continue over page breaks where no footnote stands between.
- JORF: "Art. 9. – …" paragraphs, NOR lines, visas and signatures in the right order; text headings ("# Décision du 27
  septembre 2023 …") correct; 233 pages without error.
- No crash, no lost text found in the sampled pages (a suspected loss in bt-drs-16-1 turned out to be present).

## Verified vs presumed
Verified on pages (image and/or `pdftotext -layout`, `pdftohtml -xml`): bgbl-corona p1–3, jstg p5, c-eesc en p1/p2/p6,
de p2, c-horiz p4/p10, oj-gdpr en p1/p33 and section titles, jorf p1–3/p20, bt-drs-16-1 p1, bt-drs-19-25160 p1/p3/p20/p80,
oj-1995 p1. Counts (headers, soft hyphens, torn paragraphs) by grep over the whole Markdown. Presumed: the causes named
above (code read only for the `ColumnBandFinder` docblock); that the BGBl fault extends to other amending-act gazettes.
