# Skeleton, Document Model and Raw Data Output: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Set up the `pdf-reader` package (Composer, PHPUnit, formatter, linter, file size check), move the document model of bs-docs into it, add the schema versioned raw data (`Document`) and the first output plugin (`JsonRenderer`).

**Architecture:** Plain PHP library under `src/` (namespace `PdfReader\`). The model classes keep their code and only change their namespace to `PdfReader\Document`. `Document` is the old `ReflowedText` plus the schema version. `Renderer` is the output plugin interface, `JsonRenderer` the first plugin. Tooling that is not part of the package lives in `tools/` (excluded from the package).

**Tech Stack:** PHP ^8.4 (platform pinned to 8.4.27 like bs-docs, the developer machine runs 8.5.12), PHPUnit ^13.4, PHP-CS-Fixer ^3.95 (`@PER-CS`), PHPStan ^2.3 (level 8 with a baseline), Composer 2.

**Scope:** This is plan 1 of the work in `docs/superpowers/specs/2026-11-29-pdf-reader-design.md` (spec steps 1 and 2). Each later step gets its own plan after this one is done: layout and poppler, structure and profile, cache, renderers, corpus tool, facade, bs-docs switch.

**Conventions for every task:**
- Repository: `/Users/Moritz/Sites/pdf-reader`, all commands run in it. Source to copy from: `/Users/Moritz/Sites/bs-docs` (read only, never change it in this plan).
- Branches with `git flow` (`git flow feature start NAME`, `git flow feature finish NAME` with `GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true`). Never push; the plan ends by asking the user.
- Commit messages: `Prefix: imperative` (`Feat:`, `Fix:`, `Refactor:`, `Test:`, `Docs:`, `Chore:`), English, and the attribution lines the session requires at the end.
- Code follows `docs/coding-guidelines.md`. Moved code is **not** tidied (decision of 2026-11-29): only the namespace changes.

---

## File structure

| Path | Responsibility |
| --- | --- |
| `composer.json`, `composer.lock` | package, dependencies, scripts |
| `phpunit.xml.dist` | test suites (`unit`) |
| `.editorconfig`, `.php-cs-fixer.dist.php` | formatting |
| `phpstan.neon.dist`, `phpstan-baseline.neon` | linting with a baseline for moved code |
| `tools/LargeFileFinder.php`, `tools/check-file-sizes.php` | build check: no committed file over about 1 MB |
| `src/Document/*` | `BlockKind`, `CellAlignment`, `TableCell`, `TableRow`, `TextBlock`, `TocEntry`, `FootnoteMarker`, `SymbolFontCharacters` (moved), `Document` (new) |
| `src/Render/Renderer.php`, `src/Render/JsonRenderer.php` | output plugin interface and the raw data plugin |
| `tests/Unit/...` | tests next to the classes they cover |

---

## Branch 1: `feature/skeleton`

Run first: `git checkout develop && git pull --ff-only && git flow feature start skeleton`

### Task 1: Composer package, PHPUnit, editor settings

**Files:**
- Create: `composer.json`, `phpunit.xml.dist`, `.editorconfig`
- Modify: `.gitignore`, `.gitattributes`
- Create (by Composer): `composer.lock`

- [ ] **Step 1: Write `composer.json`**

```json
{
    "name": "zimmer.partners/pdf-reader",
    "description": "Reads a PDF with poppler and turns it into structured blocks that plugins write out as JSON, HTML or Markdown",
    "type": "library",
    "license": "proprietary",
    "require": {
        "php": "^8.4",
        "ext-mbstring": "*"
    },
    "require-dev": {
        "friendsofphp/php-cs-fixer": "^3.95",
        "phpstan/phpstan": "^2.3",
        "phpunit/phpunit": "^13.4"
    },
    "suggest": {
        "ext-curl": "Needed by the URL loader of the corpus tool"
    },
    "autoload": {
        "psr-4": {
            "PdfReader\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "PdfReader\\Tests\\": "tests/",
            "PdfReader\\Tools\\": "tools/"
        }
    },
    "config": {
        "platform": {
            "php": "8.4.27"
        },
        "sort-packages": true
    },
    "scripts": {
        "test": "phpunit --testsuite unit",
        "check:style": "php-cs-fixer fix --dry-run --diff",
        "check:analyse": "phpstan analyse --memory-limit=512M",
        "check:file-sizes": "@php tools/check-file-sizes.php",
        "check": [
            "@check:style",
            "@check:analyse",
            "@test",
            "@check:file-sizes"
        ],
        "fix:style": "php-cs-fixer fix"
    }
}
```

The licence is `proprietary` like in bs-docs. Change it when it is decided whether the package becomes public.

- [ ] **Step 2: Write `phpunit.xml.dist`**

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true"
         cacheDirectory=".phpunit.cache"
         failOnWarning="true"
         failOnRisky="true">
    <testsuites>
        <testsuite name="unit"><directory>tests/Unit</directory></testsuite>
    </testsuites>
    <source>
        <include><directory>src</directory></include>
    </source>
</phpunit>
```

- [ ] **Step 3: Write `.editorconfig`**

```ini
root = true

[*]
charset = utf-8
end_of_line = lf
insert_final_newline = true
indent_style = space
indent_size = 4
trim_trailing_whitespace = true

[*.{json,neon,yml,yaml}]
indent_size = 4

[*.md]
trim_trailing_whitespace = false
```

- [ ] **Step 4: Stop ignoring the lockfile and keep `tools/` out of the package**

In `.gitignore` delete the line `/composer.lock` (A14 wants the lockfile in the repository). In `.gitattributes` add the line `/tools/ export-ignore` below `/tests/ export-ignore`.

- [ ] **Step 5: Install and verify**

Run: `composer install`
Expected: the packages are installed, `composer.lock` is written.

Run: `vendor/bin/phpunit --version`
Expected: a line starting with `PHPUnit 13.4`.

- [ ] **Step 6: Commit**

```bash
git add composer.json composer.lock phpunit.xml.dist .editorconfig .gitignore .gitattributes
git commit -m "Chore: add the Composer package, PHPUnit and the editor settings"
```

(`vendor/` is ignored; check with `git status` that it is not staged.)

### Task 2: Build check for large files

Guard from the spec: a file over about 1 MB never enters the history, because there is no Git LFS.

**Files:**
- Create: `tools/LargeFileFinder.php`, `tools/check-file-sizes.php`
- Test: `tests/Unit/Tools/LargeFileFinderTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Tools;

use PdfReader\Tools\LargeFileFinder;
use PHPUnit\Framework\TestCase;

final class LargeFileFinderTest extends TestCase
{
    private string $baseDirectory;

    protected function setUp(): void
    {
        $this->baseDirectory = sys_get_temp_dir() . '/pdf-reader-large-file-finder-' . getmypid();
        mkdir($this->baseDirectory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->baseDirectory . '/*') ?: [] as $path) {
            unlink($path);
        }
        rmdir($this->baseDirectory);
    }

    public function testReportsOnlyFilesLargerThanTheLimit(): void
    {
        file_put_contents($this->baseDirectory . '/small.pdf', str_repeat('a', 10));
        file_put_contents($this->baseDirectory . '/large.pdf', str_repeat('a', 2000));

        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame(['large.pdf'], $finder->findFilesOverTheLimit(['small.pdf', 'large.pdf']));
    }

    public function testAcceptsAFileExactlyAtTheLimit(): void
    {
        file_put_contents($this->baseDirectory . '/exact.pdf', str_repeat('a', 1000));

        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame([], $finder->findFilesOverTheLimit(['exact.pdf']));
    }

    public function testSkipsATrackedFileThatIsDeletedInTheWorkingDirectory(): void
    {
        $finder = new LargeFileFinder($this->baseDirectory, 1000);

        self::assertSame([], $finder->findFilesOverTheLimit(['gone.pdf']));
    }

    public function testUsesAboutOneMegabyteAsTheDefaultLimit(): void
    {
        self::assertSame(1_000_000, LargeFileFinder::DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Tools/LargeFileFinderTest.php`
Expected: FAIL / error `Class "PdfReader\Tools\LargeFileFinder" not found`.

- [ ] **Step 3: Write `tools/LargeFileFinder.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tools;

/**
 * Finds files that are larger than the limit. The repository has no Git LFS, so a large file must never be committed:
 * it would stay in the history for good.
 */
final readonly class LargeFileFinder
{
    public const DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES = 1_000_000;

    public function __construct(
        private string $baseDirectory,
        private int $maximumFileSizeInBytes = self::DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES,
    ) {
    }

    /**
     * @param list<string> $relativePaths paths below the base directory
     *
     * @return list<string> the paths of the files that are larger than the limit
     */
    public function findFilesOverTheLimit(array $relativePaths): array
    {
        $filesOverTheLimit = [];

        foreach ($relativePaths as $relativePath) {
            $absolutePath = $this->baseDirectory . '/' . $relativePath;

            // A tracked file that is deleted in the working directory has no size; the deletion is not a problem here.
            if (!is_file($absolutePath)) {
                continue;
            }

            if (filesize($absolutePath) > $this->maximumFileSizeInBytes) {
                $filesOverTheLimit[] = $relativePath;
            }
        }

        return $filesOverTheLimit;
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Tools/LargeFileFinderTest.php`
Expected: `OK (4 tests, 4 assertions)`.

- [ ] **Step 5: Write the command `tools/check-file-sizes.php`**

```php
<?php

declare(strict_types=1);

use PdfReader\Tools\LargeFileFinder;

require __DIR__ . '/../vendor/autoload.php';

$baseDirectory = dirname(__DIR__);
$listOfTrackedFiles = shell_exec('git -C ' . escapeshellarg($baseDirectory) . ' ls-files -z');

if (!is_string($listOfTrackedFiles)) {
    fwrite(STDERR, "The files of the repository could not be listed with git.\n");
    exit(2);
}

$trackedPaths = array_values(array_filter(
    explode("\0", $listOfTrackedFiles),
    static fn (string $path): bool => $path !== '',
));

$largeFiles = (new LargeFileFinder($baseDirectory))->findFilesOverTheLimit($trackedPaths);

if ($largeFiles === []) {
    echo "No committed file is larger than about 1 MB.\n";
    exit(0);
}

fwrite(STDERR, "These files are larger than about 1 MB. There is no Git LFS in this repository: decide first how to keep them.\n");
foreach ($largeFiles as $largeFile) {
    fwrite(STDERR, '  ' . $largeFile . "\n");
}
exit(1);
```

- [ ] **Step 6: Run the command**

Run: `composer check:file-sizes`
Expected: `No committed file is larger than about 1 MB.` and exit code 0.

- [ ] **Step 7: Commit**

```bash
git add tools tests/Unit/Tools
git commit -m "Feat: add the build check for files over about 1 MB"
```

### Task 3: Formatter and linter

**Files:**
- Create: `.php-cs-fixer.dist.php`, `phpstan.neon.dist`, `phpstan-baseline.neon`

- [ ] **Step 1: Write `.php-cs-fixer.dist.php`**

```php
<?php

declare(strict_types=1);

$finder = (new PhpCsFixer\Finder())
    ->in([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/tools'])
    ->name('*.php');

return (new PhpCsFixer\Config())
    ->setRules(['@PER-CS' => true])
    ->setFinder($finder)
    ->setCacheFile(__DIR__ . '/var/.php-cs-fixer.cache');
```

- [ ] **Step 2: Write `phpstan.neon.dist` and an empty baseline**

`phpstan.neon.dist`:

```neon
includes:
    - phpstan-baseline.neon

parameters:
    level: 8
    paths:
        - src
        - tools
    tmpDir: var/phpstan
```

`phpstan-baseline.neon`:

```neon
parameters:
    ignoreErrors: []
```

- [ ] **Step 3: Run both tools on what exists**

Run: `composer check:style`
Expected: the dry run reports `Found 0 of N files that can be fixed` (the files so far are written in the PER style). If it lists files, run `composer fix:style` and commit that as its own commit (`Chore: format the code with PHP-CS-Fixer`) before continuing.

Run: `composer check:analyse`
Expected: `[OK] No errors`.

- [ ] **Step 4: Run the whole check**

Run: `composer check`
Expected: all four parts pass (style, analyse, unit tests, file sizes).

- [ ] **Step 5: Commit and finish the branch**

```bash
git add .php-cs-fixer.dist.php phpstan.neon.dist phpstan-baseline.neon
git commit -m "Chore: add PHP-CS-Fixer and PHPStan with a baseline for moved code"
GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish skeleton
```

---

## Branch 2: `feature/document-model`

Run first: `git flow feature start document-model`

### Task 4: Move the model classes and their tests

The tests come first: copy them, see them fail because the classes are missing, then copy the classes. The code is copied unchanged; only the namespaces change.

**Files:**
- Create: `src/Document/{BlockKind,CellAlignment,TableCell,TableRow,TextBlock,TocEntry,FootnoteMarker,SymbolFontCharacters}.php`
- Create: `tests/Unit/Document/{TextBlockTest,SymbolFontCharactersTest,FootnoteMarkerTest}.php`

- [ ] **Step 1: Copy the tests with the new namespaces**

```bash
mkdir -p src/Document tests/Unit/Document
SOURCE=/Users/Moritz/Sites/bs-docs
for test in TextBlockTest SymbolFontCharactersTest FootnoteMarkerTest; do
  sed -e 's/^namespace BsDocs\\Tests\\Unit\\TextView;/namespace PdfReader\\Tests\\Unit\\Document;/' \
      -e 's/^use BsDocs\\TextView\\/use PdfReader\\Document\\/' \
      "$SOURCE/tests/Unit/TextView/$test.php" > "tests/Unit/Document/$test.php"
done
grep -rn 'BsDocs' tests/Unit/Document
```

Expected: the `grep` prints nothing.

- [ ] **Step 2: Run the tests to verify they fail**

Run: `vendor/bin/phpunit --testsuite unit`
Expected: errors such as `Class "PdfReader\Document\TextBlock" not found`.

- [ ] **Step 3: Copy the classes with the new namespace**

```bash
for class in BlockKind CellAlignment TableCell TableRow TextBlock TocEntry FootnoteMarker SymbolFontCharacters; do
  sed -e 's/^namespace BsDocs\\TextView;/namespace PdfReader\\Document;/' \
      "$SOURCE/src/TextView/$class.php" > "src/Document/$class.php"
done
grep -rn 'BsDocs' src
```

Expected: the `grep` prints nothing. (`$SOURCE` is set in step 1; set it again if the shell was restarted.)

- [ ] **Step 4: Run the tests to verify they pass**

Run: `vendor/bin/phpunit --testsuite unit`
Expected: `OK` with the 4 tests of the file size finder plus all moved tests (about 40 tests).

- [ ] **Step 5: Run style and analysis**

Run: `composer check:style`
Expected: no findings. If files are listed, run `composer fix:style`, run the tests again and commit the formatting as its own commit (`Chore: format the moved model classes`).

Run: `composer check:analyse`
Expected: `[OK] No errors`. If PHPStan reports findings in `src/Document`, write them into the baseline instead of changing the moved code:

```bash
vendor/bin/phpstan analyse --generate-baseline phpstan-baseline.neon --allow-empty-baseline --memory-limit=512M
composer check:analyse
```

Expected after that: `[OK] No errors`. Look at `git diff phpstan-baseline.neon` and keep it; the later alignment with the guidelines shrinks it.

- [ ] **Step 6: Commit**

```bash
git add src/Document tests/Unit/Document phpstan-baseline.neon
git commit -m "Feat: move the document model classes from bs-docs"
```

### Task 5: `Document` with the schema version

`Document` is the old `ReflowedText` (title and blocks) with raw data that carries a schema version.

**Files:**
- Create: `src/Document/Document.php`
- Test: `tests/Unit/Document/DocumentTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class DocumentTest extends TestCase
{
    public function testSurvivesAJsonRoundTrip(): void
    {
        $document = $this->documentWithEveryKindOfSimpleBlock();

        $restored = Document::fromArray($this->sendThroughJson($document->toArray()));

        self::assertEquals($document, $restored);
    }

    public function testKeepsAMissingTitleInTheRoundTrip(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text')]);

        $restored = Document::fromArray($document->toArray());

        self::assertNull($restored?->title);
        self::assertEquals($document, $restored);
    }

    public function testWritesTheSchemaVersionIntoTheRawData(): void
    {
        $data = (new Document('Titel', []))->toArray();

        self::assertSame(1, $data['schemaVersion']);
        self::assertSame(Document::SCHEMA_VERSION, $data['schemaVersion']);
    }

    public function testRefusesRawDataOfAnotherSchemaVersion(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['schemaVersion'] = Document::SCHEMA_VERSION + 1;

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithoutASchemaVersion(): void
    {
        $data = (new Document('Titel', []))->toArray();
        unset($data['schemaVersion']);

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithADamagedBlock(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['blocks'] = [['kind' => 'nonsense', 'text' => 'x']];

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWhoseBlocksAreNotAList(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['blocks'] = ['first' => TextBlock::paragraph('Text')->toArray()];

        self::assertNull(Document::fromArray($data));
    }

    public function testRefusesRawDataWithATitleThatIsNotText(): void
    {
        $data = (new Document('Titel', []))->toArray();
        $data['title'] = 42;

        self::assertNull(Document::fromArray($data));
    }

    private function documentWithEveryKindOfSimpleBlock(): Document
    {
        return new Document('Motion', [
            TextBlock::heading('1 Einleitung', 1, 'section-1'),
            TextBlock::paragraph('Ein Absatz.'),
            TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')], true)]),
            TextBlock::figureHint(3, 2),
        ]);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<mixed>
     */
    private function sendThroughJson(array $data): array
    {
        return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Document/DocumentTest.php`
Expected: error `Class "PdfReader\Document\Document" not found`.

- [ ] **Step 3: Write `src/Document/Document.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * The result of parsing a PDF: the title if the text shows one clearly, and the blocks of the body. The raw data
 * (toArray) carries a schema version, so that whoever reads stored or exchanged data can tell which shape it has.
 */
final readonly class Document
{
    /** Raised whenever the shape of the raw data changes; fromArray refuses data of any other version. */
    public const SCHEMA_VERSION = 1;

    /**
     * @param list<TextBlock> $blocks
     */
    public function __construct(
        public ?string $title,
        public array $blocks,
    ) {
    }

    /**
     * @return array{schemaVersion: int, title: ?string, blocks: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'title' => $this->title,
            'blocks' => array_map(static fn (TextBlock $block): array => $block->toArray(), $this->blocks),
        ];
    }

    /**
     * @param array<mixed> $data
     *
     * @return self|null null when the data is not what toArray() produces: another schema version or damaged data
     */
    public static function fromArray(array $data): ?self
    {
        if (($data['schemaVersion'] ?? null) !== self::SCHEMA_VERSION) {
            return null;
        }

        $title = $data['title'] ?? null;
        $hasUsableTitle = $title === null || is_string($title);
        $hasListOfBlocks = is_array($data['blocks'] ?? null) && array_is_list($data['blocks']);

        if (!$hasUsableTitle || !$hasListOfBlocks) {
            return null;
        }

        $blocks = [];
        foreach ($data['blocks'] as $blockData) {
            $block = is_array($blockData) ? TextBlock::fromArray($blockData) : null;

            if ($block === null) {
                return null;
            }

            $blocks[] = $block;
        }

        return new self($title, $blocks);
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Document/DocumentTest.php`
Expected: `OK (8 tests, ...)`.

- [ ] **Step 5: Run the whole check**

Run: `composer check`
Expected: style, analysis, tests and file sizes pass. (If PHPStan complains about `$data['blocks']` being iterated as possibly not an array, narrow it in the code with a local `$blockDataList = $data['blocks'];` after the check, or add the finding to the baseline as in Task 4; new code should not need the baseline, so prefer fixing the code.)

- [ ] **Step 6: Commit**

```bash
git add src/Document/Document.php tests/Unit/Document/DocumentTest.php
git commit -m "Feat: add Document with schema versioned raw data"
```

### Task 6: `Renderer` interface and `JsonRenderer`

**Files:**
- Create: `src/Render/Renderer.php`, `src/Render/JsonRenderer.php`
- Test: `tests/Unit/Render/JsonRendererTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use JsonException;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Render\JsonRenderer;
use PdfReader\Render\Renderer;
use PHPUnit\Framework\TestCase;

final class JsonRendererTest extends TestCase
{
    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, new JsonRenderer());
    }

    public function testWritesTheRawDataOfTheDocument(): void
    {
        $document = new Document('Motion', [
            TextBlock::heading('1 Einleitung', 1, 'section-1'),
            TextBlock::paragraph('Ein Absatz mit Fussnote' . FootnoteMarker::encode(1) . '.'),
            TextBlock::figureHint(2, 1),
        ]);

        $json = (new JsonRenderer())->renderDocument($document);

        self::assertSame($document->toArray(), json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    public function testWritesUnicodeAndSlashesUnescaped(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Grosser Rat – Bericht, siehe https://example.org/a/b')]);

        $json = (new JsonRenderer())->renderDocument($document);

        self::assertStringContainsString('Grosser Rat – Bericht', $json);
        self::assertStringContainsString('https://example.org/a/b', $json);
    }

    public function testWritesOneLineByDefault(): void
    {
        $json = (new JsonRenderer())->renderDocument(new Document('Titel', [TextBlock::paragraph('Text')]));

        self::assertStringNotContainsString("\n", $json);
    }

    public function testIndentsTheOutputWhenAsked(): void
    {
        $json = (new JsonRenderer(shouldIndent: true))->renderDocument(new Document('Titel', []));

        self::assertStringContainsString("\n    \"schemaVersion\": 1", $json);
    }

    public function testRefusesTextThatIsNotValidUtf8(): void
    {
        $document = new Document(null, [TextBlock::paragraph("Kaputt \xB1 Text")]);

        $this->expectException(JsonException::class);

        (new JsonRenderer())->renderDocument($document);
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Render/JsonRendererTest.php`
Expected: error `Interface "PdfReader\Render\Renderer" not found` or class not found.

- [ ] **Step 3: Write `src/Render/Renderer.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\Document;

/**
 * An output plugin: writes a parsed document in one format (raw data, HTML, Markdown, ...). Options of a format come
 * through the constructor of the plugin.
 */
interface Renderer
{
    public function renderDocument(Document $document): string;
}
```

- [ ] **Step 4: Write `src/Render/JsonRenderer.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

use JsonException;
use PdfReader\Document\Document;

/**
 * Writes the raw data of a document as JSON: the schema version, the title and the blocks. Footnote markers stay in the
 * text as the private use characters U+E000, the number and U+E001 (see FootnoteMarker).
 */
final readonly class JsonRenderer implements Renderer
{
    private const COMPACT_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(private bool $shouldIndent = false)
    {
    }

    /**
     * @throws JsonException when a text is not valid UTF-8; the error is not hidden, because JSON without the text
     *                       would be wrong data
     */
    public function renderDocument(Document $document): string
    {
        $flags = $this->shouldIndent ? self::COMPACT_FLAGS | JSON_PRETTY_PRINT : self::COMPACT_FLAGS;

        return json_encode($document->toArray(), $flags);
    }
}
```

- [ ] **Step 5: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Render/JsonRendererTest.php`
Expected: `OK (6 tests, ...)`.

- [ ] **Step 6: Run the whole check**

Run: `composer check`
Expected: all parts pass.

- [ ] **Step 7: Commit**

```bash
git add src/Render tests/Unit/Render
git commit -m "Feat: add the Renderer interface and the JsonRenderer for raw data"
```

### Task 7: Documentation and handover

**Files:**
- Modify: `README.md`, `CLAUDE.md`

- [ ] **Step 1: Add the commands to `README.md`**

Add this section at the end of the `### Development` list of `README.md` (after the bullet about test PDFs):

```markdown

Commands (all through Composer):

| Command | What it does |
| --- | --- |
| `composer test` | the unit tests |
| `composer check:style` / `composer fix:style` | formatting with PHP-CS-Fixer (check / fix) |
| `composer check:analyse` | PHPStan, level 8, with a baseline for the code moved from bs-docs |
| `composer check:file-sizes` | fails for a committed file over about 1 MB |
| `composer check` | all of the above |
```

- [ ] **Step 2: Update the status in `CLAUDE.md`**

Replace the section `## Status (2026-11-29)` (heading and its paragraph) with:

```markdown
## Status (2026-11-29)

The package skeleton, the document model (moved from bs-docs, namespace `PdfReader\Document`), `Document` with a schema versioned raw data format and the `JsonRenderer` are done (plan `docs/superpowers/plans/2026-11-29-skeleton-and-document-model.md`). Next plans, one per step of the work in the design: layout and poppler, structure and profile, cache, renderers, corpus tool, facade, bs-docs switch. Nothing is released yet.

The design is in `docs/superpowers/specs/2026-11-29-pdf-reader-design.md`. `composer check` runs style, analysis, tests and the file size check.
```

- [ ] **Step 3: Run the check and commit**

Run: `composer check`
Expected: all parts pass.

```bash
git add README.md CLAUDE.md
git commit -m "Docs: describe the commands and the new status"
```

- [ ] **Step 4: Finish the branch**

```bash
GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish document-model
git log --oneline | head -12
```

- [ ] **Step 5: Ask the user before pushing**

Tell the user that `develop` has the commits of both branches locally and ask whether to push (`git push`, as its own command). Then plan the next step (layout and poppler) as its own plan.

---

## Self-review against the spec

- **Spec step 1 (skeleton):** `composer.json` and lockfile (Task 1), `phpunit.xml.dist` (Task 1), `.editorconfig` (Task 1), formatter and linter with baseline (Task 3), file size check (Task 2), lockfile out of `.gitignore` (Task 1).
- **Spec step 2 (document model and raw data):** moved classes (Task 4), `Document` with schema version (Task 5), `JsonRenderer` and the `Renderer` interface (Task 6).
- **Not in this plan on purpose:** `Layout\`, `Poppler\`, `Structure\`, `Profile`, `Cache\`, `HtmlRenderer`, `MarkdownRenderer`, corpus tool, facade, bs-docs. The `integration` suite is added with the poppler step, because PHPUnit fails on a suite without tests.
- **Naming:** `renderDocument` (Task 6) is the name used by `Renderer` and `JsonRenderer`; `findFilesOverTheLimit` and `DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES` (Task 2) are used consistently; `Document::SCHEMA_VERSION` (Task 5) is the constant used by the tests.
- **Open for the user:** the licence in `composer.json` (`proprietary`, copied from bs-docs) and whether the package becomes public.
