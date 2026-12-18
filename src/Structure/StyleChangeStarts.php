<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The lines that start a paragraph because the line above them is a heading or a lead-in: larger or bolder than they are.
 * The stages that find the headings run after MarginGlossExtractor, so a heading is still a line there, and ParagraphStarts
 * does not know a style change within a page.
 *
 * Only a line of the body text counts: inside the edges of the body, not smaller than the body (a link or a caption set
 * small and woven into the lines is no change of the text), and not after a word that is hyphenated at the line end (the
 * rest of the word goes on, whatever the style says).
 *
 * @internal Helper of MarginGlossExtractor, not part of the public API.
 */
final class StyleChangeStarts
{
    private const EDGE_TOLERANCE_PIXELS = 4.0;
    private const HYPHENATED_END_PATTERN = '/\p{L}-$/u';

    /**
     * @param array<int, FlowItem>     $items the flow in order; the keys are kept (the result names them)
     * @param array<int, BodyEdges>    $edges page index => the edges of its body text; a page without edges has no starts
     *
     * @return array<int, true> the keys of the lines that start a paragraph
     */
    public static function find(array $items, array $edges): array
    {
        $bodySizes = self::measureBodySizes($items);
        $starts = [];
        $previous = null;

        foreach ($items as $position => $item) {
            $line = $item->line;

            if ($previous !== null && $line !== null && $previous->pageIndex === $item->pageIndex && isset($edges[$item->pageIndex])
                && self::isLeadInOver($previous->line, $line, $edges[$item->pageIndex], $bodySizes[$item->pageIndex])) {
                $starts[$position] = true;
            }

            $previous = $line === null ? null : $item;
        }

        return $starts;
    }

    private static function isLeadInOver(?LayoutLine $before, LayoutLine $line, BodyEdges $edges, int $bodySize): bool
    {
        if ($before === null || $before->styleKey() === $line->styleKey() || preg_match(self::HYPHENATED_END_PATTERN, $before->text) === 1) {
            return false;
        }

        $isInTheBody = $line->left >= $edges->left - self::EDGE_TOLERANCE_PIXELS && $line->right <= $edges->right + self::EDGE_TOLERANCE_PIXELS;
        $size = (int) round($line->fontSize);
        $beforeSize = (int) round($before->fontSize);
        $isLargerOrBolder = $beforeSize > $size || ($beforeSize === $size && $before->bold && !$line->bold);

        return $isInTheBody && $size >= $bodySize && $isLargerOrBolder;
    }

    /**
     * The font size that most characters of a page have.
     *
     * @param array<int, FlowItem> $items
     *
     * @return array<int, int> page index => rounded font size
     */
    private static function measureBodySizes(array $items): array
    {
        $characters = [];
        foreach ($items as $item) {
            if ($item->line !== null) {
                $size = (int) round($item->line->fontSize);
                $characters[$item->pageIndex][$size] = ($characters[$item->pageIndex][$size] ?? 0) + mb_strlen($item->line->text);
            }
        }

        return array_map(static function (array $sizes): int {
            arsort($sizes);

            return array_key_first($sizes);
        }, $characters);
    }
}
