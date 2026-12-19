# G – Municipal minutes, council protocols and agendas

12 public PDFs (9 from the interrupted run, 3 downloaded now), converted with `convert.php` (standard profile), none failed.
Sources: `pdfs/minutes/sources.tsv` (5 URLs confirmed by web search, 1 probable, 6 marked "unconfirmed"),
outputs: `out/minutes/`, page images: `img/minutes/`. A Swiss agenda (Burgdorf Traktandenliste) could not be fetched
("Document not found" body); the Vienna council agenda stands in for the agenda kind. Quotes below use structure and neutral
words only.

| Document | Kind | Lang | Pages | Seconds | Grade (1–5) | Single worst fault |
|---|---|---|---|---|---|---|
| vd-payerne-pv | Conseil communal PV, **scan + invisible OCR layer** | fr | 39 | 8.1 | **1** | 99 % of the text lost: output is 3 paragraphs ("Annexe 1", "Annexe 2", …) |
| zh-herrliberg-gv | Gemeindeversammlung minutes, **scan + OCR** | de | 21 | 0.1 | 2 | Plain-text fallback: page numbers ("2BB", "g1") stay, OCR numbers become headings "# 4'727'5OO", slide tables garbage |
| de-budenheim-ns | Gemeinderat Niederschrift, **scan + OCR** | de | 9 | 0.1 | 2 | Plain-text fallback: attendance list one paragraph; vote tally shifted "abgegebene Stimmen: 22 gültige Stimmen: / 22 ungültige Stimmen: / 0 Für den …" |
| ag-zofingen-er | Einwohnerrat (town parliament) protocol | de | 33 | 3.3 | 3 | Full-page ruled roll-call vote table (p15) flattened into one paragraph: the "X" under Ja/Nein lose their column → who voted how is lost |
| ag-obersiggenthal-er | Einwohnerrat protocol, speaker turns "Name, Funktion: …" | de | 35 | 3.1 | 3 | Bold decision items and vote results become headings torn at the line end: "# 1 Verpflichtungskredit … Oberstufenschul-" / "zentrum …" |
| zh-altikon-gv | Gemeindeversammlung minutes | de | 8 | 0.8 | 3.5 | Vote result as torn heading "# Dem Antrag … ohne Gegenstimme" / "zugestimmt."; letter-spaced "b e s c h l i e s s t :" |
| vd-vucherens-pv | Conseil communal PV | fr | 8 | 0.8 | 3 | Whole agenda 1)–9) glued into one `##` heading; item headings "1) ACCUEIL - PRESENCES" are paragraphs |
| at-stanton-prot | Gemeinderat Protokoll (Times, underlined headings) | de | 7 | 0.8 | 3 | No heading at all (105 paragraphs): centred "Punkt 2" + underlined title not seen; "Punkt 1" glued to last agenda line over the page break |
| us-bedfordhts-min | City council minutes | en | 7 | 0.5 | 3 | Title block "RECORD OF PROCEEDINGS / MINUTES OF … / MARCH 4, 2025" removed as running header **also on page 1** → document has no title |
| uk-stbees-min | Parish council minutes | en | 7 | 0.8 | 4 | Minute-book folio numbers "1571"…"1577" left in text, once glued to a list item ("Total £713.52 1574") |
| at-wien-gr | Council agenda (Einladung/Tagesordnung) | de | 10 | 1.0 | 3.5 | Bold label "Berichterstatter: …" as `#` heading at the same level as "# Post Nr. 1"; "T A G E S O R D N U N G" letter-spaced |
| de-karlsruhe-ns | Niederschrift of one agenda item | de | 1 | 0.1 | 3.5 | Header block (label column / value column) glued: "23. Juni 2026, 15:30 Uhr öffentlich Bürgersaal, Rathaus …" |

Speed: fine (≤ 0.25 s/page); Payerne's 8 s is mostly image/vector scanning of 39 scanned pages for nothing.

## Systematic weaknesses (most important first)

### 1. Scans with an invisible OCR text layer: text lost or only plain-text fallback (verified, cause verified)
Category: lost text / crash-like. Hurts reading: **high**. Systematic: municipal minutes are very often signed paper scanned
and OCR'd (3 of 12 here: Payerne, Herrliberg, Budenheim).
- Cause: the OCR text is drawn in render mode 3 (invisible). `pdftohtml -xml` drops invisible text unless called with
  `-hidden`. Checked: Herrliberg 0 `<text>` elements without `-hidden`, 2799 with it; Budenheim 0 → 342; Payerne page 2
  0 → 33. `pdftotext` does output this text.
- Herrliberg and Budenheim then hold no layout text at all, so `PdfConverter` falls back to `TextReflower` (plain text):
  readable but flat (see 2).
- **Payerne is the worst case**: a few annex pages carry *visible* text ("Annexe 1" …, 60 characters). That passes
  `PdfConverter::MIN_TEXT_CHARACTERS = 20` (an absolute count, not a share of the pages or of what `pdftotext` sees), so
  the layout path wins and the 76 000 characters of OCR text (`pdftotext` sees them) are silently dropped. No problem
  is reported.
- Likely fixes: pass `-hidden` to pdftohtml (needs a check that no document hides real junk this way, e.g. covered
  layers), and/or compare the layout text with the `pdftotext` length and fall back (or report) when the layout holds
  only a small share (here 60 of 76 674 characters).

### 2. Plain-text fallback is weak on minutes (verified, Herrliberg p1, Budenheim p1, p3, p9)
Category: paragraphs, lists, tables, page numbers. Hurts reading: **medium–high**, systematic for every OCR'd minute.
- Paragraph boundaries move by a line: "… lagen seit dem 4. November 2024 auf und" / "sind auf der Website" (Herrliberg p1);
  hyphenation not joined across the shifted break ("lei-" / "tet das Wahlbüro").
- Label/value lines lose their pairing: the Budenheim vote tally (four "label: number" lines) comes out with every
  number glued to the next label (`pdftotext` raw mode already puts the values on their own lines; `-layout` would keep them).
- Attendance list (a column of 25 names under "Erschienen sind:") becomes one paragraph, and the next labels
  "es fehlen:", "von der Verwaltung/GwB:" are glued into it.
- Page numbers left (Herrliberg "2BB", "g1" = OCR'd folio numbers), OCR'd slide numbers become `#` headings ("# 4'727'5OO",
  "# 500"), agenda-item titles glued to the next sentence ("Anfragen Es liegen keine Anfragen vor.").
- OCR misreads ("Mittwochr", "2O.OO", "Taqesordnunq") are not the library's fault.

### 3. Bold decisions and vote results read as headings, torn at the line end (verified, Obersiggenthal p8, Altikon p3, p7, Zofingen p14)
Category: headings (false) + paragraphs (torn) + hyphenation. Hurts reading: **medium**, systematic for Swiss minutes,
where the operative decision ("Beschluss") and the vote result are set bold.
- "# Der Antrag wurde einstimmig mit 34 Ja-Stimmen zu 0 Nein-Stimmen und 0-Enthaltungen an-" / "genommen."
- "# 1 Verpflichtungskredit für die Ersatzbeschaffung … Oberstufenschul-" / "zentrum in Höhe von CHF 326'915 …" —
  numbered decision items look like numbered section headings.
- Altikon: "# Dem Antrag des Gemeinderates wird ohne Gegenstimme" / "zugestimmt.", also "# Die Gemeindeversammlung".
- Cause (presumed): `HeadingDetector` accepts a bold line of body size as heading line by line; a bold *paragraph* of
  several lines ending in a sentence is not recognised as one unit. The 5b-3 rule "a line that continues the line above is
  no heading" seems not to apply to the first line itself. A rule "a bold block of ≥ 2 lines that ends with a full stop or
  a hyphenated line end is emphasised text, not a heading" would cover most cases.

### 4. Speaker turns: kept, but flattened in two different ways (verified, Zofingen p13–15, Obersiggenthal p5–8, Karlsruhe)
Category: headings / structure. Hurts reading: **low–medium**.
- Zofingen sets the speaker as a bold line of its own ("Name, Einwohnerrat") → every speaker becomes `#`, the same level as
  "# Traktandum 6" and "# ER.2025.008 …": an outline of ~110 H1 where 3 levels exist (item, business, speaker).
  Heading levels by numbering do not help because speaker lines carry no number.
- Obersiggenthal runs the bold name in ("**Name, Präsidentin:** Dann schreiten wir …"): kept as plain paragraphs, readable,
  but the bold is lost (emphasis spans exist only in table cells), so the speaker is not distinguishable in HTML/Markdown.
- Karlsruhe "**Der Vorsitzende** ruft Tagesordnungspunkt 41 auf:" — same, bold lost.

### 5. Header blocks and attendance as label/value layout (verified on 7 documents)
Category: tables / paragraphs. Hurts reading: **medium**. Mixed results:
- Good: Altikon (Vorsitz/Protokoll/Anwesend table), Obersiggenthal (bold labels, 6 rows), Zofingen (Datum/Zeit/Ort/…),
  Bedford Heights roll call (3-column table, one cell fused "Also Present: Law Dir. …").
- Bad: Vucherens (label ":" value, three columns incl. a colon column) → glued paragraphs "Présidence : … Ouverture de la
  séance : 20h00 Appel nominal : …"; Karlsruhe (label column "Niederschrift", value column of 5 lines) glued; Herrliberg
  (plain path) "Vorsitz Protokoll" / "Gemeindepräsident … Gemeindeschreiber …" — labels and values separated.
- Attendance lists with role markers (Zofingen p1–2): raised legend numbers become plain digits glued to words
  ("Einwohnerrat5, 6", "Legende1Präsident"); the list of 40 members is one table cell that runs over the page break into
  a paragraph. Presumed cause: no footnotes exist, so `FootnoteExtractor` has nothing to claim and the raised digits are
  joined as text (C-legal saw the opposite, raised numbers turned into footnote refs).

### 6. Agenda (Traktandenliste / ordre du jour / TO) handling (verified)
Category: lists / headings / TOC. Hurts reading: **medium**.
- Vucherens p1: the agenda "1) … 9)" (bold numbers, plain titles) is glued into one `##` heading line.
- Obersiggenthal p1: "Behandelte Geschäfte … Seite" (a real table of contents with page numbers) is not detected as TOC;
  wrapped entries glued: "… in den Sommerfe- 8 rien 4 2025/10 Motion …" (page number inside the hyphenated word).
- Altikon p1: item "1. Wahl von 2 Stimmenzähler:" with the answer in a right column "1. … 2. …" → heading "# 1. Wahl von 2
  Stimmenzähler: 1. <name>" and "2. <name>" as a paragraph.
- Altikon p3: a numbered item heading that wraps onto a line starting with a date gives two headings: "# 3. Genehmigung … per"
  / "# 1. Januar 2023" (a wrapped line starting "1." is read as a new numbered heading).
- St Anton, Vienna, St Bees: "Punkt n" / "Post Nr. n" / "39/25 TITLE" — St Bees and Vienna detected well (H1 per item);
  St Anton not at all (see 7).
- Vucherens: agenda item headings "1) ACCUEIL - PRESENCES" (bold caps, body size) stay paragraphs; Markdown escapes them as
  "1\)". UK sub-items "(a)Text" without a space after the marker are not list items and are glued ("(g)… (h)… (i)…").

### 7. Headings marked only by centring or underline are missed (verified, St Anton p1–2, Bedford Heights p1, Karlsruhe)
Category: headings (missed). Hurts reading: **medium**, systematic for typewriter-style minutes (Times, no bold).
St Anton: "Punkt 2" centred + an underlined title of body size → 0 headings in 7 pages. Bedford Heights: bold underlined
"CONSIDERATION OF MINUTES …:" stays paragraph while run-in "FINANCE COMMITTEE, Chairwoman …: … reported that" becomes a
heading **torn mid-sentence** ("reported that" / "we will be planning …"). Presumed cause: underline (a drawn rule under the
text) and centring are not evidence for `HeadingDetector`.

### 8. Repeated title block removed even on its first page (verified, Bedford Heights)
Category: running headers / lost text. Hurts reading: **medium**. The 4-line title repeated on all 7 pages is correctly a
running header on pages 2–7, but is also removed on page 1, so the document has no title at all. Likely systematic for US/UK
minutes that repeat their title block (and for any report with a repeated cover header). Fix idea: keep the first occurrence
when it stands at the top of page 1 and is larger than the body.

### 9. Smaller faults
- Letter-spaced titles not collapsed: "G e m e i n d e v e r s a m m l u n g", "b e s c h l i e s s t :", "P r o t o k o l l",
  "Ö f f e n t l i c h", "T A G E S O R D N U N G" (4 documents; systematic in German-speaking minutes). Search and reading
  suffer. A collapse rule (single letters separated by single spaces, ≥ 5 letters) is cheap.
- A full-page ruled table not read (Zofingen p15, verified on the image: 6 columns, drawn grid, header row repeated), while
  the same table's pieces on p14 and p16 are read. The page-15 version comes out as one paragraph; the "X" marks lose their
  column. Cause unknown (presumed: a page that is all table gets no body/frame, or the grid without amounts is refused).
  A table continued over pages is also not joined (3 separate tables).
- Folio numbering of a minute book (St Bees "1571"…"1577", Herrliberg "288") is not a page numbering scheme starting at 1
  and stays in the text; elsewhere page numbers and footers ("- 8 -", "PV CC du … 2/8", "Protokoll der 14. Sitzung vom …")
  are removed correctly.
- French inclusive writing: the middle dot of "candidat·e" (U+F0D7, Symbol font) disappears → "candidat e", "scrutateur rice"
  (Vucherens throughout).
- Signature blocks: two signatories side by side become one line "Die Gemeindepräsidentin: Der Gemeindeschreiber:" and
  "1. Stimmenzähler 2. Stimmenzähler" (Altikon p8), pairing lost; Bedford "APPROVED:\_\_\_\_… Council President …" keeps
  escaped underscores in Markdown. Low impact.
- Roll-call vote lines (Bedford) "Roll Call: Yeas - … Nays - None 7 yeas - 0 nays Motion carried" glued — readable, low.

## What works well
- No crash on 12 documents; speed fine.
- Body text of born-digital minutes is complete and in order; paragraphs mostly right (St Bees, Bedford, Vucherens, Altikon).
- Numbered minute headings "39/25 TITLE" (St Bees), "Post Nr. n" (Vienna), "Traktandum n – …" (Zofingen) are found.
- Running headers/footers and page numbers are removed in the born-digital documents (Obersiggenthal, Vucherens, Zofingen,
  Bedford, St Anton).
- Label/value header blocks with bold labels or wide gaps become clean 2-column tables (Altikon, Obersiggenthal, Zofingen).
- Small amount tables inside minutes are good (Altikon cost table, daily-capacity table with bold row labels, Vienna grants
  list, Zofingen roll-call pages 14 and 16 with Ja/Nein/Enthaltung columns).
- Bullet lists in minutes (St Bees, Altikon "Mitteilung an:") are lists.

## Relation to C-legal
- Confirms: raised numbers are mishandled (C-legal: turned into footnote refs; here, without any footnotes, glued as digits
  "Einwohnerrat5, 6" — the opposite failure of the same missing concept "raised number that is no footnote marker").
- Confirms: running material that is not a 1-based page number stays (C-legal: 4-digit BBl page numbers; here folio numbers
  1571… of a minute book).
- Contradicts partly: C-legal found running headers left (Bundestag); here running headers were removed well, but too well on
  page 1 (Bedford title).
- New, not in C-legal: invisible OCR layers (pdftohtml without `-hidden`), bold paragraphs as torn headings, letter-spaced titles.

## Does "minutes" need anything of its own?
Mostly **no** — the big faults are general and fixing them helps every kind: (1) read invisible OCR text / fall back when the
layout holds a small share of the text; (2) a bold multi-line block ending in a sentence is emphasis, not a heading; (3)
underline/centring as heading evidence; (4) collapse letter-spacing; (5) keep the first occurrence of a repeated title;
(6) emphasis spans in running text (speaker names, decisions); (7) label/value blocks with a colon column as tables.
What would be minutes-specific, as a project profile with `BlockKind::Custom` + `meta` (already available since 6d), not new
closed block kinds:
- `speaker-turn` (meta: speaker, role) for "Name, Funktion: text" or a bold name line — a regex/geometry stage per house
  style; it would also fix the H1 flood of Zofingen.
- `decision` / `vote-result` (meta: yes/no/abstain counts) — useful for search and data, not needed for readability.
- agenda items as headings with levels from "Traktandum n" / "TOP n" / "Punkt n" / "n/25" patterns.
These fit the existing custom-kind and stage-ordering mechanisms; no schema change is needed.

## Verified vs presumed
Verified on page images or `pdftotext`/`pdftohtml` output: all faults in the table, items 1–9 except where "presumed" is
written (causes in 3, 5 attendance, 7, 9 Zofingen p15). The `-hidden` cause in 1 is verified by counting `<text>` elements;
`MIN_TEXT_CHARACTERS = 20` read in `src/PdfConverter.php`.
