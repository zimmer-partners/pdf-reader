<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;

/**
 * A line inside a table candidate, split into segments: runs closer than the column gap are one segment (one cell
 * text), a larger gap separates two cells. A row line starts a row of the table, a continuation line carries the
 * second line of a wrapped cell.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final readonly class TableLine
{
    /** A gap counts as a column gap from this size on, or from 1.2 line heights when that is more. */
    public const MIN_COLUMN_GAP_PIXELS = 12.0;
    private const COLUMN_GAP_IN_LINE_HEIGHTS = 1.2;
    /**
     * Two numbers this far apart are two cells: narrow columns of numbers stand closer than the column gap. So are two
     * numbers that overlap by as much: texts drawn over each other are never the groups of one number.
     */
    private const float MIN_GAP_BETWEEN_NUMBERS_PIXELS = 4.0;
    /** The footnote references of a row in the margin: numbers separated by commas ("1,9,11"). */
    private const string REFERENCES_PATTERN = '/^\d{1,3}(?:,\d{1,3})*$/';
    /** What a reference list that breaks leaves for the next line: "0" of "1,10", ",11" of "1,9,11". */
    private const string REST_OF_REFERENCES_PATTERN = '/^,?\d{1,3}(?:,\d{1,3})*$/';
    /** The long dash of an empty cell, which no range of numbers is written with. */
    private const string EMPTY_CELL_DASH = '—';

    /**
     * @param int                       $position the position of the line in the items of the draft
     * @param non-empty-list<LayoutRun> $segments
     */
    private function __construct(
        public int $position,
        public FlowItem $item,
        public array $segments,
        public bool $isContinuation,
        public ?LayoutRun $trailingReference = null,
    ) {}

    public static function row(int $position, FlowItem $item): self
    {
        return new self($position, $item, self::segmentsOf(self::lineOf($item)), false);
    }

    public static function continuation(int $position, FlowItem $item): self
    {
        return new self($position, $item, self::segmentsOf(self::lineOf($item)), true);
    }

    /**
     * A line with a column gap whose first segment is not only a list marker: "1." at the left edge and the question at
     * a tab stop is a numbered list item, not a table row. A small "o" only counts as a marker when the text of the
     * item is the one other segment; with several more cells it is a mark in a table ("o | label | amount").
     */
    public static function isTabular(LayoutLine $line): bool
    {
        $segments = self::segmentsOf($line);

        if (count($segments) < 2) {
            return false;
        }

        $firstText = $segments[0]->text;
        $isBulletOfAnItem = ListMarker::isOnlyAMarker($firstText) && !(ListMarker::isSmallOBullet($firstText) && count($segments) > 2);

        return !$isBulletOfAnItem;
    }

    /**
     * The segments of a line from left to right. A line without runs (built in tests of other stages) is one segment.
     * The footnote references in the margin are no segments (see marginReferenceOf()), unless the line is nothing else.
     *
     * @return non-empty-list<LayoutRun>
     */
    public static function segmentsOf(LayoutLine $line): array
    {
        if ($line->runs === []) {
            return [new LayoutRun($line->text, $line->left, $line->right, $line->bold)];
        }

        $minimumGap = max(self::MIN_COLUMN_GAP_PIXELS, self::COLUMN_GAP_IN_LINE_HEIGHTS * $line->height);
        $segments = [];

        foreach (self::cellRunsOf($line->runs) as $run) {
            $last = array_key_last($segments);

            if ($last === null || self::isAnotherCell($segments[$last], $run, $minimumGap)) {
                $segments[] = $run;
                continue;
            }

            $text = $segments[$last]->text . ' ' . $run->text;
            $segments[$last] = new LayoutRun(
                $text,
                $segments[$last]->left,
                max($segments[$last]->right, $run->right),
                $segments[$last]->bold && $run->bold,
                $segments[$last]->italic && $run->italic,
                parts: EmphasisPart::joined(EmphasisPart::partsOf($segments[$last]), EmphasisPart::partsOf($run), $text) ?? [],
            );
        }

        return $segments;
    }

    private static function isAnotherCell(LayoutRun $segment, LayoutRun $run, float $minimumGap): bool
    {
        $gap = $run->left - $segment->right;

        return $gap >= $minimumGap || (abs($gap) >= self::MIN_GAP_BETWEEN_NUMBERS_PIXELS
            && self::isCellOfNumbers($segment->text)
            && self::isCellOfNumbers($run->text));
    }

    private static function isCellOfNumbers(string $text): bool
    {
        return $text === self::EMPTY_CELL_DASH || AmountText::isNumberWithoutLetters($text);
    }

    /**
     * The runs that make up a segment of this line, as pdftohtml delivered them; a segment without runs is its own.
     *
     * @return non-empty-list<LayoutRun>
     */
    public function runsOf(LayoutRun $segment): array
    {
        $runs = array_values(array_filter(
            self::lineOf($this->item)->runs,
            static fn(LayoutRun $run): bool => !$run->isMarginReference && $run->left >= $segment->left && $run->right <= $segment->right,
        ));

        return $runs === [] ? [$segment] : $runs;
    }

    /**
     * The footnote references in the margin of the line as one text, null when it has none.
     */
    public function marginReference(): ?string
    {
        $runs = self::lineOf($this->item)->runs;
        $references = $runs === [] || self::cellRunsOf($runs) === $runs
            ? []
            : array_map(static fn(LayoutRun $run): string => $run->text, array_filter($runs, static fn(LayoutRun $run): bool => $run->isMarginReference));

        if ($this->trailingReference !== null) {
            $references[] = $this->trailingReference->text;
        }

        return $references === [] ? null : implode(' ', $references);
    }

    /**
     * The extent of the footnote references that the layout reader marked in the margin of this line.
     *
     * @return ?array{float, float} left and right edge, null when the line has none
     */
    public function marginReferenceExtent(): ?array
    {
        $runs = array_filter(self::lineOf($this->item)->runs, static fn(LayoutRun $run): bool => $run->isMarginReference);

        return self::extentOf($runs);
    }

    /**
     * The extent of every footnote reference of this line: those the layout reader marked and the one taken from the
     * last segment.
     *
     * @return ?array{float, float} left and right edge, null when the line has none
     */
    public function referenceExtent(): ?array
    {
        $marked = array_filter(self::lineOf($this->item)->runs, static fn(LayoutRun $run): bool => $run->isMarginReference);

        return self::extentOf($this->trailingReference === null ? $marked : [...$marked, $this->trailingReference]);
    }

    /**
     * @param array<LayoutRun> $runs
     *
     * @return ?array{float, float}
     */
    private static function extentOf(array $runs): ?array
    {
        return $runs === [] ? null : [min(array_map(static fn(LayoutRun $run): float => $run->left, $runs)), max(array_map(static fn(LayoutRun $run): float => $run->right, $runs))];
    }

    /**
     * The same line with other segments (a tab letter taken off the header).
     *
     * @param non-empty-list<LayoutRun> $segments
     */
    public function withSegments(array $segments): self
    {
        return new self($this->position, $this->item, $segments, $this->isContinuation, $this->trailingReference);
    }

    /**
     * Whether the line carries a footnote reference in the margin, marked by the layout reader or taken from its last
     * segment.
     */
    public function hasMarginReference(): bool
    {
        return $this->marginReference() !== null;
    }

    /**
     * The same line with its last segment as the footnote reference of its row (a digit behind the last value that the
     * layout reader did not mark).
     */
    public function withLastSegmentAsReference(): self
    {
        $segments = array_slice($this->segments, 0, -1);
        \assert($segments !== []);

        return new self($this->position, $this->item, $segments, $this->isContinuation, $this->segments[array_key_last($this->segments)]);
    }

    /**
     * @param non-empty-list<LayoutRun> $runs the runs of a line
     *
     * @return non-empty-list<LayoutRun> the runs without the references in the margin; all runs of a line of nothing else
     */
    private static function cellRunsOf(array $runs): array
    {
        $cellRuns = array_values(array_filter($runs, static fn(LayoutRun $run): bool => !$run->isMarginReference));

        return $cellRuns === [] ? $runs : $cellRuns;
    }

    /**
     * A label that goes on in the line below: it ends in a hyphenated word, a comma, "und" or "oder", or the line below
     * starts in lower case. Such a label stands above the row that carries its amount.
     */
    public static function wrapsOnto(string $text, string $nextText): bool
    {
        return preg_match('/(?:\p{L}-|,|(?<!\p{L})(?:und|oder))$/u', trim($text)) === 1 || preg_match('/^\p{Ll}/u', $nextText) === 1;
    }

    /**
     * Footnote references as one text: numbers separated by commas.
     */
    public static function isReferenceList(string $text): bool
    {
        return preg_match(self::REFERENCES_PATTERN, $text) === 1;
    }

    /**
     * Whether a text is the rest of a list of references that a narrow cell breaks: it starts with a comma, or the list
     * above has a comma already ("1,1" and "0" are "1,10", "2,3" and ",4" are "2,3,4"). A number under a number is no
     * rest ("39" and "40" in a table of contents are two page numbers).
     */
    public static function isTheRestOfReferences(string $above, string $rest): bool
    {
        return preg_match(self::REFERENCES_PATTERN, $above) === 1
            && preg_match(self::REST_OF_REFERENCES_PATTERN, $rest) === 1
            && (str_starts_with($rest, ',') || (str_contains($above, ',') && !str_contains($rest, ',')));
    }

    /**
     * The rest of a word that a segment above breaks with a hyphen: it starts in lower case, inside the width of that
     * segment. It may start right of the segment's left edge, which can be a bullet or spaces ("  Jährliche ... Frei-"
     * at 137, "raum (ZBE)" at 164).
     */
    public static function goesOnWithTheHyphenatedWordOf(LayoutRun $above, LayoutRun $segment): bool
    {
        return preg_match('/\p{L}-$/u', trim($above->text)) === 1
            && preg_match('/^\p{Ll}/u', $segment->text) === 1
            && $segment->left >= $above->left - TableBuilder::ANCHOR_TOLERANCE
            && $segment->left < $above->right;
    }

    /**
     * The same line with another first segment (a wrapped label joined to it).
     */
    public function withFirstSegment(LayoutRun $segment): self
    {
        $segments = $this->segments;
        $segments[0] = $segment;

        return new self($this->position, $this->item, $segments, $this->isContinuation, $this->trailingReference);
    }

    public function isTabularRow(): bool
    {
        return !$this->isContinuation && count($this->segments) >= 2;
    }

    private static function lineOf(FlowItem $item): LayoutLine
    {
        \assert($item->line !== null);

        return $item->line;
    }
}
