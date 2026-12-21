<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PageNumberMark;
use PdfReader\Layout\PageNumberZone;

/**
 * The rest of a line that holds a page number mark (the runs beside the mark): where it stands and how it is set. A running
 * header whose title changes per chapter ("1.2 Zusammenfassung 13", "1.3 Erfolgsrechnung 15") puts its title in the same
 * place and style on every page of a side: the same zone, the same end of the line for the number, the same row, one edge
 * in common (a title starts at the same place, or ends beside the number) and the same weight and size.
 *
 * @internal Helper of PageNumberRemover, not part of the public API.
 */
final readonly class MarkedLineRest
{
    /** Edges of the same place on different pages differ by this much (pixels): the titles of bvb stand at 171 and 173. */
    private const EDGE_TOLERANCE_PX = 3.0;

    /** Share of the height of the mark by which the tops of the same row on different pages may differ. */
    private const TOP_TOLERANCE_SHARE_OF_HEIGHT = 0.5;

    /** Font sizes of one style on different pages differ by rounding only: this much (points). */
    private const FONT_SIZE_TOLERANCE = 0.5;

    /**
     * Ten parameters (A6): the constructor is private, of() is the interface and measures them from the mark and the runs.
     */
    private function __construct(
        public int $pageIndex,
        public string $text,
        private PageNumberZone $zone,
        private bool $isMarkAtTheEnd,
        private float $top,
        private float $height,
        private float $left,
        private float $right,
        private bool $isBold,
        private float $fontSize,
    ) {}

    /**
     * @param non-empty-list<LayoutRun> $runsOfTheRest the runs of the line beside the mark
     */
    public static function of(int $pageIndex, PageNumberMark $mark, array $runsOfTheRest): self
    {
        $first = $runsOfTheRest[0];
        $last = $runsOfTheRest[array_key_last($runsOfTheRest)];
        $isBold = array_all($runsOfTheRest, static fn(LayoutRun $run): bool => $run->bold);
        $fontSize = max(array_map(static fn(LayoutRun $run): float => $run->fontSize, $runsOfTheRest));

        $text = implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $runsOfTheRest));

        return new self($pageIndex, $text, $mark->zone, $mark->left >= $last->right, $mark->top, $mark->height, $first->left, $last->right, $isBold, $fontSize);
    }

    public function standsInThePlaceOf(self $other): bool
    {
        $hasACommonEdge = abs($this->left - $other->left) <= self::EDGE_TOLERANCE_PX || abs($this->right - $other->right) <= self::EDGE_TOLERANCE_PX;
        $isInTheSameRow = abs($this->top - $other->top) <= self::TOP_TOLERANCE_SHARE_OF_HEIGHT * min($this->height, $other->height);

        return $this->zone === $other->zone && $this->isMarkAtTheEnd === $other->isMarkAtTheEnd && $isInTheSameRow && $hasACommonEdge
            && $this->isSetLike($other);
    }

    /**
     * The same weight, and the same size where the layout reader measured both (a run of the table stages has none).
     */
    private function isSetLike(self $other): bool
    {
        $isSizeUnknown = $this->fontSize <= 0.0 || $other->fontSize <= 0.0;

        return $this->isBold === $other->isBold && ($isSizeUnknown || abs($this->fontSize - $other->fontSize) <= self::FONT_SIZE_TOLERANCE);
    }
}
