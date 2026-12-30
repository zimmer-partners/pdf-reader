<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\Labels;
use PdfReader\Render\PlainTextRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Tests\Support\Spans;
use PHPUnit\Framework\TestCase;

final class PlainTextRendererTest extends TestCase
{
    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, new PlainTextRenderer());
    }

    public function testADocumentWithoutAnythingToWriteGivesNoText(): void
    {
        self::assertSame('', $this->render(new Document(null, [])));
        self::assertSame('', $this->render(new Document('  ', [TextBlock::heading('  ', 1, null)])));
    }

    public function testWritesTheTitleAndAHeadingAndParagraphsSeparatedByBlankLines(): void
    {
        $document = new Document('Der Titel', [
            TextBlock::heading('Begründung', 1, 'a'),
            TextBlock::paragraph('Ein Absatz.'),
            TextBlock::heading('Einzelheiten', 2, null),
            TextBlock::paragraph('Noch einer.'),
        ]);

        self::assertSame("Der Titel\n=========\n\nBegründung\n----------\n\nEin Absatz.\n\nEinzelheiten\n\nNoch einer.\n", $this->render($document));
    }

    public function testAHeadingNeverSkipsALevel(): void
    {
        $document = new Document(null, [TextBlock::heading('Tief', 3, null), TextBlock::heading('Noch tiefer', 4, null)]);

        self::assertSame("Tief\n----\n\nNoch tiefer\n", $this->render($document));
    }

    public function testALinkIsItsTextAndAFootnoteMarkerIsItsPrintedLabel(): void
    {
        $document = Spans::document(null, [
            TextBlock::paragraph('Siehe 23.5123.01 und https://example.org/a' . FootnoteMarker::encode(1) . ' sowie' . FootnoteMarker::encode(9) . '.'),
            TextBlock::footnote(1, '1)', 'Eine Quelle.'),
        ]);

        self::assertSame("Siehe 23.5123.01 und https://example.org/a[1)] sowie9.\n\nFussnoten\n---------\n\n[1)] Eine Quelle.\n", $this->render($document));
    }

    public function testListItemsKeepTheirMarkersAndNestByLevel(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, "Erster Punkt\nauf zwei Zeilen"),
            TextBlock::listItem('a)', 2, 'Unterpunkt'),
            TextBlock::listItem('•', 1, 'Zweiter Punkt'),
        ]);

        self::assertSame("• Erster Punkt\n  auf zwei Zeilen\n  a) Unterpunkt\n• Zweiter Punkt\n", $this->render($document));
    }

    public function testATableIsRowsOfAlignedColumnsWithALineUnderTheHeader(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Posten'), new TableCell('Betrag', CellAlignment::Right)], true),
            new TableRow([new TableCell('Miete'), new TableCell('1 200', CellAlignment::Right)]),
            new TableRow([new TableCell("Strom\nund Wasser"), new TableCell('85', CellAlignment::Right)]),
        ])]);

        self::assertSame(
            "Posten              Betrag\n--------------------------\nMiete                1 200\nStrom / und Wasser      85\n",
            $this->render($document),
        );
    }

    public function testASpanningHeaderCellCoversTheColumnsAfterIt(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell(''), new TableCell('Ausblick', colspan: 2), new TableCell('')], true),
            new TableRow([new TableCell('A'), new TableCell('1', CellAlignment::Right), new TableCell('2', CellAlignment::Right)]),
        ])]);

        self::assertSame("   Ausblick\n-----------\nA  1      2\n", $this->render($document));
    }

    public function testASpanningBodyCellWidensTheLastColumnItCovers(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('1'), new TableCell('x')]),
            new TableRow([new TableCell('Abschnitt', colspan: 2), new TableCell(''), new TableCell('y')]),
        ])]);

        self::assertSame("A  1       x\nAbschnitt  y\n", $this->render($document));
    }

    public function testACellOverSeveralRowsStandsInItsFirstRow(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Ansatz', rowspan: 2), new TableCell('Jahr')], true),
            new TableRow([new TableCell(''), new TableCell('2028')], true),
            new TableRow([new TableCell('Phase', rowspan: 2), new TableCell('a')]),
            new TableRow([new TableCell(''), new TableCell('b')]),
        ])]);

        self::assertSame("Ansatz  Jahr\n        2028\n------------\nPhase   a\n        b\n", $this->render($document));
    }

    public function testTheTableOfContentsIsItsTitleAndOneIndentedLinePerEntry(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('Inhalt', [new TocEntry('1. Begehren', 1, 'a'), new TocEntry('1.1 Grund', 2, null), new TocEntry('2. Bericht', 1, null)])]);

        self::assertSame("Inhalt\n1. Begehren\n  1.1 Grund\n2. Bericht\n", $this->render($document));
    }

    public function testAHintNamesThePageAndWithAnAddressItsLink(): void
    {
        $document = new Document(null, [TextBlock::figureHint(17, 3)]);

        self::assertSame("[3 Abbildungen im PDF, Seite 17]\n", $this->render($document));
        self::assertSame("[3 Figures in PDF, page 17] [https://example.org/a.pdf#page=17]\n", (new PlainTextRenderer('https://example.org/a.pdf', Labels::english()))->renderDocument($document));
    }

    public function testAQuotedBlockIsIndentedAndAMarginNoteIsAParagraph(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Ein Zitat.')->asQuote(),
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'Randnotiz'),
        ]);

        self::assertSame("    Ein Zitat.\n\nRandnotiz\n", $this->render($document));
    }

    public function testEveryRowOfAQuotedTableIsIndentedWithTheQuoteAroundIt(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Angaben:')->asQuote(),
            TextBlock::table([
                new TableRow([new TableCell('Name'), new TableCell('Adresse')], true),
                new TableRow([new TableCell('Amt'), new TableCell("Postfach\nBasel")]),
            ])->asQuote(),
            TextBlock::paragraph('Leoni Bolz»')->asQuote(),
        ]);

        self::assertSame("    Angaben:\n\n    Name  Adresse\n    ----------------------\n    Amt   Postfach / Basel\n\n    Leoni Bolz»\n", $this->render($document));
    }

    public function testFootnotesComeAtTheEndAndTheirLinesStandUnderTheText(): void
    {
        $document = new Document(null, [TextBlock::footnote(1, '1', "Erste Zeile\nzweite Zeile"), TextBlock::paragraph('Text.')]);

        self::assertSame("Text.\n\nFussnoten\n---------\n\n[1] Erste Zeile\n    zweite Zeile\n", $this->render($document));
    }

    public function testTheColumnsAlignByDisplayWidthNotByCodePoints(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell("Cafe\u{0301}"), new TableCell('1', CellAlignment::Right)]),
            new TableRow([new TableCell("Tab\tz"), new TableCell('22', CellAlignment::Right)]),
            new TableRow([new TableCell('Café'), new TableCell('333', CellAlignment::Right)]),
        ])]);

        self::assertSame("Café     1\nTab z   22\nCafé   333\n", str_replace("e\u{0301}", 'é', $this->render($document)));
    }

    public function testUnderlinesAreAsWideAsTheTextOnTheScreen(): void
    {
        $document = new Document('日本語', [TextBlock::heading("Cafe\u{0301}", 1, null)]);

        self::assertSame("日本語\n======\n\nCafe\u{0301}\n----\n", $this->render($document));
    }

    public function testTheLineUnderTheHeaderIsAsWideAsTheTableEvenWhenTheLastHeaderCellsAreEmpty(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Posten'), new TableCell('')], true),
            new TableRow([new TableCell('Miete'), new TableCell('1 200', CellAlignment::Right)]),
        ])]);

        self::assertSame("Posten\n-------------\nMiete   1 200\n", $this->render($document));
    }

    public function testAnEmptyLineInAQuotedListItemAndInAFootnoteHasNoTrailingSpaces(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, "x\n\ny")->asQuote(),
            TextBlock::footnote(1, '1', "a\n\nb"),
        ]);

        self::assertSame("    • x\n\n      y\n\nFussnoten\n---------\n\n[1] a\n\n    b\n", $this->render($document));
    }

    public function testWritesNoMarkupOfAnyFormat(): void
    {
        $document = Spans::document('T', [TextBlock::paragraph('Ein <b>Wort</b> & *Stern* mit [Klammern](x) und _Strich_.')]);

        self::assertSame("T\n=\n\nEin <b>Wort</b> & *Stern* mit [Klammern](x) und _Strich_.\n", $this->render($document));
    }

    private function render(Document $document): string
    {
        return (new PlainTextRenderer())->renderDocument($document);
    }
}
