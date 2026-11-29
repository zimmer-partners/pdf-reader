# Markdown Renderer and LinkDetector Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Extract the link and footnote-marker detection of `InlineTextFormatter` into a shared `LinkDetector`, then add `MarkdownRenderer` (GitHub Flavored Markdown with footnotes) as the third output plugin next to `JsonRenderer` and `HtmlRenderer`.

**Architecture:** `LinkDetector` splits a block text into `InlineToken`s (plain text, footnote marker, link) with the one combined pattern that `InlineTextFormatter` has today; `InlineTextFormatter` (HTML) becomes a thin writer of those tokens, and a new `MarkdownInlineFormatter` writes them as Markdown. The HTML output must stay byte-identical (proved on the corpus). `MarkdownRenderer` walks the blocks like `HtmlRenderer` does, with its own private helpers (a shared block walker is planned development 8, not part of this plan).

**Tech Stack:** PHP ^8.4, PHPUnit ^13.4, PHP-CS-Fixer `@PER-CS`, PHPStan level 8 with the baseline, `pandoc` (only for the proof on the corpus, scratchpad script, not a dependency).

**Process rules (apply to every task):** branch `feature/markdown-renderer` from `develop` with `git flow feature start markdown-renderer`; test first; small commits `Prefix: imperative`, each ending with the two trailer lines `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>` and `Claude-Session: https://claude.ai/code/session_019wWqDgGEijBn9v26PVAAZD`; follow `docs/coding-guidelines.md`; run `composer check` before each commit and keep it green; the PHPStan baseline must not grow (only entries that moved with moved code may change). Style fixes go into the commit of the task, not into their own commit. Moved code keeps its structure: only what a task names changes.

**Decisions made for the Markdown output (so that no task has to guess):**

- No title is written (like the HTML fragment); chapters start at `#` (PDF level 1 = `#`), levels never skip (`min(level, previous + 1)`).
- Blocks are separated by one blank line; the output ends with one line feed; an empty document gives `''`.
- Text is escaped so that it never becomes Markdown syntax or HTML (`MarkdownText`); links are inline links with the target in angle brackets.
- Footnotes: a marker whose footnote exists becomes `[^n]` (n = number of the footnote in the document), the definitions `[^n]: text` follow at the end. Footnote blocks do not interrupt quotes or lists. A definition without a marker in the text is still written.
- Quotes: consecutive quoted blocks are one block quote, every line starts with `> ` (empty lines with `>`).
- Lists: nested by the same rule as `HtmlRenderer` (a deeper item opens a sublist, a jump of several levels counts as one). Bullet → `- `; a marker `N.` or `N)` (N = 1 to 99) → `N. ` / `N) `; any other marker (letters) → `- ` followed by the printed marker. A nested list is indented by the width of the marker of its parent item. GFM numbers an ordered list by its first number and counting on, so a list with gaps in the printed numbers shows other numbers.
- Tables: GFM table; the first row is the header only when it is a header row, otherwise an empty header row is written; further header rows count as body rows; column alignment is `---:` when the first non-empty body cell of the column is right-aligned (when there are no body rows: the header cell), else `---`; `|` is escaped, line breaks in a cell become `<br>`, bold/italic cells are wrapped in `**`/`*`/`***`, an indent of N becomes 2·N no-break spaces (U+00A0) before the text.
- Hints at figures and graphics: an italic line `*Abbildung im PDF, Seite 17*`; with a non-empty `pdfUrl` the whole line is a link to `<pdfUrl>#page=N`. The text comes from the shared `HintText`.
- Table of contents: a bold line with its title (omitted when empty), then a nested list; an entry whose heading was found links to the GitHub anchor of that heading (`GitHubAnchorSlugger`), the others stay plain text.

---

### Task 1: LinkDetector and InlineToken, InlineTextFormatter uses them

**Files:**
- Create: `src/Render/InlineTokenKind.php`, `src/Render/InlineToken.php`, `src/Render/LinkDetector.php`
- Modify: `src/Render/InlineTextFormatter.php`
- Create: `tests/Unit/Render/LinkDetectorTest.php`
- Modify: `tests/Unit/Render/InlineTextFormatterTest.php` (two lines that call `buildTokenPattern`)

The HTML output must not change by one byte: all existing tests of `InlineTextFormatterTest` and `HtmlRendererTest` stay as they are and stay green (except the two `buildTokenPattern` calls that now go to `LinkDetector`).

- [ ] **Step 1: Write the failing test `tests/Unit/Render/LinkDetectorTest.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Render\InlineToken;
use PdfReader\Render\InlineTokenKind;
use PdfReader\Render\LinkDetector;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PdfReader\Tests\Support\InvalidPatternReferenceLinker;
use PHPUnit\Framework\TestCase;

final class LinkDetectorTest extends TestCase
{
    public function testAPlainTextIsOnePlainToken(): void
    {
        self::assertSame([['plain', 'Ein Satz.', null, null]], $this->describe((new LinkDetector())->splitIntoTokens('Ein Satz.')));
    }

    public function testAnEmptyTextHasNoTokens(): void
    {
        self::assertSame([], (new LinkDetector())->splitIntoTokens(''));
    }

    public function testAWebAddressIsALinkAndTheFullStopStaysText(): void
    {
        self::assertSame(
            [
                ['plain', 'Siehe ', null, null],
                ['link', 'https://www.bs.ch/erdbeben', 'https://www.bs.ch/erdbeben', null],
                ['plain', '.', null, null],
            ],
            $this->describe((new LinkDetector())->splitIntoTokens('Siehe https://www.bs.ch/erdbeben.')),
        );
    }

    public function testAnAddressThatStartsWithWwwLinksOverHttps(): void
    {
        self::assertSame(
            [['link', 'www.bs.ch', 'https://www.bs.ch', null]],
            $this->describe((new LinkDetector())->splitIntoTokens('www.bs.ch')),
        );
    }

    public function testAnEmailAddressLinksToMailto(): void
    {
        self::assertSame(
            [['plain', 'Mail an ', null, null], ['link', 'info@bs.ch', 'mailto:info@bs.ch', null]],
            $this->describe((new LinkDetector())->splitIntoTokens('Mail an info@bs.ch')),
        );
    }

    public function testADoiLinksButTheWordDoiStaysText(): void
    {
        self::assertSame(
            [
                ['plain', 'doi: ', null, null],
                ['link', '10.1000/abc', 'https://doi.org/10.1000/abc', null],
                ['plain', ').', null, null],
            ],
            $this->describe((new LinkDetector())->splitIntoTokens('doi: 10.1000/abc).')),
        );
    }

    public function testAFootnoteMarkerIsATokenWithItsNumber(): void
    {
        self::assertSame(
            [['plain', 'Satz', null, null], ['footnote', '', null, 12], ['plain', ' weiter', null, null]],
            $this->describe((new LinkDetector())->splitIntoTokens('Satz' . FootnoteMarker::encode(12) . ' weiter')),
        );
    }

    public function testLoneMarkerCharactersAreRemovedFromThePlainText(): void
    {
        self::assertSame(
            [['plain', 'ab', null, null]],
            $this->describe((new LinkDetector())->splitIntoTokens('a' . FootnoteMarker::START . 'b')),
        );
    }

    public function testTheReferenceLinkerAddsTheDocumentNumbersAsLinks(): void
    {
        self::assertSame(
            [
                ['plain', 'Geschäft ', null, null],
                ['link', '23.5123.01', '/read/23.5123.01', null],
                ['plain', ' und ', null, null],
                ['link', '23.5123', '/23.5123', null],
            ],
            $this->describe((new LinkDetector(new DocumentNumberReferenceLinker()))->splitIntoTokens('Geschäft 23.5123.01 und 23.5123')),
        );
    }

    public function testWithoutAReferenceLinkerADocumentNumberStaysText(): void
    {
        self::assertSame([['plain', 'Geschäft 23.5123.01', null, null]], $this->describe((new LinkDetector())->splitIntoTokens('Geschäft 23.5123.01')));
    }

    public function testAnAddressWinsOverADocumentNumberInsideIt(): void
    {
        self::assertSame(
            [['link', 'https://x.ch/23.5123.01', 'https://x.ch/23.5123.01', null]],
            $this->describe((new LinkDetector(new DocumentNumberReferenceLinker()))->splitIntoTokens('https://x.ch/23.5123.01')),
        );
    }

    public function testInvalidUtf8GivesPlainTextWithoutMarkers(): void
    {
        $tokens = (new LinkDetector())->splitIntoTokens("a\xB1" . FootnoteMarker::encode(1) . 'b');

        self::assertCount(1, $tokens);
        self::assertSame(InlineTokenKind::PlainText, $tokens[0]->kind);
        self::assertSame("a\xB1b", $tokens[0]->text);
    }

    public function testARealPatternThatDoesNotCompileIsRefusedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LinkDetector(new InvalidPatternReferenceLinker('(abc'));
    }

    public function testTheCombinedPatternHasTheReferenceAsItsLastAlternative(): void
    {
        $pattern = LinkDetector::buildTokenPattern(new DocumentNumberReferenceLinker());

        self::assertStringEndsWith(')~iu', $pattern);
        self::assertGreaterThan(strpos($pattern, '(?<email>'), strpos($pattern, '(?<reference>'));
        self::assertStringNotContainsString('reference>', str_replace('doiReference', '', LinkDetector::buildTokenPattern(null)));
    }

    /**
     * @param list<InlineToken> $tokens
     *
     * @return list<array{string, string, ?string, ?int}>
     */
    private function describe(array $tokens): array
    {
        return array_map(
            static fn(InlineToken $token): array => [
                match ($token->kind) {
                    InlineTokenKind::PlainText => 'plain',
                    InlineTokenKind::FootnoteReference => 'footnote',
                    InlineTokenKind::Link => 'link',
                },
                $token->text,
                $token->target,
                $token->footnoteNumber,
            ],
            $tokens,
        );
    }
}
```

- [ ] **Step 2: Run it to see it fail**

Run: `composer test -- --filter LinkDetectorTest`
Expected: FAIL (class `LinkDetector` not found).

- [ ] **Step 3: Create `src/Render/InlineTokenKind.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * What a piece of a block text is for a renderer: text that is only escaped, a footnote marker, or a link.
 */
enum InlineTokenKind
{
    case PlainText;
    case FootnoteReference;
    case Link;
}
```

- [ ] **Step 4: Create `src/Render/InlineToken.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * One piece of a block text, as found by LinkDetector: plain text (without placeholder characters, not yet escaped for
 * any format), a footnote marker with the number of its footnote, or a link with its target and the text that is shown.
 */
final readonly class InlineToken
{
    private function __construct(
        public InlineTokenKind $kind,
        public string $text = '',
        public ?string $target = null,
        public ?int $footnoteNumber = null,
    ) {}

    public static function plain(string $text): self
    {
        return new self(InlineTokenKind::PlainText, $text);
    }

    public static function footnote(int $footnoteNumber): self
    {
        return new self(InlineTokenKind::FootnoteReference, footnoteNumber: $footnoteNumber);
    }

    public static function link(string $target, string $text): self
    {
        return new self(InlineTokenKind::Link, $text, $target);
    }
}
```

- [ ] **Step 5: Create `src/Render/LinkDetector.php`**

Move the constants `FIXED_ALTERNATIVES` and `TRAILING_PUNCTUATION` with their docblocks, the method `buildTokenPattern` and the method `withoutTrailingPunctuation` out of `InlineTextFormatter` unchanged. The new class:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use LogicException;
use PdfReader\Document\FootnoteMarker;

/**
 * Finds footnote markers, web addresses, e-mail addresses, DOI references and (through a ReferenceLinker) project
 * references in the plain text of a block and splits the text into tokens. The text is split in one pass with one
 * combined pattern, so the order of the matches is the same for every output format; the renderers escape the tokens in
 * their own syntax, so nothing of the text reaches a page unescaped and links never nest.
 */
final readonly class LinkDetector
{
    // FIXED_ALTERNATIVES and TRAILING_PUNCTUATION: moved here from InlineTextFormatter, with their docblocks.

    private string $tokenPattern;

    public function __construct(private ?ReferenceLinker $referenceLinker = null)
    {
        $this->tokenPattern = self::buildTokenPattern($referenceLinker);

        // The pattern of a plugin is checked once here, so that a broken one fails at construction and not as a silent
        // plain text on every page; the warning of preg_match is suppressed because the exception reports the problem.
        if (@preg_match($this->tokenPattern, '') === false) {
            throw new InvalidArgumentException('The pattern of the reference linker is not a valid regular expression.');
        }
    }

    // buildTokenPattern(): moved here from InlineTextFormatter, unchanged.

    /**
     * @return list<InlineToken> in the order of the text; a text without anything to find is one plain token, an empty
     *                           text has none; adjacent plain tokens are possible (a link followed by its full stop)
     */
    public function splitIntoTokens(string $text): array
    {
        $matchCount = preg_match_all($this->tokenPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        // Invalid UTF-8 or a hit resource limit: the text stays plain, without markers.
        if ($matchCount === false) {
            return $this->buildPlainTokens(FootnoteMarker::strip($text));
        }

        $tokens = [];
        $position = 0;

        foreach ($matches as $match) {
            [$token, $offset] = $match[0];
            array_push($tokens, ...$this->buildPlainTokens(substr($text, $position, $offset - $position)));
            array_push($tokens, ...$this->buildTokensOfMatch($match));
            $position = $offset + strlen((string) $token);
        }

        array_push($tokens, ...$this->buildPlainTokens(substr($text, $position)));

        return $tokens;
    }

    /**
     * Text between the tokens, without placeholder characters that belong to no marker.
     *
     * @return list<InlineToken>
     */
    private function buildPlainTokens(string $text): array
    {
        $plainText = FootnoteMarker::withoutLoneCharacters($text);

        return $plainText === '' ? [] : [InlineToken::plain($plainText)];
    }

    /**
     * @param array<int|string, array{?string, int}> $match
     *
     * @return list<InlineToken>
     */
    private function buildTokensOfMatch(array $match): array
    {
        if ($match['marker'][0] !== null) {
            return [InlineToken::footnote((int) $match['marker'][0])];
        }

        if ($match['web'][0] !== null) {
            [$address, $rest] = $this->withoutTrailingPunctuation($match['web'][0]);
            $target = str_starts_with(strtolower($address), 'www.') ? 'https://' . $address : $address;

            return [InlineToken::link($target, $address), ...$this->buildPlainTokens($rest)];
        }

        if ($match['doiReference'][0] !== null) {
            $doiText = (string) $match['doi'][0];
            $prefix = substr($match['doiReference'][0], 0, -strlen($doiText));
            [$doi, $rest] = $this->withoutTrailingPunctuation($doiText);

            return [...$this->buildPlainTokens($prefix), InlineToken::link('https://doi.org/' . $doi, $doi), ...$this->buildPlainTokens($rest)];
        }

        if ($match['email'][0] !== null) {
            return [InlineToken::link('mailto:' . $match['email'][0], $match['email'][0])];
        }

        // Cannot be reached without a linker: without one the pattern has no reference alternative.
        if ($this->referenceLinker === null) {
            throw new LogicException('A reference was matched although there is no reference linker.');
        }

        $reference = (string) $match['reference'][0];

        return [InlineToken::link($this->referenceLinker->buildLinkTargetForReference($reference), $reference)];
    }

    // withoutTrailingPunctuation(): moved here from InlineTextFormatter, unchanged.
}
```

- [ ] **Step 6: Change `InlineTextFormatter`**

Remove what moved (the two constants, `buildTokenPattern`, `withoutTrailingPunctuation`, `renderToken`, `plainText`, the `tokenPattern` property and the pattern check in the constructor, the unused `use` lines). Keep `$referencedFootnotes`, `hasReferenced()`, `renderFootnoteReference()` and `link()` as they are. The class docblock keeps its text. The changed parts:

```php
    /** @var array<int, true> */
    private array $referencedFootnotes = [];

    private readonly LinkDetector $linkDetector;

    /**
     * @param array<int, string> $footnoteLabels number of the footnote in the document => number as printed
     */
    public function __construct(
        private readonly string $classPrefix,
        ?ReferenceLinker $referenceLinker = null,
        private readonly array $footnoteLabels = [],
    ) {
        // The detector refuses a reference pattern that does not compile, so a broken one fails here.
        $this->linkDetector = new LinkDetector($referenceLinker);
    }

    public function format(string $text): string
    {
        $html = '';

        foreach ($this->linkDetector->splitIntoTokens($text) as $token) {
            $html .= match ($token->kind) {
                InlineTokenKind::PlainText => Html::escape($token->text),
                InlineTokenKind::FootnoteReference => $this->renderFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => $this->link((string) $token->target, $token->text),
            };
        }

        return $html;
    }
```

- [ ] **Step 7: In `tests/Unit/Render/InlineTextFormatterTest.php` replace the two calls `InlineTextFormatter::buildTokenPattern(` by `LinkDetector::buildTokenPattern(`** (add `use PdfReader\Render\LinkDetector;`). If a whole test only checks the pattern, move it into `LinkDetectorTest` (it is already there as `testTheCombinedPatternHasTheReferenceAsItsLastAlternative`; delete the duplicate in the formatter test).

- [ ] **Step 8: Run `composer check`**

Expected: all green; the test count rises by the new tests only; the PHPStan baseline has no new entries (if entries of moved code are reported as unmatched or new because the code moved to `LinkDetector`, move those entries to the new path, same message; report it).

- [ ] **Step 9: Commit**

```bash
git add src tests phpstan-baseline.neon
git commit -m "Refactor: extract the link detection of InlineTextFormatter into LinkDetector" # plus the trailer lines
```

---

### Task 2: HintText shared by both renderers

**Files:**
- Create: `src/Render/HintText.php`, `tests/Unit/Render/HintTextTest.php`
- Modify: `src/Render/HtmlRenderer.php` (`renderPdfPlaceholder` and its two callers, the constant `MAX_COUNTED_FIGURES`)

- [ ] **Step 1: Write the failing test `tests/Unit/Render/HintTextTest.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\TextBlock;
use PdfReader\Render\HintText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HintTextTest extends TestCase
{
    #[DataProvider('provideHints')]
    public function testDescribesAHintAtFiguresOrGraphics(TextBlock $hint, string $expected): void
    {
        self::assertSame($expected, HintText::describe($hint));
    }

    /**
     * @return iterable<string, array{TextBlock, string}>
     */
    public static function provideHints(): iterable
    {
        yield 'one figure' => [TextBlock::figureHint(17, 1), 'Abbildung im PDF, Seite 17'];
        yield 'three figures' => [TextBlock::figureHint(17, 3), '3 Abbildungen im PDF, Seite 17'];
        yield 'twelve figures are counted' => [TextBlock::figureHint(2, 12), '12 Abbildungen im PDF, Seite 2'];
        yield 'thirteen figures are not counted' => [TextBlock::figureHint(2, 13), 'Abbildungen im PDF, Seite 2'];
        yield 'one graphic' => [TextBlock::graphicHint(31, 1), 'Grafik im PDF, Seite 31'];
        yield 'two graphics' => [TextBlock::graphicHint(31, 2), '2 Grafiken im PDF, Seite 31'];
        yield 'many graphics' => [TextBlock::graphicHint(31, 40), 'Grafiken im PDF, Seite 31'];
    }

    public function testRefusesABlockThatIsNoHint(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HintText::describe(TextBlock::paragraph('Text'));
    }
}
```

- [ ] **Step 2: Run it and see it fail** (`composer test -- --filter HintTextTest`; class not found).

- [ ] **Step 3: Create `src/Render/HintText.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;

/**
 * The text of a hint at figures (images) or graphics (vector drawings) of a PDF page: "Abbildung im PDF, Seite 17",
 * "3 Grafiken im PDF, Seite 31". Shared by the renderers, so that every format says the same. Many on one page are not
 * counted (a page of icons or thumbnails).
 */
final class HintText
{
    /** Above this many figures or graphics on one page the hint does not count them. */
    private const MAX_COUNTED_FIGURES = 12;

    public static function describe(TextBlock $hint): string
    {
        [$singular, $plural] = match ($hint->kind) {
            BlockKind::FigureHint => ['Abbildung', 'Abbildungen'],
            BlockKind::GraphicHint => ['Grafik', 'Grafiken'],
            default => throw new InvalidArgumentException('Only a hint at figures or graphics has a hint text.'),
        };

        $page = (int) $hint->number;
        $count = (int) $hint->count;

        return match (true) {
            $count === 1 => $singular . ' im PDF, Seite ' . $page,
            $count > self::MAX_COUNTED_FIGURES => $plural . ' im PDF, Seite ' . $page,
            default => $count . ' ' . $plural . ' im PDF, Seite ' . $page,
        };
    }
}
```

- [ ] **Step 4: Use it in `HtmlRenderer`**

Remove the constant `MAX_COUNTED_FIGURES`. In `renderTextBlock` the two hint lines become `BlockKind::FigureHint => $this->renderPdfPlaceholder($block, $this->figureIcon()),` and `BlockKind::GraphicHint => $this->renderPdfPlaceholder($block, $this->graphicIcon()),`. `renderPdfPlaceholder` loses its two name parameters, its `@param` lines for them, and the `$page`/`$count`/`$text` match; it keeps the docblock paragraph, computes `$page = (int) $block->number;` for the link and uses `HintText::describe($block)` as `$text`. Everything else in the method stays.

- [ ] **Step 5: `composer check`** — green, including the unchanged `HtmlRendererTest`.

- [ ] **Step 6: Commit** — `Refactor: share the text of the figure and graphic hints through HintText`.

---

### Task 3: Proof that the HTML output is unchanged (controller, no subagent)

- [ ] **Step 1:** `php /private/tmp/claude-501/-Users-Moritz-Sites-bs-docs/917b8cce-e362-4375-a888-232ab1522dcf/scratchpad/compare-html-corpus.php` (about 105 s). Expected: 163 identical, the same counts as in plan 5 (98 figure hints, 51 graphic hints, 119 tables, 1641 list items, 214 footnotes, 849 quoted blocks, 47 tables of contents).
- [ ] **Step 2:** if anything differs: stop, find the cause, fix it with the implementer of Tasks 1 and 2, run the proof again.
- [ ] **Step 3:** Opus review of Tasks 1 and 2 together (diff `develop..HEAD`); fixes as `Fix:` commits; re-run the proof after any change in `src/Render`.

---

### Task 4: MarkdownText (escaping and link targets)

**Files:**
- Create: `src/Render/MarkdownText.php`, `tests/Unit/Render/MarkdownTextTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\MarkdownText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MarkdownTextTest extends TestCase
{
    #[DataProvider('provideInlineTexts')]
    public function testEscapesWhatWouldBecomeMarkdownInsideALine(string $text, string $expected): void
    {
        self::assertSame($expected, MarkdownText::escape($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInlineTexts(): iterable
    {
        yield 'plain text stays' => ['Ein Satz, mit Komma.', 'Ein Satz, mit Komma.'];
        yield 'emphasis and code' => ['a*b_c`d', 'a\*b\_c\`d'];
        yield 'brackets, angle brackets, pipe, tilde' => ['[1] <b> | ~x~', '\[1\] \<b\> \| \~x\~'];
        yield 'backslash' => ['a\\b', 'a\\\\b'];
        yield 'an entity is not decoded' => ['Müller &amp; Co & Sohn', 'Müller \&amp; Co & Sohn'];
        yield 'a number entity' => ['&#169;', '\&#169;'];
        yield 'hash after a space or at the start' => ['#1 Nr. #5', '\#1 Nr. \#5'];
        yield 'hash inside a word stays' => ['C# und a#b', 'C# und a#b'];
        yield 'hash after a line feed' => ["a\n#b", "a\n\\#b"];
    }

    #[DataProvider('provideLines')]
    public function testProtectsTheStartOfEveryLine(string $text, string $expected): void
    {
        self::assertSame($expected, MarkdownText::protectLineStarts($text));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideLines(): iterable
    {
        yield 'an ordered list marker' => ['1. Ob die Frage', '1\. Ob die Frage'];
        yield 'a marker with a parenthesis' => ['12) Frage', '12\) Frage'];
        yield 'a heading number is no marker' => ['2.2.1 Titel', '2.2.1 Titel'];
        yield 'a decimal number is no marker' => ['1.5 Mio. Franken', '1.5 Mio. Franken'];
        yield 'a number in the middle' => ['Ab 1. Mai', 'Ab 1. Mai'];
        yield 'a bullet marker' => ['- eins', '\- eins'];
        yield 'a plus' => ['+ eins', '\+ eins'];
        yield 'a setext underline' => ['===', '\==='];
        yield 'indentation would make code' => ['    eingerückt', 'eingerückt'];
        yield 'every line of several' => ["a\n1. b\n- c", "a\n1\\. b\n\\- c"];
    }

    #[DataProvider('provideTargets')]
    public function testEncodesTheCharactersThatBreakALinkTarget(string $target, string $expected): void
    {
        self::assertSame($expected, MarkdownText::encodeLinkTarget($target));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideTargets(): iterable
    {
        yield 'a normal address stays' => ['https://www.bs.ch/a_(b)?x=1#y', 'https://www.bs.ch/a_(b)?x=1#y'];
        yield 'a relative path stays' => ['/read/23.5123.01', '/read/23.5123.01'];
        yield 'a space and angle brackets' => ['https://x.ch/a b<c>', 'https://x.ch/a%20b%3Cc%3E'];
        yield 'a backslash and line breaks' => ["a\\b\r\nc\td", 'a%5Cb%0D%0Ac%09d'];
    }
}
```

- [ ] **Step 2: Run it and see it fail** (class not found).

- [ ] **Step 3: Create `src/Render/MarkdownText.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Writes plain text so that it shows as plain text in GitHub Flavored Markdown: no emphasis, code, link, table cell, tag
 * or entity appears by accident, and no line becomes a list item, heading or code block.
 */
final class MarkdownText
{
    /** Characters that mean something inside a line; escaped wherever they stand. */
    private const ALWAYS_ESCAPED_PATTERN = '/[\\\\`*_\[\]<>|~]/u';

    /** An ampersand starts an entity only before a name or a number and a semicolon. */
    private const ENTITY_START_PATTERN = '/&(?=#?[A-Za-z0-9]+;)/';

    /** A hash starts a heading at the start of a line, and a closing hash of one after a space. */
    private const HASH_AFTER_SPACE_PATTERN = '/(?<![^\s])#/u';

    /** A number with a full stop or parenthesis, then a space or the end: an ordered list marker ("1." but not "2.2.1" or "1.5"). */
    private const ORDERED_MARKER_PATTERN = '/^(\d{1,9})([.)])(?=\s|$)/';

    private const BULLET_OR_UNDERLINE_PATTERN = '/^[-+=]/';

    /** Characters that cannot stand inside a link target in angle brackets. */
    private const TARGET_ENCODING = ['<' => '%3C', '>' => '%3E', '\\' => '%5C', ' ' => '%20', "\n" => '%0A', "\r" => '%0D', "\t" => '%09'];

    /**
     * For the pieces of a line (a text between two links, a table cell). Does not know where a line starts: see
     * protectLineStarts().
     */
    public static function escape(string $text): string
    {
        $escaped = (string) preg_replace(self::ALWAYS_ESCAPED_PATTERN, '\\\\$0', $text);
        $escaped = (string) preg_replace(self::ENTITY_START_PATTERN, '\\\\&', $escaped);

        return (string) preg_replace(self::HASH_AFTER_SPACE_PATTERN, '\\\\#', $escaped);
    }

    /**
     * For a finished line or lines: removes the indentation (four spaces would make a code block) and escapes what
     * would turn a line into a list item or a setext underline.
     */
    public static function protectLineStarts(string $text): string
    {
        $lines = explode("\n", $text);

        foreach ($lines as $position => $line) {
            $line = ltrim($line, " \t");
            $line = (string) preg_replace(self::ORDERED_MARKER_PATTERN, '$1\\\\$2', $line);
            $lines[$position] = (string) preg_replace(self::BULLET_OR_UNDERLINE_PATTERN, '\\\\$0', $line);
        }

        return implode("\n", $lines);
    }

    /**
     * For the target of an inline link written as `[text](<target>)`.
     */
    public static function encodeLinkTarget(string $target): string
    {
        return strtr($target, self::TARGET_ENCODING);
    }
}
```

- [ ] **Step 4: `composer check`** (green) and **Step 5: commit** `Feat: add MarkdownText to escape plain text for Markdown`.

---

### Task 5: MarkdownInlineFormatter

**Files:**
- Create: `src/Render/MarkdownInlineFormatter.php`, `tests/Unit/Render/MarkdownInlineFormatterTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Render\LinkDetector;
use PdfReader\Render\MarkdownInlineFormatter;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PHPUnit\Framework\TestCase;

final class MarkdownInlineFormatterTest extends TestCase
{
    public function testEscapesPlainText(): void
    {
        self::assertSame('a\*b \<c\>', $this->format('a*b <c>'));
    }

    public function testWritesAWebAddressAsALinkWithoutTheFullStop(): void
    {
        self::assertSame(
            'Siehe [https://www.bs.ch/erdbeben](<https://www.bs.ch/erdbeben>).',
            $this->format('Siehe https://www.bs.ch/erdbeben.'),
        );
    }

    public function testAWwwAddressLinksOverHttps(): void
    {
        self::assertSame('[www.bs.ch](<https://www.bs.ch>)', $this->format('www.bs.ch'));
    }

    public function testEscapesTheTextOfALink(): void
    {
        self::assertSame('[https://x.ch/a\_b](<https://x.ch/a_b>)', $this->format('https://x.ch/a_b'));
    }

    public function testWritesAnEmailAddressAndADoi(): void
    {
        self::assertSame('[info@bs.ch](<mailto:info@bs.ch>)', $this->format('info@bs.ch'));
        self::assertSame('doi: [10.1000/abc](<https://doi.org/10.1000/abc>).', $this->format('doi: 10.1000/abc.'));
    }

    public function testAFootnoteMarkerOfAKnownFootnoteBecomesAReference(): void
    {
        self::assertSame('Satz[^1] weiter', $this->format('Satz' . FootnoteMarker::encode(1) . ' weiter', [1 => true]));
    }

    public function testAFootnoteMarkerWithoutFootnoteStaysItsNumber(): void
    {
        self::assertSame('Satz7', $this->format('Satz' . FootnoteMarker::encode(7), [1 => true]));
    }

    public function testWritesProjectReferencesAsLinks(): void
    {
        $formatter = new MarkdownInlineFormatter(new LinkDetector(new DocumentNumberReferenceLinker()), []);

        self::assertSame('Geschäft [23.5123.01](</read/23.5123.01>) steht', $formatter->format('Geschäft 23.5123.01 steht'));
    }

    public function testProtectsTheStartOfTheText(): void
    {
        self::assertSame('1\. Ob die Frage', $this->format('1. Ob die Frage'));
    }

    public function testRemovesLonePlaceholderCharacters(): void
    {
        self::assertSame('ab', $this->format('a' . FootnoteMarker::START . 'b'));
    }

    public function testAnEmptyTextStaysEmpty(): void
    {
        self::assertSame('', $this->format(''));
    }

    /**
     * @param array<int, true> $footnoteNumbers
     */
    private function format(string $text, array $footnoteNumbers = []): string
    {
        return (new MarkdownInlineFormatter(new LinkDetector(), $footnoteNumbers))->format($text);
    }
}
```

- [ ] **Step 2: Run it and see it fail.**

- [ ] **Step 3: Create `src/Render/MarkdownInlineFormatter.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Turns the plain text of a block into a line of Markdown: footnote markers of known footnotes become `[^n]`, addresses
 * and references become inline links, everything else is escaped (MarkdownText).
 */
final readonly class MarkdownInlineFormatter
{
    /**
     * @param array<int, true> $footnoteNumbers the numbers of the footnotes that the document has (as keys)
     */
    public function __construct(
        private LinkDetector $linkDetector,
        private array $footnoteNumbers,
    ) {}

    public function format(string $text): string
    {
        $markdown = '';

        foreach ($this->linkDetector->splitIntoTokens($text) as $token) {
            $markdown .= match ($token->kind) {
                InlineTokenKind::PlainText => MarkdownText::escape($token->text),
                InlineTokenKind::FootnoteReference => $this->formatFootnoteReference((int) $token->footnoteNumber),
                InlineTokenKind::Link => '[' . MarkdownText::escape($token->text) . '](<' . MarkdownText::encodeLinkTarget((string) $token->target) . '>)',
            };
        }

        return MarkdownText::protectLineStarts($markdown);
    }

    private function formatFootnoteReference(int $footnoteNumber): string
    {
        return isset($this->footnoteNumbers[$footnoteNumber]) ? '[^' . $footnoteNumber . ']' : (string) $footnoteNumber;
    }
}
```

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: add MarkdownInlineFormatter`.

---

### Task 6: GitHubAnchorSlugger

**Files:**
- Create: `src/Render/GitHubAnchorSlugger.php`, `tests/Unit/Render/GitHubAnchorSluggerTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Render\GitHubAnchorSlugger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class GitHubAnchorSluggerTest extends TestCase
{
    #[DataProvider('provideHeadings')]
    public function testMakesTheAnchorGitHubMakes(string $heading, string $expected): void
    {
        self::assertSame($expected, (new GitHubAnchorSlugger())->buildSlug($heading));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideHeadings(): iterable
    {
        yield 'lower case' => ['Ausgangslage', 'ausgangslage'];
        yield 'a number with a full stop' => ['2.1 Ausgangslage', '21-ausgangslage'];
        yield 'a chapter number' => ['1. Begehren', '1-begehren'];
        yield 'umlauts stay' => ['Übersicht über Ärzte', 'übersicht-über-ärzte'];
        yield 'punctuation goes, the spaces around it stay' => ['Übersicht & Ziele', 'übersicht--ziele'];
        yield 'hyphen and underscore stay' => ['a_b-c', 'a_b-c'];
        yield 'parentheses go' => ['Fussnoten (alt)', 'fussnoten-alt'];
        yield 'outer spaces go' => ['  Ziele  ', 'ziele'];
        yield 'nothing is left' => ['§§', ''];
    }

    public function testCountsRepeatedHeadingsLikeGitHub(): void
    {
        $slugger = new GitHubAnchorSlugger();

        self::assertSame('ziele', $slugger->buildSlug('Ziele'));
        self::assertSame('ziele-1', $slugger->buildSlug('Ziele'));
        self::assertSame('ziele-2', $slugger->buildSlug('ziele'));
        self::assertSame('anderes', $slugger->buildSlug('Anderes'));
    }

    public function testAnEmptySlugIsNotCounted(): void
    {
        $slugger = new GitHubAnchorSlugger();

        self::assertSame('', $slugger->buildSlug('§'));
        self::assertSame('', $slugger->buildSlug('§'));
    }
}
```

- [ ] **Step 2: Run it and see it fail.**

- [ ] **Step 3: Create `src/Render/GitHubAnchorSlugger.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

/**
 * Makes the anchors that GitHub gives to headings, in the order of the headings of one document: lower case, letters,
 * digits, hyphens, underscores and spaces stay, everything else goes, spaces become hyphens, and a repeated anchor gets
 * -1, -2, ... One instance serves one document.
 */
final class GitHubAnchorSlugger
{
    private const REMOVED_CHARACTERS_PATTERN = '/[^\p{L}\p{M}\p{N}_ -]/u';

    /** @var array<string, true> */
    private array $usedSlugs = [];

    /**
     * @return string the anchor without the hash; empty when nothing is left of the text (such a heading cannot be linked)
     */
    public function buildSlug(string $headingText): string
    {
        $slug = str_replace(' ', '-', (string) preg_replace(self::REMOVED_CHARACTERS_PATTERN, '', mb_strtolower(trim($headingText))));

        if ($slug === '') {
            return '';
        }

        $candidate = $slug;
        for ($repetition = 1; isset($this->usedSlugs[$candidate]); ++$repetition) {
            $candidate = $slug . '-' . $repetition;
        }

        $this->usedSlugs[$candidate] = true;

        return $candidate;
    }
}
```

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: add GitHubAnchorSlugger`.

---

### Task 7: MarkdownRenderer core (headings, paragraphs, quotes, hints, footnotes)

**Files:**
- Create: `src/Render/MarkdownRenderer.php`, `tests/Unit/Render/MarkdownRendererTest.php`

In this task lists, tables and the table of contents are not written yet: a block of those kinds is skipped (the next tasks add them, each with its own tests). The class is complete in structure so that the later tasks only add methods.

- [ ] **Step 1: Write the failing test `tests/Unit/Render/MarkdownRendererTest.php`** (later tasks append tests to this class)

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Render\MarkdownRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PdfReader\Tests\Support\InvalidPatternReferenceLinker;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    private const PDF_URL = 'https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf';

    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, new MarkdownRenderer());
    }

    public function testAnEmptyDocumentRendersNothing(): void
    {
        self::assertSame('', $this->render(new Document(null, [])));
    }

    public function testWritesHeadingsAndParagraphsWithoutTheTitle(): void
    {
        $document = new Document('Titel', [TextBlock::heading('Begründung', 1, 'a'), TextBlock::paragraph('Ein Absatz.')]);

        self::assertSame("# Begründung\n\nEin Absatz.\n", $this->render($document));
    }

    public function testHeadingLevelsDoNotSkipALevel(): void
    {
        $document = new Document(null, [
            TextBlock::heading('1. Begehren', 1, null),
            TextBlock::heading('2.1.1 Zahlen', 3, null),
            TextBlock::heading('Tief', 4, null),
        ]);

        self::assertSame("# 1. Begehren\n\n## 2.1.1 Zahlen\n\n### Tief\n", $this->render($document));
    }

    public function testAHeadingStaysOneEscapedLine(): void
    {
        $document = new Document(null, [TextBlock::heading("Zahlen *und*\n  Fakten", 1, null)]);

        self::assertSame("# Zahlen \\*und\\* Fakten\n", $this->render($document));
    }

    public function testEscapesParagraphsAndWritesLinks(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Siehe https://www.bs.ch und a*b')]);

        self::assertSame("Siehe [https://www.bs.ch](<https://www.bs.ch>) und a\\*b\n", $this->render($document));
    }

    public function testWritesProjectReferencesThroughTheReferenceLinker(): void
    {
        $renderer = new MarkdownRenderer(new DocumentNumberReferenceLinker());
        $document = new Document(null, [TextBlock::paragraph('Siehe 23.5123.01.')]);

        self::assertSame("Siehe [23.5123.01](</read/23.5123.01>).\n", $renderer->renderDocument($document));
    }

    public function testARenderedParagraphNeverStartsAList(): void
    {
        $document = new Document(null, [TextBlock::paragraph('1. Ob die Frage')]);

        self::assertSame("1\\. Ob die Frage\n", $this->render($document));
    }

    public function testConsecutiveQuotedBlocksAreOneBlockQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Frage')->asQuote(),
            TextBlock::paragraph('Zweite')->asQuote(),
            TextBlock::paragraph('Antwort'),
        ]);

        self::assertSame("> Frage\n>\n> Zweite\n\nAntwort\n", $this->render($document));
    }

    public function testAQuoteAtTheEndOfTheDocumentIsClosedToo(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text'), TextBlock::paragraph('Zitat')->asQuote()]);

        self::assertSame("Text\n\n> Zitat\n", $this->render($document));
    }

    public function testFootnotesBecomeReferencesAndDefinitionsAtTheEnd(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Text' . FootnoteMarker::encode(1) . ' und mehr' . FootnoteMarker::encode(2) . '.'),
            TextBlock::footnote(1, '1', 'Quelle: Marti.'),
            TextBlock::paragraph('Noch ein Absatz.'),
            TextBlock::footnote(2, '1', 'Siehe https://www.bs.ch.'),
        ]);

        self::assertSame(
            "Text[^1] und mehr[^2].\n\nNoch ein Absatz.\n\n[^1]: Quelle: Marti.\n[^2]: Siehe [https://www.bs.ch](<https://www.bs.ch>).\n",
            $this->render($document),
        );
    }

    public function testAFootnoteDoesNotInterruptAQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Eins')->asQuote(),
            TextBlock::footnote(1, '1', 'Note'),
            TextBlock::paragraph('Zwei')->asQuote(),
        ]);

        self::assertSame("> Eins\n>\n> Zwei\n\n[^1]: Note\n", $this->render($document));
    }

    public function testAMarkerWithoutFootnoteStaysItsNumberAndAFootnoteWithoutMarkerIsStillWritten(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text' . FootnoteMarker::encode(5)), TextBlock::footnote(1, '1', 'Lose Note')]);

        self::assertSame("Text5\n\n[^1]: Lose Note\n", $this->render($document));
    }

    public function testOfTwoFootnotesWithTheSameNumberTheFirstWins(): void
    {
        $document = new Document(null, [TextBlock::footnote(1, '1', 'Erste'), TextBlock::footnote(1, '1', 'Zweite')]);

        self::assertSame("[^1]: Erste\n", $this->render($document));
    }

    public function testWritesHintsAsItalicLines(): void
    {
        $document = new Document(null, [TextBlock::figureHint(17, 1), TextBlock::graphicHint(31, 3), TextBlock::graphicHint(32, 40)]);

        self::assertSame("*Abbildung im PDF, Seite 17*\n\n*3 Grafiken im PDF, Seite 31*\n\n*Grafiken im PDF, Seite 32*\n", $this->render($document));
    }

    public function testHintsLinkToThePageOfThePdfWhenThereIsAnAddress(): void
    {
        $renderer = new MarkdownRenderer(pdfUrl: self::PDF_URL);
        $document = new Document(null, [TextBlock::figureHint(17, 1)]);

        self::assertSame('[*Abbildung im PDF, Seite 17*](<' . self::PDF_URL . "#page=17>)\n", $renderer->renderDocument($document));
    }

    public function testAnEmptyPdfAddressCountsAsNone(): void
    {
        $renderer = new MarkdownRenderer(pdfUrl: '');

        self::assertSame("*Abbildung im PDF, Seite 2*\n", $renderer->renderDocument(new Document(null, [TextBlock::figureHint(2, 1)])));
    }

    public function testARealReferencePatternThatDoesNotCompileIsRefusedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MarkdownRenderer(new InvalidPatternReferenceLinker('(abc'));
    }

    private function render(Document $document): string
    {
        return (new MarkdownRenderer())->renderDocument($document);
    }
}
```

- [ ] **Step 2: Run it and see it fail** (class not found).

- [ ] **Step 3: Create `src/Render/MarkdownRenderer.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;

/**
 * Writes the blocks of a document as GitHub Flavored Markdown: headings, paragraphs, block quotes, lists, tables, hints at
 * figures and graphics, the table of contents, and the footnotes as `[^n]` references with their definitions at the end.
 * No title is written; chapters start at `#`, like the HTML fragment leaves the title to the project.
 */
final readonly class MarkdownRenderer implements Renderer
{
    private LinkDetector $linkDetector;

    /**
     * @param ?ReferenceLinker $referenceLinker project links in the text, for example a business number to its page
     * @param ?string          $pdfUrl          the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     */
    public function __construct(
        ?ReferenceLinker $referenceLinker = null,
        private ?string $pdfUrl = null,
    ) {
        // The detector refuses a reference pattern that does not compile, so a broken one fails here.
        $this->linkDetector = new LinkDetector($referenceLinker);
    }

    public function renderDocument(Document $document): string
    {
        // The footnotes by their number; of two with the same number the first wins, so that references stay unique.
        $footnotes = [];
        $footnoteNumbers = [];
        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Footnote && !isset($footnoteNumbers[(int) $block->number])) {
                $footnotes[] = $block;
                $footnoteNumbers[(int) $block->number] = true;
            }
        }
        $formatter = new MarkdownInlineFormatter($this->linkDetector, $footnoteNumbers);

        // Every chunk is one block of Markdown and says whether it belongs to a quote.
        $chunks = [];
        // The rendered level of the latest heading (1 = #), 0 before the first one.
        $headingLevel = 0;

        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            if ($block->kind === BlockKind::Heading) {
                $headingLevel = min($block->level, $headingLevel + 1);
            }

            $chunks[] = [$this->renderTextBlock($block, $headingLevel, $formatter), $block->quoted];
        }

        $chunks[] = [$this->renderFootnoteDefinitions($footnotes, $formatter), false];

        return $this->joinChunks($chunks);
    }

    /**
     * @param int $headingLevel for a heading: its level without skipped levels
     */
    private function renderTextBlock(TextBlock $block, int $headingLevel, MarkdownInlineFormatter $formatter): string
    {
        return match ($block->kind) {
            BlockKind::Heading => str_repeat('#', $headingLevel) . ' ' . $this->formatHeadingText($block->text),
            BlockKind::Paragraph => $formatter->format($block->text),
            BlockKind::FigureHint, BlockKind::GraphicHint => $this->renderHint($block),
            // Lists, tables and the table of contents follow in the next steps of the plan.
            BlockKind::TableOfContents, BlockKind::Table, BlockKind::ListItem => '',
            BlockKind::Footnote => throw new \LogicException('footnotes are written as definitions at the end'),
        };
    }

    /**
     * A heading is one line of plain text: runs of white space (and line breaks) become one space, footnote markers go.
     */
    private function formatHeadingText(string $text): string
    {
        return MarkdownText::escape($this->buildPlainHeadingText($text));
    }

    private function buildPlainHeadingText(string $text): string
    {
        $withoutMarkers = \PdfReader\Document\FootnoteMarker::withoutLoneCharacters(\PdfReader\Document\FootnoteMarker::strip($text));

        return trim((string) preg_replace('/\s+/u', ' ', $withoutMarkers));
    }

    /**
     * An italic line; with a PDF address the whole line is a link to the page of the PDF.
     */
    private function renderHint(TextBlock $block): string
    {
        $italicText = '*' . HintText::describe($block) . '*';

        if ($this->pdfUrl === null || $this->pdfUrl === '') {
            return $italicText;
        }

        return '[' . $italicText . '](<' . MarkdownText::encodeLinkTarget($this->pdfUrl . '#page=' . (int) $block->number) . '>)';
    }

    /**
     * @param list<TextBlock> $footnotes
     */
    private function renderFootnoteDefinitions(array $footnotes, MarkdownInlineFormatter $formatter): string
    {
        $definitions = [];
        foreach ($footnotes as $footnote) {
            $definitions[] = '[^' . (int) $footnote->number . ']: ' . $formatter->format($footnote->text);
        }

        return implode("\n", $definitions);
    }

    /**
     * The chunks as Markdown: separated by a blank line, consecutive quoted chunks as one block quote, one line feed at
     * the end; nothing for no chunks.
     *
     * @param list<array{string, bool}> $chunks
     */
    private function joinChunks(array $chunks): string
    {
        $parts = [];
        $quotedChunks = [];

        foreach ($chunks as [$text, $isQuoted]) {
            if ($text === '') {
                continue;
            }

            if ($isQuoted) {
                $quotedChunks[] = $text;
                continue;
            }

            if ($quotedChunks !== []) {
                $parts[] = $this->buildBlockQuote($quotedChunks);
                $quotedChunks = [];
            }

            $parts[] = $text;
        }

        if ($quotedChunks !== []) {
            $parts[] = $this->buildBlockQuote($quotedChunks);
        }

        return $parts === [] ? '' : implode("\n\n", $parts) . "\n";
    }

    /**
     * @param non-empty-list<string> $chunks
     */
    private function buildBlockQuote(array $chunks): string
    {
        $lines = explode("\n", implode("\n\n", $chunks));

        return implode("\n", array_map(static fn(string $line): string => $line === '' ? '>' : '> ' . $line, $lines));
    }
}
```

When writing the class, replace the two fully qualified `\PdfReader\Document\FootnoteMarker` and `\LogicException` by `use` lines like the rest of the code base.

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: add MarkdownRenderer for headings, paragraphs, quotes, hints and footnotes`.

---

### Task 8: MarkdownRenderer lists

**Files:**
- Modify: `src/Render/MarkdownRenderer.php`, `tests/Unit/Render/MarkdownRendererTest.php`

- [ ] **Step 1: Append these tests to `MarkdownRendererTest`**

```php
    public function testWritesBulletsAndNestedBullets(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'eins'),
            TextBlock::listItem('•', 1, 'zwei'),
            TextBlock::listItem('•', 2, 'zwei a'),
            TextBlock::listItem('•', 1, 'drei'),
        ]);

        self::assertSame("- eins\n- zwei\n  - zwei a\n- drei\n", $this->render($document));
    }

    public function testWritesNumberedItemsWithTheirNumberAndIndentsASublistByTheMarkerWidth(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('1.', 1, 'erste'),
            TextBlock::listItem('2)', 1, 'zweite'),
            TextBlock::listItem('•', 2, 'unter'),
        ]);

        self::assertSame("1. erste\n2) zweite\n   - unter\n", $this->render($document));
    }

    public function testALetterMarkerStaysInTheTextOfABullet(): void
    {
        $document = new Document(null, [TextBlock::listItem('a)', 1, 'x'), TextBlock::listItem('b.', 1, 'y')]);

        self::assertSame("- a) x\n- b. y\n", $this->render($document));
    }

    public function testAJumpOfSeveralLevelsOpensOneSublist(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a'), TextBlock::listItem('•', 4, 'b'), TextBlock::listItem('•', 2, 'c')]);

        self::assertSame("- a\n  - b\n  - c\n", $this->render($document));
    }

    public function testAShallowerItemClosesTheListsBelowItsLevel(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'a'),
            TextBlock::listItem('•', 2, 'b'),
            TextBlock::listItem('•', 3, 'c'),
            TextBlock::listItem('•', 1, 'd'),
        ]);

        self::assertSame("- a\n  - b\n    - c\n- d\n", $this->render($document));
    }

    public function testAListIsSeparatedFromTheParagraphsAroundItByBlankLines(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Intro:'), TextBlock::listItem('•', 1, 'eins'), TextBlock::paragraph('Schluss.')]);

        self::assertSame("Intro:\n\n- eins\n\nSchluss.\n", $this->render($document));
    }

    public function testAQuotedListIsPartOfTheBlockQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Frage:')->asQuote(),
            TextBlock::listItem('•', 1, 'eins')->asQuote(),
            TextBlock::listItem('•', 1, 'zwei')->asQuote(),
        ]);

        self::assertSame("> Frage:\n>\n> - eins\n> - zwei\n", $this->render($document));
    }

    public function testAQuotedAndAnUnquotedListAreTwoLists(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a')->asQuote(), TextBlock::listItem('•', 1, 'b')]);

        self::assertSame("> - a\n\n- b\n", $this->render($document));
    }

    public function testAFootnoteBetweenListItemsDoesNotSplitTheList(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a'), TextBlock::footnote(1, '1', 'Note'), TextBlock::listItem('•', 1, 'b')]);

        self::assertSame("- a\n- b\n\n[^1]: Note\n", $this->render($document));
    }

    public function testTheTextOfAnItemIsEscapedAndLinked(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'Mehr unter www.bs.ch und 1. Frage*')]);

        self::assertSame("- Mehr unter [www.bs.ch](<https://www.bs.ch>) und 1. Frage\\*\n", $this->render($document));
    }

    public function testAnItemOfSeveralLinesKeepsItsContinuationInsideTheItem(): void
    {
        $document = new Document(null, [TextBlock::listItem('1.', 1, "erste\nzweite Zeile")]);

        self::assertSame("1. erste\n   zweite Zeile\n", $this->render($document));
    }
```

- [ ] **Step 2: Run them and see them fail.**

- [ ] **Step 3: Implement.** In `renderDocument`, collect consecutive list items of the same `quoted` value and write them as one chunk: before the `foreach` add `$listItems = [];`; inside the loop, after the footnote `continue`:

```php
            if ($block->kind === BlockKind::ListItem) {
                if ($listItems !== [] && $listItems[0]->quoted !== $block->quoted) {
                    $chunks[] = [$this->renderList($listItems, $formatter), $listItems[0]->quoted];
                    $listItems = [];
                }
                $listItems[] = $block;
                continue;
            }

            if ($listItems !== []) {
                $chunks[] = [$this->renderList($listItems, $formatter), $listItems[0]->quoted];
                $listItems = [];
            }
```

and after the loop (before the footnote chunk) the same flush for the last items. Remove `BlockKind::ListItem` from the placeholder arm of `renderTextBlock` and let it throw `LogicException('list items are rendered as groups')` like `HtmlRenderer`. New methods:

```php
    /**
     * Consecutive list items as nested lists, nested by the same rule as the HTML renderer: a deeper item opens a list
     * inside the item before it (a jump of several levels counts as one), a shallower item closes the lists below its
     * level. A nested list is indented by the width of the marker of its parent item, so that it belongs to the item.
     *
     * @param non-empty-list<TextBlock> $items
     */
    private function renderList(array $items, MarkdownInlineFormatter $formatter): string
    {
        // The level of the latest item of each open list, and the width of the marker of its latest item, outermost first.
        $openLevels = [];
        $markerWidths = [];
        $lines = [];

        foreach ($items as $item) {
            if ($openLevels === [] || $item->level > $openLevels[array_key_last($openLevels)]) {
                $openLevels[] = $item->level;
                $markerWidths[] = 0;
            } else {
                while (count($openLevels) > 1 && $item->level <= $openLevels[count($openLevels) - 2]) {
                    array_pop($openLevels);
                    array_pop($markerWidths);
                }

                $openLevels[array_key_last($openLevels)] = $item->level;
            }

            $marker = $this->buildListMarker($item);
            $markerWidths[array_key_last($markerWidths)] = strlen($marker);

            $indentation = str_repeat(' ', array_sum(array_slice($markerWidths, 0, -1)));
            $textLines = explode("\n", $formatter->format($item->text));
            $lines[] = $indentation . $marker . array_shift($textLines);
            foreach ($textLines as $textLine) {
                $lines[] = $indentation . str_repeat(' ', strlen($marker)) . $textLine;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * A bullet is "- ", a number with a full stop or parenthesis keeps its number ("2. ", "2) "), any other marker (a
     * letter) is written as text after a bullet, so that no printed marker is lost.
     */
    private function buildListMarker(TextBlock $item): string
    {
        $printedMarker = (string) $item->marker;

        if (preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1) {
            return $printedMarker . ' ';
        }

        return $printedMarker === ListMarker::BULLET ? '- ' : '- ' . MarkdownText::escape($printedMarker) . ' ';
    }
```

Add `private const NUMBERED_MARKER_PATTERN = '/^[1-9]\d?[.)]$/';` and `use PdfReader\Structure\ListMarker;`. Note that the marker text of a letter item is escaped by `MarkdownText::escape` but its text starts after it, so `a)` in `- a) x` stays as shown in the tests.

A note for the implementer: an item text goes through `$formatter->format`, which calls `protectLineStarts`, so a text that starts with "1. " is written `1\. ` — in the test `testTheTextOfAnItemIsEscapedAndLinked` the "1." stands in the middle and stays plain.

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: write lists in MarkdownRenderer`.

---

### Task 9: MarkdownRenderer table of contents

**Files:**
- Modify: `src/Render/MarkdownRenderer.php`, `tests/Unit/Render/MarkdownRendererTest.php`

- [ ] **Step 1: Append these tests** (add `use PdfReader\Document\TocEntry;`)

```php
    public function testWritesTheTableOfContentsAsALinkedNestedList(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhaltsverzeichnis', [
                new TocEntry('1. Begehren', 1, 'section-1'),
                new TocEntry('1.1 Grund', 2, 'section-1-1'),
                new TocEntry('2. Ohne Anker', 1, null),
            ]),
            TextBlock::heading('1. Begehren', 1, 'section-1'),
            TextBlock::heading('1.1 Grund', 2, 'section-1-1'),
        ]);

        self::assertSame(
            "**Inhaltsverzeichnis**\n\n- [1. Begehren](#1-begehren)\n  - [1.1 Grund](#11-grund)\n- 2\\. Ohne Anker\n\n# 1. Begehren\n\n## 1.1 Grund\n",
            $this->render($document),
        );
    }

    public function testRepeatedHeadingsGetTheAnchorsGitHubGivesThem(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('Ziele', 1, 'a'), new TocEntry('Ziele', 1, 'b')]),
            TextBlock::heading('Ziele', 1, 'a'),
            TextBlock::heading('Ziele', 1, 'b'),
        ]);

        self::assertStringContainsString("- [Ziele](#ziele)\n- [Ziele](#ziele-1)\n", $this->render($document));
    }

    public function testAnEntryWhoseAnchorHasNoHeadingStaysPlain(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('Inhalt', [new TocEntry('Verloren', 1, 'missing')])]);

        self::assertSame("**Inhalt**\n\n- Verloren\n", $this->render($document));
    }

    public function testAHeadingWithoutAnAnchorStillCountsForTheRepeatedAnchors(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('Ziele', 1, 'b')]),
            TextBlock::heading('Ziele', 1, null),
            TextBlock::heading('Ziele', 1, 'b'),
        ]);

        self::assertStringContainsString("- [Ziele](#ziele-1)\n", $this->render($document));
    }

    public function testATableOfContentsWithoutTitleWritesOnlyTheList(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('', [new TocEntry('Eins', 1, null)])]);

        self::assertSame("- Eins\n", $this->render($document));
    }

    public function testASkippedLevelOfTheTableOfContentsOpensOneSublist(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('', [
            new TocEntry('A', 1, null),
            new TocEntry('B', 3, null),
            new TocEntry('C', 2, null),
            new TocEntry('D', 1, null),
        ])]);

        self::assertSame("- A\n  - B\n  - C\n- D\n", $this->render($document));
    }
```

- [ ] **Step 2: Run them and see them fail.**

- [ ] **Step 3: Implement.** `renderDocument` computes the anchors of all headings before the loop and passes them to `renderTextBlock`:

```php
        $slugByAnchor = $this->buildSlugsByAnchor($document->blocks);
```

`renderTextBlock` gets the parameter `array $slugByAnchor` (`@param array<string, string>`), and the arm `BlockKind::TableOfContents => $this->renderTableOfContents($block, $slugByAnchor),`. New methods:

```php
    /**
     * The GitHub anchor of every heading that has an anchor of its own (the id the table of contents points to). All
     * headings are counted, also the ones without an anchor, because GitHub numbers repeated headings by their order.
     * A heading whose anchor is empty (no letters or digits) cannot be linked.
     *
     * @param list<TextBlock> $blocks
     *
     * @return array<string, string> anchor of the block => anchor of GitHub
     */
    private function buildSlugsByAnchor(array $blocks): array
    {
        $slugger = new GitHubAnchorSlugger();
        $slugsByAnchor = [];

        foreach ($blocks as $block) {
            if ($block->kind !== BlockKind::Heading) {
                continue;
            }

            $slug = $slugger->buildSlug($this->buildPlainHeadingText($block->text));

            if ($block->anchor !== null && $slug !== '') {
                $slugsByAnchor += [$block->anchor => $slug];
            }
        }

        return $slugsByAnchor;
    }

    /**
     * The title in bold, then the entries as a nested list built like the lists of the text. An entry whose heading was
     * found links to it, the others stay plain text.
     *
     * @param array<string, string> $slugByAnchor
     */
    private function renderTableOfContents(TextBlock $block, array $slugByAnchor): string
    {
        $title = $this->buildPlainHeadingText($block->text);
        $lines = $title === '' ? [] : ['**' . MarkdownText::escape($title) . '**', ''];

        // The PDF level of the latest entry in each open list, outermost list first.
        $openLevels = [];

        foreach ($block->entries as $entry) {
            if ($openLevels === [] || $entry->level > $openLevels[array_key_last($openLevels)]) {
                $openLevels[] = $entry->level;
            } else {
                while (count($openLevels) > 1 && $entry->level <= $openLevels[count($openLevels) - 2]) {
                    array_pop($openLevels);
                }

                $openLevels[array_key_last($openLevels)] = $entry->level;
            }

            $entryTitle = $this->buildPlainHeadingText($entry->title);
            $slug = $entry->anchor === null ? null : ($slugByAnchor[$entry->anchor] ?? null);
            $entryText = $slug === null
                ? MarkdownText::protectLineStarts(MarkdownText::escape($entryTitle))
                : '[' . MarkdownText::escape($entryTitle) . '](#' . $slug . ')';

            $lines[] = str_repeat('  ', count($openLevels) - 1) . '- ' . $entryText;
        }

        return implode("\n", $lines);
    }
```

The bold title line followed by an empty line inside one chunk is fine: `implode("\n", ...)` gives `**Inhalt**\n\n- ...`. A table of contents without entries and without title is an empty chunk, which `joinChunks` skips. (`MarkdownText::escape` and `buildPlainHeadingText` exist since Task 7: rename `formatHeadingText`/`buildPlainHeadingText` only if the guidelines ask; their roles are "escaped heading line" and "plain heading text".)

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: write the table of contents in MarkdownRenderer`.

---

### Task 10: MarkdownRenderer tables

**Files:**
- Modify: `src/Render/MarkdownRenderer.php`, `tests/Unit/Render/MarkdownRendererTest.php`

- [ ] **Step 1: Append these tests** (add `use PdfReader\Document\CellAlignment; use PdfReader\Document\TableCell; use PdfReader\Document\TableRow;`)

```php
    public function testWritesATableWithItsHeaderRow(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Kennzahl'), new TableCell('Wert')], header: true),
            new TableRow([new TableCell('Umsatz'), new TableCell('12', CellAlignment::Right)]),
            new TableRow([new TableCell('Gewinn'), new TableCell('3', CellAlignment::Right)]),
        ])]);

        self::assertSame("| Kennzahl | Wert |\n| --- | ---: |\n| Umsatz | 12 |\n| Gewinn | 3 |\n", $this->render($document));
    }

    public function testATableWithoutHeaderRowGetsAnEmptyOne(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('a'), new TableCell('b')])])]);

        self::assertSame("|   |   |\n| --- | --- |\n| a | b |\n", $this->render($document));
    }

    public function testATableWithOnlyAHeaderRowTakesTheAlignmentFromIt(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('Name'), new TableCell('Betrag', CellAlignment::Right)], header: true)])]);

        self::assertSame("| Name | Betrag |\n| --- | ---: |\n", $this->render($document));
    }

    public function testTheAlignmentOfAColumnIsThatOfItsFirstFilledBodyCell(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('B')], header: true),
            new TableRow([new TableCell('x'), new TableCell('')]),
            new TableRow([new TableCell('y'), new TableCell('5', CellAlignment::Right)]),
        ])]);

        self::assertSame("| A | B |\n| --- | ---: |\n| x |  |\n| y | 5 |\n", $this->render($document));
    }

    public function testFurtherHeaderRowsAreBodyRows(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('B')], header: true),
            new TableRow([new TableCell('Untertitel'), new TableCell('Einheit')], header: true),
            new TableRow([new TableCell('x'), new TableCell('1')]),
        ])]);

        self::assertSame("| A | B |\n| --- | --- |\n| Untertitel | Einheit |\n| x | 1 |\n", $this->render($document));
    }

    public function testEscapesThePipeAndWritesLineBreaksOfACellAsBreaks(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('a|b'), new TableCell("zwei\nZeilen")])])]);

        self::assertSame("|   |   |\n| --- | --- |\n| a\\|b | zwei<br>Zeilen |\n", $this->render($document));
    }

    public function testWritesLinksAndFootnoteReferencesInACell(): void
    {
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell('www.bs.ch'), new TableCell('Wert' . FootnoteMarker::encode(1))])]),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertSame("|   |   |\n| --- | --- |\n| [www.bs.ch](<https://www.bs.ch>) | Wert[^1] |\n\n[^1]: Note\n", $this->render($document));
    }

    public function testBoldAndItalicCellsAreEmphasisAndIndentIsNoBreakSpaces(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([
            new TableCell('Summe', bold: true),
            new TableCell('wichtig', italic: true),
            new TableCell('beides', bold: true, italic: true),
            new TableCell('Unterposten', indent: 2),
            new TableCell('', bold: true, indent: 1),
        ])])]);

        $indent = "\u{00A0}\u{00A0}";

        self::assertSame(
            "|   |   |   |   |   |\n| --- | --- | --- | --- | --- |\n| **Summe** | *wichtig* | ***beides*** | {$indent}{$indent}Unterposten |  |\n",
            $this->render($document),
        );
    }

    public function testATableIsSeparatedFromTheBlocksAroundItByBlankLines(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Vor'),
            TextBlock::table([new TableRow([new TableCell('a')])]),
            TextBlock::paragraph('Nach'),
        ]);

        self::assertSame("Vor\n\n|   |\n| --- |\n| a |\n\nNach\n", $this->render($document));
    }
```

- [ ] **Step 2: Run them and see them fail.**

- [ ] **Step 3: Implement.** In `renderTextBlock` the arm `BlockKind::Table => $this->renderTable($block, $formatter),`. New methods:

```php
    /**
     * A GFM table. Its header row is the first row when that is a header row, otherwise an empty one (GFM needs one);
     * further header rows are written as body rows, because GFM has only one.
     */
    private function renderTable(TextBlock $block, MarkdownInlineFormatter $formatter): string
    {
        $rows = $block->rows;
        $columnCount = count($rows[0]->cells);
        $hasHeaderRow = $rows[0]->header;
        $bodyRows = $hasHeaderRow ? array_slice($rows, 1) : $rows;

        $lines = [
            $hasHeaderRow ? $this->renderTableRow($rows[0], $formatter) : '|' . str_repeat('   |', $columnCount),
            '|' . implode('|', array_map(
                fn(int $position): string => $this->decideColumnAlignment($position, $hasHeaderRow ? $rows[0] : null, $bodyRows) === CellAlignment::Right ? ' ---: ' : ' --- ',
                range(0, $columnCount - 1),
            )) . '|',
        ];

        foreach ($bodyRows as $row) {
            $lines[] = $this->renderTableRow($row, $formatter);
        }

        return implode("\n", $lines);
    }

    /**
     * The alignment of the first non-empty body cell of the column; without body cells the one of the header cell.
     *
     * @param list<TableRow> $bodyRows
     */
    private function decideColumnAlignment(int $position, ?TableRow $headerRow, array $bodyRows): CellAlignment
    {
        foreach ($bodyRows as $row) {
            if (!$row->cells[$position]->isEmpty()) {
                return $row->cells[$position]->alignment;
            }
        }

        return $headerRow !== null ? $headerRow->cells[$position]->alignment : CellAlignment::Left;
    }

    private function renderTableRow(TableRow $row, MarkdownInlineFormatter $formatter): string
    {
        return '| ' . implode(' | ', array_map(fn(TableCell $cell): string => $this->renderTableCell($cell, $formatter), $row->cells)) . ' |';
    }

    /**
     * Line breaks become <br>, bold and italic become emphasis (not for an empty cell), the indent of a label becomes
     * no-break spaces in front of it (two per level), because Markdown has no indentation inside a cell.
     */
    private function renderTableCell(TableCell $cell, MarkdownInlineFormatter $formatter): string
    {
        if ($cell->isEmpty()) {
            return '';
        }

        $content = implode('<br>', array_map(
            static fn(string $line): string => $formatter->format(trim($line)),
            explode("\n", $cell->text),
        ));

        $emphasis = match (true) {
            $cell->bold && $cell->italic => '***',
            $cell->bold => '**',
            $cell->italic => '*',
            default => '',
        };

        return str_repeat("\u{00A0}", 2 * $cell->indent) . $emphasis . $content . $emphasis;
    }
```

(`use PdfReader\Document\CellAlignment; use PdfReader\Document\TableCell; use PdfReader\Document\TableRow;`.) Check the expected delimiter row of the tests: each column is `' --- '` or `' ---: '` between pipes, so a two column table gives `| --- | ---: |`.

- [ ] **Step 4: `composer check`**, **Step 5: commit** `Feat: write tables in MarkdownRenderer`.

---

### Task 11: Review, proof on the corpus, docs (controller)

- [ ] **Step 1: Opus review** of Tasks 4 to 10 together (diff of the branch against `develop`): escaping holes (text that still becomes syntax), list and quote edge cases, table edge cases, unused code. Fixes as `Fix:` commits, each with a test.
- [ ] **Step 2: Proof 1 (HTML unchanged)**: run `compare-html-corpus.php` again on the final branch: 163 identical.
- [ ] **Step 3: Proof 2 (Markdown on real documents)**: a scratchpad script parses the corpus PDFs with the bs-docs structurer (as `compare-html-corpus.php` does), writes both the HTML fragment (`HtmlRenderer`, empty prefix, `DocumentNumberReferenceLinker`) and the Markdown (`MarkdownRenderer`, same linker) of each document, converts the Markdown with `pandoc -f gfm+footnotes -t html` and checks per document: pandoc exits with 0; the number of headings (`<h1>`..`<h4>` of pandoc, against `<h2>`..`<h5>` of the HTML renderer, footnote section excluded), tables, `<tr>` rows, block quotes and list items equal; the visible text (tags removed, entities decoded, all white space collapsed, footnote numbers and the table of contents left out) is the same in both. Differences are read one by one: each is either a bug (fix with a test) or a known difference (add it to the design spec).
- [ ] **Step 4: Docs**: `docs/superpowers/specs/2026-11-29-pdf-reader-design.md` gets an "As built (plan 6)" paragraph under `MarkdownRenderer` with the decisions of this plan; `CLAUDE.md` status (Markdown renderer and `LinkDetector` done, the proof numbers), planned development 8 gets two more known points (the list nesting and the quote grouping exist now in `HtmlRenderer` and `MarkdownRenderer`: a shared walker is the next step; `HintText` is shared already), `README.md` status line unchanged; memory file updated (plan 6 done, next plan 7 corpus tool).
- [ ] **Step 5: Finish**: `GIT_MERGE_AUTOEDIT=no GIT_EDITOR=true git flow feature finish markdown-renderer`, then the `Docs:` commit directly on `develop`, then `git push` of `develop` as its own command (standing permission for this repository).
