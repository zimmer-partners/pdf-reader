# pdf-reader

A PHP library that reads a PDF with poppler and turns it into structured blocks (headings, paragraphs, lists, tables, footnotes, quotes, hints at figures and graphics). The blocks can be written out in different formats. Heuristics (the "stages") and output formats (the "renderers") are plugins.

The library is extracted from the web view of the app bs-docs (https://github.com/zimmer-partners/bs-docs, directory `src/TextView/`, which parses the PDFs of https://grosserrat.bs.ch). bs-docs becomes the first user of this library.

## Status (2026-11-29)

Done: the package skeleton, the document model (`PdfReader\Document`), `Document` with a schema versioned raw data format, the `JsonRenderer`, the layout model and readers (`PdfReader\Layout`), the poppler extractor with process runner and time budget (`PdfReader\Poppler`), the poppler check, the structure stages with the pdftotext fallback `TextReflower` (`PdfReader\Structure`) the `Profile` (`PdfReader\Profile`) the cache (`PdfReader\Cache`: `ParseCache`, `CacheKey` with `FORMAT_VERSION`, `FileParseCache`) and the `HtmlRenderer` with `InlineTextFormatter` and `ReferenceLinker` (`PdfReader\Render`; proved byte for byte identical to the HTML of bs-docs on 163 real PDFs of its corpus, with prefix `''`) the `MarkdownRenderer` (GFM with footnotes) with `LinkDetector`, `InlineToken`, `HintText` and the Markdown helpers `MarkdownText`, `MarkdownInlineFormatter` and `GitHubAnchorSlugger` (proved on the same 163 PDFs: the HTML did not change by a byte after `LinkDetector` was extracted, and the Markdown read by pandoc gives the same headings, tables, rows and the same text as the blocks) (plans in `docs/superpowers/plans/`: skeleton and document model, layout and poppler, structure and profile, cache, HTML renderer, Markdown renderer). the corpus tool (`PdfReader\Corpus`, `bin/corpus`: `fetch`, `add`, `run`, `diff`, `show`, `PdfSource` loaders for files and URLs; proved on the 166 recorded documents of bs-docs: the snapshot of the library parser and the snapshot of bs-docs 2.8.1 are identical text file for text file) (plan 7: `docs/superpowers/plans/2026-11-29-corpus-tool.md`). Next plans, one per step of the work in the design: facade, bs-docs switch. Nothing is released yet.

The design is in `docs/superpowers/specs/2026-11-29-pdf-reader-design.md`. `composer check` runs style, analysis, tests and the file size check. The PHPStan baseline holds the findings of the moved code (30 entries after the structure step). Reviews proved them false positives or harmless leftovers, none is a bug; the later alignment with the guidelines removes them.

## Package

- Composer package: `zimmer.partners/pdf-reader`, namespace `PdfReader\`
- PHP ^8.4, `ext-curl` is not needed, `ext-mbstring` is; poppler tools (`pdftotext`, `pdfinfo`, `pdftohtml`, `pdfimages`, `pdftocairo`) must be installed on the machine
- Results depend on the poppler version (the bs-docs host runs 20.11, the developer machine 26.10); the library must say so in its documentation

## Decisions of the design so far

- Purpose: more PDF sources with the same goal (public documents turned into readable text); heuristics are reused where they fit, other PDF types get their own heuristics
- Plugins for the **heuristics**: the existing `StructureStage` chain is the seam. A project builds a **profile**: an ordered list of stages, one profile per PDF type. The order of the stages is knowledge of the profile's author (stage order matters: footnotes before lists, tables before lists, ...)
- Plugins for the **output**: the first version ships the raw data of the parser (JSON with a schema version), an HTML renderer and a GitHub Flavored Markdown renderer (with footnotes)
- Block model: **closed**, the eight `BlockKind`s of bs-docs (heading, paragraph, table of contents, list item, footnote, table, figure hint, graphic hint); the raw data format carries a schema version from the first day
- Inline text: blocks hold plain text with footnote markers (`FootnoteMarker`). Links (web and e-mail addresses, DOIs) are recognised by a shared helper that the renderers use; project-specific links (a business number to a URL) are passed to the renderer as a function
- Entry point: `parse(PDF file, profile)` returns the document, `render(document, renderer)` returns the text. The library includes poppler calls, the time budget and a `ParseCache` interface with a file implementation and the `FORMAT_VERSION` of the cache (it depends on the heuristics, so the library owns it)
- Not part of the library: streaming and the loading hint, background jobs, visitor limits, cache warming, the grosserrat.bs.ch search client (all stay in bs-docs)
- Corpus comparison tool (`bin/corpus.php` in bs-docs, `src/Corpus/`): its code moves into the library and works on a list of PDF sources; the manifest, the downloaded PDFs and the snapshots stay with each project (PDFs are not published in the repository)
- bs-docs integrates the library with a Composer path repository during development and a VCS repository (fixed version) for the host

## Planned developments (not in the first version, keep the design open for them)

1. **Align the moved code with the coding guidelines** (first step after the move): bring the classes to the names and structure of `docs/coding-guidelines.md` class by class in `Refactor:` commits, each proved by an unchanged corpus run; the PHPStan baseline shrinks with it
   Known findings of the model classes (checked 2026-11-29): `TextBlock` constructor has ten parameters (A6; keep it, its factories are the interface, and say so in the docblock); `TextBlock::toArray()` and `fromArray()` are about 30 to 35 lines (split per block kind, internally); `FootnoteMarker` has the unnamed number `{1,3}` in its pattern (A5); general method names such as `SymbolFontCharacters::remove`, `FootnoteMarker::strip` and `replace` carry their object only in the class name (A1; renaming changes the callers in the stages, so do it after the stages are moved); bs-docs leftovers in the poppler classes (temporary file prefix `bsdocs-pdf` and the test directory name `bsdocs-missing-directory`, to be renamed together with the integration test; the comment in `PopplerPdfTextExtractor` that speaks of "the web server's user" should say "the current process user"); three PHPStan false positives of the layout readers (`max()` and `min()` on arrays that are never empty, an array offset that always exists; proved by the review of 2026-11-29, remove with code-level proof such as a `non-empty-array` assertion); stage thresholds as constructor parameters and `@internal` marks on the helper classes (both planned in the design, both change moved code); `ListDetector` passes an unused third argument `$pitches` in three calls (remove it, also in bs-docs); `StructureDraft::withItems()` declares `list<FlowItem>` but relies on its `array_values` call because `TitleExtractor` passes an array with a hole (widen the docblock or fix the caller, never drop `array_values`); five `?->` that PHPStan calls never null and one by-reference parameter type that is too wide (style only); the PHPStan false positive of `hasPageAndCount` (sealed array shape in `@phpstan-assert-if-true`, write `array{number: int, count: int, ...}`)
2. **Stage dependencies**: every stage declares what it must run before or after (`runsBefore`, `runsAfter`); the library sorts the chain and reports cycles and conflicts. Replaces the hand-ordered list of a profile
3. **Fixed phases**: named slots (for example `clean`, `blocks`, `post`) that a stage is assigned to; a middle way between a fixed list and dependencies
4. **Open block kinds**: a plugin registers its own kinds with a name and data (for example `protocol-header`); renderers show unknown kinds as a paragraph or leave them out
5. **Meta field on blocks** (possible intermediate step before 4): a free `meta` field (for example `role: "motion"`) that renderers may use or ignore
6. **Inline spans**: blocks carry a list of spans (`start`, `end`, kind `url|doi|reference|footnote`, target) instead of plain text with markers, so the raw data and all renderers see the same links; the text type and all stages would have to change
7. Further renderers (plain text, for example) once a project needs them
8. **Tidy up `HtmlRenderer`**: in the first version it is moved out of bs-docs (`InlineTextFormatter` and the reading part of `PageRenderer`) with its structure and its exact output; afterwards it is split into smaller parts (one per block kind) and brought to the guidelines in `Refactor:` commits, proved by an unchanged HTML output
   Known points: generic method names (`renderList`, `renderTable`, ...), long `renderList` and `renderTable`, HTML built from strings, the heading level loop in `renderDocument`, list nesting logic that exists twice (lists and table of contents), the id prefix (ids are not prefixed, two documents on one page would clash), footnote de-duplication, quote grouping, list nesting and heading levels are private to `HtmlRenderer` and would be copied by other renderers (a shared walker is the natural step; `MarkdownRenderer` has its own copy of exactly these three, so the walker is now worth doing; `LinkDetector` and `HintText` are shared already)
9. **Texts of the renderers as a replaceable set (`Labels`)**: the texts are German today ("Fussnoten", "Zurück zum Text", "Inhalt", "Tabelle N", "Abbildung im PDF, Seite N"), moved as they are to keep the HTML identical
10. **Cache purger**: when the cache overflows, delete all entries of an outdated format in one pass (instead of leaving them until they expire or the size limit pushes them out). Needs the entry to carry `FORMAT_VERSION`, the schema version, profile name and profile version in clear text (the file name is a hash); outdated profile versions can only be recognised when the project names its current profiles

11. **Corpus tool for projects**: `run` compares two git states of the repository it runs in, with the worker of the library (`bin/corpus-structure`, standard profile). A project with its own profile or classes passes `--worker` today; a better way is to compare two states of a project's profile without writing a worker (profile class named in an option, loaded from the state's `src/`)

## Rules

- All code follows `docs/coding-guidelines.md` (rules A1 to C4); commit messages have the form `Prefix: imperative` (`Feat:`, `Fix:`, `Refactor:`, `Test:`, `Docs:`, `Chore:`)
	- **Exception to A11 and A13 (decided 2026-11-29):** test fixtures and the corpus use real documents, not artificial ones, because the heuristics can only be proved on real layouts. Only publicly available documents are used, and the source of each fixture is recorded next to it
	- **A1 and large rebuilds (decided 2026-11-29):** code moved from bs-docs keeps its structure; the move changes namespaces and cuts the dependencies, nothing more. The new public interfaces (`PdfReader`, `Renderer`, `StructureStage`, `Profile`, `ParseCache`) get names after A1. Everything else is brought to the guidelines later, class by class, in separate `Refactor:` commits when it is touched anyway. Large architectural rebuilds are avoided
- This repository uses `git flow`
	- Only use `git flow` commands
	- Any new feature or bugfix is developed in an isolated feature or bugfix branch with an appropriate name
	- High priority patches are developed in hotfix branches
	- Claude commits in appropriate, human readable chunks and asks before a push
	- Changes to CLAUDE.md, session notes and memory (docs only) may be committed directly on `develop`
	- Configuration changes (for example `.gitattributes`, `composer.json`) go through a branch too; only docs commits (`Docs:`) go straight to `develop`
	- **Exception to C1 (decided 2026-11-29):** no Git LFS. The test PDFs are small (the fixtures of bs-docs are 20 KB in total) and stay in plain git, so that contributors need no extra tool. No file over about 1 MB is committed; a larger file needs a new decision first (a check in the build fails for it)
	- Releases use an X.y.z number format: X major (breaking changes of the plugin interfaces or the raw data schema), y minor, z technical only
- Development happens with the Superpowers plugin; Claude codes test first (TDD)
- Implementation is delegated to Sonnet subagents, code reviews run in Opus subagents; the main session designs, briefs, integrates and commits
- A change of a heuristic is proved on real PDFs with the corpus comparison (before and after), as in bs-docs
