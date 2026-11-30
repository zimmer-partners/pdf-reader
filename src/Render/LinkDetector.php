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
 *
 * @internal Helper of the renderers, not part of the public API.
 */
final readonly class LinkDetector
{
    /**
     * Alternatives are tried left to right at every position, so a web address, DOI or e-mail address is taken as a whole
     * before a project reference inside it could match.
     *
     * Web addresses and DOIs end before a footnote marker (an address directly followed by a marker) and a web address
     * also before a typographic quote.
     *
     * A project reference such as a document number is no fixed alternative: it comes only from a ReferenceLinker and is
     * added as the last alternative, so that the addresses above win where they overlap.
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
}
