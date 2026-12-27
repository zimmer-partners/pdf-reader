# pdf-reader

A PHP library that reads a PDF with poppler and turns it into structured blocks (headings, paragraphs, lists, tables, footnotes, quotes, hints at figures and graphics). The blocks can be written out in different formats. Heuristics (the "stages") and output formats (the "renderers") are plugins.

The library was extracted from the web view of the app bs-docs (https://github.com/zimmer-partners/bs-docs), which parses the PDFs of https://grosserrat.bs.ch and is its first user.

## State (2026-12-28)

- **Released:** 4.6.0 (2026-12-27). Public API and raw data follow semantic versioning; `tests/Unit/PublicApiTest.php` pins the public set, everything else is `@internal`.
- **In 4.6.0:** part 9 "Nothing is lost" (`9A`, `9Ba` to `9Bc`, `9Cb`), step `9D` (a ruled grid with narrow columns is a table of text), step `9E` (the limits of the rule of `9Cb` are guarded) and step `9Ga` (`bin/corpus run` works with four processes, `--jobs N`; no reading changes). Standard profile version 40, `CacheKey::FORMAT_VERSION` 47, schema 2. Results: `docs/session-notes/2026-12-25-part-9cb-backgrounds.md`, `docs/session-notes/2026-12-26-part-9d-grids-with-narrow-columns.md`, `docs/session-notes/2026-12-26-part-9e-limits-of-the-background-rule.md`, `docs/session-notes/2026-12-26-part-9ga-parallel-corpus-run.md`; checks of the release: `docs/session-notes/2026-12-25-release-4.6.0-handover.md`.
- **On `develop` since, not released:** `9Gc` (`composer check` runs its parts at the same time; tools only): `docs/session-notes/2026-12-27-part-9gc-parallel-check.md`. Step `9F`, complete: `9Fa` (the stages know the place of each image): `docs/session-notes/2026-12-27-part-9fa-place-of-images.md`; `9Fb` (images that touch are one figure, a picture that fills its page has a hint up to 12 lines of text, a picture and a graphic that touch are one figure; 74 pages change their hints, no text changes; `bin/corpus figures`): `docs/session-notes/2026-12-28-part-9fb-figures-from-the-drawing.md`. Standard profile version 42, `CacheKey::FORMAT_VERSION` 49, schema 2.
- **Next:** the release of `9F` and `9Gc`, a step of its own (`docs/session-notes/2026-12-28-release-4.7.0-handover.md`), with the comparison on the host with poppler 20.11 (the figure hints depend on the drawing of `pdftocairo` now); then part 21 (drawn tables and their header rows; `21A` starts with a measure), then part 10.
- **Figures to hold:** tables 39/39 found, 36/39 shapes, exact rows 627/648, 0 missing numbers (private 2/2, 14/14); columns 35/35; cells 9/9 (235/235); ruled tables of bs-docs 9/9 (448/448); pages 53/53; frames 27/40; `bin/corpus figures` (presence / count right): library 55 / 54 of 58, general 99 / 94 of 104, bs-docs 178 / 178 of 181, private 0 / 0 of 1; `bin/corpus losses`: first point of part 9 in `docs/open-points.md`.

## Where things are

Each piece of information has one home. This file holds only the state of today and what applies to every task; it links, it does not copy.

| What | Where |
|---|---|
| Open points, with their target | `docs/open-points.md` |
| Parts of the plan, their order and state (German) | `docs/quality-improvement-roadmap.md` |
| Findings, decisions and rules behind parts 8 to 20 (German) | `docs/session-notes/2026-12-19-quality-review-report.md`, sections 7 and 10 |
| Result of a step: figures, what was dropped and why | its note in `docs/session-notes/` |
| Design and tasks of a step | `docs/superpowers/specs/`, `docs/superpowers/plans/` |
| History up to 2026-12-24 (frozen): every step since the start, planned developments, first design decisions | `docs/history.md` |
| Use of the library and its corpus tool, upgrade notes | `README.md` |
| Coding guidelines (A1 to C4) | `docs/coding-guidelines.md` |

Read them when the task needs them; before a stage or a reader is changed, search `docs/history.md` and the session notes for its class name. Before the design of a part, read section 7.3 (rules for every part: measure first, prove the suspected cause) and section 10 of the report.

## Package

- Composer package: `zimmer.partners/pdf-reader`, namespace `PdfReader\`
- PHP ^8.4, `ext-mbstring` is needed, `ext-intl` for the word check of the reading report and the word measure; poppler tools (`pdftotext`, `pdfinfo`, `pdftohtml`, `pdfimages`, `pdftocairo`) must be installed on the machine
- Results depend on the poppler version (the bs-docs host runs 20.11, the developer machine 26.10); the library must say so in its documentation

## Design

- **Purpose:** public documents of many kinds turned into readable text. German, French, Italian and English must read well; other languages in Latin script as far as measuring the document itself allows; other scripts are out of scope. No new words of a language in the code outside `Conventions` and `Labels` (the old places: report, section 10)
- **Terms (decided 2026-12-27), used in every message to the owner and in new documents:** the *extractor* gets the raw data out of the PDF (`PdfTextExtractor`); the *parser* recognises the parts and builds the document from them (the layout readers and the stages); the *renderer* turns the document into output (`Renderer`; not "composer", the name of PHP's package manager); the *converter* runs extractor and parser one after the other (`PdfConverter`). "Document" is the internal representation (`Document`)
- **Heuristics are stages** (`StructureStage`), and a **profile** is an ordered list of them. The order matters; a stage declares it (`OrderedStage`: `runsAfter()`, `runsBefore()`), and `StandardProfileOrderTest` proves it for the standard profile
- **The kind of a column or a table does not depend on its measures** (decided 2026-12-26): if on anything, on what its cells hold. For drawn tables: lines, or rectangular areas of different background colours, decide that something is a table; what the cells hold decides only how a cell is read, and no condition measures the height or width of a cell. Part 21 builds it (`docs/open-points.md`, part 21); the heuristics that find tables by content where nothing is drawn stay
- **No page kind chooses the stages.** Whether a measured page kind may do so is decided at part 20; nothing before may depend on it
- **Output is a renderer:** JSON (raw data with a schema version), HTML, GitHub Flavored Markdown, plain text
- **Blocks:** eight fixed `BlockKind`s and `Custom` with a name of its own; any block may carry `meta`. Text is plain text plus `spans` (links, footnotes, page references, emphasis in table cells)
- **Nothing is dropped silently:** text that leaves the document is listed as `RemovedText` with its reason, and `ReadingReport` names what is lost
- **Not part of the library:** streaming, background jobs, visitor limits, cache warming, the search client of grosserrat.bs.ch (all in bs-docs). PDFs, manifest and snapshots of a corpus stay with each project
- **Breaking changes** are collected for one major, 5.0.0; until then the parts appear in 4.x

## Proving a change

- Four corpora: library (`var/corpus`, 8 documents), general (`--corpus general`, 65), bs-docs (`--store ../bs-docs/var/corpus`, 166), private samples (`var/corpus-private`, 8; numbers and shapes only in public files)
- `composer check` (style, PHPStan, unit and integration tests, file sizes) is green before code is committed
- Every guard of a heuristic has a test that fails without the guard (take it out once to see it)
- `bin/corpus run develop HEAD` first (it compares committed states only); `tables`, `cells`, `columns`, `pages`, `frames`, `words`, `losses` and `figures` read the last run. The exact calls per corpus: `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, "How to run it"
- `bin/corpus diff` does not see list levels, header flags, the count of a figure hint or a label that moved to another column: compare the snapshot files with `cmp`, or two states with `tools/render-corpus.php` and `diff -rq`
- Every changed document is read beside its page, and a few pages are looked at in a browser: several faults showed only there
- A changed reading raises `Profile::STANDARD_VERSION` and `CacheKey::FORMAT_VERSION`
- Before a release the corpora are compared on the host with poppler 20.11 (there with `--jobs 1`, it is shared)
- The corpus worker of a project must pass the drawn rules and the word boxes to `PopplerXmlLayoutReader::read()` and the placed images to `PdfLayout::withPlacedImages()`, else it does not test ruled tables, rotated text and the figure hints

## Tried or measured and dropped (do not build again without new evidence)

- Shortening a refused table candidate at the line that does not fit: it cut real tables in the middle (step 5c-4)
- A list of German function words to join words cut at a cell edge: no evidence independent of the language tells a cut word from a whole one (release 4.2.0)
- Counting the margin numbers of row lines to find more explaining lists: it would turn footnotes into tables (step 5c-7b)
- Recognising or converting forms (step `9Ca`, part 20): dropped by the owner on 2026-12-25 after the measure; a form with drawn fields is taken as a graphic and its text is reported as lost. The forms of the corpus are observed, no target: what another change does to them is shown and weighed, but justifies no step (`docs/session-notes/2026-12-25-part-9ca-forms-dropped.md`)
- Telling an exponent or a marker list inside one piece of text ("Gebäude1, 2", "CO2") from digits: poppler gives no geometry for it (step 5c-10)

## Rules

- **Numbering of parts and steps (decided 2026-12-22):** from part 9 on, every unit of work is named `<part><step><sub-step>.<further>`: the part as a number, the step as a Latin capital letter, the sub-step as a Latin lower-case letter, further division as a Greek letter name in lower case (`alpha`, `beta`, `gamma`, `delta`, ...) after a dot (not a hyphen: the script `task-brief`, which Superpowers has in version 7.0.2 but not in 5.1.0, finds only identifiers of letters, digits and dots). Examples: `9A` (part 9, step A), `9Ab` (its second sub-step), `9Ab.gamma`. Only as many levels as needed. Use the names in plans, specs, session notes, `docs/open-points.md` and `docs/quality-improvement-roadmap.md`; branch names keep plain words. In every message to the owner during implementation and review, name the unit of work by its full name in this scheme (`9Ab.gamma`, not "the third point" or "step b"). The older names (`5c-3`, `7-4d`, `8b`, plan 1 to 3) stay as they are in the history
	- **Inside a plan too (decided 2026-12-22):** every plan names its tasks and their checklist points in this scheme, never "Task 1" and "Step 1". The tasks take the next free level below the unit of the plan, the points the level below that: in the plan of `9A` the tasks are `9Aa`, `9Ab`, ... and their points `9Aa.alpha`, `9Aa.beta`, ...; in the plan of `9Ba` the tasks are `9Ba.alpha`, `9Ba.beta`, ... and their points, for which no level is left, plain numbers that are always named with their task ("`9Ba.alpha`, point 3"). Cross-references in plans, handovers and session notes use the same names. Task headings keep the word "Task" (`### Task 9Aa: ...`), because the script `task-brief` looks for it. This overrides the template of the skill `writing-plans`
- **Open points (decided 2026-12-21, extended 2026-12-24):** every open point of the library stands in `docs/open-points.md`, with its target. Plans, specs, handovers and this file link to it and keep no lists of their own; older "Open" sections are history
	- **Before a spec:** go through `docs/open-points.md` for points with this part as their target and for points that touch the same classes, the same cause or the same pages. The spec names each hit and either takes it in or puts it off in one sentence. Before the plan, look once more for points added since
	- **What is taken in** belongs to the subject and gets a task and a commit of its own, so the corpus comparison still shows which change caused which difference. Anything else stays in the list
	- **A closed point** is removed in the same branch, and the commit names what closed it. Before every `/clear` the session adds the points it leaves
- **Record of a step (decided 2026-12-24):** the result goes into the session note of the step. In this file the section "State" is replaced, never extended: no status paragraphs. A lesson that applies to every later task goes into "Proving a change" or "Tried or measured and dropped", in one line. This file stays under 20,000 characters
- **Correctness is the measure (decided 2026-12-08):** semantic and structural correctness and consistency of the result are the measure of every change. Results that stay the same across releases are explicitly not a goal; byte-identical corpus runs only show what changed, they do not justify keeping a reading that is wrong. A new reading becomes the standard as soon as the review of its differences (all of them, read by a review subagent, model as below) shows it is better; the old path stays only where the public API (semantic versioning) forces it and is deleted in the next major version
	- **Comparison with the old splitter (decided 2026-12-08):** whenever a reading is compared with the old column splitter (or any other old path), the better semantics, structure and consistency of the result weigh more than agreement with the splitter; where the splitter and the new reading differ, decide by what the document means, not by which one equals the old output
- All code follows `docs/coding-guidelines.md` (rules A1 to C4); commit messages have the form `Prefix: imperative` (`Feat:`, `Fix:`, `Refactor:`, `Test:`, `Docs:`, `Chore:`)
	- **Exception to A11 and A13 (decided 2026-11-29):** test fixtures and the corpus use real documents, not artificial ones, because the heuristics can only be proved on real layouts. Only publicly available documents are used, and the source of each fixture is recorded next to it
	- **A1 and large rebuilds (decided 2026-11-29):** code moved from bs-docs keeps its structure; the move changes namespaces and cuts the dependencies, nothing more. The new public interfaces (`PdfReader`, `Renderer`, `StructureStage`, `Profile`, `ParseCache`) get names after A1. Everything else is brought to the guidelines later, class by class, in separate `Refactor:` commits when it is touched anyway. Large architectural rebuilds are avoided
- This repository uses `git flow`
	- Only use `git flow` commands
	- Any new feature or bugfix is developed in an isolated feature or bugfix branch with an appropriate name
	- High priority patches are developed in hotfix branches
	- Claude commits in appropriate, human readable chunks and may push without asking (decided 2026-12-20: branches, `develop`, and git flow releases with their tags, so that longer autonomous tasks can secure their intermediate states). A pushed release tag reaches no project by itself: bs-docs and Dossier require exact versions of this library
	- Changes to CLAUDE.md, session notes and memory (docs only) may be committed directly on `develop`
	- Configuration changes (for example `.gitattributes`, `composer.json`) go through a branch too; only docs commits (`Docs:`) go straight to `develop`
	- **Git LFS (decided 2026-12-22, replaces the exception to C1 of 2026-11-29):** PDFs are kept in Git LFS (`.gitattributes`), as C1 asks. No other file over about 1 MB is committed; `composer check:file-sizes` fails for a file over that size outside LFS. Documents that may not be published (the private samples of the quality review and other sensitive documents) are kept in the private repository `zimmer-partners/pdf-reader-artefacts` with LFS, a submodule at `docs/private-artefacts` (branch `develop`); this public repository holds only its address
	- Releases use an X.y.z number format: X major (breaking changes of the plugin interfaces or the raw data schema), y minor, z technical only
- Development happens with the Superpowers plugin; Claude codes test first (TDD)
- Implementation and code reviews are delegated to subagents; model and effort follow the section "Modelle und Subagenten" of the global `CLAUDE.md` (decided 2026-12-22; heuristics and stages count as implementation with judgement, so never as mechanical work); the main session designs, briefs, integrates and commits
- A change of a heuristic is proved on real PDFs with the corpus comparison (before and after), as in bs-docs
