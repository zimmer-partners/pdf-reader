<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\BoxedLine;
use PdfReader\Layout\BoxedWord;
use PdfReader\Layout\DrawnPage;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;

/**
 * What poppler reports about a sheet whose page is set sideways, made from the upright page: the page is what a test
 * expects back. The way from the page to the sheet is written out here and not taken from PageTurn, so that a fault there
 * shows.
 *
 * pdftohtml gives a rotated text no width, its left edge is the base line, and it starts 0.8 of the height below its top
 * (RotatedLine). pdftotext gives every word its box; the letters of a text are as wide as each other here. The rules of
 * the drawing stand in positions of the sheet.
 */
final readonly class MadeUpSidewaysSheet
{
    public const float SHEET_WIDTH = 892.0;
    public const float SHEET_HEIGHT = 1262.0;

    private const float START_SHARE_OF_THE_HEIGHT = 0.8;
    /** How far the base line lies inside the box of the text, from the edge below the letters. */
    private const float SHARE_OF_THE_HEIGHT_BELOW_THE_BASE_LINE = 0.2;

    /**
     * @param TextDirection      $direction    the way the text runs on the sheet
     * @param list<TextFragment> $cells        the texts of the upright page, which is as wide as the sheet is high
     * @param list<RuledLine>    $ruledLines   the drawn lines of the upright page
     * @param list<TextFragment> $uprightTexts the texts that stand upright on the sheet, with their place there
     * @param float              $sheetWidth   the height of the upright page
     * @param float              $sheetHeight  the width of the upright page
     */
    public function __construct(
        private TextDirection $direction,
        private array $cells,
        private array $ruledLines = [],
        private array $uprightTexts = [],
        private float $sheetWidth = self::SHEET_WIDTH,
        private float $sheetHeight = self::SHEET_HEIGHT,
    ) {}

    /**
     * What pdftohtml delivers: the upright texts first, as in a document that writes its header before the page.
     */
    public function drawnPage(): DrawnPage
    {
        $fragments = [...$this->uprightTexts, ...array_map($this->turnToTheSheet(...), $this->cells)];

        return new DrawnPage(
            new PageFragments($this->sheetWidth, $this->sheetHeight, $fragments),
            array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments),
        );
    }

    public function wordBoxes(): PageWordBoxes
    {
        return new PageWordBoxes([
            ...array_map(static fn(TextFragment $text): BoxedLine => self::boxedLineOf($text, static fn(float ...$box): array => $box), $this->uprightTexts),
            ...array_map(fn(TextFragment $cell): BoxedLine => self::boxedLineOf($cell, $this->placeOnTheSheet(...)), $this->cells),
        ]);
    }

    /**
     * @param float|null $heightOfDrawing another height than that of the sheet for a drawing at another scale
     */
    public function rules(?float $heightOfDrawing = null): PageRules
    {
        return new PageRules($heightOfDrawing ?? $this->sheetHeight, array_map(function (RuledLine $line): RuledLine {
            [$left, $top, $right, $bottom] = $line->isHorizontal
                ? $this->placeOnTheSheet($line->start, $line->position, $line->end, $line->position)
                : $this->placeOnTheSheet($line->position, $line->start, $line->position, $line->end);

            return $line->isHorizontal ? new RuledLine(false, $left, $top, $bottom) : new RuledLine(true, $top, $left, $right);
        }, $this->ruledLines));
    }

    /**
     * The XML of pdftohtml for a document.
     *
     * @param list<DrawnPage> $drawnPages
     */
    public static function xmlOf(array $drawnPages): string
    {
        $pages = '';

        foreach ($drawnPages as $index => $drawnPage) {
            $page = $drawnPage->page;
            $pages .= sprintf('<page number="%d" position="absolute" top="0" left="0" height="%s" width="%s">', $index + 1, $page->height, $page->width);
            $fontSizes = array_unique(array_map(static fn(TextFragment $fragment): float => $fragment->fontSize, $page->fragments));
            $pages .= implode('', array_map(static fn(float $size): string => sprintf('<fontspec id="size-%1$s" size="%1$s" family="Arial"/>', $size), $fontSizes));
            $pages .= implode('', array_map(self::elementOf(...), $page->fragments)) . '</page>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd"><pdf2xml producer="poppler" version="26.10.0">' . $pages . '</pdf2xml>';
    }

    private static function elementOf(TextFragment $fragment): string
    {
        $text = htmlspecialchars($fragment->text, ENT_XML1);
        $text = $fragment->italic ? "<i>$text</i>" : $text;

        return sprintf(
            '<text top="%s" left="%s" width="%s" height="%s" font="size-%s">%s</text>',
            $fragment->top,
            $fragment->left,
            $fragment->right - $fragment->left,
            $fragment->height,
            $fragment->fontSize,
            $fragment->bold ? "<b>$text</b>" : $text,
        );
    }

    /**
     * The fragment of pdftohtml, in whole pixels.
     */
    private function turnToTheSheet(TextFragment $cell): TextFragment
    {
        [$left, $top, $right, $bottom] = $this->placeOnTheSheet($cell->left, $cell->top, $cell->right, $cell->top + $cell->height);
        $runsUp = $this->direction === TextDirection::QuarterTurnLeft;
        $wayToTheBaseLine = self::SHARE_OF_THE_HEIGHT_BELOW_THE_BASE_LINE * $cell->height;
        $baseLine = round($runsUp ? $right - $wayToTheBaseLine : $left + $wayToTheBaseLine);
        $start = $runsUp ? $bottom : $top;

        return new TextFragment($cell->text, false, false, round($start - self::START_SHARE_OF_THE_HEIGHT * $cell->height), $baseLine, $baseLine, $cell->height, $cell->fontSize, $cell->bold, $cell->italic);
    }

    /**
     * @return array{float, float, float, float} left, top, right and bottom on the sheet of a box of the upright page
     */
    private function placeOnTheSheet(float $left, float $top, float $right, float $bottom): array
    {
        return $this->direction === TextDirection::QuarterTurnLeft
            ? [$top, $this->sheetHeight - $right, $bottom, $this->sheetHeight - $left]
            : [$this->sheetWidth - $bottom, $left, $this->sheetWidth - $top, $right];
    }

    /**
     * @param \Closure(float, float, float, float): array{float, float, float, float} $place where a box stands on the sheet
     */
    private static function boxedLineOf(TextFragment $text, \Closure $place): BoxedLine
    {
        $bottom = $text->top + $text->height;
        $letterWidth = ($text->right - $text->left) / mb_strlen($text->text);
        $left = $text->left;
        $words = [];

        foreach (explode(' ', $text->text) as $word) {
            $right = $left + $letterWidth * mb_strlen($word);
            $words[] = new BoxedWord($word, ...$place($left, $text->top, $right, $bottom));
            $left = $right + $letterWidth;
        }

        [$lineLeft, $lineTop, $lineRight, $lineBottom] = $place($text->left, $text->top, $text->right, $bottom);

        return new BoxedLine($lineLeft, $lineTop, $lineRight, $lineBottom, $words);
    }
}
