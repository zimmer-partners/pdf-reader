# B: academic and long-form text

Sources: `pdfs/academic/sources.tsv` (9 PDFs). Outputs: `out/academic/`. Page images: `img/academic/`.
Seconds = a solo run on the developer machine (poppler 26.10); the first runs were in parallel and slower.

| Document | Kind | Pages | Seconds | Grade (1-5) | Single worst fault |
|---|---|---|---|---|---|
| arxiv-attention.pdf | arXiv / NeurIPS, single column LaTeX | 15 | 2.3 | 3 | All numbered subsection headings ("3.1 Encoder and Decoder Stacks", "3.2.1 Scaled Dot-Product Attention") are paragraphs; the copyright line is the H1 |
| arxiv-resnet.pdf | CVPR, two-column LaTeX | 12 | 1.7 | 2 | Labels from vector figures are woven into the body text ("We 20-layer present a residual learning", "we image image image insert shortcut connections"); on p2 and p9 every line is its own paragraph |
| plos-one.pdf | PLOS ONE, publisher layout | 21 | 3.7 | 3 | Run-in headings take the whole first line as the heading ("#### Biomass data. Biomass data were collected and archived using a standardized protocol"), which tears the sentence |
| rfc9110.pdf | RFC (xml2rfc), long | 194 | 20.0 | 3 | The footer "Fielding, et al. Standards Track Page N" stays in the text 194 times and tears the paragraphs at page breaks |
| thinkpython.pdf | LaTeX book, code, long | 244 | 17.8 | 2 | Running headers become H1 headings ("# 4 Chapter 1. The way of the program", 95 times) and code loses its line breaks and indentation |
| un-hrc.pdf | UN report (Word), numbered paragraphs, 84 footnotes | 22 | 2.9 | 4 | Lettered sub-paragraphs "(a)".."(h)" become H2 headings, cut after their first line |
| de-skript-ulm.pdf | German lecture script (LaTeX, formulas) | 51 | 6.4 | 2 | Umlauts are broken throughout ("Mathematik f¨ur Biologen", "Universit¨at", 206 times) |
| de-greifswald-hinweise.pdf | German university guide (Word) | 8 | 0.9 | 3 | The entries of the contents list are H1 headings while the real heading "1. Anmerkungen:" is a paragraph; a body line on p2 is a false heading |
| de-jena-leitfaden.pdf | German university guide (Word/Distiller) | 11 | 0.9 | 4 | A two-column list of abbreviations is glued into one paragraph ("o. O. ohne Ort ... o. J. ohne Jahr ... Ders./Dies. ...") |

No crash on any of the 9 PDFs. A non-PDF file (an HTML error page saved as .pdf) gives a clean `TextExtractionFailedException`.

## Systematic faults (most important first)

### 1. Separate diacritics are not composed (garbled characters, high, systematic)
- de-skript-ulm, all pages: "Mathematik f¨ur Biologen", "Vollst¨andige Induktion", "gegen¨uber" (206 occurrences). plos-one p1 and the references: "Andreas Mu¨ ller", "Ho¨ rren", "O¨ ckinger" (27). arxiv-resnet: 1.
- Verified: `pdftotext` gives "Mathematik für Biologen". `pdftohtml -xml` gives `Mathematik f¨` + `ur Biologen` (a spacing diaeresis U+00A8 and then the base letter, in two fragments). The library joins the fragments but does not compose "¨"+"u" into "ü".
- This hits every LaTeX document with OT1 Computer Modern fonts (most older German math scripts and many arXiv papers) and some publisher PDFs. The German text is hard to read and impossible to search. Cheap cause and fix: compose a spacing accent (¨ ´ ` ˆ ˜ ¸) with the letter next to it, also across a fragment border and a stray space.

### 2. Running headers and footers that hold text are not removed (high, systematic)
- thinkpython: the even page header "N Chapter K. Title" becomes an H1 heading 95 times (`# 20 Chapter 3. Functions`, `# xiv Contents`, `# vii`). The odd page header "1.3. The first program 3" stays as a paragraph 77 times. Both stand in the middle of the text.
- rfc9110: the footer "Fielding, et al. Standards Track [Page 39]" stays as a paragraph on all 194 pages and splits paragraphs at the page break ("…cannot be parsed in the same manne[r]" / footer / "knowledge of the request…"). Only the header "RFC 9110 HTTP Semantics June 2022" was removed.
- un-hrc p1: the job number "GE.23-02099(E)" is glued to the start of a summary paragraph.
- Presumed cause: the page number analysis expects numbers alone or in short labelled form. A header or footer whose text changes per chapter (LaTeX book class) or that carries author and status text does not count as running. The books and RFCs of this kind use exactly these forms.

### 3. Code and monospace text lose their lines (high for technical documents, systematic)
- thinkpython p20 and others: `def print_lyrics():` / `print("I'm a lumberjack, and I'm okay.") print("I sleep all night and I work all day.")`. The indentation is gone and two lines are one. `>>> 40 + 2 42 >>> 43 - 1 42` puts the prompt and the result in one line, and a listing is glued into the prose before it ("the result will surprise you: >>> 6 ^ 2 4").
- rfc9110 p39: the ABNF lines are joined ("hour = 2DIGIT minute = 2DIGIT second = 2DIGIT").
- Cause: there is no concept of code or preformatted text. Monospace lines are reflowed like prose. Python code becomes semantically wrong.

### 4. Hyphenation at line ends uses German rules (medium, systematic for English)
- `LineJoiner::CONJUNCTIONS = ['und','oder','sowie','bzw','resp','bis','statt']`. English "and" and "or" are missing, so "cease-" + "and-desist" becomes "ceaseand-desist" (un-hrc p1, verified in `pdftotext -layout`). "pre- and post-…" would break the same way.
- A lowercase continuation always closes the hyphen. English compounds that LaTeX or Word break at their own hyphen lose it: "English-" + "to-German" → "Englishto-German" (attention p1), "high-" + "level" → "highlevel" and "multi-" + "layer" → "multilayer" (resnet p1), "counter-" + "terrorism" → "counterterrorism" (un-hrc p6, while the text writes "counter-terrorism" 60 times). The same happens in German, but there real compounds at a line end are rarer.
- A URL broken at a line end without a hyphen is joined with a space and the link is cut: "[http://wiki](http://wiki). python.org/moin/BitwiseOperators" (thinkpython p3).

### 5. Headings in academic conventions (medium–high, systematic)
- Subsection headings that are bold at body size are missed: attention "3.1", "3.2", "3.2.1", "5.1", "6.1" are all paragraphs. Only the larger section headings are found. In resnet (CVPR) they are found.
- Run-in headings (bold "Biomass data." followed by the sentence in the same line) take the rest of the first line into the heading and leave the sentence torn (plos-one p5, three times). A display formula line becomes a heading ("#### where c is a global intercept, X a design matrix …").
- Title and author block: attention takes the copyright notice above the title as H1, and "Attention Is All You Need" is a paragraph. In resnet the author line is H1 and the title is a paragraph. "Abstract" is found in the LaTeX papers but not in PLOS. PLOS author contributions ("Conceptualization: …", "Funding acquisition: …") and the supporting information captions become headings at levels 3 and 4.
- Lettered sub-paragraphs as headings: un-hrc p18 "(a) Pass comprehensive domestic legislation…" to "(h)" and p19 "(a)".."(c)" are H2 headings, each cut after the first line ("## (g) Take practical legislative steps to protect against human rights abuses by" / "businesses in the technology sector;"). Verified on the page image: they are ordinary indented body paragraphs. This is the standard style of UN and legal documents.
- Contents lists inside the text become headings: Greifswald p1 "Inhalt: 1. Anmerkungen 2. Quellenverzeichnis …" gives five H1 headings. The real heading "1. Anmerkungen:" (with a colon) is a paragraph, and the same happens on p4 to p6 ("# 1. Quellenpublikationen online"). Greifswald p2: the body line "hintereinander auf denselben Text verwiesen …" is a false H1 in the middle of a paragraph.
- Text inside figures becomes headings (attention p13–15 "# Input-Input Layer5", four times).

### 6. Figures with text: labels leak into the reading flow (high in papers with vector diagrams, systematic)
- resnet p1: the axis labels of Figure 1 are woven into the abstract ("56-layer Deeper neural networks are more difficult to train. We 20-layer present … iter. (1e4) iter. (1e4) stead of"). p2: "The extremely deep repweight layer resentations … F(x) relu x weight layer identity". p4: about 40 lines of "3x3 conv, 256 3x3 conv, 64" from the architecture diagram, with "we image image image insert shortcut connections".
- attention p3: "The output is computed as a weighted sum Scaled Dot-Product Attention Multi-Head Attention" / figure hint / caption / "of the values, …". The figure label goes into the sentence and the sentence is split around the figure.
- resnet p1–2: the first line of the right column ("x ImageNet test set, and won the 1st place in the ILSVRC") lands at the end of the left column of page 1. Page 2 starts with the rest. The reading order around a figure at the top of a column breaks.
- Chart axes become false tables (resnet "| 60 | 60 | / | 50 | 50 |").

### 7. Paragraphs torn line by line (high where it happens, partly systematic)
- resnet p2: 93 paragraphs, one per line, with hyphens kept ("In-" / "stead of hoping …"). p9 references: 115 paragraphs, one per line ("[1] Y. Bengio … dependen-" / "cies with gradient …"). The other pages of the same paper are fine.
- Presumed cause: on these pages a figure at the top of the left column (p2), or the two dense columns of references (p9), changes the measured line pitch or width. "References" there is not a heading either.

### 8. Superscripts become digits (high for scientific numbers, systematic)
- resnet Table 1 "FLOPs 1.8×109" for 1.8×10⁹. attention Table 2 "2.3 · | 1019" for 2.3·10¹⁹, where the exponent also moved into the next cell. A reader gets wrong numbers. The affiliation marks in PLOS are partly read as footnote markers ("Hallmann[^1]", "Sorg2").
- Ligatures stay as ligature code points: rfc9110 has "Speciﬁcations" and "deﬁnes" with U+FB01, 1053 times. `pdftotext` writes "fi", and the ligatures hurt search and copying. The four x.y headings of the RFC with the wrong level (H2 instead of H3) mostly contain a ligature ("1.4. Speciﬁcations Obsoleted…", "8.8.2. Last-Modiﬁed").

### 9. Smaller points
- Contents lists made by LaTeX (Ulm, thinkpython) are read as tables, with dot leaders kept ("1.1 Mengen . . . . . . | 4"). This is readable but noisy, and no `table-of-contents` block appeared in any of the 9 documents.
- The renderer labels are German by default ("*Abbildung im PDF, Seite 3*", "Fussnoten") in English documents. `Labels::english()` exists, but nothing picks it by language.
- PLOS p1: invisible checkbox glyphs become text ("a1111111111 a1111111111 …").
- Formulas are garbled, as expected with poppler text ("∈ ∈ 3 6∈ 3 Z und 5 Z, aber Z.", "Nðm ; s2 Þ ð2Þ"). This is inherent and not the library's fault, but a formula can also become a heading (see 5).
- resnet footnote 1 ("1 http://image-net.org/…") is not detected: it stays a paragraph glued to the caption of Figure 1, and its marker stays glued in the text ("competitions1"). The footnotes 2 and 3 of the same paper were detected.
- Jena p10: a definition list in two columns is one paragraph.
- PLOS references: the numbered list is split at the page break ("7." list item, then "8\." as a paragraph).

## What works well
- UN report (Word): 84 of 84 footnotes are found, linked at their markers, and the numbered paragraphs ("15. She emphasizes …") read as in the original. Headings "I.", "A." and "B." have the right levels. Grade 4.
- Tables in papers: PLOS Table 1 (6 columns × 28 rows, bold header) is perfect. The ResNet architecture table 1 and the error tables 3 and 4 are mostly correct.
- Section numbering "1 Introduction" / "1. Introduction" / "3.1." is recognised in LaTeX papers and the RFC (111 of 115 RFC x.y headings and 130 x.y.z headings have consistent levels).
- Most two-column body text of the ResNet paper (pages 3, 5–8, 10–12) reads in the right column order with good paragraphs.
- The ∗ † ‡ footnotes of the attention paper are detected. PLOS references 1–7 are a proper numbered list with DOI links.
- Both German Word guides read well, with headings, bullet lists and "Ebd." examples in order. Jena is close to the original.
- Speed is fine: about 0.1 s per page (244 pages in 18 s, 194 pages in 20 s), with no time-outs. One PLOS page exceeded the 8 MB vector limit, which was reported as a problem and was not fatal.

## Verified vs presumed
- Checked against page images: resnet p2 (column order, figure at the top left, torn lines) and un-hrc p18 ("(a)".."(h)" are body paragraphs).
- Checked against `pdftotext -layout` or `pdftohtml -xml`: the umlaut cause (Ulm p1), the hyphenation examples (attention p1, resnet p1, un-hrc p1), the RFC footers and ABNF, the thinkpython headers and code, the PLOS diacritics (pdftotext composes them), and the reference layout of resnet p9.
- Presumed, not traced in code: the causes of 2 (running header analysis), 5 (heading size thresholds), 6 and 7 (figure regions and line pitch). The cause of 4 was read in `src/Structure/LineJoiner.php`.
