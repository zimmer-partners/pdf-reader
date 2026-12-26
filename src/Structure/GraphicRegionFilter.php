<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\VectorRegion;

/**
 * The checks on a vector region that need nothing but the text around it: which lines belong to it, and whether it holds
 * far more text than a drawing normally does (running text between a few rules).
 *
 * A region is judged once: the first stage that asks (judgeRegionsUnlessAlreadyJudged()) stores the answer in the draft,
 * and every later one takes it, whatever the stages between have made of the lines. In the standard profile
 * HeadingDetector asks first, while every line is still a line, and VectorFigureStage takes its answer: no region is text
 * for the headings and a graphic for the hints. Without HeadingDetector, VectorFigureStage is the first.
 *
 * A region is running text, not a graphic, when the lines inside it
 * - are more than 12 per shape, or cover more than half of its area, or
 * - include more than 10 lines wider than 60 % of the region (sentences, not labels; the merged label rows of an organigram reach 7;
 *   a row whose labels are further apart than 4 line heights is no sentence, it is the street names of a map at one height), or
 * - hold more than 70 % of the characters of the page and are long on average (the page has no other text but sentences).
 *
 * A region holds rows of values, not a graphic, when lines inside it have words and end in two or more amounts and
 * these amounts stand in columns (at least 2 right edges that 3 lines share): the rows of a table in a shaded box, also when
 * the tables do not take them (TableBuilder refused them). The numbers of a map or a chart stand anywhere.
 *
 * A region is what the text stands on, not a graphic, when it consists of nothing but background shapes (a photograph with
 * a panel, the tinted cells of a table) and at least 90 % of the characters inside it stand on them. The labels of a bar
 * chart made of rectangles stand beside the bars. Headings and tables made of the lines of the region count as its text,
 * for a profile whose first asking stage runs after they were made. Shapes that hang together only through connectors are
 * never such a background: they are the boxes of an organigram, and their text is its labels. Only this check asks for
 * that mark; the ruled grids (GridGeometry) do not, since a rule may bridge two tinted bands of a table.
 *
 * Not decided here: the decoration of a table (the tables that TableDetector finds later cover the region); that check
 * stays in VectorFigureStage.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class GraphicRegionFilter
{
    public const MIN_LINE_SHARE_INSIDE = 0.7;
    public const MAX_LINES_PER_SHAPE = 12;
    public const MAX_TEXT_AREA_SHARE = 0.5;
    public const WIDE_LINE_SHARE_OF_REGION = 0.6;
    public const MAX_WIDE_LINES = 10;
    public const MAX_SENTENCE_GAP_IN_LINE_HEIGHTS = 4.0;
    public const MAX_RASTER_LABEL_LENGTH = 60;
    public const MAX_RASTER_LABEL_SHARE_OF_BODY_SIZE = 0.85;
    public const MAX_SHARE_OF_PAGE_TEXT = 0.7;
    public const MIN_AVERAGE_LINE_LENGTH_OF_SENTENCES = 35;
    public const MIN_ROWS_OF_VALUES_PER_COLUMN = 3;
    public const MIN_COLUMNS_OF_VALUES_OF_A_TABLE = 2;
    public const MIN_AMOUNTS_OF_A_ROW_OF_VALUES = 2;
    public const WORD_PATTERN = '/\p{L}{2,}/u';

    /**
     * Chosen in step 9Cb, not measured: the corpora hold only regions with 100 % of their text on the backgrounds and
     * regions far below (0 to 5 %, and figures with one other shape). Strict on purpose: where the bound fails, the text is
     * listed as lost as before, while a loose bound lets the labels of a chart into the text unlisted.
     */
    public const MIN_SHARE_OF_TEXT_ON_BACKGROUNDS = 0.9;

    /**
     * Whether the line lies at least 70 % inside the region; a line without height or width (nothing to measure a share
     * with) counts when its centre lies inside.
     */
    public static function holdsLine(VectorRegion $region, LayoutLine $line, float $bodyFontSize): bool
    {
        if ($region->rasterOnly && !self::looksLikeALabel($line, $bodyFontSize)) {
            return false;
        }

        return self::holdsBox($region, FlowBounds::ofLine($line));
    }

    /**
     * The same measure for a line and for a block made of lines, so a heading is held like the line it was made of.
     */
    private static function holdsBox(VectorRegion $region, FlowBounds $box): bool
    {
        if ($box->area() <= 0.0) {
            return self::hasItsCentreInside($box, $region->top, $region->left, $region->bottom, $region->right);
        }

        return $region->shareInside($box->top, $box->left, $box->bottom, $box->right) >= self::MIN_LINE_SHARE_INSIDE;
    }

    /**
     * Whether the centre of the box lies between the given edges: the answer for a box without area, which has no share.
     */
    private static function hasItsCentreInside(FlowBounds $box, float $top, float $left, float $bottom, float $right): bool
    {
        $centreTop = ($box->top + $box->bottom) / 2;
        $centreLeft = ($box->left + $box->right) / 2;

        return $centreTop >= $top && $centreTop <= $bottom && $centreLeft >= $left && $centreLeft <= $right;
    }

    /**
     * On a raster image only labels leave the text: a short line that is no sentence, not bold and set clearly smaller
     * than the body text (the labels of a plan are 11 points beside a body text of 15). Body text on or beside an image
     * (a list next to a picture box), a sentence or a title set on a photo stays where it is; the cost of a label that
     * stays is one stray line, the cost of a sentence that goes is a hole in the text.
     */
    private static function looksLikeALabel(LayoutLine $line, float $bodyFontSize): bool
    {
        return !$line->bold
            && $bodyFontSize > 0.0
            && $line->fontSize <= self::MAX_RASTER_LABEL_SHARE_OF_BODY_SIZE * $bodyFontSize
            && mb_strlen($line->text) <= self::MAX_RASTER_LABEL_LENGTH
            && !SentenceEnd::isAt($line->text);
    }

    /**
     * The font size that carries most characters of the lines of the flow: the size of the body text.
     *
     * @param list<FlowItem> $items
     */
    public static function bodyFontSize(array $items): float
    {
        $characters = [];

        foreach ($items as $item) {
            if ($item->line !== null) {
                $key = (string) round($item->line->fontSize, 1);
                $characters[$key] = ($characters[$key] ?? 0) + mb_strlen($item->line->text);
            }
        }

        return $characters === [] ? 0.0 : (float) array_search(max($characters), $characters, true);
    }

    /**
     * The draft with the answer which of its regions are graphics (StructureDraft::$regionsJudgedAsGraphics): the draft
     * itself when it carries one already, also when that is the empty list.
     */
    public static function judgeRegionsUnlessAlreadyJudged(StructureDraft $draft, AmountText $amountText): StructureDraft
    {
        return $draft->regionsJudgedAsGraphics !== null
            ? $draft
            : $draft->withRegionsJudgedAsGraphics(self::withoutRegionsOfText($draft, $amountText));
    }

    /**
     * A stage never asks here but through judgeRegionsUnlessAlreadyJudged(), else a region is judged twice.
     *
     * @return list<VectorRegion> the regions of the draft that hold neither running text nor rows of values and are not
     *                            the background of their text
     */
    public static function withoutRegionsOfText(StructureDraft $draft, AmountText $amountText): array
    {
        $bodyFontSize = self::bodyFontSize($draft->items);

        return array_values(array_filter(
            $draft->vectorRegions,
            static fn(VectorRegion $region): bool => !self::standsUnderText($region, $draft->items, $bodyFontSize)
                && !self::holdsRunningText($region, $draft->items, $bodyFontSize)
                && !self::holdsRowsOfValues($region, $draft->items, $bodyFontSize, $amountText),
        ));
    }

    /**
     * Whether the region is nothing but the background of the text inside it. A region without text is not: it stays a
     * graphic without text and keeps its hint. Nor is one that only connectors hold together.
     *
     * @param list<FlowItem> $items
     */
    public static function standsUnderText(VectorRegion $region, array $items, float $bodyFontSize): bool
    {
        if ($region->backgroundBoxes === [] || $region->isJoinedByConnectors) {
            return false;
        }

        $charactersInside = 0;
        $charactersOnBackgrounds = 0;

        foreach ($items as $item) {
            // Asked first: bounds() builds a box for every item, and most items of a document stand on another page.
            if ($item->pageIndex !== $region->pageIndex) {
                continue;
            }

            $box = $item->bounds();

            if ($box === null || !self::holdsLineOrBlock($region, $item, $box, $bodyFontSize)) {
                continue;
            }

            $characters = mb_strlen($item->line->text ?? $item->block?->readableText() ?? '');
            $charactersInside += $characters;
            $charactersOnBackgrounds += self::standsOnBackgrounds($box, $region->backgroundBoxes) ? $characters : 0;
        }

        return $charactersInside > 0 && $charactersOnBackgrounds >= self::MIN_SHARE_OF_TEXT_ON_BACKGROUNDS * $charactersInside;
    }

    private static function holdsLineOrBlock(VectorRegion $region, FlowItem $item, FlowBounds $box, float $bodyFontSize): bool
    {
        return $item->line !== null
            ? self::holdsLine($region, $item->line, $bodyFontSize)
            : self::holdsBox($region, $box);
    }

    /**
     * Whether the backgrounds taken together cover at least 70 % of the box (a line may lie across several tinted cells);
     * a box without area counts when its centre lies on one of them.
     *
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    private static function standsOnBackgrounds(FlowBounds $box, array $backgroundBoxes): bool
    {
        if ($box->area() <= 0.0) {
            return array_any(
                $backgroundBoxes,
                static fn(array $background): bool => self::hasItsCentreInside($box, $background['top'], $background['left'], $background['bottom'], $background['right']),
            );
        }

        return self::measureCoveredArea($box, $backgroundBoxes) >= self::MIN_LINE_SHARE_INSIDE * $box->area();
    }

    /**
     * The area of the box that the backgrounds cover, each spot counted once: the tinted cells of a table are often drawn
     * twice. Between two neighbouring left or right edges the same backgrounds lie side by side over the whole width, so
     * there the covered area is that width times their merged heights.
     *
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     */
    private static function measureCoveredArea(FlowBounds $box, array $backgroundBoxes): float
    {
        $parts = self::cutBackgroundsToBox($box, $backgroundBoxes);
        $edges = [...array_column($parts, 'left'), ...array_column($parts, 'right')];
        sort($edges);
        $coveredArea = 0.0;

        foreach (array_slice($edges, 1) as $index => $right) {
            $left = $edges[$index];

            if ($right > $left) {
                $spanning = array_values(array_filter($parts, static fn(array $part): bool => $part['left'] <= $left && $part['right'] >= $right));
                $coveredArea += ($right - $left) * self::measureMergedHeight($spanning);
            }
        }

        return $coveredArea;
    }

    /**
     * @param list<array{top: float, left: float, bottom: float, right: float}> $backgroundBoxes
     *
     * @return list<array{top: float, left: float, bottom: float, right: float}> the parts of the backgrounds inside the box
     */
    private static function cutBackgroundsToBox(FlowBounds $box, array $backgroundBoxes): array
    {
        $parts = array_map(static fn(array $background): array => [
            'top' => max($box->top, $background['top']),
            'left' => max($box->left, $background['left']),
            'bottom' => min($box->bottom, $background['bottom']),
            'right' => min($box->right, $background['right']),
        ], $backgroundBoxes);

        return array_values(array_filter($parts, static fn(array $part): bool => $part['bottom'] > $part['top'] && $part['right'] > $part['left']));
    }

    /**
     * The height that the parts cover together, where they overlap counted once.
     *
     * @param list<array{top: float, left: float, bottom: float, right: float}> $parts
     */
    private static function measureMergedHeight(array $parts): float
    {
        usort($parts, static fn(array $first, array $second): int => $first['top'] <=> $second['top']);
        $mergedHeight = 0.0;
        $coveredTo = -INF;

        foreach ($parts as $part) {
            $mergedHeight += max(0.0, $part['bottom'] - max($coveredTo, $part['top']));
            $coveredTo = max($coveredTo, $part['bottom']);
        }

        return $mergedHeight;
    }

    /**
     * @param list<FlowItem> $items
     */
    public static function holdsRowsOfValues(VectorRegion $region, array $items, float $bodyFontSize, AmountText $amountText): bool
    {
        /** @var list<array{float, int}> $rightEdges right edge of an amount and the line it stands in */
        $rightEdges = [];

        foreach ($items as $position => $item) {
            if ($item->pageIndex !== $region->pageIndex || $item->line === null || !self::holdsLine($region, $item->line, $bodyFontSize)) {
                continue;
            }

            foreach (self::findRightEdgesOfValues($item->line, $amountText) as $rightEdge) {
                $rightEdges[] = [$rightEdge, $position];
            }
        }

        return self::countColumns($rightEdges) >= self::MIN_COLUMNS_OF_VALUES_OF_A_TABLE;
    }

    /**
     * The right edges of the amounts of a row of values: a line with words that ends in at least two amounts, marks
     * behind them aside (pdftohtml may deliver several amounts as one run, which has one edge). A line of a map or a diagram has its
     * numbers between the words.
     *
     * @return list<float> none for a line that is no row of values
     */
    private static function findRightEdgesOfValues(LayoutLine $line, AmountText $amountText): array
    {
        $amounts = 0;
        $rightEdges = [];

        $cellRuns = array_filter($line->runs, static fn(LayoutRun $run): bool => !$run->isMarginReference);

        foreach (array_reverse($cellRuns) as $run) {
            $isSeveral = $amountText->isSeveralAmounts($run->text);

            if (!$isSeveral && !$amountText->isAmount($run->text)) {
                // A mark behind the values, such as the letter of a category, does not end them.
                if ($amounts === 0 && preg_match(self::WORD_PATTERN, $run->text) !== 1) {
                    continue;
                }

                break;
            }

            $amounts += $isSeveral ? count(preg_split('/\s+/u', trim($run->text)) ?: []) : 1;
            $rightEdges[] = $run->right;
        }

        $wordRuns = array_filter($cellRuns, static fn(LayoutRun $run): bool => preg_match(self::WORD_PATTERN, $run->text) === 1);

        return $amounts >= self::MIN_AMOUNTS_OF_A_ROW_OF_VALUES && $wordRuns !== [] ? $rightEdges : [];
    }

    /**
     * How many clusters of right edges (within the tolerance of a table anchor) have edges of enough lines.
     *
     * @param list<array{float, int}> $rightEdges
     */
    private static function countColumns(array $rightEdges): int
    {
        sort($rightEdges);
        $columns = 0;
        $start = -INF;
        $lines = [];

        foreach ([...$rightEdges, [INF, -1]] as [$rightEdge, $position]) {
            if ($rightEdge - $start > TableBuilder::ANCHOR_TOLERANCE) {
                $columns += count($lines) >= self::MIN_ROWS_OF_VALUES_PER_COLUMN ? 1 : 0;
                $start = $rightEdge;
                $lines = [];
            }

            $lines[$position] = true;
        }

        return $columns;
    }

    /**
     * @param list<FlowItem> $items
     */
    public static function holdsRunningText(VectorRegion $region, array $items, float $bodyFontSize): bool
    {
        $lineCount = 0;
        $wideLineCount = 0;
        $lineArea = 0.0;
        $insideCharacters = 0;
        $sentenceLineCount = 0;
        $sentenceCharacters = 0;
        $pageCharacters = 0;

        foreach ($items as $item) {
            if ($item->pageIndex !== $region->pageIndex || $item->block?->kind === BlockKind::Footnote) {
                continue;
            }

            $pageCharacters += mb_strlen($item->line->text ?? $item->block?->readableText() ?? '');

            if ($item->line === null || !self::holdsLine($region, $item->line, $bodyFontSize)) {
                continue;
            }

            $box = FlowBounds::ofLine($item->line);
            ++$lineCount;
            $lineArea += $region->overlapWith($box->top, $box->left, $box->bottom, $box->right);
            $insideCharacters += mb_strlen($item->line->text);
            $isSentence = $item->line->largestGapBetweenRuns() <= self::MAX_SENTENCE_GAP_IN_LINE_HEIGHTS * max(1.0, $item->line->height);
            $sentenceLineCount += $isSentence ? 1 : 0;
            $sentenceCharacters += $isSentence ? mb_strlen($item->line->text) : 0;
            $wideLineCount += $isSentence && $box->right - $box->left > self::WIDE_LINE_SHARE_OF_REGION * $region->width() ? 1 : 0;
        }

        return $lineCount > self::MAX_LINES_PER_SHAPE * max(1, $region->pathCount)
            || ($region->area() > 0.0 && $lineArea > self::MAX_TEXT_AREA_SHARE * $region->area())
            || $wideLineCount > self::MAX_WIDE_LINES
            || ($sentenceLineCount > 0
                && $insideCharacters > self::MAX_SHARE_OF_PAGE_TEXT * $pageCharacters
                && $sentenceCharacters / $sentenceLineCount > self::MIN_AVERAGE_LINE_LENGTH_OF_SENTENCES);
    }
}
