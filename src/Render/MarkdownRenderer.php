<?php

declare(strict_types=1);

namespace PdfReader\Render;

use LogicException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\PageMarks;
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

    /** Markdown needs this much indentation for a paragraph to stay inside a footnote definition. */
    private const FOOTNOTE_CONTINUATION_INDENTATION = '    ';

    private const NO_BREAK_SPACE = "\u{00A0}";

    /** Markdown has no indentation inside a table cell, so a label is indented by no-break spaces. */
    private const NO_BREAK_SPACES_PER_INDENT_LEVEL = 2;

    private const LEFT_ALIGNED_DELIMITER = ' --- ';
    private const RIGHT_ALIGNED_DELIMITER = ' ---: ';
    private const EMPTY_HEADER_CELL = '   ';

    /** White space of every kind, also the no-break space, at the start or the end of a text. */
    private const OUTER_WHITE_SPACE_PATTERN = '/^[\s\p{Z}]+|[\s\p{Z}]+$/u';

    /**
     * @param ?string $pdfUrl the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     */
    public function __construct(
        private ?string $pdfUrl = null,
    ) {}

    public function renderDocument(Document $document): string
    {
        $footnotes = $this->collectFootnotesByNumber($document);
        $formatter = new MarkdownInlineFormatter(array_fill_keys(array_keys($footnotes), true));
        $definitionFormatter = new MarkdownInlineFormatter([]);

        $chunks = $this->renderBlocksAsChunks($document->blocks, $formatter);
        $chunks[] = [$this->renderFootnoteDefinitions($footnotes, $definitionFormatter), false];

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
        // The rendered level of the latest written heading (1 = #), 0 before the first one; a heading without text is not
        // written and does not count.
        $headingLevel = 0;

        $pageMarks = $this->pageMarksByBlock($blocks);

        foreach ($this->groupConsecutiveListItems($blocks) as $blockOrList) {
            $pageMark = '';
            foreach (is_array($blockOrList) ? $blockOrList : [$blockOrList] as $block) {
                $pageMark .= $pageMarks[spl_object_id($block)] ?? '';
                unset($pageMarks[spl_object_id($block)]);
            }

            if ($pageMark !== '') {
                $chunks[] = [$pageMark, (is_array($blockOrList) ? $blockOrList[0] : $blockOrList)->quoted];
            }

            if (is_array($blockOrList)) {
                $chunks[] = [$this->renderList($blockOrList, $formatter), $blockOrList[0]->quoted];
                continue;
            }

            if ($blockOrList->kind === BlockKind::Heading && $this->buildPlainHeadingText($blockOrList->text) === '') {
                $chunks[] = ['', false];
                continue;
            }

            if ($blockOrList->kind === BlockKind::Heading) {
                $headingLevel = max(1, min($blockOrList->level, $headingLevel + 1));
            }

            $chunks[] = [$this->renderTextBlock($blockOrList, $headingLevel, $formatter, $slugsByAnchor), $blockOrList->quoted];
        }

        return $chunks;
    }

    /**
     * The anchor of the printed page that a block opens (an HTML anchor on a line of its own), by the object id of the block.
     *
     * @param list<TextBlock> $blocks
     *
     * @return array<int, string>
     */
    private function pageMarksByBlock(array $blocks): array
    {
        $anchors = [];

        foreach (PageMarks::of($blocks) as $position => $page) {
            $anchors[spl_object_id($blocks[$position])] = '<a id="' . PageMarks::anchorOf($page) . '"></a>';
        }

        return $anchors;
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
            BlockKind::Heading => $this->renderHeading($block->text, $headingLevel),
            BlockKind::Paragraph => $formatter->format($block->text, $block->spans),
            BlockKind::Custom => $block->customKind === TextBlock::MARGIN_NOTE ? $this->renderMarginNote($formatter->format($block->text, $block->spans)) : $formatter->format($block->text, $block->spans),
            BlockKind::FigureHint, BlockKind::GraphicHint => $this->renderHint($block),
            BlockKind::TableOfContents => $this->renderTableOfContents($block, $slugsByAnchor),
            BlockKind::Table => $this->renderTable($block, $formatter),
            BlockKind::ListItem => throw new LogicException('list items are rendered as groups'),
            BlockKind::Footnote => throw new LogicException('footnotes are written as definitions at the end'),
        };
    }

    /**
     * A note in the margin is a paragraph set in italics: with the marks `*` where CommonMark reads them as emphasis (no
     * space at either edge, so the opening mark is left-flanking and the closing mark right-flanking, whatever character
     * stands there, and no other `*` inside), else in an inline tag.
     */
    private function renderMarginNote(string $formatted): string
    {
        if (preg_match('/^\S(?:[^*]*\S)?\z/su', $formatted) === 1) {
            return '*' . $formatted . '*';
        }

        return '<em>' . $formatted . '</em>';
    }

    /**
     * One line for a heading that has text; a heading without text is not written and does not count for the levels
     * (the caller skips it), and it gets no anchor from the slugger, which never counts an empty one.
     */
    private function renderHeading(string $text, int $headingLevel): string
    {
        return str_repeat('#', $headingLevel) . ' ' . MarkdownText::escape($this->buildPlainHeadingText($text));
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

        if ($entry->anchor === null) {
            return MarkdownText::protectLineStarts($escapedTitle);
        }

        $slugOfFoundHeading = $slugsByAnchor[$entry->anchor] ?? null;

        return $slugOfFoundHeading === null ? MarkdownText::protectLineStarts($escapedTitle) : '[' . $escapedTitle . '](#' . $slugOfFoundHeading . ')';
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

        return '[' . $italicText . '](<' . MarkdownText::encodeLinkTarget($this->pdfUrl . '#page=' . (int) $block->pdfPage) . '>)';
    }

    /**
     * The formatter must know no footnotes: a marker inside a definition is written as its plain number, because a
     * reference there would make a footnote refer to itself or to another one in a cycle that renderers loop on.
     *
     * @param array<int, TextBlock> $footnotes
     */
    private function renderFootnoteDefinitions(array $footnotes, MarkdownInlineFormatter $formatter): string
    {
        $definitions = [];

        foreach ($footnotes as $number => $footnote) {
            $definitions[] = '[^' . $number . ']: ' . $this->indentContinuationLines($formatter->format($footnote->text, $footnote->spans));
        }

        return implode("\n", $definitions);
    }

    /**
     * Consecutive list items as nested lists, nested by the same rule as the HTML renderer: a deeper item opens a list
     * inside the item before it (a jump of several levels counts as one), a shallower item closes the lists below its
     * level. A nested list is indented by the width of the marker of its parent item, so that it belongs to the item.
     * A nested ordered list that does not start with 1 gets a blank line before it, because only "1." may interrupt the
     * text of the parent item; GFM has no other way, and the blank line makes the parent list loose.
     *
     * @param non-empty-list<TextBlock> $items
     */
    private function renderList(array $items, MarkdownInlineFormatter $formatter): string
    {
        // The level of the latest item of each open list, and the width of the marker of its latest item, outermost first.
        $openLevels = [];
        $markerWidths = [];
        $lines = [];
        $previousItemText = '';

        foreach ($items as $item) {
            $openLevelCount = count($openLevels);
            $openLevels = $this->trackOpenLevels($openLevels, $item->level);
            $markerWidths = array_pad(array_slice($markerWidths, 0, count($openLevels)), count($openLevels), 0);

            // The real marker is ASCII ("- ", "2. "), so its length in bytes is its width.
            $marker = $this->buildListMarker($item);
            $markerWidths[array_key_last($markerWidths)] = strlen($marker);
            $itemText = $this->buildItemText($item, $formatter);

            $indentation = str_repeat(' ', array_sum(array_slice($markerWidths, 0, -1)));
            $opensSublist = count($openLevels) > $openLevelCount && $openLevelCount > 0;

            // Only a list that starts with 1 may interrupt the text of the item above it; an item without text has none.
            if ($opensSublist && $previousItemText !== '' && $this->isNumberedMarkerOtherThanOne($marker)) {
                $lines[] = '';
            }

            array_push($lines, ...$this->buildItemLines($indentation, $marker, $itemText));
            $previousItemText = $itemText;
        }

        return implode("\n", $lines);
    }

    private function isNumberedMarkerOtherThanOne(string $marker): bool
    {
        return preg_match(self::NUMBERED_MARKER_PATTERN, rtrim($marker)) === 1 && (int) $marker !== 1;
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
     * A number with a full stop or parenthesis keeps its number ("2. ", "2) "), every other marker is a bullet ("- "). The
     * sublists are indented by the width of this real marker.
     */
    private function buildListMarker(TextBlock $item): string
    {
        $printedMarker = (string) $item->marker;

        return preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1 ? $printedMarker . ' ' : '- ';
    }

    /**
     * A marker that is neither a bullet nor a number (a letter) is written as text in front of the item text, so that no
     * printed marker is lost; it is protected, so that it cannot start a nested list ("-", "100.").
     */
    private function buildItemText(TextBlock $item, MarkdownInlineFormatter $formatter): string
    {
        $text = $formatter->format($item->text, $item->spans);
        $printedMarker = (string) $item->marker;

        if ($printedMarker === ListMarker::BULLET || preg_match(self::NUMBERED_MARKER_PATTERN, $printedMarker) === 1) {
            return $text;
        }

        return MarkdownText::protectLineStarts(MarkdownText::escape($printedMarker)) . ' ' . $text;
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
            $headerRow === null ? '|' . str_repeat(self::EMPTY_HEADER_CELL . '|', count($firstRow->cells)) : $this->renderTableRow($headerRow, $formatter),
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
            $delimiters[] = $isRightAligned ? self::RIGHT_ALIGNED_DELIMITER : self::LEFT_ALIGNED_DELIMITER;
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
            if ($this->trimOuterWhiteSpace($row->cells[$position]->text) !== '') {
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
     * Line breaks become <br>, bold and italic become emphasis around the trimmed text (nothing for a cell without
     * visible text), the indent of a label becomes no-break spaces in front of it.
     */
    private function renderTableCell(TableCell $cell, MarkdownInlineFormatter $formatter): string
    {
        $lines = $this->visibleLinesOfCell($cell);

        if ($lines === []) {
            return '';
        }

        $hasSpans = array_filter($lines, static fn(array $line): bool => $line[1] !== []) !== [];
        $lines = array_map(static fn(array $line): string => $formatter->format($line[0], $line[1]), $lines);
        $content = implode('<br>', $lines);

        // A text of nothing but placeholder characters has no visible content either; a marker is visible content.
        if (!$hasSpans && str_replace('<br>', '', $content) === '') {
            return '';
        }

        $emphasis = match (true) {
            $cell->bold && $cell->italic => '***',
            $cell->bold => '**',
            $cell->italic => '*',
            default => '',
        };

        return str_repeat(self::NO_BREAK_SPACE, self::NO_BREAK_SPACES_PER_INDENT_LEVEL * $cell->indent) . $emphasis . $content . $emphasis;
    }

    /**
     * The lines of a cell with the spans that lie in them, each trimmed of outer white space; blank lines before the first
     * and after the last visible one are dropped.
     *
     * @return list<array{string, list<InlineSpan>}>
     */
    private function visibleLinesOfCell(TableCell $cell): array
    {
        $parts = preg_split('/\r\n|\r|\n/', $cell->text, -1, PREG_SPLIT_OFFSET_CAPTURE);
        $lines = [];

        foreach ($parts === false ? [] : $parts as [$line, $byteOffset]) {
            $start = mb_strlen(substr($cell->text, 0, $byteOffset));
            $end = $start + mb_strlen($line);
            $inLine = $this->spansWithin($cell->spans, $start, $end);
            // White space right behind a marker (a zero-width span) belongs to the text: a marker was a character before.
            $firstKept = $inLine === [] ? PHP_INT_MAX : min(array_map(static fn(InlineSpan $span): int => $span->start, $inLine));
            $lastKept = $inLine === [] ? 0 : max(array_map(static fn(InlineSpan $span): int => $span->end, $inLine));
            $skipped = min(preg_match('/^[\s\p{Z}]+/u', $line, $leading) === 1 ? mb_strlen($leading[0]) : 0, $firstKept);
            $kept = mb_substr($line, $skipped);
            $trailing = preg_match('/[\s\p{Z}]+$/u', $kept, $tail) === 1 ? mb_strlen($tail[0]) : 0;
            $keptLength = max(mb_strlen($kept) - $trailing, $lastKept - $skipped);
            $trimmed = mb_substr($kept, 0, $keptLength);
            $lines[] = [$trimmed, $this->spansWithin($cell->spans, $start + $skipped, $start + $skipped + $keptLength)];
        }

        while ($lines !== [] && $lines[0][0] === '' && $lines[0][1] === []) {
            array_shift($lines);
        }
        while ($lines !== [] && $lines[array_key_last($lines)][0] === '' && $lines[array_key_last($lines)][1] === []) {
            array_pop($lines);
        }

        return $lines;
    }

    /**
     * @param list<InlineSpan> $spans
     *
     * @return list<InlineSpan> the spans inside the range, moved so that the range starts at 0
     */
    private function spansWithin(array $spans, int $from, int $to): array
    {
        $inside = [];

        foreach ($spans as $span) {
            if ($span->kind->isEmphasis()) {
                // Emphasis that goes over a line break is written on each of the lines.
                $start = max($span->start, $from);
                $end = min($span->end, $to);

                if ($end > $start) {
                    $inside[] = new InlineSpan($start - $from, $end - $from, $span->kind);
                }
            } elseif ($span->start >= $from && $span->end <= $to) {
                $inside[] = new InlineSpan($span->start - $from, $span->end - $from, $span->kind, $span->target);
            }
        }

        return $inside;
    }

    private function trimOuterWhiteSpace(string $text): string
    {
        return (string) preg_replace(self::OUTER_WHITE_SPACE_PATTERN, '', $text);
    }

    /**
     * Every line after the first is indented, so that a paragraph after a blank line stays in the definition; empty lines stay empty.
     */
    private function indentContinuationLines(string $text): string
    {
        $lines = explode("\n", $text);

        foreach (array_slice(array_keys($lines), 1) as $position) {
            $lines[$position] = $lines[$position] === '' ? '' : self::FOOTNOTE_CONTINUATION_INDENTATION . $lines[$position];
        }

        return implode("\n", $lines);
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
