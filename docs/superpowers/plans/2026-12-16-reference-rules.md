# Reference rules (release 4.1.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development to implement this plan task-by-task.

**Goal:** A project can link several kinds of references to different URL shapes.

**Architecture:** A new value class `ReferenceRule`; `Conventions::$referenceRules`; `InlineSpanBuilder` adds one named alternative per rule to its combined pattern. Without rules nothing changes. Spec: `docs/superpowers/specs/2026-12-16-reference-rules-design.md`.

**Tech Stack:** PHP 8.4, PHPUnit, `composer check`.

Branch: `git flow feature start reference-rules`.

---

### Task 1: `ReferenceRule` and the convention

**Files:**
- Create: `src/Profile/ReferenceRule.php`
- Modify: `src/Profile/Conventions.php`, `tests/Unit/PublicApiTest.php` (add `'PdfReader\Profile\ReferenceRule'` below `Conventions`)
- Test: `tests/Unit/Profile/ConventionsTest.php`

- [ ] **Step 1: Failing tests** (add to `ConventionsTest`)

```php
public function testAReferenceRuleKeepsPatternAndTemplate(): void
{
    $rule = new ReferenceRule('\d{2}\.\d{4}', '/{number}');

    self::assertSame(['\d{2}\.\d{4}', '/{number}'], [$rule->pattern, $rule->urlTemplate]);
}

public function testAReferenceRuleIsCheckedLikeTheReferencePattern(): void
{
    foreach ([['(unbalanced', '/{number}'], ['(?<rule0>x)', '/{number}'], ['(?<reference>x)', '/{number}'], ['\d*', '/{number}'], ['a~b', '/{number}'], ['\d{4}', '/read'], ['', '/{number}']] as [$pattern, $template]) {
        try {
            new ReferenceRule($pattern, $template);
            self::fail('accepted: ' . $pattern . ' ' . $template);
        } catch (InvalidArgumentException) {
            self::addToAssertionCount(1);
        }
    }
}

public function testReferenceRulesChangeTheFingerprintOnlyWhenSet(): void
{
    self::assertSame((new Conventions())->fingerprint(), (new Conventions(referenceRules: []))->fingerprint());
    self::assertNotSame(
        (new Conventions(referenceRules: [new ReferenceRule('\d{4}', '/a/{number}')]))->fingerprint(),
        (new Conventions(referenceRules: [new ReferenceRule('\d{4}', '/b/{number}')]))->fingerprint(),
    );
}
```

- [ ] **Step 2:** `vendor/bin/phpunit tests/Unit/Profile/ConventionsTest.php` fails ("Class ReferenceRule not found").
- [ ] **Step 3: Implementation**

`src/Profile/ReferenceRule.php`:

```php
<?php

declare(strict_types=1);

namespace PdfReader\Profile;

use InvalidArgumentException;

/**
 * One kind of reference of a project in the text and the URL it links to, for `Conventions::$referenceRules`.
 */
final readonly class ReferenceRule
{
    /**
     * @param string $pattern     a regular expression without delimiters, with the limits of `Conventions::$referencePattern`
     * @param string $urlTemplate the URL of a reference, with `{number}` where the match goes
     *
     * @throws InvalidArgumentException when the pattern cannot be used or the template has no `{number}`
     */
    public function __construct(
        public string $pattern,
        public string $urlTemplate,
    ) {
        if (!Conventions::isUsableReference($pattern, $urlTemplate)) {
            throw new InvalidArgumentException('A reference rule needs a usable pattern and a URL template with {number}.');
        }
    }
}
```

In `Conventions`:
- new last constructor parameter `public array $referenceRules = [],` with `@param list<ReferenceRule> $referenceRules further kinds of references, each with its own URL; they are tried after referencePattern, in the order of the list, and at the same place the first that matches wins`
- `checkReference()` uses the new static (the two separate error messages stay):

```php
/** @internal for ReferenceRule */
public static function isUsableReference(string $pattern, string $template): bool
{
    return self::isUtf8([$pattern, $template]) && self::isUsableReferencePattern($pattern) && str_contains($template, '{number}');
}

private static function isUsableReferencePattern(string $pattern): bool
{
    return self::isUsablePattern($pattern) && !self::reachesIntoTheBuilder($pattern);
}
```

- in `reachesIntoTheBuilder()` both alternations of group names become `(?:marker|web|doiReference|doi|email|reference|rule\d+)`
- in `fingerprint()`, before the `pageNumberDashes` block: `if ($values['referenceRules'] === []) { unset($values['referenceRules']); }` with a comment "Added in 4.1.0: left out while unset, so that the fingerprint of every earlier set of conventions stays the same." (`json_encode` writes the public properties of the rules.)
- the constructor checks `array_filter($referenceRules, static fn(mixed $rule): bool => !$rule instanceof ReferenceRule) === []` under the name `referenceRules`.

- [ ] **Step 4:** `vendor/bin/phpunit` passes.
- [ ] **Step 5:** `git commit -m "Feat: add reference rules to the conventions"`

### Task 2: links by rule

**Files:**
- Modify: `src/Structure/InlineSpanBuilder.php`
- Test: `tests/Unit/Structure/InlineSpanBuilderTest.php`

- [ ] **Step 1: Failing tests**

```php
public function testEveryReferenceRuleLinksToItsOwnAddress(): void
{
    $builder = new InlineSpanBuilder(new Conventions(referenceRules: [
        new ReferenceRule('\d{2}\.\d{4}\.\d{2}', '/read/{number}'),
        new ReferenceRule('\d{2}\.\d{4}(?!\.\d)', '/{number}'),
    ]));

    [$text, $spans] = $builder->split('Vgl. 23.5123.01 und 23.5123.');

    self::assertSame('Vgl. 23.5123.01 und 23.5123.', $text);
    self::assertSame(
        [[5, 15, '/read/23.5123.01'], [20, 27, '/23.5123']],
        array_map(static fn(InlineSpan $span): array => [$span->start, $span->end, $span->target], $spans),
    );
}

public function testThePairComesBeforeTheRulesAndTheFirstRuleWins(): void
{
    $builder = new InlineSpanBuilder(new Conventions(
        referencePattern: 'A\d',
        referenceUrlTemplate: '/pair/{number}',
        referenceRules: [new ReferenceRule('[AB]\d', '/first/{number}'), new ReferenceRule('B\d', '/second/{number}')],
    ));

    [, $spans] = $builder->split('A1 B2');

    self::assertSame(['/pair/A1', '/first/B2'], array_map(static fn(InlineSpan $span): ?string => $span->target, $spans));
}

public function testRulesMayUseTheSameGroupNameAndAWebAddressWins(): void
{
    $builder = new InlineSpanBuilder(new Conventions(referenceRules: [
        new ReferenceRule('A(?<n>\d)', '/a/{number}'),
        new ReferenceRule('B(?<n>\d)', '/b/{number}'),
    ]));

    [, $spans] = $builder->split('B7 www.example.org/A1');

    self::assertSame(['/b/B7', 'https://www.example.org/A1'], array_map(static fn(InlineSpan $span): ?string => $span->target, $spans));
}
```

- [ ] **Step 2:** run, expect failures (no spans).
- [ ] **Step 3:** In the constructor, after the reference alternative:

```php
foreach ($conventions->referenceRules as $index => $rule) {
    $alternatives[] = '(?<rule' . $index . '>' . $rule->pattern . ')';
}

// J: rules may use the same names for groups of their own.
$this->pattern = '~' . implode('|', $alternatives) . '~iuJ';
```

The end of `readMatch()` becomes:

```php
[$reference, $template] = $this->referenceOf($match);

return [$reference, $this->spanOver($length, $reference, InlineSpanKind::Reference, str_replace('{number}', rawurlencode($reference), $template)), ''];
```

with

```php
/**
 * @param array<int|string, array{?string, int}> $match a match of no other alternative
 *
 * @return array{string, string} the reference and the URL template of the alternative that matched
 */
private function referenceOf(array $match): array
{
    foreach ($this->conventions->referenceRules as $index => $rule) {
        if ($match['rule' . $index][0] !== null) {
            return [$match['rule' . $index][0], $rule->urlTemplate];
        }
    }

    return [(string) $match['reference'][0], (string) $this->conventions->referenceUrlTemplate];
}
```

`$match['reference']` is absent without a pair; the rule loop returns before it then.

- [ ] **Step 4:** `vendor/bin/phpunit` passes.
- [ ] **Step 5:** `git commit -m "Feat: link references by rule"`

### Task 3: README, CLAUDE.md, proof

- [ ] README: a row `referenceRules` in the conventions table with an example of two rules; a section "Upgrading from 4.0.0" (additive, nothing changes without rules); remove "references that need different URL shapes cannot be expressed yet" by adding "(4.1.0 adds `referenceRules`)".
- [ ] `composer check` green.
- [ ] Proof: `php tools/render-corpus.php <source root> <store> <out>` for `develop` and the branch on the library corpus and on `../bs-docs/var/corpus`; `diff -rq` reports nothing.
- [ ] `git commit -m "Docs: describe reference rules"`; finish with `git flow feature finish`, release with `git flow release start 4.1.0` / `finish` (tag `4.1.0`). Push only after an explicit yes.
