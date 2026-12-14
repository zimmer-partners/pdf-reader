<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * A line that starts something in an explaining list: an entry (a number from 1 to 99, its text and an amount before the
 * text when there is one) or a further amount of the entry above (a signed amount and its text, without a number). The
 * runs of the line are read, not its segments: the number can stand closer to the text than a column gap, or even share
 * its run with it ("10 Auf den ...").
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class ExplainingListLine
{
    private const string NUMBER_PATTERN = '/^[1-9]\d?$/';
    private const string NUMBER_WITH_TEXT_PATTERN = '/^([1-9]\d?)\s+(\S.*)$/u';
    private const string AMOUNT = '(?:[+\-–]\d[\d’\']*(?:\.\d+)?|\d[\d’\']*\.\d+)';
    private const string AMOUNT_ALONE_PATTERN = '/^' . self::AMOUNT . '$/u';
    private const string AMOUNT_WITH_TEXT_PATTERN = '/^(' . self::AMOUNT . ')\s+(.+)$/u';
    private const string SIGNED_AMOUNT_START_PATTERN = '/^[+\-–]\d/u';

    /**
     * @param string $number     '' for a further amount
     * @param string $amount     '' for an entry without one
     * @param ?float $amountLeft the left edge of the amount, or of the run that starts with it; null when unknown
     * @param ?float $textLeft   the left edge of the text; null when it shares its run, so that the edge is unknown
     */
    private function __construct(
        public string $number,
        public string $amount,
        public string $text,
        public float $left,
        public ?float $amountLeft,
        public ?float $textLeft,
    ) {}

    public static function fromLine(LayoutLine $line): ?self
    {
        $runs = $line->runs === [] ? TableLine::segmentsOf($line) : $line->runs;
        $texts = array_map(static fn(LayoutRun $run): string => $run->text, $runs);

        if (preg_match(self::NUMBER_WITH_TEXT_PATTERN, $texts[0], $match) === 1) {
            $texts[0] = $match[2];

            return self::fromAmountAndText($match[1], $texts, $runs, $line->left, false);
        }

        if (count($texts) > 1 && preg_match(self::NUMBER_PATTERN, $texts[0]) === 1) {
            $number = array_shift($texts);
            array_shift($runs);
            \assert($runs !== []);

            return self::fromAmountAndText($number, $texts, $runs, $line->left, true);
        }

        $further = self::fromAmountAndText('', $texts, $runs, $line->left, true);

        return preg_match(self::SIGNED_AMOUNT_START_PATTERN, $further->amount) === 1 ? $further : null;
    }

    public static function startsWithASignedAmount(LayoutLine $line): bool
    {
        return preg_match(self::SIGNED_AMOUNT_START_PATTERN, $line->text) === 1;
    }

    /**
     * @param non-empty-list<string>    $texts                the texts of the runs after the number
     * @param non-empty-list<LayoutRun> $runs                 the runs of those texts
     * @param bool                      $isFirstRunOfItsOwn   whether the first of them does not hold the number too
     */
    private static function fromAmountAndText(string $number, array $texts, array $runs, float $left, bool $isFirstRunOfItsOwn): self
    {
        $amountLeft = $isFirstRunOfItsOwn ? $runs[0]->left : null;

        if (count($texts) > 1 && preg_match(self::AMOUNT_ALONE_PATTERN, $texts[0]) === 1) {
            return new self($number, $texts[0], implode(' ', array_slice($texts, 1)), $left, $amountLeft, $runs[1]->left);
        }

        $text = implode(' ', $texts);

        if (preg_match(self::AMOUNT_WITH_TEXT_PATTERN, $text, $match) === 1) {
            return new self($number, $match[1], $match[2], $left, $amountLeft, null);
        }

        return new self($number, '', $text, $left, null, $amountLeft);
    }
}
