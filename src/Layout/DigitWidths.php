<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * How wide a digit is on a page, for each height, font size and weight of its text. A fragment that is one number holds nothing
 * but its characters, so its width tells the width of a digit; a fused text also holds gaps that are wider than the
 * spaces pdftohtml wrote for them.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class DigitWidths
{
    private const ONE_NUMBER = '/^\s?[+\-–−]?[\d’\'.,]*\d%?\s?$/u';

    /** @param array<string, float> $widthsByStyle */
    private function __construct(private array $widthsByStyle) {}

    /**
     * @param list<TextFragment> $fragments
     * @param list<string>       $rawTexts  the texts of the fragments, at the same indexes, with their spaces
     */
    public static function measure(array $fragments, array $rawTexts): self
    {
        $samples = [];

        foreach ($fragments as $index => $fragment) {
            // An upright character that pdftohtml gives no width (a stroke of TeX read as "6") tells nothing.
            if (!$fragment->hasNoWidth() && preg_match(self::ONE_NUMBER, $rawTexts[$index]) === 1) {
                $samples[self::styleOf($fragment)][] = ($fragment->right - $fragment->left) / FusedCells::widthInDigits($rawTexts[$index]);
            }
        }

        return new self(array_map(self::median(...), $samples));
    }

    /** The width of a digit set like the fragment, null when the page has no single number of that style. */
    public function forFragment(TextFragment $fragment): ?float
    {
        return $this->widthsByStyle[self::styleOf($fragment)] ?? null;
    }

    private static function styleOf(TextFragment $fragment): string
    {
        return $fragment->height . '/' . $fragment->fontSize . ($fragment->bold ? ' bold' : ' regular');
    }

    /**
     * The upper one of the two middle values when their number is even.
     *
     * @param non-empty-list<float> $widths
     */
    private static function median(array $widths): float
    {
        sort($widths);

        return $widths[intdiv(count($widths), 2)];
    }
}
