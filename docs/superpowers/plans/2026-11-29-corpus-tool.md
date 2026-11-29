# Corpus Tool Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the corpus comparison tool of bs-docs (`/Users/Moritz/Sites/bs-docs/src/Corpus/`, `bin/corpus.php`, `bin/corpus-structure.php`, `tests/Unit/Corpus/`) into the library as `PdfReader\Corpus` and `bin/corpus`, without anything that belongs to grosserrat.bs.ch, and add the `PdfSource` loaders (files, URLs).

**Architecture:** The tool keeps its structure and its on-disk layout (`<store>/pdf/<id>.pdf`, `<store>/poppler/<id>/{layout.xml,images.txt,page-N.svg,meta.json}`, `<store>/snapshots/<name>/{<id>.txt,summary.tsv,meta.json}`), so that a store and snapshots made by bs-docs can be read by the library tool and the other way round. What changes: the document "number" (`\d{2}\.\d{4}.\d{2}`) becomes a generic document **id**; the manifest column "address of the PDF" becomes a **location** that a `PdfSource` loads; bs-docs classes (`PdfLocation`, `CurlHttpTransport`, `GrosserratSearchClient`, `TextViewService`) are cut out. The worker structures the recorded poppler output with the classes of one git state of the repository the tool runs in (the library itself).

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer `@PER-CS`, PHPStan level 8 with the baseline, poppler, git, `tar`; `ext-curl` only for `UrlPdfSource` (listed in `suggest`).

**Process rules (apply to every task):** branch `feature/corpus-tool` from `develop` (`git flow feature start corpus-tool`); test first for everything new; moved code keeps its structure, only the named edits change it; small commits `Prefix: imperative` with the two trailer lines `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>` and `Claude-Session: https://claude.ai/code/session_019wWqDgGEijBn9v26PVAAZD`; follow `docs/coding-guidelines.md` for new code (moved code: A1 exception, no tidy-up now); `composer check` green before every commit; the PHPStan baseline may only gain entries for moved code that PHPStan flags (list them in the report), new code has none; never push. Moved tests are moved with their code, adapted to the new names; if a moved test needs a fixture that is not in the repository, use the real small PDFs of `tests/fixtures/` (source list in `tests/fixtures/SOURCES.md`) or build the inputs in the test.

**Generalisation rules (the same in every task):**

- Namespace `BsDocs\Corpus` → `PdfReader\Corpus`; tests in `PdfReader\Tests\Unit\Corpus`. Other bs-docs classes → their library counterparts: `BsDocs\TextView\TextBlock` → `PdfReader\Document\TextBlock`, `BsDocs\TextView\ProcessRunner` → `PdfReader\Poppler\ProcessRunner`, `BsDocs\Exception\TextExtractionFailedException` → `PdfReader\Exception\TextExtractionFailedException`, layout readers `PdfReader\Layout\…`, `PdfReader\Structure\DocumentStructurer::forProfile(PdfReader\Profile\Profile::standard())`.
- "number" → "id" in names of variables, methods, parameters, messages and tests of the corpus code (`isDocumentNumber` → `isDocumentId`, `$number` → `$id`, `pdfPath($number)` → `pdfPath($id)`, `ManifestEntry::$number` → `$id`, `$url` → `$location`, `recordedNumbers()` → `recordedIds()`, `--accept KIND:ID`).
- A document id matches `/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/` and does not contain `..`; it is used as a file name, so this is the only check that keeps paths inside the store. The real ids of bs-docs (`26.5151.02`) match.
- Error messages and usage texts are English and say nothing about grosserrat.bs.ch, web views or the app.

---

### Task 1: The pure classes (no I/O beyond reading files)

**Files:** copy from bs-docs `src/Corpus/` and `tests/Unit/Corpus/`: `ArgumentList`, `BlockLineFormatter`, `ComparisonResult`, `DocumentChange`, `DocumentCounts`, `LineDiff`, `SnapshotComparison`, `SnapshotReport`, `SnapshotSummary`, `Violation` and the tests `ArgumentListTest`, `BlockLineFormatterTest`, `LineDiffTest`, `SnapshotComparisonTest`, `SnapshotReportTest`, `SnapshotSummaryTest` into `src/Corpus/` and `tests/Unit/Corpus/` of the library.

- [ ] **Step 1:** `git flow feature start corpus-tool`. Copy the files, apply the generalisation rules (namespace, `TextBlock`, number → id; the `--accept` kinds and the snapshot text format stay exactly as they are, because snapshots of both tools must be comparable). Where one of these classes has a document-number pattern, replace it by the id rule above (put the rule in one place: `CorpusStore::isDocumentId()` comes in Task 2, so for now keep a private constant in the class that needs it and move it in Task 2).
- [ ] **Step 2:** Adapt the tests to the new names; add a test to `ArgumentListTest` for the string options that Task 4 needs (`--manifest FILE` read as a string option) if `ArgumentList` has no `stringOption()`; add the method (name: `stringOption(string $name, ?string $default = null): ?string`) test first.
- [ ] **Step 3:** `composer check` green. Commit `Feat: move the pure parts of the corpus tool from bs-docs`.

---

### Task 2: Store, manifest, sources and fetching

**Files:**
- Copy and generalise: `CorpusStore`, `Manifest`, `ManifestEntry`, `FetchResult` and their tests (`CorpusStoreTest`, `ManifestTest`)
- Create: `src/Corpus/PdfSource.php`, `src/Corpus/FilePdfSource.php`, `src/Corpus/UrlPdfSource.php`, `src/Exception/PdfSourceException.php`, `src/Exception/PdfTooLargeException.php`
- Copy and rewrite: `PdfFetcher` (and `PdfFetcherTest`)
- Create tests: `tests/Unit/Corpus/FilePdfSourceTest.php`, `tests/Unit/Corpus/UrlPdfSourceTest.php`, `tests/Integration/Corpus/UrlPdfSourceServerTest.php`, `tests/Support/FakePdfSource.php`

- [ ] **Step 1: Generalise `CorpusStore`, `Manifest`, `ManifestEntry`, `FetchResult`.**
  - `CorpusStore`: `NUMBER_PATTERN` → `ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]{0,79}$/'`, `isDocumentId()` also refuses an id that contains `..`; `recordedIds()` lists the ids whose `layout.xml` exists, in natural order (`strnatcmp`).
  - `ManifestEntry(string $id, string $location, string $sha256 = '')`.
  - `Manifest`: columns id, location, SHA-256 (tab separated, `#` comments, same rules as today); a location must be non-empty, at most 2000 characters and contain no control character (so a tab or line break cannot split a line); the `PdfLocation` check is gone (a `PdfSource` decides whether it can load a location). The header comment of the written file says "id, location of the PDF (an address or a file path), SHA-256 ... Written by bin/corpus".
  - Tests: moved tests adapted; add tests for the id rule (`a/b`, `..`, `.hidden`, an empty id and 81 characters are refused; `26.5151.02`, `contract_1` accepted) and for a location with a tab.
- [ ] **Step 2: Test first for `PdfSource` and the file source.** `tests/Support/FakePdfSource.php` is a `PdfSource` that answers from an array (`location => bytes`) and throws `PdfSourceException` for an unknown location, counts its loads. `FilePdfSourceTest`: `supports()` is true for `docs/a.pdf` and `/abs/a.pdf` and false for `https://x.ch/a.pdf` and `file://x`; `loadPdf()` reads a file, a relative location is resolved against the base directory given to the constructor; a missing file and a directory give `PdfSourceException`; a file over the size limit gives `PdfTooLargeException`.
- [ ] **Step 3: Create the interface and the exceptions.**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\PdfSourceException;

/**
 * Brings the PDF for a location of the manifest: a source knows which locations it can load (an address, a file path,
 * a business number of a project) and loads one of them. The corpus tool asks the sources in the order they were given
 * and takes the first that supports the location.
 */
interface PdfSource
{
    public function supports(string $location): bool;

    /**
     * @return string the bytes of the file (the tool checks that they start with %PDF)
     *
     * @throws PdfSourceException when the location cannot be loaded
     */
    public function loadPdf(string $location): string;
}
```

`PdfSourceException extends \RuntimeException`; `PdfTooLargeException extends PdfSourceException` (the PDF is larger than the limit of the source). Both are `final`-free base/child as shown, with a one-line docblock.
- [ ] **Step 4: `FilePdfSource`** (`__construct(private ?string $baseDirectory = null, private int $maxBytes = 25_000_000)`): supports a location without a URL scheme (`#^[A-Za-z][A-Za-z0-9+.-]*://#` does not match); loads with `file_get_contents` after checking `is_file` and `filesize`.
- [ ] **Step 5: `UrlPdfSource`** (`__construct(int $timeoutSeconds = 60, int $maxBytes = 25_000_000, int $secondsBetweenRequests = 1)`): supports `http://` and `https://` locations; the constructor throws `\RuntimeException('The URL source needs the PHP extension curl (composer suggest ext-curl).')` when `curl_init` does not exist; `loadPdf()` uses curl like `BsDocs\Http\CurlHttpTransport` (`/Users/Moritz/Sites/bs-docs/src/Http/CurlHttpTransport.php`): the body is collected in a write function that stops at `maxBytes` (→ `PdfTooLargeException`), `CURLOPT_MAXFILESIZE_LARGE`, no redirects followed, only HTTP and HTTPS, connect timeout 5 s, user agent `pdf-reader corpus tool`; a status other than 2xx, a timeout or a connection error give `PdfSourceException` with a message without the query string; the source sleeps `secondsBetweenRequests` after every request (in `finally`), so the origin is asked at the pace the caller chose. `UrlPdfSourceTest` (unit): `supports()` cases, the constructor message when curl is missing is not testable (skip it). `UrlPdfSourceServerTest` (integration suite, starts `php -S 127.0.0.1:<free port>` with a router script in `tests/Support/` that serves a small PDF from `tests/fixtures/`, a 404, a slow answer and an oversized answer): loads the PDF, 404 gives `PdfSourceException`, oversized gives `PdfTooLargeException`; the server process is stopped in `tearDown`.
- [ ] **Step 6: Rewrite `PdfFetcher`** so that it takes `list<PdfSource> $sources` and the store instead of the transport and the pause: `fetch(ManifestEntry)` keeps today's logic (present file with the right hash → `PRESENT`, a different hash → `REPLACED`, no PDF header → `FAILED`), but loads with `$source->loadPdf($entry->location)` of the first supporting source (none: `FAILED`, detail `no source loads this location`), maps `PdfTooLargeException` to `TOO_LARGE` and `PdfSourceException` to `FAILED`, and drops the pause and the `PdfLocation` check. Adapt `PdfFetcherTest` (uses `FakePdfSource`; add a test for the order of sources and one for the unsupported location).
- [ ] **Step 7:** `composer check` and `composer test:integration` green. Commits: `Feat: move the corpus store and manifest from bs-docs and name documents by id`, `Feat: add PdfSource with a file source and a URL source`, `Feat: fetch corpus PDFs through PdfSource` (three commits).

---

### Task 3: Recording, source trees, the run and the worker

**Files:**
- Copy and generalise: `PopplerRecorder`, `SourceTree`, `CorpusRun` and their tests (`PopplerRecorderTest`, `SourceTreeTest`, `CorpusRunTest`)
- Create: `bin/corpus-structure` (the worker; moved from `bin/corpus-structure.php`)

- [ ] **Step 1: Move the three classes** with the generalisation rules. `PopplerRecorder`: `$number` → `$id`, the program check keeps its list (`pdfinfo`, `pdftohtml`, `pdfimages`, `pdftocairo`), the messages stay. `SourceTree`: `DIRECTORY_PREFIX` becomes `pdfreader-corpus-`; it still archives only `src` of a git state. `CorpusRun`: `recordedNumbers()` → `recordedIds()`; the worker script is a constructor argument as today.
- [ ] **Step 2: Move the tests.** `SourceTreeTest` builds a throwaway git repository in a temp directory (as in bs-docs; it needs the `git` program: put it in the integration suite when it runs git, keep pure parts in unit). `PopplerRecorderTest` and `CorpusRunTest`: the parts that run poppler or git go to `tests/Integration/Corpus/`, the parts that use fakes stay in `tests/Unit/Corpus/`. Use a PDF of `tests/fixtures/` for the recording.
- [ ] **Step 3: The worker `bin/corpus-structure`** (no `.php` extension, `#!/usr/bin/env php`, executable): the same protocol as today (`<source root> <store root> <output directory>`), the same output (one text file per recorded id, `FAILED: ...` line for a document that throws). It registers an autoloader for `PdfReader\` that reads `<source root>/src/`, requires `CorpusStore` and `BlockLineFormatter` from its own checkout (`__DIR__ . '/../src/Corpus/…'`, they do not depend on the state that is structured), and structures with `PdfReader\Layout\PopplerXmlLayoutReader`, `PdfImageListReader`, `SvgDrawingReader` and `PdfReader\Structure\DocumentStructurer::forProfile(PdfReader\Profile\Profile::standard())`, exactly like `/Users/Moritz/Sites/bs-docs/bin/corpus-structure.php` does with its classes. Check the method names against the library (`DocumentStructurer::forProfile`, `structure`) and the layout readers' namespaces. An integration test runs the worker on a recorded fixture document and compares the text file with the expected lines (record the expected file with the worker once, check it by reading it, and commit it with its source noted in `tests/fixtures/SOURCES.md`).
- [ ] **Step 4:** `composer check` and `composer test:integration` green. Commits: `Feat: move the poppler recorder, source tree and run of the corpus tool`, `Feat: add the corpus worker that structures with the classes of one git state`.

---

### Task 4: The command `bin/corpus`

**Files:**
- Create: `bin/corpus` (executable), `src/Corpus/CorpusCommand.php` (the command logic, so that it is testable), `tests/Unit/Corpus/CorpusCommandTest.php`
- Modify: `composer.json` (`"bin": ["bin/corpus"]`, script `"corpus": "@php bin/corpus"`, `suggest` text for `ext-curl` stays), `README.md`

The functions of `/Users/Moritz/Sites/bs-docs/bin/corpus.php` (`fetchCommand`, `addCommand`, `runCommand`, `diffCommand`, `showCommand`, `snapshotDirectory`, `compareAndPrint`, `usage`) become methods of `CorpusCommand` (same behaviour and output, English texts), which writes to a given output stream and returns the exit code; `bin/corpus` only builds it from the command line and exits with its code.

- [ ] **Step 1: Test first for `CorpusCommand`** with fakes (`FakePdfSource`, a store in a temp directory, a stub recorder where recording would call poppler): `fetch` with a source loads missing PDFs, writes the SHA-256 into the manifest, reports `downloaded`/`present`, exit code 1 when a document failed; `add ID LOCATION` writes a manifest line and fetches that document; `add` with an invalid id or a missing location exits 2; `diff A B` on two snapshot directories prints the report and exits 1 on a violation and 0 when clean; `--accept tables:ID` accepts one; `show ID A B` prints the changed lines; an unknown command prints the usage and exits 2.
- [ ] **Step 2: Options.** Global options (all optional): `--manifest FILE` (default `tests/Corpus/manifest.tsv`), `--store DIR` (default `var/corpus`), `--sources FILE` (a PHP file that returns `list<PdfSource>`; default: a `FilePdfSource` with the manifest's directory as base, then a `UrlPdfSource`; the URL source is only built when a location needs it, so a corpus of files works without ext-curl, and the tool stops with the message of the constructor otherwise), `--worker FILE` (default: the worker of the library; a project with its own profile or classes passes its own, same protocol), `--project DIR` (the git repository whose states `run` compares; default the current directory). `fetch` also takes `[ID...]`, `--limit N`, `--max-pages N` (default 60, at most 100). All paths are checked: the sources file must exist and return only `PdfSource` objects.
- [ ] **Step 3:** `run [BASE [HEAD]]` works like today (default base: latest tag; HEAD default `HEAD`); it needs `--worker` or the library worker. `README.md` gets the section "Corpus tool": commands, options, the manifest format (id, location, SHA-256), the store layout, the guardrails and `--accept`, how to write a `PdfSource`, the limit (comparing states runs the worker of the library on the repository's `src/`; a project with its own classes passes its own worker). Remove the line "the exact requirement is fixed in the design".
- [ ] **Step 4:** `bin/corpus` finds the autoloader (`__DIR__ . '/../vendor/autoload.php'`, then `__DIR__ . '/../../../autoload.php'` for an installed package), builds the command, exits with its code. Check by hand: `php bin/corpus` prints the usage and exits 2; `php bin/corpus diff` with a missing argument exits 2.
- [ ] **Step 5:** `composer check` green. Commits: `Feat: add the corpus command with its options`, `Docs: describe the corpus tool in the README`.

---

### Task 5: Review (controller dispatches an Opus subagent)

- [ ] **Step 1:** Opus review of the diff `develop..HEAD`: (1) is moved code unchanged except for the named edits (compare against the bs-docs originals with `diff`, report every other difference); (2) path safety: can an id, a snapshot name or a location write or read outside the store; the manifest/TSV injection; the temp directory removal rule of `SourceTree`; (3) the URL source: size limit, protocols, redirects, timeouts, error messages without secrets; (4) the CLI: exit codes, option parsing, messages; (5) tests that would not fail under a wrong implementation (three hand mutations); (6) guideline violations in new code, dead code, stale docblocks, bs-docs leftovers (grep for `BsDocs`, `grosserrat`, `Geschäft`, `web view`, `number`).
- [ ] **Step 2:** Fix every finding as a `Fix:` commit with a test; second review of the fixes when they change behaviour.

---

### Task 6: Proof on the real corpus, docs, finish (controller)

The proof shows that the library tool reads the store and the snapshots of bs-docs and that the library parser gives the same result as the parser of bs-docs on the 166 recorded documents.

- [ ] **Step 1: A store of its own.** `STORE=<scratchpad>/corpus-store`: `mkdir -p $STORE/snapshots`, symlinks `$STORE/pdf` and `$STORE/poppler` to `/Users/Moritz/Sites/bs-docs/var/corpus/pdf` and `.../poppler` (bs-docs is not changed).
- [ ] **Step 2: `fetch` finds everything present.** `php bin/corpus --manifest /Users/Moritz/Sites/bs-docs/tests/Corpus/manifest.tsv --store $STORE fetch`: no download, no problem (the URL source must not even be needed: if a document were missing the tool would say so).
- [ ] **Step 3: The old side.** In bs-docs, `git stash`-free: `composer corpus -- run 2.8.1 2.8.1` writes the snapshot `2.8.1-<commit>` of the old parser into `bs-docs/var/corpus/snapshots/`; copy that snapshot directory to `$STORE/snapshots/`.
- [ ] **Step 4: The new side.** `php bin/corpus --manifest ... --store $STORE run develop develop` (the library's `develop`, merged and committed), snapshot `develop-<commit>`.
- [ ] **Step 5: Compare.** `php bin/corpus --store $STORE diff <old> <new>`: expected the 166 documents unchanged and exit code 0. Differences are read one by one: a difference is a bug in the moved parser (fix it in a separate branch, or report it) or a deliberate difference (the cache key or fallback) that goes into the spec.
- [ ] **Step 6: Docs.** Spec "Corpus tool" section "As built (plan 7)", `CLAUDE.md` status and planned developments (new: 11 "the corpus tool for projects: compare two states of a project profile or of a project's own classes without writing a worker"), memory file; `Docs:` commit on `develop` after `git flow feature finish corpus-tool`; `git push` of `develop` as its own command.
