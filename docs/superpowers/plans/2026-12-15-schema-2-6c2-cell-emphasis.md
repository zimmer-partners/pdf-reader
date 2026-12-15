# Schema 2.0, part 6c-2: bold and italic of part of a cell as spans

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development. Steps use checkbox syntax. Test first (TDD), `composer check` at the end of every task.

**Goal:** Where a table cell is bold or italic only in part ("**Das neue** IntranetBL"), the cell carries `bold` and `italic` spans over that part, and HTML and Markdown write `<strong>`/`<em>` and `**`/`*` around it. The flags `TableCell::$bold`/`$italic` stay what they are (the whole cell, AND over all parts).

**Measured (session 6):** about 220 cells of the library corpus differ in emphasis inside one cell; many differ only in a bullet glyph that is not bold.

## Decisions

- **Unit of emphasis is the pdftohtml fragment.** `PopplerXmlLayoutReader` merges touching fragments into one `LayoutRun` and ANDs the flags; it now also keeps the pieces: `LayoutRun::$parts` (`list<EmphasisPart>`, `EmphasisPart` = `text`, `bold`, `italic`; new, `@internal`, `PdfReader\Layout`). `parts` is empty when all fragments of the run have the same style (then the run's flags speak for the whole text), else the texts of the parts concatenate to the run text (a footnote marker piece is appended to the part before it).
- **Verify or drop.** Every place that changes a run's text must keep the parts consistent or drop them (`[]`): `LayoutRun::withText` keeps them only if their texts still concatenate to the new text; `TableLine::segmentsOf` (merge of runs into a segment: parts of each run, or one part with the run's flags, joined by an unstyled part " "), `TableHeader::joinLines` and `TableBuilder::joinedWithTheLineBelow` (concatenate parts; the separator part is derived from the joined text: `a . ' '`, `a . b`, or `rtrim(a, '-') . b` (remove one hyphen from the last part of `a`); any other result drops the parts). Places that build a run from new text (header splits, `GroupedAmountRow`, `TableDetector`) pass no parts. A segment keeps `parts` only when its parts differ in style, else `[]`.
- **Neutral parts.** A part without a letter or digit (`\p{L}`, `\p{N}`; a bullet glyph, spaces, punctuation) takes the style of its neighbours inside a styled range and is never the edge of a range. If a cell has no non-neutral part, no span.
- **Spans.** `TableBuilder::rows` turns the parts of a cell's segment into `InlineSpanKind::Bold` / `Italic` spans (maximal ranges over parts, in character offsets of the cell text as it is then, with footnote placeholders). A cell that is wholly bold over its non-neutral parts gets no bold span only if its flag `bold` is true; otherwise (flag false because of a neutral bullet) it gets one span over the non-neutral range. An italic range that partly overlaps a bold range is split at the bold boundaries, so spans never partly overlap.
- **Validity.** `InlineSpan::areValidFor` allows nesting: a span may lie inside an earlier one when either is `bold`/`italic` or the inner one is zero-width (a footnote marker); two links never nest; partial overlap is invalid. Order of a list: by `start`, then the longer first. `Bold`/`Italic` spans have no target and a width.
- **InlineSpanBuilder.** The cells of a table arrive with emphasis spans in the offsets of the text with placeholders. `InlineSpanBuilder::cell()` maps their offsets to the plain text (`mb_strlen` of the text before the offset without placeholders and lone characters), drops spans that become empty, merges them with the footnote and link spans in the order above. Nothing else changes. Headings, paragraphs etc. get no emphasis spans (decided before).
- **Renderers.** `InlineTokens::of` cuts at every boundary and gives each plain and link token the `bold`/`italic` state; footnote tokens are written outside emphasis. `InlineTextFormatter` wraps a token in `<strong>`/`<em>` (strong outside) and merges neighbouring tokens of equal style into one tag; `MarkdownInlineFormatter` writes `**`/`*` around the trimmed text of such a group (white space at its edges moves outside the marks; a group of nothing but white space is written without marks). The Markdown cell writer clips emphasis spans per line like the other spans. The whole-cell flags work as today (class in HTML, `**` around the cell in Markdown); a cell with the flag set gets no span.
- `CacheKey::FORMAT_VERSION` 20, the profile version is unchanged except that the layout reader output changes (bump it only if the cache needs it: the key already carries `FORMAT_VERSION`). Schema stays 2.
- Corpus formatters (`BlockLineFormatter`, `TableJsonFormatter`) must ignore `bold`/`italic` spans or write them in a stable way that an old state's snapshot does not know: write nothing (they stay comparable).

## Tasks

### Task 1: Model and validity
**Files:** `src/Document/InlineSpan.php`, `InlineSpanKind.php` (docblock: bold, italic are produced in cells), `tests/Unit/Document/InlineSpanTest.php`, `TableCellTest.php`.
- [ ] Failing tests: a bold span inside a link span is valid, a footnote inside bold is valid, bold and a link partly overlapping is invalid, two links nested invalid, a bold span of width 0 or with a target is invalid, `fromArray`/`toArray` round-trip of a cell with nested spans.
- [ ] Implement `areValidFor` with a stack, `isValidShape` for emphasis (width > 0, no target). Commit `Feat: allow nested bold and italic spans`.

### Task 2: Parts in the layout
**Files:** create `src/Layout/EmphasisPart.php`; modify `LayoutRun.php`, `PopplerXmlLayoutReader.php`, `src/Structure/TableLine.php`, `TableHeader.php`, `TableBuilder.php`; tests next to them.
- [ ] Failing tests: reader: fragments "Das " bold + "neue" not bold touching give a run with two parts; same style gives `[]`; a footnote marker joins the part before. `segmentsOf` merges runs with parts. `joinLines`: " " join, hyphen join, other join drops. `withText` drops inconsistent parts.
- [ ] Implement. Commit `Feat: keep the style of the parts of a run`.

### Task 3: Spans of a cell
**Files:** create `src/Structure/CellEmphasis.php` (`@internal`; parts to spans, neutral rule, split of partial overlaps); modify `TableBuilder::rows`, `InlineSpanBuilder::cell`; tests.
- [ ] Failing tests: the cases of the decisions (bullet not bold; bold in the middle; italic partly over bold; footnote placeholder inside; cell flag set means no span; no letters means no span); `InlineSpanBuilder::cell` maps offsets with placeholders.
- [ ] Implement. `CacheKey::FORMAT_VERSION` 20. Commit `Feat: bold and italic spans in cells`.

### Task 4: Renderers
**Files:** `src/Render/InlineToken.php`, `InlineTokens.php`, `InlineTextFormatter.php`, `MarkdownInlineFormatter.php`, `MarkdownRenderer.php` (clipping), tests.
- [ ] Failing tests: HTML `a <strong>b</strong> c`, nested `<strong><em>`, a link inside bold, a footnote inside bold; Markdown `a **b** c`, edge white space moved out (`**b ** c` is wrong), a bold span across a line break of a cell is written per line.
- [ ] Implement. Commit `Feat: write bold and italic spans of cells`.

### Task 5: Proof and review
- [ ] `composer check`. `tools/render-corpus.php` against the state before the branch (`git archive develop src | tar -x -C <dir>`), both corpora: all differences are cells with new `<strong>`/`<em>` (HTML) or `**`/`*` (Markdown); tables, cells and text otherwise byte-identical (compare with the emphasis tags removed). List and read at least 30 changed cells beside their pages.
- [ ] Opus review. Fix. `git flow feature finish cell-emphasis` as a call of its own. Update CLAUDE.md and the session note.
