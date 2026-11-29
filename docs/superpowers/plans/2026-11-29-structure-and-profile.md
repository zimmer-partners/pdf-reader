# Structure and Profile Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Move the structuring heuristics of bs-docs (the `StructureStage` chain with its 33 classes, and the `TextReflower` fallback) into the library, and add the `Profile` that names and orders the stages of one PDF type.

**Architecture:** The code is copied from `/Users/Moritz/Sites/bs-docs/src/TextView/` with a mechanical namespace rewrite (decision of 2026-11-29: nothing else changes). Two unavoidable edits: `ReflowedText` becomes `Document` (plan 1) and `TextReflower` gets three `use` lines because it used to share a namespace with the model classes. `Profile` is new code, test first: a name, a version and the ordered stages; `Profile::standard()` holds the chain that `DocumentStructurer::standard()` builds today, and `DocumentStructurer::forProfile()` replaces `standard()`.

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer (`@PER-CS`), PHPStan level 8 with baseline.

**Scope:** Plan 3 of the work in `docs/superpowers/specs/2026-11-29-pdf-reader-design.md`. Not in this plan: the cache, the renderers, the corpus tool, the facade, the switch of bs-docs. Two items of the spec are moved to the later alignment with the guidelines, because they would change moved code: stage thresholds as constructor parameters, and the `@internal` marks on helper classes (the task of the final docs step records this in the spec).

**Conventions for every task:**
- Repository: `/Users/Moritz/Sites/pdf-reader`, all commands run in it. Source to copy from: `/Users/Moritz/Sites/bs-docs` (read only, never changed). The shell keeps no variables between commands: set `SOURCE=...` again in every command block that uses it.
- Branch with `git flow` (`git flow feature start structure-and-profile`; finish with `GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish structure-and-profile`).
- Commit messages: `Prefix: imperative`, English, with the attribution lines the session requires at the end.
- Moved code is **not** tidied. Formatter changes go into their own commit; PHPStan findings of moved code go into the baseline (never change the moved code to please a tool). New code (`Profile`, its test) gets no baseline entries.
- macOS BSD sed: use `-E`; BSD sed has no `\b` and no `\n` in a replacement. Where an edit needs a newline the plan uses Python.

---

## File structure

| Path | Responsibility |
| --- | --- |
| `src/Structure/*` (33 files) | `StructureStage`, `StructureDraft`, `FlowItem`, the stages, `DocumentStructurer` and their helpers (moved) |
| `src/Structure/TextReflower.php` | the pdftotext fallback (moved; was `BsDocs\TextView\TextReflower`) |
| `src/Profile/Profile.php` | name, version and ordered stages of one PDF type; `standard()` (new) |
| `tests/Unit/Structure/*` (24 + `TextReflowerTest`) | tests of the stages and the fallback (moved) |
| `tests/Unit/Profile/ProfileTest.php` | tests of `Profile` (new) |
| `tests/Support/LayoutBuilder.php`, `tests/Support/Fixtures.php` | test helpers (moved / new minimal) |
| `tests/fixtures/{layout,text}/*` | 6 more layout fixtures and 3 text fixtures |

Namespace mapping: `BsDocs\TextView\Structure` → `PdfReader\Structure`; `BsDocs\TextView\TextReflower` → `PdfReader\Structure\TextReflower`; `BsDocs\TextView\Layout\*` → `PdfReader\Layout\*`; `BsDocs\TextView\{TextBlock,BlockKind,FootnoteMarker,TocEntry,TableRow,TableCell,CellAlignment,SymbolFontCharacters}` → `PdfReader\Document\*`; `BsDocs\TextView\ReflowedText` → `PdfReader\Document\Document`; `BsDocs\Tests\Support` → `PdfReader\Tests\Support`; test namespaces `BsDocs\Tests\Unit\TextView\Structure` and `BsDocs\Tests\Unit\TextView` (for `TextReflowerTest`) → `PdfReader\Tests\Unit\Structure`.

---

Run first: `git checkout develop && git pull --ff-only && git flow feature start structure-and-profile`

### Task 1: Move the stages, the fallback, their tests and fixtures

**Files:**
- Create: `src/Structure/*.php` (33 + `TextReflower.php`), `tests/Unit/Structure/*.php` (24 + `TextReflowerTest.php`), `tests/Support/LayoutBuilder.php`, `tests/Support/Fixtures.php`, fixtures (below)

- [ ] **Step 1: Copy the fixtures the moved tests read**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs/tests/fixtures
mkdir -p tests/fixtures/text
for name in anfrage-24.5111.02-pages-1-2 anfrage-26.5151.02-pages-1-3 anzug-26.5405.01 anzug-26.5406.01 interpellation-26.5439.01 ratschlag-25.0711.01-pages-11-12; do
  cp "$SOURCE/layout/$name.xml" tests/fixtures/layout/
done
cp "$SOURCE/text/beschluss-1999.txt" "$SOURCE/text/motion-23.5123.01.txt" "$SOURCE/text/schr-26.5413.02.txt" tests/fixtures/text/
ls tests/fixtures/layout tests/fixtures/text
```

Expected: 8 files in `layout` (2 from the layout step plus these 6), 3 in `text`.

- [ ] **Step 2: Add the rows to `tests/fixtures/SOURCES.md`**

Append these rows to the table of `tests/fixtures/SOURCES.md` (below the `layout/ratschlag-25.0711.01-pages-1-6.xml` row, keep the table intact) and one line under the table:

```markdown
| `layout/anfrage-24.5111.02-pages-1-2.xml` | layout of pages 1 and 2 of the Anfrage 24.5111.02 |
| `layout/anfrage-26.5151.02-pages-1-3.xml` | layout of pages 1 to 3 of the Anfrage 26.5151.02 |
| `layout/anzug-26.5405.01.xml`, `layout/anzug-26.5406.01.xml` | layouts of the Anzüge 26.5405.01 and 26.5406.01 |
| `layout/interpellation-26.5439.01.xml` | layout of the Interpellation 26.5439.01 |
| `layout/ratschlag-25.0711.01-pages-11-12.xml` | layout of pages 11 and 12 of the Ratschlag 25.0711.01 |
| `text/motion-23.5123.01.txt`, `text/schr-26.5413.02.txt`, `text/beschluss-1999.txt` | raw output of `pdftotext` for short documents (motion 23.5123.01, Schriftliche Anfrage 26.5413.02, a Beschluss of 1999) |
```

Line under the table: `The text files are the raw output of pdftotext and belong to the tests of the pdftotext fallback (TextReflower).` (If the table's trailing `pdf/` rows come after the position you insert at, that is fine; only keep the table valid Markdown.)

- [ ] **Step 3: Copy the test helpers**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
mkdir -p tests/Support
sed -E -e 's/^namespace BsDocs\\Tests\\Support;/namespace PdfReader\\Tests\\Support;/' \
       -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/' \
       "$SOURCE/tests/Support/LayoutBuilder.php" > tests/Support/LayoutBuilder.php
grep -n 'BsDocs' tests/Support/LayoutBuilder.php
sed -n '/function text/,/^    }/p' "$SOURCE/tests/Support/Fixtures.php"
```

Expected: the `grep` prints nothing (if it prints a line, STOP and report with NEEDS_CONTEXT); the last command prints the `text()` method of bs-docs' `Fixtures` class.

Write `tests/Support/Fixtures.php` as a NEW minimal class that holds only that method (the other method of the original, `json()`, reads search fixtures that do not belong to this library). Use exactly this shape, copying the body of `text()` from the printed method (it reads `__DIR__ . '/../fixtures/text/' . $name` and throws a `RuntimeException` if the file cannot be read):

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

/**
 * Recorded real documents in tests/fixtures.
 */
final class Fixtures
{
    /**
     * The raw output of pdftotext for a short document, in tests/fixtures/text.
     */
    public static function text(string $name): string
    {
        // body copied unchanged from the original text() method
    }
}
```

(Replace the comment line by the real body; the file must contain no comment placeholder.)

- [ ] **Step 4: Copy the tests with the new namespaces and paths (tests first)**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
mkdir -p tests/Unit/Structure src/Structure
REWRITE_TEST=(
  -e 's/^namespace BsDocs\\Tests\\Unit\\TextView\\Structure;/namespace PdfReader\\Tests\\Unit\\Structure;/'
  -e 's/^namespace BsDocs\\Tests\\Unit\\TextView;/namespace PdfReader\\Tests\\Unit\\Structure;/'
  -e 's/^use BsDocs\\Tests\\Support\\/use PdfReader\\Tests\\Support\\/'
  -e 's/^use BsDocs\\TextView\\Structure\\/use PdfReader\\Structure\\/'
  -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/'
  -e 's/^use BsDocs\\TextView\\(TextBlock|BlockKind|FootnoteMarker|TocEntry|TableRow|TableCell|CellAlignment|SymbolFontCharacters);/use PdfReader\\Document\\\1;/'
  -e 's/^use BsDocs\\TextView\\TextReflower;/use PdfReader\\Structure\\TextReflower;/'
  -e 's/^use BsDocs\\TextView\\ReflowedText;/use PdfReader\\Document\\Document;/'
  -e 's/ReflowedText/Document/g'
  -e 's#/\.\./\.\./\.\./fixtures/#/../../fixtures/#g'
)
for file in "$SOURCE"/tests/Unit/TextView/Structure/*.php; do
  sed -E "${REWRITE_TEST[@]}" "$file" > "tests/Unit/Structure/$(basename "$file")"
done
sed -E "${REWRITE_TEST[@]}" "$SOURCE/tests/Unit/TextView/TextReflowerTest.php" > tests/Unit/Structure/TextReflowerTest.php
ls tests/Unit/Structure | wc -l
grep -rn 'BsDocs' tests/Unit/Structure
grep -rn "fixtures" tests/Unit/Structure | cut -c1-150 | head
```

Expected: `ls | wc -l` prints 25; the `BsDocs` grep prints nothing (if it prints a line this plan did not foresee, STOP and report with NEEDS_CONTEXT); the fixture paths have the form `__DIR__ . '/../../fixtures/…`. (One test mentions `vorsorge.pdf`; check with `grep -rn vorsorge tests/Unit/Structure` that it is a text in the test and not a fixture file; report what it is.)

- [ ] **Step 5: Run the tests to verify they fail**

Run: `vendor/bin/phpunit --testsuite unit`
Expected: the new tests ERROR with `Class "PdfReader\Structure\…" not found` (the earlier 176 tests still pass).

- [ ] **Step 6: Copy the classes with the new namespaces**

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
for file in "$SOURCE"/src/TextView/Structure/*.php; do
  sed -E -e 's/^namespace BsDocs\\TextView\\Structure;/namespace PdfReader\\Structure;/' \
         -e 's/^use BsDocs\\TextView\\Layout\\/use PdfReader\\Layout\\/' \
         -e 's/^use BsDocs\\TextView\\(TextBlock|BlockKind|FootnoteMarker|TocEntry|TableRow|TableCell|CellAlignment|SymbolFontCharacters);/use PdfReader\\Document\\\1;/' \
         -e 's/^use BsDocs\\TextView\\ReflowedText;/use PdfReader\\Document\\Document;/' \
         -e 's/ReflowedText/Document/g' \
         "$file" > "src/Structure/$(basename "$file")"
done
python3 - <<'EOF'
source = open('/Users/Moritz/Sites/bs-docs/src/TextView/TextReflower.php').read()
old_header = 'namespace BsDocs\\TextView;\n\nuse BsDocs\\TextView\\Structure\\LineJoiner;\n'
new_header = ('namespace PdfReader\\Structure;\n\n'
              'use PdfReader\\Document\\BlockKind;\nuse PdfReader\\Document\\Document;\nuse PdfReader\\Document\\TextBlock;\n')
assert old_header in source, 'unexpected header of TextReflower'
open('src/Structure/TextReflower.php', 'w').write(source.replace(old_header, new_header, 1).replace('ReflowedText', 'Document'))
EOF
ls src/Structure | wc -l
grep -rn 'BsDocs' src
```

Expected: `ls | wc -l` prints 34; the `BsDocs` grep prints nothing. If it prints a line (or a later run reports an unknown class from the old `BsDocs\TextView` root), STOP and report with NEEDS_CONTEXT; do not guess a fix.

- [ ] **Step 7: Run the tests to verify they pass**

Run: `composer test`
Expected: `OK` (176 earlier tests plus all moved ones).

Check that only the expected lines differ from the originals:

```bash
cd /Users/Moritz/Sites/pdf-reader
SOURCE=/Users/Moritz/Sites/bs-docs
for file in "$SOURCE"/src/TextView/Structure/*.php; do
  diff "$file" "src/Structure/$(basename "$file")" | grep -E '^[<>]' | grep -vE '^[<>] (namespace|use) '
done
diff "$SOURCE/src/TextView/TextReflower.php" src/Structure/TextReflower.php | grep -E '^[<>]' | grep -vE '^[<>] (namespace|use) '
```

Expected: only lines that contain `ReflowedText` (old) / `Document` (new) in `DocumentStructurer.php` (2 lines: the `structure()` return type and the `new` call) and in `TextReflower.php` (the return type and two `new` calls), plus the blank-line difference around the `use` block of `TextReflower.php`. Anything else: report it.

- [ ] **Step 8: Commit the move**

```bash
git add src tests
git commit -m "Feat: move the structure stages and the pdftotext fallback from bs-docs"
```

- [ ] **Step 9: Formatting and analysis in their own commits**

Run `composer check:style`. If it lists files: `composer fix:style`, `composer test`, read the diff (style only), `git commit -am "Chore: format the moved structure classes"`. Run `composer check:analyse`. If PHPStan reports findings in the moved code, do NOT change that code:

```bash
vendor/bin/phpstan analyse --generate-baseline phpstan-baseline.neon --allow-empty-baseline --memory-limit=512M
composer check:analyse
```

Expected `[OK] No errors`. Commit: `git commit -am "Chore: record the PHPStan findings of the moved structure classes in the baseline"`. Report the number of new baseline entries and their kinds (group them by identifier, for example `offsetAccess.notFound`).

- [ ] **Step 10: Run the whole check**

Run: `composer check && composer test:integration`
Expected: all pass; `git status` clean.

### Task 2: `Profile` (test first)

**Files:**
- Create: `src/Profile/Profile.php`
- Test: `tests/Unit/Profile/ProfileTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\Profile;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RunningHeaderRemover;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;
use PHPUnit\Framework\TestCase;

final class ProfileTest extends TestCase
{
    public function testTheStandardProfileRunsTheStagesInTheDocumentedOrder(): void
    {
        self::assertSame([
            RunningHeaderRemover::class,
            HeadingDetector::class,
            TableOfContentsDetector::class,
            FootnoteExtractor::class,
            QuoteDetector::class,
            TableDetector::class,
            VectorFigureStage::class,
            ListDetector::class,
            ParagraphBuilder::class,
            FigureHintInserter::class,
            TitleExtractor::class,
        ], $this->classNamesOf(Profile::standard()));
    }

    public function testTheStandardProfileHasItsOwnNameAndVersion(): void
    {
        $profile = Profile::standard();

        self::assertSame('standard', $profile->name);
        self::assertSame('1', $profile->version);
    }

    public function testInsertsAStageBeforeAnotherOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedBefore(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, ExtraTestStage::class, SecondTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testInsertsAStageAfterAnotherOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedAfter(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ExtraTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testInsertsAStageAfterTheLastOne(): void
    {
        $profile = $this->profileOfThreeStages()->withStageInsertedAfter(ThirdTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ThirdTestStage::class, ExtraTestStage::class], $this->classNamesOf($profile));
    }

    public function testReplacesAStage(): void
    {
        $profile = $this->profileOfThreeStages()->withStageReplaced(SecondTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, ExtraTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testRemovesAStage(): void
    {
        $profile = $this->profileOfThreeStages()->withoutStage(SecondTestStage::class);

        self::assertSame([FirstTestStage::class, ThirdTestStage::class], $this->classNamesOf($profile));
    }

    public function testLeavesTheOriginalProfileUnchanged(): void
    {
        $original = $this->profileOfThreeStages();

        $original->withoutStage(SecondTestStage::class);
        $original->withStageInsertedBefore(FirstTestStage::class, new ExtraTestStage());

        self::assertSame([FirstTestStage::class, SecondTestStage::class, ThirdTestStage::class], $this->classNamesOf($original));
    }

    public function testRefusesAStageClassThatIsNotInTheProfile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('has no stage of class');

        $this->profileOfThreeStages()->withoutStage(ExtraTestStage::class);
    }

    public function testKeepsNameAndVersionWhenTheStagesChange(): void
    {
        $profile = $this->profileOfThreeStages()->withoutStage(SecondTestStage::class);

        self::assertSame('test', $profile->name);
        self::assertSame('7', $profile->version);
    }

    public function testTakesANewNameAndVersionForTheSameStages(): void
    {
        $original = $this->profileOfThreeStages();

        $renamed = $original->withIdentity('minutes', '2');

        self::assertSame('minutes', $renamed->name);
        self::assertSame('2', $renamed->version);
        self::assertSame($this->classNamesOf($original), $this->classNamesOf($renamed));
    }

    public function testRefusesAnEmptyName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile('', '1', []);
    }

    public function testRefusesAnEmptyVersion(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Profile('test', '', []);
    }

    private function profileOfThreeStages(): Profile
    {
        return new Profile('test', '7', [new FirstTestStage(), new SecondTestStage(), new ThirdTestStage()]);
    }

    /**
     * @return list<class-string>
     */
    private function classNamesOf(Profile $profile): array
    {
        return array_map(static fn (StructureStage $stage): string => $stage::class, $profile->stages);
    }
}

final class FirstTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class SecondTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class ThirdTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}

final class ExtraTestStage implements StructureStage
{
    public function apply(StructureDraft $draft): StructureDraft
    {
        return $draft;
    }
}
```

- [ ] **Step 2: Run the test to verify it fails**

Run: `vendor/bin/phpunit tests/Unit/Profile/ProfileTest.php`
Expected: ERROR `Class "PdfReader\Profile\Profile" not found`.

- [ ] **Step 3: Write `src/Profile/Profile.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;
use PdfReader\Structure\FigureFilter;
use PdfReader\Structure\FigureHintInserter;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\RunningHeaderRemover;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Structure\TableOfContentsDetector;
use PdfReader\Structure\TitleExtractor;
use PdfReader\Structure\VectorFigureStage;

/**
 * The recipe for one type of PDF: the stages that turn its lines into blocks, in the order they run. The order is
 * knowledge of the profile's author, because the stages depend on each other (see standard()).
 *
 * The name and the version are part of the key of cached results. Whoever changes the stages of a profile gives it
 * another version (or, for a different recipe, another name), see withIdentity().
 */
final readonly class Profile
{
    public const STANDARD_NAME = 'standard';
    public const STANDARD_VERSION = '1';

    /**
     * @param list<StructureStage> $stages in the order they run
     *
     * @throws InvalidArgumentException when the name or the version is empty
     */
    public function __construct(
        public string $name,
        public string $version,
        public array $stages,
    ) {
        if ($name === '' || $version === '') {
            throw new InvalidArgumentException('A profile needs a name and a version: they are part of the cache key.');
        }
    }

    /**
     * The chain that was made for the documents of the Grosser Rat Basel-Stadt. Stages that need the geometry of the
     * lines (footnotes, tables and lists) run before ParagraphBuilder, which turns the remaining lines into paragraph
     * blocks without positions. FootnoteExtractor runs before TableDetector and ListDetector, so that a numbered
     * footnote is never taken for a list item and markers inside table cells are numbered; QuoteDetector marks the
     * lines of quoted texts right after it (the notes of a quoted text are gone by then); TableDetector runs before
     * ListDetector, so that the lines of a table never become list items or paragraphs. VectorFigureStage runs after
     * TableDetector, whose tables carry their box (a table decides over the drawing around it), and before ListDetector
     * and ParagraphBuilder, so that the labels of a graphic never become list items or paragraphs. FigureHintInserter
     * needs the finished blocks and their pages (it also places the hints of graphics without text), and TitleExtractor
     * the first paragraph.
     */
    public static function standard(): self
    {
        $lineJoiner = new LineJoiner();

        return new self(self::STANDARD_NAME, self::STANDARD_VERSION, [
            new RunningHeaderRemover(),
            new HeadingDetector(),
            new TableOfContentsDetector(),
            new FootnoteExtractor($lineJoiner),
            new QuoteDetector(),
            new TableDetector(new TableBuilder($lineJoiner)),
            new VectorFigureStage(),
            new ListDetector($lineJoiner),
            new ParagraphBuilder($lineJoiner),
            new FigureHintInserter(new FigureFilter()),
            new TitleExtractor(),
        ]);
    }

    /**
     * The same stages under another name and version: use it after changing the stages, so that results cached for the
     * old recipe are not taken for results of the new one.
     */
    public function withIdentity(string $name, string $version): self
    {
        return new self($name, $version, $this->stages);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) marks the place
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageInsertedBefore(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) marks the place
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageInsertedAfter(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass) + 1;

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) is replaced
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withStageReplaced(string $stageClass, StructureStage $newStage): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), $newStage, ...array_slice($this->stages, $position + 1)]);
    }

    /**
     * @param class-string<StructureStage> $stageClass the first stage of this class (or a subclass) is removed
     *
     * @throws InvalidArgumentException when the profile has no stage of that class
     */
    public function withoutStage(string $stageClass): self
    {
        $position = $this->findPositionOfStage($stageClass);

        return $this->withStages([...array_slice($this->stages, 0, $position), ...array_slice($this->stages, $position + 1)]);
    }

    /**
     * @param list<StructureStage> $stages
     */
    private function withStages(array $stages): self
    {
        return new self($this->name, $this->version, $stages);
    }

    /**
     * @param class-string<StructureStage> $stageClass
     */
    private function findPositionOfStage(string $stageClass): int
    {
        foreach ($this->stages as $position => $stage) {
            if ($stage instanceof $stageClass) {
                return $position;
            }
        }

        throw new InvalidArgumentException(sprintf('The profile "%s" has no stage of class %s.', $this->name, $stageClass));
    }
}
```

- [ ] **Step 4: Run the test to verify it passes**

Run: `vendor/bin/phpunit tests/Unit/Profile/ProfileTest.php`
Expected: `OK (13 tests, ...)`.

- [ ] **Step 5: Run the whole check**

Run: `composer check`
Expected: all four parts pass. The formatter may want small style changes in the NEW files (`fn(`): run `composer fix:style` and keep them in this task's commit. If PHPStan complains about the NEW code (for example the types of the spread arrays), fix the new code; never add baseline entries for it. Report each deviation from the plan text.

- [ ] **Step 6: Commit**

```bash
git add src/Profile tests/Unit/Profile
git commit -m "Feat: add Profile with the standard stage chain and ways to change it"
```

### Task 3: `DocumentStructurer` works from a profile

`DocumentStructurer::standard()` builds the chain that now lives in `Profile::standard()`; two copies of the list would drift apart (A7). `forProfile()` replaces `standard()`.

**Files:**
- Modify: `src/Structure/DocumentStructurer.php`, `tests/Unit/Structure/DocumentStructurerTest.php`, `tests/Unit/Structure/RecordedDocumentsTest.php`

- [ ] **Step 1: Change the tests first**

In `tests/Unit/Structure/DocumentStructurerTest.php` and `tests/Unit/Structure/RecordedDocumentsTest.php` replace every `DocumentStructurer::standard()` by `DocumentStructurer::forProfile(Profile::standard())` and add the line `use PdfReader\Profile\Profile;` in the `use` block of each file (keep the imports in the order the file uses; the formatter does not sort them, so put it where it fits alphabetically).

```bash
cd /Users/Moritz/Sites/pdf-reader
grep -n 'DocumentStructurer::standard()' tests/Unit/Structure/*.php
```

Expected before the edit: 4 lines (2 in `DocumentStructurerTest.php`, 2 in `RecordedDocumentsTest.php`).

- [ ] **Step 2: Run the tests to verify they fail**

Run: `vendor/bin/phpunit tests/Unit/Structure/DocumentStructurerTest.php tests/Unit/Structure/RecordedDocumentsTest.php`
Expected: ERROR `Call to undefined method PdfReader\Structure\DocumentStructurer::forProfile()`.

- [ ] **Step 3: Change `DocumentStructurer`**

In `src/Structure/DocumentStructurer.php` replace the whole method `standard()` together with its docblock (the docblock moved to `Profile::standard()`) by:

```php
    public static function forProfile(Profile $profile): self
    {
        return new self($profile->stages);
    }
```

and add `use PdfReader\Profile\Profile;` to the `use` block. Keep everything else (the constructor, `structure()`, the class docblock) as it is.

- [ ] **Step 4: Run the tests to verify they pass**

Run: `composer test`
Expected: `OK`, the same number of tests as before this task plus none removed.

Run: `grep -rn 'standard()' src tests`
Expected: only `Profile::standard()` in `src/Profile/Profile.php`, `ProfileTest.php` and the two test files that now call `Profile::standard()`; no `DocumentStructurer::standard()` left.

- [ ] **Step 5: Run the whole check**

Run: `composer check && composer test:integration`
Expected: all pass. If the formatter wants changes, `composer fix:style` and keep them in this commit (the edited lines are new code).

- [ ] **Step 6: Commit**

```bash
git add src/Structure/DocumentStructurer.php tests/Unit/Structure
git commit -m "Refactor: build the DocumentStructurer from a Profile instead of a fixed chain"
```

### Task 4: Documentation and handover (done by the controller, not a subagent)

**Files:** Modify `docs/superpowers/specs/2026-11-29-pdf-reader-design.md`, `CLAUDE.md`, `README.md`

- [ ] **Step 1: Bring the spec in line with what was built**

In the spec:
- section "Heuristic plugins": the sentence on helpers marked `@internal` and the sentence that thresholds become constructor parameters get the addition "(moved to the alignment with the guidelines, because both change moved code)"; `Profile` gets the sentence "`withIdentity(name, version)` gives the same stages another identity; every change of the stages needs a new version because name and version are part of the cache key".
- architecture table: `TextReflower` moves from `Poppler\` to `Structure\`.

- [ ] **Step 2: Status and planned developments in `CLAUDE.md`**

Status paragraph: add the structure stages, `TextReflower` and `Profile` to the "Done" list and remove "structure and profile (with `TextReflower`)" from the next plans. In item 1 of the planned developments add: "stage thresholds as constructor parameters and `@internal` marks on the helper classes (both planned in the design, both change moved code)".

- [ ] **Step 3: Check and commit**

Run: `composer check && composer test:integration`
Expected: all pass.

```bash
git add docs CLAUDE.md README.md
git commit -m "Docs: record the structure step and the two items moved to the alignment"
```

- [ ] **Step 4: Finish the branch, push, report**

```bash
GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish structure-and-profile
git log --oneline | head -14
```

Then `git push` as its own command (standing permission of the user for this repository) and report. The next plan is the cache (`ParseCache`, `FileParseCache`, the key from PDF hash, profile name and version, and `FORMAT_VERSION`).

---

## Self-review against the spec

- **Spec step 4 (`Structure\` and `Profile`, `Profile::standard()`):** stages and helpers (Task 1), `Profile` with the ways to change it (Task 2), `DocumentStructurer` from a profile (Task 3).
- **Spec items moved on purpose:** `@internal` marks and threshold parameters (both change moved code; recorded in Task 4); `TextReflower` in `Structure\` instead of `Poppler\` (it needs `LineJoiner` and does not call poppler).
- **Consistency:** `Profile::standard()` lists the same 11 stages in the same order as the removed `DocumentStructurer::standard()` (the test pins the order); `withIdentity`, `withStageInsertedBefore`, `withStageInsertedAfter`, `withStageReplaced`, `withoutStage` are the names used in the tests and the class; `Profile::STANDARD_NAME` / `STANDARD_VERSION` back the test of name and version.
- **Not covered here:** the cache key itself (next plan; it will also hash the class names of the stages as a safety net against a forgotten version raise).
