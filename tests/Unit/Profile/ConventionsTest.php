<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use InvalidArgumentException;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\ReferenceRule;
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

    public function testTheDashesOfAPageNumberAreNotPartOfTheFingerprintWhileTheyAreTheDefault(): void
    {
        self::assertSame('977960279665', (new Conventions())->fingerprint());
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(bracketedAmountsAreNegative: true))->fingerprint());
        self::assertSame((new Conventions(pageNumberDashes: ['-', '–', '—']))->fingerprint(), (new Conventions())->fingerprint());
        self::assertNotSame((new Conventions(pageNumberDashes: ['~']))->fingerprint(), (new Conventions())->fingerprint());
    }

    public function testThePageReferencesAreNotPartOfTheFingerprintWhileTheyAreTheDefault(): void
    {
        self::assertSame((new Conventions())->fingerprint(), (new Conventions(pageReferencePatterns: []))->fingerprint());
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(pageReferencePatterns: [Conventions::GERMAN_PAGE_REFERENCE]))->fingerprint());
        self::assertNotSame((new Conventions())->fingerprint(), (new Conventions(pageReferencePatterns: ['p\. (?<page>\d+)']))->fingerprint());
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
        yield 'business number pattern that closes the wrapping group' => [['businessNumberPattern' => 'a)|(b']];
        yield 'empty business number pattern' => [['businessNumberPattern' => '']];
        yield 'no separators' => [['thousandsSeparators' => []]];
        yield 'separator of two characters' => [['thousandsSeparators' => ['ab']]];
        yield 'empty currency word' => [['currencyWords' => ['']]];
        yield 'no dashes' => [['pageNumberDashes' => []]];
        yield 'empty dash' => [['pageNumberDashes' => ['']]];
        yield 'empty page reference pattern' => [['pageReferencePatterns' => ['']]];
        yield 'page reference without the group page' => [['pageReferencePatterns' => ['Seite \d+']]];
        yield 'page reference with a tilde' => [['pageReferencePatterns' => ['Seite~(?<page>\d+)']]];
        yield 'broken page reference' => [['pageReferencePatterns' => ['(?<page>\d']]];
        yield 'page reference that matches nothing' => [['pageReferencePatterns' => ['(?<page>\d*)']]];
        yield 'empty million word' => [['millionWord' => '']];
        yield 'million word of dots only' => [['millionWord' => '..']];
        yield 'invalid UTF-8 page word' => [['pageWord' => "Sei\xB1te"]];
        yield 'invalid UTF-8 of word' => [['pageOfWords' => ['/', "v\xB1on"]]];
        yield 'invalid UTF-8 contents title' => [['contentsTitles' => ["in\xB1halt"]]];
        yield 'invalid UTF-8 default title' => [['defaultContentsTitle' => "In\xB1halt"]];
        yield 'invalid UTF-8 separator' => [['thousandsSeparators' => ["\xB1"]]];
        yield 'invalid UTF-8 currency word' => [['currencyWords' => ["CH\xB1F"]]];
        yield 'invalid UTF-8 prefix word' => [['currencyPrefixWords' => ["CH\xB1F"]]];
        yield 'invalid UTF-8 million word' => [['millionWord' => "Mi\xB1o."]];
        yield 'invalid UTF-8 business number' => [['businessNumberPattern' => "\\d\xB1"]];
        yield 'named group title' => [['businessNumberPattern' => '(?<title>\d+)']];
        yield 'named group rest' => [['businessNumberPattern' => "(?P<rest>\\d+)"]];
        yield 'quoted named group rest' => [['businessNumberPattern' => "(?'rest'\\d+)"]];
        yield 'numbered backreference' => [['businessNumberPattern' => '(\\d)\\1']];
        yield 'named backreference' => [['businessNumberPattern' => '(?<n>\\d)\\k<n>']];
        yield 'empty word in contents titles' => [['contentsTitles' => ['inhalt', '']]];
        yield 'empty word in currency prefix words' => [['currencyPrefixWords' => ['CHF', '']]];
    }

    public function testAnEscapedBackslashBeforeADigitIsNoBackreference(): void
    {
        self::assertSame('\\\\1', (new Conventions(businessNumberPattern: '\\\\1'))->businessNumberPattern);
    }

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
        foreach (['(unbalanced', 'a)|(b', '(?<web>x)', '(a)\1', 'a~b', '\d*', 'x?', '(?P=web)', '(?&marker)', '(?P>doi)', '(a)(?1)', '(?R)', '(?-1)', '(?<n>a)\k<n>', '(a)\g{1}'] as $pattern) {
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
        self::assertSame('977960279665', (new Conventions())->fingerprint());
    }

    public function testAReferenceRuleKeepsPatternAndTemplate(): void
    {
        $rule = new ReferenceRule('\d{2}\.\d{4}', '/{number}');

        self::assertSame(['\d{2}\.\d{4}', '/{number}'], [$rule->pattern, $rule->urlTemplate]);
    }

    public function testAReferenceRuleIsCheckedLikeTheReferencePattern(): void
    {
        foreach ([['(unbalanced', '/{number}'], ['(?<_rule0>x)', '/{number}'], ['(?<reference>x)', '/{number}'], ['(?&_rule1)', '/{number}'], ['\d*', '/{number}'], ['a~b', '/{number}'], ['\d{4}', '/read'], ['', '/{number}'], ["\\d\xB1", '/{number}']] as [$pattern, $template]) {
            try {
                new ReferenceRule($pattern, $template);
                self::fail('accepted: ' . $pattern . ' ' . $template);
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testReferenceRulesMustBeRules(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Conventions(referenceRules: ['\d{4}']);
    }

    public function testReferenceRulesThatOnlyFailToCompileTogetherAreRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Conventions(referenceRules: [new ReferenceRule('A(?<n>\d)', '/a/{number}'), new ReferenceRule('(?-J)B(?<n>\d)', '/b/{number}')]);
    }

    public function testReferenceRulesChangeTheFingerprintOnlyWhenSet(): void
    {
        self::assertSame((new Conventions())->fingerprint(), (new Conventions(referenceRules: []))->fingerprint());
        self::assertNotSame(
            (new Conventions(referenceRules: [new ReferenceRule('\d{4}', '/a/{number}')]))->fingerprint(),
            (new Conventions(referenceRules: [new ReferenceRule('\d{4}', '/b/{number}')]))->fingerprint(),
        );
    }

    public function testReferenceRulesMustBeAList(): void
    {
        foreach ([['a-b' => new ReferenceRule('\d{4}', '/{number}')], [1 => new ReferenceRule('\d{4}', '/{number}')]] as $rules) {
            try {
                new Conventions(referenceRules: $rules);
                self::fail('accepted keys: ' . implode(', ', array_keys($rules)));
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheReferencePatternKeepsTheGroupNamesItHadWithoutRules(): void
    {
        self::assertSame('(?<rule0>x)', (new Conventions(referencePattern: '(?<rule0>x)', referenceUrlTemplate: '/{number}'))->referencePattern);
        self::assertSame('(?<_rule0>x)', (new Conventions(referencePattern: '(?<_rule0>x)', referenceUrlTemplate: '/{number}'))->referencePattern);
        self::assertCount(1, (new Conventions(referencePattern: '(?<rule0>x)', referenceUrlTemplate: '/{number}', referenceRules: [new ReferenceRule('(?<rule0>y)', '/{number}')]))->referenceRules);
    }

    public function testTheReferencePatternMayNotNameAGroupOfTheRulesWhenThereAreRules(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Conventions(referencePattern: '(?<_rule0>x)', referenceUrlTemplate: '/{number}', referenceRules: [new ReferenceRule('y', '/{number}')]);
    }

    #[DataProvider('patternsThatReachBeyondTheirRule')]
    public function testAReferenceRuleRefusesAPatternThatReachesBeyondItself(string $pattern): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ReferenceRule($pattern, '/{number}');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function patternsThatReachBeyondTheirRule(): iterable
    {
        yield 'quoting that hides parentheses' => ['\Q(\E)|y(\Q)\E'];
        yield 'quoting' => ['\Qa.b\E'];
        yield 'resetting the start of the match' => ['Nr\. \K\d+'];
        yield 'commit verb' => ['\d(*COMMIT)x'];
        yield 'skip verb after an escaped backslash' => ['a\\\\(*SKIP)b'];
        yield 'comments of the extended mode that hide parentheses' => ["a(?x)#(\n)|b((?x)#)\n"];
        yield 'classes that hide parentheses' => ['[](])[](]|y([](][])][])][])]'];
    }

    public function testAReferenceRuleTakesWhatOnlyLooksLikeAVerbOrQuoting(): void
    {
        self::assertSame('a\(*b\\\\Q', (new ReferenceRule('a\(*b\\\\Q', '/{number}'))->pattern);
        self::assertSame("(?x) \\d{4} # year\n", (new ReferenceRule("(?x) \\d{4} # year\n", '/{number}'))->pattern);
    }

    public function testTheReferencePatternStillTakesQuotingAndVerbs(): void
    {
        self::assertSame('\Qa.b\E', (new Conventions(referencePattern: '\Qa.b\E', referenceUrlTemplate: '/{number}'))->referencePattern);
        self::assertSame('a(*SKIP)b', (new Conventions(referencePattern: 'a(*SKIP)b', referenceUrlTemplate: '/{number}'))->referencePattern);
    }
}
