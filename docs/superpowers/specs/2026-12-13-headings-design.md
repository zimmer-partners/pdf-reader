# Headings: continued lines and numbered headings without a style (part 5b-3)

Date: 2026-12-13. Examples 4 and 5 of `2026-12-04-table-reading-roadmap-design.md`.

## Problem

`HeadingDetector` judges one line at a time by its style (larger than the body, or bold). Two kinds of error follow.

**A line that continues another line is taken for a heading** (example 4). On `25.2044.01` page 1 the title list is set large and bold. The first line of an item starts with a marker, so it is no heading; its second line has no marker, is styled like a heading and becomes one: "- Lea Steinle ... «Tempo 30 in der Er-" (list item) plus "lenstrasse»" (heading). The same happens without a hyphen ("in der" / "ganzen Stadt Basel während der Nacht»"), and in running text where the second half of a hyphenated word is bold ("Betreiberge-" / "sellschaft bzw. eine Stiftung ..." on `25.1428.01`).

Measured on 8 + 166 documents (standard reading): 6 documents hold such split list items (`25.2044.01`; page 1 of `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02`; the library synopsis, a copy of `23.5237.03`), four items each. Three further documents of bs-docs (`24.1692.01`, `25.1428.01`, `25.5594.02`) break a sentence into paragraph and heading at a hyphen.

**A numbered heading that no style shows is missed** (example 5). On `26.1326.01` page 19 "3.3.3 Herausforderungen und Handlungsbedarf" has the size of the body text and a bold font that pdftohtml does not report.

Measured: 41 documents of bs-docs have a table of contents with dot leaders and numbered entries. In them 772 lines repeat number and title of an entry; 727 are headings today and 45 are not (`26.1326.01`, `26.1574.01`, `25.2052.02`, `26.5190.01`, the last one ending with a question mark). The pages of the 45 were sampled: they are headings. In the library corpus all 24 matching lines are headings.

## Decisions

1. **A continued line is no heading.** A line continues the line above it when both stand on one page, not further apart than a wrapped line, overlap sideways, and
   - the line above ends in a hyphenated word, has the same font size and is itself no heading (the boldness may change inside a word's paragraph); or
   - the line belongs to a list item: the line above starts with a bullet (`•`, `–`, `-`) or itself belongs to such an item, and the line is indented further than the bullet and set in the same style.
   A wrapped heading ("Naturhistori-" / "schen Museum") is not affected: its first line is a heading. PDF bookmarks still make headings.
2. **The printed table of contents is evidence.** A line whose number and title (`ComparisonKey`) equal those of an entry is a heading; the number gives the level, a PDF bookmark still comes first. A table of contents is what `TableOfContentsDetector` already takes for one: at least three lines with dot leaders and page numbers, wrapped titles joined. Both stages use one helper for this.
   - A line that could be a list item (`1. Ausgangslage`) is left to the list detection: a list of chapter names reads the same. No missed heading of the corpora has this form.
   - Such a line teaches no style: its style is the style of the body text.
   - The page number of the entry is not compared; no case needs it.
   - A list under the title of a list of figures, tables or attachments is no evidence. No such list with dot leaders exists in the corpora; the rule is a safeguard with a unit test only.
3. **No line inside a table of contents is a heading.** The first line of a wrapped entry can be set large (`26.1326.01` page 6, "3. Treibhausgasemissionen ... je"): it became a heading, cut the table of contents in two and took the anchor of the real heading.
4. **A raised clause number starts a paragraph** (from the review): with the false heading gone, the article title of `24.1692.01` page 30 ran into its clause "1". A line that begins with a raised small number starts a paragraph. Only 1 to 99 (`bl-afp-2027-2030` sets the labels of chart axes raised: 0, 200, 400), and not where a word is hyphenated before it (woven columns). The layout reader marks such numbers as footnote markers; `FlowItem` keeps the fact when `FootnoteExtractor` writes a marker without a footnote as a plain number again.

## Not covered

A numbered heading that wraps and whose style shows nothing is still missed (no case in the corpora). Headings without a number that are bold only and not reported ("Ausgangslage" on `26.1574.01`) stay text. A table of contents without dot leaders is not recognised, as before.

## Proof

Fixtures of real pages (`tests/fixtures/layout/headings/`) for the examples and the clause number. Snapshots of both corpora, standard and `--columns measured`, before (`ac7d6a5`) and after (`893f6af`); profile version and cache format are already raised since 2.1.0.

Both readings change the same documents: 21 of 166 of bs-docs and 1 of 8 of the library corpus. They were rated from the differences of the snapshots; the pages were rendered for a sample of each kind.

| Documents | Change |
| --- | --- |
| page 1 of `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02`, the library synopsis, `25.2044.01` | the four titles of each list are one list item each, no headings in between |
| `25.1428.01`, `25.5594.02`, `24.1692.01` | sentences broken at a hyphen by a false heading are whole |
| `26.1326.01`, `26.1574.01`, `25.2052.02`, `26.5190.01` | 45 numbered headings are headings (level 2 for `4.5`, level 3 for the others) |
| `26.1326.01` | the table of contents of the annex is one block again, without the false heading |
| `21.1729.02`, `23.5123.02`, `23.5237.03`, `23.5344.03`, `23.5345.03`, `24.0790.02`, `24.1692.01`, `25.1737.01`, `25.1737.02`, `26.0508.01`, `26.0645.01`, `26.1253.01`, `26.5316.01`, `24.1391.01`, the library synopsis | clauses of laws and numbered notes start their own paragraph |

Each change is better than before. In the two-column synopses of `24.1391.01` and `26.1253.01` the columns stay woven into each other as before; only the clause starts are separated.

The table figures are unchanged (standard 3/20 found, `Measured` 12/20 found, text cells 8/235 and 235/235 in the library corpus, 200/426 on the ruled tables of bs-docs).
