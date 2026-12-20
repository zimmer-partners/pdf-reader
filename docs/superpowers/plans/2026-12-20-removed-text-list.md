# List of Removed Text (part 8b, plan 1) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every place that throws text away writes an entry (PDF page, text, reason) into a list that travels with the layout and the draft; the corpus word measure counts with that list instead of the fixed stage names, and shows the loss with a reason per reason. The reading does not change.

**Architecture:** A value object `RemovedText` and an enum `RemovalReason` (namespace `PdfReader\Completeness`, `@internal`); the class "removed rightly / loss with a reason" is a method of the reason. `PdfLayout::$removedTexts` is filled by `PopplerXmlLayoutReader`, `StructureDraft::fromLayout` copies it and three stages append to it (`withAddedRemovedTexts`). `TextReflower::reflowWithRemovedTexts()` returns the document of the plain path with its own entries (`ReflowedText`). The corpus worker reads the list duck-typed (`StateWords::removedTextsOf`), `StageTrace` gives each stage the entries it added, and `WordsJsonFormatter` puts the listed words back before it counts the lost ones.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, php-cs-fixer (`composer check`), poppler 26.10, the corpus tool `bin/corpus`.

**Spec:** `docs/superpowers/specs/2026-12-20-loss-report-design.md`, section 1 and section 4 point 1.

---

## Rules for every task

- Read `docs/coding-guidelines.md` before writing code (names after A1: a method name says what it does to which object; no unnamed numbers, A5; at most four parameters, A6; short methods). Commit messages `Prefix: imperative`, ending with the line `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.
- Test first: write the test, run it and see it fail, then implement.
- Every new class gets `@internal` in its class docblock (`tests/Unit/PublicApiTest.php` fails otherwise). New members of the public classes `PdfLayout` and `StructureDraft` get `@internal` in their docblock, as `$textFrames` has.
- The reading must not change: no line of `HtmlRenderer`, `MarkdownRenderer`, the stages' decisions or the block output changes. A task only records what is already removed.
- Run single tests with `vendor/bin/phpunit --filter <TestName>`; run `composer check` before each commit (style, PHPStan, all tests, file sizes). `composer fix:style` fixes style.
- Do not push, do not merge; the coordinator does that.
- The classes that the worker `bin/corpus-structure` loads from this checkout (`src/Completeness/WordSplitter.php`, `WordBag.php`, `WordDifference.php`, `SingleLetterPool.php`, `WordComparison.php`, `src/Corpus/StateWords.php`, `StageTrace.php`, the form classes, `WordsJsonFormatter.php`) run against **old git states**: they must not use a class of `src/` other than those the worker `require`s, and they read objects of a state duck-typed (`get_object_vars`, `property_exists`, `method_exists`). `RemovedText` and `RemovalReason` are **not** required by the worker: they are loaded from the state's own `src/` (a state without them never creates them).

## File structure

| File | Responsibility |
|---|---|
| `src/Completeness/RemovalReason.php` (new) | enum of the reasons, `isLoss()` |
| `src/Completeness/RemovedText.php` (new) | one entry: PDF page (1-based), text, reason |
| `src/Layout/PdfLayout.php` | new member `$removedTexts` |
| `src/Structure/StructureDraft.php` | new member `$removedTexts`, `withAddedRemovedTexts()` |
| `src/Layout/PopplerXmlLayoutReader.php` | entries for drawn twice, written twice, outside the page, tab cut by the edge, rotated, unreadably small |
| `src/Layout/DoubledText.php` | also returns the doubled texts it wrote once |
| `src/Structure/PageNumberRemover.php` | entries for page numbers, running headers and footers |
| `src/Structure/TableOfContentsDetector.php`, `src/Structure/DotLeaderLine.php` | entries for the page numbers of contents entries |
| `src/Structure/VectorFigureStage.php` | entries for the text of a graphic |
| `src/Structure/ReflowedText.php` (new), `src/Structure/TextReflower.php` | the plain path returns its entries |
| `src/Corpus/StateWords.php` | `removedTextsOf()`, `ofRemovedTexts()` |
| `src/Corpus/StageTrace.php` | the entries each stage added |
| `bin/corpus-structure` | passes the entries of reading and of the plain path |
| `src/Corpus/WordsJsonFormatter.php`, `WordScore.php`, `WordMeasureReport.php` | count with the list, show the loss with a reason |

---

### Task 0: Branch and baseline

- [ ] **Step 1:** `git flow feature start removed-text-list` (from `develop`, clean apart from the untracked `docs/session-notes/2026-12-19-mz-quality-review.md`, which stays untouched and uncommitted).
- [ ] **Step 2: baseline of HTML and Markdown.** For each of the four corpora render the current state into the scratchpad (`$S` = the session's scratchpad directory):

```bash
php tools/render-corpus.php . var/corpus "$S/before/library"
php tools/render-corpus.php . ../bs-docs/var/corpus "$S/before/bsdocs"
php tools/render-corpus.php . var/corpus-general "$S/before/general"
php tools/render-corpus.php . var/corpus-private "$S/before/private"
```

Read the head of `tools/render-corpus.php` first for its exact arguments; if it needs a manifest, pass the manifest of the corpus (`tests/Corpus/manifest.tsv`, `../bs-docs/tests/Corpus/manifest.tsv`, `tests/Corpus/general/manifest.tsv`, `docs/session-notes/2026-12-19-mz-quality-review/manifest.tsv`).

- [ ] **Step 3: baseline of the word measure.** Make sure the four stores have a snapshot of `develop` with words files (`php bin/corpus run develop develop` per corpus, with `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus` for bs-docs, `--corpus general` for the general corpus, `--manifest docs/session-notes/2026-12-19-mz-quality-review/manifest.tsv --store var/corpus-private` for the private samples), then save `php bin/corpus words develop` of each corpus to `$S/before/words-<corpus>.txt`. No commit.

---

### Task 1: `RemovalReason` and `RemovedText`

**Files:**
- Create: `src/Completeness/RemovalReason.php`, `src/Completeness/RemovedText.php`
- Test: `tests/Unit/Completeness/RemovedTextTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RemovedTextTest extends TestCase
{
    public function testKeepsPageTextAndReason(): void
    {
        $entry = new RemovedText(3, 'Seite 3', RemovalReason::PageNumber);

        self::assertSame(3, $entry->pdfPage);
        self::assertSame('Seite 3', $entry->text);
        self::assertSame(RemovalReason::PageNumber, $entry->reason);
    }

    public function testRefusesAPageBeforeTheFirst(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(0, 'x', RemovalReason::Rotated);
    }

    public function testRefusesAnEmptyText(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new RemovedText(1, " \n", RemovalReason::Rotated);
    }

    /** @return iterable<string, array{RemovalReason, bool}> */
    public static function reasons(): iterable
    {
        yield 'drawn twice' => [RemovalReason::DrawnTwice, false];
        yield 'written twice' => [RemovalReason::WrittenTwice, false];
        yield 'outside the page' => [RemovalReason::OutsideThePage, false];
        yield 'tab cut by the page edge' => [RemovalReason::TabCutByThePageEdge, false];
        yield 'rotated' => [RemovalReason::Rotated, true];
        yield 'unreadably small' => [RemovalReason::UnreadablySmall, true];
        yield 'page number' => [RemovalReason::PageNumber, false];
        yield 'running header or footer' => [RemovalReason::RunningHeaderOrFooter, false];
        yield 'contents page number' => [RemovalReason::ContentsPageNumber, false];
        yield 'text of a graphic' => [RemovalReason::TextOfAGraphic, true];
        yield 'document number under the title' => [RemovalReason::DocumentNumberUnderTheTitle, false];
    }

    #[DataProvider('reasons')]
    public function testTellsALossFromARightfulRemoval(RemovalReason $reason, bool $isLoss): void
    {
        self::assertSame($isLoss, $reason->isLoss());
    }

    public function testEveryReasonIsCovered(): void
    {
        self::assertCount(count(RemovalReason::cases()), iterator_to_array(self::reasons()));
    }
}
```

- [ ] **Step 2:** `vendor/bin/phpunit --filter RemovedTextTest` fails (classes missing).

- [ ] **Step 3: Implement**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * Why the reading left a text out. A reason is either a rightful removal (the text does not belong to the reading text:
 * page furniture, a second copy, text nobody sees) or a loss with a known reason (a reader misses the text; it is
 * dropped on purpose today because the library cannot read it well).
 *
 * @internal Part of the list of removed text, not part of the public API.
 */
enum RemovalReason: string
{
    /** A text drawn a second time on the same spot (a shadow, a heavier look): the second copy. */
    case DrawnTwice = 'drawn-twice';
    /** A text whose characters were written twice ("ZZwwiisscchheenn"), as it was drawn; the reading writes it once. */
    case WrittenTwice = 'written-twice';
    /** A text that lies outside the page. */
    case OutsideThePage = 'outside-the-page';
    /** A chapter tab at the outer edge of the page that the edge cuts off. */
    case TabCutByThePageEdge = 'tab-cut-by-the-page-edge';
    /** Rotated text (letters about one pixel wide). */
    case Rotated = 'rotated';
    /** Text of at most 5 px height. */
    case UnreadablySmall = 'unreadably-small';
    /** A page number. */
    case PageNumber = 'page-number';
    /** A running header or footer, with or without its page number. */
    case RunningHeaderOrFooter = 'running-header-or-footer';
    /** The page number behind an entry of a printed table of contents. */
    case ContentsPageNumber = 'contents-page-number';
    /** A label inside a detected graphic. */
    case TextOfAGraphic = 'text-of-a-graphic';
    /** The number of the document under its title on the first page of the plain text path ("23.5123.01"). */
    case DocumentNumberUnderTheTitle = 'document-number-under-the-title';

    /** Whether a reader misses the text (a loss with a reason) rather than the text not belonging to the reading. */
    public function isLoss(): bool
    {
        return match ($this) {
            self::Rotated, self::UnreadablySmall, self::TextOfAGraphic => true,
            default => false,
        };
    }
}
```

```php
<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * A text that the reading left out: on which PDF page (counted from 1), what, and why.
 *
 * @internal Part of the list of removed text, not part of the public API.
 */
final readonly class RemovedText
{
    /**
     * @throws \InvalidArgumentException when the page is before the first or the text is empty
     */
    public function __construct(public int $pdfPage, public string $text, public RemovalReason $reason)
    {
        if ($pdfPage < 1) {
            throw new \InvalidArgumentException(sprintf('A removed text stands on a page from 1 on, not on %d.', $pdfPage));
        }

        if (trim($text) === '') {
            throw new \InvalidArgumentException('A removed text has a text.');
        }
    }
}
```

- [ ] **Step 4:** the test passes; `composer check` green.
- [ ] **Step 5:** commit `Feat: add the entry and the reasons of the list of removed text`.

---

### Task 2: the layout and the draft carry the list

**Files:**
- Modify: `src/Layout/PdfLayout.php`, `src/Structure/StructureDraft.php`
- Test: `tests/Unit/Layout/PdfLayoutTest.php` (create if missing), `tests/Unit/Structure/StructureDraftTest.php` (create if missing)

- [ ] **Step 1: Write the failing tests**

```php
// PdfLayoutTest
public function testKeepsTheRemovedTextsThroughImagesAndVectorRegions(): void
{
    $removed = [new RemovedText(1, 'Seite 1', RemovalReason::PageNumber)];
    $layout = new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: $removed);

    self::assertSame($removed, $layout->withImages([])->withVectorRegions([])->removedTexts);
}

// StructureDraftTest
public function testTakesTheRemovedTextsOfTheLayout(): void
{
    $removed = [new RemovedText(1, 'gedreht', RemovalReason::Rotated)];
    $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: $removed));

    self::assertSame($removed, $draft->removedTexts);
}

public function testAddsRemovedTextsAfterThoseItHasAndKeepsThemThroughEveryChange(): void
{
    $first = new RemovedText(1, 'gedreht', RemovalReason::Rotated);
    $second = new RemovedText(2, '- 2 -', RemovalReason::PageNumber);
    $draft = StructureDraft::fromLayout(new PdfLayout([new LayoutPage(800.0, [], 600.0)], removedTexts: [$first]))
        ->withAddedRemovedTexts([$second])
        ->withItems([])
        ->withTitle('T')
        ->withLinesOfTextCellTables([])
        ->withLinesOfExplainingLists([])
        ->withLinesOfFootnotes([])
        ->withGraphicsWithoutText([]);

    self::assertSame([$first, $second], $draft->removedTexts);
}
```

Check the constructor of `LayoutPage` (`src/Layout/LayoutPage.php`) and adapt the calls if its parameters differ.

- [ ] **Step 2:** run them; they fail (unknown named parameter `removedTexts`).
- [ ] **Step 3: Implement.** `PdfLayout`: add the last constructor parameter `public array $removedTexts = []` with `@param list<RemovedText> $removedTexts the texts the reader left out, in reading order of the pages` and name it in the `@internal` note of the constructor ("... and $removedTexts expose @internal types"); pass it on in `withImages()` and `withVectorRegions()`. `StructureDraft`: add the last constructor parameter `public array $removedTexts = []` (same docblock style), pass it in `fromLayout()` (`$layout->removedTexts`) and in every `new self(...)` of the class; add

```php
    /**
     * @internal not covered by semantic versioning
     *
     * @param list<RemovedText> $removedTexts texts a stage left out, appended after those of the draft
     */
    public function withAddedRemovedTexts(array $removedTexts): self
    {
        return new self($this->items, $this->outline, $this->title, $this->pageCount, $this->images, $this->pageSizes, $this->vectorRegions, $this->graphicsWithoutText, $this->pageNumberingScheme, $this->textFrames, $this->columnRegions, $this->linesOfTextCellTables, $this->linesOfExplainingLists, $this->linesOfFootnotes, [...$this->removedTexts, ...$removedTexts]);
    }
```

Extend the class docblock of `StructureDraft` by one sentence: "The texts that the reader and the stages left out are listed with their reason (`RemovedText`); a stage that drops text adds its entries."
- [ ] **Step 4:** tests pass; `composer check` green.
- [ ] **Step 5:** commit `Feat: carry the list of removed text in the layout and the draft`.

---

### Task 3: the layout reader writes its entries

**Files:**
- Modify: `src/Layout/PopplerXmlLayoutReader.php` (`read`, `readDocument`, `readPageFragments`, `liesOutside`), `src/Layout/DoubledText.php` (`writeOnce`)
- Test: `tests/Unit/Layout/PopplerXmlLayoutReaderTest.php`, `tests/Unit/Layout/DoubledTextTest.php` (exists? `ls tests/Unit/Layout`)

What is recorded, per PDF page (`count($pages) + 1` in `readDocument` at the time the page is read):

| place | reason | text of the entry |
|---|---|---|
| `findLayerBelow` finds a layer below | `DrawnTwice` | `$fragment->text` of the second copy |
| `DoubledText::writeOnce` writes a chain once | `WrittenTwice` | the chain's raw texts joined, as drawn, whitespace runs to one space, trimmed |
| `liesOutside` because the fragment is off the page | `OutsideThePage` | `$fragment->text` |
| `liesOutside` because of `$isATabCutByTheRightEdge` | `TabCutByThePageEdge` | `$fragment->text` |
| `isRotated` | `Rotated` | `$fragment->text` |
| height `<= MAX_UNREADABLE_HEIGHT` | `UnreadablySmall` | `$fragment->text` |

The order of the checks stays as it is (outside, then rotated, then small), so a fragment gets the reason of the first check that leaves it out.

- [ ] **Step 1: Write the failing tests.** In `PopplerXmlLayoutReaderTest`, one test per row of the table, each with a minimal `pdf2xml` string in the style of the existing tests of that file (a `<page number="1" width="600" height="800">` with a `<fontspec>` and `<text>` elements), asserting `$layout->removedTexts` equals the expected list of `RemovedText`, e.g.

```php
public function testListsRotatedTextAsALossWithItsReason(): void
{
    $xml = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <pdf2xml>
        <page number="1" position="absolute" top="0" left="0" height="800" width="600">
        <fontspec id="0" size="10" family="Arial" color="#000000"/>
        <text top="100" left="50" width="200" height="12" font="0">Ein gewöhnlicher Satz.</text>
        <text top="300" left="50" width="1" height="12" font="0">Strasse</text>
        </page>
        </pdf2xml>
        XML;

    $layout = new PopplerXmlLayoutReader()->read($xml);

    self::assertEquals([new RemovedText(1, 'Strasse', RemovalReason::Rotated)], $layout->removedTexts);
}
```

plus: drawn twice (two identical `<text>` 1 px apart: one entry `DrawnTwice`), outside the page (`left="700"`), the cut tab (`left="560" width="60"` on a 600 wide page), unreadably small (`height="4"`), a second page whose entry carries `pdfPage` 2, a page with nothing left out (`[]`). For `WrittenTwice` use the doubled text of an existing `DoubledText` test (`ZZwwiisscchheennssuummmmee` in pieces) and assert one entry with the raw text of the chain. Copy the exact XML header of the existing tests in that file.

- [ ] **Step 2:** the tests fail.
- [ ] **Step 3: Implement.**
  - `DoubledText::writeOnce()` returns a third element: `list<string>` the texts as drawn of the chains it wrote once (the joined raw texts, whitespace runs replaced by one space, trimmed). Update its docblock `@return array{list<TextFragment>, list<string>, list<string>}` and the one caller.
  - Replace `liesOutside(): bool` by `reasonForLeavingOut(TextFragment $fragment, \DOMElement $page): ?RemovalReason` which returns `OutsideThePage`, `TabCutByThePageEdge`, `Rotated`, `UnreadablySmall` or null, keeping the checks and their order exactly (keep the docblocks of `liesOutside` and `isRotated`; `isRotated` stays a method of its own). A page without size still keeps everything except rotated and small fragments, as now.
  - `readPageFragments(\DOMElement $page, array &$fontSizes, int $pdfPage): array{PageFragments, list<RemovedText>}`; it records the entries of the table above. `readDocument` returns `array{list<PageFragments>, list<OutlineEntry>, list<RemovedText>}`; `readFragments` ignores the third element; `read()` passes it to `new PdfLayout(..., removedTexts: $removedTexts)`.
- [ ] **Step 4:** the new tests and all old tests pass; `composer check` green.
- [ ] **Step 5:** commit `Feat: list the text the layout reader leaves out`.

---

### Task 4: the stages write their entries

**Files:**
- Create: `src/Structure/RemovedFlowItem.php`, `tests/Unit/Structure/RemovedFlowItemTest.php`
- Modify: `src/Structure/PageNumberRemover.php` (`apply`), `src/Structure/TableOfContentsDetector.php` (`apply`, `blockOf`), `src/Structure/DotLeaderLine.php`, `src/Structure/VectorFigureStage.php` (`apply`)
- Test: `tests/Unit/Structure/PageNumberRemoverTest.php`, `TableOfContentsDetectorTest.php`, `DotLeaderLineTest.php` (create if missing), `VectorFigureStageTest.php`

The text of an entry for a flow item is the text the item holds: `$item->line?->text ?? $item->block?->readableText()`; an item without either text (or with blank text) gets no entry. The page is `$item->pageIndex + 1`. This is one definition, shared by the three stages: a new `@internal` class `src/Structure/RemovedFlowItem.php` with `public static function of(FlowItem $item, RemovalReason $reason): ?RemovedText`.

- [ ] **Step 1: Write the failing tests.**
  - `RemovedFlowItemTest`: a line item gives its line text and page `pageIndex + 1`; a block item gives `readableText()`; a blank line gives null.
  - `PageNumberRemoverTest`: take an existing test that removes a page number line and one that removes a running header; assert the result's `removedTexts` lists them in flow order with `PageNumber` (the branches `isOnlyMarks` and `isRunningPageNumber`) and `RunningHeaderOrFooter` (the branches `isRemovedWithItsMark` and the repeated line in the zone). A test that removes nothing asserts `[]`.
  - `DotLeaderLineTest`: `pageNumberOf('Einleitung ........ 12')` is `'12'`, `pageNumberOf('Einleitung')` is null.
  - `TableOfContentsDetectorTest`: take an existing test that builds a table of contents; assert one `ContentsPageNumber` entry per entry line, text the page number, page of its line.
  - `VectorFigureStageTest`: take an existing test where labels inside a graphic leave the flow (vector and raster-only); assert one `TextOfAGraphic` entry per removed item.
- [ ] **Step 2:** they fail.
- [ ] **Step 3: Implement.**
  - `RemovedFlowItem::of()` as described.
  - `PageNumberRemover::apply()`: collect an entry at each `continue` that drops an item: `isOnlyMarks` and `isRunningPageNumber` give `PageNumber`, `isRemovedWithItsMark` and the repeated zone line give `RunningHeaderOrFooter`; return `$draft->withItems($kept)->withAddedRemovedTexts($removed)`.
  - `DotLeaderLine::pageNumberOf(string $text): ?string`: the digits matched by the page part of `LEADER_AND_PAGE_PATTERN` (add a capture group around `\d{1,4}`; `isEntry` and `withoutLeaderAndPage` keep their results).
  - `TableOfContentsDetector`: for each run, every item of the run that `PrintedTableOfContents::isEntry()` accepts gives `new RemovedText($item->pageIndex + 1, $pageNumber, RemovalReason::ContentsPageNumber)` when `DotLeaderLine::pageNumberOf($item->line->text)` is not null; `apply` returns `$draft->withItems($items)->withAddedRemovedTexts($removed)`.
  - `VectorFigureStage::apply()`: for every position in `$removed`, in flow order, `RemovedFlowItem::of($items[$position], RemovalReason::TextOfAGraphic)`; add them with `withAddedRemovedTexts` on both return paths that apply a removal.
- [ ] **Step 4:** all tests pass; `composer check` green.
- [ ] **Step 5:** commit `Feat: list the text that page numbers, contents and graphics remove`.

---

### Task 5: the plain path lists its removals

**Files:**
- Create: `src/Structure/ReflowedText.php`
- Modify: `src/Structure/TextReflower.php`
- Test: `tests/Unit/Structure/TextReflowerTest.php`

`ReflowedText` (`@internal`, `final readonly`): `public Document $document`, `public array $removedTexts` (`list<RemovedText>`).

The PDF page of a line on the plain path is its position in the text of pdftotext split at form feeds, counted from 1, **including empty pages** (today `splitIntoPages` drops empty pages, so its list index is not the PDF page: keep a parallel list of the PDF page of every kept page).

| place | reason | text |
|---|---|---|
| `takeTitleFromTheFirstPage` blanks the number line | `DocumentNumberUnderTheTitle` | the number line (the title lines are kept in the document title: no entry) |
| `removePageNumbers` blanks a line | `PageNumber` | the line |
| `removeRunningHeadersAndFooters` blanks a line | `RunningHeaderOrFooter` | the line |

- [ ] **Step 1: Write the failing tests.**

```php
public function testListsThePageNumbersAndRunningLinesItRemovesOnTheirPdfPages(): void
{
    $page = static fn(int $number): string => "Bericht des Regierungsrates\nEin ganz gewöhnlicher Satz auf der Seite {$number}.\nSeite {$number}";
    // The second page is empty: the PDF pages of the others are 1, 3 and 4.
    $text = $page(1) . "\f\f" . $page(3) . "\f" . $page(4);

    $result = new TextReflower()->reflowWithRemovedTexts($text);

    self::assertEquals(new TextReflower()->reflow($text), $result->document);
    self::assertEquals([
        new RemovedText(1, 'Seite 1', RemovalReason::PageNumber),
        new RemovedText(3, 'Seite 3', RemovalReason::PageNumber),
        new RemovedText(4, 'Seite 4', RemovalReason::PageNumber),
        new RemovedText(1, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
        new RemovedText(3, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
        new RemovedText(4, 'Bericht des Regierungsrates', RemovalReason::RunningHeaderOrFooter),
    ], $result->removedTexts);
}
```

The expected order is the order of the removals (all page numbers first, then the running lines, each page by page); if the implementation records in another stable order, sort the expectation the same way and say so in the test name. Check that "Seite N" matches `Conventions::pageNumberPattern()` of the default conventions (read `src/Profile/Conventions.php`); if not, use the form it matches. Add a test for the document number under the title (take the existing title test of `TextReflowerTest` with "23.5123.01") asserting one `DocumentNumberUnderTheTitle` entry on page 1, and one asserting `[]` for a text without removals.

- [ ] **Step 2:** fail.
- [ ] **Step 3: Implement.** `reflowWithRemovedTexts(string $rawText): ReflowedText` does what `reflow` does today and collects the entries (the private methods return their entries beside their pages, e.g. `array{list<list<string>>, list<RemovedText>}`; no mutable state on the object). `reflow()` becomes `return $this->reflowWithRemovedTexts($rawText)->document;`. The document must stay identical: the existing `TextReflowerTest` cases are the guard.
- [ ] **Step 4:** green; `composer check` green.
- [ ] **Step 5:** commit `Feat: list the text the plain text path removes`.

---

### Task 6: the corpus worker reads the list

**Files:**
- Modify: `src/Corpus/StateWords.php`, `src/Corpus/StageTrace.php`, `bin/corpus-structure` (`writeWordsOf`, `statesOfTheLayoutPath`)
- Test: `tests/Unit/Corpus/StateWordsTest.php`, `tests/Unit/Corpus/StageTraceTest.php`

A **listed entry** in the corpus tool is the plain array `array{page: int, text: string, reason: string, isLoss: bool}` (the worker must not depend on `RemovedText` of the checkout).

- [ ] **Step 1: Write the failing tests.**
  - `StateWords::removedTextsOf(object $holder): ?array` returns null for an object without a property `removedTexts` (an old state), else the listed entries read duck-typed from `->pdfPage`, `->text`, `->reason->value` and `->reason->isLoss()` (test with anonymous objects, not with `RemovedText`, plus one test with a real `RemovedText` to show they agree). An entry whose fields have other types is skipped.
  - `StateWords::ofRemovedTexts(list<listed entry> $entries): WordBag` holds the words of the texts on their pages; a footnote placeholder `\u{E000}3\u{E001}` in a text is written as its number, as `ofLayout` writes line texts.
  - `StageTrace::run()`: when the draft has `removedTexts`, every trace entry has a key `removed` with the listed entries that its stage appended (compare the count before and after the stage; a stage that appends two gets those two, one that appends none gets `[]`). When the draft has no such property, the entries have no key `removed` (test with the existing anonymous drafts of `StageTraceTest`).
- [ ] **Step 2:** fail.
- [ ] **Step 3: Implement** both classes (keep them free of `src/` classes other than `PdfReader\Completeness\WordBag` and the others the worker requires). Update the `@return` shape of `StageTrace::run` (`removed?: list<...>`). In `bin/corpus-structure`:
  - `statesOfTheLayoutPath`: the `reading` state gets `'removed' => $entries` when `StateWords::removedTextsOf($layout)` is not null.
  - `writeWordsOf`, plain path: when the reflower has the method `reflowWithRemovedTexts`, call it and give the `end` state `'removed' => StateWords::removedTextsOf($result) ?? []` and use `$result->document`; else `reflow()` as today.
  - Do **not** add `require` lines for `RemovedText` or `RemovalReason`.
  - Update the docblock `@return` shapes of the two functions.
- [ ] **Step 4:** green; `composer check` green.
- [ ] **Step 5:** commit `Feat: hand the list of removed text to the word measure`.

---

### Task 7: the word measure counts with the list

**Files:**
- Modify: `src/Corpus/WordsJsonFormatter.php`, `src/Corpus/WordScore.php`, `src/Corpus/WordMeasureReport.php`
- Test: `tests/Unit/Corpus/WordsJsonFormatterTest.php`, `WordScoreTest.php`, `WordMeasureReportTest.php`

**The rule.** A state array may carry `removed` (Task 6). The document is **listed** when at least one state carries the key.

- Not listed: everything as today (`STAGES_THAT_REMOVE_ON_PURPOSE`), plus `'listed' => false` and `'lossWithReason' => {}` in the file.
- Listed, end to end: start with `$current = compare($source, $lastWords)` (keep `found`, `joined`, `split`, `surplus` of this plain comparison, as today). Put back the words of all rightful entries (`isLoss` false) of all states: `$next = compare($source, $lastWords ∪ rightful)`; if `$next->lost <= $current->lost` then `onPurpose = $current->lost - $next->lost` and `$current = $next`, else `onPurpose = 0`. Then for each loss reason that has entries, in the order of the reason strings (`strcmp`), put its words back on top of what was put back so far, and attribute the fall of `lost` to that reason the same way (a rise keeps the previous comparison and attributes 0). `lost` and the lost words by page are those of the last accepted comparison. So `found + joined + split + lost + onPurpose + sum(lossWithReason) = words` always holds.
- Listed, steps: each step compares the state before with its own state plus the words of all entries of that step: `lost` is what is still lost then; new keys `onPurpose` and `withReason` give the word totals (`WordBag::total()`) of the rightful and the loss entries of that step. Steps without entries have `0` in both.
- File keys added: `listed` (bool), `lossWithReason` (object reason => count, only reasons with a count above 0, sorted by reason).

- [ ] **Step 1: Write the failing tests** (`WordsJsonFormatterTest`, with hand-built `WordBag`s as the existing tests do):
  - a listed document whose layout dropped a page number ("7") and a rotated word ("Strasse"): `lost` 0, `onPurpose` 1, `lossWithReason` `{"rotated": 1}`, the `reading` step has `lost` 0, `onPurpose` 1, `withReason` 1;
  - the sum identity on that example and on one where putting a rightful word back would raise `lost` (a removed word that the document glued to its neighbour; copy the case of the existing test for that guard): there `onPurpose` is 0;
  - an unlisted document gives the same numbers as before this task (`listed` false, `lossWithReason` `{}`), so the existing tests stay unchanged;
  - a listed document where `PageNumberRemover` loses a word without an entry: that word is `lost` (the stage name gives nothing on purpose any more).
  `WordScoreTest`: reads `listed`, `lossWithReason` and the two new step keys; a file without them (old) reads as not listed with `[]` and steps without the keys. `worstStep` (or however the worst step is computed, see `WordScore` near `STAGES_THAT_REMOVE_ON_PURPOSE`) skips the named stages only when the document is not listed.
  `WordMeasureReportTest`: the table has a column `with reason` right after `on purpose` (sum of `lossWithReason`), the sums sum it, and below the sum rows a line `loss with a reason: <reason> <count>, ...` over all documents with numbers (reasons sorted, omitted when all are 0); `renderDocument` shows `loss with a reason` per reason and the two numbers per step; `renderComparison` lists a change of the with-reason total as it lists `on purpose`.
- [ ] **Step 2:** fail.
- [ ] **Step 3: Implement.** Update `NUMBER_COLUMNS_AFTER_THE_PATH` and `rightAlignedColumns` for the new column. Update the texts: the class docblock of `WordsJsonFormatter` (the listed rule; that for a listed state whose stages could not be traced only the reader's entries are known, so what the stages remove counts as lost), `LEGEND` (`on purpose`: text the library lists as removed rightly, for git states without the list the words `PageNumberRemover` removes; `with reason`: text the library lists as dropped with a known reason) and `KNOWN_BLUR` (the line about reading's on-purpose drops and the one about contents page numbers hold only for git states without the list).
- [ ] **Step 4:** green; `composer check` green.
- [ ] **Step 5:** commit `Feat: count the word measure with the list of removed text`.

---

### Task 8: proof on the four corpora, the rest by measure

- [ ] **Step 1: the reading is unchanged.** Commit everything, then per corpus `php bin/corpus run develop HEAD` with the options of Task 0: each reports 0 changed documents. The guardrail may only report falls of `lost`. Render HEAD as in Task 0 Step 2 into `$S/after/...` and `diff -r "$S/before/<corpus>" "$S/after/<corpus>"` for all four: no difference. (`render-corpus` also writes `.json` of the document: identical too.)
- [ ] **Step 2: the sum holds.** A short PHP script in the scratchpad over every `<id>.words.json` of the HEAD snapshot of the four corpora (find the snapshot directory in the store, `var/corpus/snapshots/...`): for each file with numbers, `found + joined + split + lost + onPurpose + sum(lossWithReason) == words`, and `listed` is true. Print the violations (expected none).
- [ ] **Step 3: the numbers.** `php bin/corpus words develop HEAD` and `php bin/corpus words HEAD` per corpus, saved to `$S/after/words-<corpus>.txt`. Check: `lost` at `reading` falls by about what is listed rightly there; the loss with a reason per reason is shown; the totals of lost words of develop and HEAD differ only by `onPurpose` and `with reason` moving words out of `lost`.
- [ ] **Step 4: the rest.** From the HEAD words files, sum the step `lost` per step name over each corpus. For every step that still loses words, read the largest documents with `php bin/corpus words HEAD --document <id>` (pages and lost words) beside `var/.../poppler/<id>/text.txt` and decide per cause:
  - the code drops the text on purpose (a branch that removes items or characters without an entry) → it gets an entry: test first, a reason of the existing enum when one fits, else a new case with `isLoss()` decided by the rule of the spec ("removed rightly" = text that does not belong to the reading text; "loss" = a reader misses it), its own commit `Feat: list the text that <place> removes`;
  - the text is lost by a fault (a stage drops text it should keep) → no entry; note it with document, page, words and the place in the code for the session note;
  - a blur of the measure (pieces matched differently between steps) → note it.
  Rerun Steps 1 to 3 after any new entry.
- [ ] **Step 5:** README section "Corpus tool": the paragraph on `words` names the list of removed text, the column `with reason` and the per-reason line, and that git states without the list keep the old rule. Commit `Docs: describe the list of removed text in the word measure`.

---

### Task 9: close

- [ ] **Step 1:** Fable review of the whole branch against the spec section 1 and this plan; fix the findings test first.
- [ ] **Step 2:** `composer check` green; rerun Task 8 Steps 1 and 2 if code changed.
- [ ] **Step 3:** `CLAUDE.md`: a status paragraph for plan 1 of part 8b (what is listed, the numbers per corpus before and after: lost, on purpose, with reason per reason; the faults found in Task 8 Step 4; reading unchanged on 8, 166, 65 and 5 documents). Session note `docs/session-notes/2026-12-20-part-8b-1-removed-text.md` with the numbers, the open points and the line to paste for plan 2. Commit `Docs: record the list of removed text`.
- [ ] **Step 4:** `git flow feature finish removed-text-list`, then `git push origin develop` as a call of its own.
