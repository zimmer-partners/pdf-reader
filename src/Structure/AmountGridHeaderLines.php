<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\AmountGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * The header lines of the lines of a complete drawn grid of amounts: the leading lines of labels (no value, years count as
 * labels, at most four) that look like a header: a bold text, a smaller type than the rows below or two labels that
 * start with a year. A title alone in the first column names a group of rows and is none. Split out of AmountGridRows,
 * which cuts the rows and cells.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class AmountGridHeaderLines
{
    /** A line of labels this close to the first line below it (as a share of the usual distance of the body lines) is the start of a wrapped label. */
    private const float MAX_SHARE_OF_THE_PITCH_OF_A_WRAPPED_LINE = 0.85;

    /** A line of labels that is no header on its own and is no further from the line below than this share of the usual distance of the body lines is a row of the body. */
    private const float MAX_SHARE_OF_THE_PITCH_OF_A_ROW = 1.15;

    private const int MAX_HEADER_ROWS = 4;
    /** Two labels that start with a year set a row apart as a header. */
    private const int MIN_LABELS_WITH_A_YEAR = 2;
    /** A letter, a percent sign, or a year or range of years at the start. */
    private const string LABEL_PATTERN = '/\p{L}|%|^(?:19|20)\d\d/u';
    /** A year alone is a label of a column, as in the header of a table of years. */
    private const string YEAR_ONLY_PATTERN = '/^(?:19|20)\d\d$/';
    private const string YEAR_PATTERN = '/^(?:19|20)\d\d/';

    public function __construct(private TableHeader $header) {}

    /**
     * Whether the text is a year and nothing else.
     */
    public static function isYear(string $text): bool
    {
        return preg_match(self::YEAR_ONLY_PATTERN, $text) === 1;
    }

    /**
     * Whether the first line is a title of the box that the table stands in ("Investitionsrechnung" above the header), no
     * row of it: it stands alone in the first column and a header follows.
     *
     * @param non-empty-list<LayoutLine> $lines
     */
    public function isTitleAboveTheHeader(array $lines, AmountGrid $grid): bool
    {
        return count($lines) > 1 && $this->isTitleOfAGroup($lines[0], $grid) && $this->findLinesOfAHeader(array_slice($lines, 1), $grid) !== [];
    }

    /**
     * The leading lines (at most four) that are lines of labels, when they look like a header: a bold run, a
     * smaller type than the lines below them or two labels that start with a year.
     *
     * @param list<LayoutLine> $lines
     *
     * @return array<int, true> the indexes of the lines
     */
    public function findLinesOfAHeader(array $lines, AmountGrid $grid): array
    {
        $count = 0;

        while ($count < count($lines) && $count < self::MAX_HEADER_ROWS + 1
            && $this->isLineOfLabels($lines[$count]) && !$this->isTitleOfAGroup($lines[$count], $grid)) {
            ++$count;
        }

        $header = array_slice($lines, 0, $count);
        $body = array_slice($lines, $count);

        if ($header === [] || $body === []) {
            return [];
        }

        $bodyFontSize = min(array_map(static fn(LayoutLine $line): float => $line->fontSize, $body));
        $isLookingLikeAHeader = array_any($header, static fn(LayoutLine $line): bool => array_any($line->runs, static fn(LayoutRun $run): bool => $run->bold))
            || max(array_map(static fn(LayoutLine $line): float => $line->fontSize, $header)) < $bodyFontSize
            || count(array_filter(array_merge(...array_map(static fn(LayoutLine $line): array => $line->runs, $header)), static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1)) >= self::MIN_LABELS_WITH_A_YEAR;

        if (!$isLookingLikeAHeader) {
            return [];
        }

        // The first row of the body can stand among the lines of labels: a row of text ("Grundstücke | keine Abschreibung",
        // set like the rows below it) or the first line of a label that wraps ("Hochbau | Muttenz, ..." above its values).
        $pitchOfTheBody = $this->findUsualPitch($body);
        $lineBelow = $body[0];

        while ($header !== [] && $pitchOfTheBody !== null && !$this->isLineWithAYear(end($header))) {
            $pitch = $this->centreOf($lineBelow) - $this->centreOf(end($header));
            $isWrapped = $pitch < self::MAX_SHARE_OF_THE_PITCH_OF_A_WRAPPED_LINE * $pitchOfTheBody;
            $isRow = !$this->isLineOfAHeader(end($header), $bodyFontSize) && $pitch <= self::MAX_SHARE_OF_THE_PITCH_OF_A_ROW * $pitchOfTheBody;

            if (!$isWrapped && !$isRow) {
                break;
            }

            $lineBelow = array_pop($header);
        }

        return array_fill_keys(array_keys($header), true);
    }

    /**
     * Whether this line looks like a line of a header on its own: bold, smaller than the body or with a year.
     */
    private function isLineOfAHeader(LayoutLine $line, float $bodyFontSize): bool
    {
        return array_any($line->runs, static fn(LayoutRun $run): bool => $run->bold || preg_match(self::YEAR_PATTERN, $run->text) === 1)
            || $line->fontSize < $bodyFontSize;
    }

    private function isLineWithAYear(LayoutLine $line): bool
    {
        return array_any($line->runs, static fn(LayoutRun $run): bool => preg_match(self::YEAR_PATTERN, $run->text) === 1);
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return ?float the median distance between the lines, null when there are fewer than three
     */
    private function findUsualPitch(array $lines): ?float
    {
        if (count($lines) < 3) {
            return null;
        }

        $pitches = [];

        foreach (array_slice($lines, 1) as $index => $line) {
            $pitches[] = $this->centreOf($line) - $this->centreOf($lines[$index]);
        }

        sort($pitches);

        return $pitches[intdiv(count($pitches), 2)];
    }

    private function isTitleOfAGroup(LayoutLine $line, AmountGrid $grid): bool
    {
        return count($line->runs) === 1 && $grid->columnOf($line->runs[0]) === 0;
    }

    private function isLineOfLabels(LayoutLine $line): bool
    {
        return $line->runs !== [] && array_all($line->runs, fn(LayoutRun $run): bool => (!$this->header->isValue($run->text) && ($run->bold || preg_match(self::LABEL_PATTERN, $run->text) === 1)) || self::isYear($run->text));
    }

    private function centreOf(LayoutLine $line): float
    {
        return $line->top + $line->height / 2;
    }
}
