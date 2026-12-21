# Part 8b plan 2: closing three open points (handover, 2026-12-21)

Plan 2 (scan pages get the plain text) is merged into `develop` and pushed; its note is `docs/session-notes/2026-12-21-part-8b-2-scan-pages.md`, section "Open". The owner asked to close three of its open points before plan 3, in a small bugfix branch (suggestion `bugfix/scan-page-open-points`). The other open points stay where they are (the quality of the scan text is part 12 and part 17).

## The three points

1. **A layout paragraph continued over a scan run.** A paragraph of the layout without a sentence end just before a run of scan pages may be continued by the structurer on the page after the run, because it does not know the pages in between were emptied (`PdfLayout::withoutTheContentOfPages()`). Close it: a paragraph never continues over an emptied scan page. Find the place where `ParagraphBuilder` (or `ParagraphStarts`) joins over a page break and where the knowledge of the emptied pages can reach it with the least change; test first with made-up lines (no corpus document shows the case).
2. **A graphic hint on a scan page.** Vector regions of scan pages are kept, so a graphic hint can stand beside the scan text. Measure first: do the scan pages of the four corpora have vector regions at all, and is a hint there right (a drawn graphic) or wrong (frame of the scan)? Decide by that; if no case exists, keep the behaviour and say so in the docblock of `withoutTheContentOfPages()`, do not build a rule without evidence.
3. **The guarded catches have no test.** `PdfConverter::withoutTheScanPages()` (comment "No test reaches this guard") and `withTheScanPages()` catch `\Throwable` and keep the layout document. Give them a seam (for example inject `ScanPageInsertion` or a small finder through the constructor, `@internal`) so a unit test can make them fail, and pin: reported, document of the layout delivered, not cached only where the rule of plan 2 says so.

## Rules

Test first; Opus implements, Fable reviews; `composer check` green; corpus comparison before and after on the four corpora (library 8, bs-docs 166 with `--store ../bs-docs/var/corpus`, general 65 with `--corpus general`, private 5 from `var/corpus-private`): expected 0 changed. `CacheKey::FORMAT_VERSION` only changes if the reading of a document can change (point 1 does: raise it to 40). Afterwards: update the "Open" section of the plan 2 note and the status in `CLAUDE.md`, merge with git flow, push as a call of its own, and stop for a `/clear` with the line for plan 3 (in `docs/session-notes/2026-12-20-part-8b-handover.md`).

## Line to paste after /clear

```
Offene Punkte von Plan 2 schliessen gemäss docs/session-notes/2026-12-21-part-8b-2-open-points.md, selbständig, Opus implementiert, Fable reviewt. Danach Plan 3.
```
