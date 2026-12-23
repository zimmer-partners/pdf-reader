# Handover: step 9Bb, pages set sideways (2026-12-23)

## Where we stand

- `9Ba` is done and merged into `develop`: the layout holds the rotated words of a page with box, direction, line and style (`PdfLayout::$rotatedWords`, `StructureDraft::$rotatedWords`). Nothing reads them into the document yet. Figures and limits: `docs/session-notes/2026-12-23-part-9ba-rotated-text-geometry.md`.
- Design of the part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (decisions per case, sketch of `9Bb`).
- Open points: `docs/open-points.md`, section "Part 9".
- Profile 35, `CacheKey::FORMAT_VERSION` 42. Nothing of `9Bb` is designed or built.

## Next step

Brainstorming of `9Bb` (Fable, `high`), with its own measure first. The sketch: a page whose text is rotated by a quarter turn almost throughout is turned in the layout, with its drawn rules, graphic regions and images; everything after the layout reader sees an upright page.

To measure first:

1. Which pages of the four corpora are rotated almost throughout, and what share of rotated text separates them from pages with some rotated labels (the attention figures of `arxiv-attention` pp. 13 to 15 hold much rotated text beside upright text).
2. What the turned page looks like to the stages: whether the boxes of the words give rows and columns as good as those of `pdftohtml` on an upright page.
3. How the drawn rules, the graphic regions and the images of these pages are turned with the text.

The measure is there: the six reference pages `sideways-page` (0/6 today) and the two reference tables (0/2) beside the private manifest. Commands: note of `9A`, section "How to run it".

## Keep in mind

- The only sideways pages are private samples: no text of them enters this repository, tests need made-up pages.
- The text layer of the private pages 31, 33 and 35 also holds the table of the facing page outside the page edge; it must not be read.
- A line of two upright words above each other with equal edges can count as rotated (open points): do not turn a line whose words upright fragments cover.
- Pages with margin furniture only are not asked for word boxes.
