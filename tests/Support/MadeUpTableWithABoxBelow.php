<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\DrawnPage;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\TextFragment;

/**
 * A made-up page with a drawn table of amounts (one row of titles, three rows of values) and, a little below it, more
 * lines and rules: the box of a row of totals and its variants. A line gives one text per column, '' for an empty cell;
 * labels are left-aligned, all other texts right-aligned in their column.
 */
final readonly class MadeUpTableWithABoxBelow
{
    /** The drawn vertical rules of the table, from left to right. */
    public const array COLUMN_RULES = [100.0, 300.0, 460.0, 620.0, 780.0];
    public const float TABLE_BOTTOM = 240.0;
    /** The box of the usual page: 30 pixels below the table, its line two line heights below the last line. */
    public const float BOX_TOP = 270.0;
    public const float BOX_BOTTOM = 300.0;
    public const float LINE_TOP = 276.0;

    private const float PAGE_WIDTH = 892.0;
    private const float PAGE_HEIGHT = 1262.0;
    private const float TABLE_TOP = 120.0;
    private const float ROW_HEIGHT = 30.0;
    private const float LINE_HEIGHT = 18.0;
    private const float SPACE_BESIDE_A_RULE = 5.0;
    private const float LETTER_WIDTH = 7.0;
    private const array ROWS_OF_THE_TABLE = [
        ['Alpha', 'Group A', 'Group B', 'Group C'],
        ['Beta', '4210.50', '4380.75', '4555.00'],
        ['Gamma', '4600.25', '4790.50', '4985.00'],
        ['Delta', '5120.00', '5315.25', '5520.50'],
    ];

    /**
     * @param list<array{float, list<string>}> $linesBelow the top and the texts of every line below the table
     * @param list<RuledLine>                  $rulesBelow
     */
    public function __construct(
        private array $linesBelow,
        private array $rulesBelow,
    ) {}

    /**
     * @param list<string> $texts of the only line
     * @param float        $distance how much further down the box stands than usual
     */
    public static function withOneLine(array $texts, float $distance = 0.0): self
    {
        return new self([[self::LINE_TOP + $distance, $texts]], self::box(self::COLUMN_RULES, self::BOX_TOP + $distance, self::BOX_BOTTOM + $distance));
    }

    /**
     * @param non-empty-list<float> $columnRules
     *
     * @return list<RuledLine> the vertical rules and a horizontal rule above and below them
     */
    public static function box(array $columnRules, float $top = self::BOX_TOP, float $bottom = self::BOX_BOTTOM): array
    {
        return [...self::columnRules($columnRules, $top, $bottom), self::rowRule($top), self::rowRule($bottom)];
    }

    /**
     * @param list<float> $positions
     *
     * @return list<RuledLine>
     */
    public static function columnRules(array $positions, float $top = self::BOX_TOP, float $bottom = self::BOX_BOTTOM): array
    {
        return array_map(static fn(float $position): RuledLine => new RuledLine(false, $position, $top, $bottom), $positions);
    }

    public static function rowRule(float $height, float $left = self::COLUMN_RULES[0]): RuledLine
    {
        return new RuledLine(true, $height, $left, self::COLUMN_RULES[4]);
    }

    public function page(): PageFragments
    {
        $lines = $this->linesBelow;

        foreach (self::ROWS_OF_THE_TABLE as $row => $texts) {
            $lines[] = [self::TABLE_TOP + self::ROW_HEIGHT * $row + self::SPACE_BESIDE_A_RULE + 1.0, $texts];
        }

        return new PageFragments(self::PAGE_WIDTH, self::PAGE_HEIGHT, array_merge(...array_map(static fn(array $line): array => self::cells($line[1], $line[0]), $lines)));
    }

    public function rules(): PageRules
    {
        return new PageRules(self::PAGE_HEIGHT, [
            ...self::columnRules(self::COLUMN_RULES, self::TABLE_TOP, self::TABLE_BOTTOM),
            ...array_map(self::rowRule(...), range(self::TABLE_TOP, self::TABLE_BOTTOM, self::ROW_HEIGHT)),
            ...$this->rulesBelow,
        ]);
    }

    public function xml(): string
    {
        $page = $this->page();

        return MadeUpSidewaysSheet::xmlOf([new DrawnPage($page, array_map(static fn(TextFragment $fragment): string => $fragment->text, $page->fragments))]);
    }

    /**
     * @param list<string> $texts one per column, '' for an empty cell
     *
     * @return list<TextFragment>
     */
    private static function cells(array $texts, float $top): array
    {
        $cells = [];

        foreach ($texts as $column => $text) {
            if ($text === '') {
                continue;
            }

            $width = self::LETTER_WIDTH * mb_strlen($text);
            $left = $column === 0 ? self::COLUMN_RULES[0] + self::SPACE_BESIDE_A_RULE : self::COLUMN_RULES[$column + 1] - self::SPACE_BESIDE_A_RULE - $width;
            $cells[] = new TextFragment($text, false, false, $top, $left, $left + $width, self::LINE_HEIGHT, 13.0, false);
        }

        return $cells;
    }
}
