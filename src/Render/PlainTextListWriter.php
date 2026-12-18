<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\TextBlock;

/**
 * Writes consecutive list items as lines that start with their printed marker. A deeper item is indented by two spaces
 * per level of nesting (the nesting of ListNesting), the lines of an item that go on stand under its text.
 *
 * @internal Helper of the plain text renderer, not part of the public API.
 */
final readonly class PlainTextListWriter
{
    private const INDENTATION_PER_LEVEL = '  ';

    /**
     * @param non-empty-list<TextBlock> $items
     */
    public function buildItemLines(array $items, PlainTextInline $inline): string
    {
        $nesting = ListNesting::none();
        $lines = [];

        foreach ($items as $item) {
            $nesting = $nesting->afterItemOfLevel($item->level);
            $start = str_repeat(self::INDENTATION_PER_LEVEL, count($nesting->openLevels) - 1) . $item->marker . ' ';
            $textLines = explode("\n", $inline->format($item->text, $item->spans));

            $lines[] = $start . array_shift($textLines);

            foreach ($textLines as $textLine) {
                $lines[] = str_repeat(' ', mb_strlen($start)) . $textLine;
            }
        }

        return implode("\n", $lines);
    }
}
