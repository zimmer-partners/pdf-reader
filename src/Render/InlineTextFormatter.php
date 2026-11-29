<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use LogicException;
use PdfReader\Document\FootnoteMarker;

/**
 * Turns the plain text of a block into HTML: footnote markers become raised links to their footnote, and web addresses,
 * e-mail addresses, DOI references and document numbers become links. The text is split into plain pieces, markers and
 * links first and every piece is escaped, so nothing of the text reaches the page unescaped and links never nest.
 *
 * One formatter serves one page: the first marker of a footnote gets the anchor that the footnote links back to.
 */
final class InlineTextFormatter
{
    /**
     * Alternatives are tried left to right at every position, so a web address, DOI or e-mail address is taken as a whole
     * before a document number inside it could match.
     *
     * Web addresses and DOIs end before a footnote marker (an address directly followed by a marker) and a web address
     * also before a typographic quote.
     *
     * A document number is two digits, a dot, four digits and, for a document, a dot and two digits ("23.5123.01"); it
     * must not touch a letter, digit, dot, slash or hyphen, so "2025.10", "12.03.2024", "123.4567" and "10.3929/abc"
     * stay text.
     *
     * An e-mail address starts only where no character of its local part precedes it. Otherwise the pattern would scan
     * the rest of every word again from each of its characters, which costs seconds on long texts without the PCRE JIT.
     */
    private const FIXED_ALTERNATIVES = [
        '\x{E000}(?<marker>\d+)\x{E001}',
        '(?<web>(?:https?://|www\.)[^\s<>"«»„“”‘’‹›\x{E000}\x{E001}]+)',
        '(?<doiReference>\bdoi:\s?(?<doi>10\.\d{4,9}/[^\s\x{E000}\x{E001}]+))',
        '(?<email>(?<![\w.+-])[\w.+-]+@[\w-]+(?:\.[\w-]+)*\.\p{L}{2,})',
    ];

    /** Characters that end a sentence, a parenthesis or a quote and are not part of an address. */
    private const TRAILING_PUNCTUATION = ['.', ',', ';', ':', ')', '»', '!', '?', '“', '”', '‘', '’', '‹', '›', '„'];

    /** @var array<int, true> */
    private array $referencedFootnotes = [];

    private readonly string $tokenPattern;

    /**
     * @param array<int, string> $footnoteLabels number of the footnote in the document => number as printed
     */
    public function __construct(
        private readonly string $classPrefix,
        private readonly ?ReferenceLinker $referenceLinker = null,
        private readonly array $footnoteLabels = [],
    ) {
        $this->tokenPattern = self::buildTokenPattern($referenceLinker);

        // The pattern of a plugin is checked once here, so that a broken one fails at construction and not as a silent
        // plain text on every page; the warning of preg_match is suppressed because the exception reports the problem.
        if (@preg_match($this->tokenPattern, '') === false) {
            throw new InvalidArgumentException('The pattern of the reference linker is not a valid regular expression.');
        }
    }

    /**
     * The fixed alternatives, then the one of the reference linker as the last one.
     */
    public static function buildTokenPattern(?ReferenceLinker $referenceLinker): string
    {
        $alternatives = self::FIXED_ALTERNATIVES;

        if ($referenceLinker !== null) {
            $alternatives[] = '(?<reference>' . $referenceLinker->providePatternOfReferences() . ')';
        }

        return '~' . implode('|', $alternatives) . '~iu';
    }

    public function format(string $text): string
    {
        $matchCount = preg_match_all($this->tokenPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        // Invalid UTF-8 or a hit resource limit: the text stays plain, without markers, but it is still escaped.
        if ($matchCount === false) {
            return $this->plainText(FootnoteMarker::strip($text));
        }

        $html = '';
        $position = 0;

        foreach ($matches as $match) {
            [$token, $offset] = $match[0];
            $html .= $this->plainText(substr($text, $position, $offset - $position)) . $this->renderToken($match);
            $position = $offset + strlen((string) $token);
        }

        return $html . $this->plainText(substr($text, $position));
    }

    /**
     * Text between the tokens: escaped, and without placeholder characters that belong to no marker.
     */
    private function plainText(string $text): string
    {
        return Html::escape(FootnoteMarker::withoutLoneCharacters($text));
    }

    public function hasReferenced(int $footnoteNumber): bool
    {
        return isset($this->referencedFootnotes[$footnoteNumber]);
    }

    /**
     * @param array<int|string, array{?string, int}> $match
     */
    private function renderToken(array $match): string
    {
        if ($match['marker'][0] !== null) {
            return $this->renderFootnoteReference((int) $match['marker'][0]);
        }

        if ($match['web'][0] !== null) {
            [$address, $rest] = $this->withoutTrailingPunctuation($match['web'][0]);
            $target = str_starts_with(strtolower($address), 'www.') ? 'https://' . $address : $address;

            return $this->link($target, $address) . Html::escape($rest);
        }

        if ($match['doiReference'][0] !== null) {
            $doiText = (string) $match['doi'][0];
            $prefix = substr($match['doiReference'][0], 0, -strlen($doiText));
            [$doi, $rest] = $this->withoutTrailingPunctuation($doiText);

            return Html::escape($prefix) . $this->link('https://doi.org/' . $doi, $doi) . Html::escape($rest);
        }

        if ($match['email'][0] !== null) {
            return $this->link('mailto:' . $match['email'][0], $match['email'][0]);
        }

        // Cannot be reached without a linker: without one the pattern has no reference alternative.
        if ($this->referenceLinker === null) {
            throw new LogicException('A reference was matched although there is no reference linker.');
        }

        $reference = (string) $match['reference'][0];

        return $this->link($this->referenceLinker->buildLinkTargetForReference($reference), $reference);
    }

    private function renderFootnoteReference(int $number): string
    {
        if (!isset($this->footnoteLabels[$number])) {
            return Html::escape((string) $number);
        }

        // Only the first marker carries the anchor, so that ids stay unique when a footnote is referenced twice.
        $anchor = $this->hasReferenced($number) ? '' : ' id="fnref-' . $number . '"';
        $this->referencedFootnotes[$number] = true;

        $label = Html::escape($this->footnoteLabels[$number]);

        // A screen reader says "Fussnote 1" instead of a lone "1" in the middle of the sentence.
        return '<sup><a class="' . $this->classPrefix . 'fn-ref"' . $anchor . ' href="#fn-' . $number . '" aria-label="Fussnote ' . $label . '">' . $label . '</a></sup>';
    }

    /**
     * @return array{string, string} the address and the punctuation that followed it in the sentence
     */
    private function withoutTrailingPunctuation(string $candidate): array
    {
        $address = $candidate;

        while ($address !== '') {
            $last = mb_substr($address, -1);

            // A closing parenthesis that closes one inside the address belongs to it ("Basel_(Stadt)").
            $closesOwnParenthesis = $last === ')' && substr_count($address, '(') >= substr_count($address, ')');

            if ($closesOwnParenthesis || !in_array($last, self::TRAILING_PUNCTUATION, true)) {
                break;
            }

            $address = mb_substr($address, 0, -1);
        }

        return [$address, substr($candidate, strlen($address))];
    }

    private function link(string $target, string $text): string
    {
        return '<a href="' . Html::escape($target) . '">' . Html::escape($text) . '</a>';
    }
}
