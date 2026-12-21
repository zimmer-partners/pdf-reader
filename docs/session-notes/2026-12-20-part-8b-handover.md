# Part 8b: handover for the implementation (2026-12-20)

The design of part 8b is approved by the owner: `docs/superpowers/specs/2026-12-20-loss-report-design.md` (commit `d56a762`, pushed). Nothing is built yet. Part 8a (`feature/general-corpus-word-measure`) is not merged; 8b builds on its classes (`PdfReader\Completeness`, the word measure of `src/Corpus`), so the first step is to finish that branch with git flow (`git flow feature finish`) before starting 8b's first feature branch, unless its review is still open (then branch 8b from it and say so).

## How to work (decided by the owner, 2026-12-20)

- Autonomous: write each plan with `superpowers:writing-plans`, then execute it without asking for a go-ahead (`superpowers:subagent-driven-development`).
- **Implementation by Opus subagents** (`model: "opus"`), **reviews by Fable subagents** (`model: "fable"`). This replaces the older rule "Sonnet implements, Opus reviews".
- Test first; `composer check` green before every merge; corpus comparison before and after on the four corpora (library 8, bs-docs 166 with `--store ../bs-docs/var/corpus`, general 65 with `--corpus general`, private 5 from `var/corpus-private`).
- Push: allowed without asking, but always as a call of its own (`git push origin <branch>`), never chained with `git add`, `git commit` or `cd` (`~/.claude/CLAUDE.md`, section "Git und Sandbox").
- After each of the three plans: update the status in `CLAUDE.md`, write a short session note, and stop for a `/clear` with the one line to paste.
- Questions to the owner in plain words: no coined shorthand, no code jargon without a short explanation and an example.

## The three plans, in order

1. **List of removed text** (spec section 1): entries (page, text, reason) from the layout reader, `PageNumberRemover`, `TableOfContentsDetector`, `VectorFigureStage` and the plain path; two classes (removed rightly / loss with a reason); the corpus tool counts with the list. Reading byte-identical on all four corpora. Branch suggestion `feature/removed-text-list`.
2. **Scan pages get the plain text** (section 2): pdftotext in every conversion, split at form feeds; measure the ratio of layout characters (with the list) to pdftotext characters on every page of the four corpora first, set the bounds from that; reflow per page or per run of scan pages, decided on `22.0834.02`. `CacheKey::FORMAT_VERSION` 38 -> 39. Branch suggestion `feature/scan-pages-plain-text`.
3. **Check and report** (section 3): page-by-page matching, public `ReadingReport`, `ReaderSettings::$readingReporter`, sentences to `problemReporter`, `ext-intl` in `suggest`; the corpus tool takes the same matching. Then release 4.5.0 (README section; host comparison on poppler 20.11 first). Branch suggestion `feature/reading-report`.

Group D (care of the corpus tool) is a small plan of its own after these, without a design.

## Line to paste after /clear

Plans 1 and 2 are done (`docs/session-notes/2026-12-20-part-8b-1-removed-text.md`, `docs/session-notes/2026-12-21-part-8b-2-scan-pages.md`). Next is plan 3:

```
Part 8b umsetzen gemäss docs/session-notes/2026-12-20-part-8b-handover.md: Plan 3 (Prüfung und Bericht) schreiben und selbständig ausführen, Opus implementiert, Fable reviewt. Stand von Plan 2: docs/session-notes/2026-12-21-part-8b-2-scan-pages.md.
```

## State after plan 3 (2026-12-21)

Plans 1 to 3 are merged into `develop` and pushed (the open points of plan 2 closed on `bugfix/scan-page-open-points`; plan 3 on `feature/reading-report`, note `docs/session-notes/2026-12-21-part-8b-3-reading-report.md`, plan with its "Result" `docs/superpowers/plans/2026-12-21-reading-report.md`). Next is release 4.5.0: README "Upgrading from 4.4.1" is written; before the tag the comparison runs once on the host with poppler 20.11 (spec section 4), then `git flow release`, then group D, then the overview of the master plan before part 9.

Line to paste after /clear:

```
Release 4.5.0 vorbereiten gemäss docs/open-points.md (Abschnitt "Release 4.5.0") und docs/session-notes/2026-12-20-part-8b-handover.md: Vergleich auf dem Host mit poppler 20.11, dann Release mit git flow; danach Gruppe D (ebenfalls in docs/open-points.md).
```

## Decided by the owner (2026-12-21), before the release

1. Close now, on `bugfix/reading-report-open-points`: (a) words of a block that runs over two or more page breaks (or a caption glued into an earlier paragraph) count as lost; a block counts for every page it spans, not only its start page; (b) a hard bound on the work of `NearPageMatching` for the alternating worst case of `FlowBounds`.
2. Group D gets: the steps of the word measure (`bin/corpus words`, "the step that loses most") still compare whole states, not page by page.
3. The release step does: measure the extra time of pdftotext per conversion (plan 2) and of the check on the host with poppler 20.11, beside the host comparison.

Since 2026-12-21 the open points of 8b and all later work stand in `docs/open-points.md`; the lists above are history.
