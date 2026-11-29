# pdf-reader: design of the extracted PDF parser

Date: 2026-11-29. Status: design agreed in the brainstorming of the bs-docs branch `feature/extract-pdf-parser-library`, waiting for review.

## Goal

Move the PDF-to-structure parser of bs-docs (`src/TextView/`, about 8,800 lines, 71 files) into this library, so that other projects can use it. The first user is bs-docs itself: after the move its pages must be **identical** to today.

Other projects read PDFs of the same kind (public documents turned into readable text). Heuristics that fit are reused, other PDF types get their own heuristics. Output is not tied to HTML. Both are plugins.

### Not in the library

Search and the grosserrat.bs.ch client, streaming and the loading page, background jobs, visitor limits, cache warming, the page frame, `style.css` and `footnotes.js`, the READ/PDF/ZIP menu. All of this stays in bs-docs.

## Decisions

| Topic | Decision |
| --- | --- |
| Package | `zimmer.partners/pdf-reader`, namespace `PdfReader\`, PHP `^8.4`, `ext-mbstring`, poppler on the machine |
| Heuristics | plugins; a project builds a `Profile`, an ordered list of `StructureStage`s (variant A) |
| Output | plugins; first version: raw data (JSON), HTML, GitHub Flavored Markdown with footnotes |
| Block model | closed: the eight `BlockKind`s of bs-docs; raw data carries a schema version |
| Inline text | plain text with footnote markers; shared `LinkDetector`; project links through a `ReferenceLinker` |
| Scope | core + `ParseCache` (interface, file implementation, `FORMAT_VERSION`); corpus tool with loaders |
| Repository | own repository `zimmer-partners/pdf-reader`, built first; bs-docs switches afterwards |
| Integration | Composer path repository during development, VCS repository with a fixed version on the host |
| Code style | moved code keeps its structure (A1 only for the new public interfaces); large rebuilds are avoided; aligning the moved code with the guidelines is the **first planned development** after the move |
| Test data | real public documents (exception to A11 and A13), source recorded next to each fixture |

## Architecture

```
PdfReader\
  PdfReader                 facade: parse a PDF file with a profile, render a document with a renderer
  Layout\                   poppler XML, lines, runs, pages, images, vector drawings (from TextView/Layout)
  Poppler\                  PopplerPdfTextExtractor, ProcessRunner, TimeBudget
  Structure\                StructureStage, StructureDraft, the 30 stages and their helpers, fallback pdftotext + TextReflower
  Profile\                  Profile (name, version, ordered stages), Profile::standard()
  Document\                 Document, TextBlock, BlockKind, TableRow, TableCell, TocEntry, FootnoteMarker, schema version
  Cache\                    ParseCache, FileParseCache, FORMAT_VERSION
  Render\                   Renderer, JsonRenderer, HtmlRenderer, MarkdownRenderer, LinkDetector, ReferenceLinker
  Corpus\                   comparison tool (bin/corpus), manifest reader, PdfSource loaders
  Exception\                TextExtractionFailedException and the other library errors
```

### Entry point

- `parse(pdfFilePath, profile): Document`; with a `ParseCache` given to the constructor, `parse` reads the cache first.
- `render(document, renderer): string`.
- The method names are fixed in the plan after A1 (verb, object, condition), for example `parsePdfFile` and `renderDocument`.
- `parse` lets the library errors through (`TextExtractionFailedException` and others, never swallowed, A4).

### Heuristic plugins

- `StructureStage` has one method that takes a `StructureDraft` and returns a new one (immutable). A stage knows one thing and leaves the rest alone.
- **Public API** (semantic versioning applies): `StructureStage`, `StructureDraft`, `FlowItem`, `LayoutLine`, `LayoutRun`, `LayoutPage`, `TextBlock`, `Profile`. Helpers (`LinePitches`, `ColumnAnchor`, `ListMarker`, and others) are to be marked `@internal`; this is moved to the alignment with the guidelines, because it touches moved code.
- `Profile` has a name, a version and the ordered stages. `Profile::standard()` is the chain of bs-docs today, in its order, with its reasoning kept in the docblock. A project starts from it with `withStageInsertedAfter(StageClass, stage)`, `withStageReplaced(StageClass, stage)`, `withoutStage(StageClass)` or builds its own list. The order is the profile author's knowledge. `withIdentity(name, version)` gives the same stages another identity; the `with...` methods keep name and version, so every change of the stages needs a new identity, because name and version are part of the cache key. The stages of a profile are shared between derived profiles and between parse calls, so a stage must keep no state between calls (all stages of the standard profile are stateless).
- The library never chooses a profile; the project does.
- Thresholds that are constants in stages today (for example the 1.4 blank line limit) become constructor parameters; the defaults are today's values, so the standard profile behaves as before. This is moved to the alignment with the guidelines, because it changes moved code.

### Output plugins

`Renderer` has one method that turns a `Document` into a string; options come through the constructor.

- **`JsonRenderer`**: `schemaVersion`, title and the blocks (`TextBlock::toArray()`); an option for readable indentation.
- **`HtmlRenderer`**: a fragment, no `<html>`, `<head>` or CSS. Headings `h1` to `h4` with `id`, the table of contents as navigation with links to those ids, nested `ul`/`ol`, tables with `<th scope="row">`, consecutive quoted blocks as `<blockquote>`, footnote markers as links to a footnote list at the end, hints at figures and graphics as placeholders (with the option `pdfUrl` they link to `<PDF>#page=N`). The renderer ships **no CSS**: the look stays with the project (bs-docs keeps `style.css` and `footnotes.js`; another project styles the same markup its own way). The CSS classes get a prefix from a constructor option, default `pdf-`; bs-docs passes an empty prefix, so its markup keeps the class names its stylesheet knows today and the HTML stays identical. It is moved out of bs-docs (`InlineTextFormatter` and the reading part of `PageRenderer`) **with its structure and its exact output**.
  As built (plan 5): `HtmlRenderer(?ReferenceLinker, ?string $pdfUrl, string $classPrefix = 'pdf-')` returns the HTML of the blocks and the footnote list only, no `<article>`, title or notice (the project wraps it). Ids (`fn-N`, `fnref-N`, `footnotes-title`, heading anchors) are not prefixed. Without `pdfUrl` the hints are `<span>`s. The texts are German (see planned development 9). `ReferenceLinker` gives a regex fragment (`providePatternOfReferences()`) and the target (`buildLinkTargetForReference()`): the fragment is the last alternative of the one combined token pattern, because only one pass keeps the order of the matches (and so the output) identical. `LinkDetector` is extracted from `InlineTextFormatter` in the Markdown plan.
- **`MarkdownRenderer`** (GFM): `#` headings, indented lists, GFM tables (an empty header row when the table has none, line breaks in cells as `<br>`, `|` escaped), quotes with `>`, footnotes as `[^n]` with the definitions at the end, hints as an italic line, table of contents as a nested list with GitHub anchors (slugs made by the renderer, repeated headings counted as GitHub does).
  As built (plan 6): `MarkdownRenderer(?ReferenceLinker, ?string $pdfUrl)`; no title is written and chapters start at `#`. Bullets are `- `, `N.` and `N)` keep their number, other markers (letters) stay as text after a bullet; a sublist is indented by the marker width of its parent and, when it starts with an ordered number other than 1, preceded by a blank line (CommonMark lets only `1.` interrupt a paragraph). A table gets an empty header row when it has none; further header rows are body rows; column alignment comes from the first filled body cell; bold and italic cells are emphasis; an indent is two no-break spaces per level. Footnote blocks do not interrupt quotes or lists; a marker inside a footnote definition is written as a plain number (a footnote that points at itself loops in pandoc). Text is escaped by `MarkdownText` (also `!` before a link, `:` after a reference, `|` in link targets, line starts). Known pandoc behaviour, not a defect: a footnote referenced twice is written twice, an unreferenced definition is dropped. `LinkDetector` splits a text into `InlineToken`s (plain, footnote reference, link) in one pass with the one combined pattern; `InlineTextFormatter` (HTML) and `MarkdownInlineFormatter` write them; `HintText` words the hints for both.
- **Links**: `LinkDetector` finds web and e-mail addresses and DOIs (start, length, target); both renderers write them in their syntax. Project links (a business number to a URL) come from a `ReferenceLinker` passed to the renderer.

### Cache

- `ParseCache` is an interface; `FileParseCache` keeps JSON files. The directory, the lifetime and the size cap come from the project (A8), nothing is hard-coded.
- Key: hash of the PDF file, profile name, profile version, `FORMAT_VERSION` of the library, and the ordered class names of the profile's stages as a safety net (it catches added, removed and reordered stages, but not changed constructor arguments of a stage: those still need a version raise). A project that changes a stage raises the profile version. Two profiles for the same PDF never overwrite each other.
- `FORMAT_VERSION` belongs to the library because it depends on the heuristics; it is a constant of `CacheKey`.
- Methods of `ParseCache`: `findDocument(CacheKey)`, `storeDocument(CacheKey, Document)`, `forgetDocument(CacheKey)`. `CacheKey::forPdfFileAndProfile()` makes the key (64 hex characters, safe as a file name).
- `FileParseCache(directory, lifetimeInSeconds, maxTotalSizeInBytes, clock = null, problemReporter = null)`: all values from the project, no defaults. One file `<key>.json` per entry, written atomically; an entry that is old, damaged or of another schema version is deleted when looked up; entries older than the lifetime go when a new entry is stored (so entries of an old format or profile version do not linger); the oldest entries go when the directory gets too big (the entry just written stays; a document bigger than the whole limit is not stored); leftover temporary files of killed processes go after at most an hour. The cache is best effort: an unusable directory never breaks a parse, the first problem goes to the problem reporter as a message without a path.

### Facade

As built (plan 8): `PdfReader(Profile, ReaderSettings, ?ParseCache, PdfTextExtractor)` with `parsePdfFile(path)`, `parsePdf(bytes)`, the two-step `openPdf(bytes): OpenedPdf` (`isCached()`, `pageCount`, `parseDocument()`; the step exists because bs-docs sends the page frame and a loading hint between page count and conversion) and `renderDocument(Document, Renderer)`. `ReaderSettings` holds the page limit (100), the conversion budget (45 s), the vector budget (30 s), the file size limit (25 MiB), a `problemReporter` closure and a clock. The conversion is `PdfConverter`, moved from `TextViewService`: layout, images, vector graphics, structure, fallback to `pdftotext` + `TextReflower`; a problem that only costs a detail is reported and the parse goes on. Outcomes are exceptions (`TooManyPagesException`, `NoTextException`, `TextExtractionFailedException`); only a `Document` is cached, so a project keeps its own note for "too long" or "scan". The cache key is made from the PDF bytes (`CacheKey::forPdfAndProfile`); a profile name or version that is not UTF-8 is refused when the profile is built. A cache hit is answered before the page limit is checked.

### Corpus tool

- The code of `src/Corpus/` and `bin/corpus.php` moves into the library as `bin/corpus` (installed to `vendor/bin`): `fetch`, `add`, `run`, `diff`, `show` and the guardrails of today.
- A project owns its **manifest** (TSV file, format as in bs-docs today, documented when moved), its downloaded PDFs and its snapshots (`var/corpus/`, git-ignored). PDFs of a corpus are never committed.
- `PdfSource` is the interface that fetches the PDF for a manifest line. The library ships a loader for URLs and one for local files. bs-docs ships a loader that turns a Geschäftsnummer into the download URL.
- The URL loader uses `ext-curl`. It is listed under `suggest` in `composer.json`; the tool checks for it at start and stops with a clear message (A8).
  As built (plan 7): documents are named by an **id** (lowercase letters, digits, `.`, `_`, `-`, at most 80 characters, no `..`; a file name in the store, so uppercase is refused because macOS file systems are case-insensitive) and the manifest has the columns id, **location**, SHA-256. `PdfSource` has `supports(location)` and `loadPdf(location)`; `FilePdfSource` (relative paths against the manifest's directory with the default sources) and `UrlPdfSource` (http and https, no redirects, size limit, pause between requests, messages without user info or query) ship with the library, a project passes its own list with `--sources FILE`. Options: `--manifest`, `--store`, `--sources`, `--worker`, `--project`; an unknown option is an error. `run` compares two git states of the repository with the worker of the library (`bin/corpus-structure`); the layout of the store and of the snapshots is the one of bs-docs, so the snapshots of both tools can be compared with `diff`. The URL source is built only when a location needs it, so a corpus of files works without ext-curl.

### Tooling

- Formatter: PHP-CS-Fixer with the PER Coding Style rule set; linter: PHPStan, level 8. Both rule sets are committed (A10), `.editorconfig` sets the basics.
- The moved code is not tidied while moving. PHPStan findings in it go into a **baseline file**, so that the build is green and the findings are visible; the baseline shrinks with the `Refactor:` commits that follow. New code has no baseline entries.
- Tests: PHPUnit in two suites: `unit` (no poppler, no network) and `integration` (needs poppler, marked and run separately, A11). Real fixtures are small and committed as normal files (PDFs and recorded poppler output); no Git LFS, so contributors need no extra tool. A check in the build fails for a committed file over about 1 MB. Every fixture has its source recorded next to it.
- `composer check:poppler` moves into the library as a check of the installed tools and their versions.

## Plan of the work

Each step is a git flow branch, tests first (A11), commits with prefixes (C4).

1. Skeleton: `composer.json`, `composer.lock` (remove it from `.gitignore`), `phpunit.xml.dist`, `.editorconfig`, formatter, linter with baseline.
2. Document model and raw data with schema version, `JsonRenderer`.
3. `Layout\` and `Poppler\` with their tests and fixtures.
4. `Structure\` (with the pdftotext fallback `TextReflower`, which needs `LineJoiner`) and `Profile`, `Profile::standard()`.
5. `Cache\`.
6. `HtmlRenderer`, then `MarkdownRenderer`, `LinkDetector`, `ReferenceLinker`.
7. Corpus tool, manifest and loaders.
8. The facade `PdfReader`; release candidates `0.x`; `1.0.0` when bs-docs runs on it (the version number is asked for before every release, C1).
9. bs-docs (own branch): path repository, delete `src/TextView/` and the reading part of `src/Web/`, `AppServices` on the library, the Grosser-Rat loader and the `ReferenceLinker`, update the docs.

## Proof that nothing changes

- The 42 tests of the web view move with the code and stay green.
- Corpus run with two states (last bs-docs tag against the switched state): the 166 documents are unchanged.
- The HTML of the reading page is compared with today's output, character by character.
- `composer check:pages` and `composer check:browser` stay green, locally and on the host after the release.
- Both poppler versions are covered: the host runs 20.11, the developer machine 26.10.

## Risks

- **`HtmlRenderer`**: `PageRenderer` has 858 lines and mixes page markup with reading markup; the border is not as clean as with the stages. Mitigation: move it as it is, compare the output, tidy up later (see planned developments).
- **Cache**: the key changes (profile name and version), every entry on the host is cold after the switch. Run `bin/warm-cache.php --force` with the list after the release.
- **Maintenance**: every change of a heuristic now means changing the library, tagging it and updating bs-docs. A path repository shortens the loop during development.
- **Binary files**: the guidelines (C1) put binaries and files over 1 MB into Git LFS. This repository makes an exception (recorded in `CLAUDE.md`): the test PDFs of bs-docs are 20 KB in total, and LFS would force every contributor to install `git-lfs` (a clone without it contains pointer files and the PDF tests fail). Because LFS cannot be added later without rewriting history (forbidden by C1), the size check in the build is the guard: a file over about 1 MB never enters the history, and a larger fixture needs a new decision before it is committed. The corpus never goes into the repository.

## Planned developments (later, keep the design open)

The list lives in `CLAUDE.md` of this repository, in this order: aligning the moved code with the coding guidelines (first step, shrinks the PHPStan baseline), stage dependencies (`runsBefore`, `runsAfter`), fixed phases, open block kinds, a `meta` field on blocks, inline spans, further renderers, the tidy-up of `HtmlRenderer`. Two things keep them open:

- `Profile` hides how its order comes about; a later sorting by dependencies or phases only changes `Profile`, not the stages.
- The raw data carries a schema version, so that new block fields do not break old data.
