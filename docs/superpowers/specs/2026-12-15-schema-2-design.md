# Part 6: schema 2.0 (release 4.0.0)

Decided 2026-12-15 in a brainstorm with the user. Scope: inline spans, page per block, table semantics, open block kinds and a `meta` field, all in one release 4.0.0 at the end (one break for bs-docs). `Document::SCHEMA_VERSION` goes from 1 to 2 in 6a (develop is unreleased until 4.0.0, so 6b to 6d add fields without a further bump).

## Goal and rules

- The raw data carry what the renderers used to guess (links, page references, header rows, number values), so JSON, HTML and Markdown read the same facts.
- Correctness is the measure ([[CLAUDE.md]] rules). Proof per sub-part: the HTML and Markdown of both corpora (library 8, bs-docs 166) are byte-identical to release 3.1.0 except where the sub-part deliberately adds something (page marks, links by page, `<th>` by the model); every difference is listed and reviewed.
- Old paths to remove at 4.0.0: `defined`/`constant` of `ZONE_SHARE` in `bin/corpus-structure`, the renderer-side link detection that spans replace (`LinkDetector` runs in the span stage, not in the renderers; the project function for business numbers moves to the profile, see 6a), `FootnoteMarker` placeholders in the document (they stay inside the pipeline only). The column splitter, `ColumnReading` and `RunningHeaderRemover` are gone already (3.0.0, 2.0.0).

## Data model

- `TextBlock`: `text` is plain text without markers; new `spans` (`list<InlineSpan>`), `pdfPage` (from 1), `printedPage` (`?string`, as printed: "12", "iv"), `meta` (`array<string, string|int|float|bool>`); `kind` stays the enum `BlockKind` for the eight known kinds, and an own kind is `BlockKind::Custom` plus `customKind` (a name such as `protocol-header`). Renderers show a custom block as a paragraph (its text) and ignore what they do not know.
- `InlineSpan`: `start`, `end` (character offsets in the plain text, end exclusive), `kind` (`footnote`, `url`, `email`, `doi`, `reference`, `page`, `bold`, `italic`), `target` (`?string`: footnote number, URL, block anchor, ...). An unknown kind is ignored by every renderer; spans of one block never partly overlap (nesting is allowed for bold and italic).
- A page of a block is the page where it starts (decided: start page only). A figure or graphic hint keeps its page in `pdfPage` (the old use of `number` for it ends).
- `TableRow::$header` (several header rows possible), `TextBlock::$rowHeaderColumn` for tables (`?int`), `columnKinds` (`text|amount|percent|year|reference|account` per column; a kind is set only where the stages know it for sure: `amount` from `TableBuilder`/`AmountText`, `reference` the margin number column, `account` from `AccountNumberColumn`, `year` for a year header over values without a thousands separator, `percent` when every value has a percent sign; everything else is `text`, never guessed); colspan only for a spanning header cell whose label `TableHeader` already placed at the first column of its group, and only where no other cell moves, `TableCell::$colspan` (default 1; only where no cell moves), `TableCell::$value` (`?CellValue`: `number` as a plain JSON number (int where whole, else float; decided 2026-12-15), `unit` `null|%|CHF|...`; only for amounts, the printed text stays; format from the `Conventions`: thousands separator, decimal sign, minus in front, behind or as brackets; a value that cannot be read clearly is `null`), bold and italic of part of a cell as spans (the cell flags stay for the whole cell).
- `Document::fromArray` refuses schema 1 (the cache entries are refused by `CacheKey::FORMAT_VERSION` anyway).

## Pipeline

Stages keep working with plain text and `FootnoteMarker` placeholders. A new last step, `InlineSpanBuilder` (part of `DocumentStructurer`, not a profile stage), turns each block's text into plain text plus spans: footnote markers become `footnote` spans, `LinkDetector` finds url, email and doi, the `Conventions` of the profile (new `referencePattern` and `pageReferencePatterns`; the business number pattern exists, now with `referenceUrlTemplate`, a URL with `{number}`; decided 2026-12-15, serialisable, no closure; a function `referenceTarget` may stand beside it for rules a template cannot express) give `reference` (target: the URL) and `page`, emphasis spans come only from cells (a part of a cell where one run is clear) and whole blocks; **emphasis inside running text is not read in 6a to 6d** (decided 2026-12-15: the runs carry bold and italic, but `LineJoiner` joins them into plain text, and markers through all stages would break the promise that no stage changes; a minor release can add it later as further spans). Offsets are final because no stage runs after it. Page references ("siehe Seite 16", "S. 54 ff.") are resolved with the page numbering scheme of part 4 to the first block with that printed page; an unresolvable one stays text. `printedPage` comes from `FlowItem::$printedPage`.

## Renderers

`HtmlRenderer` and `MarkdownRenderer` read spans instead of tokens (`InlineToken`, `InlineTextFormatter`, `MarkdownInlineFormatter` become span walkers); page marks and anchors (`id="p-16"`, a page comment or a small marker in Markdown, decided in 6b); `<thead>`, `<th scope>`, `colspan` from the model; the project function for references of the renderer is gone (the target is in the span; bs-docs passes its template in its `Conventions`). Page marks (decided 2026-12-15): an anchor without visible text, `<a id="p-16"></a>` before the first block of a printed page, in HTML and in Markdown (as an HTML anchor); a reference "siehe Seite 16" is a link to `#p-16`; nothing changes the look. `JsonRenderer` writes schema 2.

## Sub-parts and sessions (clear between sessions)

Each sub-part: plan (`superpowers:writing-plans`), feature branch with git flow, Sonnet implements test first, Opus reviews, corpus proof, merge to `develop`, session note updated. Sessions are separated by `/clear`; each starts by reading `docs/session-notes/2026-12-15-schema-2.md` and the section of this spec.

| Session | Content |
| --- | --- |
| 1 | Plan 6a (spans, schema bump, `InlineSpanBuilder`, renderers read spans; HTML and Markdown byte-identical to 3.1.0) |
| 2 | Execute 6a, review, merge |
| 3 | Plan 6b (pdfPage, printedPage, page marks, page references as spans) |
| 4 | Execute 6b, review, merge |
| 5 | Plan 6c (header rows, row header column, column kinds, number values, colspan, bold spans in cells) |
| 6 | Execute 6c, review, merge (the biggest proof: tables of both corpora cell by cell) |
| 7 | Plan and execute 6d (custom kinds, meta; small) |
| 8 | Release 4.0.0: README "Upgrading from 3.1.0", old paths removed, `PublicApiTest`, `composer check`, browser look at pages, tag; push only after an explicit yes |
| 9 | bs-docs follows (own repository; switch to 4.0.0, project function for business numbers into its `Conventions`) |

## Open points left for the plans

- 6a: which spans a cell gets for part of its text (only where one run is clear); how `LinkDetector` and the span builder share the pattern code.
- 6b: how a block over a page break and a table over a page break are anchored (start page, decided); how a page reference to a page without a block resolves (stays text).
- 6c: the exact test cases for the number formats (`1'234.5`, `-45 587`, `12,3 %`, `(1,5)`) from the corpora.
