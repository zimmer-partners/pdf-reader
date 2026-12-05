# Conventions (part 2 of the table roadmap) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Collect the German and Grosser-Rat specific words and patterns of the stages in one `Conventions` object that a `Profile` carries; the standard profile reads exactly as before.

**Architecture:** `PdfReader\Profile\Conventions` (public, `final readonly`, defaults = today's constants) builds the regular expressions. `Profile` holds it; the stages take it as a trailing constructor parameter with the default. `AmountText` becomes an instance. The cache version of the standard profile stays `1` with default conventions.

**Tech Stack:** PHP ^8.4, PHPUnit 13, PHP-CS-Fixer (`composer fix:style`), PHPStan level 8 (baseline must not grow), `composer check`.

Spec: `docs/superpowers/specs/2026-12-05-conventions-design.md`. Branch: `git flow feature start conventions`. Commit messages `Prefix: imperative`, each ending with:
```
Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>
Claude-Session: https://claude.ai/code/session_019wWqDgoNi36bYNB4FvabuQ
```
Test first in every task: write the test, run it and see it fail, then write the code.

Two refinements of the spec, decided while planning:
- `currencyPrefixWords` (default `CHF`, `Fr.`, `EUR`) is a separate parameter: today `Franken` can follow an amount but not stand before it.
- The business number pattern is used twice in `TitleExtractor` (the number in the title, and "another number" at the start of the rest). Both use the one pattern. If the corpus proof shows a changed document because today's "another number" prefix pattern (`\d{2}\.\d{3,5}`, no third group) is looser, stop and report; do not add a second parameter on your own.

---

### Task 1: `Conventions`

**Files:**
- Create: `src/Profile/Conventions.php`
- Create: `tests/Unit/Profile/ConventionsTest.php`

- [ ] **Step 1: Write the failing test**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\Conventions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConventionsTest extends TestCase
{
    public function testTheDefaultsAreTheConstantsOfTheStages(): void
    {
        $conventions = new Conventions();

        self::assertSame(
            '/^(?:Seite\s+)?\d{1,3}(?:\s*(?:\/|von)\s*\d{1,3})?$/u',
            $conventions->pageNumberPattern(),
        );
        self::assertSame(
            '/^Seite\s+\d{1,3}(?:\s*(?:\/|von)\s*\d{1,3})?$/u',
            $conventions->labelledPageNumberPattern(),
        );
        self::assertSame('/^(?:inhalt|inhaltsverzeichnis|verzeichnis)$/iu', $conventions->contentsTitlePattern());
        self::assertSame('Inhalt', $conventions->defaultContentsTitle);
        self::assertSame('\d{2}\.\d{3,5}\.\d{1,3}', $conventions->businessNumberPattern);
    }

    public function testOtherWordsBuildOtherPatterns(): void
    {
        $conventions = new Conventions(pageWord: 'Page', pageOfWords: ['of'], maxPageNumberDigits: 2);

        self::assertSame(1, preg_match($conventions->pageNumberPattern(), 'Page 3 of 7'));
        self::assertSame(0, preg_match($conventions->pageNumberPattern(), 'Seite 3'));
        self::assertSame(1, preg_match($conventions->labelledPageNumberPattern(), 'Page 12'));
        self::assertSame(0, preg_match($conventions->pageNumberPattern(), '123'));
    }

    public function testTheFingerprintTellsConventionsApart(): void
    {
        self::assertSame((new Conventions())->fingerprint(), (new Conventions())->fingerprint());
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(pageWord: 'Page'))->fingerprint());
        self::assertMatchesRegularExpression('/^[0-9a-f]{12}$/', (new Conventions())->fingerprint());
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testRefusesInvalidValues(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Conventions(...$arguments);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'empty page word' => [['pageWord' => '']];
        yield 'no of words' => [['pageOfWords' => []]];
        yield 'empty of word' => [['pageOfWords' => ['']]];
        yield 'no digits' => [['maxPageNumberDigits' => 0]];
        yield 'no contents titles' => [['contentsTitles' => []]];
        yield 'empty default title' => [['defaultContentsTitle' => '']];
        yield 'broken business number pattern' => [['businessNumberPattern' => '(\d']];
        yield 'empty business number pattern' => [['businessNumberPattern' => '']];
        yield 'no separators' => [['thousandsSeparators' => []]];
        yield 'separator of two characters' => [['thousandsSeparators' => ['ab']]];
        yield 'empty currency word' => [['currencyWords' => ['']]];
        yield 'empty million word' => [['millionWord' => '']];
    }
}
```

- [ ] **Step 2: Run** `vendor/bin/phpunit tests/Unit/Profile/ConventionsTest.php` → FAIL (class missing).

- [ ] **Step 3: Write `src/Profile/Conventions.php`**

```php
<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;

/**
 * The words and patterns of one language and one kind of document that the stages need: how a page number is written,
 * what the table of contents is called, what a business number looks like and how an amount is written. The defaults
 * are those of the documents of the Grosser Rat Basel-Stadt (German, Swiss number format).
 *
 * A profile carries its conventions; the stages that need them get them from there. Words are quoted, so they may
 * contain characters of regular expressions. The business number pattern is the one regular expression a project
 * writes itself (without delimiters).
 */
final readonly class Conventions
{
    /**
     * @param list<string> $pageOfWords          between the page and the page count ("3 / 7", "3 von 7")
     * @param list<string> $contentsTitles       the titles of a table of contents, compared case-insensitively
     * @param list<string> $thousandsSeparators  single characters between groups of three digits
     * @param list<string> $currencyWords        words that may follow an amount
     * @param list<string> $currencyPrefixWords  words that may stand before an amount
     * @param string       $millionWord          follows an amount ("0.5 Mio."); its final dot is optional in the text
     *
     * @throws InvalidArgumentException when a value is empty, a separator is not one character or the business number
     *                                  pattern is not a valid regular expression
     */
    public function __construct(
        public string $pageWord = 'Seite',
        public array $pageOfWords = ['/', 'von'],
        public int $maxPageNumberDigits = 3,
        public array $contentsTitles = ['inhalt', 'inhaltsverzeichnis', 'verzeichnis'],
        public string $defaultContentsTitle = 'Inhalt',
        public string $businessNumberPattern = '\d{2}\.\d{3,5}\.\d{1,3}',
        public array $thousandsSeparators = ['’', '‘', '\'', '´', '.'],
        public array $currencyWords = ['CHF', 'Fr.', 'Franken', 'EUR'],
        public array $currencyPrefixWords = ['CHF', 'Fr.', 'EUR'],
        public string $millionWord = 'Mio.',
    ) {
        $this->check($pageWord !== '', 'pageWord');
        $this->checkWords($pageOfWords, 'pageOfWords');
        $this->check($maxPageNumberDigits >= 1, 'maxPageNumberDigits');
        $this->checkWords($contentsTitles, 'contentsTitles');
        $this->check($defaultContentsTitle !== '', 'defaultContentsTitle');
        $this->check($businessNumberPattern !== '' && @preg_match('/' . $businessNumberPattern . '/u', '') !== false, 'businessNumberPattern');
        $this->checkWords($thousandsSeparators, 'thousandsSeparators');
        $this->check(array_filter($thousandsSeparators, static fn(string $separator): bool => mb_strlen($separator) !== 1) === [], 'thousandsSeparators');
        $this->checkWords($currencyWords, 'currencyWords');
        $this->checkWords($currencyPrefixWords, 'currencyPrefixWords');
        $this->check($millionWord !== '', 'millionWord');
    }

    /** A page number, with or without the word and the page count: "12", "Seite 12", "12 / 40", "Seite 12 von 40". */
    public function pageNumberPattern(): string
    {
        return '/^(?:' . self::quote($this->pageWord) . '\s+)?' . $this->pageNumberCore() . '$/u';
    }

    /** A page number that cannot be anything else: with the page word. */
    public function labelledPageNumberPattern(): string
    {
        return '/^' . self::quote($this->pageWord) . '\s+' . $this->pageNumberCore() . '$/u';
    }

    public function contentsTitlePattern(): string
    {
        return '/^(?:' . implode('|', array_map(self::quote(...), $this->contentsTitles)) . ')$/iu';
    }

    /**
     * A short fingerprint of all values, for the version of a profile that is built with other conventions.
     *
     * @internal
     */
    public function fingerprint(): string
    {
        return substr(hash('sha256', json_encode(get_object_vars($this), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 12);
    }

    /**
     * @internal for the stages: a word as it stands in a regular expression with the delimiter `/`
     */
    public static function quote(string $word): string
    {
        return preg_quote($word, '/');
    }

    private function pageNumberCore(): string
    {
        $digits = '\d{1,' . $this->maxPageNumberDigits . '}';
        $of = implode('|', array_map(self::quote(...), $this->pageOfWords));

        return $digits . '(?:\s*(?:' . $of . ')\s*' . $digits . ')?';
    }

    /**
     * @param list<string> $words
     */
    private function checkWords(array $words, string $parameter): void
    {
        $this->check($words !== [] && array_filter($words, static fn(string $word): bool => $word === '') === [], $parameter);
    }

    private function check(bool $valid, string $parameter): void
    {
        if (!$valid) {
            throw new InvalidArgumentException(sprintf('The convention "%s" is empty or invalid.', $parameter));
        }
    }
}
```

- [ ] **Step 4:** Run the test → PASS. `composer fix:style`, `composer check`.
- [ ] **Step 5: Commit** `Feat: add Conventions with the words and patterns of a profile`

---

### Task 2: `AmountText` takes the conventions

**Files:**
- Modify: `src/Structure/AmountText.php`, `tests/Unit/Structure/AmountTextTest.php`

`AmountText` becomes an instance: `new AmountText(Conventions $conventions = new Conventions())`, with `isAmount()` and `isSeveralAmounts()` as instance methods. The pattern is built in the constructor from the conventions:

- `SEPARATORS` → `implode('', array_map(Conventions::quote(...), $c->thousandsSeparators))` inside `[...]`
- `CURRENCY_WORD` → `(?:` + quoted `currencyWords` joined by `|` + `)`
- prefix → `(?:(?:` + quoted `currencyPrefixWords` joined by `|` + `)\s?)?`
- `Mio\.?` → `preg_quote(rtrim($c->millionWord, '.'), '/') . '\.?'`. A million word without a final dot (`Mio`) then also accepts a dot.

Everything else of the pattern stays as it is (read the current file and keep the regular expression character for character with the default conventions).

- [ ] **Step 1: Test.** Change `AmountTextTest`: every `AmountText::isAmount(...)` becomes `(new AmountText())->isAmount(...)` (same for `isSeveralAmounts`); all existing cases stay and must pass unchanged. Add:

```php
public function testOtherConventionsChangeWhatAnAmountIs(): void
{
    $amount = new AmountText(new Conventions(thousandsSeparators: [' '], currencyWords: ['kr'], currencyPrefixWords: ['kr'], millionWord: 'mn'));

    self::assertTrue($amount->isAmount('1 234 567'));
    self::assertTrue($amount->isAmount('12 kr'));
    self::assertTrue($amount->isAmount('kr 1 200'));
    self::assertTrue($amount->isAmount('0.5 mn'));
    self::assertFalse($amount->isAmount('302’000'));
    self::assertFalse($amount->isAmount('CHF 1'));
}
```

- [ ] **Step 2:** Run → FAIL. **Step 3:** implement. **Step 4:** Run `tests/Unit/Structure/AmountTextTest.php` → PASS. The callers in `TableBuilder` and `HeadingDetector` are changed in Task 3; until then the suite is red for them, so do Tasks 2 and 3 in one working tree and commit once after Task 3 (two commits are fine if the first keeps `composer check` green by adding a temporary static wrapper; do not do that, one commit is simpler).

---

### Task 3: `TableBuilder` and `HeadingDetector` use the instance

**Files:** `src/Structure/TableBuilder.php`, `src/Structure/HeadingDetector.php`, their tests.

- [ ] `TableBuilder::__construct(private readonly LineJoiner $lineJoiner, Conventions $conventions = new Conventions())` creates `$this->amountText = new AmountText($conventions)` (a private readonly property). The three calls (`AmountText::isSeveralAmounts`, two `AmountText::isAmount`; find them with `grep -n "AmountText::" src/Structure/TableBuilder.php`) become `$this->amountText->...`. Calls inside `static` closures: change the closure to a non-static one or pass `$amountText` with `use`; do not make the instance static.
- [ ] `HeadingDetector::__construct(Conventions $conventions = new Conventions())` likewise; its one call in `endsInAnAmountApart` becomes `$this->amountText->isAmount(...)`.
- [ ] **Test (add to `TableBuilderTest` and `HeadingDetectorTest`):** with `new Conventions(thousandsSeparators: [' '])` a column of `1 234 567` is right-aligned numbers (an anchored column) in `TableBuilder`, and a bold line `Gesamtkosten    1 234` is no heading in `HeadingDetector`. Take the structure of an existing amount test of each file as the model; show the failing run first.
- [ ] `composer check`; all old tests unchanged and green. **Commit** `Refactor: let AmountText, TableBuilder and HeadingDetector take the conventions`

---

### Task 4: Page numbers (`RunningHeaderRemover`, `TextReflower`)

**Files:** `src/Structure/RunningHeaderRemover.php`, `src/Structure/TextReflower.php`, `tests/Unit/Structure/RunningHeaderRemoverTest.php`, `tests/Unit/Structure/TextReflowerTest.php`.

- [ ] Replace the two constants of `RunningHeaderRemover` by readonly properties `$pageNumberPattern` and `$labelledPageNumberPattern`, set in a new constructor `__construct(Conventions $conventions = new Conventions())` from `pageNumberPattern()` and `labelledPageNumberPattern()`. `TextReflower::__construct(private readonly LineJoiner $lineJoiner = new LineJoiner(), Conventions $conventions = new Conventions())` keeps `$pageNumberPattern` the same way. Remove the constants.
- [ ] **Tests (first, failing):** in each test class a document whose footer line is `Page 3 of 7` is cleaned with `new Conventions(pageWord: 'Page', pageOfWords: ['of'])` and kept with the default conventions (use the helper methods of the existing tests of the same class to build the draft or the raw text; model it on the existing test that removes `Seite 3 von 7`).
- [ ] `composer check`. **Commit** `Refactor: read the page number words from the conventions`

---

### Task 5: Table of contents and business number

**Files:** `src/Structure/TableOfContentsDetector.php`, `src/Structure/TitleExtractor.php`, `tests/Unit/Structure/TableOfContentsDetectorTest.php`, `tests/Unit/Structure/TitleExtractorTest.php`.

- [ ] `TableOfContentsDetector::__construct(Conventions $conventions = new Conventions())` (it still builds its `LineJoiner`): `TITLE_PATTERN` becomes the property `$titlePattern = $conventions->contentsTitlePattern()`, `DEFAULT_TITLE` becomes `$conventions->defaultContentsTitle`. Remove both constants.
- [ ] `TitleExtractor::__construct(Conventions $conventions = new Conventions())`: `TITLE_PATTERN` becomes `'/^(.+?)\s+' . $number . '(?:\s+(.+))?$/us'` and `ANOTHER_NUMBER_PATTERN` becomes `'/^' . $number . '/u'` with `$number = $conventions->businessNumberPattern`. (Both are built once in the constructor.)
- [ ] **Tests (first):** a table of contents titled `Contents` with the default title `Contents` (`new Conventions(contentsTitles: ['contents'], defaultContentsTitle: 'Contents')`) is found with that title; the default conventions still give `Inhalt` for a list without a title. A first paragraph `Motion about bikes 2026/123 and more words in the title` is taken as the title with `new Conventions(businessNumberPattern: '\d{4}/\d{3}')`, and left alone by the default conventions.
- [ ] `composer check`. **Commit** `Refactor: read the table of contents titles and the business number from the conventions`

---

### Task 6: `Profile` carries the conventions

**Files:** `src/Profile/Profile.php`, `src/PdfConverter.php`, `tests/Unit/Profile/ProfileTest.php`, `tests/Unit/PdfConverterTest.php`.

- [ ] `Profile::__construct(string $name, string $version, array $stages, public Conventions $conventions = new Conventions())`. `withStages()` passes `$this->conventions`; `withIdentity()` too.
- [ ] `Profile::standard(Conventions $conventions = new Conventions())` builds the stages with the conventions: `new RunningHeaderRemover($conventions)`, `new HeadingDetector($conventions)`, `new TableOfContentsDetector($conventions)`, `new TableDetector(new TableBuilder($lineJoiner, $conventions))`, `new TitleExtractor($conventions)`. The version is `self::STANDARD_VERSION` when `$conventions == new Conventions()`, else `self::STANDARD_VERSION . '+' . $conventions->fingerprint()`.
- [ ] `PdfConverter`: `$this->reflower = new TextReflower(conventions: $profile->conventions);`
- [ ] **Tests (first):**
  - `Profile::standard()->version === '1'` and `->conventions == new Conventions()`
  - `Profile::standard(new Conventions(pageWord: 'Page'))->version` starts with `1+` and differs from a profile with other conventions
  - every `with…` method keeps `conventions` (build one profile with other conventions, apply `withIdentity`, `withStageReplaced`, `withStageInsertedBefore`, `withStageInsertedAfter`, `withoutStage` and compare with `assertSame($conventions, ...->conventions)`)
  - `PdfConverterTest`: a plain-text (no layout) document with a footer `Page 1 of 2` loses it with a profile built with those conventions (model it on an existing fallback test of the file; if none exists for page numbers, use `TextReflowerTest` input through the converter's fake extractor as the other tests of the file do).
- [ ] `composer check`. **Commit** `Feat: let a profile carry its conventions`

---

### Task 7: Public API, proof, docs

**Files:** `tests/Unit/PublicApiTest.php`, `README.md`, `CLAUDE.md`, the plan.

- [ ] Add `'PdfReader\Profile\Conventions'` to the public list of `PublicApiTest` (next to `Profile`); run it.
- [ ] **Proof, bs-docs:** commit everything; `bin/corpus run 1.1.0 HEAD --store ../bs-docs/var/corpus` (same invocation as the proof of part 1; look at the notes of Task 12 of `2026-12-05-table-foundations.md` and `bin/corpus` help for the exact options). Expected: 166 documents, 0 changed, guardrails ok. Any change is a failure: find the cause (see the note about `TitleExtractor` above) and report.
- [ ] **Proof, library corpus:** `bin/corpus run 1.1.0 HEAD` (store `var/corpus`): 8 documents unchanged. `bin/corpus tables` on the head snapshot: `3/20 found, 0/20 shapes, exact rows 0/391 (0.0 %), 108 missing numbers`.
- [ ] README: a short section "Conventions" after the settings text: what `Conventions` holds (the table of the spec), `Profile::standard(new Conventions(...))`, the cache version rule, and that the lettered headings and the renderer texts are not part of it. CLAUDE.md: status line "part 2 done", next part 3. Add the proof figures.
- [ ] `composer check`. **Commit** `Docs: describe the conventions of a profile`

### Task 8: Review and release

- [ ] Opus review of the whole branch (superpowers:requesting-code-review against `develop`); fix findings in separate commits.
- [ ] Ask the user, then `git flow feature finish conventions`, `git flow release start 1.2.0`, `git flow release finish 1.2.0`, and ask before the push.
