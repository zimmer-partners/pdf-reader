# Step 9Ba: geometry of rotated text (2026-12-23)

Spec: `docs/superpowers/specs/2026-12-23-part-9ba-rotated-text-geometry-design.md` (with the section "Decided during the build"). Plan with all measures: `docs/superpowers/plans/2026-12-23-part-9ba-rotated-text-geometry.md`, section "Result". Branch `feature/rotated-text-geometry`. Opus implemented, Fable reviewed every task.

## What there is now

- The layout reader names the pages with text that is far too narrow for its letters, asks `pdftotext -bbox-layout` for their word boxes (`WordBoxCollector`, ranges of at most 40 pages) and matches boxes and fragments of `pdftohtml` (`RotatedTextMatcher`). `PdfLayout::$rotatedWords` holds the rotated words of these pages with box, direction, line and style; `StructureDraft` carries them on.
- **Pages with margin furniture only are not asked** (side tabs, printer's lines: `bl-afp` 176 pages, `bs-budget` 165, `us-b` 175). They have no rotated words in the layout, only `rotated` entries in the list of removed text. `9Bc` has to start from that.
- **Rotated text itself still stays out of the document.** `9Bb` (sideways pages) and `9Bc` (rotated text beside upright text) read it.
- Narrow upright text that was taken for rotated is read now: fraction slashes, "I.", "..", a full stop, the stroke of "not equal".
- Names of glyphs squeezed into the width of an icon are listed as `squeezed-text`, removed rightly.
- Pages whose word boxes cannot be read are read without them, and the problem reporter gets one sentence; when the cause may pass, the document is not cached.
- The corpus tool records the word boxes (`words-N.xhtml`) with `fetch`; `tools/rotated-words.php <store>` counts the rotated words.

Standard profile version 35, `CacheKey::FORMAT_VERSION` 42. No public API changed.

## Figures

- 2462 rotated words on 137 pages of the four stores, each with a style and a direction (400 of 400 on the private sideways pages, 95 % were required).
- 5 of 247 documents change, each by text that was missing before.
- `bin/corpus losses`: 37 of 86 pages right (34 before).
- Tables, cells, columns, pages and frames unchanged.
- The calls take 1.6 s of 21 s on the largest document (87 pages, 31 calls).

The private sample `wasserzeichen` was still the nine-page file in these runs. It was fetched again with its twelve pages after the merge: 0 of 8 private documents changed against b9544d6, the reference pages as before.

## Decisions during the build

- A fragment with a width can be rotated: `pdftohtml` joins two rotated lines to one fragment of 18 px for 89 characters (decided by the owner).
- The bound of "far too narrow" is 0.08 of height times letters (measured: 0.056 below, 0.081 above).
- A sign without a width is read only when it holds a letter, a digit or a combining mark; others, such as an invisible "_" of 26.5293.01, stay out as `unreadably-small`.
- A rotated line of several words needs shared edges or a fragment that confirms it, so that a street name at a slant is not taken for turned.

## Open

`docs/open-points.md`, parts 9 and 10. The next step is the brainstorming of `9Bb` (sideways pages): the spec of part 9 names its content, and `PdfLayout::$rotatedWords` is what it builds on.
