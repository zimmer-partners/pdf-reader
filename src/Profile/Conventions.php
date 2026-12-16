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
 * writes itself (without delimiters, so a slash is written `\/`).
 */
final readonly class Conventions
{
    private const DEFAULT_PAGE_NUMBER_DASHES = ['-', '–', '—'];

    /**
     * "Seite 16", "S. 54", "S. 54 ff." for `pageReferencePatterns`: the number goes to the group `page`. Not a default:
     * a text also names pages of other documents ("Ratschlag, S. 4"), which no pattern tells apart from its own pages.
     */
    public const GERMAN_PAGE_REFERENCE = '(?<![\p{L}\d])(?:Seite|S\.)\s?(?<page>\d{1,4})(?!\d)(?:\s?ff?\.)?';

    /**
     * @param list<string> $pageOfWords          between the page and the page count ("3 / 7", "3 von 7")
     * @param list<string> $contentsTitles       the titles of a table of contents, compared case-insensitively
     * @param list<string> $thousandsSeparators  single characters between groups of three digits
     * @param list<string> $currencyWords        words that may follow an amount
     * @param list<string> $currencyPrefixWords  words that may stand before an amount
     * @param string       $millionWord          follows an amount ("0.5 Mio."); its final dot is optional in the text
     * @param list<string> $pageNumberDashes     dashes that may enclose a page number on both sides, the same one on each ("- 12 -"); read by the page number analysis only
     * @param list<string> $pageReferencePatterns how the text names a printed page ("siehe Seite 16"; none by default, GERMAN_PAGE_REFERENCE is one to choose), each pattern with a group named `page` that holds the number, written like the business number pattern; the text of the whole match is the link; a reference to a page the document does not print stays text
     * @param bool         $bracketedAmountsAreNegative whether an amount in brackets ("(1,5)") is a negative number; by default it is a former value and has no number value
     * @param ?string      $referencePattern     a project reference in the text, for example a business number that links to its page; written like the business number pattern (no group named marker, web, doiReference, doi, email or reference, no call of a group by name or number, no `~`, no match of the empty text)
     * @param ?string      $referenceUrlTemplate the URL of a reference, with `{number}` where the match goes; set together with the pattern or not at all
     * @param list<ReferenceRule> $referenceRules further kinds of references, each with its own URL; they are tried after referencePattern, in the order of the list, and at the same place the first that matches wins; with rules, referencePattern may not name a group `_rule<number>`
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
        public array $thousandsSeparators = ['’', '‘', '\'', '´', '.', ' ', "\u{00A0}", "\u{2009}", "\u{202F}"],
        public array $currencyWords = ['CHF', 'Fr.', 'Franken', 'EUR'],
        public array $currencyPrefixWords = ['CHF', 'Fr.', 'EUR'],
        public string $millionWord = 'Mio.',
        public array $pageNumberDashes = self::DEFAULT_PAGE_NUMBER_DASHES,
        public ?string $referencePattern = null,
        public ?string $referenceUrlTemplate = null,
        public array $pageReferencePatterns = [],
        public bool $bracketedAmountsAreNegative = false,
        public array $referenceRules = [],
    ) {
        $this->check(self::isUtf8([$pageWord, $defaultContentsTitle, $businessNumberPattern, $millionWord, ...$pageOfWords, ...$contentsTitles, ...$thousandsSeparators, ...$currencyWords, ...$currencyPrefixWords, ...$pageNumberDashes, ...$pageReferencePatterns, ...array_filter([$referencePattern, $referenceUrlTemplate], static fn(?string $value): bool => $value !== null)]), 'all words (valid UTF-8)');
        $this->check($pageWord !== '', 'pageWord');
        $this->checkWords($pageOfWords, 'pageOfWords');
        $this->check($maxPageNumberDigits >= 1, 'maxPageNumberDigits');
        $this->checkWords($contentsTitles, 'contentsTitles');
        $this->check($defaultContentsTitle !== '', 'defaultContentsTitle');
        $this->check(self::isUsablePattern($businessNumberPattern), 'businessNumberPattern');
        $this->checkWords($thousandsSeparators, 'thousandsSeparators');
        $this->check(array_filter($thousandsSeparators, static fn(string $separator): bool => mb_strlen($separator) !== 1) === [], 'thousandsSeparators');
        $this->checkWords($currencyWords, 'currencyWords');
        $this->checkWords($currencyPrefixWords, 'currencyPrefixWords');
        $this->check(rtrim($millionWord, '.') !== '', 'millionWord');
        $this->checkWords($pageNumberDashes, 'pageNumberDashes');
        $this->checkReference($referencePattern, $referenceUrlTemplate);
        $this->check(self::areReferenceRules($referenceRules), 'referenceRules');
        $this->check($referenceRules === [] || $referencePattern === null || !self::namesRuleGroup($referencePattern), 'referencePattern');
        $this->check(self::compilesTogether($referencePattern, $referenceRules), 'referenceRules');
        $this->check(array_filter($pageReferencePatterns, static fn(string $pattern): bool => $pattern === '') === [], 'pageReferencePatterns');
        $this->check(array_filter($pageReferencePatterns, static fn(string $pattern): bool => !self::isUsablePageReference($pattern)) === [], 'pageReferencePatterns');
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
        $values = get_object_vars($this);

        // Added in 4.0.0: left out while unset, so that the fingerprint of every earlier set of conventions stays the same.
        if ($values['referencePattern'] === null) {
            unset($values['referencePattern'], $values['referenceUrlTemplate']);
        }

        // Added in 4.0.0: left out while it has its default, so that the fingerprint of every earlier set of conventions stays the same.
        if ($values['pageReferencePatterns'] === []) {
            unset($values['pageReferencePatterns']);
        }

        // Added in 4.0.0: left out while it has its default, so that the fingerprint of every earlier set of conventions stays the same.
        if ($values['bracketedAmountsAreNegative'] === false) {
            unset($values['bracketedAmountsAreNegative']);
        }

        // Added in 4.1.0: left out while unset, so that the fingerprint of every earlier set of conventions stays the same.
        if ($values['referenceRules'] === []) {
            unset($values['referenceRules']);
        }

        // Added after 1.3.0: left out while it has its default, so that the fingerprint of every earlier set of conventions stays the same.
        if ($values['pageNumberDashes'] === self::DEFAULT_PAGE_NUMBER_DASHES) {
            unset($values['pageNumberDashes']);
        }

        return substr(hash('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 12);
    }

    /**
     * @internal for the stages: a word as it stands in a regular expression with the delimiter `/`
     */
    public static function quote(string $word): string
    {
        return preg_quote($word, '/');
    }

    /**
     * The business number as one unit of a larger regular expression: a top-level `|` of the pattern stays inside.
     *
     * @internal for the stages
     */
    public function businessNumber(): string
    {
        return '(?:' . $this->businessNumberPattern . ')';
    }

    /**
     * @param list<string> $words
     */
    private static function isUtf8(array $words): bool
    {
        return array_filter($words, static fn(string $word): bool => !mb_check_encoding($word, 'UTF-8')) === [];
    }

    private static function isUsablePattern(string $pattern): bool
    {
        return $pattern !== '' && self::isBalanced($pattern) && !self::reachesOutside($pattern) && @preg_match('/(?:' . $pattern . ')/u', '') !== false;
    }

    /** The groups `title` and `rest` and the numbers of the groups belong to TitleExtractor, so the pattern may not use them. */
    private static function reachesOutside(string $pattern): bool
    {
        return preg_match('/\(\?(?:P?<|\')(?:title|rest)[>\']/', $pattern) === 1
            || preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\(?:[1-9]|[kg][<{\'\d-])/', $pattern) === 1;
    }

    /** Every `)` closes a `(` of the pattern itself, so that the wrapping group cannot be left early. */
    private static function isBalanced(string $pattern): bool
    {
        $depth = 0;
        $inClass = false;

        for ($index = 0, $length = strlen($pattern); $index < $length; $index++) {
            $character = $pattern[$index];

            if ($character === '\\') {
                $index++;
            } elseif ($inClass) {
                $inClass = $character !== ']';
            } elseif ($character === '[') {
                $inClass = true;
            } elseif ($character === '(') {
                $depth++;
            } elseif ($character === ')' && --$depth < 0) {
                return false;
            }
        }

        return $depth === 0;
    }

    private function pageNumberCore(): string
    {
        $digits = '\d{1,' . $this->maxPageNumberDigits . '}';
        $of = implode('|', array_map(self::quote(...), $this->pageOfWords));

        return $digits . '(?:\s*(?:' . $of . ')\s*' . $digits . ')?';
    }

    private function checkReference(?string $pattern, ?string $template): void
    {
        $this->check(($pattern === null) === ($template === null), 'referencePattern and referenceUrlTemplate (both or none)');

        if ($pattern === null || $template === null) {
            return;
        }

        $this->check(self::isUsableReferencePattern($pattern), 'referencePattern');
        $this->check(str_contains($template, '{number}'), 'referenceUrlTemplate');
    }

    /** @internal for ReferenceRule */
    public static function isUsableReference(string $pattern, string $template): bool
    {
        return self::isUtf8([$pattern, $template])
            && self::isUsableReferencePattern($pattern)
            && self::staysWithinItsRule($pattern)
            && str_contains($template, '{number}');
    }

    /**
     * What a rule may not do on top of the limits of the reference pattern, which keeps those of 4.0.0: name a group of
     * the rules, quote with `\Q`, move the start of the match with `\K` (the text before it would be written twice) or steer the backtracking of the other alternatives with a verb (`(*`). A pattern must
     * also compile without the group around it: only then are its parentheses, as PCRE reads them (in classes and in
     * comments of the extended mode, too), its own.
     */
    private static function staysWithinItsRule(string $pattern): bool
    {
        $quotesOrResets = preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\\\[QK]/', $pattern) === 1;
        $usesVerb = preg_match('/(?<!\\\\)(?:\\\\\\\\)*\\(\\*/', $pattern) === 1;

        return !self::namesRuleGroup($pattern) && !$quotesOrResets && !$usesVerb && @preg_match('~' . $pattern . '~u', '') !== false;
    }

    private static function namesRuleGroup(string $pattern): bool
    {
        return preg_match('/_rule\d/', $pattern) === 1;
    }

    private static function isUsableReferencePattern(string $pattern): bool
    {
        return self::isUsablePattern($pattern) && !self::reachesIntoTheBuilder($pattern);
    }

    /**
     * The docblock of the constructor cannot keep a caller from passing something else, or keys that are no list (their
     * names would break the group names of the builder).
     *
     * @param array<mixed> $values
     */
    private static function areReferenceRules(array $values): bool
    {
        return array_is_list($values) && array_filter($values, static fn(mixed $value): bool => !$value instanceof ReferenceRule) === [];
    }

    /**
     * The builder joins the reference pattern and the rules into one pattern, with groups of the same name allowed: a
     * pattern that is usable alone can still fail there (by switching that off).
     *
     * @param list<ReferenceRule> $rules
     */
    private static function compilesTogether(?string $pattern, array $rules): bool
    {
        $patterns = [...($pattern === null ? [] : [$pattern]), ...array_map(static fn(ReferenceRule $rule): string => $rule->pattern, $rules)];

        return @preg_match('~(?:' . implode(')|(?:', $patterns) . ')~iuJ', '') !== false;
    }

    /** A usable pattern with the group `page`, no tilde (the linker wraps it in `~...~iu`) and no match of the empty text. */
    private static function isUsablePageReference(string $pattern): bool
    {
        return self::isUsablePattern($pattern)
            && !str_contains($pattern, '~')
            && preg_match('/\(\?(?:P?<|\')page[>\']/', $pattern) === 1
            && preg_match('/^(?:' . $pattern . ')$/u', '') !== 1;
    }

    /**
     * The builder wraps the pattern in `~...~iu` as one alternative of its combined pattern: a tilde would end it, a
     * match of nothing would span every position, and a name or a number of a group of the builder (named, as a call or
     * a reference) would reach into the groups around it.
     */
    private static function reachesIntoTheBuilder(string $pattern): bool
    {
        $namesBuilderGroup = preg_match('/\(\?(?:P?<|\')(?:marker|web|doiReference|doi|email|reference)[>\']/', $pattern) === 1;
        $callsBuilderGroup = preg_match('/\(\?(?:P=|P>|&)(?:marker|web|doiReference|doi|email|reference)\b/', $pattern) === 1
            || preg_match('/\(\?(?:R|[+-]?\d+)\)/', $pattern) === 1;
        $matchesNothing = preg_match('/^(?:' . $pattern . ')$/u', '') === 1;

        return str_contains($pattern, '~') || $namesBuilderGroup || $callsBuilderGroup || $matchesNothing;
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
