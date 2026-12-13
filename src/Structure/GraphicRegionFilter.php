<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\VectorRegion;

/**
 * The checks on a vector region that need nothing but the text around it: which lines belong to it, and whether it holds
 * far more text than a drawing normally does (running text between a few rules). HeadingDetector (which runs before the
 * tables exist) and VectorFigureStage ask the same questions here, so a line is only kept out of the headings when the
 * stage really takes it out of the text.
 *
 * A region is running text, not a graphic, when the lines inside it
 * - are more than 12 per shape, or cover more than half of its area, or
 * - include more than 10 lines wider than 60 % of the region (sentences, not labels; the merged label rows of an organigram reach 7;
 *   a row whose labels are further apart than 4 line heights is no sentence, it is the street names of a map at one height), or
 * - hold more than 70 % of the characters of the page and are long on average (the page has no other text but sentences).
 *
 * A region holds rows of values, not a graphic, when lines inside it have words and end in two or more amounts and
 * these amounts stand in columns (at least 2 right edges that 3 lines share): the rows of a table in a shaded box, also when
 * the tables do not take them (TableBuilder refused them). The numbers of a map or a chart stand anywhere. This is
 * asked with the measured column reading only; the standard reading keeps its graphic hints.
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
    private const WORD_PATTERN = '/\p{L}{2,}/u';

    /**
     * Whether the line lies at least 70 % inside the region; a line without height or width (nothing to measure a share
     * with) counts when its centre lies inside.
     */
    public static function holdsLine(VectorRegion $region, LayoutLine $line, float $bodyFontSize): bool
    {
        if ($region->rasterOnly && !self::looksLikeALabel($line, $bodyFontSize)) {
            return false;
        }

        $box = FlowBounds::ofLine($line);

        if ($box->area() <= 0.0) {
            $centreTop = ($box->top + $box->bottom) / 2;
            $centreLeft = ($box->left + $box->right) / 2;

            return $centreTop >= $region->top && $centreTop <= $region->bottom && $centreLeft >= $region->left && $centreLeft <= $region->right;
        }

        return $region->shareInside($box->top, $box->left, $box->bottom, $box->right) >= self::MIN_LINE_SHARE_INSIDE;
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
     * @return list<VectorRegion> the regions of the draft that hold neither running text nor rows of values
     */
    public static function withoutRegionsOfText(StructureDraft $draft, AmountText $amountText): array
    {
        $bodyFontSize = self::bodyFontSize($draft->items);
        $isMeasured = $draft->columnRegions !== [];

        return array_values(array_filter(
            $draft->vectorRegions,
            static fn(VectorRegion $region): bool => !self::holdsRunningText($region, $draft->items, $bodyFontSize)
                && !($isMeasured && self::holdsRowsOfValues($region, $draft->items, $bodyFontSize, $amountText)),
        ));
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

            $pageCharacters += mb_strlen($item->line?->text ?? $item->block?->readableText() ?? '');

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
