# Handover: step 21A before its implementation (2026-12-28)

## State

- Measure: `2026-12-28-part-21a-measure.md`, reference by eye in `2026-12-28-part-21a-reference/`.
- Design: `docs/superpowers/specs/2026-12-28-part-21a-drawn-grids-design.md`, approved by the owner on 2026-12-28. The owner's decisions stand under "Decided by the owner" (1 to 10).
- Plan: `docs/superpowers/plans/2026-12-28-part-21a-drawn-grids.md`, tasks `21Aa` to `21Aj`. Nothing is built; no branch exists yet.

## What the next session does first

1. `git flow feature start drawn-grids` (the call standing alone).
2. Read the global constraints of the plan. Before each task the main session prepares its fixtures and confirms every number the plan pins on the page.
3. Task `21Aa`, then in order. Implementation and reviews by subagents with the models the plan names.

## What the owner expects

- After the implementation: five prominent examples, each with its page beside the table before and after, through a public tunnel (plan, `21Aj.beta`). The owner decides from them how to go on; no release before.
- Plain words in every message that asks for a decision; each rule shown on a real page.
- The owner called bar charts graphics, not tables, when looking at the project plans of `bl-afp-2027-2030` (bars inside the cells of a grid). By decision 6 such a grid stays a table as today; the examples of `21Aj.beta` should include or mention one, so that the owner can confirm or change this.

## Throwaway material (developer machine only, `var/measure-21a/`, not in the repository)

- `drawing.py`, `structures.py`: the finder of the measure (cells, the open rim as `framed_cells`, cells drawn apart in `tiles.py`, fills on lines in `covered.py`).
- `spans.py`, `subcolumns.py` (the trial rule of columns from the text), `show.py` (the pages shown to the owner on 2026-12-28).
- `ref/result-*.tsv`: the reference with the private pages, the source of the private `grids.tsv`.

## Points the plan leaves to the builder and the spec flags

- The three grids still wrongly taken (`thinkpython` p95, `arxiv-resnet` p4 twice): look for a sign in `21Ae.zeta`.
- The condition of `21Af` that keeps wrapped cells whole, and the guard of `21Ag`.
- The memo of the extractor (`21Ac`) is new state in `PopplerPdfTextExtractor`: one PDF at a time.
