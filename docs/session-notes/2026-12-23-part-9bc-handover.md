# Handover: step 9Bc, rotated text beside upright text (2026-12-23)

## Where we stand

- `9Bb` is done and merged into `develop` (pushed): a page set sideways is turned in the layout reader and read by the whole pipeline; the row of totals in a drawn box of its own below a drawn grid is the last row of its table. Figures, decisions and what the reviews found: `docs/session-notes/2026-12-23-part-9bb-sideways-pages.md` and the Result of `docs/superpowers/plans/2026-12-23-part-9bb-sideways-pages.md`.
- Design of the part: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (decisions per case, sketch of `9Bc`).
- Open points: `docs/open-points.md`, section "Part 9" (the lines tagged `9Bc` and the ones `9Bb` left).
- Profile 36, `CacheKey::FORMAT_VERSION` 43. Nothing of `9Bc` is designed or built. No release since 4.5.0; `9Ba` and `9Bb` are on `develop` only.

## Next step

Brainstorming of `9Bc` (Fable, `high`), with its own measure first. The sketch of the part: on an upright page, repeated rotated text outside the text frame is page furniture; rotated text inside a graphic region is a label of it; a single rotated line beside the body is a margin note; text at another angle is a watermark and never enters the text.

To measure first:

1. The reference pages of `bin/corpus losses` that `9Bc` must turn right: margin furniture 0/8, side labels 0/5, watermarks 0/6, tables with turned column or row heads (part of tables 0/9); labels of graphics 11/11 and not rotated 5/6 must stay.
2. Pages with margin furniture only are not asked for word boxes today (bl-afp 176 pages, bs-budget 165, us-b 175), so their side tabs have no rotated words in the layout: what deciding on repeated margin text needs instead.
3. Slanted text has a width in pdftohtml and is read as upright pieces; level watermarks are not covered by "text at another angle". Both need a sign of their own. Decided by the owner on 2026-12-24: pale, very large text under the body text is removed as a watermark too, also when it is level; which measures tell it from a large heading is to be measured.
4. Whether a sheet with upright body text and a sideways table or block exists in the corpora (below the bound of 0.8 of `9Bb`; none known).

Commands: note of `9A` (`docs/session-notes/2026-12-22-part-9a-reference-pages.md`), section "How to run it".

## Keep in mind

- `composer check` does not run `composer test:integration`; run both. In `9Bb` a fault was seen only by the integration tests and the corpus run.
- The private samples: no text of them enters this repository; tests need made-up pages (`tests/Support/MadeUpSidewaysSheet.php` builds a sheet with word boxes), reports name numbers and shapes only.
- The turn of `9Bb` leaves out a rotated line that upright fragments cover; rotated text beside upright text must do the same.
- The turned "5" at the left edge of bl-afp pp. 405 to 436 is invisible on the page and must not become a margin note.
- Before the next release: compare the word boxes and the rotated words on the poppler of the host (20.11), since sideways pages are now read from them.
- Part 21 (header rows) comes after part 9; the six turned wage tables have unmarked header rows and columns of kind `text`.
