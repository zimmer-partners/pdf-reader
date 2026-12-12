# Tables from drawn rules (part 5b-1b) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tables whose cells abut without gaps are read as tables, with rows cut at the drawn rules.

**Architecture:** `SvgDrawingReader` also returns the ruled lines of a page. The layout reader measures columns first and names the pages with a candidate band; only their SVG is read, all or nothing per document. A new `@internal` step refines the regions with the rules (`TextColumns`/`Unclear` with a ruled grid become `TextCells`, the region carries its row boundaries) before the lines are built; `TextCellRows` ends a row at a boundary or at a gap. Only with `ColumnReading::Measured`.

**Tech Stack:** PHP ^8.4, PHPUnit, PHPStan level 8 (baseline 26 entries, must not grow), poppler 26.10; spec `docs/superpowers/specs/2026-12-12-ruled-tables-design.md`; investigation scripts in the session scratchpad `inv/`.

**Rules for every task:** as in `2026-12-11-text-cell-tables.md` (test first, explicit names, real public documents only, `composer check` green before each commit, one commit per task, no push). Proof after each task that changes reading: standard reading byte-identical (`cmp`), library corpus 8 and bs-docs 166 (`--store ../bs-docs/var/corpus --manifest ../bs-docs/tests/Corpus/manifest.tsv`).

---

### Task 1: reference
- [ ] `git flow feature start ruled-tables`.
- [ ] Add to `tests/Corpus/textcells.tsv` (from renders, anchors as in the file header): 24.1692.01 p8, 17, 18, 21, 22, 29 (needs the bs-docs store: the reference is for documents of the library corpus, so record the ids and run `bin/corpus cells` with `--store`/`--manifest` of bs-docs, or keep a second reference file `tests/Corpus/textcells-bsdocs.tsv`; public documents only), one stop table of 26.0939.01, one box of 26.1326.01, synopsis p11 (exists: update its expected rows), counter-cases 26.0645.01 p42, bvb p6, zp-lebenslauf p4.
- [ ] Record the baseline with `bin/corpus cells --columns measured`; commit `Test: add the reference of ruled tables`.

### Task 2: ruled lines from the SVG
- **Files:** `src/Layout/SvgDrawingReader.php`, new `src/Layout/RuledLine.php` (orientation, position, start, end, pdftohtml pixels), tests `tests/Unit/Layout/SvgDrawingReaderTest.php`.
- [ ] Failing tests on real SVG extracts (public pages, sources in `tests/fixtures/SOURCES.md`): the comparison box of 24.1692.01 p17 gives a vertical rule in the gutter and horizontal rules; thin filled rules (side under 2.5 pt) and stroked lines count; white or very light paint does not; the existing graphic regions are unchanged.
- [ ] Implement `readRuledLines(string $svg): list<RuledLine>` (or return both from one parse, without changing `read`'s result); bounded work on pathological input (same limits as today).
- [ ] Commit `Feat: read the drawn rules of a page`.

### Task 3: the pages that need rules
- **Files:** `src/Layout/PopplerXmlLayoutReader.php`, `src/Poppler/PopplerPdfTextExtractor.php` (or the facade path that calls them), `src/Layout/PdfLayout.php`.
- [ ] Failing tests: a layout read with `Measured` names the pages that need rules (a gutter in `TextColumns`/`Unclear`, or `TextCells`); with the splitter it names none; the extractor reads exactly those pages; if one SVG fails or the budget is used up, no page gets rules.
- [ ] Implement, and pass the rules back to the reader (a second `read` with the rules, or a refinement method on the reader; choose the one that keeps the public API unchanged, say which). The corpus worker `bin/corpus-structure` must use the same path, with its stored SVGs.
- [ ] Commit `Feat: read the rules of the pages that have candidate columns`.

### Task 4: refine the regions and cut at the rules
- **Files:** new `src/Layout/RuledGridRefiner.php`, `src/Layout/Region.php` (row boundaries, `list<float>`), `src/Structure/TextCellRows.php`, `src/Layout/MeasuredRows.php` if needed.
- [ ] Failing tests: a vertical rule covering at least 0.6 of the band with at least two horizontal rules across both columns turns the region into `TextCells` with boundaries; with less coverage or fewer horizontal rules nothing changes; `TextCellRows` ends a row at a boundary or a gap; real pages 24.1692.01 p17, p29 and synopsis p11 give the expected rows.
- [ ] Implement; thresholds as named constants with a corpus note; commit `Feat: read a ruled grid as a table of text cells`.

### Task 5: proof and docs
- [ ] `cells`, `columns` (35/35), `tables` (not worse than 12/20, 4/20, 62/391, 39 missing), standard `cmp` 0/8 and 0/166, list every `Measured` difference per document with better/equal/worse; check a poppler 20.11-style SVG fixture (paint in `style=`) through the rule reader.
- [ ] Opus reviews all differences and the branch; fix; README, CLAUDE.md status, roadmap row; `composer check`, integration suite; report. Ask before merge is not needed; ask before push and release.
