# A – Five sample PDFs (GAV, three GdPicture files, Crystal Reports sheet)

Sources: `docs/private-artefacts/quality-review-samples/` (private submodule; until 2026-12-22 the ignored folder `docs/session-notes/2026-12-19-mz-quality-review/`). Library output in
`out/samples/`; my experiments in `out/samples2-hidden/`, `out/samples2-hidden-novec/` and `out/samples2-hidden-x3/`
(scripts and page images in `A/`). Personal data are not quoted here: the GdPicture files and the data sheet hold
names, addresses and contract or registration numbers of private persons.

Legend: **[V]** checked on the page (page image, `pdftotext -layout`, `pdftohtml -xml`) or in the code;
**[P]** presumed, not proved.

---

## 1. The three GdPicture files (enrolment form 2 p., framework agreement 4 p., assignment contract 1 p.)

### What the files are [V]
- Producer "GdPicture Managed PDF Plugin 4.5", one font only (`GDPFNTC-CourierNew`, CID, embedded), at **16 font
  sizes from 1 to 29** for one and the same body text (`pdffonts`, fontspecs of `pdftohtml -xml`).
- `pdfimages -list`: each page is a **full-page 600 dpi JBIG2 stencil (4966×7016) plus a 300 dpi JPEG** (colour parts:
  logo, QR code, stamp). The visible page is an image. The text is an **invisible OCR layer** (text render mode 3) over
  it: `pdftohtml -xml -i` gives **0 `<text>` elements**, `pdftohtml -xml -i -hidden` gives 187 / 956 / 3361, and
  `pdftotext` sees the text. (The files went through rasterise + OCR, probably in an e-signature step; a VIDsigner
  stamp is in the OCR text.)
- OCR fragments are about **one word each** (3361 fragments ≈ 3597 bbox words on 4 pages). Each word has its own font
  size, and its **height is reported at about a third of the real glyph height**: 4–6 px at zoom 1.5, while the line
  pitch is about 15 px (9–10 pt text). Baselines move 1–2 px from word to word.
- The framework agreement is set in **two justified columns** with a 34 px gutter (left column ends at x≈433, right
  column starts at x≈468), numbered sections ("1.", "1.1."), bullet lists and one footnote. The enrolment form is a
  form with two columns of label/value pairs, then small print.

### Why they become 2467 / 455 / 92 paragraphs [V]
1. **Layout path:** `PopplerPdfTextExtractor::extractLayout` runs `pdftohtml -xml -i -stdout` **without `-hidden`**,
   so the layout has no text. `PdfConverter::structureWithLayout` finds too little text and returns null
   (line 125). This happens **silently**: the run reports no problem (`problems: []` in the log), unlike the other
   fallbacks.
2. **Plain text fallback:** `extractText` runs plain `pdftotext` (reading-order mode, no `-layout`). Because every word
   has its own font size and baseline, pdftotext splits the lines into one or two words: **2694 non-empty lines for
   4 pages** (with `-layout` it is 350). The order is also jumbled, with the words of both columns and of the margin
   mixed ("nr / weitere / allfällige zwischen Randstad / den / # Ferienzuschlag, ..."). `TextReflower` then makes
   almost every line a paragraph: a line far shorter than the usual width that ends early counts as a paragraph end.
   Some single words become headings (30 "headings" in the agreement). **Result: unreadable.** No word is lost, but
   the order is destroyed.

### What happens once the text reaches the layout path (experiments) [V]
- With a `pdftohtml` wrapper that adds `-hidden` (`A/bin/pdftohtml`): the layout path is taken, but **almost all
  text disappears** (agreement: 9 paragraphs, a few OCR noise strings). The cause is
  `PopplerXmlLayoutReader::MAX_UNREADABLE_HEIGHT = 5.0`: every fragment ≤ 5 px high is dropped as "lettering of a
  drawing", and most OCR words are 4–5 px high. (Taking out `VectorFigureStage` changed nothing.)
- With a wrapper that also triples the heights (`A/bin2/`, a hack to imitate real glyph heights):
  - All text is there and the **sentences are in order within a line**. Bullet lists come out ("Stammdaten …",
    "Ausbildung …"), the privacy-policy small print is readable, and part of the form becomes a 4-column table
    (label/value/label/value).
  - **The two columns are still woven line by line** ("Die vorliegende Rahmenvereinbarung regelt die vertragliche
    Beziehung Der Arbeitnehmer ist persönlich gegenüber …"), although the gutter is 34 px [V on output]. The cause is
    not proved [P]: either the column analysis does not cope with one-fragment-per-word rows, or the uneven baselines
    or heights break its row measure.
  - False headings come from the jittering OCR font sizes ("# I Wohnort", "# Vorstellungstermi"). There is OCR noise
    from form rules and boxes ("I", "'", "â") and OCR misreadings inside words. Those come from the OCR, not from the
    library.

### What the library would need to read them well
1. Detect an **invisible OCR text layer** (no text without `-hidden`, text with it; or a page-filling image plus
   text) and run `pdftohtml -hidden` for it. The cheapest step would be to always pass `-hidden` and drop only real
   white-on-white text another way, but that is risky for normal PDFs that hide text on purpose. [P]
2. For OCR layers, take **heights from the line geometry, not the font size**: the line pitch, or the bbox from
   `pdftotext -bbox-layout`, which groups OCR words into lines and blocks. Do not apply `MAX_UNREADABLE_HEIGHT` and the
   style-based heading rules to them: one font, sizes are noise, there is no bold.
3. **Merge word fragments into runs** before the column analysis, by baseline tolerance and word gap. Then check that
   the 34 px gutter is found.
4. At least: if the plain path is used, use `pdftotext -layout`, or `-bbox-layout` blocks, instead of reading-order
   mode. Report the silent fallback as a problem ("layout holds no text, using plain text").
5. Heading detection on OCR must lean on numbering ("1.", "1.1.") and short lines alone, because there is no bold
   and no reliable size.

| Fault | Doc / page | Example | Category | Reading | Scope |
|---|---|---|---|---|---|
| One word per paragraph, order jumbled | all 3, every page | "weitere / allfällige zwischen …" | wrong reading order, paragraphs torn | high | systematic for OCR-layer PDFs (GdPicture, scanners, e-signature services) |
| Invisible text ignored by the layout path | all 3 | 0 `<text>` without `-hidden` | lost text (layout) / missing concept | high | systematic |
| OCR words ≤ 5 px dropped | all 3 (with `-hidden`) | — | lost text | high | systematic, threshold `MAX_UNREADABLE_HEIGHT` |
| Silent fallback | all 3 | `problems: []` | observability | medium | systematic |
| Columns woven (after the hack) | agreement p1–4 | "… vertragliche Beziehung Der Arbeitnehmer ist …" | columns | high | presumed systematic for OCR word fragments |

---

## 2. GAV Personalverleih (InDesign, 38 p., A5-like 419×595 pt)

Overall: **mostly readable**. Articles, numbered paragraphs ("1", "1bis", "2" in the margin) and the two small wage
tables of Art. 20 come out well. Speed 2.9 s. The main faults:

| # | Fault | Page | Example | Category | Reading | Scope |
|---|---|---|---|---|---|---|
| G1 | **Pages 30–35 (Anhang 2: wage calculation tables, the core figures) are completely missing**, with no hint | 30–35 | "Ungelernte, bis 19 Jahre oder ab 50 Jahre" | lost text, tables, rotated | **high** | systematic for rotated (landscape) tables on portrait pages |
| G2 | Bullet "·" (U+00B7 + tab) not taken as a list marker; items glued into the paragraph | 6, 7, 8, 16, … (≈ 29 items in 13 paragraphs) | "… die: · Inhaber einer … · und deren Hauptaktivität …" | lists | medium-high | systematic (marker vocabulary `[•–-]` only) |
| G3 | All 66 headings are level 1; the label "Art. 1" is a separate paragraph above its title | whole doc | "Art. 1" / "# Räumlicher Geltungsbereich"; "# 1. Allgemeine Bestimmungen" same level | headings (level, split) | medium | systematic for laws and contracts with "Art. N" on its own line |
| G4 | Anhang 1 (two-column table Branche / GAV, rules between groups only): branch glued to all its GAV names | 28–29 | "Gesundheitswesen Aargauer Kantonsspitäler Case per anziani …" | tables missed, paragraphs glued | medium | systematic for ruled-row two-column lists |
| G5 | Anhang 3 postcode table: right half code+place in one cell; where the left list ends, all further right rows fuse into one cell | 36–37 | "1267 Coinsins 1271 Givrins 1272 Genolier …" | tables garbled | medium | probably systematic for side-by-side lists of unequal length |
| G6 | Cover: date as `# 9. Februar 2024`, the real title "Gesamtarbeitsvertrag Personalverleih" a paragraph; no document title; cover graphic labels "Weiterbildung / Sozialfonds / Vollzug / Datenbank" as paragraphs | 1–2 | — | headings, figures | low-medium | common on designed covers |
| G7 | Part title pages keep their running header and page number as text or heading | 5, 6, 7, 28 | "# 6 ZWEITER TEIL", "Vertragstext 2024-2027 7" | running headers | low | one-off per section opening (normal pages are clean) |
| G8 | Table of contents is a table, not a table of contents block; two page numbers glued to the title | 3–4 | "Präambel 6", "Art. 36 Prüfinstanzen 24" with an empty page cell | table of contents | low | probably systematic for dot-less TOCs |
| G9 | Notes at the foot of p16 have no markers in the text and stay paragraphs "1 Für den Kanton Neuenburg …" | 16 | — | footnotes | low | the PDF has no markers there; acceptable |
| G10 | Word split by kerning | 7 | "An wendung" | garbled | low | one-off (poppler) |

Root causes:
- **G1 [V]:** the pages are not rotated (`pdfinfo` rot 0), but the table text is set at 90°. `pdftohtml` reports every
  fragment with `width="0"`, and `PopplerXmlLayoutReader::isRotated` (letters narrower than 0.15 × height = "street
  names on a map") drops all of it. `FigureHintInserter` gives no hint, so the reader cannot even tell that 6 pages
  are missing. Need: read rotated text, for example by rotating such pages (a page whose text is mostly rotated) and
  running `pdftohtml` again, or by reading `pdftotext -bbox` in rotated form. At the least, emit a hint "page holds
  rotated text that was not read".
- **G2 [V]:** `ListMarker::BULLET_PATTERN` and the related patterns know only `• – -`. Middle dot `·`, `▪`, `●`, `■`,
  `◦` and `‣` are common in InDesign and Word documents.
- **G3 [P]:** the article label is orange and of a lighter weight on its own line; the library does not use colour,
  and nothing joins a label line ("Art. N", "§ N") to the bold title below it. The levels come from style: chapter
  ("1. Allgemeine Bestimmungen") and article titles are the same bold size, so both get level 1. The numbering ("1.")
  and the printed TOC do not raise the chapter.
- **G4/G5 [P]:** text-cell tables without vertical rules, and side-by-side lists of unequal length, are outside the
  tuned table shapes.

Works well [V]: numbered paragraphs with raised margin numbers ("1bis") stay with their text; justified text is
cleanly joined, including soft hyphens ("Betriebs­leiter" → "Betriebsleiter"); the Art. 20 wage tables are correct
(row headers, values); the letter lists of Art. 29 are list items; normal page numbers and running headers are
removed on body pages; the one real footnote (p20) is a footnote.

---

## 3. Crystal Reports data sheet ("Diploma Supplement" of a CAS, 2 p.)

Overall: **good**. Readable and in order, in 0.1 s.

| Fault | Page | Example | Category | Reading | Scope |
|---|---|---|---|---|---|
| Largest bold line "Diploma Supplement" (21 px, the title) is a paragraph; the subtitle becomes h1; no document title | 1 | — | headings | medium | systematic: `HeadingDetector::MIN_STYLE_OCCURRENCES = 2`, so a style used once is no heading [V code; link P] |
| First hyphen item of a group after a long lead-in line is a paragraph "\- Das sich wandelnde Umfeld"; the rest are list items | 1 (2 of 6 groups) | "\- Grundlagen digitaler Wandel" | lists | low-medium | systematic: the first item after a lead-in line longer than "short" [P, cf. `ListDetector::mayStartAList`] |
| Group title on the next page glued to the last list item | 1→2 | "… für die sozialen Medien Abschlussmodul" | paragraphs glued over a page break | medium | systematic for lists over a page break |
| Label 2.1 and its value on the next line glued into one paragraph | 1 | "2.1 Bezeichnung … (in der Originalsprache) Certificate of …" | form structure | low | systematic for form sheets |
| Signature block (two columns: place/date, function, name) read row by row and glued | 2 | "Programmleitung Weiterbildungskoordination" | columns | low | systematic for signature blocks |

Works well [V]: section 1 (number | label | value) became a correct 3-column table; numbered section headings
"1." to "3." are h1; most hyphen lists are lists; no garbled characters.

---

## Summary of systematic weaknesses (most severe first)
1. **OCR text layers (scans, rasterised e-signed PDFs) are not read through the layout path.** No `-hidden`, then
   heights below 5 px are dropped, then the plain fallback in reading-order mode gives one word per paragraph.
   Silent. [V]
2. **Rotated text is dropped without a trace.** Six pages of wage tables are missing from the GAV. [V]
3. **List marker vocabulary is narrow** (`·` and other bullets not known). [V]
4. **Heading structure of legal texts:** "Art. N" labels are split from their titles, all headings are level 1, and a
   title in a style used once is not a heading. [V output; causes partly P]
5. Tables without vertical rules or with side lists of unequal length are missed or fused. [V output, cause P]
