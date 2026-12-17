<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Structure\AmountText;

/**
 * Finds the pages whose drawn rules are worth reading although the column analysis found no columns on them: they hold
 * many amounts, so their table may be a drawn grid. This is a cheap count to save drawing pages; it decides nothing
 * about the text.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class AmountPages
{
    private const MIN_AMOUNTS_OF_A_PAGE = 10;

    /** Two years or numbers joined by a dash ("2016-166", the number of a business): no value. */
    private const NUMBER_RANGE_PATTERN = '/\d{4}-\d+/';

    /**
     * Every value counts, also several that pdftohtml wrote as one fragment ("0.194 0.168").
     */
    public static function isOn(PageFragments $page): bool
    {
        $amounts = 0;

        foreach ($page->fragments as $fragment) {
            $words = preg_split('/\s+/u', FootnoteMarker::strip($fragment->text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $amounts += count(array_filter($words, self::isValue(...)));

            if ($amounts >= self::MIN_AMOUNTS_OF_A_PAGE) {
                return true;
            }
        }

        return false;
    }

    /** Whether the word is one value: a number without letters that is no range of numbers. */
    public static function isValue(string $word): bool
    {
        return AmountText::isNumberWithoutLetters($word) && preg_match(self::NUMBER_RANGE_PATTERN, $word) !== 1;
    }
}
