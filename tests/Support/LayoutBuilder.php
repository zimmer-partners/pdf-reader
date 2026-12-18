<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\PageFrame;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\Region;
use PdfReader\Layout\TextFrames;

/**
 * Builds small layouts for the tests of the structure stages. Sizes are made up on purpose: the stages
 * must work with the ranking of the styles, not with absolute numbers.
 */
final class LayoutBuilder
{
    public const BODY_SIZE = 11.0;
    public const LINE_PITCH = 19.0;
    public const PAGE_HEIGHT = 1262.0;

    public static function line(
        string $text,
        float $top,
        float $size = self::BODY_SIZE,
        bool $bold = false,
        float $left = 94.0,
        ?float $right = null,
        float $height = 15.0,
    ): LayoutLine {
        return new LayoutLine($text, $size, $bold, $top, $left, $right ?? $left + 600.0, $height);
    }

    /**
     * A line made of runs, as the reader builds it from the fragments of a row: each run is [text, left, right] or
     * [text, left, right, bold, italic, isMarginReference, parts, fontSize]. The text of the line is the texts of the runs separated by spaces.
     *
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool, 4?: bool, 5?: bool, 6?: list<\PdfReader\Layout\EmphasisPart>, 7?: float}> $runs
     */
    public static function lineWithRuns(array $runs, float $top, float $size = self::BODY_SIZE, float $height = 15.0): LayoutLine
    {
        $layoutRuns = array_map(
            static fn(array $run): LayoutRun => new LayoutRun($run[0], $run[1], $run[2], $run[3] ?? false, $run[4] ?? false, $run[5] ?? false, $run[6] ?? [], $run[7] ?? 0.0),
            $runs,
        );
        $allBold = array_filter($layoutRuns, static fn(LayoutRun $run): bool => !$run->bold) === [];

        return new LayoutLine(
            implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $layoutRuns)),
            $size,
            $allBold,
            $top,
            $layoutRuns[0]->left,
            $layoutRuns[array_key_last($layoutRuns)]->right,
            $height,
            $layoutRuns,
        );
    }

    /**
     * @param list<LayoutLine> $lines
     */
    public static function page(array $lines, float $height = self::PAGE_HEIGHT): LayoutPage
    {
        return new LayoutPage($height, $lines);
    }

    /**
     * @param list<LayoutPage>   $pages
     * @param list<OutlineEntry> $outline
     */
    public static function layout(array $pages, array $outline = []): PdfLayout
    {
        return new PdfLayout($pages, $outline);
    }

    /**
     * The same layout with one text frame for every page, given by explicit edges: lines above $top are in the header zone,
     * lines below $bottom in the footer zone, and with $footnoteAreaTop (measured frame) the lines between it and $bottom in the footnote area.
     */
    public static function withFrames(PdfLayout $layout, float $top = 150.0, float $bottom = 1110.0, ?float $footnoteAreaTop = null): PdfLayout
    {
        $frame = new PageFrame($top, $footnoteAreaTop ?? $bottom, $bottom, 94.0, 700.0, self::LINE_PITCH);

        return new PdfLayout(
            $layout->pages,
            $layout->outline,
            $layout->images,
            $layout->vectorRegions,
            $layout->pageNumberingScheme,
            TextFrames::ofPages(array_fill(0, count($layout->pages), $frame), $footnoteAreaTop === null ? [] : array_fill(0, count($layout->pages), $frame)),
            $layout->columnRegions,
        );
    }

    /**
     * The same layout with the column regions of its pages (one list per page, as the layout reader measures them).
     *
     * @param list<list<Region>> $columnRegions
     */
    public static function withColumnRegions(PdfLayout $layout, array $columnRegions): PdfLayout
    {
        return new PdfLayout($layout->pages, $layout->outline, $layout->images, $layout->vectorRegions, $layout->pageNumberingScheme, $layout->textFrames, $columnRegions);
    }

    /**
     * Body lines one line pitch apart, starting at $top.
     *
     * @param list<string> $texts
     *
     * @return list<LayoutLine>
     */
    public static function bodyLines(array $texts, float $top = 200.0): array
    {
        $lines = [];
        foreach ($texts as $index => $text) {
            $lines[] = self::line($text, $top + $index * self::LINE_PITCH);
        }

        return $lines;
    }
}
