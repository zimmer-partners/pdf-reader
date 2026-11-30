<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\LayoutLine;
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
     * @param list<FlowItem>     $items
     * @param list<VectorRegion> $regions
     *
     * @return list<VectorRegion> the regions that do not hold running text
     */
    public static function withoutRunningText(array $items, array $regions): array
    {
        $bodyFontSize = self::bodyFontSize($items);

        return array_values(array_filter($regions, static fn(VectorRegion $region): bool => !self::holdsRunningText($region, $items, $bodyFontSize)));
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
