<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\FootnoteMarker;

/**
 * Tells whether a line of text ends a sentence: it ends with a full stop, a question or exclamation mark, a colon,
 * a semicolon or a closing quote, or a full stop, question or exclamation mark followed by a closing bracket ("…
 * bewältigen?)"). A footnote marker behind the punctuation does not count.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class SentenceEnd
{
    private const PATTERN = '/(?:[.!?:;»"]|[.!?][)\]])$/u';

    private const CLOSING_QUOTES_AT_THE_END_PATTERN = '/[»”"]+$/u';
    private const ANNOUNCING_END_PATTERN = '/[:;]$/u';

    public static function isAt(string $text): bool
    {
        return preg_match(self::PATTERN, FootnoteMarker::strip($text)) === 1;
    }

    /**
     * For titles: a closing quote alone ends no sentence ("Anzug betreffend «Velorouten»"), a quoted sentence still
     * does ("«Das Volk hat immer recht.»").
     */
    public static function isAtIgnoringClosingQuotes(string $text): bool
    {
        $withoutClosingQuotes = (string) preg_replace(self::CLOSING_QUOTES_AT_THE_END_PATTERN, '', FootnoteMarker::strip($text));

        return $withoutClosingQuotes !== '' && self::isAt($withoutClosingQuotes);
    }

    /**
     * The text ends with a colon or a semicolon: what follows belongs to it (the title of a list item above its text).
     */
    public static function announcesWhatFollows(string $text): bool
    {
        return preg_match(self::ANNOUNCING_END_PATTERN, FootnoteMarker::strip($text)) === 1;
    }
}
