<?php

declare(strict_types=1);

namespace PdfReader\Layout;

use PdfReader\Profile\Conventions;

/**
 * Reads the forms of a page number from the conventions: `12`, `Seite 12`, `12/40`, `Seite 12 von 40`, `- 12 -`, digits with gaps
 * (`1 0`). Used by the page number analysis and by the text frame analysis, which must agree on what a page number is.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class PageNumberForm
{
    private string $formPattern;
    private ?string $gappedDigitsPattern;
    private string $dashedPattern;

    public function __construct(Conventions $conventions = new Conventions())
    {
        $digits = '\d{1,' . $conventions->maxPageNumberDigits . '}';
        $of = implode('|', array_map(Conventions::quote(...), $conventions->pageOfWords));
        $this->formPattern = '/^(?:(?<word>' . Conventions::quote($conventions->pageWord) . ')\s*)?(?<number>' . $digits . ')(?:\s*(?:' . $of . ')\s*(?<count>' . $digits . '))?$/u';
        $this->dashedPattern = '/^(?<dash>' . implode('|', array_map(Conventions::quote(...), $conventions->pageNumberDashes)) . ')\s*(?<number>' . $digits . ')\s*\\k<dash>$/u';
        $this->gappedDigitsPattern = $conventions->maxPageNumberDigits >= 2 ? '/^\d(?:\s\d){1,' . ($conventions->maxPageNumberDigits - 1) . '}$/u' : null;
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    public function isPageNumberRow(array $row): bool
    {
        return $this->read(RowMeasure::textOf($row)) !== null;
    }

    /**
     * @return array{number: int, count: int|null, isLabelled: bool}|null null when the text is no page number
     */
    public function read(string $text): ?array
    {
        $normalised = (string) preg_replace('/^\s+|\s+$/u', '', (string) preg_replace('/[\s\x{00A0}]+/u', ' ', $text));

        if (preg_match($this->formPattern, $normalised, $matches) === 1) {
            $number = (int) $matches['number'];
            $count = isset($matches['count']) && $matches['count'] !== '' ? (int) $matches['count'] : null;

            // "14 / 7" is no page of a count: a table cell or two tram lines.
            return $number < 1 || ($count !== null && $count < $number) ? null : ['number' => $number, 'count' => $count, 'isLabelled' => ($matches['word'] ?? '') !== ''];
        }

        // "- 35 -" as the landscape pages of a synopsis print it: only a page number is set between two equal dashes.
        if (preg_match($this->dashedPattern, $normalised, $matches) === 1 && (int) $matches['number'] >= 1) {
            return ['number' => (int) $matches['number'], 'count' => null, 'isLabelled' => false];
        }

        if ($this->gappedDigitsPattern !== null && preg_match($this->gappedDigitsPattern, $normalised) === 1) {
            return ['number' => (int) str_replace(' ', '', $normalised), 'count' => null, 'isLabelled' => false];
        }

        return null;
    }
}
