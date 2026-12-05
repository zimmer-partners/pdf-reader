# Foundations of the table roadmap (part 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Large documents can be read and recorded (the resource limits of poppler become settings), the library has a corpus of public financial reports, and `bin/corpus tables` measures how well tables are read against 20 hand-checked reference tables. What the library reads today does not change. Spec: `docs/superpowers/specs/2026-12-04-foundations-design.md`; context: `docs/superpowers/specs/2026-12-04-table-reading-roadmap-design.md`.

**Architecture:** A readonly value object `PopplerLimits` collects every limit of the poppler programs and of `SvgDrawingReader`; `ReaderSettings` carries it, `PdfReader` builds its extractor from it (`PopplerPdfTextExtractor::forLimits`), and the corpus recorder takes it too (`bin/corpus fetch --limits FILE`). The worker of the corpus writes the tables of each document as JSON next to its text file; a small set of internal classes loads the reference tables (CSV), scores each against the tables of a snapshot and prints the result (`bin/corpus tables`).

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer `@PER-CS`, PHPStan level 8 with the baseline, poppler 26.10 locally (integration tests).

**Process rules (apply to every task):**
- Branch `feature/table-foundations` from `develop` (`git flow feature start table-foundations`); only `git flow` commands for branches.
- Test first: write the test, run it, see it fail for the right reason, then implement.
- New code follows `docs/coding-guidelines.md` (functions about 30 lines, about four parameters, names after A1, no unnamed numbers: constants). New classes in `src/Corpus/` are marked `@internal` in their class docblock (the `PublicApiTest` fails otherwise); `PopplerLimits` is public and enters the list of `tests/Unit/PublicApiTest.php`.
- Small commits `Prefix: imperative`, ending with the two trailer lines
  `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>` and
  `Claude-Session: https://claude.ai/code/session_019wWqDgoNi36bYNB4FvabuQ`.
- `composer check` (style, PHPStan, unit tests, file sizes) and `composer test:integration` green before every commit. The PHPStan baseline gains no entries.
- Never push.

**Decisions taken in the plan (not in the spec):**
- The extractor keeps its constructor (public API); it gets five new parameters at the end, with today's values as defaults, and a named constructor `forLimits(PopplerLimits)` that fills all of them. `new PopplerPdfTextExtractor()` and `PopplerPdfTextExtractor::forLimits(new PopplerLimits())` are equal (a test pins that).
- The recorder records the layout with 60 seconds today, the library reads it with 30. `PopplerRecorder::defaultLimits()` keeps the 60; a `--limits` file changes only the limits it names (`PopplerLimits::withChangedLimits`).
- `--max-pages` of `fetch` is capped at 1,000 instead of 100 (the budget report has 368 pages, Basel-Landschaft 446).
- The library corpus is recorded with `tests/Corpus/limits.json` (raised limits for the image list, the layout XML and the drawing per page) and `--max-pages 500`; both are written in the README.
- `missing numbers` is a coarse check: a number of a reference cell (digits with `’ ' . ,` or a space between groups) counts as missing when the text of the document's snapshot does not contain it as a substring.

---

## File structure

| File | Responsibility |
| --- | --- |
| `src/Poppler/PopplerLimits.php` (new, public) | the resource limits with today's defaults, validation, `toArray`, `withChangedLimits` |
| `src/Layout/SvgDrawingReader.php` | takes the two drawing limits as constructor parameters |
| `src/Poppler/PopplerPdfTextExtractor.php` | five new constructor parameters, `forLimits()`, comment "current process user" |
| `src/ReaderSettings.php`, `src/PdfReader.php` | `popplerLimits` setting; extractor built from it when none is passed |
| `src/Corpus/PopplerRecorder.php` | takes `PopplerLimits`; `defaultLimits()` |
| `src/Corpus/CorpusCommand.php` | `--limits FILE` for `fetch` and `add`, cap of `--max-pages` 1,000, command `tables` delegated |
| `src/Corpus/TableJsonFormatter.php` (new, internal) | the tables of a document as JSON (cell texts, header marks, markers as `{^n}`) |
| `bin/corpus-structure`, `src/Corpus/CorpusRun.php` | the worker writes `<id>.tables.json`; a run removes old ones |
| `src/Corpus/ReferenceTable.php`, `src/Corpus/ReferenceTableSet.php` (new, internal) | one reference table; loading `index.tsv` and the CSV files |
| `src/Corpus/TableScore.php`, `src/Corpus/TableMeasure.php` (new, internal) | found, shape, exact rows, missing numbers of one reference table |
| `src/Corpus/TableMeasureReport.php` (new, internal) | the printed report of one snapshot or of two |
| `src/Corpus/SnapshotTableScorer.php` (new, internal) | `bin/corpus tables [A [B]] [--tables DIR]`: reads snapshots, runs the measure, prints |
| `tests/Corpus/manifest.tsv`, `tests/Corpus/limits.json` (new) | the eight documents of the library corpus; the raised limits |
| `tests/Corpus/tables/index.tsv`, `tests/Corpus/tables/<table id>.csv` (new) | the 20 reference tables, confirmed by the user |
| `README.md`, `CLAUDE.md` | settings, corpus options, `tables`, status |

---

### Task 1: `PopplerLimits`

**Files:**
- Create: `src/Poppler/PopplerLimits.php`
- Test: `tests/Unit/Poppler/PopplerLimitsTest.php`
- Modify: `tests/Unit/PublicApiTest.php` (add `'PdfReader\Poppler\PopplerLimits'` next to the other poppler types)

- [ ] **Step 1: Write the failing tests**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use InvalidArgumentException;
use PdfReader\Poppler\PopplerLimits;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PopplerLimitsTest extends TestCase
{
    public function testDefaultsAreTheLimitsOfRelease100(): void
    {
        self::assertSame([
            'pdfinfoTimeoutSeconds' => 20,
            'pdfinfoMaxOutputBytes' => 100_000,
            'pdftotextTimeoutSeconds' => 60,
            'pdftotextMaxOutputBytes' => 8_000_000,
            'pdftohtmlTimeoutSeconds' => 30,
            'pdftohtmlMaxOutputBytes' => 10_000_000,
            'pdfimagesTimeoutSeconds' => 10,
            'pdfimagesMaxOutputBytes' => 1_000_000,
            'pdftocairoPageTimeoutSeconds' => 5,
            'pdftocairoPageMaxOutputBytes' => 8_000_000,
            'maxDrawnPathsPerPage' => 5000,
            'maxPathDataBytes' => 1_000_000,
        ], (new PopplerLimits())->toArray());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function provideLimitNames(): array
    {
        return array_combine(
            array_keys((new PopplerLimits())->toArray()),
            array_map(static fn(string $name): array => [$name], array_keys((new PopplerLimits())->toArray())),
        );
    }

    #[DataProvider('provideLimitNames')]
    public function testRefusesALimitThatIsNotPositiveAndNamesIt(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($name);

        new PopplerLimits(...[$name => 0]);
    }

    public function testChangesOnlyTheNamedLimits(): void
    {
        $limits = (new PopplerLimits(pdftohtmlTimeoutSeconds: 60))->withChangedLimits(['pdfimagesMaxOutputBytes' => 4_000_000]);

        self::assertSame(60, $limits->pdftohtmlTimeoutSeconds);
        self::assertSame(4_000_000, $limits->pdfimagesMaxOutputBytes);
        self::assertSame(20, $limits->pdfinfoTimeoutSeconds);
    }

    public function testRefusesAnUnknownLimitByName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pdfimagesMaxBytes');

        (new PopplerLimits())->withChangedLimits(['pdfimagesMaxBytes' => 1]);
    }

    public function testRefusesALimitThatIsNoWholeNumber(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pdfinfoTimeoutSeconds');

        (new PopplerLimits())->withChangedLimits(['pdfinfoTimeoutSeconds' => '20']);
    }
}
```

- [ ] **Step 2: Run them to see them fail**

Run: `vendor/bin/phpunit tests/Unit/Poppler/PopplerLimitsTest.php`
Expected: FAIL, `Class "PdfReader\Poppler\PopplerLimits" not found`.

- [ ] **Step 3: Implement**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use InvalidArgumentException;

/**
 * The resource limits of the poppler programs and of the reading of their drawings: time in seconds and size of the
 * output in bytes per call. The defaults are the limits of release 1.0.0. Every time limit stays bounded by the time
 * budget of a conversion (TimeBudget::limitFor), so a longer limit only helps when the budget allows it.
 *
 * Raise them for large documents (a budget report of 400 pages lists more images than 1 MB holds), lower them on a
 * shared host.
 */
final readonly class PopplerLimits
{
    /**
     * @throws InvalidArgumentException when a limit is not positive
     */
    public function __construct(
        public int $pdfinfoTimeoutSeconds = 20,
        public int $pdfinfoMaxOutputBytes = 100_000,
        public int $pdftotextTimeoutSeconds = 60,
        public int $pdftotextMaxOutputBytes = 8_000_000,
        public int $pdftohtmlTimeoutSeconds = 30,
        public int $pdftohtmlMaxOutputBytes = 10_000_000,
        public int $pdfimagesTimeoutSeconds = 10,
        public int $pdfimagesMaxOutputBytes = 1_000_000,
        public int $pdftocairoPageTimeoutSeconds = 5,
        public int $pdftocairoPageMaxOutputBytes = 8_000_000,
        public int $maxDrawnPathsPerPage = 5000,
        public int $maxPathDataBytes = 1_000_000,
    ) {
        foreach ($this->toArray() as $name => $limit) {
            if ($limit <= 0) {
                throw new InvalidArgumentException(sprintf('The limit %s must be positive.', $name));
            }
        }
    }

    /**
     * @return array<string, int> by the names of the constructor parameters
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param array<array-key, mixed> $changes limits by name, for example read from a JSON file
     *
     * @throws InvalidArgumentException for an unknown name, a value that is no whole number or not positive
     */
    public function withChangedLimits(array $changes): self
    {
        $limits = $this->toArray();

        foreach ($changes as $name => $value) {
            if (!array_key_exists($name, $limits)) {
                throw new InvalidArgumentException(sprintf('There is no limit %s; known: %s.', $name, implode(', ', array_keys($limits))));
            }

            if (!is_int($value)) {
                throw new InvalidArgumentException(sprintf('The limit %s must be a whole number.', $name));
            }

            $limits[$name] = $value;
        }

        return new self(...$limits);
    }
}
```

Add `'PdfReader\Poppler\PopplerLimits',` to `PUBLIC_TYPES` in `tests/Unit/PublicApiTest.php`, in the group of the poppler extractor.

- [ ] **Step 4: Run the tests**

Run: `vendor/bin/phpunit tests/Unit/Poppler/PopplerLimitsTest.php tests/Unit/PublicApiTest.php`
Expected: PASS.

- [ ] **Step 5: Commit** `Feat: collect the resource limits of poppler in PopplerLimits` (after `composer check`).

---

### Task 2: the drawing reader takes its limits

**Files:**
- Modify: `src/Layout/SvgDrawingReader.php` (constants at lines 55–56, uses at lines 186–187 and 443–444)
- Test: `tests/Unit/Layout/SvgDrawingReaderTest.php`

- [ ] **Step 1: Write the failing tests** (next to `testRefusesAPageWithMorePathsThanItCanGroupInReasonableTime`, using the helpers `svg()`, `box()` and `fourBoxes()` of the test class):

```php
public function testRefusesAPageWithMorePathsThanItsOwnLimit(): void
{
    $this->expectException(TextExtractionFailedException::class);
    $this->expectExceptionMessage('more than 3 painted paths');

    (new SvgDrawingReader(maxDrawnPathsPerPage: 3))->read($this->svg($this->fourBoxes(100, 100)), 0);
}

public function testRefusesAPathWithMoreDataThanItsOwnLimit(): void
{
    $this->expectException(TextExtractionFailedException::class);
    $this->expectExceptionMessage('more than 10 bytes of data');

    (new SvgDrawingReader(maxPathDataBytes: 10))->read($this->svg($this->fourBoxes(100, 100)), 0);
}
```

- [ ] **Step 2: Run them to see them fail**

Run: `vendor/bin/phpunit tests/Unit/Layout/SvgDrawingReaderTest.php`
Expected: FAIL, `Unknown named parameter $maxDrawnPathsPerPage`.

- [ ] **Step 3: Implement.** Rename the constants to `DEFAULT_MAX_DRAWN_PATHS_PER_PAGE` and `DEFAULT_MAX_PATH_DATA_BYTES`, add

```php
public function __construct(
    private readonly int $maxDrawnPathsPerPage = self::DEFAULT_MAX_DRAWN_PATHS_PER_PAGE,
    private readonly int $maxPathDataBytes = self::DEFAULT_MAX_PATH_DATA_BYTES,
) {}
```

and use `$this->maxDrawnPathsPerPage` and `$this->maxPathDataBytes` in the two checks and their messages. In the class docblock, say "path data over 1 MB (by default)" and "more than 5000 painted paths (by default)".

- [ ] **Step 4: Run the tests** — `vendor/bin/phpunit tests/Unit/Layout/SvgDrawingReaderTest.php`, PASS (the existing tests with 5001 boxes and 400,000 segments still pass with the defaults).

- [ ] **Step 5: Commit** `Feat: let the drawing reader take its limits`.

---

### Task 3: the extractor takes `PopplerLimits`

**Files:**
- Modify: `src/Poppler/PopplerPdfTextExtractor.php`
- Test: `tests/Integration/Poppler/PopplerPdfTextExtractorTest.php`

- [ ] **Step 1: Write the failing tests**

```php
public function testBuiltFromTheDefaultLimitsItEqualsTheDefaultExtractor(): void
{
    self::assertEquals(new PopplerPdfTextExtractor(), PopplerPdfTextExtractor::forLimits(new PopplerLimits()));
}

public function testTakesEveryLimitFromPopplerLimits(): void
{
    $limits = new PopplerLimits(1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12);
    $expected = new PopplerPdfTextExtractor(
        timeoutSeconds: 3,
        maxTextBytes: 4,
        maxLayoutBytes: 6,
        layoutTimeoutSeconds: 5,
        maxPageSvgBytes: 10,
        drawingReader: new SvgDrawingReader(11, 12),
        pdfinfoTimeoutSeconds: 1,
        pdfinfoMaxOutputBytes: 2,
        pdfimagesTimeoutSeconds: 7,
        pdfimagesMaxOutputBytes: 8,
        pdftocairoPageTimeoutSeconds: 9,
    );

    self::assertEquals($expected, PopplerPdfTextExtractor::forLimits($limits));
}

public function testRefusesAnImageListLargerThanItsLimit(): void
{
    $this->expectException(TextExtractionFailedException::class);

    (new PopplerPdfTextExtractor(pdfimagesMaxOutputBytes: 10))->extractImages($this->motionPdf());
}

public function testRefusesAPageCountReportLargerThanItsLimit(): void
{
    $this->expectException(TextExtractionFailedException::class);

    (new PopplerPdfTextExtractor(pdfinfoMaxOutputBytes: 10))->pageCount($this->motionPdf());
}
```

(Imports: `PdfReader\Poppler\PopplerLimits`, `PdfReader\Layout\SvgDrawingReader`.)

- [ ] **Step 2: Run them to see them fail**

Run: `vendor/bin/phpunit tests/Integration/Poppler/PopplerPdfTextExtractorTest.php`
Expected: FAIL, `Call to undefined method …::forLimits()` and `Unknown named parameter $pdfimagesMaxOutputBytes`.

- [ ] **Step 3: Implement**
  - Remove the five constants `PDFINFO_TIMEOUT_SECONDS`, `PDFINFO_MAX_OUTPUT_BYTES`, `PDFIMAGES_TIMEOUT_SECONDS`, `PDFIMAGES_MAX_OUTPUT_BYTES`, `PDFTOCAIRO_PAGE_TIMEOUT_SECONDS`. Append five constructor parameters after `$temporaryDirectory`, so that every existing call keeps working: `int $pdfinfoTimeoutSeconds = 20`, `int $pdfinfoMaxOutputBytes = 100_000`, `int $pdfimagesTimeoutSeconds = 10`, `int $pdfimagesMaxOutputBytes = 1_000_000`, `int $pdftocairoPageTimeoutSeconds = 5` (all `private readonly`). Use them where the constants were; `pageCount` keeps `min($this->timeoutSeconds, $this->pdfinfoTimeoutSeconds)`.
  - Add the named constructor:

```php
/**
 * The extractor with the given limits for every poppler program and for the drawings, and the default programs.
 */
public static function forLimits(PopplerLimits $limits): self
{
    return new self(
        timeoutSeconds: $limits->pdftotextTimeoutSeconds,
        maxTextBytes: $limits->pdftotextMaxOutputBytes,
        maxLayoutBytes: $limits->pdftohtmlMaxOutputBytes,
        layoutTimeoutSeconds: $limits->pdftohtmlTimeoutSeconds,
        maxPageSvgBytes: $limits->pdftocairoPageMaxOutputBytes,
        drawingReader: new SvgDrawingReader($limits->maxDrawnPathsPerPage, $limits->maxPathDataBytes),
        pdfinfoTimeoutSeconds: $limits->pdfinfoTimeoutSeconds,
        pdfinfoMaxOutputBytes: $limits->pdfinfoMaxOutputBytes,
        pdfimagesTimeoutSeconds: $limits->pdfimagesTimeoutSeconds,
        pdfimagesMaxOutputBytes: $limits->pdfimagesMaxOutputBytes,
        pdftocairoPageTimeoutSeconds: $limits->pdftocairoPageTimeoutSeconds,
    );
}
```

  - Docblock of the constructor: name the new parameters ("limits of pdfinfo, pdfimages and of pdftocairo per page; `forLimits()` sets all limits at once"). Docblock of `extractVectorRegions`: "each gets at most the page limit (5 seconds and 8 MB by default)". Comment of `runOnTemporaryFile`: "a file that only the current process user can read" instead of "the web server's user" (CLAUDE.md, planned development 1).

- [ ] **Step 4: Run the tests** — `vendor/bin/phpunit tests/Integration/Poppler/PopplerPdfTextExtractorTest.php`, PASS (also `testKeepsTheLayoutWithinThirtySecondsAndTenMegabytesByDefault`).

- [ ] **Step 5: Commit** `Feat: build the poppler extractor from PopplerLimits`.

---

### Task 4: the settings carry the limits

**Files:**
- Modify: `src/ReaderSettings.php`, `src/PdfReader.php`
- Test: `tests/Unit/ReaderSettingsTest.php`, `tests/Unit/PdfReaderTest.php`, `tests/Integration/PdfReaderIntegrationTest.php`

- [ ] **Step 1: Write the failing tests**

In `ReaderSettingsTest::testDefaultsAreTheLimitsOfBsDocs`, add `self::assertEquals(new PopplerLimits(), $settings->popplerLimits);`.

In `PdfReaderIntegrationTest` (it runs the real poppler; use the fixture constant the class already has for a motion PDF):

```php
public function testReadsWithTheLimitsOfItsSettingsWhenNoExtractorIsGiven(): void
{
    $reader = new PdfReader(Profile::standard(), new ReaderSettings(popplerLimits: new PopplerLimits(pdfinfoMaxOutputBytes: 10)));

    $this->expectException(TextExtractionFailedException::class);

    $reader->openPdf((string) file_get_contents(self::MOTION_PDF));
}
```

In `PdfReaderTest`: a reader built with `extractor: null` and default settings can be built (`self::assertInstanceOf(PdfReader::class, new PdfReader(Profile::standard(), extractor: null));`).

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/ReaderSettingsTest.php tests/Unit/PdfReaderTest.php`; `vendor/bin/phpunit tests/Integration/PdfReaderIntegrationTest.php`. Expected: FAIL, unknown property / named parameter `popplerLimits`.

- [ ] **Step 3: Implement**
  - `ReaderSettings`: new last constructor parameter `public PopplerLimits $popplerLimits = new PopplerLimits()`, with a docblock line "the resource limits of the poppler programs; PdfReader builds its extractor from them when it gets none".
  - `PdfReader`: the parameter becomes `?PdfTextExtractor $extractor = null` (not promoted), with a property `private PdfTextExtractor $extractor;` set in the constructor:

```php
$this->extractor = $extractor ?? PopplerPdfTextExtractor::forLimits($settings->popplerLimits);
$this->converter = new PdfConverter($profile, $this->extractor, $settings);
```

  Docblock of the constructor: "Without an extractor, the poppler extractor is built from `$settings->popplerLimits`; a passed extractor keeps its own limits."

- [ ] **Step 4: Run the tests** — PASS for all three test files.

- [ ] **Step 5: Commit** `Feat: read with the poppler limits of the settings`.

---

### Task 5: the recorder and `bin/corpus fetch` take the limits

**Files:**
- Modify: `src/Corpus/PopplerRecorder.php`, `src/Corpus/CorpusCommand.php`
- Test: `tests/Integration/Corpus/PopplerRecorderTest.php`, `tests/Unit/Corpus/CorpusCommandTest.php`

- [ ] **Step 1: Write the failing tests**

`PopplerRecorderTest`:

```php
public function testRecordsWithItsLimits(): void
{
    $store = new CorpusStore($this->root);

    $this->expectException(TextExtractionFailedException::class);

    (new PopplerRecorder(new ProcessRunner(), $store, 60, new PopplerLimits(pdfimagesMaxOutputBytes: 10)))->record('26.5151.02');
}

public function testRecordsTheLayoutWithSixtySecondsByDefault(): void
{
    self::assertSame(60, PopplerRecorder::defaultLimits()->pdftohtmlTimeoutSeconds);
    self::assertSame(1_000_000, PopplerRecorder::defaultLimits()->pdfimagesMaxOutputBytes);
}
```

`CorpusCommandTest`: the factory in `runCommand()` becomes `function (int $maxPages, CorpusStore $store, PopplerLimits $limits): PdfRecorder` and also records `$this->limitsAsked[] = $limits;` (new property `/** @var list<PopplerLimits> */ private array $limitsAsked = [];`, reset in `setUp`). Change the existing test at line 113–116: `--max-pages 500` now gives 500, and add `--max-pages 5000` giving 1000:

```php
$this->runCommand(['fetch', '--max-pages', '500']);
$this->runCommand(['fetch', '--max-pages', '5000']);
$this->runCommand(['fetch', '--max-pages', '30']);

self::assertSame([60, 500, 1000, 30], $this->maxPagesAsked);
```

(the first value comes from the call before these three in the same test; keep it as it is). New tests:

```php
public function testFetchRecordsWithTheLimitsOfAFile(): void
{
    $this->writeManifest("one\tloc-a\n");
    file_put_contents($this->directory . '/limits.json', '{"pdfimagesMaxOutputBytes": 4000000}');

    [$status] = $this->runCommand(['fetch', '--limits', $this->directory . '/limits.json']);

    self::assertSame(0, $status);
    self::assertSame(4_000_000, $this->limitsAsked[0]->pdfimagesMaxOutputBytes);
    self::assertSame(60, $this->limitsAsked[0]->pdftohtmlTimeoutSeconds, 'the other limits stay those of the recorder');
}

public function testFetchRecordsWithTheDefaultLimitsOfTheRecorderWithoutAFile(): void
{
    $this->writeManifest("one\tloc-a\n");

    $this->runCommand(['fetch']);

    self::assertEquals(PopplerRecorder::defaultLimits(), $this->limitsAsked[0]);
}

/**
 * @return array<string, array{string, string}>
 */
public static function provideBadLimitFiles(): array
{
    return [
        'no JSON' => ['{', 'is no JSON object'],
        'a list' => ['[1, 2]', 'is no JSON object'],
        'unknown limit' => ['{"imagesBytes": 5}', 'There is no limit imagesBytes'],
        'text value' => ['{"pdfinfoTimeoutSeconds": "5"}', 'pdfinfoTimeoutSeconds must be a whole number'],
        'zero' => ['{"pdfinfoTimeoutSeconds": 0}', 'pdfinfoTimeoutSeconds must be positive'],
    ];
}

#[DataProvider('provideBadLimitFiles')]
public function testABadLimitFileIsABadCall(string $content, string $message): void
{
    $this->writeManifest("one\tloc-a\n");
    file_put_contents($this->directory . '/limits.json', $content);

    [$status, , $errors] = $this->runCommand(['fetch', '--limits', $this->directory . '/limits.json']);

    self::assertSame(2, $status);
    self::assertStringContainsString($message, $errors);
}

public function testAMissingLimitFileIsABadCall(): void
{
    [$status, , $errors] = $this->runCommand(['fetch', '--limits', $this->directory . '/missing.json']);

    self::assertSame(2, $status);
    self::assertStringContainsString('cannot be read', $errors);
}
```

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/Corpus/CorpusCommandTest.php` and `vendor/bin/phpunit tests/Integration/Corpus/PopplerRecorderTest.php`. Expected: FAIL (unknown option `--limits`, the cap of 100, no `defaultLimits()`).

- [ ] **Step 3: Implement**

`PopplerRecorder`:
  - Remove the seven limit constants. Constructor: `(ProcessRunner $runner, CorpusStore $store, int $maxPages = 60, ?PopplerLimits $limits = null)`, stored as `$this->limits = $limits ?? self::defaultLimits();` (a property, not promoted).
  - `public static function defaultLimits(): PopplerLimits { return new PopplerLimits(pdftohtmlTimeoutSeconds: self::LAYOUT_TIMEOUT_SECONDS); }` with `private const LAYOUT_TIMEOUT_SECONDS = 60;` and the docblock "the limits of the library, but 60 seconds for the layout: recording runs once per document and has no visitor waiting".
  - `pdfinfo`: `pdfinfoTimeoutSeconds`, `pdfinfoMaxOutputBytes`; `pdftohtml`: `pdftohtmlTimeoutSeconds`, `pdftohtmlMaxOutputBytes`; `pdfimages`: `pdfimagesTimeoutSeconds`, `pdfimagesMaxOutputBytes`; `pdftocairo`: `pdftocairoPageTimeoutSeconds`, `pdftocairoPageMaxOutputBytes`.
  - `writeMeta` of a recorded document adds `'limits' => $this->limits->toArray()`, so that a recording says what it was made with.

`CorpusCommand`:
  - `LIMIT_OF_MAX_PAGES = 1000`; `OWN_OPTIONS`: `'fetch' => ['limit', 'max-pages', 'limits']`, `'add' => ['max-pages', 'limits']`.
  - The factory type becomes `(\Closure(int, CorpusStore, PopplerLimits): PdfRecorder)|null`; the default builds `new PopplerRecorder(new ProcessRunner(), $corpusStore, $pages, $limits)`.
  - In `fetch()`: `$limits = $this->recorderLimits($arguments);` before the recorder is built, and pass it to the factory.

```php
/**
 * The limits of the recorder, changed by the JSON object of --limits (only the limits it names).
 *
 * @throws \InvalidArgumentException when the file cannot be read, is no JSON object or names a bad limit
 */
private function recorderLimits(ArgumentList $arguments): PopplerLimits
{
    $file = $arguments->option('limits');

    if ($file === null) {
        return PopplerRecorder::defaultLimits();
    }

    $content = is_file($file) ? @file_get_contents($file) : false;

    if ($content === false) {
        throw new \InvalidArgumentException(sprintf('--limits "%s" cannot be read', $file));
    }

    $changes = json_decode($content, true);

    if (!is_array($changes) || array_is_list($changes) && $changes !== []) {
        throw new \InvalidArgumentException(sprintf('--limits "%s" is no JSON object', $file));
    }

    return PopplerRecorder::defaultLimits()->withChangedLimits($changes);
}
```

  - Class docblock: `fetch [ID...] [--limit N] [--max-pages N] [--limits FILE]` with "--max-pages is at most 1000; --limits FILE is a JSON object of PopplerLimits values that replace the recorder's defaults". Same in the usage line.

- [ ] **Step 4: Run the tests** — both files PASS; `composer check`.

- [ ] **Step 5: Commit** `Feat: record large documents with limits from a file`.

---

### Task 6: the worker writes the tables of each document

**Files:**
- Create: `src/Corpus/TableJsonFormatter.php`
- Modify: `bin/corpus-structure`, `src/Corpus/CorpusRun.php` (line 43, the files a new snapshot removes)
- Test: `tests/Unit/Corpus/TableJsonFormatterTest.php`, `tests/Integration/Corpus/CorpusWorkerTest.php`

- [ ] **Step 1: Write the failing tests**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\TableJsonFormatter;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

/**
 * Rows from table 2-1 of the report of the Finanzkommission on the budget 2027 (26.5533.01, page 7).
 */
final class TableJsonFormatterTest extends TestCase
{
    public function testWritesTheCellTextsAndHeaderMarksOfEveryTableInOrder(): void
    {
        $blocks = [
            TextBlock::paragraph('Tabelle 2-1: Finanzielle Eckwerte'),
            TextBlock::table([
                new TableRow([new TableCell('In Mio. Franken'), new TableCell('2025 Rechnung'), new TableCell('')], true),
                new TableRow([new TableCell('Abschreibungen' . FootnoteMarker::encode(1)), new TableCell('-251.2'), new TableCell('-238.5')]),
            ]),
            TextBlock::table([new TableRow([new TableCell('Finanzaufwand'), new TableCell('-212.9')])]),
        ];

        self::assertSame(
            [
                ['rows' => [
                    ['header' => true, 'cells' => ['In Mio. Franken', '2025 Rechnung', '']],
                    ['header' => false, 'cells' => ['Abschreibungen{^1}', '-251.2', '-238.5']],
                ]],
                ['rows' => [['header' => false, 'cells' => ['Finanzaufwand', '-212.9']]]],
            ],
            json_decode(TableJsonFormatter::json($blocks), true),
        );
    }

    public function testWritesAnEmptyListForADocumentWithoutTables(): void
    {
        self::assertSame("[]\n", TableJsonFormatter::json([TextBlock::paragraph('Text')]));
    }
}
```

`CorpusWorkerTest`: in `testWritesOneLinePerBlockForARecordedDocument`, add `self::assertJson((string) file_get_contents($this->root . '/out/23.5123.01.tables.json'));` and in `testWritesAFailedLineForADocumentThatCannotBeStructured` add `self::assertFileDoesNotExist($this->root . '/out/broken.tables.json');`.

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/Corpus/TableJsonFormatterTest.php` (class not found) and `vendor/bin/phpunit tests/Integration/Corpus/CorpusWorkerTest.php` (no JSON file).

- [ ] **Step 3: Implement**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Document\TextBlock;

/**
 * The tables of a document as JSON, for the table measure: a list of tables in reading order, each with its rows, each
 * row with its header mark and the texts of its cells. A footnote marker is written as `{^3}`, whitespace is collapsed.
 * Loaded by the worker of the corpus comparison by its path, like BlockLineFormatter: it only relies on what TextBlock,
 * TableRow and TableCell offer since release 1.0.0 and matches the kind by its string value.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TableJsonFormatter
{
    /**
     * @param list<TextBlock> $blocks
     */
    public static function json(array $blocks): string
    {
        $tables = [];

        foreach ($blocks as $block) {
            if ($block->kind->value === 'table') {
                $tables[] = ['rows' => array_map(self::row(...), $block->rows)];
            }
        }

        return json_encode($tables, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    /**
     * @return array{header: bool, cells: list<string>}
     */
    private static function row(\PdfReader\Document\TableRow $row): array
    {
        return ['header' => $row->header, 'cells' => array_map(static fn(\PdfReader\Document\TableCell $cell): string => self::cellText($cell->text), $row->cells)];
    }

    private static function cellText(string $text): string
    {
        $withMarkers = (string) preg_replace('/\x{E000}(\d+)\x{E001}/u', '{^$1}', $text);

        return trim((string) preg_replace('/\s+/u', ' ', $withMarkers));
    }
}
```

(Use `use` imports for `TableRow` and `TableCell` instead of the qualified names.)

`bin/corpus-structure`: `require __DIR__ . '/../src/Corpus/TableJsonFormatter.php';` next to the other two requires. Inside the `try`, after `$lines = …`: `$tables = TableJsonFormatter::json($document->blocks);`; in the `catch`, `$tables = null;`. After writing the text file: `if ($tables !== null) { file_put_contents($outputDirectory . '/' . $id . '.tables.json', $tables); }`. Name the new file in the script's docblock ("and `<id>.tables.json` with its tables").

`CorpusRun` line 43: also remove `glob($directory . '/*.tables.json')` before a snapshot is written, so that a document that fails now leaves no old tables behind.

- [ ] **Step 4: Run the tests** — both PASS; `composer check`.

- [ ] **Step 5: Commit** `Feat: write the tables of each corpus document as JSON`.

---

### Task 7: reference tables

**Files:**
- Create: `src/Corpus/ReferenceTable.php`, `src/Corpus/ReferenceTableSet.php`
- Test: `tests/Unit/Corpus/ReferenceTableSetTest.php`

The format (spec section 3): `index.tsv` has a comment header line starting with `#` and one line per table, tab separated: table id, document id, PDF page, number of header rows, description. Each table is `<table id>.csv` (UTF-8, RFC 4180, comma separated). Table ids follow the document id pattern of `CorpusStore::isDocumentId`.

- [ ] **Step 1: Write the failing tests** (each test writes its files into a temporary directory, removed in `tearDown`; the rows are from table 2-1 of 26.5533.01, page 7):

```php
public function testLoadsTheTablesOfTheIndexInItsOrder(): void
{
    $this->write('index.tsv', "# table\tdocument\tpage\theader rows\tdescription\n"
        . "fkom-eckwerte\tbs-fkom-budget-2027\t7\t1\theader of two lines, percent and >100.0%\n");
    $this->write('fkom-eckwerte.csv', "In Mio. Franken,2025 Rechnung,2026 Budget\n"
        . "Abschreibungen,-251.2,-238.5\n"
        . "\"Nettoschuldenquote (in ‰)\",-0.3%,0.0%\n");

    $tables = ReferenceTableSet::fromDirectory($this->directory);

    self::assertCount(1, $tables);
    self::assertSame('fkom-eckwerte', $tables[0]->id);
    self::assertSame('bs-fkom-budget-2027', $tables[0]->documentId);
    self::assertSame(7, $tables[0]->pdfPage);
    self::assertSame(1, $tables[0]->headerRowCount);
    self::assertSame(['Nettoschuldenquote (in ‰)', '-0.3%', '0.0%'], $tables[0]->rows[2]);
}

public function testCollapsesTheWhitespaceOfACell(): void
{
    $this->write('index.tsv', "t1\tdoc\t1\t0\tx\n");
    $this->write('t1.csv', "\"  Nicht zweckgebundenes\nBetriebsergebnis \",3’386.0\n");

    self::assertSame(['Nicht zweckgebundenes Betriebsergebnis', '3’386.0'], ReferenceTableSet::fromDirectory($this->directory)[0]->rows[0]);
}

/**
 * @return array<string, array{string, string}>
 */
public static function provideBadIndexLines(): array
{
    return [
        'too few columns' => ["t1\tdoc\t1\t0\n", 'index.tsv line 1 needs 5 columns'],
        'page no number' => ["t1\tdoc\tseven\t0\tx\n", 'index.tsv line 1: the page must be a whole number'],
        'bad id' => ["../t1\tdoc\t1\t0\tx\n", 'is no table id'],
        'missing csv' => ["t2\tdoc\t1\t0\tx\n", 't2.csv cannot be read'],
    ];
}

#[DataProvider('provideBadIndexLines')]
public function testRefusesABadIndex(string $index, string $message): void
{
    $this->write('index.tsv', $index);
    $this->write('t1.csv', "a,b\n");

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage($message);

    ReferenceTableSet::fromDirectory($this->directory);
}

public function testADirectoryWithoutAnIndexIsABadCall(): void
{
    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('has no index.tsv');

    ReferenceTableSet::fromDirectory($this->directory . '/missing');
}
```

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/Corpus/ReferenceTableSetTest.php`, class not found.

- [ ] **Step 3: Implement**

`ReferenceTable` (`final readonly`, `@internal`): `string $id`, `string $documentId`, `int $pdfPage`, `int $headerRowCount`, `string $description`, `list<list<string>> $rows`.

`ReferenceTableSet` (`final class`, `@internal`), one public method `fromDirectory(string $directory): list<ReferenceTable>`:
  - no `index.tsv` → `InvalidArgumentException('The reference directory "…" has no index.tsv')`;
  - lines split on `/\r?\n/`, empty lines and lines starting with `#` skipped; five tab separated columns; page and header rows match `/^\d+$/D`; ids checked with `CorpusStore::isDocumentId` (message `"…" is no table id`, and for the document id `"…" is no document id`);
  - the CSV read with `fopen` + `fgetcsv($handle, null, ',', '"', '')` (empty escape: RFC 4180), each cell `trim(preg_replace('/\s+/u', ' ', $cell))`; a missing file → `'… .csv cannot be read'`.

- [ ] **Step 4: Run the tests** — PASS; `composer check`.

- [ ] **Step 5: Commit** `Feat: load the reference tables of the corpus`.

---

### Task 8: the table measure

**Files:**
- Create: `src/Corpus/TableScore.php`, `src/Corpus/TableMeasure.php`
- Test: `tests/Unit/Corpus/TableMeasureTest.php`

Definitions (spec section 3, "Measure"):
- A **grid** is `list<list<string>>`. Before comparing, both grids are **trimmed**: rows are padded with `''` to the widest row, then every row whose cells are all `''` and every column whose cells are all `''` is removed.
- **found:** among the tables of the document, the one that shares the most non-empty cell texts with the reference (multiset intersection over the trimmed grids; on a tie the first). Found when `2 × shared ≥ non-empty cells of the reference` and the reference has at least one non-empty cell.
- **shape:** found, and the trimmed grids have the same number of rows and of columns.
- **exact rows:** the length of the longest common subsequence of the rows of the two trimmed grids, two rows being equal when their lists of cell texts are identical; 0 when not found.
- **missing numbers:** every match of `/\d+(?:[’'.,\x{00A0}\x{202F} ]\d+)*/u` in the cells of the reference, in order, that is not a substring of the document text (the snapshot's `.txt` and every cell text of its `.tables.json`, joined with spaces).

- [ ] **Step 1: Write the failing tests** (the reference rows are from table 2-1 of 26.5533.01, page 7; `self::reference($rows)` builds a `ReferenceTable('fkom-eckwerte', 'bs-fkom-budget-2027', 7, 1, '', $rows)`):

```php
private const HEADER = ['In Mio. Franken', '2025 Rechnung', '2026 Budget'];
private const ABSCHREIBUNGEN = ['Abschreibungen', '-251.2', '-238.5'];
private const FINANZAUFWAND = ['Finanzaufwand', '-212.9', '-130.2'];
private const FINANZERTRAG = ['Finanzertrag', '573.3', '411.3'];

public function testAnIdenticalTableIsFoundWithItsShapeAndAllRowsExact(): void
{
    $rows = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

    $score = (new TableMeasure())->score(self::reference($rows), [$rows], 'text');

    self::assertTrue($score->found);
    self::assertTrue($score->shapeMatches);
    self::assertSame(4, $score->exactRowCount);
    self::assertSame(4, $score->referenceRowCount);
    self::assertSame([], $score->missingNumbers);
}

public function testEmptyRowsAndColumnsDoNotCount(): void
{
    $reference = [self::HEADER, self::ABSCHREIBUNGEN];
    $output = [['', ...self::HEADER, ''], ['', '', '', '', ''], ['', ...self::ABSCHREIBUNGEN, '']];

    $score = (new TableMeasure())->score(self::reference($reference), [$output], '');

    self::assertTrue($score->shapeMatches);
    self::assertSame(2, $score->exactRowCount);
}

public function testTakesTheTableThatSharesTheMostCells(): void
{
    $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];
    $other = [['Personalaufwand', '-1’234.5', '-1’240.0']];
    $split = [self::HEADER, self::ABSCHREIBUNGEN, ['Finanzaufwand', '-212.9 -130.2', '']];

    $score = (new TableMeasure())->score(self::reference($reference), [$other, $split], '');

    self::assertTrue($score->found);
    self::assertTrue($score->shapeMatches);
    self::assertSame(2, $score->exactRowCount, 'the row whose values are glued is not exact');
}

public function testATableSharingLessThanHalfOfTheCellsIsNotFound(): void
{
    $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];

    $score = (new TableMeasure())->score(self::reference($reference), [[self::ABSCHREIBUNGEN]], '');

    self::assertFalse($score->found);
    self::assertFalse($score->shapeMatches);
    self::assertSame(0, $score->exactRowCount);
}

public function testAShiftedRowBreaksTheShapeButNotTheOtherRows(): void
{
    $reference = [self::HEADER, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];
    $output = [self::HEADER, ['', ...self::ABSCHREIBUNGEN], [...self::FINANZAUFWAND, '']];

    $score = (new TableMeasure())->score(self::reference($reference), [$output], '');

    self::assertTrue($score->found);
    self::assertFalse($score->shapeMatches);
    self::assertSame(0, $score->exactRowCount, 'trimming keeps the columns of the shifted row, so no row has the reference width');
}

public function testRowsAreMatchedInOrder(): void
{
    $reference = [self::ABSCHREIBUNGEN, self::FINANZAUFWAND, self::FINANZERTRAG];
    $output = [self::FINANZERTRAG, self::ABSCHREIBUNGEN, self::FINANZAUFWAND];

    self::assertSame(2, (new TableMeasure())->score(self::reference($reference), [$output], '')->exactRowCount);
}

public function testListsTheNumbersThatAreNowhereInTheDocument(): void
{
    $reference = [self::ABSCHREIBUNGEN, ['Wachstum', '–45 587', '3’386.0']];

    $score = (new TableMeasure())->score(self::reference($reference), [], 'Abschreibungen -251.2 im Text, 45 587 auch');

    self::assertSame(['238.5', '3’386.0'], $score->missingNumbers);
}

public function testADocumentWithoutTablesFindsNothing(): void
{
    $score = (new TableMeasure())->score(self::reference([self::ABSCHREIBUNGEN]), [], '');

    self::assertFalse($score->found);
    self::assertSame(1, $score->referenceRowCount);
}
```

Check `testAShiftedRowBreaksTheShapeButNotTheOtherRows` by hand before implementing: the output trims to 4 columns, the reference has 3, so no output row equals a reference row: 0 exact rows. If the implementer finds the expectation wrong, they report it instead of changing it.

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/Corpus/TableMeasureTest.php`, class not found.

- [ ] **Step 3: Implement**

`TableScore` (`final readonly`, `@internal`): `string $tableId`, `bool $found`, `bool $shapeMatches`, `int $exactRowCount`, `int $referenceRowCount` (rows of the trimmed reference), `list<string> $missingNumbers`.

`TableMeasure` (`final class`, `@internal`), public `score(ReferenceTable $reference, list<list<list<string>>> $documentTables, string $documentText): TableScore`, private helpers of at most about 30 lines each: `trimmed(array $grid)`, `sharedCellCount(array $reference, array $candidate)` (counts with `array_count_values` of non-empty cells, sums `min`), `bestCandidate(...)`, `commonRowCount(array $a, array $b)` (dynamic programming over two rows of the table), `missingNumbers(array $grid, string $documentText)`. The number pattern is a named constant.

- [ ] **Step 4: Run the tests** — PASS; `composer check`.

- [ ] **Step 5: Commit** `Feat: score a reference table against the tables of a snapshot`.

---

### Task 9: the report and `bin/corpus tables`

**Files:**
- Create: `src/Corpus/TableMeasureReport.php`, `src/Corpus/SnapshotTableScorer.php`
- Modify: `src/Corpus/CorpusCommand.php` (command `tables`, own option `tables`, usage line, docblock)
- Test: `tests/Unit/Corpus/TableMeasureReportTest.php`, `tests/Unit/Corpus/CorpusCommandTest.php`

Output of one snapshot (columns separated by two spaces, ids padded to the longest id):

```
table          found  shape  exact rows  missing numbers
fkom-eckwerte  yes    yes    20/22       0
zh-uebersicht  no     no     0/31        2
summary: 1/2 found, 1/2 shapes, exact rows 20/53 (37.7 %), 2 missing numbers
```

Output of two snapshots `A B`: one line per table `fkom-eckwerte  exact rows 12/22 -> 20/22  found no -> yes  shape no -> yes` (only the parts that changed, besides exact rows, which is always shown), then `summary A: …` and `summary B: …` as above.

- [ ] **Step 1: Write the failing tests**

`TableMeasureReportTest`: build two `TableScore`s as in the example above and assert the exact four lines of `render()`; build the scores of two runs and assert the lines of `renderComparison('A', 'B', $before, $after)`. The percentage has one decimal, with a dot; with 0 reference rows it prints `exact rows 0/0 (0.0 %)`.

`CorpusCommandTest` (helper `makeSnapshot()` exists; add a helper that writes `<id>.tables.json` into a snapshot, and write a reference directory with `index.tsv` and one CSV into `$this->directory . '/tables'`):

```php
public function testTablesMeasuresANamedSnapshot(): void
{
    $this->makeSnapshot('one', ['doc' => "[TABLE 2x3] x\n"]);
    $this->writeSnapshotTables('one', 'doc', [[['A', '1’000.5', '2'], ['B', '3', '4']]]);
    $this->writeReference('t1', 'doc', "A,1’000.5,2\nB,3,4\n");

    [$status, $output] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

    self::assertSame(0, $status);
    self::assertStringContainsString('summary: 1/1 found, 1/1 shapes, exact rows 2/2 (100.0 %), 0 missing numbers', $output);
}

public function testTablesTakesTheHeadOfTheLastRunWithoutAName(): void
{
    $this->makeSnapshot('base', ['doc' => "x\n"]);
    $this->makeSnapshot('head', ['doc' => "x\n"]);
    $this->writeSnapshotTables('head', 'doc', [[['A', '1']]]);
    file_put_contents($this->directory . '/store/last-run.txt', "base\nhead\n");
    $this->writeReference('t1', 'doc', "A,1\n");

    [, $output] = $this->runCommand(['tables', '--tables', $this->directory . '/tables']);

    self::assertStringContainsString('1/1 found', $output);
}

public function testTablesComparesTwoSnapshots(): void
{
    $this->makeSnapshot('base', ['doc' => "x\n"]);
    $this->makeSnapshot('head', ['doc' => "x\n"]);
    $this->writeSnapshotTables('head', 'doc', [[['A', '1']]]);
    $this->writeReference('t1', 'doc', "A,1\n");

    [$status, $output] = $this->runCommand(['tables', 'base', 'head', '--tables', $this->directory . '/tables']);

    self::assertSame(0, $status);
    self::assertStringContainsString('exact rows 0/1 -> 1/1', $output);
}

public function testTablesCountsADocumentWithoutTableFileAsWithoutTables(): void
{
    $this->makeSnapshot('one', ['doc' => "A 1\n"]);
    $this->writeReference('t1', 'doc', "A,1\n");

    [$status, $output] = $this->runCommand(['tables', 'one', '--tables', $this->directory . '/tables']);

    self::assertSame(0, $status);
    self::assertStringContainsString('0/1 found', $output);
    self::assertStringContainsString('0 missing numbers', $output);
}

public function testTablesWithoutARunIsABadCall(): void
{
    $this->writeReference('t1', 'doc', "A,1\n");

    [$status, , $errors] = $this->runCommand(['tables', '--tables', $this->directory . '/tables']);

    self::assertSame(2, $status);
    self::assertStringContainsString('There is no run yet', $errors);
}
```

Also add `'tables'` to the data provider of the test that checks unknown options per command (line 188 area): `--max-pages` is unknown for `tables`.

- [ ] **Step 2: Run them to see them fail** — `vendor/bin/phpunit tests/Unit/Corpus/TableMeasureReportTest.php tests/Unit/Corpus/CorpusCommandTest.php`.

- [ ] **Step 3: Implement**
  - `TableMeasureReport` (`final class`, `@internal`): `render(list<TableScore> $scores): string` and `renderComparison(string $baseName, string $headName, list<TableScore> $base, list<TableScore> $head): string` (the two lists hold the same tables in the same order: they come from one reference set).
  - Implemented as `SnapshotTableScorer`, a plain class without constructor (renamed from `TableMeasureCommand`; it is no command).
  - `SnapshotTableScorer` (`final readonly class`, `@internal`), constructed with the `CorpusStore`; `scores(string $snapshotDirectory, list<ReferenceTable> $tables): list<TableScore>` reads, per document id, `<id>.tables.json` (missing → no tables; content that is no list → `InvalidArgumentException('… .tables.json is no table list')`) and `<id>.txt` (missing → empty text), builds the document text from both and calls `TableMeasure::score`. A document's files are read once for all its tables.
  - `CorpusCommand`: `'tables' => ['tables']` in `OWN_OPTIONS`; `private const DEFAULT_TABLES = 'tests/Corpus/tables';`; method `measureTables(ArgumentList, CorpusStore)`: names from the words (0 → the second line of `last-run.txt`, with the message of `show` when there is none: `There is no run yet; name a snapshot: "tables A"`; 1 → `render`; 2 → `renderComparison`; more → `InvalidArgumentException('Name at most two snapshots: "tables [A [B]]".')`), snapshot directories through the existing `snapshotDirectory()`. Exit code 0. Add `tables [A [B]]` to the usage line and the class docblock (`tables [A [B]] [--tables DIR]   measure the tables of a snapshot against the reference tables (default: head of the last run; two names compare)`).

- [ ] **Step 4: Run the tests** — PASS; `composer check`; `composer test:integration`.

- [ ] **Step 5: Commit** `Feat: measure the tables of a snapshot with bin/corpus tables`.

---

### Task 10: the corpus of the library

Done by the main session (it downloads and needs the network).

**Files:**
- Create: `tests/Corpus/manifest.tsv`, `tests/Corpus/limits.json`

- [ ] **Step 1:** `tests/Corpus/limits.json`:

```json
{
    "pdftohtmlMaxOutputBytes": 20000000,
    "pdfimagesMaxOutputBytes": 4000000,
    "pdftocairoPageMaxOutputBytes": 16000000
}
```

- [ ] **Step 2:** Add the eight documents of the spec (section 2) with `php bin/corpus add ID URL --limits tests/Corpus/limits.json --max-pages 500`, in this order: `bs-budget-2027`, `bs-fkom-budget-2027`, `efd-oecd-qa-2023-04`, `zh-budgetentwurf-2027`, `bl-afp-2027-2030`, `zp-lebenslauf`, `gr-26.0720.01-bvb-gb`, `gr-23.5237.03-synopse` (addresses in the spec). Each `add` writes the SHA-256 into the manifest and records the document.
  Expected: eight lines `added …`, each followed by `fetch: 1 recorded, 0 skipped (too many pages), 0 problems`. If a document fails (a limit), raise only that limit in `limits.json`, delete `var/corpus/poppler/<id>/` and run `php bin/corpus fetch <id> --limits tests/Corpus/limits.json --max-pages 500` again.
- [ ] **Step 3:** Check `var/corpus/poppler/*/meta.json`: no `failedDrawings` except pages whose drawing is over the raised limit (budget report: pages 1 and 368 were over 8 MB; CV page 1 is 20 MB; note what remains).
- [ ] **Step 4: Commit** (configuration, on the feature branch) `Chore: add the corpus of financial reports`.

---

### Task 11: the 20 reference tables

Done by the main session with the user; a table enters the reference only after the user confirmed it next to the PDF page.

**Files:**
- Create: `tests/Corpus/tables/index.tsv`, `tests/Corpus/tables/<table id>.csv` (20 files)

- [ ] **Step 1: Choose the tables.** About 8 from the budget report, 4 from the Finanzkommission, 4 from Basel-Landschaft, 4 from Zürich, together covering: headers of several rows (budget p. 15), headers over several columns ("Abweichungen", budget p. 103), margin references (budget p. 17), indented sub-rows, empty cells, dashes for missing values, the minus signs `-` and `–`, numbers with `’` and with spaces (Zürich p. 1), percentages and `>100.0%` (Finanzkommission p. 7), a key figure table (budget p. 303), a table taken for two text columns today (Basel-Landschaft p. 97 and p. 154). Candidates found so far: budget p. 15, 17, 103, 120, 303; Finanzkommission p. 7; Zürich p. 1; Basel-Landschaft p. 97, 154. Table ids: `<document short name>-p<page>-<word>`, for example `fkom-p7-eckwerte`.
- [ ] **Step 2: Draft each table** from `pdftotext -layout -f P -l P var/corpus/pdf/<id>.pdf -` and the page image (`pdftoppm -r 80 -png -f P -l P …`): cell text as printed with whitespace collapsed, footnote markers as `{^n}`, a spanning header in its first column with the others empty, margin references left out. Write the CSV and the index line (header rows, one line on what the table tests).
- [ ] **Step 3: Confirm with the user** in groups of four or five: show the page image path and the CSV as a table; correct what the user corrects.
- [ ] **Step 4:** `php -r 'require "vendor/autoload.php"; var_dump(count(PdfReader\Corpus\ReferenceTableSet::fromDirectory("tests/Corpus/tables")));'` prints `int(20)`. `composer check:file-sizes` passes.
- [ ] **Step 5: Commit** `Test: add 20 reference tables of financial reports`.

---

### Task 12: proof and baseline

Done by the main session.

- [ ] **Step 1: bs-docs unchanged.** `php bin/corpus run 1.0.0 HEAD --store ../bs-docs/var/corpus`. Expected: no document changed (the limits keep today's values; the worker only adds the JSON files). Keep the output for the report.
- [ ] **Step 2: Baseline.** `php bin/corpus run 1.0.0 HEAD`, then `php bin/corpus tables`. Expected: both snapshots structure all eight documents; `tables` prints 20 lines and the summary. Save the summary for the plan of part 5 (it goes into that plan when it is written; note it in the session notes now).
- [ ] **Step 3: Review.** Code review of the branch by an Opus subagent (superpowers:requesting-code-review) against the spec and this plan; fix what it finds in separate commits.

---

### Task 13: documentation and release

- [ ] **Step 1: README.** In the settings: `popplerLimits` with the table of `PopplerLimits` and when to raise it. In "Corpus tool": `fetch … [--limits FILE]`, `--max-pages` up to 1000, the command `tables [A [B]] [--tables DIR]` with the four figures, the reference format (`index.tsv`, CSV rules), and that the worker writes `<id>.tables.json` (a project's own worker may omit it; its documents then count as without tables). The library's own corpus: `tests/Corpus/manifest.tsv` with `tests/Corpus/limits.json` and `--max-pages 500`.
- [ ] **Step 2: CLAUDE.md.** Status: part 1 done (what and the baseline figure); next: part 2. Commit `Docs: describe the poppler limits and the table measure`.
- [ ] **Step 3: Finish the feature** with `git flow feature finish table-foundations` after asking the user; release `1.1.0` with `git flow release start 1.1.0` / `finish` after asking the user. Ask before every push.

---

## Self-review against the spec

- Limits become settings (spec 1): Tasks 1–4. The corpus recorder (spec 1): Task 5.
- Corpus (spec 2): Task 10.
- Reference (spec 3): Tasks 7 and 11. Measure: Tasks 6, 8 and 9 (found, shape, exact rows, missing numbers, comparison of two snapshots).
- Tests and proof: Tasks 1–9 (unit and integration), Task 12 (bs-docs unchanged, baseline). `PublicApiTest` lists `PopplerLimits` (Task 1).
- Release 1.1.0: Task 13.
