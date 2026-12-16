# Schema 2.0, part 6d: own block kinds and `meta`

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:subagent-driven-development. TDD, `composer check` at the end.

**Goal:** A stage of a project can put blocks of its own kind (`protocol-header`) with free `meta` data into the document; the raw data carries them, the renderers show a custom block as a paragraph and ignore the meta.

## Decisions (spec: `docs/superpowers/specs/2026-12-15-schema-2-design.md`)

- `BlockKind::Custom = 'custom'`. `TextBlock::$customKind` (`?string`, set exactly for `Custom`; pattern `^[a-z][a-z0-9-]{0,63}$`, else `InvalidArgumentException`). Factory `TextBlock::custom(string $customKind, string $text, array $spans = [], array $meta = [])`. A custom block carries a plain text and spans like a paragraph (symbol font characters removed), a page like every block; it cannot be quoted, and it has no level, marker, rows, count.
- `TextBlock::$meta` (`array<string, string|int|float|bool>`, any kind): keys non-empty strings (at most 64 characters), values string, int, finite float or bool, else `InvalidArgumentException`; `withMeta(array): self` returns a copy. `toArray` writes `customKind` for a custom block (key `customKind`) and `meta` only when not empty (an object with keys sorted as given); `fromArray` reads both, refuses an invalid value, a custom block without customKind, and a customKind on another kind. The wire kind of a custom block is `custom`.
- Renderers (`HtmlRenderer`, `MarkdownRenderer`, `JsonRenderer` already generic): a custom block is written exactly as a paragraph with the same text and spans (HTML `<p>`, no extra class), including the page anchors of `PageMarks`, and it breaks a list group like a paragraph. `meta` and `customKind` are ignored. `HintText`, `ReadableText`: custom counts as text (`readableText` returns its text).
- Pipeline: `InlineSpanBuilder` treats `Custom` like a paragraph (markers become spans), `PageReferenceLinker` too, `DocumentStructurer` and the stages already pass blocks through; every exhaustive `match` over `BlockKind` in `src/` is extended (PHPStan finds them). Copies of a block in `PageReferenceLinker`, `InlineSpanBuilder`, `TextBlock::onPage/asQuote/withTableSemantics` keep `customKind` and `meta`.
- Corpus formatters (`BlockLineFormatter`, `TableJsonFormatter`) write a custom block as `custom:<customKind>` plus its text, only needed so a snapshot does not crash; no corpus document has one.
- `PublicApiTest`: `BlockKind::Custom` is public API; `CacheKey::FORMAT_VERSION` 21. README: a short section "Own block kinds" with an example stage that puts a `protocol-header` block in (the README upgrade section comes in session 8).
- Proof: HTML and Markdown of both corpora byte-identical to the state before (`tools/render-corpus.php`, old state `git archive develop src`), tests for round trip, validation, renderers (a custom block between two list items; with spans and a page).

## Tasks
1. Model: `BlockKind::Custom`, `customKind`, `meta`, factory, `withMeta`, `toArray`/`fromArray`, tests (`tests/Unit/Document/TextBlockTest.php`). Commit `Feat: add own block kinds and meta to the model`.
2. Pipeline and renderers: span builder, linker, renderers, formatters, exhaustive matches, tests, README section, `FORMAT_VERSION` 21, `PublicApiTest`. Commit `Feat: write own block kinds as paragraphs`.
3. Proof, Opus review, `git flow feature finish custom-kinds` (own call), CLAUDE.md and session note.
