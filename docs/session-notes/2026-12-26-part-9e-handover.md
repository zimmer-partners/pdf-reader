# Handover: step 9E, the limits of the rule for backgrounds (2026-12-26)

## Where we stand

- `develop` at `9ada49f`: profile 39, `CacheKey::FORMAT_VERSION` 46, no release since 4.5.0. No code of `9E` is written.
- The design of `9E` is approved by the owner (2026-12-26): `docs/superpowers/specs/2026-12-26-part-9e-limits-of-the-background-rule-design.md`. The plan: `docs/superpowers/plans/2026-12-26-part-9e-limits-of-the-background-rule.md`, tasks `9Ea` to `9Ed`.
- Branch `feature/limits-of-the-background-rule` exists and holds one commit, `Test: add the pages for step 9E`: `9Ea.alpha` is done. The four real pages read like their recorded pages (regions and rules compared); `composer check` was green with them.
- `9F` (wide figures get their hint) is put off by the owner to a step of its own after release 4.6.0 that judges an image by its place on the page. It comes right after the release, before part 21 (decided by the owner on 2026-12-26; if the measure at its start shows that it is larger than one step, the owner is told and may move it behind part 21): `docs/open-points.md`, part 9.

## Next step

Implement the plan from `9Ea.beta` on, with `superpowers:subagent-driven-development`: main session Opus (`high`), builders Opus (`medium`; `high` for `9Ec`), reviews Fable (`high`), no forks. After each of `9Ea`, `9Eb`, `9Ec` the corpus comparison `php bin/corpus run develop HEAD` on the four stores (calls: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it").

After `9Ed`: points 4 and 5 of `docs/session-notes/2026-12-25-release-4.6.0-handover.md` once more at the new head (host comparison with poppler 20.11, the four comparisons against 4.5.0), then release 4.6.0.

## Keep in mind

- **The order of the tasks is part of the design.** `9Ec` without `9Ea` reads the organigram in rows and columns worse than `develop` (a paragraph and a table of its labels, no hint): today that page keeps its hint only because the two stages answer differently. The test `testAnOrganigramInRowsAndColumnsKeepsItsHint` pins it.
- **Expected in the corpus:** `9Ea` and `9Eb` change no document, `9Ec` changes `ch-sz-stipendium-form` only (page 3: eight headings, 16 paragraphs, one table of three rows, no hint). Anything else is a finding to look at before going on. The form is observed, no target: report the line `observed, no target` of `bin/corpus losses --corpus general`.
- **What the pages read like today and after** stands in the plan beside each test (table of `9Ea.alpha` and the test comments). The readings "after" were taken with a throwaway copy of the source that held all three guards; that copy is not kept, and its names were not those of the plan.
- **The made-up pages** exist as recorded poppler output only (`tests/fixtures/svg/made-up-…`, `layout/columns/made-up-…`); their PDFs are not kept. Their geometry is the appendix of the spec. Every test that uses one says that it is made up.
- **One limit is accepted and becomes an open point at `9Ed`:** an organigram of filled boxes whose labels form tables that cover 60 % of its region or more stays a table without a hint (`VectorFigureStage::isDecorationOfATable()`; older than `9Cb`). The other points the step leaves: spec, "Open points gone through", last paragraph.
- **`GridGeometry::holdsAGraphic()` does not ask the new mark:** 277 of the 354 graphics of nothing but backgrounds hold a bridging connector, nearly all of them tinted bands of tables in `bs-budget-2027` (spec, "Measured", point 3). A builder who "completes" the mark there breaks ruled tables.
- **The owner looks at `ch-sz-stipendium-form` p3 in a browser** after `9Ec` (`9Ec.iota`): render the page and open a tunnel, never hand over a local address.
- The record of the step (`9Ed.delta`) removes the two points `9E` from `docs/open-points.md` and replaces "State" in `CLAUDE.md`.
