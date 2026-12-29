<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Layout\LayoutLine;

/**
 * The tables of contents printed in the PDF: runs of lines with a title, dot leaders and a page number, at least three
 * entries each. A title too long for one line goes on in the line with the leader. A run goes on over a page break, but
 * not over an emptied scan page (EmptiedPages).
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
final class PrintedTableOfContents
{
    private const MIN_ENTRIES = 3;
    private const FIGURE_OR_ATTACHMENT_LIST_TITLE_PATTERN = '/^(?:Abbildungs|Tabellen|Anhangs?|Beilagen)verzeichnis$|^(?:Abbildungen|Tabellen|Anhänge|Beilagen)$/u';

    private readonly LineJoiner $lineJoiner;

    public function __construct()
    {
        $this->lineJoiner = new LineJoiner();
    }

    /**
     * @param list<FlowItem>   $items
     * @param array<int, true> $drawnGridLines the lines in the cells of drawn grids, which are no entries (DrawnGridLines)
     *
     * @return array<int, int> position of the first line of a table of contents => position after its last line
     */
    public function findRuns(array $items, EmptiedPages $emptiedPages = new EmptiedPages(), array $drawnGridLines = []): array
    {
        $isInACell = static fn(int $position): bool => $items[$position]->line !== null && isset($drawnGridLines[spl_object_id($items[$position]->line)]);
        $runs = [];
        $count = count($items);
        $position = 0;

        while ($position < $count) {
            if ($isInACell($position) || !$this->isEntry($items[$position])) {
                ++$position;
                continue;
            }

            $end = $position;
            while ($end < $count && !$isInACell($end) && !($end > $position && $emptiedPages->standsBetween($items[$end - 1], $items[$end]))
                && ($this->isEntry($items[$end]) || ($end > $position && $this->startsAWrappedEntry($items, $end)))) {
                ++$end;
            }

            if (count(array_filter(array_slice($items, $position, $end - $position), $this->isEntry(...))) >= self::MIN_ENTRIES) {
                $runs[$position] = $end;
            }

            $position = $end;
        }

        return $runs;
    }

    /**
     * The list stands under the title of a list of figures, tables or attachments: its entries name no headings.
     *
     * @param list<FlowItem> $items
     */
    public function isListOfFiguresOrAttachments(array $items, int $start): bool
    {
        return preg_match(self::FIGURE_OR_ATTACHMENT_LIST_TITLE_PATTERN, trim($items[$start - 1]->line->text ?? '')) === 1;
    }

    /**
     * @param list<FlowItem> $run the lines of one table of contents
     *
     * @return list<array{title: string, firstLine: LayoutLine}> the entries without leader and page number
     */
    public function readEntries(array $run): array
    {
        $entries = [];
        $wrappedStart = null;

        foreach ($run as $item) {
            $line = $item->line;
            \assert($line !== null);

            if (!$this->isEntry($item)) {
                $wrappedStart = $line;
                continue;
            }

            $title = DotLeaderLine::withoutLeaderAndPage($line->text);
            if ($wrappedStart !== null) {
                $title = $this->lineJoiner->join(trim($wrappedStart->text), $title);
            }

            $entries[] = ['title' => $title, 'firstLine' => $wrappedStart ?? $line];
            $wrappedStart = null;
        }

        return $entries;
    }

    public function isEntry(FlowItem $item): bool
    {
        return $item->line !== null && DotLeaderLine::isEntry($item->line->text);
    }

    /**
     * The line without leader goes on in the next line, which carries the leader and stands on the same page at the
     * same or a larger indentation.
     *
     * @param list<FlowItem> $items
     */
    private function startsAWrappedEntry(array $items, int $index): bool
    {
        $line = $items[$index]->line;
        $next = $items[$index + 1] ?? null;

        return $line !== null
            && $next !== null
            && $this->isEntry($next)
            && $next->pageIndex === $items[$index]->pageIndex
            && ($next->line->left ?? 0.0) >= $line->left;
    }
}
