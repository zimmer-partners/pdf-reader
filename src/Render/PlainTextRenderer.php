<?php

declare(strict_types=1);

namespace PdfReader\Render;

use LogicException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;

/**
 * Writes a document as plain text, with no markup of any format: no tags, no Markdown marks, no link syntax.
 *
 * - The title (if the document has one) comes first, underlined with `=`. Blocks are separated by a blank line.
 * - A heading of the first level is underlined with `-`; deeper headings are a line of their own without underline.
 *   Levels are those of the outline, so none is skipped. A heading without text is not written.
 * - A paragraph is its text. A link is its text only, bold and italic are dropped, a footnote marker is `[n]` with the
 *   number as printed. A margin note and a block of an own kind are paragraphs.
 * - A list item starts with its printed marker; deeper items are indented by two spaces per level.
 * - A table is rows of aligned columns (see PlainTextTableWriter); the table of contents is its title and one line per
 *   entry, indented by level.
 * - A hint at figures or graphics is `[Abbildung im PDF, Seite 17]` (the words are the Labels), followed by the address
 *   of that page of the PDF in brackets when the renderer has one.
 * - A quoted block is indented by four spaces.
 * - The footnotes come at the end, under the title of the footnote list: `[n] text`.
 *
 * One line feed ends the text; a document without anything to write gives an empty string.
 */
final readonly class PlainTextRenderer implements Renderer
{
    private const FIRST_HEADING_LEVEL = 1;
    private const QUOTE_INDENTATION = '    ';

    private PlainTextListWriter $listWriter;

    private PlainTextTableWriter $tableWriter;

    /**
     * @param ?string $pdfUrl the address of the original PDF (empty counts as none); hints at figures and graphics name its pages
     * @param Labels  $labels the fixed texts of the hints and of the footnote list (German by default)
     */
    public function __construct(
        private ?string $pdfUrl = null,
        private Labels $labels = new Labels(),
    ) {
        $this->listWriter = new PlainTextListWriter();
        $this->tableWriter = new PlainTextTableWriter();
    }

    public function renderDocument(Document $document): string
    {
        $footnotes = FootnoteIndex::byNumber($document->blocks);
        $inline = new PlainTextInline(array_map(static fn(TextBlock $footnote): string => (string) $footnote->marker, $footnotes));

        $chunks = [];
        $title = $document->title === null ? '' : PlainHeadingText::of($document->title);
        if ($title !== '') {
            $chunks[] = [$title . "\n" . str_repeat('=', mb_strlen($title)), false];
        }

        $chunks = [...$chunks, ...$this->writeBlocksAsChunks($document->blocks, $inline)];
        $chunks[] = [$this->writeFootnotes($footnotes, $inline), false];

        return $this->joinChunks($chunks);
    }

    /**
     * Every chunk is one block of text and says whether it is quoted. Footnotes are left out: they come at the end.
     *
     * @param list<TextBlock> $blocks
     *
     * @return list<array{string, bool}>
     */
    private function writeBlocksAsChunks(array $blocks, PlainTextInline $inline): array
    {
        $chunks = [];
        $outline = new HeadingOutline(self::FIRST_HEADING_LEVEL);

        foreach (BlockGroups::of($blocks, false) as $group) {
            if ($group->isList) {
                $chunks[] = [$this->listWriter->buildItemLines($group->blocks, $inline), $group->isQuoted];
                continue;
            }

            $block = $group->blocks[0];

            if ($block->kind === BlockKind::Heading && PlainHeadingText::of($block->text) === '') {
                continue;
            }

            $headingLevel = $block->kind === BlockKind::Heading ? $outline->levelOf($block) : 0;
            $chunks[] = [$this->writeBlock($block, $headingLevel, $inline), $block->quoted];
        }

        return $chunks;
    }

    /**
     * @param int $headingLevel for a heading: its level without skipped levels
     */
    private function writeBlock(TextBlock $block, int $headingLevel, PlainTextInline $inline): string
    {
        return match ($block->kind) {
            BlockKind::Heading => $this->writeHeading(PlainHeadingText::of($block->text), $headingLevel),
            BlockKind::Paragraph, BlockKind::Custom => $inline->format($block->text, $block->spans),
            BlockKind::FigureHint, BlockKind::GraphicHint => $this->writeHint($block),
            BlockKind::TableOfContents => $this->writeTableOfContents($block),
            BlockKind::Table => $this->tableWriter->buildAlignedRows($block, $inline),
            BlockKind::ListItem => throw new LogicException('list items are written as groups'),
            BlockKind::Footnote => throw new LogicException('footnotes are written at the end'),
        };
    }

    private function writeHeading(string $text, int $headingLevel): string
    {
        return $headingLevel === self::FIRST_HEADING_LEVEL ? $text . "\n" . str_repeat('-', mb_strlen($text)) : $text;
    }

    private function writeHint(TextBlock $hint): string
    {
        $text = '[' . HintText::describe($hint, $this->labels) . ']';

        return $this->pdfUrl === null || $this->pdfUrl === '' ? $text : $text . ' [' . $this->pdfUrl . '#page=' . (int) $hint->pdfPage . ']';
    }

    private function writeTableOfContents(TextBlock $block): string
    {
        $title = PlainHeadingText::of($block->text);
        $lines = $title === '' ? [] : [$title];
        $nesting = ListNesting::none();

        foreach ($block->entries as $entry) {
            $nesting = $nesting->afterItemOfLevel($entry->level);
            $lines[] = str_repeat('  ', count($nesting->openLevels) - 1) . PlainHeadingText::of($entry->title);
        }

        return implode("\n", $lines);
    }

    /**
     * @param array<int, TextBlock> $footnotes
     */
    private function writeFootnotes(array $footnotes, PlainTextInline $inline): string
    {
        if ($footnotes === []) {
            return '';
        }

        $lines = [$this->labels->footnotes, str_repeat('-', mb_strlen($this->labels->footnotes)), ''];

        foreach ($footnotes as $footnote) {
            $start = '[' . $footnote->marker . '] ';
            $textLines = explode("\n", $inline->format($footnote->text, $footnote->spans));
            $lines[] = $start . array_shift($textLines);

            foreach ($textLines as $textLine) {
                $lines[] = $textLine === '' ? '' : str_repeat(' ', mb_strlen($start)) . $textLine;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * The chunks as text: separated by a blank line, quoted chunks indented, one line feed at the end; nothing for no chunks.
     *
     * @param list<array{string, bool}> $chunks
     */
    private function joinChunks(array $chunks): string
    {
        $parts = [];

        foreach ($chunks as [$text, $isQuoted]) {
            if (trim($text) !== '') {
                $parts[] = $isQuoted ? $this->indentLines($text) : $text;
            }
        }

        return $parts === [] ? '' : implode("\n\n", $parts) . "\n";
    }

    private function indentLines(string $text): string
    {
        $lines = explode("\n", $text);

        return implode("\n", array_map(static fn(string $line): string => $line === '' ? '' : self::QUOTE_INDENTATION . $line, $lines));
    }
}
