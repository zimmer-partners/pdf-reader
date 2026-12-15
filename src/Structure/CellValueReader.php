<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\CellValue;
use PdfReader\Profile\Conventions;

/**
 * Reads the number of the text of an amount cell ("302’000", "8.1 %", "CHF 1’200", "0.5 Mio.", "(1’418’780)"). The
 * text stays as printed; the value says what it means: the number and the unit (a percent sign, a currency word, the
 * million word; a million word is a unit, not a factor). A text that is no amount, a dash, an empty cell and a
 * former value in brackets (unless the conventions say that brackets are negative) have no value.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class CellValueReader
{
    private AmountText $amounts;
    private string $pattern;
    private string $groupedPattern;
    private string $groupedWithFinalPointPattern;

    public function __construct(private Conventions $conventions = new Conventions())
    {
        $this->amounts = new AmountText($conventions);

        $alternatives = static fn(array $words): string => implode('|', array_map(Conventions::quote(...), $words));
        $separators = '[' . implode('', array_map(Conventions::quote(...), $conventions->thousandsSeparators)) . ']';
        $currency = '(?:' . $alternatives($conventions->currencyWords) . ')';
        $million = Conventions::quote(rtrim($conventions->millionWord, '.')) . '\.?';

        $this->pattern = '/^(?:(?<prefix>' . $alternatives($conventions->currencyPrefixWords) . ')\s?)?(?<sign>[+\-−–])?(?<number>\d(?:[\d,.]|' . $separators . ')*?)'
            . '(?:\.[\-–])?(?:\s?(?<percent>%))?(?:\s?(?:(?<currency>' . $currency . ')|(?<million>' . $million . ')(?:\s?(?<millionCurrency>' . $currency . '))?))?$/u';
        $otherSeparators = array_values(array_filter($conventions->thousandsSeparators, static fn(string $separator): bool => $separator !== '.'));
        $others = $otherSeparators === [] ? '(?!)' : '[' . implode('', array_map(Conventions::quote(...), $otherSeparators)) . ']';
        $this->groupedWithFinalPointPattern = '/^(?<integer>\d{1,3}(?:' . $others . '\d{3})+)\.(?<decimals>\d+)$/u';
        $this->groupedPattern = '/^(?<integer>\d{1,3}' . $separators . '\d{3}(?:' . $separators . '\d{3})*)(?:[.,](?<decimals>\d+))?$/u';
    }

    /**
     * Whether a text can only be written with a point as the decimal sign: "0.356", "14.8", "0.5 Mio." (a thousands
     * group has three digits and does not start with 0). A table with one such cell writes its points as decimal signs
     * ("5.259" beside "0.356" is five and a quarter), see read().
     */
    public static function hasDecimalPoint(string $text): bool
    {
        return preg_match('/(?<![\d.,])(?:0\.\d+|[1-9]\d*\.(?:\d{1,2}|\d{4,}))(?![\d.])/', $text) === 1;
    }

    /**
     * @param bool $pointIsDecimal a single point between digits is the decimal sign, not a thousands separator
     */
    public function read(string $text, bool $pointIsDecimal = false): ?CellValue
    {
        $text = trim($text);

        if (!$this->amounts->isAmount($text)) {
            return null;
        }

        $isBracketed = str_starts_with($text, '(') && str_ends_with($text, ')');
        if ($isBracketed && !$this->conventions->bracketedAmountsAreNegative) {
            return null;
        }

        if (preg_match($this->pattern, $isBracketed ? substr($text, 1, -1) : $text, $parts) !== 1) {
            return null;
        }

        $number = $this->numberOf($parts['number'], $pointIsDecimal);
        if ($number === null) {
            return null;
        }

        $isNegative = $isBracketed || in_array($parts['sign'] ?? '', ['-', '−', '–'], true);
        $units = array_filter([
            $parts['prefix'] ?? '',
            $parts['million'] ?? '',
            $parts['currency'] ?? '',
            $parts['millionCurrency'] ?? '',
            $parts['percent'] ?? '',
        ], static fn(string $unit): bool => $unit !== '');

        return new CellValue($isNegative ? -$number : $number, $units === [] ? null : implode(' ', $units));
    }

    private function numberOf(string $digits, bool $pointIsDecimal): int|float|null
    {
        $integer = $digits;
        $decimals = null;

        if (preg_match($this->groupedWithFinalPointPattern, $digits, $groups) === 1) {
            // "1’234.567": the point after another separator is the decimal sign, flag or not.
            $integer = (string) preg_replace('/\D/u', '', $groups['integer']);
            $decimals = $groups['decimals'];
        } elseif (preg_match($this->groupedPattern, $digits, $groups) === 1 && !($pointIsDecimal && preg_match('/^\d+\.\d+$/', $digits) === 1) && !str_starts_with($groups['integer'], '0')) {
            $integer = (string) preg_replace('/\D/u', '', $groups['integer']);
            $decimals = $groups['decimals'] ?? null;
        } elseif (preg_match('/^(?<integer>\d+)(?:[.,](?<decimals>\d+))?$/', $digits, $plain) === 1) {
            $integer = $plain['integer'];
            $decimals = $plain['decimals'] ?? null;
        } else {
            return null;
        }

        $number = (float) ($decimals === null ? $integer : $integer . '.' . $decimals);

        return $number === floor($number) && abs($number) < PHP_INT_MAX ? (int) $number : $number;
    }
}
