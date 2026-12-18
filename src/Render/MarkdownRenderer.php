<?php

declare(strict_types=1);

namespace PdfReader\Render;

use LogicException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;

/**
 * Writes the blocks of a document as GitHub Flavored Markdown: headings, paragraphs, block quotes, lists, tables, hints at
 * figures and graphics, the table of contents, and the footnotes as `[^n]` references with their definitions at the end.
 * No title is written; chapters start at `#`, like the HTML fragment leaves the title to the project.
 */
final readonly class MarkdownRenderer implements Renderer
{
    /** Markdown needs this much indentation for a paragraph to stay inside a footnote definition. */
    private const FOOTNOTE_CONTINUATION_INDENTATION = '    ';

    private MarkdownListWriter $listWriter;

    private MarkdownTableWriter $tableWriter;

    /**
     * @param ?string $pdfUrl the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     * @param Labels  $labels the fixed texts of the hints (German by default)
     */
    public function __construct(
        private ?string $pdfUrl = null,
        private Labels $labels = new Labels(),
    ) {
        $this->listWriter = new MarkdownListWriter();
        $this->tableWriter = new MarkdownTableWriter();
    }

    public function renderDocument(Document $document): string
    {
        $footnotes = FootnoteIndex::byNumber($document->blocks);
        $formatter = new MarkdownInlineFormatter(array_fill_keys(array_keys($footnotes), true));
        $definitionFormatter = new MarkdownInlineFormatter([]);

        $chunks = $this->renderBlocksAsChunks($document->blocks, $formatter);
        $chunks[] = [$this->renderFootnoteDefinitions($footnotes, $definitionFormatter), false];

        return $this->joinChunks($chunks);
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
        // A heading without text is not written and does not count for the levels.
        $outline = new HeadingOutline(1);

        foreach (BlockGroups::of($blocks, false) as $group) {
            if ($group->pageAnchors !== []) {
                $chunks[] = [implode('', array_map(static fn(string $anchor): string => '<a id="' . $anchor . '"></a>', $group->pageAnchors)), $group->isQuoted];
            }

            if ($group->isList) {
                $chunks[] = [$this->listWriter->buildNestedLists($group->blocks, $formatter), $group->isQuoted];
                continue;
            }

            $block = $group->blocks[0];

            if ($block->kind === BlockKind::Heading && $this->buildPlainHeadingText($block->text) === '') {
                $chunks[] = ['', false];
                continue;
            }

            $headingLevel = $block->kind === BlockKind::Heading ? $outline->levelOf($block) : 0;
            $chunks[] = [$this->renderTextBlock($block, $headingLevel, $formatter, $slugsByAnchor), $block->quoted];
        }

        return $chunks;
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
            BlockKind::Table => $this->tableWriter->buildTable($block, $formatter),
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

        $nesting = ListNesting::none();

        foreach ($block->entries as $entry) {
            $nesting = $nesting->afterItemOfLevel($entry->level);
            $lines[] = str_repeat('  ', count($nesting->openLevels) - 1) . '- ' . $this->renderTableOfContentsEntry($entry, $slugsByAnchor);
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
        $italicText = '*' . MarkdownText::escape(HintText::describe($block, $this->labels)) . '*';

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
