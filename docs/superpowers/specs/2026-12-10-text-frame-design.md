# Text frame (part 5a of the table roadmap)

Date: 2026-12-10. Part of `2026-12-04-table-reading-roadmap-design.md`. Part 5 is split into three steps, built in this order: **5a text frame** (this document), 5b `ColumnReading::Measured` becomes standard and the old splitter is removed (synopses as tables, paragraph versus table header across a page break, footnote "n)", title with hyphen), 5c numeric tables (margin references, whitespace thousands, and the other weaknesses listed in the roadmap).

## Goal

The library measures the text frame of a document instead of assuming that the top 12 % and the bottom 12 % of a page are header and footer. The measurement replaces two fixed percentages:

- `PageNumberAnalysis::ZONE_SHARE` (12 %), also used by `HeaderFooterZone` and by the worker `bin/corpus-structure`
- `FootnoteExtractor::FOOT_ZONE_SHARE` (30 %)

Correctness is the measure (CLAUDE.md): content inside the text frame is never removed as a running header, and a header or footer outside the frame is found wherever it stands, not only within a fixed band. Results that change against 2.0.0 are judged by what the document means.

## Out of scope

- Margin columns and margin footnote numbers (5c).
- Title with a hyphen over two lines (5b).
- Use of the lateral frame edges: they are measured and recorded, but have no effect in 5a.
- A switch or an old path. The fixed zones are deleted.

## Model

**Body text style.** `BodyTextStyle` measures a fact of a page: the font size that carries the most characters on it (per page, not per section: the page numbering scheme does not exist yet when the frames are measured). A row is a body row when at least half of its characters are in that size, bold or not. It is needed to decide what counts as "enough body text".

**Document frame.** `TextFrameAnalysis` determines from the text fragments in the body text style the top and bottom edge (and the lateral edges) of the text. It does this separately for left-hand and right-hand pages, because many documents are laid out as spreads.

**Page frame as envelope.** The frame of a page is the envelope of the document frame and the frame measured on the page itself: the page may widen the document frame (top = the smaller, bottom = the larger of both), never cut it. This keeps a heading above the text, a last line a little lower than usual and a closing section of a heading and two lines inside the frame. A page with little body text (title page, table page, chapter page) takes the document frame. A page of another height than the document's (landscape) takes only its own measure, or no frame if it has too little body text. A document with fewer than three pages that have enough body text has no document frame; those pages keep their own frame, all others have none.

**No reliable frame, no zone.** If a document has too little body text for a frame, there is no header or footer zone and nothing is removed through a zone. This is safe but can leave running headers that 2.0.0 removed (see risks).

**Footnote zone.** The area of a page below the last body line and above the foot margin, or the area between the body text and the footer, is derived from the frame of the page. It replaces the 30 % band of the footnote extractor.

## Components

All are `@internal` and live in the layout namespace (`PdfReader\Layout`).

| Class | Responsibility |
| --- | --- |
| `BodyTextStyle` | the body font and size of the document, per section |
| `TextFrameAnalysis` | measures document frame (left and right pages) and page deviations |
| `TextFrames` | the result; answers for a line "in the frame, above it, or below it" and for a page "footnote zone from here to there" |

`PageNumberAnalysis`, `FootnoteExtractor` and the worker `bin/corpus-structure` ask `TextFrames` instead of computing with a percentage. `PageNumberAnalysis` keeps everything else (page numbering scheme, sections, restarts, spreads, gap bridging). `HeaderFooterZone` (new in 2.0.0, `@internal`) takes over from the fixed zone; it either disappears because `TextFrames` takes its role or stays as a thin wrapper. The plan decides this after reading the code, and the plan states which.

**Flow in the layout reader:** read fragments, measure the body text style, determine the frames, run the page number analysis (it needs the zone), build the lines. No new profile setting.

## Implementation

Test first. Sonnet subagents implement, an Opus subagent reviews after each part. Four parts:

1. `BodyTextStyle` and `TextFrameAnalysis` with fixtures from real pages (excerpts of the corpus PDFs, source recorded in `SOURCES.md`).
2. `PageNumberAnalysis` and `HeaderFooterZone` on `TextFrames`.
3. The footnote zone of `FootnoteExtractor` on `TextFrames`.
4. Corpus tool: `bin/corpus frames` and the reference `tests/Corpus/frames.tsv`.

Branch `feature/text-frame`, git flow, commits `Prefix: imperative`.

## Proof

**Reference.** `tests/Corpus/frames.tsv`: about 40 pages from the 8 library documents, confirmed by the user before use. Columns: document, page, frame (coarse), header yes/no, footer yes/no, footnote area yes/no. It includes edge cases: title pages, spreads, table pages, landscape pages, pages with footnotes. `bin/corpus frames` compares the analysis with it.

**Corpora.** All differences against 2.0.0 are read by an Opus subagent on the library corpus (8 documents) and on bs-docs (166 documents). Equality is not a goal. Differences are read by cause: (a) a header or footer that now stays or now goes, (b) a changed footnote zone. The pages reference `tests/Corpus/pages.tsv` must stay at 53/53.

**Baseline.** The table baseline (3/20 found for the standard, `Measured` 12/20) is recomputed and reported; it may move only for a reason the review confirms.

## Release

A minor release (2.1.0 expected) as long as no public interface breaks. All new classes are `@internal`; the public set is pinned by `tests/Unit/PublicApiTest.php`. The profile version and `CacheKey::FORMAT_VERSION` rise if the standard result can change, which is expected.

## Risks

- Reports made almost only of tables have little body text. The frame is then weak or missing, so there is no zone and no removal; running headers that 2.0.0 removed can stay.
- Title blocks that reach into the frame count as content and are never removed as a header.
- A page with its own layout and little text inherits the document frame and can be wrong.
- The reference is small and tuned together with the analysis, so it proves little for other documents; the review of all differences on bs-docs is the main proof.

## Open for the plan

- Whether `HeaderFooterZone` stays.
- The measure of "enough body text" on a page (a share of body lines relative to the page's lines, or an absolute count of lines); set from the real pages of the reference, not from a guess.
