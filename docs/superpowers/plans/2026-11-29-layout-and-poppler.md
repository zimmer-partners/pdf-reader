# Layout and Poppler Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the layout reading and the poppler calls of bs-docs into the library: the layout model and readers (`PdfReader\Layout`), the poppler extractor with its process runner and time budget (`PdfReader\Poppler`), the exception, the matching tests, the fixtures with their sources, and the poppler check command.

**Architecture:** Code is copied from `/Users/Moritz/Sites/bs-docs/src/TextView/` with a mechanical namespace rewrite (nothing else changes, decision of 2026-11-29). Tests that need no poppler go to the `unit` suite, the one that runs the real poppler programs goes to a new `integration` suite. Formatting and static-analysis findings of moved code go into their own commits (formatter) and into the baseline (PHPStan).

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer (`@PER-CS`), PHPStan level 8 with baseline, poppler (`pdftotext`, `pdfinfo`, `pdftohtml`, `pdfimages`, `pdftocairo`) on the developer machine.

**Scope:** Plan 2 of the work in `docs/superpowers/specs/2026-11-29-pdf-reader-design.md`. Not in this plan: `TextReflower` (the pdftotext fallback needs `Structure\LineJoiner`, it moves with the structure plan), the stages, the profile, the cache, the renderers.

**Conventions for every task:**
- Repository: `/Users/Moritz/Sites/pdf-reader`, all commands run in it. Source to copy from: `/Users/Moritz/Sites/bs-docs` (read only, never changed). The shell keeps no variables between commands: set `SOURCE=/Users/Moritz/Sites/bs-docs` again in every command block that uses it.
- Branch with `git flow` (`git flow feature start layout-and-poppler`, finish with `GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish layout-and-poppler`).
- Commit messages: `Prefix: imperative`, English, with the attribution lines the session requires at the end.
- Moved code is **not** tidied. `composer check` must pass at the end of every task.
- The namespace rewrite uses `sed` on macOS (BSD sed): use `-E` for alternations, as written below.

---

## File structure

| Path | Responsibility |
| --- | --- |
| `src/Exception/TextExtractionFailedException.php` | the one error of the poppler step (moved) |
| `src/Layout/*` (15 files) | layout model (`PdfLayout`, `LayoutPage`, `LayoutLine`, `LayoutRun`, `TextFragment`, `PageSize`, `OutlineEntry`, `PdfImage`, `DrawingBox`, `VectorRegion`, `VectorRegionScan`) and readers (`PopplerXmlLayoutReader`, `ColumnBandSplitter`, `PdfImageListReader`, `SvgDrawingReader`) |
| `src/Poppler/*` (4 files) | `PdfTextExtractor` (interface), `PopplerPdfTextExtractor`, `ProcessRunner`, `TimeBudget` |
| `bin/check-poppler.php` | checks that the poppler programs are installed (`composer check:poppler`) |
| `tests/Unit/Layout/*`, `tests/Unit/Poppler/*` | tests that need no poppler |
| `tests/Integration/Poppler/PopplerPdfTextExtractorTest.php` | runs the real poppler programs; skipped where they are missing |
| `tests/fixtures/{layout,svg,images,pdf}/*`, `tests/fixtures/SOURCES.md` | recorded real fixtures and where each one comes from |

Namespace mapping: `BsDocs\TextView\Layout` → `PdfReader\Layout`; `BsDocs\TextView\{PdfTextExtractor,PopplerPdfTextExtractor,ProcessRunner,TimeBudget}` → `PdfReader\Poppler`; `BsDocs\TextView\FootnoteMarker` → `PdfReader\Document\FootnoteMarker` (already moved); `BsDocs\Exception\TextExtractionFailedException` → `PdfReader\Exception\TextExtractionFailedException`.

---

Run first: `git checkout develop && git pull --ff-only && git flow feature start layout-and-poppler`

### Task 1: Exception, layout model and readers

**Files:**
- Create: `src/Exception/TextExtractionFailedException.php`, `src/Layout/*.php` (15), `tests/Unit/Layout/*Test.php` (7), fixtures (below), `tests/fixtures/SOURCES.md`

The 15 layout classes: `ColumnBandSplitter`, `DrawingBox`, `LayoutLine`, `LayoutPage`, `LayoutRun`, `OutlineEntry`, `PageSize`, `PdfImage`, `PdfImageListReader`, `PdfLayout`, `PopplerXmlLayoutReader`, `SvgDrawingReader`, `TextFragment`, `VectorRegion`, `VectorRegionScan`. The 7 tests: `PdfImageListReaderTest`, `PdfImageTest`, `PdfLayoutTest`, `PopplerXmlLayoutReaderTest`, `SvgDrawingReaderTest`, `VectorRegionScanTest`, `VectorRegionTest`.

- [ ] **Step 1: Copy the fixtures the moved tests read**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs/tests/fixtures
mkdir -p tests/fixtures/layout tests/fixtures/svg tests/fixtures/images
cp "$SOURCE/layout/motion-23.5123.01.xml" "$SOURCE/layout/ratschlag-25.0711.01-pages-1-6.xml" tests/fixtures/layout/
cp "$SOURCE/svg/anfrage-24.5111.02-page-2.svg" "$SOURCE/svg/planning-report-page-52-column-rule.svg" \
   "$SOURCE/svg/ratschlag-25.0711.01-page-11.svg" "$SOURCE/svg/ratschlag-25.0711.01-page-12.svg" tests/fixtures/svg/
cp "$SOURCE/images/anfrage-24.5111.02-list.txt" "$SOURCE/images/ratschlag-25.0711.01-list.txt" tests/fixtures/images/
ls tests/fixtures/*
```

Expected: 2 files in `layout`, 4 in `svg`, 2 in `images`. The other layout fixtures of bs-docs belong to the structure tests and move with the structure plan.

- [ ] **Step 2: Write `tests/fixtures/SOURCES.md`**

```markdown
# Sources of the fixtures

All real fixtures are recorded from public documents of the Grosser Rat Basel-Stadt (https://grosserrat.bs.ch); the document number is in the file name. They were recorded for the web view of bs-docs and moved here with the code. Layout files are the output of `pdftohtml -xml -i -stdout`, drawings of `pdftocairo -svg` (glyphs removed with the recorder of bs-docs), image lists of `pdfimages -list`.

| File | What it is |
| --- | --- |
| `layout/motion-23.5123.01.xml` | layout of the motion 23.5123.01 (2 pages) |
| `layout/ratschlag-25.0711.01-pages-1-6.xml` | layout of pages 1 to 6 of the Ratschlag 25.0711.01 |
| `svg/anfrage-24.5111.02-page-2.svg` | drawing of page 2 of the Anfrage 24.5111.02 |
| `svg/ratschlag-25.0711.01-page-11.svg`, `svg/ratschlag-25.0711.01-page-12.svg` | drawings of pages 11 and 12 of the Ratschlag 25.0711.01 |
| `svg/planning-report-page-52-column-rule.svg` | drawing of page 52 of a planning report; its document number was not recorded when the fixture was made (bs-docs commit 6435e7b) |
| `images/anfrage-24.5111.02-list.txt`, `images/ratschlag-25.0711.01-list.txt` | image lists of those two documents |
| `pdf/motion-23.5123.01.pdf` | the motion 23.5123.01 itself (2 pages) |
| `pdf/vector-boxes.pdf` | **artificial**: a hand-written minimal PDF with two pages of drawn boxes, made for the vector graphics tests (bs-docs commit 882ec00); not a real document |
```

(The `pdf/` rows describe files that Task 2 adds.)

- [ ] **Step 3: Copy the tests with the new namespaces and paths (tests first)**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
mkdir -p src/Layout src/Exception tests/Unit/Layout
for test in PdfImageListReaderTest PdfImageTest PdfLayoutTest PopplerXmlLayoutReaderTest SvgDrawingReaderTest VectorRegionScanTest VectorRegionTest; do
  sed -e 's/^namespace BsDocs\\Tests\\Unit\\TextView\\Layout;/namespace PdfReader\\Tests\\Unit\\Layout;/' \
      -e 's/^use BsDocs\\Exception\\/use PdfReader\\Exception\\/' \
      -e 's/^use BsDocs\\TextView\\FootnoteMarker;/use PdfReader\\Document\\FootnoteMarker;/' \
      -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/' \
      -e 's#/\.\./\.\./\.\./fixtures/#/../../fixtures/#g' \
      "$SOURCE/tests/Unit/TextView/Layout/$test.php" > "tests/Unit/Layout/$test.php"
done
grep -rn 'BsDocs' tests/Unit/Layout
grep -rn "fixtures" tests/Unit/Layout | cut -c1-140
```

Expected: the first `grep` prints nothing; the second shows only paths of the form `__DIR__ . '/../../fixtures/...`.

- [ ] **Step 4: Run the tests to verify they fail**

Run: `vendor/bin/phpunit --testsuite unit`
Expected: the new tests ERROR with `Class "PdfReader\Layout\…" not found` (the earlier 66 tests still pass).

- [ ] **Step 5: Copy the classes with the new namespaces**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
sed -e 's/^namespace BsDocs\\Exception;/namespace PdfReader\\Exception;/' \
    "$SOURCE/src/Exception/TextExtractionFailedException.php" > src/Exception/TextExtractionFailedException.php
for class in ColumnBandSplitter DrawingBox LayoutLine LayoutPage LayoutRun OutlineEntry PageSize PdfImage PdfImageListReader PdfLayout PopplerXmlLayoutReader SvgDrawingReader TextFragment VectorRegion VectorRegionScan; do
  sed -e 's/^namespace BsDocs\\TextView\\Layout;/namespace PdfReader\\Layout;/' \
      -e 's/^use BsDocs\\Exception\\/use PdfReader\\Exception\\/' \
      -e 's/^use BsDocs\\TextView\\FootnoteMarker;/use PdfReader\\Document\\FootnoteMarker;/' \
      "$SOURCE/src/TextView/Layout/$class.php" > "src/Layout/$class.php"
done
grep -rn 'BsDocs' src
```

Expected: the `grep` prints nothing. If it prints a line (a reference that this plan did not foresee), STOP and report it; do not guess a fix.

- [ ] **Step 6: Run the tests to verify they pass**

Run: `vendor/bin/phpunit --testsuite unit`
Expected: `OK` (66 earlier tests plus all layout tests; about 130 in total).

Check that only the namespace lines differ from the originals:

```bash
for class in ColumnBandSplitter DrawingBox LayoutLine LayoutPage LayoutRun OutlineEntry PageSize PdfImage PdfImageListReader PdfLayout PopplerXmlLayoutReader SvgDrawingReader TextFragment VectorRegion VectorRegionScan; do
  diff "$SOURCE/src/TextView/Layout/$class.php" "src/Layout/$class.php" | grep -E '^[<>]' | grep -vE '^[<>] (namespace|use) ' ; done
```

Expected: prints nothing.

- [ ] **Step 7: Commit the move**

```bash
git add src tests/Unit/Layout tests/fixtures
git commit -m "Feat: move the layout model and readers from bs-docs"
```

- [ ] **Step 8: Formatting and analysis in their own commits**

Run `composer check:style`. If it lists files: `composer fix:style`, `composer test`, then
`git commit -am "Chore: format the moved layout classes"`. Read the diff: style only.

Run `composer check:analyse`. If PHPStan reports findings in the moved code, do NOT change that code:

```bash
vendor/bin/phpstan analyse --generate-baseline phpstan-baseline.neon --allow-empty-baseline --memory-limit=512M
composer check:analyse
```

Expected: `[OK] No errors`. Commit: `git commit -am "Chore: record the PHPStan findings of the moved layout classes in the baseline"`. Report the number and kinds of baseline entries.

- [ ] **Step 9: Run the whole check**

Run: `composer check`
Expected: style, analysis, tests and file sizes pass; `git status` clean.

### Task 2: Poppler extractor, process runner, time budget

**Files:**
- Create: `src/Poppler/{PdfTextExtractor,PopplerPdfTextExtractor,ProcessRunner,TimeBudget}.php`
- Create: `tests/Unit/Poppler/{ProcessRunnerTest,TimeBudgetTest}.php`, `tests/Integration/Poppler/PopplerPdfTextExtractorTest.php`, `tests/fixtures/pdf/{motion-23.5123.01.pdf,vector-boxes.pdf}`
- Modify: `phpunit.xml.dist`, `composer.json`

- [ ] **Step 1: Add the integration suite and its script**

In `phpunit.xml.dist` replace the line
`<testsuite name="unit"><directory>tests/Unit</directory></testsuite>` with these two lines (inside `<testsuites>`):

```xml
        <testsuite name="unit"><directory>tests/Unit</directory></testsuite>
        <testsuite name="integration"><directory>tests/Integration</directory></testsuite>
```

In `composer.json` add to `scripts`, after the `"test"` line:

```json
        "test:integration": "phpunit --testsuite integration",
```

- [ ] **Step 2: Copy the PDF fixtures and the tests (tests first)**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
mkdir -p src/Poppler tests/Unit/Poppler tests/Integration/Poppler tests/fixtures/pdf
cp "$SOURCE/tests/fixtures/pdf/motion-23.5123.01.pdf" "$SOURCE/tests/fixtures/pdf/vector-boxes.pdf" tests/fixtures/pdf/
for test in ProcessRunnerTest TimeBudgetTest; do
  sed -E -e 's/^namespace BsDocs\\Tests\\Unit\\TextView;/namespace PdfReader\\Tests\\Unit\\Poppler;/' \
      -e 's/^use BsDocs\\Exception\\/use PdfReader\\Exception\\/' \
      -e 's/^use BsDocs\\TextView\\(PdfTextExtractor|PopplerPdfTextExtractor|ProcessRunner|TimeBudget);/use PdfReader\\Poppler\\\1;/' \
      "$SOURCE/tests/Unit/TextView/$test.php" > "tests/Unit/Poppler/$test.php"
done
sed -E -e 's/^namespace BsDocs\\Tests\\Unit\\TextView;/namespace PdfReader\\Tests\\Integration\\Poppler;/' \
    -e 's/^use BsDocs\\Exception\\/use PdfReader\\Exception\\/' \
    -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/' \
    -e 's/^use BsDocs\\TextView\\(PdfTextExtractor|PopplerPdfTextExtractor|ProcessRunner|TimeBudget);/use PdfReader\\Poppler\\\1;/' \
    "$SOURCE/tests/Unit/TextView/PopplerPdfTextExtractorTest.php" > tests/Integration/Poppler/PopplerPdfTextExtractorTest.php
grep -rn 'BsDocs' tests/Unit/Poppler tests/Integration
grep -n "fixtures" tests/Integration/Poppler/PopplerPdfTextExtractorTest.php | cut -c1-140
```

Expected: the first `grep` prints nothing; the second shows `__DIR__ . '/../../fixtures/pdf/…'` (the depth is the same as in bs-docs, so no path rewrite).

- [ ] **Step 3: Run the tests to verify they fail**

Run: `composer test && composer test:integration`
Expected: both ERROR with classes not found (`PdfReader\Poppler\…`).

- [ ] **Step 4: Copy the classes with the new namespace**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
for class in PdfTextExtractor PopplerPdfTextExtractor ProcessRunner TimeBudget; do
  sed -E -e 's/^namespace BsDocs\\TextView;/namespace PdfReader\\Poppler;/' \
      -e 's/^use BsDocs\\Exception\\/use PdfReader\\Exception\\/' \
      -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/' \
      "$SOURCE/src/TextView/$class.php" > "src/Poppler/$class.php"
done
grep -rn 'BsDocs' src
```

Expected: the `grep` prints nothing. If PHPStan or the tests later report an unknown class that lived in the root of `BsDocs\TextView` (same namespace, so no `use` line), STOP and report it.

- [ ] **Step 5: Run the tests to verify they pass**

Run: `composer test`
Expected: `OK`.

Run: `composer test:integration`
Expected: `OK` when poppler is installed (the developer machine has it; `composer check:poppler` comes in Task 3). If poppler is missing the tests are skipped, which counts as a problem for this task: report it.

Check that only the namespace lines differ from the originals:

```bash
for class in PdfTextExtractor PopplerPdfTextExtractor ProcessRunner TimeBudget; do
  diff "$SOURCE/src/TextView/$class.php" "src/Poppler/$class.php" | grep -E '^[<>]' | grep -vE '^[<>] (namespace|use) ' ; done
```

Expected: prints nothing.

- [ ] **Step 6: Commit the move**

```bash
git add phpunit.xml.dist composer.json src/Poppler tests/Unit/Poppler tests/Integration tests/fixtures/pdf
git commit -m "Feat: move the poppler extractor, process runner and time budget from bs-docs"
```

- [ ] **Step 7: Formatting and analysis in their own commits**

As in Task 1 step 8: `composer check:style` → `composer fix:style`, then `composer test` and `composer test:integration` (both must still pass) → commit `Chore: format the moved poppler classes`. Then `composer check:analyse` → baseline only if needed → commit `Chore: record the PHPStan findings of the moved poppler classes in the baseline`.

- [ ] **Step 8: Run the whole check**

Run: `composer check && composer test:integration`
Expected: all pass; `git status` clean.

### Task 3: Poppler check command

**Files:**
- Create: `bin/check-poppler.php`
- Modify: `composer.json`

- [ ] **Step 1: Copy the script and add the Composer script**

```bash
cd /Users/Moritz/Sites/pdf-reader
mkdir -p bin
cp /Users/Moritz/Sites/bs-docs/bin/check-poppler.php bin/check-poppler.php
```

In `composer.json` add to `scripts`, after the `"test:integration"` line:

```json
        "check:poppler": "@php bin/check-poppler.php",
```

The script has no namespace and no `BsDocs` reference; it is copied unchanged.

- [ ] **Step 2: Run it**

Run: `composer check:poppler`
Expected: five lines such as `pdftotext  /opt/homebrew/bin/pdftotext (pdftotext version 26.…)` and `poppler is installed.`; exit code 0. (If a program is missing the script says so and exits with 1; report it.)

- [ ] **Step 3: Commit**

```bash
git add bin/check-poppler.php composer.json
git commit -m "Feat: add the command that checks the poppler programs"
```

### Task 4: Documentation and handover

**Files:**
- Modify: `README.md`, `CLAUDE.md`

- [ ] **Step 1: README**

In the command table of `README.md` (section `### Development`) add these rows below the `composer test` row:

```markdown
| `composer test:integration` | the tests that run the real poppler programs (skipped where poppler is missing) |
| `composer check:poppler` | checks that the five poppler programs are installed and prints their versions |
```

In the section `### Development`, below the line `- phpunit/phpunit, see composer.json`, add:

```markdown
- Fixtures are real public documents; where each one comes from is in `tests/fixtures/SOURCES.md`
```

- [ ] **Step 2: Status in `CLAUDE.md`**

Replace the first paragraph of the section `## Status (2026-11-29)` (the one starting with `The package skeleton`) with:

```markdown
Done: the package skeleton, the document model (`PdfReader\Document`), `Document` with a schema versioned raw data format, the `JsonRenderer`, the layout model and readers (`PdfReader\Layout`), the poppler extractor with process runner and time budget (`PdfReader\Poppler`) and the poppler check (plans `docs/superpowers/plans/2026-11-29-skeleton-and-document-model.md` and `2026-11-29-layout-and-poppler.md`). Next plans, one per step of the work in the design: structure and profile (with `TextReflower`), cache, renderers, corpus tool, facade, bs-docs switch. Nothing is released yet.
```

- [ ] **Step 3: Check and commit**

Run: `composer check && composer test:integration`
Expected: all pass.

```bash
git add README.md CLAUDE.md
git commit -m "Docs: describe the integration tests, the poppler check and the fixture sources"
```

- [ ] **Step 4: Finish the branch and tell the user**

```bash
GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish layout-and-poppler
git log --oneline | head -14
```

Then push `develop` (standing permission of the user for this repository: push after every finished section, as its own command: `git push`) and report. The next plan is structure and profile.

---

## Self-review against the spec

- **Spec step 3 (`Layout\` and `Poppler\` with their tests and fixtures):** layout (Task 1), poppler extractor, process runner, time budget (Task 2), fixtures with sources (Tasks 1 and 2), `check:poppler` (Task 3). The `integration` suite exists from Task 2 (spec: tests that need poppler run separately, A11).
- **Not in this plan on purpose:** `TextReflower` and the pdftotext fallback (needs `Structure\LineJoiner`; structure plan), the other layout fixtures (used by the structure tests), `ReflowedText` (replaced by `Document` in plan 1).
- **Consistency:** namespaces in the mapping table match the `sed` commands; `FootnoteMarker` lives in `PdfReader\Document` (plan 1); the integration test keeps its fixture depth (`tests/Integration/Poppler` is two levels below `tests/`, like `tests/Unit/TextView` in bs-docs), the layout tests lose one level (`tests/Unit/Layout` instead of `tests/Unit/TextView/Layout`) and get the path rewrite.
- **Open for the user:** nothing blocks this plan. The licence name for `LICENSE` is still open.
