# Part 8b, plan 1: the list of removed text (2026-12-20)

Branch `feature/removed-text-list` (merged into `develop`). Spec `docs/superpowers/specs/2026-12-20-loss-report-design.md` section 1, plan `docs/superpowers/plans/2026-12-20-removed-text-list.md`. Implementation by Opus subagents, a Fable review per task and of the whole branch; every finding fixed.

## What was built

- `RemovedText` (PDF page from 1, text, reason; built only through `RemovedText::tryToList()`, which gives null for an invisible text or a page below 1, so the list never fails a conversion) and `RemovalReason` with `isLoss()`, both `@internal` in `PdfReader\Completeness`.
- `PdfLayout::$removedTexts` (filled by `PopplerXmlLayoutReader`), `StructureDraft::$removedTexts` (copied by `fromLayout`, stages append with `withAddedRemovedTexts`), `TextReflower::reflowWithRemovedTexts()` returning `ReflowedText` (the plain path; pages counted with the empty pages of pdftotext).
- Reasons removed rightly: `drawn-twice`, `written-twice`, `outside-the-page`, `tab-cut-by-the-page-edge`, `page-number`, `running-header-or-footer`, `contents-page-number`, `document-number-under-the-title` (plain path and `TitleExtractor`), `bullet-written-as-a-letter` (the "o" of Word bullets, `ListDetector`). Losses with a reason: `rotated` (decided before "outside the page": pdftohtml puts rotated text off the page), `unreadably-small`, `text-of-a-graphic` (`VectorFigureStage`), `footnote-marker-of-a-heading` (`FootnoteExtractor` and `TitleExtractor` strip markers of headings, contents and the title; helper `StrippedMarkers`).
- Corpus tool: `StateWords::removedTextsOf`/`ofRemovedTexts` (duck-typed), `StageTrace` gives each stage the entries it appended (a stage that replaces the list is refused, the trace falls back to untraced), the worker passes the entries of reading and of the plain path. `WordsJsonFormatter`: a document is listed when a state carries entries; rightful entries are put back (`onPurpose`), then each loss reason (`lossWithReason`), a put-back that raises `lost` is refused; steps put their own entries back (never above their plain `lost`). Identity `found + joined + split + lost + onPurpose + with reason = words`. Report column `with reason`, line `loss with a reason: ...`, the guardrail watches `lost + with reason` when both states are listed. Git states without the list keep the old rule. README "Word measure" updated.

## Proof

- Reading unchanged: `bin/corpus run develop HEAD` 0 changed documents on the library corpus (8), bs-docs (166), the general corpus (65) and the private samples (5), guardrails ok; HTML and Markdown of all four corpora byte-identical to `develop` (`tools/render-corpus.php`).
- Sum identity holds in all 244 words files, all listed.

| corpus | lost before -> after | on purpose | with reason (per reason) |
|---|---|---|---|
| library (8) | 3092 -> 396 | 4322 -> 4854 | 2164: rotated 1914, text-of-a-graphic 249, footnote-marker-of-a-heading 1 |
| bs-docs (166) | 9752 -> 6052 | 10521 -> 11606 | 2615: text-of-a-graphic 2462, rotated 145, footnote-marker-of-a-heading 7, unreadably-small 1 |
| general (65) | 33961 -> 31057 | 15998 -> 16074 | 2828: text-of-a-graphic 1462, rotated 1229, footnote-marker-of-a-heading 109, unreadably-small 28 |
| private (5) | 519 -> 9 | 29 -> 41 | 498: rotated 497, footnote-marker-of-a-heading 1 |

What is still lost is mostly plan 2 (scan pages with an invisible text layer: bs-docs 22.0834.02 4630, 26.0321.01 and 26.0331.01 397 each; general vd-payerne-pv 13773) and `un-ar` (Arabic, 15868, out of scope).

## Remaining step losses, sorted (measured on the snapshots after the new entries)

Faults, not fixed (no entry, a stage loses text it should keep):
- bverfg p1, p2 (about 160 words, reading): bold text drawn twice in pieces cut at different places; neither `findLayerBelow` nor `DoubledText` applies, the pieces are glued ("LLeitsätze").
- de-skript-ulm (323, reading): umlauts as separate fragments ("f¨" + "ur"), formula subscripts.
- bs-docs 26.0939.01 p17, p18 (101, reading): map labels cut into pieces.
- `TextReflower::paragraphsOfPage` drops a marker-only line ("1.", "a)", "–") at the end of a page or before another marker-only line (found by a fuzz of the review; private rahmenvereinbarung p2 "5."). Fixed 2026-12-21 on `bugfix/plain-path-marker-lines`.
- bs-docs 25.1737.01 p3: clause paragraphs read as headings, so their raised clause numbers are stripped as markers (listed as loss).

Blur of the measure:
- Rotated chart labels written digit by digit (bs-budget p16, p29 to p33, about 230 words): each digit is listed, but numbers of three digits cannot be rebuilt from single letters.
- Hyphen pieces (ParagraphBuilder library 117, bs-docs 121, general 739; TextCellTableDetector bt-drs 113): lost when the word breaks over a page (a block counts on its start page) or a piece is no surplus document-wide.
- Joined broken numbers of amount grids (bl-afp p405 to p410, 14), markers glued to a year in headings (ff-de, ff-it 71 each), markers or cell numbers glued by pdftotext, spaced drop caps.

## Open

- Marker strips outside the touched classes have no entry: `InlineSpanBuilder::withoutMarkers` strips markers of headings and contents in a profile without `FootnoteExtractor` (and on its error path).
- `RemovedFlowItem::of` lists a block by `readableText()` (a contents block only its title, a list item without its marker); the stages that use it remove almost only lines.
- The bound "on purpose is a count per word" (at most 40 of 40 423) was measured without the list and can be wider now; not measured again.
- `document-number-under-the-title` counts as removed rightly (the number is metadata of the title); a project that shows it to readers may see it otherwise.
- A test with multibyte text before the number of `TitleExtractor` would pin the byte offsets (the code is right).

## Next

Plan 2 of part 8b: scan pages get the plain text (spec section 2). Line to paste after /clear:

```
Part 8b umsetzen gemäss docs/session-notes/2026-12-20-part-8b-handover.md: Plan 2 (Scan-Seiten erhalten den Klartext) schreiben und selbständig ausführen, Opus implementiert, Fable reviewt. Stand von Plan 1: docs/session-notes/2026-12-20-part-8b-1-removed-text.md.
```
