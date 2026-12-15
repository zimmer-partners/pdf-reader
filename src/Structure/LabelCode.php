<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The code in front of the label of a table row: an indicator code ("A1", "C12") or an account number ("30", "420").
 * One definition for the table stages and the renderer.
 *
 * @internal Helper of the structure stages and the renderers, not part of the public API.
 */
final class LabelCode
{
    /** A capital letter and one or two digits. */
    public const string INDICATOR = '[A-Z]\d{1,2}';
    /** Two to four digits; a first column of one digit is a total ("5 Investitionsausgaben"), see AccountNumberColumn. */
    public const string NUMBER = '\d{2,4}';

    /** A text that is a code and nothing else. */
    public const string WHOLE_PATTERN = '/^(?:' . self::NUMBER . '|' . self::INDICATOR . ')$/D';
    /** A code at the start of a text, followed by a space or the end. */
    public const string LEADING_PATTERN = '/^(?:' . self::NUMBER . '|' . self::INDICATOR . ')(?= |$)/u';
    /** A code or a number at the start of a text, followed by a space and a capital letter: the start of a row. */
    public const string STARTS_A_ROW_PATTERN = '/^(?:' . self::INDICATOR . '|\d+) \p{Lu}/u';

    public static function isIndicator(string $text): bool
    {
        return preg_match('/^' . self::INDICATOR . '(?= |$)/u', $text) === 1;
    }
}
