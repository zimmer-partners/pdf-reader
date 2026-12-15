# Schema 2.0, part 6a: inline spans Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Blocks and table cells carry plain text plus `InlineSpan`s (footnotes, links) instead of text with `FootnoteMarker` placeholders; the renderers read the spans; HTML and Markdown of both corpora stay byte-identical to release 3.1.0 (differences only where listed and reviewed).

**Architecture:** A new last step of `DocumentStructurer`, `InlineSpanBuilder` (the code of `LinkDetector` moves into it), turns each text into plain text and spans. A footnote marker becomes a zero-width span (`start == end`, `target` = the footnote number) at its place in the text. `InlineTokens` (renderer side, `@internal`) turns text and spans back into the `InlineToken` list that `InlineTextFormatter` and `MarkdownInlineFormatter` already format, so the output is the same by construction. Project references come from `Conventions` (`referencePattern`, `referenceUrlTemplate`), not from a renderer plugin. Schema version 2, `CacheKey::FORMAT_VERSION` 17.

**Tech Stack:** PHP 8.4, PHPUnit, PHPStan, php-cs-fixer (`composer check`); git flow (`feature/inline-spans` from `develop`).

Spec: `docs/superpowers/specs/2026-12-15-schema-2-design.md` (sections Data model, Pipeline, Renderers). Rules: `docs/coding-guidelines.md`, commit messages `Prefix: imperative`, test first. Decisions of this plan (the spec leaves them open):

- Offsets are in characters (code points), `end` exclusive. Footnote spans are zero-width and the text holds no digit for them.
- Only `footnote`, `url`, `email`, `doi`, `reference` spans are produced in 6a; `page`, `bold`, `italic` exist in the enum and are ignored by the renderers (6b, 6c fill them). Spans of one block never overlap.
- Headings and the titles of a table of contents get no spans: the markers are stripped from their text (the renderers print them as plain text today).
- `LinkDetector` is replaced by `InlineSpanBuilder` (namespace `PdfReader\Structure`, `@internal`). `InlineToken` and `InlineTokenKind` stay as renderer-internal tokens.
- `Conventions::$referencePattern` (`?string`, default null) and `$referenceUrlTemplate` (`?string`, contains `{number}`, replaced by `rawurlencode` of the match) are both set or both null. The business number pattern of the stages is a different thing and stays as it is. A second rule for a different URL form (bs-docs links a document number to `/read/…` and a business number to `/…`) is NOT solved here: record it as an open point for session 9.
- `ReferenceLinker`, its two test doubles and the renderer constructor parameter are deleted (public API removal, part of 4.0.0).
- Corpus proof tooling: `BlockLineFormatter` and `TableJsonFormatter` write `{^n}` from the spans, so the text snapshots stay comparable with 3.1.0; the new `tools/render-corpus.php` writes the HTML and Markdown of every recorded document for one git state.

---

## File structure

- Create `src/Document/InlineSpanKind.php`, `src/Document/InlineSpan.php`: the model.
- Modify `src/Document/TextBlock.php`, `src/Document/TableCell.php`, `src/Document/Document.php`: `spans`, schema 2.
- Modify `src/Profile/Conventions.php`: the two reference values.
- Create `src/Structure/InlineSpanBuilder.php` (replaces `src/Render/LinkDetector.php`).
- Modify `src/Structure/DocumentStructurer.php`, `src/PdfConverter.php`: run the builder.
- Create `src/Render/InlineTokens.php`; modify `InlineTextFormatter.php`, `MarkdownInlineFormatter.php`, `HtmlRenderer.php`, `MarkdownRenderer.php`; delete `LinkDetector.php`, `ReferenceLinker.php`.
- Modify `src/Cache/CacheKey.php` (17), `src/Corpus/BlockLineFormatter.php`, `src/Corpus/TableJsonFormatter.php`.
- Create `tools/render-corpus.php`.
- Tests: `tests/Unit/Document/InlineSpanTest.php`, `tests/Unit/Structure/InlineSpanBuilderTest.php` (from `tests/Unit/Render/LinkDetectorTest.php`), `tests/Unit/Render/InlineTokensTest.php`, plus the existing document, renderer, cache and public API tests that must follow.

---

### Task 1: Model, schema 2

**Files:** Create `src/Document/InlineSpanKind.php`, `src/Document/InlineSpan.php`, `tests/Unit/Document/InlineSpanTest.php`; modify `src/Document/TextBlock.php`, `src/Document/TableCell.php`, `src/Document/Document.php`, `src/Cache/CacheKey.php`, tests `tests/Unit/Document/*`, `tests/Unit/Cache/*`, `tests/Unit/PublicApiTest.php`.

- [ ] **Step 1: Branch.** `git flow feature start inline-spans`.

- [ ] **Step 2: Write the failing test** `tests/Unit/Document/InlineSpanTest.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class InlineSpanTest extends TestCase
{
    public function testSpanRoundTripsThroughArray(): void
    {
        $span = new InlineSpan(4, 9, InlineSpanKind::Url, 'https://www.bs.ch');

        self::assertSame(['start' => 4, 'end' => 9, 'kind' => 'url', 'target' => 'https://www.bs.ch'], $span->toArray());
        self::assertEquals($span, InlineSpan::fromArray($span->toArray()));
    }

    public function testUnknownKindAndBrokenRangeAreRefused(): void
    {
        self::assertNull(InlineSpan::fromArray(['start' => 0, 'end' => 1, 'kind' => 'sparkle', 'target' => null]));
        self::assertNull(InlineSpan::fromArray(['start' => 5, 'end' => 2, 'kind' => 'url', 'target' => 'x']));
        self::assertNull(InlineSpan::fromArray(['start' => -1, 'end' => 2, 'kind' => 'url', 'target' => 'x']));
    }

    public function testParagraphKeepsItsSpansInTheRawData(): void
    {
        $block = TextBlock::paragraph('Satz weiter', [new InlineSpan(4, 4, InlineSpanKind::Footnote, '3')]);
        $data = $block->toArray();

        self::assertSame([['start' => 4, 'end' => 4, 'kind' => 'footnote', 'target' => '3']], $data['spans']);
        self::assertEquals($block, TextBlock::fromArray($data));
    }

    public function testSpansBeyondTheTextOrOverlappingAreRefused(): void
    {
        $outside = ['kind' => 'paragraph', 'text' => 'abc', 'spans' => [['start' => 1, 'end' => 9, 'kind' => 'url', 'target' => 'x']]];
        $overlap = ['kind' => 'paragraph', 'text' => 'abcdef', 'spans' => [
            ['start' => 0, 'end' => 4, 'kind' => 'url', 'target' => 'x'],
            ['start' => 2, 'end' => 5, 'kind' => 'url', 'target' => 'y'],
        ]];

        self::assertNull(TextBlock::fromArray($outside));
        self::assertNull(TextBlock::fromArray($overlap));
    }

    public function testTableCellKeepsItsSpans(): void
    {
        $cell = new TableCell('Total 5', spans: [new InlineSpan(7, 7, InlineSpanKind::Footnote, '1')]);

        self::assertEquals($cell, TableCell::fromArray($cell->toArray()));
    }

    public function testDocumentOfSchemaOneIsRefused(): void
    {
        self::assertSame(2, Document::SCHEMA_VERSION);
        self::assertNull(Document::fromArray(['schemaVersion' => 1, 'title' => null, 'blocks' => []]));
    }
}
```

- [ ] **Step 3: Run it, expect FAIL** (`vendor/bin/phpunit tests/Unit/Document/InlineSpanTest.php`: classes missing).

- [ ] **Step 4: Implement.**

`src/Document/InlineSpanKind.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * What a piece of a text is. Only the first five are produced today; a renderer ignores every kind it does not know.
 */
enum InlineSpanKind: string
{
    case Footnote = 'footnote';
    case Url = 'url';
    case Email = 'email';
    case Doi = 'doi';
    case Reference = 'reference';
    case Page = 'page';
    case Bold = 'bold';
    case Italic = 'italic';

    /** A kind that a renderer turns into a link. */
    public function isLink(): bool
    {
        return $this === self::Url || $this === self::Email || $this === self::Doi || $this === self::Reference;
    }
}
```

`src/Document/InlineSpan.php`: `final readonly class InlineSpan` with `public function __construct(public int $start, public int $end, public InlineSpanKind $kind, public ?string $target = null)`; constructor throws `InvalidArgumentException` when `start < 0 || end < start`; `toArray(): array{start:int,end:int,kind:string,target:?string}`; `static fromArray(array $data): ?self` (returns null for non-int start/end, unknown kind via `InlineSpanKind::tryFrom`, `target` neither string nor null, or a broken range). Add a static helper used by TextBlock and TableCell:

```php
    /**
     * @param list<self> $spans
     */
    public static function areValidFor(string $text, array $spans): bool
    {
        $length = mb_strlen($text);
        $previousEnd = 0;

        foreach ($spans as $span) {
            if ($span->start < $previousEnd || $span->end > $length) {
                return false;
            }
            $previousEnd = $span->end;
        }

        return true;
    }

    /**
     * @param mixed $data the `spans` entry of raw data
     *
     * @return list<self>|null null when it is not a list of valid spans for the text
     */
    public static function listFromArray(mixed $data, string $text): ?array
    {
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }

        $spans = [];
        foreach ($data as $spanData) {
            $span = is_array($spanData) ? self::fromArray($spanData) : null;

            if ($span === null) {
                return null;
            }
            $spans[] = $span;
        }

        return self::areValidFor($text, $spans) ? $spans : null;
    }
```

(`start < previousEnd` means spans are sorted and never overlap; zero-width spans at the same offset are allowed: `previousEnd` equals start.)

`TextBlock`: add the constructor parameter `public array $spans = []` (`@param list<InlineSpan> $spans`, after `quoted`; docblock: "plain text without markers; the footnotes and links of the text"). Add `spans` as an optional last parameter to `paragraph()`, `heading()` is NOT given spans (always `[]`), `listItem()` and `footnote()`. `asQuote()` passes `$this->spans`. `toArray()` writes `'spans'` for every kind except tables and hints: `array_map(static fn(InlineSpan $span): array => $span->toArray(), $this->spans)` (heading and table of contents too, they are `[]`). `fromArray()`: `$spans = InlineSpan::listFromArray($data['spans'] ?? null, $data['text'])` (for kinds table, figure-hint and graphic-hint skip it, they have no text), return null when it is null, pass to the factories (headings and table of contents: refuse non-empty spans). Update the class docblock (no FootnoteMarker placeholders any more: "plain text; footnotes and links are spans"). `readableText()` stays.

`TableCell`: constructor parameter `public array $spans = []` after `indent` (validated with `InlineSpan::areValidFor`, throw `InvalidArgumentException` otherwise; the text is changed by `SymbolFontCharacters::remove` first, so validate against `$this->text`: if symbol characters were removed and spans no longer fit, throw as well; the builder runs after the factories so this does not occur in the pipeline). `toArray()`/`fromArray()` carry `spans`. Update docblock and the `@return` shape.

`Document::SCHEMA_VERSION = 2`. `CacheKey::FORMAT_VERSION = 17`.

- [ ] **Step 5: Fix the tests that follow** (`vendor/bin/phpunit --testsuite unit tests/Unit/Document tests/Unit/Cache tests/Unit/Render/JsonRendererTest.php`): schema version literals, `toArray` expectations (new `spans` keys), cache key version. Add `'PdfReader\Document\InlineSpan'` and `'PdfReader\Document\InlineSpanKind'` to `PUBLIC_TYPES` in `tests/Unit/PublicApiTest.php`.

- [ ] **Step 6: Run** `vendor/bin/phpunit --testsuite unit`: renderer tests may still fail (they do not use spans yet; leave them for Task 5). Expect only Render and builder related failures; list them in the commit message body.

- [ ] **Step 7: Commit** `Feat: add inline spans to the document model (schema 2)`.

---

### Task 2: Conventions for references

**Files:** Modify `src/Profile/Conventions.php`; test `tests/Unit/Profile/ConventionsTest.php`.

- [ ] **Step 1: Failing tests** (add to the existing test class):

```php
    public function testReferenceNeedsPatternAndTemplateTogether(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Conventions(referencePattern: '\d{2}\.\d{4}\.\d{2}');
    }

    public function testReferenceTemplateNeedsThePlaceholder(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Conventions(referencePattern: '\d{2}\.\d{4}\.\d{2}', referenceUrlTemplate: '/read');
    }

    public function testReferencePatternMustCompileAndStayInsideItsGroup(): void
    {
        foreach (['(unbalanced', 'a)|(b', '(?<web>x)', '(a)\1'] as $pattern) {
            try {
                new Conventions(referencePattern: $pattern, referenceUrlTemplate: '/{number}');
                self::fail('accepted: ' . $pattern);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testFingerprintOfTheDefaultsIsUnchangedByTheReferenceValues(): void
    {
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(referencePattern: '\d{4}', referenceUrlTemplate: '/{number}'))->fingerprint());
        self::assertSame('<value recorded before the change>', (new Conventions())->fingerprint());
    }
```

(Record the current default fingerprint with `php -r 'require "vendor/autoload.php"; echo (new PdfReader\Profile\Conventions())->fingerprint();'` BEFORE changing the class, and put it into the last assertion.)

- [ ] **Step 2: Run, expect FAIL.**

- [ ] **Step 3: Implement.** Two new constructor parameters at the END of the list: `public ?string $referencePattern = null`, `public ?string $referenceUrlTemplate = null` (docblock: "a project reference in the text, for example a business number that links to its page; the pattern is written like the business number pattern, the template is a URL with `{number}`"). Check: both null or both set; if set the pattern passes the same four tests as the business number pattern (non-empty, `isBalanced`, `!reachesOutside`, compiles with `/(?:…)/u`) and additionally does not name a group `marker|web|doiReference|doi|email|reference` (`preg_match('/\(\?(?:P?<|\')(?:marker|web|doiReference|doi|email|reference)[>\']/', …)`), and the template contains `{number}` and is valid UTF-8. Extract the shared pattern checks of `businessNumberPattern` into a private `isUsablePattern()` instead of copying. In `fingerprint()`: `unset` both values while they are null (same rule as `pageNumberDashes`).

- [ ] **Step 4: Run, expect PASS.** `composer check:style && composer check:analyse` on the file.
- [ ] **Step 5: Commit** `Feat: add reference pattern and URL template to the conventions`.

---

### Task 3: InlineSpanBuilder (replaces LinkDetector)

**Files:** Create `src/Structure/InlineSpanBuilder.php`, `tests/Unit/Structure/InlineSpanBuilderTest.php`; delete `src/Render/LinkDetector.php`, `tests/Unit/Render/LinkDetectorTest.php` (its cases move to the new test).

Interface (use exactly these names, later tasks depend on them):

```php
/** @internal */
final readonly class InlineSpanBuilder
{
    public function __construct(private Conventions $conventions = new Conventions());

    /** @return array{string, list<InlineSpan>} the plain text and its spans */
    public function split(string $text): array;

    public function document(Document $document): Document;   // every block and the entries of a table of contents
    public function block(TextBlock $block): TextBlock;
    public function cell(TableCell $cell): TableCell;
}
```

- [ ] **Step 1: Write the failing test.** Port every case of `tests/Unit/Render/LinkDetectorTest.php` to `split()`: where the old test expected tokens, expect text and spans. Read the old test first and keep each case (web address without the full stop, `www.` gets `https://`, closing parenthesis, doi with prefix `doi: ` staying plain, e-mail, address before a marker, reference alternative last, invalid UTF-8, lone placeholder characters). The anchor cases:

```php
    public function testFootnoteMarkerBecomesAZeroWidthSpan(): void
    {
        $builder = new InlineSpanBuilder();

        self::assertEquals(
            ['Ein Satz weiter', [new InlineSpan(7, 7, InlineSpanKind::Footnote, '12')]],
            $builder->split('Ein Satz' . FootnoteMarker::encode(12) . ' weiter'),
        );
    }
```

Wait: that text puts the marker after `Ein Satz` (offset 8): write the expectation with offset 8. Further cases: a link span covers exactly the shown text (`'Siehe https://www.bs.ch/x.'` → text unchanged, `Url` span 6..24 with target the address, the full stop outside); offsets count characters (`'Grüße https://a.ch'` → start 6); `'doi: 10.1000/x'` → `Doi` span over `10.1000/x` only with target `https://doi.org/10.1000/x`; an e-mail target `mailto:…`; with `new Conventions(referencePattern: '\d{2}\.\d{4}\.\d{2}', referenceUrlTemplate: '/read/{number}')` the text `'siehe 23.5123.01.'` gets a `Reference` span with target `/read/23.5123.01` (rawurlencode applies); invalid UTF-8 (`"a\xFF b"` with a marker) → text without marker, no spans; `block()` of a heading returns the text without markers and `[]` spans; `block()` of a table of contents strips the markers of its title and of the entry titles; `cell()` keeps indent, alignment, bold and italic and adds spans; `document()` leaves tables' `rows` structure and applies `cell()`.

- [ ] **Step 2: Run, expect FAIL.**

- [ ] **Step 3: Implement.** Move the pattern code of `LinkDetector` (FIXED_ALTERNATIVES, TRAILING_PUNCTUATION, `withoutTrailingPunctuation`) and change the output. Algorithm of `split()`:

```php
    public function split(string $text): array
    {
        $matchCount = preg_match_all($this->pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        // Invalid UTF-8 or a hit resource limit: the text stays plain, without markers.
        if ($matchCount === false) {
            return [FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text)), []];
        }

        $plain = '';
        $spans = [];
        $position = 0;       // byte position in $text
        $length = 0;         // characters in $plain so far

        foreach ($matches as $match) {
            [$matched, $offset] = $match[0];
            $gap = FootnoteMarker::withoutLoneCharacters(substr($text, $position, $offset - $position));
            $plain .= $gap;
            $length += mb_strlen($gap);
            // ... one branch per kind, appending the shown text to $plain and one InlineSpan at ($length, $length + mb_strlen(shown))
            $position = $offset + strlen((string) $matched);
        }

        $rest = FootnoteMarker::withoutLoneCharacters(substr($text, $position));

        return [$plain . $rest, $spans];
    }
```

Per kind (same decisions as the old `buildTokensOfMatch`): marker → no text, `new InlineSpan($length, $length, Footnote, (string) (int) $number)`; web → shown = address without trailing punctuation, target `https://` added for `www.`, the rest punctuation is appended as plain; doi → prefix plain, doi shown, rest plain; e-mail → `mailto:` target; reference → target = `str_replace('{number}', rawurlencode($reference), $template)`. Build the combined pattern in the constructor like `buildTokenPattern` did (reference alternative last, flags `iu`). Because `preg_match_all` is run once per text, a compile failure cannot occur (Conventions validated it).

`block()`: heading and table of contents → `FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text))` as text, `[]` spans, entries get the same cleaning of their `title` (rebuild `TocEntry`; look at `TocEntry` for its constructor); list item, paragraph, footnote → `split()`; keep every other property (`level`, `anchor`, `marker`, `number`, `count`, `quoted`, `entries`, `rows`) — add a private `withTextAndSpans(TextBlock, string, array)` that calls the constructor with all properties. Tables: `rows` mapped through `cell()`; figure and graphic hints unchanged. `cell()` builds `new TableCell($text, $cell->alignment, $cell->bold, $cell->italic, $cell->indent, $spans)`. `document()` returns `new Document($document->title, array_map($this->block(...), $document->blocks))`. The title of the document: leave as is (markers stripped? `TitleExtractor` already strips; verify with `grep FootnoteMarker src/Structure/TitleExtractor.php`; if it does not, strip in `document()`).

- [ ] **Step 4: Run, expect PASS** (`vendor/bin/phpunit tests/Unit/Structure/InlineSpanBuilderTest.php`).
- [ ] **Step 5:** `git rm src/Render/LinkDetector.php tests/Unit/Render/LinkDetectorTest.php` is done in Task 5 (the renderers still use it until then); in this task only add the builder.
- [ ] **Step 6: Commit** `Feat: add InlineSpanBuilder that turns text with markers into plain text and spans`.

---

### Task 4: Run the builder at the end of both pipelines

**Files:** Modify `src/Structure/DocumentStructurer.php`, `src/PdfConverter.php`; tests `tests/Unit/Structure/DocumentStructurerTest.php`, `tests/Unit/PdfConverterTest.php`.

- [ ] **Step 1: Failing tests.** In `DocumentStructurerTest`: structure a layout whose text holds a marker and a web address (reuse the helper the existing tests use to build a layout; read the file first) and assert the paragraph has no `\x{E000}` and has a `footnote` and a `url` span. In `PdfConverterTest`: the plain text path (`TextReflower`) result of a text with `https://www.bs.ch` has a `Url` span.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** `DocumentStructurer::__construct(array $stages, ?InlineSpanBuilder $spanBuilder = null)` with `$this->spanBuilder = $spanBuilder ?? new InlineSpanBuilder()`; `forProfile()` passes `new InlineSpanBuilder($profile->conventions)`; `structure()` returns `$this->spanBuilder->document(new Document($draft->title, $blocks))`. `PdfConverter`: keep a `private readonly InlineSpanBuilder $spanBuilder = new InlineSpanBuilder($profile->conventions)` built in the constructor and apply it to the result of `$this->reflower->reflow($rawText)` (the structured path is covered by the structurer).
- [ ] **Step 4: Run** the two test files, expect PASS. **Step 5: Commit** `Feat: build the inline spans at the end of the pipeline`.

---

### Task 5: Renderers read the spans

**Files:** Create `src/Render/InlineTokens.php`, `tests/Unit/Render/InlineTokensTest.php`; modify `InlineTextFormatter.php`, `MarkdownInlineFormatter.php`, `HtmlRenderer.php`, `MarkdownRenderer.php`; delete `LinkDetector.php`, `ReferenceLinker.php`, `tests/Support/DocumentNumberReferenceLinker.php`, `tests/Support/InvalidPatternReferenceLinker.php`, `tests/Unit/Render/LinkDetectorTest.php`, `tests/Unit/Render/DocumentNumberReferenceLinkerTest.php`; update `tests/Unit/PublicApiTest.php` (remove `ReferenceLinker`), README line 207 and every README paragraph about `ReferenceLinker` (grep it; describe `Conventions::$referencePattern`/`$referenceUrlTemplate` instead).

- [ ] **Step 1: Failing test** `tests/Unit/Render/InlineTokensTest.php`:

```php
    public function testGapsAndSpansBecomeTokens(): void
    {
        $text = 'Siehe https://www.bs.ch. Ende';
        $spans = [new InlineSpan(6, 23, InlineSpanKind::Url, 'https://www.bs.ch'), new InlineSpan(29, 29, InlineSpanKind::Footnote, '2')];

        $tokens = InlineTokens::of($text, $spans);

        self::assertSame(
            [InlineTokenKind::PlainText, InlineTokenKind::Link, InlineTokenKind::PlainText, InlineTokenKind::FootnoteReference],
            array_map(static fn(InlineToken $token): InlineTokenKind => $token->kind, $tokens),
        );
        self::assertSame('Siehe ', $tokens[0]->text);
        self::assertSame('https://www.bs.ch', $tokens[1]->text);
        self::assertSame('https://www.bs.ch', $tokens[1]->target);
        self::assertSame('. Ende', $tokens[2]->text);
        self::assertSame(2, $tokens[3]->footnoteNumber);
    }

    public function testKindsWithoutRenderingAreIgnoredAndOffsetsCountCharacters(): void
    {
        $tokens = InlineTokens::of('Grüße fett www.bs.ch', [new InlineSpan(6, 10, InlineSpanKind::Bold), new InlineSpan(11, 20, InlineSpanKind::Url, 'https://www.bs.ch')]);

        self::assertSame('Grüße fett ', $tokens[0]->text);
        self::assertSame('www.bs.ch', $tokens[1]->text);
    }

    public function testTextWithoutSpansIsOnePlainTokenAndEmptyTextHasNone(): void
    {
        self::assertCount(1, InlineTokens::of("a\xFF", []));
        self::assertSame([], InlineTokens::of('', []));
    }
```

(Fix the offsets to match the strings when writing the real test; compute them with `mb_strpos`.)

- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement** `InlineTokens` (`@internal`, final class, static `of(string $text, array $spans): list<InlineToken>`): walk the spans in order with a character position; for a link kind emit the gap before as `InlineToken::plain` (skip empty gaps), then `InlineToken::link((string) $span->target, mb_substr($text, $span->start, $span->end - $span->start))`; for `Footnote` emit `InlineToken::footnote((int) $span->target)`; any other kind: emit nothing, do not move the position (its text stays inside the next gap); after the last span emit the rest as plain. With no spans return `[InlineToken::plain($text)]` for a non-empty text (no `mb_substr`, so invalid UTF-8 is safe).

`InlineTextFormatter`: constructor `(string $classPrefix, array $footnoteLabels = [])` (the reference linker and `LinkDetector` go); `format(string $text, array $spans)` iterates `InlineTokens::of($text, $spans)` with the same `match`. `MarkdownInlineFormatter`: constructor `(array $footnoteNumbers)`; `format(string $text, array $spans)`: tokens from `InlineTokens::of($text, $spans)`, and each plain token has its line endings normalised (`str_replace(["\r\n", "\r"], "\n", …)`) before escaping (the old code normalised the whole text first; the tokens are the same). Everything else in both classes stays (the previous/next token rules of `formatPlainText`).

`HtmlRenderer`: remove the `ReferenceLinker` constructor parameter and the validation line `new InlineTextFormatter('', $referenceLinker)`; every `$formatter->format($x->text)` becomes `$formatter->format($x->text, $x->spans)` (paragraph, list item content, footnote text, cell content). Headings and table of contents titles stay `Html::escape($block->text)` (spans are empty there). `MarkdownRenderer`: remove the parameter and `LinkDetector`, formatters built without it, every `format(...)` call passes the spans; `buildPlainHeadingText` keeps stripping markers (harmless, text has none now; remove the `FootnoteMarker` use only if nothing else in the file needs it, keep `MarkdownRenderer` output identical).

Existing renderer tests build `TextBlock::paragraph('… https://… …')` with link detection by the renderer: change them to build the block through `(new InlineSpanBuilder())->block(...)` (add a helper `tests/Support/Spans.php`: `Spans::of(TextBlock $block, ?Conventions $conventions = null): TextBlock`, and for documents `Spans::document(array $blocks): Document`). Tests that used `DocumentNumberReferenceLinker` use `new Conventions(referencePattern: '(?<![\w./-])\d{2}\.\d{4}\.\d{2}(?![\w/-]|\.\d)', referenceUrlTemplate: '/read/{number}')`; the business number form of that linker has no test any more (record in the commit message). `InlineTextFormatterTest` and `MarkdownInlineFormatterTest` format through a helper that calls `InlineSpanBuilder::split()` and then `format($text, $spans)`.

- [ ] **Step 4: Run** `vendor/bin/phpunit --testsuite unit` until green; `composer check` green (PHPStan baseline: do not add entries, fix the findings).
- [ ] **Step 5: Commit** (two commits are fine): `Feat: render inline spans instead of detecting links` and `Refactor: remove the ReferenceLinker plugin`.

---

### Task 6: Corpus tools for the proof

**Files:** Modify `src/Corpus/BlockLineFormatter.php`, `src/Corpus/TableJsonFormatter.php`; create `tools/render-corpus.php`; tests `tests/Unit/Corpus/BlockLineFormatterTest.php`, `tests/Unit/Corpus/TableJsonFormatterTest.php` (extend).

- [ ] **Step 1: Failing tests:** a paragraph with plain text `Ein Satz weiter` and a footnote span at 8 formats as `[PARAGRAPH] Ein Satz{^12} weiter` (the same line as the text with the marker gave before); a table cell with a span likewise in both formatters; blocks of an old state (an object without `spans`, build a stub class in the test or use `TextBlock` with `[]`) still work. `property_exists($block, 'spans')` guards states before this release, as the class docblock demands.
- [ ] **Step 2: Run, expect FAIL.**
- [ ] **Step 3: Implement.** In both formatters a private static `withMarkers(string $text, array $spans): string` inserts `{^<target>}` at the character offset of every `footnote` span (walk the spans from the last to the first with `mb_substr`), then the old collapse of white space. `BlockLineFormatter::line()` must not use `readableText()` for tables any more; join the cell texts with markers itself (`' '` like `readableText`). The old regex on `\x{E000}` stays for states before this release (their text still holds placeholders).
- [ ] **Step 4: `tools/render-corpus.php`** (php-cs-fixer and PHPStan cover `tools`; keep it clean): usage `php tools/render-corpus.php <source root> <corpus directory> <output directory>`. It autoloads `PdfReader\` from `<source root>/src` like `bin/corpus-structure` (copy that autoloader and the reading part: layout with `readRecordedRules`, images, svg regions), uses `CorpusStore` from THIS checkout (`require` it like the worker does), builds the standard profile and the document, and writes `<id>.html` and `<id>.md`. The renderers are built per state: if `interface_exists('PdfReader\Render\ReferenceLinker')` (a state before this release) pass an anonymous linker class with the pattern `(?<![\w./-])\d{2}\.\d{4}\.\d{2}(?![\w/-]|\.\d)` and target `'/read/' . rawurlencode($reference)` to `new HtmlRenderer(...)` and `new MarkdownRenderer(...)` (look at the constructor parameter names); a newer state gets `Profile::standard()` built with `new Conventions(referencePattern: <same pattern>, referenceUrlTemplate: '/read/{number}')` (check how `Profile::standard()` takes conventions). A failing document writes `FAILED: <class>: <message>` into its html file. Read `bin/corpus-structure` for the exact reading code; do not reimplement anything beyond it.
- [ ] **Step 5: Run** `composer check`. **Step 6: Commit** `Feat: write the markers of the spans in the corpus snapshots` and `Feat: add the render proof tool for the corpus`.

---

### Task 7: Proof against 3.1.0

No code unless a difference is a bug. Commands (scratch directory = the scratchpad of the session, `$S`):

- [ ] **Step 1: Text snapshots.** `php bin/corpus run 3.1.0 HEAD` then `php bin/corpus diff 3.1.0 HEAD` for the library corpus and with `--manifest ../bs-docs/tests/Corpus/manifest.tsv --store ../bs-docs/var/corpus` for bs-docs. Expect: unchanged on all 8 and 166 documents; also `cmp` of the `*.tables.json` of both snapshots (`var/corpus/snapshots/3.1.0` and `HEAD`, both stores) and of the `*.txt` files (list levels). Every difference is a finding: look at the page, decide bug or improvement.
- [ ] **Step 2: HTML and Markdown.** `git archive 3.1.0 src | tar -x -C $S/old` (a directory with `src/`), then for each store: `php tools/render-corpus.php $S/old <store> $S/out-old` and `php tools/render-corpus.php . <store> $S/out-new`, `diff -rq $S/out-old $S/out-new`. Expected differences, to be reviewed one by one by an Opus subagent reading the diff beside the PDF page where needed: (a) none at all, or (b) table analyses of the renderer (`isCellOfAmounts`, `labelColumn`, `isRunningText`) now see cell text without marker characters, so a row-header decision can change; each of those is judged by what the table means (CLAUDE.md rule: correctness is the measure). Anything else is a bug: fix with a test.
- [ ] **Step 3:** reference linker proof: grep the `out-new` html for `href="/read/` and compare the count with `out-old`.
- [ ] **Step 4: Write the result** (counts of differing documents, kinds of differences) into the commit message of Task 8 and into the session note.

---

### Task 8: Finish

- [ ] **Step 1:** README: a short section "Schema 2 (unreleased, part 6a)" under the upgrade notes listing: `Document::SCHEMA_VERSION` 2, `spans`, plain text without markers, links built in the pipeline (a hand-built `Document` has no links until `InlineSpanBuilder` is applied; renderers do not detect links), `ReferenceLinker` removed in favour of `Conventions::$referencePattern`/`$referenceUrlTemplate`, `FootnoteMarker` stays public for stage authors. The full "Upgrading from 3.1.0" comes in session 8.
- [ ] **Step 2:** Update `CLAUDE.md` status (a paragraph "Part 6a (inline spans) is done on `feature/inline-spans` (date; plan …)" with figures and open points: the second reference form for bs-docs, emphasis spans only from 6c), the session note `docs/session-notes/2026-12-15-schema-2.md` (state, next: session 3 = plan 6b) and the spec if a decision changed (zero-width footnote spans, `LinkDetector` replaced).
- [ ] **Step 3:** `composer check` green. An Opus review subagent reads `git diff develop...HEAD` and the proof output (rules: no behaviour change in the renderers, no `FootnoteMarker` character reaching a renderer, spans valid). Fix findings.
- [ ] **Step 4:** `git flow feature finish inline-spans` as a call of its own (the auto mode classifier blocks it inside longer commands). No push without an explicit yes.
