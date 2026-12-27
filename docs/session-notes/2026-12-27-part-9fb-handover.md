# Handover: step 9Fb, before the build (2026-12-27)

## Where it stands

- Measured: `docs/session-notes/2026-12-27-part-9fb-measure.md`, with the reference by eye (first reading) in `docs/session-notes/2026-12-27-part-9fb-figure-reference/`.
- Designed and approved by the owner on 2026-12-27: `docs/superpowers/specs/2026-12-27-part-9fb-figures-from-the-drawing-design.md`.
- Planned: `docs/superpowers/plans/2026-12-27-part-9fb-figures-from-the-drawing.md`, tasks `9Fb.alpha` to `9Fb.zeta`. Nothing is built; no branch exists yet.
- `develop` holds `9Gc` and `9Fa`, not released. The release follows `9Fb`, with the comparison on the host.

## What the owner decided, in the order of the talk

1. Images that touch or overlap are one figure.
2. A picture that fills its page gets a hint, unless more than 12 lines of text stand on the page.
3. First "a pixel image inside a drawn graphic gets the graphic hint only", then revised: a pixel image and a drawn graphic that touch or overlap, however little, are one figure ("Abbildung"); "Grafik" is only what is drawn throughout. No third word and no third kind of hint.
4. Confirmed as proposed: a pixel image of any size makes a graphic it touches a figure (measured: 3 of 36 graphics are touched only by images under an inch); a repeated image and the background of a page do not; the figure is counted in the figure hint at the end of its page.
5. The oversized sheet goes to part 11 (sizes relative to the text of the page), `docs/open-points.md`.

## What the next session must know beyond the plan

- The scripts and the data of the measure were throwaway files and are not kept. The plan does not need them: `9Fb.alpha`, point 1, chooses the pages of the second reading from the committed reference files and the snapshots of the last run.
- The figures of the trial in the spec ("Measured") are rough: the trial counted the text fragments of pdftohtml, not lines, and took a region for a graphic when its page has a graphic hint. The starting figures of `9Fb.alpha` replace the targets of the spec.
- The bound of 12 lines has a margin of one line on the corpora: the cover of `newsletter-nhcf` p1 has 15 lines and loses its hint, the background of `rsm-ifrs-sme-ar` p2 has 16. The line counts were taken roughly by the builder check; `9Fb.delta`, point 4, measures them with the library.
- The expected values of the fixture pages come from the reference (what a reader sees), not from the code.
- The two versions rise in `9Fb.beta`, the first task that can change a reading.
- The main session of the build runs on Opus (`high`); the subagents as the plan names them.

## Start

`git flow feature start figures-from-the-drawing`, then `9Fb.alpha`, point 1.
