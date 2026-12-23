# Handover: step 9Ba, the geometry of rotated text (2026-12-22)

## Where we stand

- `9A` is done and merged into `develop`: 86 hand-checked reference pages (six added on 2026-12-23), `bin/corpus losses`, two reference tables of sideways pages. Figures, findings and limits: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`.
- Design of the part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (decisions per case, "How poppler reports rotated text", "Limits", sketch of 9B, "Changes during the implementation").
- Open points: `docs/open-points.md`, section "Part 9".
- Profile 34, `CacheKey::FORMAT_VERSION` 41, as in 4.5.0. Nothing of `9Ba` is designed or built.

## Next step

Brainstorming of `9Ba` (Fable, `high`), with its own measure first. The sketch: the layout reader names the pages with rotated fragments that are not repeated margin furniture, the extractor asks `pdftotext -bbox-layout` for those pages only, the corpus tool records the answer, and a fragment is rotated when `pdftohtml` reports no width, not when its letters are narrow.

To measure first:

1. Which pages of the four corpora need the further call, once repeated margin furniture is left out, and what it costs in time and output (limit 8 MB). Propose a higher limit to the owner only if the measure asks for one.
2. Whether "no width" separates rotated from upright fragments on all four corpora. Mind the invisible specks of bl-afp p137 (0.3 pt wide, upright), the icon names of `awesome-coverletter` (they must not enter the text) and the signs of `de-skript-ulm`. It does not find slanted text, which has a width (private samples `wasserzeichen` pp. 1 to 3 as one text, `wasserzeichen-word` pp. 1 to 3 as five rising pieces; note of `9A`, section "Watermark").
3. How the words of the boxes match the pieces of `pdftohtml`, which carry the style.

## Keep in mind

- Seven reference rows carry labels cut into pieces in their tolerance. When rotated text is read as whole words their numbers move: look at the pages again and rewrite the rows, never from the new measure.
- The measure counts a text that is wrongly "removed rightly" as read, and does not see garbage that enters the text. Pin such cases by unit tests and look at the pages.
- For `9Bb`: the text layer of the private pages 31, 33 and 35 also holds the table of the facing page, outside the page edge.
- For `9Bc`: turned column heads and row heads of tables are a kind of rotated text the sketch does not name.
- For `9Bc`: watermarks can be level (`wasserzeichen` pp. 4 to 6, `transcript-cas` p1); whether they are removed too is a decision of the owner. Repetition over the pages is a sign, never the only one: the body text of `wasserzeichen` repeats too, and `transcript-cas` has one page.
- For `9C`: a graphic also takes tables with tinted rows, colour boxes or data bars.
