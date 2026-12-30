<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\ColumnKind;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\Html;
use PdfReader\Render\HtmlRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Structure\TableSemantics;
use PdfReader\Tests\Support\Spans;
use PHPUnit\Framework\Attributes\DataProvider;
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

    public function testAQuotedTableStandsInTheBlockQuoteAroundIt(): void
    {
        $html = $this->renderBlocks([
            TextBlock::paragraph('«Ich bitte um diese Angaben:')->asQuote(),
            TextBlock::table([new TableRow([new TableCell('Name'), new TableCell('Adresse')])])->asQuote(),
            TextBlock::paragraph('Leoni Bolz»')->asQuote(),
        ]);

        self::assertStringStartsWith('<blockquote><p>«Ich bitte um diese Angaben:</p><div', $html);
        self::assertStringEndsWith('</table></div><p>Leoni Bolz»</p></blockquote>', $html);
        self::assertSame(1, substr_count($html, '<blockquote>'));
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

    public function testTheLabelColumnAfterAColumnOfAccountNumbersIsTheRowHeader(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell(''), new TableCell('in Mio. Franken'), new TableCell('2027', CellAlignment::Right)], header: true),
            new TableRow([new TableCell('30'), new TableCell('Personalaufwand'), new TableCell('7.1', CellAlignment::Right)]),
            new TableRow([new TableCell(''), new TableCell('Total Aufwand'), new TableCell('7.1', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString(
            '<tbody><tr><td>30</td><th scope="row">Personalaufwand</th><td class="cell-right">7.1</td></tr>'
            . '<tr><td></td><th scope="row">Total Aufwand</th><td class="cell-right">7.1</td></tr></tbody>',
            $html,
        );
    }

    public function testTheLabelColumnAfterAColumnOfCodesIsTheRowHeader(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell(''), new TableCell(''), new TableCell('2027', CellAlignment::Right)], header: true),
            new TableRow([new TableCell('A1'), new TableCell('Betreute Mitarbeitende'), new TableCell('7', CellAlignment::Right)]),
            new TableRow([new TableCell('C12'), new TableCell('Fälle'), new TableCell('8', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString('<tr><td>A1</td><th scope="row">Betreute Mitarbeitende</th><td class="cell-right">7</td></tr>', $html);
    }

    public function testAColumnOfNumbersBeforeAmountsIsStillTheRowHeader(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Jahr'), new TableCell('Betrag', CellAlignment::Right)], header: true),
            new TableRow([new TableCell('2025'), new TableCell('7.1', CellAlignment::Right)]),
            new TableRow([new TableCell('2026'), new TableCell('7.3', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString('<tr><th scope="row">2025</th><td class="cell-right">7.1</td></tr>', $html);
    }

    public function testShowsATableWithItsHeaderAlignmentEmphasisAndIndentation(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Investitionskosten', bold: true), new TableCell('In Franken', CellAlignment::Right, bold: true)], header: true),
            new TableRow([new TableCell('Hardware', indent: 1), new TableCell('1’533’000', CellAlignment::Right)]),
            new TableRow([new TableCell('Zwischentotal I', italic: true), new TableCell('3’743’000', CellAlignment::Right, italic: true)]),
        ])]);

        self::assertStringContainsString(
            '<div class="table-scroll" role="region" tabindex="0" aria-label="Tabelle 1"><table class="data-table">'
            . '<thead><tr><th scope="col" class="cell-bold">Investitionskosten</th><th scope="col" class="cell-right cell-bold">In Franken</th></tr></thead>'
            . '<tbody><tr><th scope="row" class="indent-1">Hardware</th><td class="cell-right">1’533’000</td></tr>'
            . '<tr><th scope="row" class="cell-italic">Zwischentotal I</th><td class="cell-right cell-italic">3’743’000</td></tr></tbody>'
            . '</table></div>',
            $html,
        );
    }

    public function testAHeaderCellStandsOverItsColumnOfNumbers(): void
    {
        $html = $this->renderDocumentOf(new TextBlock(BlockKind::Table, '', rows: [
            new TableRow([new TableCell('Ansatz'), new TableCell('Budget 27'), new TableCell('Anteil'), new TableCell('Jahr'), new TableCell('Bemerkung')], header: true),
            new TableRow([new TableCell('Personal'), new TableCell('7.1', CellAlignment::Right), new TableCell('5 %', CellAlignment::Right), new TableCell('2027', CellAlignment::Right), new TableCell('ohne')]),
        ], rowHeaderColumn: 0, columnKinds: [ColumnKind::Text, ColumnKind::Amount, ColumnKind::Percent, ColumnKind::Year, ColumnKind::Text]));

        self::assertStringContainsString(
            '<thead><tr><th scope="col">Ansatz</th><th scope="col" class="cell-right">Budget 27</th><th scope="col" class="cell-right">Anteil</th>'
            . '<th scope="col" class="cell-right">Jahr</th><th scope="col">Bemerkung</th></tr></thead>',
            $html,
        );
    }

    public function testAHeaderOverSeveralColumnsStaysUnalignedAndALaterColumnKeepsItsOwnKind(): void
    {
        $html = $this->renderDocumentOf(new TextBlock(BlockKind::Table, '', rows: [
            new TableRow([new TableCell('Ansatz'), new TableCell('Ausblick', colspan: 2), new TableCell(''), new TableCell('Anteil')], header: true),
            new TableRow([new TableCell('Personal'), new TableCell('7.1', CellAlignment::Right), new TableCell('7.2', CellAlignment::Right), new TableCell('5 %', CellAlignment::Right)]),
        ], rowHeaderColumn: 0, columnKinds: [ColumnKind::Text, ColumnKind::Amount, ColumnKind::Amount, ColumnKind::Percent]));

        self::assertStringContainsString(
            '<thead><tr><th scope="col">Ansatz</th><th scope="colgroup" colspan="2">Ausblick</th><th scope="col" class="cell-right">Anteil</th></tr></thead>',
            $html,
        );
    }

    public function testATableWithoutHeaderRowHasNoHead(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('11. Juni 1979'), new TableCell('Versuchsweise Einführung')]),
            new TableRow([new TableCell('Juli 1995'), new TableCell('')]),
        ])]);

        self::assertStringNotContainsString('<thead>', $html);
        self::assertStringContainsString('<tbody><tr><th scope="row">11. Juni 1979</th><td>Versuchsweise Einführung</td></tr><tr><th scope="row">Juli 1995</th><td></td></tr></tbody>', $html);
    }

    public function testAnEmptyFirstCellIsNoRowHeader(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Total'), new TableCell('5’661’000', CellAlignment::Right)]),
            new TableRow([new TableCell(''), new TableCell('120’000', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString('<tr><td></td><td class="cell-right">120’000</td></tr>', $html);
    }

    public function testWritesTheLineBreaksOfACellAsBreaks(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell("Geltendes\nRecht"), new TableCell('Neue Regelung')], header: true),
            new TableRow([new TableCell('Massnahmen'), new TableCell("• a <neu>\n• b")]),
        ])]);

        self::assertStringContainsString('<th scope="col">Geltendes<br>Recht</th>', $html);
        self::assertStringContainsString('<td>• a &lt;neu&gt;<br>• b</td>', $html);
    }

    #[DataProvider('cellsOfRunningText')]
    public function testATableWhoseFirstColumnHoldsRunningTextHasNoRowHeaders(string $runningText): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Geltendes Recht'), new TableCell('Neue Regelung')], header: true),
            new TableRow([new TableCell('§ 1 Zweck'), new TableCell('§ 1 Zweck')]),
            new TableRow([new TableCell($runningText), new TableCell('unverändert')]),
        ])]);

        self::assertStringNotContainsString('scope="row"', $html);
        self::assertStringContainsString('<tr><td>§ 1 Zweck</td><td>§ 1 Zweck</td></tr>', $html);
        self::assertStringContainsString('<th scope="col">Geltendes Recht</th>', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function cellsOfRunningText(): array
    {
        return [
            'a list item' => ['• Die Resonanz war gering'],
            'a long sentence' => [str_repeat('Wort ', 16) . 'Ende.'],
            'a long text cut off before its end' => [str_repeat('Wort ', 27)],
        ];
    }

    #[DataProvider('rowLabels')]
    public function testALabelInTheFirstColumnStaysARowHeader(string $label): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell($label), new TableCell('2’000’000', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString('<th scope="row">', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rowLabels(): array
    {
        return [
            'a short sentence' => ['Total Sicherheit in 4 Jahren.'],
            'a label with a short list below it' => ["Berichte:\n• Jahresrechnung\n• Initiativen"],
            'a long label without a sentence end' => [str_repeat('Wort ', 24) . 'Kosten'],
        ];
    }

    public function testATableOfAmountsKeepsItsRowHeadersWhenOneCellOfItsFirstColumnIsRunningText(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Gerichte'), new TableCell('293.8', CellAlignment::Right), new TableCell('312.7', CellAlignment::Right)]),
            new TableRow([new TableCell(str_repeat('Wort ', 27)), new TableCell(''), new TableCell('Die Leitung wird verstärkt.')]),
        ])]);

        self::assertSame(2, substr_count($html, '<th scope="row">'));
    }

    #[DataProvider('amountsWithAUnit')]
    public function testATableOfAmountsWithAUnitKeepsItsRowHeaders(string $amount): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell(str_repeat('Wort ', 16) . 'Ende.'), new TableCell($amount), new TableCell($amount)]),
        ])]);

        self::assertStringContainsString('<th scope="row">', $html);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function amountsWithAUnit(): array
    {
        return [
            'francs' => ["10'000 CHF"],
            'millions of francs' => ['8.0 Mio. CHF'],
            'full-time equivalents' => ['+3.0 FTE'],
            'a second amount in parentheses' => ['18\'000 CHF (-0.1575 FTE)'],
            'several lines, one of them a dash' => ["• +5.1 FTE\n-0.9 FTE\n-"],
        ];
    }

    public function testACellThatNamesAnAmountAmongWordsIsNoAmount(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell(str_repeat('Wort ', 16) . 'Ende.'), new TableCell("• Total 6.0 Mio. CHF\nPartner: offen"), new TableCell("-\n-")]),
        ])]);

        self::assertStringNotContainsString('scope="row"', $html);
    }

    public function testNumbersTheTableRegionsOfADocument(): void
    {
        $table = TextBlock::table([new TableRow([new TableCell('Phase'), new TableCell('2026')])]);
        $html = $this->renderBlocks([$table, TextBlock::paragraph('Text.'), $table]);

        self::assertSame(1, substr_count($html, 'aria-label="Tabelle 1"'));
        self::assertSame(1, substr_count($html, 'aria-label="Tabelle 2"'));
    }

    public function testEscapesTheCellsAndLinksAddressesInThem(): void
    {
        $html = $this->renderBlocks([TextBlock::table([
            new TableRow([new TableCell('Anzug <b>neu</b>'), new TableCell('siehe 23.5123.01')]),
        ])]);

        self::assertStringContainsString('<th scope="row">Anzug &lt;b&gt;neu&lt;/b&gt;</th>', $html);
        self::assertStringContainsString('<td>siehe <a href="/read/23.5123.01">23.5123.01</a></td>', $html);
    }

    public function testHintsAtAFigureWithALinkToItsPageOfThePdf(): void
    {
        $html = $this->renderBlocks([TextBlock::paragraph('Text.'), TextBlock::figureHint(17, 1)]);

        self::assertStringContainsString('<a class="figure-placeholder" href="https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf#page=17">', $html);
        self::assertStringContainsString('<span class="figure-placeholder-text">Abbildung im PDF, Seite 17</span></a>', $html);
        self::assertStringNotContainsString('figure-note', $html, 'no longer a line of text with a link');
    }

    public function testTheLinkOfAFigureHintIsEscapedLikeTheLinkToThePdf(): void
    {
        foreach (['https://grosserrat.bs.ch/x.pdf"><script>alert(1)</script>', 'javascript:alert("x")'] as $pdfUrl) {
            $html = $this->renderBlocksWithPdfUrl([TextBlock::figureHint(17, 1)], $pdfUrl);

            self::assertStringNotContainsString('<script>alert', $html);
            self::assertStringContainsString('<a class="figure-placeholder" href="' . Html::escape($pdfUrl . '#page=17') . '">', $html);
        }
    }

    public function testHintsAtSeveralFiguresOfAPage(): void
    {
        $html = $this->renderBlocks([TextBlock::figureHint(19, 3)]);

        self::assertStringContainsString('>3 Abbildungen im PDF, Seite 19</span></a>', $html);
    }

    public function testHintsAtManyFiguresOfAPageWithoutTheirNumber(): void
    {
        self::assertStringContainsString('>12 Abbildungen im PDF, Seite 4</span></a>', $this->renderBlocks([TextBlock::figureHint(4, 12)]));
        self::assertStringContainsString('">Abbildungen im PDF, Seite 4</span></a>', $this->renderBlocks([TextBlock::figureHint(4, 13)]));
    }

    public function testAGraphicHintDoesNotBreakThePageAroundIt(): void
    {
        $html = $this->renderBlocks([TextBlock::paragraph('Davor.'), TextBlock::graphicHint(11, 1), TextBlock::paragraph('Danach.')]);

        self::assertStringContainsString('<p>Davor.</p>', $html);
        self::assertStringContainsString('<p>Danach.</p>', $html);
    }

    public function testAFigureHintEndsAListBeforeIt(): void
    {
        $html = $this->renderBlocks([TextBlock::listItem('•', 1, 'Punkt'), TextBlock::figureHint(2, 1)]);

        self::assertMatchesRegularExpression('~</ul><a class="figure-placeholder" ~', $html);
    }

    public function testThePlaceholderOfAFigureShowsAnIconThatScreenReadersSkip(): void
    {
        $html = $this->renderBlocks([TextBlock::figureHint(17, 2)]);

        self::assertMatchesRegularExpression('~<a class="figure-placeholder" href="[^"]+"><svg class="figure-placeholder-icon" viewBox="0 0 23.018 17.9906" aria-hidden="true" focusable="false">.+</svg><span class="figure-placeholder-text">~', $html);
        self::assertStringNotContainsString('fill=', $html, 'the colour comes from the stylesheet');
    }

    public function testHintsAtAGraphicWithALinkToItsPageOfThePdf(): void
    {
        $html = $this->renderBlocks([TextBlock::paragraph('Text.'), TextBlock::graphicHint(11, 1)]);

        self::assertStringContainsString('<a class="figure-placeholder" href="https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf#page=11">', $html);
        self::assertStringContainsString('<span class="figure-placeholder-text">Grafik im PDF, Seite 11</span></a>', $html);
    }

    public function testHintsAtSeveralGraphicsOfAPageAndAtManyWithoutTheirNumber(): void
    {
        self::assertStringContainsString('>2 Grafiken im PDF, Seite 31</span></a>', $this->renderBlocks([TextBlock::graphicHint(31, 2)]));
        self::assertStringContainsString('>12 Grafiken im PDF, Seite 4</span></a>', $this->renderBlocks([TextBlock::graphicHint(4, 12)]));
        self::assertStringContainsString('">Grafiken im PDF, Seite 4</span></a>', $this->renderBlocks([TextBlock::graphicHint(4, 13)]));
    }

    public function testThePlaceholderOfAGraphicShowsTheDiagramSymbolThatScreenReadersSkip(): void
    {
        $html = $this->renderBlocks([TextBlock::graphicHint(11, 1)]);

        self::assertMatchesRegularExpression('~<a class="figure-placeholder" href="[^"]+"><svg class="figure-placeholder-icon" viewBox="0 0 20.9875 23.1202" aria-hidden="true" focusable="false"><path d="M2.33292 8.20175L18.6546 8.20175[^"]+Z"/></svg><span class="figure-placeholder-text">Grafik im PDF~', $html);
        self::assertStringNotContainsString('viewBox="0 0 23.018 17.9906"', $html, 'not the picture symbol of the figures');
        self::assertStringNotContainsString('fill=', $html, 'the colour comes from the stylesheet');
    }

    public function testTheLinkOfAGraphicHintIsEscapedLikeTheLinkToThePdf(): void
    {
        $pdfUrl = 'https://grosserrat.bs.ch/x.pdf"><script>alert(1)</script>';

        $html = $this->renderBlocksWithPdfUrl([TextBlock::graphicHint(11, 1)], $pdfUrl);

        self::assertStringNotContainsString('<script>alert', $html);
        self::assertStringContainsString('<a class="figure-placeholder" href="' . Html::escape($pdfUrl . '#page=11') . '">', $html);
    }

    public function testAHintWithoutPdfAddressIsASpanWithTheSameContent(): void
    {
        $renderer = new HtmlRenderer(null, '');
        $withLink = $this->renderBlocks([TextBlock::figureHint(17, 2)]);
        $html = $renderer->renderDocument(new Document('Titel', [TextBlock::figureHint(17, 2)]));

        self::assertStringStartsWith('<span class="figure-placeholder">', $html);
        self::assertStringEndsWith('</span>', $html);
        self::assertStringNotContainsString('href', $html);
        self::assertStringNotContainsString('<a ', $html);
        self::assertSame(
            substr($withLink, strpos($withLink, '><') + 1, -strlen('</a>')),
            substr($html, strlen('<span class="figure-placeholder">'), -strlen('</span>')),
            'the inner markup is the one of the link',
        );
        self::assertStringContainsString('2 Abbildungen im PDF, Seite 17', $html);
    }

    public function testAGraphicHintWithoutPdfAddressIsASpanToo(): void
    {
        $html = (new HtmlRenderer(null, ''))->renderDocument(new Document('Titel', [TextBlock::graphicHint(3, 1)]));

        self::assertStringStartsWith('<span class="figure-placeholder">', $html);
        self::assertStringNotContainsString('href', $html);
    }

    public function testAQuotedParagraphAsLastBlockClosesTheBlockQuote(): void
    {
        $html = $this->renderBlocks([TextBlock::paragraph('Davor.'), TextBlock::paragraph('«Zitat»')->asQuote()]);

        self::assertSame('<p>Davor.</p><blockquote><p>«Zitat»</p></blockquote>', $html);
    }

    public function testAQuotedListItemAsLastBlockClosesTheBlockQuote(): void
    {
        $html = $this->renderBlocks([TextBlock::listItem('•', 1, 'Zitiert')->asQuote()]);

        self::assertStringStartsWith('<blockquote><ul class="list" role="list">', $html);
        self::assertStringEndsWith('</ul></blockquote>', $html);
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function pdfAddresses(): iterable
    {
        yield 'with a PDF address' => [self::PDF_URL];
        yield 'without a PDF address' => [null];
    }

    #[DataProvider('pdfAddresses')]
    public function testEveryClassHasThePrefixAndIdsHaveNone(?string $pdfUrl): void
    {
        $html = (new HtmlRenderer($pdfUrl, 'x-'))->renderDocument($this->buildDocumentWithEveryKindOfBlock());

        preg_match_all('~\bclass="([^"]*)"~', $html, $matches);
        $classes = [];
        foreach ($matches[1] as $value) {
            array_push($classes, ...explode(' ', $value));
        }

        self::assertNotSame([], $classes);
        foreach ($classes as $class) {
            self::assertStringStartsWith('x-', $class, 'class "' . $class . '"');
        }

        foreach (['list', 'list-marker', 'list-text', 'footnotes', 'footnote-list', 'fn-number', 'fn-text', 'fn-back', 'fn-ref', 'toc', 'toc-title', 'toc-entry', 'toc-number', 'toc-text', 'table-scroll', 'data-table', 'indent-1', 'cell-right', 'cell-bold', 'cell-italic', 'figure-placeholder', 'figure-placeholder-text', 'figure-placeholder-icon'] as $expected) {
            self::assertContains('x-' . $expected, $classes);
        }

        self::assertStringContainsString('id="fnref-1"', $html);
        self::assertStringContainsString('id="fn-1"', $html);
        self::assertStringContainsString('id="footnotes-title"', $html);
        self::assertStringContainsString('id="section-1"', $html);
        self::assertStringContainsString('href="#fn-1"', $html);
    }

    #[DataProvider('unsafeClassPrefixes')]
    public function testRefusesAClassPrefixThatIsNoSafeClassNamePart(string $prefix): void
    {
        $this->expectException(InvalidArgumentException::class);

        new HtmlRenderer(null, $prefix);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsafeClassPrefixes(): iterable
    {
        yield 'attribute injection' => ['x" onmouseover="alert(1)'];
        yield 'space' => ['a b'];
        yield 'starts with a digit' => ['1x-'];
        yield 'angle bracket' => ['x<'];
        yield 'quote' => ["x'"];
        yield 'newline at the end' => ["x\n"];
    }

    #[DataProvider('safeClassPrefixes')]
    public function testAcceptsASafeClassPrefix(string $prefix): void
    {
        self::assertInstanceOf(Renderer::class, new HtmlRenderer(null, $prefix));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function safeClassPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'default' => ['pdf-'];
        yield 'underscore and digits' => ['_doc2-'];
    }

    public function testAnEmptyPdfAddressCountsAsNone(): void
    {
        $html = (new HtmlRenderer('', ''))->renderDocument(new Document('Titel', [TextBlock::figureHint(17, 1)]));

        self::assertStringStartsWith('<span class="figure-placeholder">', $html);
        self::assertStringNotContainsString('href', $html);
    }

    public function testTheDefaultPrefixIsPdfDash(): void
    {
        $html = (new HtmlRenderer())->renderDocument(new Document(null, [TextBlock::listItem('•', 1, 'Punkt')]));

        self::assertStringContainsString('class="pdf-list"', $html);
    }

    public function testRenderingTwiceGivesTheSameHtml(): void
    {
        $renderer = $this->buildRenderer();
        $document = Spans::document('Titel', [
            TextBlock::paragraph('Text' . FootnoteMarker::encode(1)),
            TextBlock::paragraph('Noch einmal' . FootnoteMarker::encode(1)),
            TextBlock::footnote(1, '1', 'Quelle.'),
        ]);

        $first = $renderer->renderDocument($document);

        self::assertSame($first, $renderer->renderDocument($document));
        self::assertSame(1, substr_count($first, 'id="fnref-1"'));
    }

    public function testTheFirstMarkerOfAFootnoteCarriesTheAnchorInEveryRender(): void
    {
        $renderer = $this->buildRenderer();
        $other = Spans::document('Anderes', [TextBlock::paragraph('Hier' . FootnoteMarker::encode(2)), TextBlock::footnote(2, '2', 'Zwei.')]);
        $document = Spans::document('Titel', [TextBlock::paragraph('Text' . FootnoteMarker::encode(1)), TextBlock::footnote(1, '1', 'Eins.')]);

        $renderer->renderDocument($other);

        self::assertStringContainsString('id="fnref-1"', $renderer->renderDocument($document));
    }

    private function buildDocumentWithEveryKindOfBlock(): Document
    {
        return Spans::document('Titel', [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('1. Begehren', 1, 'section-1'), new TocEntry('Anhang', 1, null)]),
            TextBlock::heading('1. Begehren', 1, 'section-1'),
            TextBlock::paragraph('Ein Absatz' . FootnoteMarker::encode(1) . ' mit www.bs.ch.'),
            TextBlock::paragraph('«Zitat»')->asQuote(),
            TextBlock::listItem('•', 1, 'Punkt'),
            TextBlock::listItem('1.', 2, 'Unterpunkt'),
            TextBlock::table([
                new TableRow([new TableCell('Kopf', bold: true), new TableCell('Franken', CellAlignment::Right, bold: true)], header: true),
                new TableRow([new TableCell('Hardware', indent: 1), new TableCell('1’533’000', CellAlignment::Right)]),
                new TableRow([new TableCell('Total', italic: true), new TableCell('3’743’000', CellAlignment::Right, italic: true)]),
            ]),
            TextBlock::figureHint(2, 1),
            TextBlock::graphicHint(3, 2),
            TextBlock::footnote(1, '1', 'Eine Quelle.'),
        ]);
    }

    /**
     * @param list<TextBlock> $blocks
     */
    private function renderBlocksWithPdfUrl(array $blocks, string $pdfUrl): string
    {
        return (new HtmlRenderer($pdfUrl, ''))->renderDocument(Spans::document('Titel', $blocks));
    }

    private function render(Document $document): string
    {
        return $this->buildRenderer()->renderDocument((new TableSemantics())->document((new InlineSpanBuilder(Spans::documentNumbers()))->document($document)));
    }

    private function buildRenderer(): HtmlRenderer
    {
        return new HtmlRenderer(self::PDF_URL, '');
    }

    private function renderTableOfContentsEntry(TocEntry $entry): string
    {
        return $this->render(new Document('Titel', [TextBlock::tableOfContents('Inhalt', [$entry])]));
    }

    /**
     * @param list<TextBlock> $blocks
     */
    public function testAHeadingWithoutTextIsNotWrittenAndCountsForNoLevel(): void
    {
        $html = $this->renderBlocks([
            TextBlock::heading('A', 1, null),
            TextBlock::heading("  \n ", 2, 'leer'),
            TextBlock::heading('B', 3, null),
        ]);

        self::assertSame('<h2>A</h2><h3>B</h3>', $html);
    }

    public function testAFootnoteBetweenBlocksSplitsNeitherAListNorAQuote(): void
    {
        $html = $this->renderBlocks([
            TextBlock::listItem('1.', 1, 'a'),
            TextBlock::footnote(1, '1', 'n1'),
            TextBlock::listItem('2.', 1, 'b'),
            TextBlock::paragraph('Zitat A')->asQuote(),
            TextBlock::footnote(2, '2', 'n2'),
            TextBlock::paragraph('Zitat B')->asQuote(),
        ]);

        self::assertSame(1, substr_count($html, '<ol class="list"'));
        self::assertSame(1, substr_count($html, '<blockquote>'));
        self::assertStringContainsString('<p>Zitat A</p><p>Zitat B</p></blockquote>', $html);
    }

    public function testAPageMarkIsAnAnchorBeforeTheFirstBlockOfAPrintedPage(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Eins.')->onPage(1, '1'),
            TextBlock::paragraph('Zwei.')->onPage(1, '1'),
            TextBlock::listItem('•', 1, 'Punkt')->onPage(2, '2'),
            TextBlock::footnote(1, '1', 'Note')->onPage(3, '3'),
            TextBlock::paragraph('Siehe Seite 2.', [new InlineSpan(6, 13, InlineSpanKind::Page, '2')])->onPage(2, '2'),
        ]);

        $html = (new HtmlRenderer())->renderDocument($document);

        self::assertStringStartsWith('<a id="p-1"></a><p>Eins.</p><p>Zwei.</p><a id="p-2"></a><ul', $html);
        self::assertSame(2, substr_count($html, '<a id="p-'));
        self::assertStringContainsString('<p>Siehe <a href="#p-2">Seite 2</a>.</p>', $html);
    }

    private function renderBlocks(array $blocks): string
    {
        return $this->render(new Document('Titel', $blocks));
    }

    public function testTheRowHeaderColumnComesFromTheModel(): void
    {
        $rows = [new TableRow([new TableCell('A'), new TableCell('B')])];
        $second = $this->renderDocumentOf(TextBlock::table($rows)->withTableSemantics(1, [], $rows));
        $none = $this->renderDocumentOf(TextBlock::table($rows)->withTableSemantics(null, [], $rows));

        self::assertStringContainsString('<tr><td>A</td><th scope="row">B</th></tr>', $second);
        self::assertStringNotContainsString('scope="row"', $none);
    }

    public function testAHeaderCellWithAColspanSpansItsColumnsAndTheCoveredCellIsNotWritten(): void
    {
        $rows = [
            new TableRow([new TableCell(''), new TableCell('Rechnung', colspan: 2), new TableCell(''), new TableCell('Budget')], header: true),
            new TableRow([new TableCell('Ertrag'), new TableCell('1', CellAlignment::Right), new TableCell('2', CellAlignment::Right), new TableCell('3', CellAlignment::Right)]),
        ];
        $html = $this->renderDocumentOf(TextBlock::table($rows)->withTableSemantics(0, [], $rows));

        self::assertStringContainsString('<thead><tr><th scope="col"></th><th scope="colgroup" colspan="2">Rechnung</th><th scope="col">Budget</th></tr></thead>', $html);
        self::assertStringContainsString('<tbody><tr><th scope="row">Ertrag</th>', $html);
    }

    public function testARowspanInTheBodyIsWrittenAndTheCellsItCoversAreLeftOut(): void
    {
        $rows = [
            new TableRow([new TableCell('Phase', rowspan: 2), new TableCell('Januar')]),
            new TableRow([new TableCell(''), new TableCell('Februar')]),
            new TableRow([new TableCell('Ende'), new TableCell('März')]),
        ];
        $withRowHeaders = $this->renderDocumentOf(TextBlock::table($rows)->withTableSemantics(0, [], $rows));
        $withoutRowHeaders = $this->renderDocumentOf(TextBlock::table($rows));

        self::assertStringContainsString('<tbody><tr><th scope="row" rowspan="2">Phase</th><td>Januar</td></tr><tr><td>Februar</td></tr><tr><th scope="row">Ende</th><td>März</td></tr></tbody>', $withRowHeaders);
        self::assertStringContainsString('<tbody><tr><td rowspan="2">Phase</td><td>Januar</td></tr><tr><td>Februar</td></tr><tr><td>Ende</td><td>März</td></tr></tbody>', $withoutRowHeaders);
    }

    public function testABodyCellThatSpansRowsAndColumnsLeavesOutItsWholeRectangle(): void
    {
        $html = $this->renderDocumentOf(TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('Block', colspan: 2, rowspan: 2), new TableCell('')]),
            new TableRow([new TableCell('B'), new TableCell(''), new TableCell('')]),
        ]));

        self::assertStringContainsString('<tbody><tr><td>A</td><td colspan="2" rowspan="2">Block</td></tr><tr><td>B</td></tr></tbody>', $html);
    }

    public function testARowHeaderOverSeveralColumnsKeepsItsColspan(): void
    {
        $rows = [new TableRow([new TableCell('Abschnitt', colspan: 2), new TableCell('')])];
        $html = $this->renderDocumentOf(TextBlock::table($rows)->withTableSemantics(0, [], $rows));

        self::assertStringContainsString('<tr><th scope="row" colspan="2">Abschnitt</th></tr>', $html);
    }

    public function testHeaderCellsAreWrittenWithTheirRowspans(): void
    {
        $html = $this->renderDocumentOf(TextBlock::table([
            new TableRow([new TableCell('Ansatz', rowspan: 2), new TableCell('Ausblick', colspan: 2), new TableCell('')], header: true),
            new TableRow([new TableCell(''), new TableCell('2028'), new TableCell('2029')], header: true),
            new TableRow([new TableCell('Miete'), new TableCell('1'), new TableCell('2')]),
        ]));

        self::assertStringContainsString(
            '<thead><tr><th scope="col" rowspan="2">Ansatz</th><th scope="colgroup" colspan="2">Ausblick</th></tr><tr><th scope="col">2028</th><th scope="col">2029</th></tr></thead>',
            $html,
        );
    }

    public function testARowspanEndsWithTheHeaderBecauseHtmlCutsItThere(): void
    {
        $html = $this->renderDocumentOf(TextBlock::table([
            new TableRow([new TableCell('Ansatz', rowspan: 2), new TableCell('2028')], header: true),
            new TableRow([new TableCell(''), new TableCell('1')]),
        ]));

        self::assertStringContainsString('<thead><tr><th scope="col">Ansatz</th><th scope="col">2028</th></tr></thead><tbody><tr><td></td><td>1</td></tr></tbody>', $html);
    }

    private function renderDocumentOf(TextBlock $block): string
    {
        return $this->buildRenderer()->renderDocument(new Document('Titel', [$block]));
    }

    public function testACellWithOnlyAFootnoteMarkerKeepsIt(): void
    {
        $marker = new \PdfReader\Document\InlineSpan(0, 0, \PdfReader\Document\InlineSpanKind::Footnote, '1');
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell('Total'), new TableCell('', spans: [$marker])])]),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertStringContainsString(
            '<td><sup><a class="pdf-fn-ref" id="fnref-1" href="#fn-1" aria-label="Fussnote 1">1</a></sup></td>',
            (new HtmlRenderer())->renderDocument($document),
        );
    }

    public function testACustomBlockIsWrittenAsAParagraphAndBreaksAList(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'Eins')->onPage(1, '1'),
            TextBlock::custom('protocol-header', 'Sitzung <5>', meta: ['role' => 'motion'])->onPage(2, '2'),
            TextBlock::listItem('•', 1, 'Zwei')->onPage(2, '2'),
        ]);

        $html = (new HtmlRenderer())->renderDocument($document);

        self::assertSame(2, substr_count($html, '<ul'));
        self::assertStringContainsString('<a id="p-2"></a><p>Sitzung &lt;5&gt;</p>', $html);
        self::assertStringNotContainsString('protocol-header', $html);
        self::assertStringNotContainsString('motion', $html);
    }

    public function testAMarginNoteIsAnAsideWithItsSpansAndAnchor(): void
    {
        $document = new Document(null, [
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'Siehe www.bs.ch & mehr', [new InlineSpan(6, 15, InlineSpanKind::Url, 'https://www.bs.ch')])->onPage(3, '3'),
            TextBlock::paragraph('Text'),
        ]);

        $html = (new HtmlRenderer())->renderDocument($document);

        self::assertStringContainsString('<a id="p-3"></a><aside class="margin-note">Siehe <a href="https://www.bs.ch"', $html);
        self::assertStringContainsString('&amp; mehr</aside>', $html);
    }
}
