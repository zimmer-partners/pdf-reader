<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\Labels;
use PdfReader\Render\MarkdownRenderer;
use PdfReader\Tests\Support\Spans;
use PHPUnit\Framework\TestCase;

final class RendererLabelsTest extends TestCase
{
    public function testHtmlWritesTheTextsOfTheLabels(): void
    {
        $document = Spans::document('Title', [
            TextBlock::tableOfContents('Contents', [new TocEntry('1. Intro', 1, null)]),
            TextBlock::paragraph('Text with a note.²'),
            TextBlock::table([new TableRow([new TableCell('A')])]),
            TextBlock::figureHint(4, 2),
            TextBlock::footnote(1, '1', 'A source.'),
        ]);

        $html = (new HtmlRenderer(null, 'pdf-', Labels::english()))->renderDocument($document);

        self::assertStringContainsString('aria-label="Contents"', $html);
        self::assertStringContainsString('aria-label="Table 1"', $html);
        self::assertStringContainsString('2 Figures in PDF, page 4', $html);
        self::assertStringContainsString('<h2 id="footnotes-title">Footnotes</h2>', $html);
        self::assertStringNotContainsString('Fussnoten', $html);
    }

    public function testHtmlEscapesTheTextsOfTheLabels(): void
    {
        $document = Spans::document('Title', [TextBlock::figureHint(4, 1), TextBlock::footnote(1, '1', 'A source.')]);

        $html = (new HtmlRenderer(null, 'pdf-', new Labels(footnotes: 'Notes "&" <more>', figureSingular: 'Fig <1>')))->renderDocument($document);

        self::assertStringContainsString('Notes &quot;&amp;&quot; &lt;more&gt;</h2>', $html);
        self::assertStringContainsString('Fig &lt;1&gt; im PDF, Seite 4', $html);
    }

    public function testMarkdownWritesTheWordsOfTheHintFromTheLabels(): void
    {
        $document = new Document('Title', [TextBlock::graphicHint(31, 3)]);

        self::assertSame("*3 Graphics in PDF, page 31*\n", (new MarkdownRenderer(null, Labels::english()))->renderDocument($document));
        self::assertSame("*3 Grafiken im PDF, Seite 31*\n", (new MarkdownRenderer())->renderDocument($document));
    }

    public function testMarkdownEscapesTheTextsOfTheLabels(): void
    {
        $document = new Document('Title', [TextBlock::figureHint(2, 1)]);

        $markdown = (new MarkdownRenderer(null, new Labels(figureSingular: 'Fig *1*')))->renderDocument($document);

        self::assertSame("*Fig \\*1\\* im PDF, Seite 2*\n", $markdown);
    }
}
