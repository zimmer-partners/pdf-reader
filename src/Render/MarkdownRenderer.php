<?php

declare(strict_types=1);

namespace PdfReader\Render;

use LogicException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;

/**
 * Writes the blocks of a document as GitHub Flavored Markdown: headings, paragraphs, block quotes, lists, tables, hints at
 * figures and graphics, the table of contents, and the footnotes as `[^n]` references with their definitions at the end.
 * No title is written; chapters start at `#`, like the HTML fragment leaves the title to the project.
 */
final readonly class MarkdownRenderer implements Renderer
{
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
     * written at the end and do not interrupt a quote.
     *
     * @param list<TextBlock> $blocks
     *
     * @return list<array{string, bool}>
     */
    private function renderBlocksAsChunks(array $blocks, MarkdownInlineFormatter $formatter): array
    {
        $chunks = [];
        // The rendered level of the latest heading (1 = #), 0 before the first one.
        $headingLevel = 0;

        foreach ($blocks as $block) {
            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            if ($block->kind === BlockKind::Heading) {
                $headingLevel = min($block->level, $headingLevel + 1);
            }

            $chunks[] = [$this->renderTextBlock($block, $headingLevel, $formatter), $block->quoted];
        }

        return $chunks;
    }

    /**
     * @param int $headingLevel for a heading: its level without skipped levels
     */
    private function renderTextBlock(TextBlock $block, int $headingLevel, MarkdownInlineFormatter $formatter): string
    {
        return match ($block->kind) {
            BlockKind::Heading => str_repeat('#', $headingLevel) . ' ' . MarkdownText::escape($this->buildPlainHeadingText($block->text)),
            BlockKind::Paragraph => $formatter->format($block->text),
            BlockKind::FigureHint, BlockKind::GraphicHint => $this->renderHint($block),
            // Lists, tables and the table of contents follow in the next steps of the plan.
            BlockKind::TableOfContents, BlockKind::Table, BlockKind::ListItem => '',
            BlockKind::Footnote => throw new LogicException('footnotes are written as definitions at the end'),
        };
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
