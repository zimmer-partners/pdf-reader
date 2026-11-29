<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PHPUnit\Framework\TestCase;

final class HtmlRendererTest extends TestCase
{
    private const PDF_URL = 'https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf';

    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, $this->buildRenderer());
    }

    public function testAnEmptyDocumentRendersNothing(): void
    {
        self::assertSame('', $this->render(new Document(null, [])));
    }

    public function testShowsHeadingsAndParagraphsOfTheWebViewEscaped(): void
    {
        $document = new Document(
            'Titel',
            [new TextBlock(BlockKind::Heading, 'Begründung <b>'), new TextBlock(BlockKind::Paragraph, 'Ein "Absatz" mit <script>alert(1)</script> & mehr.')],
        );

        $html = $this->render($document);

        self::assertStringContainsString('<h2>Begründung &lt;b&gt;</h2><p>Ein &quot;Absatz&quot; mit &lt;script&gt;alert(1)&lt;/script&gt; &amp; mehr.</p>', $html);
        self::assertStringNotContainsString('<script>alert', $html);
    }

    public function testHeadingsGetTheirLevelAndAnchor(): void
    {
        $document = new Document('Titel', [
            TextBlock::heading('1. Begehren', 1, 'section-1'),
            TextBlock::heading('2.1 Ausgangslage', 2, 'section-2-1'),
            TextBlock::heading('2.1.1 Zahlen', 3, null),
            TextBlock::heading('Tief', 4, null),
            TextBlock::paragraph('Ein Absatz.'),
        ]);

        $html = $this->render($document);

        self::assertStringContainsString('<h2 id="section-1">1. Begehren</h2>', $html);
        self::assertStringContainsString('<h3 id="section-2-1">2.1 Ausgangslage</h3>', $html);
        self::assertStringContainsString('<h4>2.1.1 Zahlen</h4>', $html);
        self::assertStringContainsString('<h5>Tief</h5>', $html);
        self::assertStringContainsString('<p>Ein Absatz.</p>', $html);
    }

    public function testHeadingLevelsDoNotSkipALevel(): void
    {
        $document = new Document('Titel', [
            TextBlock::heading('Vorweg', 3, null),
            TextBlock::heading('1. Begehren', 1, null),
            TextBlock::heading('Gleich tief', 3, null),
            TextBlock::paragraph('Ein Absatz.'),
            TextBlock::heading('Noch tiefer', 4, null),
            TextBlock::heading('2. Bericht', 1, null),
        ]);

        $html = $this->render($document);

        self::assertStringContainsString(
            '<h2>Vorweg</h2><h2>1. Begehren</h2><h3>Gleich tief</h3><p>Ein Absatz.</p><h4>Noch tiefer</h4><h2>2. Bericht</h2>',
            $html,
        );
    }

    public function testShowsTheTableOfContentsAsANestedListOfLinks(): void
    {
        $document = new Document('Titel', [
            TextBlock::tableOfContents('Inhalt', [
                new TocEntry('1. Begehren', 1, 'section-1'),
                new TocEntry('2. Bericht', 1, null),
                new TocEntry('2.1 Ausgangslage <b>', 2, 'section-2-1'),
                new TocEntry('2.1.1 Zahlen', 3, null),
                new TocEntry('2.2 Würdigung', 2, null),
                new TocEntry('7. Prüfungen', 1, null),
            ]),
        ]);

        $html = $this->render($document);

        self::assertStringContainsString(
            '<nav class="toc" aria-label="Inhalt"><p class="toc-title">Inhalt</p><ul>'
            . '<li><a class="toc-entry" href="#section-1"><span class="toc-number">1. </span><span class="toc-text">Begehren</span></a></li>'
            . '<li><span class="toc-entry"><span class="toc-number">2. </span><span class="toc-text">Bericht</span></span><ul>'
            . '<li><a class="toc-entry" href="#section-2-1"><span class="toc-number">2.1 </span><span class="toc-text">Ausgangslage &lt;b&gt;</span></a>'
            . '<ul><li><span class="toc-entry"><span class="toc-number">2.1.1 </span><span class="toc-text">Zahlen</span></span></li></ul></li>'
            . '<li><span class="toc-entry"><span class="toc-number">2.2 </span><span class="toc-text">Würdigung</span></span></li>'
            . '</ul></li>'
            . '<li><span class="toc-entry"><span class="toc-number">7. </span><span class="toc-text">Prüfungen</span></span></li>'
            . '</ul></nav>',
            $html,
        );
    }

    public function testSetsTheNumberOfALinkedTableOfContentsEntryApart(): void
    {
        self::assertStringContainsString(
            '<li><a class="toc-entry" href="#section-2-2-1"><span class="toc-number">2.2.1 </span><span class="toc-text">Stellenwert</span></a></li>',
            $this->renderTableOfContentsEntry(new TocEntry('2.2.1 Stellenwert', 1, 'section-2-2-1')),
        );
    }

    public function testSetsTheNumberOfAnEntryWithoutAnchorApart(): void
    {
        self::assertStringContainsString(
            '<li><span class="toc-entry"><span class="toc-number">1. </span><span class="toc-text">Begehren</span></span></li>',
            $this->renderTableOfContentsEntry(new TocEntry('1. Begehren', 1, null)),
        );
    }

    public function testAnEntryWithoutNumberHasOnlyItsText(): void
    {
        self::assertStringContainsString(
            '<li><a class="toc-entry" href="#anhang"><span class="toc-text">Anhang</span></a></li>',
            $this->renderTableOfContentsEntry(new TocEntry('Anhang', 1, 'anhang')),
        );
        self::assertStringContainsString(
            '<li><span class="toc-entry"><span class="toc-text">2025 im Überblick</span></span></li>',
            $this->renderTableOfContentsEntry(new TocEntry('2025 im Überblick', 1, null)),
        );
    }

    public function testEscapesTheTitleNextToTheNumber(): void
    {
        self::assertStringContainsString(
            '<li><a class="toc-entry" href="#a&quot;b"><span class="toc-number">3. </span><span class="toc-text">&lt;i&gt; &amp; mehr</span></a></li>',
            $this->renderTableOfContentsEntry(new TocEntry('3. <i> & mehr', 1, 'a"b')),
        );
    }

    public function testTreatsAJumpOfSeveralLevelsInTheTableOfContentsAsOneLevel(): void
    {
        $document = new Document('Titel', [
            TextBlock::tableOfContents('Inhalt', [
                new TocEntry('A', 1, null),
                new TocEntry('B', 3, null),
                new TocEntry('C', 3, null),
                new TocEntry('D', 2, null),
                new TocEntry('E', 3, null),
                new TocEntry('F', 1, null),
            ]),
        ]);

        $html = $this->render($document);

        self::assertStringContainsString(
            '<ul><li>A<ul><li>B</li><li>C</li><li>D<ul><li>E</li></ul></li></ul></li><li>F</li></ul>',
            strip_tags($html, ['ul', 'li']),
        );
    }

    public function testATableOfContentsThatStartsDeeperStartsAtTheTop(): void
    {
        $document = new Document('Titel', [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('A', 2, null), new TocEntry('B', 1, null)]),
        ]);

        self::assertStringContainsString('<ul><li>A</li><li>B</li></ul>', strip_tags($this->render($document), ['ul', 'li']));
    }

    public function testEscapesTheAnchorsOfHeadingsAndTableOfContentsEntries(): void
    {
        $document = new Document('Titel', [
            TextBlock::tableOfContents('Inhalt <i>', [new TocEntry('Eins', 1, 'a"b')]),
            TextBlock::heading('Eins', 1, 'a"b'),
        ]);

        $html = $this->render($document);

        self::assertStringContainsString('<p class="toc-title">Inhalt &lt;i&gt;</p>', $html);
        self::assertStringContainsString('<a class="toc-entry" href="#a&quot;b"><span class="toc-text">Eins</span></a>', $html);
        self::assertStringContainsString('<h2 id="a&quot;b">Eins</h2>', $html);
    }

    public function testShowsConsecutiveQuotedBlocksAsOneBlockQuote(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('Das Büro hat die Anfrage überwiesen:'),
            TextBlock::paragraph('«Die Stadt kämpft mit dem Verkehr.')->asQuote(),
            TextBlock::listItem('1.', 1, 'Was tut der Regierungsrat?')->asQuote(),
            TextBlock::listItem('2.', 1, 'Was kostet das?')->asQuote(),
            TextBlock::paragraph('Leoni Bolz»')->asQuote(),
            TextBlock::paragraph('Wir beantworten die Anfrage wie folgt:'),
        ]);

        self::assertSame(1, substr_count($html, '<blockquote>'));
        self::assertStringContainsString(
            '<p>Das Büro hat die Anfrage überwiesen:</p><blockquote><p>«Die Stadt kämpft mit dem Verkehr.</p><ol class="list" role="list">',
            $html,
        );
        self::assertStringContainsString('</li></ol><p>Leoni Bolz»</p></blockquote><p>Wir beantworten die Anfrage wie folgt:</p>', $html);
    }

    public function testAListThatIsOnlyPartlyQuotedIsSplitAtTheQuote(): void
    {
        $html = $this->renderBlocks([
            TextBlock::listItem('•', 1, 'Zitiert')->asQuote(),
            TextBlock::listItem('•', 1, 'Nicht zitiert'),
        ]);

        self::assertMatchesRegularExpression('~<blockquote><ul class="list" role="list"><li>.*Zitiert.*</li></ul></blockquote><ul class="list" role="list"><li>.*Nicht zitiert~s', $html);
    }

    public function testAQuoteAtTheEndIsClosedBeforeTheFootnotes(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('1. Eine zitierte Frage' . FootnoteMarker::encode(1) . '?')->asQuote(),
            TextBlock::footnote(1, '1', 'Eine Quelle.'),
        ]);

        self::assertStringContainsString('</p></blockquote><section class="footnotes"', $html);
    }

    public function testShowsListItemsAsANestedList(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('Vorher.'),
            TextBlock::listItem('•', 1, 'Eins'),
            TextBlock::listItem('•', 2, 'Unterpunkt'),
            TextBlock::listItem('•', 1, 'Zwei'),
            TextBlock::paragraph('Nachher.'),
        ]);

        self::assertStringContainsString(
            '<p>Vorher.</p><ul class="list" role="list">'
            . '<li><span class="list-marker" aria-hidden="true">•</span><span class="list-text">Eins</span><ul class="list" role="list">'
            . '<li><span class="list-marker" aria-hidden="true">•</span><span class="list-text">Unterpunkt</span></li></ul></li>'
            . '<li><span class="list-marker" aria-hidden="true">•</span><span class="list-text">Zwei</span></li>'
            . '</ul><p>Nachher.</p>',
            $html,
        );
    }

    public function testShowsNumberedItemsWithTheirNumberAsAnOrderedList(): void
    {
        $html = $this->renderBlocks([TextBlock::listItem('1.', 1, 'Erste Frage?'), TextBlock::listItem('2.', 1, 'Zweite <Frage>?')]);

        self::assertStringContainsString(
            '<ol class="list" role="list"><li><span class="list-marker">1.</span><span class="list-text">Erste Frage?</span></li>'
            . '<li><span class="list-marker">2.</span><span class="list-text">Zweite &lt;Frage&gt;?</span></li></ol>',
            $html,
        );
    }

    public function testTreatsAJumpOfSeveralListLevelsAsOneLevel(): void
    {
        $html = $this->renderBlocks([
            TextBlock::listItem('•', 1, 'A'),
            TextBlock::listItem('•', 3, 'B'),
            TextBlock::listItem('•', 2, 'C'),
            TextBlock::listItem('•', 1, 'D'),
        ]);

        self::assertStringContainsString(
            '<ul class="list" role="list"><li>•A<ul class="list" role="list"><li>•B</li><li>•C</li></ul></li><li>•D</li></ul>',
            strip_tags($html, ['ul', 'li']),
        );
    }

    public function testStartsANewListWhenTheKindOfMarkerChanges(): void
    {
        $html = $this->renderBlocks([
            TextBlock::listItem('1.', 1, 'Eins'),
            TextBlock::listItem('2.', 1, 'Zwei'),
            TextBlock::listItem('•', 1, 'Punkt'),
        ]);

        self::assertStringContainsString(
            '<ol class="list" role="list"><li>1.Eins</li><li>2.Zwei</li></ol><ul class="list" role="list"><li>•Punkt</li></ul>',
            strip_tags($html, ['ul', 'ol', 'li']),
        );
    }

    public function testListsTheFootnotesAtTheEndWithALinkBackToTheMarker(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('Gemäss Studien' . FootnoteMarker::encode(1) . ' liegen die Herausforderungen.'),
            TextBlock::paragraph('Als effektiv eingestuft' . FootnoteMarker::encode(2) . '.'),
            TextBlock::footnote(1, '1', 'Marti, M. (2020), doi: 10.3929/ethz-b-000417933'),
            TextBlock::footnote(2, '1', 'Çoban, M. <Göktaş>'),
        ]);

        self::assertStringContainsString('<p>Gemäss Studien<sup><a class="fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup> liegen die Herausforderungen.</p>', $html);
        self::assertStringContainsString('<p>Als effektiv eingestuft<sup><a class="fn-ref" id="fnref-2" href="#fn-2" aria-label="Fussnote 1">1</a></sup>.</p>', $html);
        self::assertStringContainsString(
            '<section class="footnotes" aria-labelledby="footnotes-title"><h2 id="footnotes-title">Fussnoten</h2><ol class="footnote-list" role="list">'
            . '<li id="fn-1"><span class="fn-number">1 </span><span class="fn-text">Marti, M. (2020), doi: <a href="https://doi.org/10.3929/ethz-b-000417933">10.3929/ethz-b-000417933</a>'
            . ' <a class="fn-back" href="#fnref-1" aria-label="Zurück zum Text">↩</a></span></li>'
            . '<li id="fn-2"><span class="fn-number">1 </span><span class="fn-text">Çoban, M. &lt;Göktaş&gt;'
            . ' <a class="fn-back" href="#fnref-2" aria-label="Zurück zum Text">↩</a></span></li>'
            . '</ol></section>',
            $html,
        );
    }

    public function testAFootnoteWithoutMarkerInTheTextHasNoBackLink(): void
    {
        $html = $this->renderBlocks([TextBlock::paragraph('Ohne Verweis.'), TextBlock::footnote(1, '1', 'Eine Quelle.')]);

        self::assertStringContainsString('<li id="fn-1"><span class="fn-number">1 </span><span class="fn-text">Eine Quelle.</span></li>', $html);
        self::assertStringNotContainsString('fn-back', $html);
    }

    public function testShowsOnlyTheFirstOfTwoFootnotesWithTheSameNumber(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('Text' . FootnoteMarker::encode(1)),
            TextBlock::footnote(1, '1', 'Erste Quelle.'),
            TextBlock::footnote(1, '7', 'Zweite Quelle.'),
        ]);

        self::assertSame(1, substr_count($html, 'id="fn-1"'));
        self::assertStringContainsString('Erste Quelle.', $html);
        self::assertStringNotContainsString('Zweite Quelle.', $html);
        self::assertStringContainsString('aria-label="Fussnote 1">1</a>', $html);
    }

    public function testLinksAddressesInParagraphsListItemsAndFootnotesButNotInHeadings(): void
    {
        $html = $this->renderBlocks([
            TextBlock::heading('Antwort zu 23.5123', 1, null),
            TextBlock::paragraph('Siehe www.bs.ch.'),
            TextBlock::listItem('•', 1, 'Mail an info@bs.ch'),
            TextBlock::footnote(1, '1', 'Vgl. 23.5123.01'),
        ]);

        self::assertStringContainsString('<h2>Antwort zu 23.5123</h2>', $html);
        self::assertStringContainsString('<p>Siehe <a href="https://www.bs.ch">www.bs.ch</a>.</p>', $html);
        self::assertStringContainsString('<span class="list-text">Mail an <a href="mailto:info@bs.ch">info@bs.ch</a></span>', $html);
        self::assertStringContainsString('<span class="fn-text">Vgl. <a href="/read/23.5123.01">23.5123.01</a></span>', $html);
    }

    private function render(Document $document): string
    {
        return $this->buildRenderer()->renderDocument($document);
    }

    private function buildRenderer(): HtmlRenderer
    {
        return new HtmlRenderer(new DocumentNumberReferenceLinker(), self::PDF_URL, '');
    }

    private function renderTableOfContentsEntry(TocEntry $entry): string
    {
        return $this->render(new Document('Titel', [TextBlock::tableOfContents('Inhalt', [$entry])]));
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function renderBlocks(array $blocks): string
    {
        return $this->render(new Document('Titel', $blocks));
    }
}
