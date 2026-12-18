<?php

declare(strict_types=1);

namespace PdfReader\Render;

use InvalidArgumentException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\NumericShare;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\LabelCode;
use PdfReader\Structure\SentenceEnd;

/**
 * Writes the blocks of a document as an HTML fragment (no page frame, no title): headings, paragraphs, quotes, lists,
 * tables, hints at figures and graphics, the table of contents and the footnote list. Moved from the web view of bs-docs.
 */
final readonly class HtmlRenderer implements Renderer
{
    /** A prefix goes into the class attributes unescaped, so only the characters of a plain class name are allowed. */
    private const SAFE_CLASS_PREFIX_PATTERN = '/^[A-Za-z_][A-Za-z0-9_-]*$/D';

    private HtmlListWriter $listWriter;

    private HtmlTableWriter $tableWriter;

    private HtmlFigureHintWriter $figureHintWriter;

    private HtmlFootnoteWriter $footnoteWriter;

    private HtmlTableOfContentsWriter $tableOfContentsWriter;

    /**
     * @param ?string $pdfUrl      the address of the original PDF (empty counts as none); hints at figures and graphics link to its pages
     * @param string $classPrefix put before every CSS class; ids are never prefixed
     * @param Labels $labels      the fixed texts of the HTML (German by default)
     */
    public function __construct(
        ?string $pdfUrl = null,
        private string $classPrefix = 'pdf-',
        private Labels $labels = new Labels(),
    ) {
        if ($classPrefix !== '' && preg_match(self::SAFE_CLASS_PREFIX_PATTERN, $classPrefix) !== 1) {
            throw new InvalidArgumentException('The class prefix must be empty or start with a letter or underscore and contain only letters, digits, hyphens and underscores.');
        }

        $this->listWriter = new HtmlListWriter($classPrefix);
        $this->tableWriter = new HtmlTableWriter($classPrefix, $labels);
        $this->figureHintWriter = new HtmlFigureHintWriter($pdfUrl, $classPrefix, $labels);
        $this->footnoteWriter = new HtmlFootnoteWriter($classPrefix, $labels);
        $this->tableOfContentsWriter = new HtmlTableOfContentsWriter($classPrefix, $labels);
    }

    public function renderDocument(Document $document): string
    {
        $footnotes = FootnoteIndex::byNumber($document->blocks);
        $footnoteLabels = array_map(static fn(TextBlock $footnote): string => (string) $footnote->marker, $footnotes);
        $formatter = new InlineTextFormatter($this->classPrefix, $footnoteLabels, $this->labels);

        $html = '';
        $outline = new HeadingOutline(0);
        // The number of the latest table, so that every table region has a name of its own.
        $tableNumber = 0;
        // Consecutive quoted blocks (paragraphs and list items) stand in one <blockquote>.
        $isInsideAQuote = false;

        foreach (BlockGroups::of($document->blocks, true) as $group) {
            if ($group->isQuoted !== $isInsideAQuote) {
                $html .= $group->isQuoted ? '<blockquote>' : '</blockquote>';
                $isInsideAQuote = $group->isQuoted;
            }

            $html .= $this->buildPageAnchors($group);

            if ($group->isList) {
                $html .= $this->listWriter->buildNestedListsOfItems($group->blocks, $formatter);
                continue;
            }

            $block = $group->blocks[0];

            if ($block->kind === BlockKind::Footnote) {
                continue;
            }

            $tableNumber += $block->kind === BlockKind::Table ? 1 : 0;
            $headingLevel = $block->kind === BlockKind::Heading ? $outline->levelOf($block) : 0;
            $html .= $this->buildSingleBlock($block, $headingLevel, $tableNumber, $formatter);
        }

        return $html . ($isInsideAQuote ? '</blockquote>' : '') . $this->footnoteWriter->buildFootnoteSection(array_values($footnotes), $formatter);
    }

    /**
     * The page mark of a list item stands before its list.
     */
    private function buildPageAnchors(BlockGroup $group): string
    {
        return implode('', array_map(static fn(string $anchor): string => '<a id="' . Html::escape($anchor) . '"></a>', $group->pageAnchors));
    }

    /**
     * Headings stay plain text: they are anchors and entries of the table of contents, a link inside would compete.
     *
     * @param int $headingLevel for a heading: its level without skipped levels
     * @param int $tableNumber  for a table: its number in the document, from 1
     */
    private function buildSingleBlock(TextBlock $block, int $headingLevel, int $tableNumber, InlineTextFormatter $formatter): string
    {
        return match ($block->kind) {
            BlockKind::Heading => $this->buildHeading($block, $headingLevel),
            BlockKind::TableOfContents => $this->tableOfContentsWriter->buildNavigationOfEntries($block),
            BlockKind::Paragraph => '<p>' . $formatter->format($block->text, $block->spans) . '</p>',
            BlockKind::Custom => $block->customKind === TextBlock::MARGIN_NOTE
                ? '<aside class="margin-note">' . $formatter->format($block->text, $block->spans) . '</aside>'
                : '<p>' . $formatter->format($block->text, $block->spans) . '</p>',
            BlockKind::Table => $this->tableWriter->buildScrollableTable($block, $tableNumber, $formatter),
            BlockKind::FigureHint => $this->figureHintWriter->buildHintAtFigures($block),
            BlockKind::GraphicHint => $this->figureHintWriter->buildHintAtGraphics($block),
            BlockKind::ListItem, BlockKind::Footnote => throw new \LogicException('list items and footnotes are rendered as groups'),
        };
    }

    /**
     * The title of the document is the h1, so the chapters of the PDF (level 1) are h2, the deepest level is h5.
     * The level is at most one deeper than the heading before, so that the outline of the page skips no level.
     */
    private function buildHeading(TextBlock $block, int $level): string
    {
        $tag = 'h' . ($level + 1);
        $id = $block->anchor !== null ? ' id="' . Html::escape($block->anchor) . '"' : '';

        return '<' . $tag . $id . '>' . Html::escape($block->text) . '</' . $tag . '>';
    }
}
