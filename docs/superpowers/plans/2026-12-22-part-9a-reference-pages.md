# 9A: reference pages and the measure per page Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A number per step of part 9 that says on how many reference pages the right text is in the document and the right text is out: `bin/corpus losses` reports "pages right n/m" against hand-checked reference pages of the four corpora.

**Architecture:** Only the corpus tool changes (`src/Corpus`). The words file of a document gets the loss with a reason per page (which `WordAccount` already counts) and the list of removed text per page. A reference file per corpus names, per page, how many words rightly stay out; a new command compares. It follows the existing reference commands (`frames`, `pages`, `cells`): a reference row, a set that reads the file, a score, a scorer over a snapshot, a report. The reading of documents never changes.

**Tech Stack:** PHP 8.4, PHPUnit, `ext-intl`, poppler (`pdftocairo` to render the pages that are checked by hand).

Spec: `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md` (section "9A"). Open points: `docs/open-points.md`, section "Part 9".

## Rules for every task

- Test first: write the test, see it fail for the right reason, implement, see it pass.
- `composer check` is green before a task is committed.
- Commit messages: `Prefix: imperative`, with the attribution line the session gives.
- Every new class is `@internal`, with the docblock line `@internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).`
- Code follows `docs/coding-guidelines.md`. No word of a language in the code.
- The reading never changes: profile version and `CacheKey::FORMAT_VERSION` stay.
- The private samples: nothing of their content goes into this repository. Their reference file and reference tables are committed in the submodule `docs/private-artefacts` (branch `develop` of that repository), and this repository then records the new submodule commit.
- Branch: `feature/loss-reference-pages` (git flow: `git flow feature start loss-reference-pages`, as a call of its own).
- Models (global rules): `9Aa` to `9Ae` are implementation with judgement (`opus`, `medium`); the check of the reference pages in `9Ag` is a judgement on results (`fable`, `high`); the review at the end is `fable`, `high`.

The four corpora and their options, used in `9Af` to `9Ai`:

| Corpus | Options of `bin/corpus` |
| --- | --- |
| library (8) | none |
| general (65) | `--corpus general` |
| bs-docs (166) | `--store ../bs-docs/var/corpus` (as in the plans before; `losses` also takes `--losses tests/Corpus/losses-bsdocs.tsv`) |
| private (5) | `--manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private` |

## File structure

| File | Responsibility |
| --- | --- |
| `src/Corpus/WordsJsonFormatter.php` | Writes `lossWithReasonByPage` and `removedTextsByPage` for listed states (`9Aa`) |
| `src/Corpus/WordScore.php` | Reads `lossWithReasonByPage` (`9Aa`) |
| `src/Corpus/LossReference.php` (new) | One row of the reference (`9Ab`) |
| `src/Corpus/LossReferenceSet.php` (new) | Reads and validates a reference file (`9Ab`) |
| `src/Corpus/LossScore.php` (new) | The result for one reference page (`9Ac`) |
| `src/Corpus/SnapshotLossScorer.php` (new) | Scores the reference pages against the words files of a snapshot (`9Ac`) |
| `src/Corpus/LossMeasureReport.php` (new) | The printed result (`9Ad`) |
| `src/Corpus/CorpusCommand.php` | The command `losses` (`9Ae`) |
| `tests/Corpus/losses.tsv`, `tests/Corpus/general/losses.tsv`, `tests/Corpus/losses-bsdocs.tsv` (new) | The references of the public corpora (`9Ag`) |
| `docs/private-artefacts/quality-review-samples/losses.tsv`, `.../tables/` (new, private) | The reference and the two reference tables of the private samples (`9Ag` and `9Ah`) |

---

### Task 9Aa: the loss per page and the removed text in the words file

**Files:**
- Modify: `src/Corpus/WordsJsonFormatter.php` (method `json`, class docblock)
- Modify: `src/Corpus/WordScore.php` (constructor, `fromJson`)
- Modify: `bin/corpus-structure` (docblock only, the paragraph on `<id>.words.json`)
- Test: `tests/Unit/Corpus/WordsJsonFormatterTest.php`, `tests/Unit/Corpus/WordScoreTest.php`

- [x] **9Aa.alpha: write the failing tests of the formatter**

Add to `WordsJsonFormatterTest` (it has the helpers `entry()` and `decode()`):

```php
    public function testAListedDocumentNamesItsLossWithAReasonAndItsRemovedTextsPerPage(): void
    {
        $source = WordBag::fromTexts([1 => 'Der Rat 7', 2 => 'Strasse tagt quer']);
        $reading = WordBag::fromTexts([1 => 'Der Rat', 2 => 'tagt']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $source, [
            ['name' => 'reading', 'words' => $reading, 'removed' => [
                self::entry(1, '7', 'page-number', false),
                self::entry(2, 'Strasse', 'rotated', true),
                self::entry(2, 'quer', 'text-of-a-graphic', true),
            ]],
            ['name' => 'end', 'words' => $reading],
        ], []));

        self::assertSame([2 => ['rotated' => 1, 'text-of-a-graphic' => 1]], $data['lossWithReasonByPage']);
        self::assertSame([
            1 => [['reason' => 'page-number', 'isLoss' => false, 'text' => '7']],
            2 => [
                ['reason' => 'rotated', 'isLoss' => true, 'text' => 'Strasse'],
                ['reason' => 'text-of-a-graphic', 'isLoss' => true, 'text' => 'quer'],
            ],
        ], $data['removedTextsByPage']);
    }

    public function testAListedDocumentWithoutRemovedTextWritesEmptyObjects(): void
    {
        $words = WordBag::fromTexts([1 => 'Der Rat']);

        $json = WordsJsonFormatter::json('layout', $words, [
            ['name' => 'reading', 'words' => $words, 'removed' => []],
            ['name' => 'end', 'words' => $words],
        ], []);

        self::assertStringContainsString('"lossWithReasonByPage": {}', $json);
        self::assertStringContainsString('"removedTextsByPage": {}', $json);
    }

    public function testAStateWithoutTheListNamesNoLossPerPage(): void
    {
        $words = WordBag::fromTexts([1 => 'Der Rat']);

        $data = $this->decode(WordsJsonFormatter::json('layout', $words, [['name' => 'end', 'words' => $words]], []));

        self::assertArrayNotHasKey('lossWithReasonByPage', $data);
        self::assertArrayNotHasKey('removedTextsByPage', $data);
    }
```

- [x] **9Aa.beta: run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Corpus/WordsJsonFormatterTest.php --filter 'PerPage|EmptyObjects'`
Expected: 3 tests, the first two fail with "Undefined array key" or a failed string assertion; the third passes already (it pins that an unlisted state stays as it is).

- [x] **9Aa.gamma: implement in `WordsJsonFormatter`**

In `json()`, after the `$data = [...]` array and before the `return`:

```php
        if ($steps->isListed) {
            $data['lossWithReasonByPage'] = self::lossWithReasonByPage($account->lostWithReasonByPage);
            $data['removedTextsByPage'] = self::listRemovedTextsByPage($steps->entries);
        }
```

New private methods:

```php
    /**
     * The words lost with a reason on every page that lost some, by page number and reason, as JSON objects.
     *
     * @param array<int, array<string, int>> $lossByPage page => reason => words
     */
    private static function lossWithReasonByPage(array $lossByPage): object
    {
        $pages = [];

        foreach ($lossByPage as $page => $byReason) {
            $counted = array_filter($byReason, static fn(int $count): bool => $count > 0);

            if ($counted !== []) {
                ksort($counted, SORT_STRING);
                $pages[$page] = (object) $counted;
            }
        }

        ksort($pages);

        return (object) $pages;
    }

    /**
     * Every listed entry of all states by its page, in the order the states listed them: what a person reads beside the
     * page to see what was removed there. Not capped (a long report lists a few thousand entries).
     *
     * @param list<ListedEntry> $entries
     */
    private static function listRemovedTextsByPage(array $entries): object
    {
        $pages = [];

        foreach ($entries as $entry) {
            $pages[$entry['page']][] = ['reason' => $entry['reason'], 'isLoss' => $entry['isLoss'], 'text' => $entry['text']];
        }

        ksort($pages);

        return (object) $pages;
    }
```

Add to the class docblock, after the paragraph that explains `lossWithReason`: "A listed document also names `lossWithReasonByPage` (page, then reason, then the words lost with that reason on the page; the pages of a reason add up to its count in `lossWithReason`) and `removedTextsByPage` (page, then every listed entry of all states with its reason, whether it is a loss, and its text). A state without the list has neither key."

Add one sentence to the paragraph on `<id>.words.json` in the docblock of `bin/corpus-structure`: "For such a state the words file also names the loss with a reason and the removed texts per page (`lossWithReasonByPage`, `removedTextsByPage`)."

- [x] **9Aa.delta: run the formatter tests**

Run: `vendor/bin/phpunit tests/Unit/Corpus/WordsJsonFormatterTest.php`
Expected: all pass.

- [x] **9Aa.epsilon: write the failing tests of `WordScore`**

Add to `WordScoreTest` (its `json()` takes changes of the default file):

```php
    public function testReadsTheLossWithAReasonPerPage(): void
    {
        $score = WordScore::fromJson('doc', self::json(['listed' => true, 'lossWithReasonByPage' => [
            '12' => ['text-of-a-graphic' => 2, 'rotated' => 1],
            '3' => ['rotated' => 5],
        ]]));

        self::assertNotNull($score);
        self::assertSame([3 => ['rotated' => 5], 12 => ['rotated' => 1, 'text-of-a-graphic' => 2]], $score->lossWithReasonByPage);
    }

    public function testAFileWithoutTheLossPerPageHasNone(): void
    {
        $score = WordScore::fromJson('doc', self::json(['listed' => true]));

        self::assertNotNull($score);
        self::assertNull($score->lossWithReasonByPage);
    }

    public function testAWronglyTypedLossPerPageIsNoScore(): void
    {
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => ['3' => 'many']])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => ['three' => ['rotated' => 1]]])));
        self::assertNull(WordScore::fromJson('doc', self::json(['lossWithReasonByPage' => 'none'])));
    }
```

Run: `vendor/bin/phpunit tests/Unit/Corpus/WordScoreTest.php --filter LossPerPage`
Expected: FAIL ("Undefined property" and a score where null is expected).

- [x] **9Aa.zeta: implement in `WordScore`**

Constructor: add as the last parameter, after `$error` (so that no positional caller moves):

```php
        public ?array $lossWithReasonByPage = null,
```

with the docblock line `@param array<int, array<string, int>>|null $lossWithReasonByPage page => reason => words lost with that reason, by page number; null when the words file names none (a state without the list, or a snapshot written before the file had it)`.

In `fromJson`, beside the other readers:

```php
        $hasLossByPage = array_key_exists('lossWithReasonByPage', $data);
        $lossWithReasonByPage = $hasLossByPage ? self::readLossWithReasonByPage($data['lossWithReasonByPage']) : [];
```

Add `|| $lossWithReasonByPage === null` to the condition that returns null, and pass `lossWithReasonByPage: $hasLossByPage ? $lossWithReasonByPage : null` as a named argument at the end of `new self(...)`.

New private method:

```php
    /**
     * @return array<int, array<string, int>>|null page => reason => words, by page number; null when wrongly typed
     */
    private static function readLossWithReasonByPage(mixed $pages): ?array
    {
        if (!is_array($pages)) {
            return null;
        }

        $read = [];

        foreach ($pages as $page => $counts) {
            $byReason = self::readLossWithReason($counts);

            // json_decode turns a key of digits into an int; any other key is no page.
            if (!is_int($page) || $byReason === null) {
                return null;
            }

            $read[$page] = $byReason;
        }

        ksort($read);

        return $read;
    }
```

- [x] **9Aa.eta: run the tests and the check**

Run: `vendor/bin/phpunit tests/Unit/Corpus` then `composer check`
Expected: all pass, check green.

- [x] **9Aa.theta: commit**

```bash
git add src/Corpus/WordsJsonFormatter.php src/Corpus/WordScore.php bin/corpus-structure tests/Unit/Corpus/WordsJsonFormatterTest.php tests/Unit/Corpus/WordScoreTest.php
git commit -m "Feat: name the loss with a reason and the removed text per page in the words file"
```

---

### Task 9Ab: the reference file

**Files:**
- Create: `src/Corpus/LossReference.php`, `src/Corpus/LossReferenceSet.php`
- Test: `tests/Unit/Corpus/LossReferenceSetTest.php`

A reference file is tab separated with `#` comment lines and one line per page: document id, PDF page, case, words out, words lost, note.

- [x] **9Ab.alpha: write the failing test**

Create `tests/Unit/Corpus/LossReferenceSetTest.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LossReferenceSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LossReferenceSetTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/pdf-reader-losses-' . bin2hex(random_bytes(6)) . '.tsv';
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testParsesAPageThatMustBeReadAndAPageWithLabels(): void
    {
        file_put_contents($this->file, "# header\n"
            . "doc-a\t30\tsideways-page\t0\t0\ta table set sideways\n"
            . "\n"
            . "doc-b\t3\tdiagram\t27\t2\tlabels of a diagram\n");

        $references = LossReferenceSet::fromFile($this->file);

        self::assertCount(2, $references);
        self::assertSame(['doc-a', 30, 'sideways-page', 0, 0, 'a table set sideways'], [
            $references[0]->documentId, $references[0]->pdfPage, $references[0]->case,
            $references[0]->wordsOut, $references[0]->wordsLost, $references[0]->note,
        ]);
        self::assertSame([27, 2], [$references[1]->wordsOut, $references[1]->wordsLost]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformedLines(): iterable
    {
        yield 'too few fields' => ["doc\t3\tdiagram\t27\t0\n", 'needs 6 fields'];
        yield 'no document id' => ["do c\t3\tdiagram\t27\t0\tnote\n", 'is no document id'];
        yield 'page zero' => ["doc\t0\tdiagram\t27\t0\tnote\n", 'the page must be a whole number above 0'];
        yield 'unknown case' => ["doc\t3\tpicture\t27\t0\tnote\n", '"picture" is no case'];
        yield 'words out no number' => ["doc\t3\tdiagram\tmany\t0\tnote\n", 'the words out must be a whole number'];
        yield 'words lost negative' => ["doc\t3\tdiagram\t27\t-1\tnote\n", 'the words lost must be a whole number'];
        yield 'a page twice' => ["doc\t3\tdiagram\t27\t0\tnote\ndoc\t3\tform\t0\t0\tnote\n", 'page 3 of "doc" stands twice'];
    }

    #[DataProvider('malformedLines')]
    public function testAMalformedLineIsRefusedWithItsNumber(string $content, string $message): void
    {
        file_put_contents($this->file, $content);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        LossReferenceSet::fromFile($this->file);
    }

    public function testAMissingFileIsNamed(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('the reference of losses cannot be read at');

        LossReferenceSet::fromFile($this->file);
    }
}
```

- [x] **9Ab.beta: run it and see it fail**

Run: `vendor/bin/phpunit tests/Unit/Corpus/LossReferenceSetTest.php`
Expected: FAIL, class `PdfReader\Corpus\LossReferenceSet` not found.

- [x] **9Ab.gamma: implement**

Create `src/Corpus/LossReference.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * What a page should show in the measure of losses: how many of its words rightly stay out of the document with a reason
 * of part 9 (rotated, text of a graphic) and how many may be lost without a reason (the known blur of the measure on
 * that page). The case names what stands on the page; the check does not depend on it.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class LossReference
{
    public function __construct(
        public string $documentId,
        public int $pdfPage,
        public string $case,
        public int $wordsOut,
        public int $wordsLost,
        public string $note,
    ) {}
}
```

Create `src/Corpus/LossReferenceSet.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of losses: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, case, words out, words lost, note). "Words out" is how many words of the page rightly stay out of the document
 * with a reason of part 9 (0 for a page that must be read in full, the number of label words for a page with a real
 * graphic); "words lost" is how many may be lost without a reason. A page stands once.
 *
 * The cases: a page set sideways, rotated margin furniture, a rotated label of a graphic, a single rotated label beside
 * the text, a watermark, upright text taken for rotated, a form, body text on a background panel, a sidebar on a tint,
 * the labels of a diagram.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LossReferenceSet
{
    public const array CASES = [
        'sideways-page', 'margin-furniture', 'graphic-label', 'side-label', 'watermark',
        'not-rotated', 'form', 'panel-text', 'sidebar', 'diagram',
    ];

    private const int FIELDS = 6;
    private const string FILE_NAME = 'the reference of losses';
    private const string PAGE_PATTERN = '/^[1-9]\d*$/D';
    private const string COUNT_PATTERN = '/^(0|[1-9]\d*)$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<LossReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s cannot be read at "%s"', self::FILE_NAME, $path));
        }

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        $references = [];
        $seen = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, $content) ?: [] as $index => $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $reference = self::parseLine($line, $index + 1);
            $key = $reference->documentId . "\t" . $reference->pdfPage;

            if (isset($seen[$key])) {
                throw new \InvalidArgumentException(sprintf('Line %d of %s: page %d of "%s" stands twice', $index + 1, self::FILE_NAME, $reference->pdfPage, $reference->documentId));
            }

            $seen[$key] = true;
            $references[] = $reference;
        }

        return $references;
    }

    private static function parseLine(string $line, int $number): LossReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $case, $wordsOut, $wordsLost, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::PAGE_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        if (!in_array($case, self::CASES, true)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no case (%s)', $number, self::FILE_NAME, $case, implode(', ', self::CASES)));
        }

        return new LossReference(
            $documentId,
            (int) $page,
            $case,
            self::parseCount($wordsOut, 'words out', $number),
            self::parseCount($wordsLost, 'words lost', $number),
            $note,
        );
    }

    private static function parseCount(string $count, string $name, int $number): int
    {
        if (preg_match(self::COUNT_PATTERN, $count) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the %s must be a whole number', $number, self::FILE_NAME, $name));
        }

        return (int) $count;
    }
}
```

- [x] **9Ab.delta: run the test and the check**

Run: `vendor/bin/phpunit tests/Unit/Corpus/LossReferenceSetTest.php` then `composer check`
Expected: PASS (9 tests), check green. `tests/Unit/PublicApiTest.php` passes because both classes are `@internal`.

- [x] **9Ab.epsilon: commit**

```bash
git add src/Corpus/LossReference.php src/Corpus/LossReferenceSet.php tests/Unit/Corpus/LossReferenceSetTest.php
git commit -m "Feat: read the reference of losses per page"
```

---

### Task 9Ac: scoring a snapshot

**Files:**
- Create: `src/Corpus/LossScore.php`, `src/Corpus/SnapshotLossScorer.php`
- Test: `tests/Unit/Corpus/SnapshotLossScorerTest.php`

A page is right when the words lost on it with the reasons `rotated` and `text-of-a-graphic` equal "words out" and the words lost without a reason are at most "words lost". A page is not measured (neither right nor wrong) when its document has no readable words file, no numbers (no text, failed measure), or no loss per page (a state without the list of removed text, or a snapshot written before `9Aa`).

- [x] **9Ac.alpha: write the failing test**

Create `tests/Unit/Corpus/SnapshotLossScorerTest.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LossReference;
use PdfReader\Corpus\LossScore;
use PdfReader\Corpus\SnapshotLossScorer;
use PHPUnit\Framework\TestCase;

final class SnapshotLossScorerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/losses-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testAPageIsRightWhenItsWordsOutAreTheExpectedOnesAndNothingElseIsLost(): void
    {
        $this->writeWords('doc', [
            'lossWithReasonByPage' => ['3' => ['rotated' => 20, 'text-of-a-graphic' => 7, 'unreadably-small' => 4], '5' => ['rotated' => 9]],
            'lostCountByPage' => ['4' => 2, '6' => 1],
        ]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [
            new LossReference('doc', 3, 'diagram', 27, 0, 'the other reason does not count'),
            new LossReference('doc', 5, 'sideways-page', 0, 0, 'must be read, 9 words are out'),
            new LossReference('doc', 4, 'form', 0, 0, 'nothing out, but 2 words lost without a reason'),
            new LossReference('doc', 6, 'form', 0, 1, 'one lost word is the known blur'),
            new LossReference('doc', 7, 'form', 0, 0, 'a page without any loss'),
        ]);

        self::assertSame([true, false, false, true, true], array_map(static fn(LossScore $score): bool => $score->isRight, $scores));
        self::assertSame([27, 9, 0, 0, 0], array_map(static fn(LossScore $score): ?int => $score->measuredWordsOut, $scores));
        self::assertSame([0, 0, 2, 1, 0], array_map(static fn(LossScore $score): ?int => $score->measuredWordsLost, $scores));
        self::assertSame([true, true, true, true, true], array_map(static fn(LossScore $score): bool => $score->isMeasured, $scores));
    }

    public function testADocumentWithoutAWordsFileIsNotMeasured(): void
    {
        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'diagram', 27, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
        self::assertFalse($scores[0]->isRight);
        self::assertNull($scores[0]->measuredWordsOut);
        self::assertNull($scores[0]->measuredWordsLost);
    }

    public function testAWordsFileWithoutTheLossPerPageIsNotMeasured(): void
    {
        $this->writeWords('doc', ['lostCountByPage' => []]);

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    public function testADocumentWhoseMeasureFailedIsNotMeasured(): void
    {
        file_put_contents($this->directory . '/doc.words.json', json_encode(['path' => 'failed', 'error' => 'RuntimeException: no']));

        $scores = (new SnapshotLossScorer())->scores($this->directory, [new LossReference('doc', 3, 'form', 0, 0, '')]);

        self::assertFalse($scores[0]->isMeasured);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function writeWords(string $id, array $changes): void
    {
        file_put_contents($this->directory . '/' . $id . '.words.json', WordScoreTest::json(['listed' => true, ...$changes]));
    }
}
```

- [x] **9Ac.beta: run it and see it fail**

Run: `vendor/bin/phpunit tests/Unit/Corpus/SnapshotLossScorerTest.php`
Expected: FAIL, class `PdfReader\Corpus\SnapshotLossScorer` not found.

- [x] **9Ac.gamma: implement**

Create `src/Corpus/LossScore.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the measure of losses for one reference page: the words of the page that are out with a reason of part 9
 * and those lost without a reason, both null when the document of the page was not measured.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class LossScore
{
    public function __construct(
        public LossReference $reference,
        public ?int $measuredWordsOut,
        public ?int $measuredWordsLost,
        public bool $isMeasured,
        public bool $isRight,
    ) {}

    public static function notMeasured(LossReference $reference): self
    {
        return new self($reference, null, null, false, false);
    }
}
```

Create `src/Corpus/SnapshotLossScorer.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads the `<id>.words.json` files of a snapshot and scores the reference pages of losses against them. A page is
 * right when the words lost on it with a reason of part 9 are exactly the words that rightly stay out, and it loses
 * no more words without a reason than the reference allows: so a page whose words merely vanish is not right.
 *
 * A page whose document has no readable words file, no numbers, or no loss per page (a state without the list of
 * removed text, a snapshot from before the words file named it) is not measured, never wrong.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class SnapshotLossScorer
{
    /** The reasons of the list of removed text that part 9 is about (`RemovalReason`). */
    public const array REASONS = ['rotated', 'text-of-a-graphic'];

    /**
     * @param list<LossReference> $references
     *
     * @return list<LossScore> one score per reference page, in the order of the references
     */
    public function scores(string $snapshotDirectory, array $references): array
    {
        $documents = [];
        $scores = [];

        foreach ($references as $reference) {
            if (!array_key_exists($reference->documentId, $documents)) {
                $documents[$reference->documentId] = $this->readWords($snapshotDirectory, $reference->documentId);
            }

            $scores[] = $this->score($reference, $documents[$reference->documentId]);
        }

        return $scores;
    }

    private function readWords(string $snapshotDirectory, string $id): ?WordScore
    {
        $json = @file_get_contents($snapshotDirectory . '/' . $id . SnapshotWordScorer::WORDS_SUFFIX);

        return $json === false ? null : WordScore::fromJson($id, $json);
    }

    private function score(LossReference $reference, ?WordScore $words): LossScore
    {
        if ($words === null || !$words->hasNumbers() || $words->lossWithReasonByPage === null) {
            return LossScore::notMeasured($reference);
        }

        $byReason = $words->lossWithReasonByPage[$reference->pdfPage] ?? [];
        $wordsOut = array_sum(array_map(static fn(string $reason): int => $byReason[$reason] ?? 0, self::REASONS));
        $wordsLost = $words->lostCountByPage[$reference->pdfPage] ?? 0;

        return new LossScore($reference, $wordsOut, $wordsLost, true, $wordsOut === $reference->wordsOut && $wordsLost <= $reference->wordsLost);
    }
}
```

- [x] **9Ac.delta: run the test and the check**

Run: `vendor/bin/phpunit tests/Unit/Corpus/SnapshotLossScorerTest.php` then `composer check`
Expected: PASS (4 tests), check green.

- [x] **9Ac.epsilon: commit**

```bash
git add src/Corpus/LossScore.php src/Corpus/SnapshotLossScorer.php tests/Unit/Corpus/SnapshotLossScorerTest.php
git commit -m "Feat: score the reference pages of losses against a snapshot"
```

---

### Task 9Ad: the report

**Files:**
- Create: `src/Corpus/LossMeasureReport.php`
- Test: `tests/Unit/Corpus/LossMeasureReportTest.php`

The report prints a line per reference page (a wrong page is marked ` *`, a page not measured says so) and a summary: pages right of the measured pages, the same per case in the order of `LossReferenceSet::CASES` (only cases that have pages), and the pages not measured.

- [x] **9Ad.alpha: write the failing test**

Create `tests/Unit/Corpus/LossMeasureReportTest.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LossMeasureReport;
use PdfReader\Corpus\LossReference;
use PdfReader\Corpus\LossScore;
use PHPUnit\Framework\TestCase;

final class LossMeasureReportTest extends TestCase
{
    public function testPrintsALinePerPageAndCountsThePagesRightPerCase(): void
    {
        $scores = [
            new LossScore(new LossReference('doc-a', 30, 'sideways-page', 0, 0, ''), 120, 0, true, false),
            new LossScore(new LossReference('doc-b', 3, 'diagram', 27, 0, ''), 27, 0, true, true),
            new LossScore(new LossReference('doc-b', 4, 'diagram', 27, 1, ''), 27, 3, true, false),
            LossScore::notMeasured(new LossReference('doc-c', 1, 'form', 0, 0, '')),
        ];

        $text = (new LossMeasureReport())->render($scores);

        self::assertSame(
            "document  page  case           expected        measured\n"
            . "doc-a     30    sideways-page  out 0           out 120 *\n"
            . "doc-b     3     diagram        out 27          out 27\n"
            . "doc-b     4     diagram        out 27, lost 1  out 27, lost 3 *\n"
            . "doc-c     1     form           out 0           not measured\n"
            . "summary: pages right: 1/3; sideways-page 0/1, diagram 1/2; not measured: 1 (doc-c 1)\n",
            $text,
        );
    }

    public function testWithoutPagesNotMeasuredTheSummaryEndsAfterTheCases(): void
    {
        $scores = [new LossScore(new LossReference('doc', 2, 'form', 0, 0, ''), 0, 0, true, true)];

        self::assertStringEndsWith("summary: pages right: 1/1; form 1/1\n", (new LossMeasureReport())->render($scores));
    }

    public function testWithoutReferencesTheSummaryCountsNothing(): void
    {
        self::assertStringEndsWith("summary: pages right: 0/0\n", (new LossMeasureReport())->render([]));
    }
}
```

- [x] **9Ad.beta: run it and see it fail**

Run: `vendor/bin/phpunit tests/Unit/Corpus/LossMeasureReportTest.php`
Expected: FAIL, class `PdfReader\Corpus\LossMeasureReport` not found.

- [x] **9Ad.gamma: implement**

Create `src/Corpus/LossMeasureReport.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The printed result of the measure of losses: a line per reference page and a summary with the pages right in total
 * and per case. A page that was not measured counts for no figure and is named at the end.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LossMeasureReport
{
    private const string COLUMN_SEPARATOR = '  ';
    private const array HEADER = ['document', 'page', 'case', 'expected', 'measured'];
    private const string WRONG_MARK = ' *';
    private const string NOT_MEASURED = 'not measured';

    /**
     * @param list<LossScore> $scores
     */
    public function render(array $scores): string
    {
        $rows = [self::HEADER];

        foreach ($scores as $score) {
            $rows[] = [
                $score->reference->documentId,
                (string) $score->reference->pdfPage,
                $score->reference->case,
                $this->describe($score->reference->wordsOut, $score->reference->wordsLost),
                $this->describeMeasured($score),
            ];
        }

        return $this->alignedLines($rows) . $this->summaryOf($scores);
    }

    private function describeMeasured(LossScore $score): string
    {
        if ($score->measuredWordsOut === null || $score->measuredWordsLost === null) {
            return self::NOT_MEASURED;
        }

        return $this->describe($score->measuredWordsOut, $score->measuredWordsLost) . ($score->isRight ? '' : self::WRONG_MARK);
    }

    private function describe(int $wordsOut, int $wordsLost): string
    {
        return $wordsLost === 0 ? sprintf('out %d', $wordsOut) : sprintf('out %d, lost %d', $wordsOut, $wordsLost);
    }

    /**
     * @param list<LossScore> $scores
     */
    private function summaryOf(array $scores): string
    {
        $measured = array_values(array_filter($scores, static fn(LossScore $score): bool => $score->isMeasured));
        $parts = [sprintf('pages right: %s', $this->rightOf($measured))];
        $cases = [];

        foreach (LossReferenceSet::CASES as $case) {
            $ofTheCase = array_values(array_filter($measured, static fn(LossScore $score): bool => $score->reference->case === $case));

            if ($ofTheCase !== []) {
                $cases[] = sprintf('%s %s', $case, $this->rightOf($ofTheCase));
            }
        }

        if ($cases !== []) {
            $parts[] = implode(', ', $cases);
        }

        $notMeasured = array_values(array_filter($scores, static fn(LossScore $score): bool => !$score->isMeasured));

        if ($notMeasured !== []) {
            $pages = array_map(static fn(LossScore $score): string => sprintf('%s %d', $score->reference->documentId, $score->reference->pdfPage), $notMeasured);
            $parts[] = sprintf('not measured: %d (%s)', count($notMeasured), implode(', ', $pages));
        }

        return 'summary: ' . implode('; ', $parts) . "\n";
    }

    /**
     * @param list<LossScore> $scores
     */
    private function rightOf(array $scores): string
    {
        return sprintf('%d/%d', count(array_filter($scores, static fn(LossScore $score): bool => $score->isRight)), count($scores));
    }

    /**
     * @param non-empty-list<list<string>> $rows
     */
    private function alignedLines(array $rows): string
    {
        $last = count($rows[0]) - 1;
        $widths = [];

        foreach (array_keys($rows[0]) as $column) {
            $widths[$column] = max(array_map(static fn(array $row): int => strlen($row[$column]), $rows));
        }

        $text = '';

        foreach ($rows as $row) {
            $cells = [];

            foreach ($row as $column => $cell) {
                $cells[] = $column === $last ? $cell : str_pad($cell, $widths[$column]);
            }

            $text .= implode(self::COLUMN_SEPARATOR, $cells) . "\n";
        }

        return $text;
    }
}
```

`alignedLines` is the same as in `FrameMeasureReport`, `PageMeasureReport` and the other reports of the tool, each of which has its own copy. Keep the copy; do not refactor the other reports in this plan.

- [x] **9Ad.delta: run the test and the check**

Run: `vendor/bin/phpunit tests/Unit/Corpus/LossMeasureReportTest.php` then `composer check`
Expected: PASS (3 tests), check green. If the first test fails only in column widths, the expected text of the test is what counts: the columns are padded to the widest cell, two spaces apart, the last column is not padded.

- [x] **9Ad.epsilon: commit**

```bash
git add src/Corpus/LossMeasureReport.php tests/Unit/Corpus/LossMeasureReportTest.php
git commit -m "Feat: report the pages right of the reference of losses"
```

---

### Task 9Ae: the command `losses`

**Files:**
- Modify: `src/Corpus/CorpusCommand.php` (class docblock, `OWN_OPTIONS`, the `match` in `run`, the usage line, a new method)
- Modify: `tests/Corpus/general/README.md` (section "Commands")
- Test: `tests/Unit/Corpus/CorpusCommandTest.php`

`bin/corpus losses [A] [--losses FILE]` measures a snapshot (default: the head of the last run) against the reference of losses. The default reference is the file `losses.tsv` beside the manifest: `tests/Corpus/losses.tsv` for the library corpus, `tests/Corpus/general/losses.tsv` with `--corpus general`, the file beside the manifest named with `--manifest`.

- [x] **9Ae.alpha: write the failing tests**

Add to `CorpusCommandTest` (it has `makeSnapshot()`, `runCommand()`, which passes `--manifest <dir>/manifest.tsv --store <dir>/store`, and `$this->directory`):

```php
    public function testLossesMeasuresANamedSnapshotAgainstTheReference(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.words.json', WordScoreTest::json([
            'listed' => true,
            'lossWithReasonByPage' => ['3' => ['rotated' => 27]],
            'lostCountByPage' => [],
        ]));
        file_put_contents($this->directory . '/reference.tsv', "# header\ndoc\t3\tdiagram\t27\t0\tlabels\ndoc\t4\tform\t0\t0\tread\nother\t1\tform\t0\t0\tno file\n");

        [$status, $output] = $this->runCommand(['losses', 'one', '--losses', $this->directory . '/reference.tsv']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 2/2; form 1/1, diagram 1/1; not measured: 1 (other 1)', $output);
    }

    public function testLossesTakesTheReferenceBesideTheManifestByDefault(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);
        $store = new CorpusStore($this->directory . '/store');
        file_put_contents($store->snapshotDirectory('one') . '/doc.words.json', WordScoreTest::json(['listed' => true, 'lossWithReasonByPage' => [], 'lostCountByPage' => []]));
        file_put_contents($this->directory . '/losses.tsv', "doc\t1\tform\t0\t0\tread\n");

        [$status, $output] = $this->runCommand(['losses', 'one']);

        self::assertSame(0, $status);
        self::assertStringContainsString('summary: pages right: 1/1; form 1/1', $output);
    }

    public function testLossesWithoutAReferenceFileIsABadCall(): void
    {
        $this->makeSnapshot('one', ['doc' => ['x']]);

        [$status, , $errors] = $this->runCommand(['losses', 'one']);

        self::assertSame(2, $status);
        self::assertStringContainsString('the reference of losses cannot be read at', $errors);
    }

    public function testLossesTakesAtMostOneSnapshot(): void
    {
        [$status, , $errors] = $this->runCommand(['losses', 'one', 'two']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Name at most one snapshot: "losses [A]".', $errors);
    }

    public function testOnlyLossesKnowsTheLossesOption(): void
    {
        [$status, , $errors] = $this->runCommand(['diff', 'a', 'a', '--losses', 'tests/Corpus/losses.tsv']);

        self::assertSame(2, $status);
        self::assertStringContainsString('Unknown option --losses', $errors);
    }
```

`losses` only takes the directory of the manifest path for its default reference and never reads the manifest itself, so the tests need no manifest file.

- [x] **9Ae.beta: run them and see them fail**

Run: `vendor/bin/phpunit tests/Unit/Corpus/CorpusCommandTest.php --filter Losses`
Expected: FAIL (exit code 2 with the usage line, because the command is unknown).

- [x] **9Ae.gamma: implement**

In `CorpusCommand`:

- `OWN_OPTIONS`: add `'losses' => ['losses'],` after `'cells'`.
- New constant: `private const LOSSES_FILE = 'losses.tsv';`
- In the `match` of `run()`: `'losses' => $this->measureLosses($parsed, $store),` after `'cells'`.
- The usage line (the `$this->error('Commands: ...')` text): add `, losses [A] [--losses FILE]` after `cells [A] [--cells FILE]`.
- The class docblock: after the entry of `cells`, in the same layout:

```
 *   losses [A] [--losses FILE]                   measure what a snapshot leaves out on the reference pages of losses: per
 *                                                page the words out with a reason of part 9 (rotated, text of a graphic)
 *                                                and the words lost without a reason, against the reference (default:
 *                                                losses.tsv beside the manifest; head of the last run)
```

- New method, after `measureFrames`:

```php
    private function measureLosses(ArgumentList $arguments, CorpusStore $store): int
    {
        if (count($arguments->words) > 1) {
            throw new \InvalidArgumentException('Name at most one snapshot: "losses [A]".');
        }

        $names = $arguments->words === [] ? $this->snapshotNamesOrHeadOfTheLastRun($arguments, $store, $arguments->command) : $arguments->words;
        $references = LossReferenceSet::fromFile($arguments->option('losses') ?? dirname($this->manifestPath($arguments)) . '/' . self::LOSSES_FILE);
        $directory = $this->snapshotDirectory($store, $names[0]);

        $this->say((new LossMeasureReport())->render((new SnapshotLossScorer())->scores($directory, $references)));

        return 0;
    }
```

In `tests/Corpus/general/README.md`, section "Commands", add to the code block:

```sh
php bin/corpus losses --corpus general                   # the reference pages of losses of the last run (tests/Corpus/general/losses.tsv)
```

- [x] **9Ae.delta: run the tests and the check**

Run: `vendor/bin/phpunit tests/Unit/Corpus/CorpusCommandTest.php` then `composer check`
Expected: all pass, check green.

- [x] **9Ae.epsilon: commit**

```bash
git add src/Corpus/CorpusCommand.php tests/Unit/Corpus/CorpusCommandTest.php tests/Corpus/general/README.md
git commit -m "Feat: add the command losses to the corpus tool"
```

---

### Task 9Af: fresh snapshots of the four corpora

No code. The words files of the snapshots written so far have no loss per page; a run of the branch writes them.

- [x] **9Af.alpha: run the four corpora**

Each as a call of its own, from the repository root:

```bash
php bin/corpus run develop HEAD
php bin/corpus run develop HEAD --corpus general
php bin/corpus run develop HEAD --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
php bin/corpus run develop HEAD --store ../bs-docs/var/corpus
```

Expected for each: 0 changed documents (8, 65, 5, 166), no violation. The worker script and the classes of `src/Corpus` are those of the branch for both states, so the head snapshot carries the new keys (`losses` reads the head of the last run). If the run on the store of bs-docs is refused by the permission check of the session, do not work around it: stop there, say so to the owner, and go on with the other three corpora (`9Ag` then leaves `tests/Corpus/losses-bsdocs.tsv` out and the open point stays in `docs/open-points.md`).

- [x] **9Af.beta: check the new keys and the sums**

Run a throwaway script (scratch directory, not committed) over the head snapshot of every store: for every `*.words.json` with `listed` true, `lossWithReasonByPage` and `removedTextsByPage` exist, and for every reason the counts of the pages add up to its count in `lossWithReason`.

Expected: no document fails the check. A document that fails is a fault of `9Aa` (or of `WordAccount`): stop and find the cause before going on.

- [x] **9Af.gamma: record the starting numbers of the word measure**

`php bin/corpus words` with the options of each corpus; note the totals of "lost" and "with reason" per corpus for the session note of `9Ai`. They must equal the numbers of the spec for the three corpora measured there (library: rotated 1969, graphic 321; general: 1230 and 1463; private: rotated 504).

No commit.

---

### Task 9Ag: the reference pages

Judgement on results: `fable`, `high`. No code. The numbers of a reference row are written from the rendered page and the list of removed text of that page, never copied from the measure unseen.

**Files:**
- Create: `tests/Corpus/losses.tsv`, `tests/Corpus/general/losses.tsv`, `tests/Corpus/losses-bsdocs.tsv`
- Create (private submodule): `docs/private-artefacts/quality-review-samples/losses.tsv`
- Modify: `tests/Corpus/general/README.md` (section "Files": one line for `losses.tsv`)
- Test: `tests/Unit/Corpus/LossReferenceSetTest.php`

The head of every reference file:

```
# Reference of losses: document id	PDF page	case	words out	words lost	note
# words out = words of the page that rightly stay out of the document with a reason of part 9 (rotated, text of a graphic): 0 for a page that must be read in full, the label words of a real graphic else. words lost = words that may be lost without a reason (known blur of the measure).
# cases: sideways-page, margin-furniture, graphic-label, side-label, watermark, not-rotated, form, panel-text, sidebar, diagram.
# Written by looking at the rendered pages (pdftocairo) and at the removed texts of the page (removedTextsByPage of the words file), never from the measure unseen.
```

- [x] **9Ag.alpha: list the candidate pages of every corpus**

A throwaway script over the head snapshots: per document and page the words out by reason (`lossWithReasonByPage`), sorted by count. The candidates named by the spec (section "The pages"):

- library: `bl-afp-2027-2030` pp. 18, 20, 137 (graphic labels), two pages with side tabs only (margin furniture), the pages with text of a graphic (among pp. 1, 66, 69, 76, 83, 89, 102 to 108, 113: take four); `bs-budget-2027` two pages with side tabs only, two chart pages with rotated labels, pp. 23, 127 (text of a graphic); `efd-oecd-qa-2023-04` p3; `gr-23.5237.03-synopse` p24; `zp-lebenslauf` (the page with rotated text; case decided on the page).
- general: `us-b` two pages, `us-a` two pages (margin furniture); `arxiv-attention` pp. 1 (side label), 13, 14, 15 (graphic labels); `arxiv-resnet` p1 (side label) and its plot pages with rotated text, pp. 5 and 8 (diagram); `w9` p1, `irs-f1040` p1, `de-kindergeld-form` (side labels); `newsletter-nhcf` pp. 3, 4, 7, 8 (sidebar), 5 (panel text), the two pages with rotated photo credits (side label; where a page has two cases, the row takes the case with more words and the note names the other); `de-skript-ulm` (case decided on the page); `bverfg`, `berkshire-2023`, `awesome-coverletter`, `ch-hochdorf-hy23` one page each (not rotated); `ch-sz-stipendium-form` pp. 1 to 5 (form); `slides-cs231n` pp. 3, 4; `thinkpython` pp. 79, 130, 131; `manual-midea` pp. 7, 8, 10 (diagram); `ch-efk-whistleblowing` (the page with text of a graphic).
- bs-docs: the ten pages with the most words out, from at least six documents, `26.0939.01` (map labels) among them.
- private: `gav-personalverleih` pp. 30 to 35 (sideways pages).

- [x] **9Ag.beta: render the pages**

`pdftocairo -png -r 80 -f N -l N <store>/pdf/<id>.pdf <scratch>/<id>-N` for every candidate page, into the scratch directory. (The message "Fontconfig error: No writable cache directories" is harmless.)

- [x] **9Ag.gamma: check every page and write its row**

For each page, look at the image and read its entries in `removedTextsByPage` (reasons `rotated` and `text-of-a-graphic`):

1. Decide the case from what the page shows.
2. Sort every removed text into "rightly out" (a label of a real graphic: axis, bar, legend, figure label; a watermark) or "must be read" (body text, a form label, a table set sideways, a sidebar, a single side label, margin furniture: after part 9 these are read or removed rightly, so they do not count as words out).
3. "Words out" is the measured count of the page when every removed text is rightly out; 0 when none is; for a mixed page, the measured count less the words of the texts that must be read (count them with the words of the entries; the note says "mixed" and names both parts).
4. "Words lost" is 0, unless the page loses words without a reason today for a cause that is the measure's blur (a formula, a word cut differently by pdftotext: look at `lostByPage` of the page); then it is that count and the note names the cause. A loss without a reason that is a real loss stays out of the tolerance, so the page is wrong until it is fixed.
5. The note says in a few words what stands on the page.

A page that turns out to be no clear case of anything is left out, and a clearer page of the same document or case is taken. The aim is about 60 pages over the four files, every case but `watermark` with at least two documents where the corpora hold them.

- [x] **9Ag.delta: a watermark**

Search for a public PDF with a diagonal watermark over its text ("DRAFT", "ENTWURF", "COPY"; a government or standards body that publishes drafts is a likely source). If one is found: add it to the general corpus (`php bin/corpus add ID URL --corpus general --max-pages 1000`, a row in `tests/Corpus/general/documents.tsv`, a line in the README section "Added" with the reason, the count 65 in the README and in `GeneralCorpusFilesTest` raised), run it (`php bin/corpus run develop HEAD --corpus general`), and give one of its pages a row of the case `watermark` (the words of the watermark are "words out"). If none is found within about ten candidates: leave the case without a page and keep the open point in `docs/open-points.md`; the spec of 9Bc then rests the case on a unit test.

- [x] **9Ag.epsilon: pin the committed references by a test**

Add to `LossReferenceSetTest`:

```php
    /**
     * @return iterable<string, array{string, string, int}>
     */
    public static function committedReferences(): iterable
    {
        $corpus = __DIR__ . '/../../Corpus';

        yield 'library' => [$corpus . '/losses.tsv', $corpus . '/manifest.tsv', 12];
        yield 'general' => [$corpus . '/general/losses.tsv', $corpus . '/general/manifest.tsv', 25];
    }

    #[DataProvider('committedReferences')]
    public function testACommittedReferenceLoadsAndBelongsToItsManifest(string $file, string $manifestFile, int $leastPages): void
    {
        $references = LossReferenceSet::fromFile($file);
        $manifest = Manifest::fromFile($manifestFile);

        self::assertGreaterThanOrEqual($leastPages, count($references));

        foreach ($references as $reference) {
            self::assertTrue($manifest->has($reference->documentId), $reference->documentId . ' is not in the manifest');
        }
    }

    public function testTheReferenceOfBsDocsLoads(): void
    {
        self::assertGreaterThanOrEqual(8, count(LossReferenceSet::fromFile(__DIR__ . '/../../Corpus/losses-bsdocs.tsv')));
    }
```

with `use PdfReader\Corpus\Manifest;`. (The manifest of bs-docs and the private files are not in this repository, so they are not checked against a manifest here.) If the store of bs-docs could not be run in `9Af`, leave out `losses-bsdocs.tsv` and its test.

- [x] **9Ag.zeta: run the measure**

```bash
php bin/corpus losses
php bin/corpus losses --corpus general
php bin/corpus losses --store ../bs-docs/var/corpus --losses tests/Corpus/losses-bsdocs.tsv
php bin/corpus losses --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
```

Expected: no page "not measured". Pages of the cases `graphic-label` and `diagram` are right today (their words are out and must stay out); pages of the cases `sideways-page`, `margin-furniture`, `side-label`, `not-rotated`, `form`, `panel-text`, `sidebar` are wrong today. A page that deviates from this expectation is looked at again: either its row or its case is wrong, or it shows something the spec did not see; in the second case it goes into the session note.

- [x] **9Ag.eta: second look**

A second reader (a subagent, `fable`, `high`, given this task's rules, the reference files and the scratch directory of the page images, not the first reader's reasons) checks every row against its page image and its removed texts and reports the rows it would write differently. Settle each difference on the page; fix the rows.

- [x] **9Ag.theta: commit**

In the README of the general corpus, section "Files", add: "`losses.tsv`: the reference pages of losses (document id, PDF page, case, words out, words lost, note), read by `bin/corpus losses`; see its head lines."

```bash
git add tests/Corpus/losses.tsv tests/Corpus/general/losses.tsv tests/Corpus/losses-bsdocs.tsv tests/Corpus/general/README.md tests/Unit/Corpus/LossReferenceSetTest.php
git commit -m "Test: add the reference pages of losses of the public corpora"
```

The private file, inside the submodule (each as a call of its own; the push of the submodule stands alone):

```bash
git -C docs/private-artefacts add quality-review-samples/losses.tsv
git -C docs/private-artefacts commit -m "Test: add the reference pages of losses of the private samples"
```

Then `git push` inside `docs/private-artefacts` as a call of its own with that directory as the working directory, and in this repository:

```bash
git add docs/private-artefacts
git commit -m "Chore: take the reference pages of losses of the private samples"
```

---

### Task 9Ah: reference tables of two sideways pages

No code. Private: the two files are committed in the submodule only.

**Files:**
- Create (private submodule): `docs/private-artefacts/quality-review-samples/tables/` with two reference tables

- [x] **9Ah.alpha: learn the format**

Read `src/Corpus/ReferenceTableSet.php`, `src/Corpus/ReferenceTable.php` and two files of `tests/Corpus/tables/` (one small, one with header rows): the file name carries the document id and the page, the content is the grid of cells.

- [x] **9Ah.beta: choose the two pages**

Of `gav-personalverleih` pp. 30 to 35: the page with the fewest rows and the page with the most columns (render all six; `pdftotext -layout -f N -l N` of the PDF gives the page upright as text to copy the cells from).

- [x] **9Ah.gamma: write the two tables by hand**

From the rendered page, cell by cell, header rows marked as the format asks. Compare every number with the page image, not only with the text of `pdftotext`.

- [x] **9Ah.delta: measure**

```bash
php bin/corpus tables --tables docs/private-artefacts/quality-review-samples/tables --manifest docs/private-artefacts/quality-review-samples/manifest.tsv --store var/corpus-private
```

Expected: 0/2 tables found (the pages are dropped today). The command reads both files without an error.

- [x] **9Ah.epsilon: commit in the submodule and take the commit here**

As in `9Ag.theta`: add and commit `quality-review-samples/tables` in `docs/private-artefacts` (`Test: add reference tables of two sideways pages`), push there, then commit the submodule pointer here (`Chore: take the reference tables of the sideways pages`).

---

### Task 9Ai: proof, notes, finish

- [x] **9Ai.alpha: proof**

- `composer check`: green.
- `php bin/corpus run develop HEAD` with the options of each of the four corpora: 0 changed documents.
- `php bin/corpus losses` with the options of each corpus (`9Ag.zeta`): note "pages right n/m" in total and per case.
- `php bin/corpus tables` of `9Ah`: 0/2.

- [x] **9Ai.beta: review**

A code review of the branch against `develop` (subagent, `fable`, `high`): the five new classes, the two changed ones, the tests; whether a guard is pinned by a test that fails without it. Fix what it finds; `composer check` again.

- [x] **9Ai.gamma: write the result**

- Append a section "Result" to this plan: the starting figures (pages right per corpus and case, the two reference tables), the number of reference pages per corpus and case, whether a watermark document was found, and anything the reference check showed that the spec did not know.
- `docs/session-notes/2026-12-22-part-9a-reference-pages.md`: the same figures, how to run the measure, the findings.
- `docs/open-points.md`, section "Part 9": remove the points 9A closes (reference pages, the store of bs-docs, the watermark if found); add the starting figures in one line and what 9A leaves open.
- `docs/superpowers/specs/2026-12-22-part-9-nothing-is-lost-design.md`: a section "Changes during the implementation" with what differs (already there: the removed texts stand in the words file, not in a file of their own).
- `CLAUDE.md`: a status paragraph "Step 9A ..." after the paragraph of release 4.5.0, in the style of the paragraphs before it.
- `docs/quality-improvement-roadmap.md`: part 9 stays "läuft"; no table changes.

Commit: `Docs: record the result of 9A`.

- [x] **9Ai.delta: finish the branch**

`git flow feature finish loss-reference-pages` (a call of its own), then `git push` (a call of its own). Then write the handover for 9Ba (`docs/session-notes/2026-12-22-part-9ba-handover.md`: the next step is the brainstorming of 9Ba with its own measure first; point to the spec, the reference files and the sketch of 9B), commit it on `develop` (`Docs:`), push, and ask the owner for a `/clear`.

## Result (2026-12-22)

Done as planned; figures and findings in `docs/session-notes/2026-12-22-part-9a-reference-pages.md`, open points in `docs/open-points.md`, deviations in the spec under "Changes during the implementation".

- `bin/corpus run develop HEAD`: 0 of 8, 65, 5 and 166 documents changed.
- `bin/corpus losses`: library 10/21, general 16/39, bs-docs 8/14, private 0/6, together 34/80 pages right.
- Reference tables of `gav-personalverleih` pp. 30 and 33: 0/2 found. Page 30 has four value columns; page 33 was taken instead of the page with the fewest rows (all six have the same rows), because its text layer also holds the table of the facing page.
- Every listed words file has the two new keys, and the pages of a reason add up to its count.
- The second look changed 6 of 83 rows; the final review dropped one more row that could not show its case.
- `9Ag.delta`: no watermark document found (four candidates looked at, the download of further ones was denied by the permission check).
- Beyond the plan: the case `table`, the README of the library (command and keys), `LossScore` with named constructors only.
