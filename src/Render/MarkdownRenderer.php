<?php

declare(strict_types=1);

namespace PdfReader\Render;

use LogicException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Structure\ListMarker;

/**
 * Writes the blocks of a document as GitHub Flavored Markdown: headings, paragraphs, block quotes, lists, tables, hints at
 * figures and graphics, the table of contents, and the footnotes as `[^n]` references with their definitions at the end.
 * No title is written; chapters start at `#`, like the HTML fragment leaves the title to the project.
 */
final readonly class MarkdownRenderer implements Renderer
{
    /** A number from 1 to 99 with a full stop or a parenthesis: written as it is printed. */
    private const NUMBERED_MARKER_PATTERN = '/^[1-9]\d?[.)]$/';

    private LinkDetector $linkDetector;

    /**
     * @param ?ReferenceLinker $referenceLinker project links in the text, for example a business number to its page
     * @param ?string          $pdfUrl          the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     */
    public function __construct(
        ?ReferenceLinker $referenceLinker = null,
        private ?string $pdfUrl = null,
    ) {
        // The detector refuses a reference pattern that does not compile, so a broken one fails here.
        $this->linkDetector = new LinkDetector($referenceLinker);
    }

    public function renderDocument(Document $document): string
    {
        $footnotes = $this->collectFootnotesByNumber($document);
        $formatter = new MarkdownInlineFormatter($this->linkDetector, array_fill_keys(array_keys($footnotes), true));

        $chunks = $this->renderBlocksAsChunks($document->blocks, $formatter);
        $chunks[] = [$this->renderFootnoteDefinitions($footnotes, $formatter), false];

        return $this->joinChunks($chunks);
    }

    /**
     * Of two footnotes with the same number the first wins, so that references stay unique.
     *
     * @return array<int, TextBlock>
     */
    private function collectFootnotesByNumber(Document $document): array
    {
        $footnotes = [];

        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Footnote && !isset($footnotes[(int) $block->number])) {
                $footnotes[(int) $block->number] = $block;
            }
        }

        return $footnotes;
    }

    /**
     * Every chunk is one block of Markdown and says whether it belongs to a quote. Footnotes are left out: they are
     * written at the end and do not interrupt a quote or a list.
     *
     * @param list<TextBlock> $blocks
     *
     * @return list<array{string, bool}>
     */
    private function renderBlocksAsChunks(array $blocks, MarkdownInlineFormatter $formatter): array
    {
        $chunks = [];
        $slugsByAnchor = $this->buildSlugsByAnchor($blocks);
        // The rendered level of the latest heading (1 = #), 0 before the first one.
        $headingLevel = 0;

        foreach ($this->groupConsecutiveListItems($blocks) as $blockOrList) {
            if (is_array($blockOrList)) {
                $chunks[] = [$this->renderList($blockOrList, $formatter), $blockOrList[0]->quoted];
                continue;
            }

            if ($blockOrList->kind === BlockKind::Heading) {
                $headingLevel = min($blockOrList->level, $headingLevel + 1);
            }

            $chunks[] = [$this->renderTextBlock($blockOrList, $headingLevel, $formatter, $slugsByAnchor), $blockOrList->quoted];
        }

        return $chunks;
    }

    /**
     * The blocks without footnotes, where consecutive list items with the same quote state are one list.
     *
     * @param list<TextBlock> $blocks
     *
     * @return list<TextBlock|non-empty-list<TextBlock>>
     */
    private function groupConsecutiveListItems(array $blocks): array
    {
        $groups = [];
        $listItems = [];

        foreach ($blocks as $block) {
            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            if ($listItems !== [] && ($block->kind !== BlockKind::ListItem || $listItems[0]->quoted !== $block->quoted)) {
                $groups[] = $listItems;
                $listItems = [];
            }

            if ($block->kind === BlockKind::ListItem) {
                $listItems[] = $block;
            } else {
                $groups[] = $block;
            }
        }

        if ($listItems !== []) {
            $groups[] = $listItems;
        }

        return $groups;
    }

    /**
     * @param int                   $headingLevel  for a heading: its level without skipped levels
     * @param array<string, string> $slugsByAnchor the GitHub anchors of the headings, for the table of contents
     */
    private function renderTextBlock(TextBlock $block, int $headingLevel, MarkdownInlineFormatter $formatter, array $slugsByAnchor): string
    {
        return match ($block->kind) {
            BlockKind::Heading => str_repeat('#', $headingLevel) . ' ' . MarkdownText::escape($this->buildPlainHeadingText($block->text)),
            BlockKind::Paragraph => $formatter->format($block->text),
            BlockKind::FigureHint, BlockKind::GraphicHint => $this->renderHint($block),
            BlockKind::TableOfContents => $this->renderTableOfContents($block, $slugsByAnchor),
            BlockKind::Table => $this->renderTable($block, $formatter),
            BlockKind::ListItem => throw new LogicException('list items are rendered as groups'),
            BlockKind::Footnote => throw new LogicException('footnotes are written as definitions at the end'),
        };
    }

    /**
     * The GitHub anchor of every heading that has an anchor of its own (the id the table of contents points to). All
     * headings are counted, also the ones without an anchor, because GitHub numbers repeated headings by their order.
     * A heading whose anchor is empty (no letters or digits) cannot be linked.
     *
     * @param list<TextBlock> $blocks
     *
     * @return array<string, string> anchor of the block => anchor of GitHub
     */
    private function buildSlugsByAnchor(array $blocks): array
    {
        $slugger = new GitHubAnchorSlugger();
        $slugsByAnchor = [];

        foreach ($blocks as $block) {
            if ($block->kind !== BlockKind::Heading) {
                continue;
            }

            $slug = $slugger->buildSlug($this->buildPlainHeadingText($block->text));

            if ($block->anchor !== null && $slug !== '') {
                $slugsByAnchor += [$block->anchor => $slug];
            }
        }

        return $slugsByAnchor;
    }

    /**
     * The title in bold, then the entries as a nested list built like the lists of the text. An entry whose heading was
     * found links to it, the others stay plain text.
     *
     * @param array<string, string> $slugsByAnchor
     */
    private function renderTableOfContents(TextBlock $block, array $slugsByAnchor): string
    {
        $title = $this->buildPlainHeadingText($block->text);
        $lines = $title === '' ? [] : ['**' . MarkdownText::escape($title) . '**', ''];

        // The PDF level of the latest entry in each open list, outermost list first.
        $openLevels = [];

        foreach ($block->entries as $entry) {
            $openLevels = $this->trackOpenLevels($openLevels, $entry->level);
            $lines[] = str_repeat('  ', count($openLevels) - 1) . '- ' . $this->renderTableOfContentsEntry($entry, $slugsByAnchor);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<string, string> $slugsByAnchor
     */
    private function renderTableOfContentsEntry(TocEntry $entry, array $slugsByAnchor): string
    {
        $escapedTitle = MarkdownText::escape($this->buildPlainHeadingText($entry->title));
        $slug = $entry->anchor === null ? null : ($slugsByAnchor[$entry->anchor] ?? null);

        return $slug === null ? MarkdownText::protectLineStarts($escapedTitle) : '[' . $escapedTitle . '](#' . $slug . ')';
    }

    /**
     * A heading is one line of plain text: runs of white space (and line breaks) become one space, footnote markers go.
     */
    private function buildPlainHeadingText(string $text): string
    {
        $withoutMarkers = FootnoteMarker::withoutLoneCharacters(FootnoteMarker::strip($text));

        return trim((string) preg_replace('/\s+/u', ' ', $withoutMarkers));
    }

    /**
     * An italic line; with a PDF address the whole line is a link to the page of the PDF.
     */
    private function renderHint(TextBlock $block): string
    {
        $italicText = '*' . HintText::describe($block) . '*';

        if ($this->pdfUrl === null || $this->pdfUrl === '') {
            return $italicText;
        }

        return '[' . $italicText . '](<' . MarkdownText::encodeLinkTarget($this->pdfUrl . '#page=' . (int) $block->number) . '>)';
    }

    /**
     * @param array<int, TextBlock> $footnotes
     */
    private function renderFootnoteDefinitions(array $footnotes, MarkdownInlineFormatter $formatter): string
    {
        $definitions = [];

        foreach ($footnotes as $number => $footnote) {
            $definitions[] = '[^' . $number . ']: ' . $formatter->format($footnote->text);
        }

        return implode("\n", $definitions);
    }

    /**
     * Consecutive list items as nested lists, nested by the same rule as the HTML renderer: a deeper item opens a list
     * inside the item before it (a jump of several levels counts as one), a shallower item closes the lists below its
     * level. A nested list is indented by the width of the marker of its parent item, so that it belongs to the item.
     *
     * @param non-empty-list<TextBlock> $items
     */
    private function renderList(array $items, MarkdownInlineFormatter $formatter): string
    {
        // The level of the latest item of each open list, and the width of the marker of its latest item, outermost first.
        $openLevels = [];
        $markerWidths = [];
        $lines = [];

        foreach ($items as $item) {
            $openLevels = $this->trackOpenLevels($openLevels, $item->level);
            $markerWidths = array_pad(array_slice($markerWidths, 0, count($openLevels)), count($openLevels), 0);

            $marker = $this->buildListMarker($item);
            $markerWidths[array_key_last($markerWidths)] = strlen($marker);

            $indentation = str_repeat(' ', array_sum(array_slice($markerWidths, 0, -1)));
            array_push($lines, ...$this->buildItemLines($indentation, $marker, $formatter->format($item->text)));
        }

        return implode("\n", $lines);
    }

    /**
     * The open lists after an entry of the given level: a deeper level opens one more list (however many levels it
     * jumps), the same or a shallower level closes the lists that are deeper than the entry and continues the list at
     * its level.
     *
     * @param list<int> $openLevels the level of the latest entry of each open list, outermost first
     *
     * @return list<int>
     */
    private function trackOpenLevels(array $openLevels, int $level): array
    {
        if ($openLevels === [] || $level > $openLevels[array_key_last($openLevels)]) {
            $openLevels[] = $level;

            return $openLevels;
        }

        while (count($openLevels) > 1 && $level <= $openLevels[count($openLevels) - 2]) {
            array_pop($openLevels);
        }

        $openLevels[array_key_last($openLevels)] = $level;

        return $openLevels;
    }

    /**
     * The first line carries the marker, the others stay inside the item, below the start of its text.
     *
     * @return non-empty-list<string>
     */
    private function buildItemLines(string $indentation, string $marker, string $itemText): array
    {
        $textLines = explode("\n", $itemText);
        $lines = [$indentation . $marker . array_shift($textLines)];

        foreach ($textLines as $textLine) {
            $lines[] = $indentation . str_repeat(' ', strlen($marker)) . $textLine;
        }

        return $lines;
    }

    /**
     * A bullet is "- ", a number with a full stop or parenthesis keeps its number ("2. ", "2) "), any other marker (a
     * letter) is written as text after a bullet, so that no printed marker is lost.
     */
    private function buildListMarker(TextBlock $item): string
    {
        $printedMarker = (string) $item->marker;

        if (preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1) {
            return $printedMarker . ' ';
        }

        return $printedMarker === ListMarker::BULLET ? '- ' : '- ' . MarkdownText::escape($printedMarker) . ' ';
    }

    /**
     * A GFM table. Its header row is the first row when that is a header row, otherwise an empty one (GFM needs one);
     * further header rows are written as body rows, because GFM has only one.
     */
    private function renderTable(TextBlock $block, MarkdownInlineFormatter $formatter): string
    {
        $firstRow = $block->rows[0];
        $headerRow = $firstRow->header ? $firstRow : null;
        $bodyRows = $headerRow === null ? $block->rows : array_slice($block->rows, 1);

        $lines = [
            $headerRow === null ? '|' . str_repeat('   |', count($firstRow->cells)) : $this->renderTableRow($headerRow, $formatter),
            $this->renderDelimiterRow($headerRow, $bodyRows),
        ];

        foreach ($bodyRows as $row) {
            $lines[] = $this->renderTableRow($row, $formatter);
        }

        return implode("\n", $lines);
    }

    /**
     * The row below the header: a column is right-aligned when its cells are.
     *
     * @param list<TableRow> $bodyRows
     */
    private function renderDelimiterRow(?TableRow $headerRow, array $bodyRows): string
    {
        $columnCount = count(($headerRow ?? $bodyRows[0])->cells);
        $delimiters = [];

        foreach (range(0, $columnCount - 1) as $position) {
            $isRightAligned = $this->decideColumnAlignment($position, $headerRow, $bodyRows) === CellAlignment::Right;
            $delimiters[] = $isRightAligned ? ' ---: ' : ' --- ';
        }

        return '|' . implode('|', $delimiters) . '|';
    }

    /**
     * The alignment of the first non-empty body cell of the column; without body cells the one of the header cell.
     *
     * @param list<TableRow> $bodyRows
     */
    private function decideColumnAlignment(int $position, ?TableRow $headerRow, array $bodyRows): CellAlignment
    {
        foreach ($bodyRows as $row) {
            if (!$row->cells[$position]->isEmpty()) {
                return $row->cells[$position]->alignment;
            }
        }

        return $headerRow === null ? CellAlignment::Left : $headerRow->cells[$position]->alignment;
    }

    private function renderTableRow(TableRow $row, MarkdownInlineFormatter $formatter): string
    {
        $cells = array_map(fn(TableCell $cell): string => $this->renderTableCell($cell, $formatter), $row->cells);

        return '| ' . implode(' | ', $cells) . ' |';
    }

    /**
     * Line breaks become <br>, bold and italic become emphasis (not for an empty cell), the indent of a label becomes
     * no-break spaces in front of it (two per level), because Markdown has no indentation inside a cell.
     */
    private function renderTableCell(TableCell $cell, MarkdownInlineFormatter $formatter): string
    {
        if ($cell->isEmpty()) {
            return '';
        }

        $content = implode('<br>', array_map(
            static fn(string $line): string => $formatter->format(trim($line)),
            explode("\n", $cell->text),
        ));

        $emphasis = match (true) {
            $cell->bold && $cell->italic => '***',
            $cell->bold => '**',
            $cell->italic => '*',
            default => '',
        };

        return str_repeat("\u{00A0}", 2 * $cell->indent) . $emphasis . $content . $emphasis;
    }

    /**
     * The chunks as Markdown: separated by a blank line, consecutive quoted chunks as one block quote, one line feed at
     * the end; nothing for no chunks.
     *
     * @param list<array{string, bool}> $chunks
     */
    private function joinChunks(array $chunks): string
    {
        $parts = [];
        $quotedChunks = [];

        foreach ($chunks as [$text, $isQuoted]) {
            if ($text === '') {
                continue;
            }

            if ($isQuoted) {
                $quotedChunks[] = $text;
                continue;
            }

            if ($quotedChunks !== []) {
                $parts[] = $this->buildBlockQuote($quotedChunks);
                $quotedChunks = [];
            }

            $parts[] = $text;
        }

        if ($quotedChunks !== []) {
            $parts[] = $this->buildBlockQuote($quotedChunks);
        }

        return $parts === [] ? '' : implode("\n\n", $parts) . "\n";
    }

    /**
     * @param non-empty-list<string> $chunks
     */
    private function buildBlockQuote(array $chunks): string
    {
        $lines = explode("\n", implode("\n\n", $chunks));

        return implode("\n", array_map(static fn(string $line): string => $line === '' ? '>' : '> ' . $line, $lines));
    }
}
