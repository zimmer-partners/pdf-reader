<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The distance between two lines of running text on each page, per font size: the median of the smallest distances, so
 * that blank lines (double distance) do not count. Per font size, because footnotes in a smaller size are set tighter
 * than the body text and would otherwise make every body line look like a new paragraph.
 *
 * Three distances matter to the stages: a blank line (about two pitches, each stage has its own limit), a distance
 * that is clearly more than one pitch but less than a blank line (isMoreThanALineApart): documents written in Word
 * often set their paragraphs only a few points apart; and a blank line measured by the height of the line above instead
 * of the pitch of the page (isABlankLineApartByLineHeight), for a line that stands by itself.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class LinePitches
{
    private const UNKNOWN_PITCH_IN_LINE_HEIGHTS = 1.27;
    private const MIN_PITCH_IN_LINE_HEIGHTS = 0.6;
    private const SAME_PITCH_TOLERANCE = 1.5;
    /** More than this many pitches between the tops of two lines is a blank line (the paragraph, item or quote ends). */
    private const BLANK_LINE_IN_LINE_PITCHES = 1.4;
    /**
     * Measured on 165 documents: up to 1.1 pitches the lines of a sentence run on (rounded positions, a raised number),
     * from 1.15 on nearly every pair of lines is the end of a paragraph and the start of the next one.
     */
    private const CLEARLY_MORE_IN_LINE_PITCHES = 1.15;
    /** From this many pitches between the tops of two lines on, a line has room between them (isALeftOutLineApart()). */
    private const float LEFT_OUT_LINE_IN_LINE_PITCHES = 1.8;

    /**
     * @param array<int, array<string, float>> $pitches page index => font size key => line pitch
     */
    private function __construct(private readonly array $pitches) {}

    /**
     * @param list<FlowItem> $furtherLines  lines that are not among the items of the draft any more, in flow order
     * @param list<FlowItem> $footnoteLines lines of notes that were taken out of the draft, in flow order: they count like
     *                                      its lines and are merged into them by page and top. They must be sorted by page
     *                                      and top, ascending; on a page set in columns a note of the right column can land
     *                                      beside a line of the left one.
     */
    public static function of(StructureDraft $draft, array $furtherLines = [], array $footnoteLines = []): self
    {
        $distances = [];
        $previous = null;
        $isFurther = false;

        // A null item ends a sequence: no distance is measured from the last item of the draft to a further line.
        foreach ([...self::withFootnoteLines($draft->itemsBeforeTheDrawnTables(), $footnoteLines), null, ...$furtherLines] as $item) {
            $isFurther = $isFurther || $item === null;

            if ($item?->line === null) {
                $previous = null;
                continue;
            }

            if ($previous !== null && $previous->pageIndex === $item->pageIndex && $previous->line !== null
                && self::sizeKey($previous->line->fontSize) === self::sizeKey($item->line->fontSize)) {
                $distance = $item->line->top - $previous->line->top;

                // The further lines are those of cells side by side, offset by a few pixels: only a full line counts.
                if ($distance >= ($isFurther ? 1.0 : self::MIN_PITCH_IN_LINE_HEIGHTS) * $item->line->height) {
                    $distances[$item->pageIndex][self::sizeKey($item->line->fontSize)][] = $distance;
                }
            }

            $previous = $item;
        }

        return self::ofDistances($distances);
    }

    /**
     * The pitches of the lines in the cells of one table, measured within each cell only.
     *
     * @param list<non-empty-list<FlowItem>> $cells the line items of each cell from top to bottom
     */
    public static function ofCells(array $cells): self
    {
        $distances = [];

        foreach ($cells as $items) {
            foreach (array_slice($items, 1) as $index => $item) {
                $previous = $items[$index]->line;
                $line = $item->line;
                \assert($previous !== null && $line !== null);
                $distance = $line->top - $previous->top;

                if (self::sizeKey($previous->fontSize) === self::sizeKey($line->fontSize) && $distance >= self::MIN_PITCH_IN_LINE_HEIGHTS * $line->height) {
                    $distances[$item->pageIndex][self::sizeKey($line->fontSize)][] = $distance;
                }
            }
        }

        return self::ofDistances($distances);
    }

    /**
     * The median of the smallest distances of each page and size, so that the gaps between paragraphs do not count.
     *
     * @param array<int, array<string, non-empty-list<float>>> $distances page index => font size key => distances
     */
    private static function ofDistances(array $distances): self
    {
        $pitches = [];
        foreach ($distances as $pageIndex => $distancesBySize) {
            foreach ($distancesBySize as $sizeKey => $sizeDistances) {
                sort($sizeDistances);
                $smallest = array_values(array_filter($sizeDistances, static fn(float $distance): bool => $distance <= self::SAME_PITCH_TOLERANCE * $sizeDistances[0]));
                $pitches[$pageIndex][$sizeKey] = $smallest[intdiv(count($smallest), 2)];
            }
        }

        return new self($pitches);
    }

    /**
     * The items with the footnote lines merged in: a footnote line comes before the first item that stands after it on a
     * later page or lower on its page; a block item (no line) only has a page, so it takes the lines of earlier pages.
     * Items of equal position keep the order of the draft. The footnote lines are taken to be sorted by page and top,
     * ascending (see of()).
     *
     * @param list<FlowItem> $items
     * @param list<FlowItem> $footnoteLines
     *
     * @return list<FlowItem>
     */
    private static function withFootnoteLines(array $items, array $footnoteLines): array
    {
        $merged = [];
        $next = 0;

        foreach ($items as $item) {
            while (isset($footnoteLines[$next]) && self::standsBefore($footnoteLines[$next], $item)) {
                $merged[] = $footnoteLines[$next++];
            }

            $merged[] = $item;
        }

        return [...$merged, ...array_slice($footnoteLines, $next)];
    }

    private static function standsBefore(FlowItem $footnoteLine, FlowItem $item): bool
    {
        if ($footnoteLine->pageIndex !== $item->pageIndex) {
            return $footnoteLine->pageIndex < $item->pageIndex;
        }

        return $item->line !== null && $footnoteLine->line !== null && $footnoteLine->line->top < $item->line->top;
    }

    /**
     * The pitch of the page and size of a line; without a measured pitch a multiple of the line height.
     */
    public function pitchFor(FlowItem $item): float
    {
        $line = $item->line;
        \assert($line !== null);

        return $this->pitches[$item->pageIndex][self::sizeKey($line->fontSize)] ?? $line->height * self::UNKNOWN_PITCH_IN_LINE_HEIGHTS;
    }

    /**
     * A blank line stands between the two lines of one page: their tops are more than 1.4 pitches apart. Less than that
     * but clearly more than a pitch is isMoreThanALineApart(). The stages that end a paragraph, a list item or a quote at
     * a blank line all ask this one question.
     */
    public function isABlankLineApart(FlowItem $previous, FlowItem $current): bool
    {
        \assert($previous->line !== null && $current->line !== null);

        return $current->line->top - $previous->line->top > self::BLANK_LINE_IN_LINE_PITCHES * $this->pitchFor($current);
    }

    /**
     * A blank line by the height of the line above alone, for a line that stands by itself (the column headings of a
     * table): the pitch measured on the page would come from the distance to what stands below it.
     */
    public function isABlankLineApartByLineHeight(FlowItem $previous, FlowItem $current): bool
    {
        \assert($previous->line !== null && $current->line !== null);

        return $current->line->top - $previous->line->top
            > self::BLANK_LINE_IN_LINE_PITCHES * self::UNKNOWN_PITCH_IN_LINE_HEIGHTS * $previous->line->height;
    }

    /**
     * At least one line could stand between the two lines of one page. 1.8 and not 2 pitches, because the positions are rounded.
     */
    public function isALeftOutLineApart(FlowItem $previous, FlowItem $current): bool
    {
        \assert($previous->line !== null && $current->line !== null);

        return $current->line->top - $previous->line->top > self::LEFT_OUT_LINE_IN_LINE_PITCHES * $this->pitchFor($current);
    }

    /**
     * The two lines of one page are clearly further apart than the lines of a paragraph. The smaller of the distances
     * between their tops and between their bottoms counts: a line with a higher character (a dash from another font) has
     * its top earlier, which must not look like a gap below it.
     */
    public function isMoreThanALineApart(FlowItem $previous, FlowItem $current): bool
    {
        $before = $previous->line;
        $line = $current->line;
        \assert($before !== null && $line !== null);

        $distanceOfTops = $line->top - $before->top;
        $distanceOfBottoms = ($line->top + $line->height) - ($before->top + $before->height);

        return min($distanceOfTops, $distanceOfBottoms) > self::CLEARLY_MORE_IN_LINE_PITCHES * $this->pitchFor($current);
    }

    /** Font sizes as array keys; the same rounding as LayoutLine::styleKey(). */
    private static function sizeKey(float $fontSize): string
    {
        return sprintf('%.0f', $fontSize);
    }
}
