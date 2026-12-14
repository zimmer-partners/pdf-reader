# Numeric tables, step 5c-5 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every header label of a table of values stands over the column it names, and all header rows are marked as header rows.

**Architecture:** `TableBuilder::build` knows one header row (the first, all bold) with continuations. It gets a header zone: the rows above the first row with values. `headerCells` places each row of the zone over the columns of the body.

**Tech Stack:** PHP 8.4, PHPUnit, `bin/corpus`.

Spec: `docs/superpowers/specs/2026-12-14-numeric-tables-design.md`. Branch: `git flow feature start table-headers`. Each task: failing test first with lines from the real page named, `composer check`, its own commit. Rule above all: never a label over wrong numbers; a header that cannot be placed stays an ordinary row or a paragraph.

---

### Task 1: several header rows

- [ ] The header zone is the leading row lines without a value (years count as labels), at most four. Every row of the zone is a header row (`TableRow::$header`) when every label of it can be placed; bold is evidence, not a condition, where the zone stands above a column of amounts. Cases: bs-budget p103 ("2025 2026 2027 Abweichungen" / "Rechnung Budget Budget B27/B26"), p246 ("Ist" no longer in the label column).
- [ ] Commit `Feat: read several header rows`

### Task 2: a label over several columns

- [ ] A label that reaches over several columns ("Abweichungen", "Ausblick") goes to the first column it belongs to, as the reference tables have it; the following cells of that row stay empty. Cases: bs-budget p103 and p46.
- [ ] Commit `Fix: put a spanning header label above its first column`

### Task 3: fused header fragments

- [ ] A fragment that holds the labels of several columns ("2025 Rechnung 2026 Budget", "Finanzplan Finanzplan Finanzplan", "F 2030 B") is split at its word gaps only when each part lands on one column of the body; the tab letter of a margin ("B") goes to the column of margin numbers. Cases: bl-afp p151, p169, p251, p372; bs-fkom p45.
- [ ] Commit `Fix: split a header fragment over its columns`

### Task 4: proof

- [ ] `bin/corpus tables`; columns, cells, ruled tables, pages, frames unchanged.
- [ ] Both corpus runs; for every changed header check by script that no label moved away from its numbers, and view a sample of at least 40 beside their pages.
- [ ] Profile version and `CacheKey::FORMAT_VERSION` to 9. Status paragraph in `CLAUDE.md`; commit `Docs: record step 5c-5`.
