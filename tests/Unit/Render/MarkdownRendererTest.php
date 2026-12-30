<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\InlineSpan;
use PdfReader\Document\InlineSpanKind;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\MarkdownRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Structure\InlineSpanBuilder;
use PdfReader\Tests\Support\Spans;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    private const PDF_URL = 'https://grosserrat.bs.ch/dokumente/100404/000000404291.pdf';

    public function testIsAnOutputPlugin(): void
    {
        self::assertInstanceOf(Renderer::class, new MarkdownRenderer());
    }

    public function testAnEmptyDocumentRendersNothing(): void
    {
        self::assertSame('', $this->render(new Document(null, [])));
    }

    public function testWritesHeadingsAndParagraphsWithoutTheTitle(): void
    {
        $document = new Document('Titel', [TextBlock::heading('Begründung', 1, 'a'), TextBlock::paragraph('Ein Absatz.')]);

        self::assertSame("# Begründung\n\nEin Absatz.\n", $this->render($document));
    }

    public function testHeadingLevelsDoNotSkipALevel(): void
    {
        $document = new Document(null, [
            TextBlock::heading('1. Begehren', 1, null),
            TextBlock::heading('2.1.1 Zahlen', 3, null),
            TextBlock::heading('Tief', 4, null),
        ]);

        self::assertSame("# 1. Begehren\n\n## 2.1.1 Zahlen\n\n### Tief\n", $this->render($document));
    }

    public function testAHeadingStaysOneEscapedLine(): void
    {
        $document = new Document(null, [TextBlock::heading("Zahlen *und*\n  Fakten", 1, null)]);

        self::assertSame("# Zahlen \\*und\\* Fakten\n", $this->render($document));
    }

    public function testEscapesParagraphsAndWritesLinks(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Siehe https://www.bs.ch und a*b')]);

        self::assertSame("Siehe [https://www.bs.ch](<https://www.bs.ch>) und a\\*b\n", $this->render($document));
    }

    public function testWritesProjectReferencesFromTheConventions(): void
    {
        $renderer = new MarkdownRenderer();
        $document = Spans::document(null, [TextBlock::paragraph('Siehe 23.5123.01.')]);

        self::assertSame("Siehe [23.5123.01](</read/23.5123.01>).\n", $renderer->renderDocument($document));
    }

    public function testWritesTheLinksAndMarkersOfAMultiLineCellFromItsSpans(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell("\n  www.bs.ch  \r\n  Zeile\u{A0}2 23.5123.01\n\n")]),
        ])]);

        self::assertStringContainsString('[www.bs.ch](<https://www.bs.ch>)<br>Zeile', $this->renderSpanned($document));
        self::assertStringContainsString('[23.5123.01](</read/23.5123.01>)', $this->renderSpanned($document));
    }

    public function testAMarkerAfterTheSpaceAtTheEndOfACellKeepsTheSpace(): void
    {
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell('Klima' . FootnoteMarker::encode(2) . ', ' . FootnoteMarker::encode(3) . "\n" . FootnoteMarker::encode(4) . ' Rest')])]),
            TextBlock::footnote(2, '2', 'A'),
            TextBlock::footnote(3, '3', 'B'),
            TextBlock::footnote(4, '4', 'C'),
        ]);

        self::assertStringContainsString('| Klima[^2], [^3]<br>[^4] Rest |', $this->renderSpanned($document));
    }

    private function renderSpanned(Document $document): string
    {
        return (new MarkdownRenderer())->renderDocument(Spans::document(null, $document->blocks));
    }

    public function testARenderedParagraphNeverStartsAList(): void
    {
        $document = new Document(null, [TextBlock::paragraph('1. Ob die Frage')]);

        self::assertSame("1\\. Ob die Frage\n", $this->render($document));
    }

    public function testConsecutiveQuotedBlocksAreOneBlockQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Frage')->asQuote(),
            TextBlock::paragraph('Zweite')->asQuote(),
            TextBlock::paragraph('Antwort'),
        ]);

        self::assertSame("> Frage\n>\n> Zweite\n\nAntwort\n", $this->render($document));
    }

    public function testAQuoteAtTheEndOfTheDocumentIsClosedToo(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text'), TextBlock::paragraph('Zitat')->asQuote()]);

        self::assertSame("Text\n\n> Zitat\n", $this->render($document));
    }

    public function testFootnotesBecomeReferencesAndDefinitionsAtTheEnd(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Text' . FootnoteMarker::encode(1) . ' und mehr' . FootnoteMarker::encode(2) . '.'),
            TextBlock::footnote(1, '1', 'Quelle: Marti.'),
            TextBlock::paragraph('Noch ein Absatz.'),
            TextBlock::footnote(2, '1', 'Siehe https://www.bs.ch.'),
        ]);

        self::assertSame(
            "Text[^1] und mehr[^2].\n\nNoch ein Absatz.\n\n[^1]: Quelle: Marti.\n[^2]: Siehe [https://www.bs.ch](<https://www.bs.ch>).\n",
            $this->render($document),
        );
    }

    public function testAFootnoteDoesNotInterruptAQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Eins')->asQuote(),
            TextBlock::footnote(1, '1', 'Note'),
            TextBlock::paragraph('Zwei')->asQuote(),
        ]);

        self::assertSame("> Eins\n>\n> Zwei\n\n[^1]: Note\n", $this->render($document));
    }

    public function testAMarkerWithoutFootnoteStaysItsNumberAndAFootnoteWithoutMarkerIsStillWritten(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Text' . FootnoteMarker::encode(5)), TextBlock::footnote(1, '1', 'Lose Note')]);

        self::assertSame("Text5\n\n[^1]: Lose Note\n", $this->render($document));
    }

    public function testOfTwoFootnotesWithTheSameNumberTheFirstWins(): void
    {
        $document = new Document(null, [TextBlock::footnote(1, '1', 'Erste'), TextBlock::footnote(1, '1', 'Zweite')]);

        self::assertSame("[^1]: Erste\n", $this->render($document));
    }

    public function testWritesHintsAsItalicLines(): void
    {
        $document = new Document(null, [TextBlock::figureHint(17, 1), TextBlock::graphicHint(31, 3), TextBlock::graphicHint(32, 40)]);

        self::assertSame("*Abbildung im PDF, Seite 17*\n\n*3 Grafiken im PDF, Seite 31*\n\n*Grafiken im PDF, Seite 32*\n", $this->render($document));
    }

    public function testHintsLinkToThePageOfThePdfWhenThereIsAnAddress(): void
    {
        $renderer = new MarkdownRenderer(pdfUrl: self::PDF_URL);
        $document = new Document(null, [TextBlock::figureHint(17, 1)]);

        self::assertSame('[*Abbildung im PDF, Seite 17*](<' . self::PDF_URL . "#page=17>)\n", $renderer->renderDocument($document));
    }

    public function testAnEmptyPdfAddressCountsAsNone(): void
    {
        $renderer = new MarkdownRenderer(pdfUrl: '');

        self::assertSame("*Abbildung im PDF, Seite 2*\n", $renderer->renderDocument(new Document(null, [TextBlock::figureHint(2, 1)])));
    }

    public function testWritesBulletsAndNestedBullets(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'eins'),
            TextBlock::listItem('•', 1, 'zwei'),
            TextBlock::listItem('•', 2, 'zwei a'),
            TextBlock::listItem('•', 1, 'drei'),
        ]);

        self::assertSame("- eins\n- zwei\n  - zwei a\n- drei\n", $this->render($document));
    }

    public function testWritesNumberedItemsWithTheirNumberAndIndentsASublistByTheMarkerWidth(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('1.', 1, 'erste'),
            TextBlock::listItem('2)', 1, 'zweite'),
            TextBlock::listItem('•', 2, 'unter'),
        ]);

        self::assertSame("1. erste\n2) zweite\n   - unter\n", $this->render($document));
    }

    public function testALetterMarkerStaysInTheTextOfABullet(): void
    {
        $document = new Document(null, [TextBlock::listItem('a)', 1, 'x'), TextBlock::listItem('b.', 1, 'y')]);

        self::assertSame("- a) x\n- b. y\n", $this->render($document));
    }

    public function testAnEmptyLineInAListItemStaysIndentedAndOneInAFootnoteStaysEmpty(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, "x\n\ny"),
            TextBlock::footnote(1, '1', "a\n\nb"),
        ]);

        self::assertSame("- x\n  \n  y\n\n[^1]: a\n\n    b\n", $this->render($document));
    }

    public function testAJumpOfSeveralLevelsOpensOneSublist(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a'), TextBlock::listItem('•', 4, 'b'), TextBlock::listItem('•', 2, 'c')]);

        self::assertSame("- a\n  - b\n  - c\n", $this->render($document));
    }

    public function testAShallowerItemClosesTheListsBelowItsLevel(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'a'),
            TextBlock::listItem('•', 2, 'b'),
            TextBlock::listItem('•', 3, 'c'),
            TextBlock::listItem('•', 1, 'd'),
        ]);

        self::assertSame("- a\n  - b\n    - c\n- d\n", $this->render($document));
    }

    public function testAListIsSeparatedFromTheParagraphsAroundItByBlankLines(): void
    {
        $document = new Document(null, [TextBlock::paragraph('Intro:'), TextBlock::listItem('•', 1, 'eins'), TextBlock::paragraph('Schluss.')]);

        self::assertSame("Intro:\n\n- eins\n\nSchluss.\n", $this->render($document));
    }

    public function testAQuotedListIsPartOfTheBlockQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Frage:')->asQuote(),
            TextBlock::listItem('•', 1, 'eins')->asQuote(),
            TextBlock::listItem('•', 1, 'zwei')->asQuote(),
        ]);

        self::assertSame("> Frage:\n>\n> - eins\n> - zwei\n", $this->render($document));
    }

    public function testAQuotedTableIsPartOfTheBlockQuote(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Angaben:')->asQuote(),
            TextBlock::table([new TableRow([new TableCell('Name'), new TableCell('Adresse')], true), new TableRow([new TableCell('Amt'), new TableCell('Platz 1')])])->asQuote(),
            TextBlock::paragraph('Leoni Bolz»')->asQuote(),
        ]);

        self::assertMatchesRegularExpression('~^> Angaben:\n>\n> \| Name +\| Adresse +\|\n> \| -+ +\| -+ +\|\n> \| Amt +\| Platz 1 +\|\n>\n> Leoni Bolz»\n$~D', $this->render($document));
    }

    public function testAQuotedAndAnUnquotedListAreTwoLists(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a')->asQuote(), TextBlock::listItem('•', 1, 'b')]);

        self::assertSame("> - a\n\n- b\n", $this->render($document));
    }

    public function testAFootnoteBetweenListItemsDoesNotSplitTheList(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a'), TextBlock::footnote(1, '1', 'Note'), TextBlock::listItem('•', 1, 'b')]);

        self::assertSame("- a\n- b\n\n[^1]: Note\n", $this->render($document));
    }

    public function testTheTextOfAnItemIsEscapedAndLinked(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'Mehr unter www.bs.ch und 1. Frage*')]);

        self::assertSame("- Mehr unter [www.bs.ch](<https://www.bs.ch>) und 1. Frage\\*\n", $this->render($document));
    }

    public function testAnItemOfSeveralLinesKeepsItsContinuationInsideTheItem(): void
    {
        $document = new Document(null, [TextBlock::listItem('1.', 1, "erste\nzweite Zeile")]);

        self::assertSame("1. erste\n   zweite Zeile\n", $this->render($document));
    }

    public function testWritesTheTableOfContentsAsALinkedNestedList(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhaltsverzeichnis', [
                new TocEntry('1. Begehren', 1, 'section-1'),
                new TocEntry('1.1 Grund', 2, 'section-1-1'),
                new TocEntry('2. Ohne Anker', 1, null),
            ]),
            TextBlock::heading('1. Begehren', 1, 'section-1'),
            TextBlock::heading('1.1 Grund', 2, 'section-1-1'),
        ]);

        self::assertSame(
            "**Inhaltsverzeichnis**\n\n- [1. Begehren](#1-begehren)\n  - [1.1 Grund](#11-grund)\n- 2\\. Ohne Anker\n\n# 1. Begehren\n\n## 1.1 Grund\n",
            $this->render($document),
        );
    }

    public function testRepeatedHeadingsGetTheAnchorsGitHubGivesThem(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('Ziele', 1, 'a'), new TocEntry('Ziele', 1, 'b')]),
            TextBlock::heading('Ziele', 1, 'a'),
            TextBlock::heading('Ziele', 1, 'b'),
        ]);

        self::assertStringContainsString("- [Ziele](#ziele)\n- [Ziele](#ziele-1)\n", $this->render($document));
    }

    public function testAnEntryWhoseAnchorHasNoHeadingStaysPlain(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('Inhalt', [new TocEntry('Verloren', 1, 'missing')])]);

        self::assertSame("**Inhalt**\n\n- Verloren\n", $this->render($document));
    }

    public function testAHeadingWithoutAnAnchorStillCountsForTheRepeatedAnchors(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('Inhalt', [new TocEntry('Ziele', 1, 'b')]),
            TextBlock::heading('Ziele', 1, null),
            TextBlock::heading('Ziele', 1, 'b'),
        ]);

        self::assertStringContainsString("- [Ziele](#ziele-1)\n", $this->render($document));
    }

    public function testATableOfContentsWithoutTitleWritesOnlyTheList(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('', [new TocEntry('Eins', 1, null)])]);

        self::assertSame("- Eins\n", $this->render($document));
    }

    public function testASkippedLevelOfTheTableOfContentsOpensOneSublist(): void
    {
        $document = new Document(null, [TextBlock::tableOfContents('', [
            new TocEntry('A', 1, null),
            new TocEntry('B', 3, null),
            new TocEntry('C', 2, null),
            new TocEntry('D', 1, null),
        ])]);

        self::assertSame("- A\n  - B\n  - C\n- D\n", $this->render($document));
    }

    public function testWritesATableWithItsHeaderRow(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Kennzahl'), new TableCell('Wert')], header: true),
            new TableRow([new TableCell('Umsatz'), new TableCell('12', CellAlignment::Right)]),
            new TableRow([new TableCell('Gewinn'), new TableCell('3', CellAlignment::Right)]),
        ])]);

        self::assertSame("| Kennzahl | Wert |\n| --- | ---: |\n| Umsatz | 12 |\n| Gewinn | 3 |\n", $this->render($document));
    }

    public function testATableWithoutHeaderRowGetsAnEmptyOne(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('a'), new TableCell('b')])])]);

        self::assertSame("|   |   |\n| --- | --- |\n| a | b |\n", $this->render($document));
    }

    public function testATableWithOnlyAHeaderRowTakesTheAlignmentFromIt(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('Name'), new TableCell('Betrag', CellAlignment::Right)], header: true)])]);

        self::assertSame("| Name | Betrag |\n| --- | ---: |\n", $this->render($document));
    }

    public function testTheAlignmentOfAColumnIsThatOfItsFirstFilledBodyCell(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('B')], header: true),
            new TableRow([new TableCell('x'), new TableCell('')]),
            new TableRow([new TableCell('y'), new TableCell('5', CellAlignment::Right)]),
        ])]);

        self::assertSame("| A | B |\n| --- | ---: |\n| x |  |\n| y | 5 |\n", $this->render($document));
    }

    public function testFurtherHeaderRowsAreBodyRows(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A'), new TableCell('B')], header: true),
            new TableRow([new TableCell('Untertitel'), new TableCell('Einheit')], header: true),
            new TableRow([new TableCell('x'), new TableCell('1')]),
        ])]);

        self::assertSame("| A | B |\n| --- | --- |\n| Untertitel | Einheit |\n| x | 1 |\n", $this->render($document));
    }

    public function testEscapesThePipeAndWritesLineBreaksOfACellAsBreaks(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('a|b'), new TableCell("zwei\nZeilen")])])]);

        self::assertSame("|   |   |\n| --- | --- |\n| a\\|b | zwei<br>Zeilen |\n", $this->render($document));
    }

    public function testWritesLinksAndFootnoteReferencesInACell(): void
    {
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell('www.bs.ch'), new TableCell('Wert' . FootnoteMarker::encode(1))])]),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertSame("|   |   |\n| --- | --- |\n| [www.bs.ch](<https://www.bs.ch>) | Wert[^1] |\n\n[^1]: Note\n", $this->render($document));
    }

    public function testBoldAndItalicCellsAreEmphasisAndIndentIsNoBreakSpaces(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([
            new TableCell('Summe', bold: true),
            new TableCell('wichtig', italic: true),
            new TableCell('beides', bold: true, italic: true),
            new TableCell('Unterposten', indent: 2),
            new TableCell('', bold: true, indent: 1),
        ])])]);

        $indent = "\u{00A0}\u{00A0}";

        self::assertSame(
            "|   |   |   |   |   |\n| --- | --- | --- | --- | --- |\n| **Summe** | *wichtig* | ***beides*** | {$indent}{$indent}Unterposten |  |\n",
            $this->render($document),
        );
    }

    public function testTheTextOfASpanningCellStandsInItsFirstCellAndTheCoveredCellsAreEmpty(): void
    {
        $markdown = (new MarkdownRenderer())->renderDocument(new Document(null, [TextBlock::table([
            new TableRow([new TableCell('Ansatz', rowspan: 2), new TableCell('Ausblick', colspan: 2), new TableCell('')], true),
            new TableRow([new TableCell(''), new TableCell('2028'), new TableCell('2029')], true),
            new TableRow([new TableCell('Block', colspan: 2, rowspan: 2), new TableCell(''), new TableCell('a')]),
            new TableRow([new TableCell(''), new TableCell(''), new TableCell('b')]),
        ])]));

        self::assertSame(
            "| Ansatz | Ausblick |  |\n| --- | --- | --- |\n|  | 2028 | 2029 |\n| Block |  | a |\n|  |  | b |\n",
            $markdown,
        );
    }

    public function testATableIsSeparatedFromTheBlocksAroundItByBlankLines(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Vor'),
            TextBlock::table([new TableRow([new TableCell('a')])]),
            TextBlock::paragraph('Nach'),
        ]);

        self::assertSame("Vor\n\n|   |\n| --- |\n| a |\n\nNach\n", $this->render($document));
    }

    public function testAPipeInTheAddressOfALinkInACellDoesNotEndTheCell(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell('https://x.ch/a|b')])])]);

        self::assertStringContainsString('| [https://x.ch/a\\|b](<https://x.ch/a%7Cb>) |', $this->render($document));
    }

    public function testASublistThatStartsWithANumberOtherThanOneIsSeparatedByABlankLine(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'a'),
            TextBlock::listItem('2.', 2, 'x'),
            TextBlock::listItem('3.', 2, 'y'),
        ]);

        self::assertSame("- a\n\n  2. x\n  3. y\n", $this->render($document));
    }

    public function testASublistThatStartsWithOneNeedsNoBlankLine(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a'), TextBlock::listItem('1)', 2, 'x')]);

        self::assertSame("- a\n  1) x\n", $this->render($document));
    }

    public function testTheBlankLineBeforeASublistStaysInsideABlockQuote(): void
    {
        $document = new Document(null, [TextBlock::listItem('•', 1, 'a')->asQuote(), TextBlock::listItem('2.', 2, 'x')->asQuote()]);

        self::assertSame("> - a\n>\n>   2. x\n", $this->render($document));
    }

    public function testAMarkerThatCouldStartAListIsEscapedAndTheSublistIndentFollowsTheRealMarker(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('-', 1, 'a'),
            TextBlock::listItem('100.', 1, 'b'),
            TextBlock::listItem('•', 2, 'c'),
        ]);

        self::assertSame("- \\- a\n- 100\\. b\n  - c\n", $this->render($document));
    }

    public function testAWideMarkerDoesNotShiftTheSublist(): void
    {
        $document = new Document(null, [TextBlock::listItem('–', 1, 'a'), TextBlock::listItem('•', 2, 'b')]);

        self::assertSame("- – a\n  - b\n", $this->render($document));
    }

    public function testAFootnoteWithABlankLineKeepsItsParagraphsInsideTheDefinition(): void
    {
        $document = new Document(null, [TextBlock::footnote(1, '1', "Erster Absatz.\n\nZweiter Absatz."), TextBlock::footnote(2, '2', 'Next')]);

        self::assertSame("[^1]: Erster Absatz.\n\n    Zweiter Absatz.\n[^2]: Next\n", $this->render($document));
    }

    public function testAHeadingThatIsEmptyAfterCleaningIsNotWritten(): void
    {
        $document = new Document(null, [
            TextBlock::heading(FootnoteMarker::encode(1), 1, null),
            TextBlock::heading('Zwei', 2, null),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertSame("# Zwei\n\n[^1]: Note\n", $this->render($document));
    }

    public function testAHeadingLevelBelowOneStillGetsAHash(): void
    {
        $heading = new TextBlock(BlockKind::Heading, 'Tief', level: 0);

        self::assertSame("# Tief\n", $this->render(new Document(null, [$heading])));
    }

    public function testTheFirstHeadingWithAnAnchorWinsForTheTableOfContents(): void
    {
        $document = new Document(null, [
            TextBlock::tableOfContents('', [new TocEntry('Eins', 1, 'a')]),
            TextBlock::heading('Erste', 1, 'a'),
            TextBlock::heading('Zweite', 1, 'a'),
        ]);

        self::assertStringStartsWith("- [Eins](#erste)\n", $this->render($document));
    }

    public function testACellWithOnlyWhiteSpaceIsEmptyEvenWhenBold(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell(" \u{00A0}", bold: true), new TableCell('b')])])]);

        self::assertSame("|   |   |\n| --- | --- |\n|  | b |\n", $this->render($document));
    }

    public function testEmphasisWrapsTheTrimmedTextOfEveryLineOfACell(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell(" x\u{00A0}\r\n y ", bold: true)])])]);

        self::assertSame("|   |\n| --- |\n| **x<br>y** |\n", $this->render($document));
    }

    public function testALoneCarriageReturnInACellIsALineBreak(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell("a\rb")])])]);

        self::assertSame("|   |\n| --- |\n| a<br>b |\n", $this->render($document));
    }

    public function testACellWithOnlyWhiteSpaceDoesNotDecideTheAlignmentOfItsColumn(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell('A')], header: true),
            new TableRow([new TableCell(' ', CellAlignment::Left)]),
            new TableRow([new TableCell('5', CellAlignment::Right)]),
        ])]);

        self::assertStringContainsString("| ---: |\n", $this->render($document));
    }

    public function testAMarkerInsideAFootnoteDefinitionIsAPlainNumber(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('Text' . FootnoteMarker::encode(2)),
            TextBlock::footnote(2, '2', 'Vgl. Zürich' . FootnoteMarker::encode(2) . '2023, Rz 155.'),
        ]);

        self::assertSame("Text[^2]\n\n[^2]: Vgl. Zürich22023, Rz 155.\n", $this->render($document));
    }

    public function testFootnotesThatReferToEachOtherWriteNoReferencesInTheirDefinitions(): void
    {
        $document = new Document(null, [
            TextBlock::paragraph('A' . FootnoteMarker::encode(1) . ' B' . FootnoteMarker::encode(2)),
            TextBlock::footnote(1, '1', 'siehe' . FootnoteMarker::encode(2)),
            TextBlock::footnote(2, '2', 'siehe' . FootnoteMarker::encode(1)),
        ]);

        self::assertSame("A[^1] B[^2]\n\n[^1]: siehe2\n[^2]: siehe1\n", $this->render($document));
    }

    public function testASublistThatStartsWithANumberOtherThanOneNeedsNoBlankLineBelowAnEmptyItem(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, ''),
            TextBlock::listItem('2.', 2, 'x'),
            TextBlock::listItem('•', 1, 'z'),
        ]);

        self::assertSame("- \n  2. x\n- z\n", $this->render($document));
    }

    public function testAHeadingWithoutTextDoesNotCountForTheHeadingLevel(): void
    {
        $document = new Document(null, [
            TextBlock::heading('Eins', 1, null),
            TextBlock::heading(FootnoteMarker::encode(1), 2, null),
            TextBlock::heading('Drei', 3, null),
        ]);

        self::assertSame("# Eins\n\n## Drei\n", $this->render($document));
    }

    public function testACellWithOnlyAPlaceholderCharacterIsEmptyEvenWhenBold(): void
    {
        $document = new Document(null, [TextBlock::table([new TableRow([new TableCell("\u{E000}", bold: true)])])]);

        self::assertSame("|   |\n| --- |\n|  |\n", $this->render($document));
    }

    public function testAPageMarkIsAnAnchorOnALineOfItsOwn(): void
    {
        $document = new Document(null, [
            TextBlock::heading('Titel', 1, null)->onPage(1, '1'),
            TextBlock::paragraph('Eins.')->onPage(1, '1'),
            TextBlock::listItem('•', 1, 'Punkt')->onPage(2, '2'),
            TextBlock::footnote(1, '1', 'Note')->onPage(3, '3'),
            TextBlock::paragraph('Siehe Seite 2.', [new InlineSpan(6, 13, InlineSpanKind::Page, '2')])->onPage(2, '2'),
        ]);

        self::assertSame("<a id=\"p-1\"></a>\n\n# Titel\n\nEins.\n\n<a id=\"p-2\"></a>\n\n- Punkt\n\nSiehe [Seite 2](<#p-2>).\n\n[^1]: Note\n", (new MarkdownRenderer())->renderDocument($document));
    }

    private function render(Document $document): string
    {
        return (new MarkdownRenderer())->renderDocument((new InlineSpanBuilder())->document($document));
    }

    public function testACellWithOnlyAFootnoteMarkerKeepsIt(): void
    {
        $marker = new \PdfReader\Document\InlineSpan(0, 0, \PdfReader\Document\InlineSpanKind::Footnote, '1');
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell('Total'), new TableCell('', spans: [$marker])])]),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertStringContainsString('| Total | [^1] |', (new MarkdownRenderer())->renderDocument($document));
    }

    public function testAMarkerOnItsOwnLineOfACellKeepsTheLine(): void
    {
        $marker = new \PdfReader\Document\InlineSpan(4, 4, \PdfReader\Document\InlineSpanKind::Footnote, '1');
        $document = new Document(null, [
            TextBlock::table([new TableRow([new TableCell("abc\n", spans: [$marker]), new TableCell('5')])]),
            TextBlock::footnote(1, '1', 'Note'),
        ]);

        self::assertStringContainsString('abc<br>[^1]', (new MarkdownRenderer())->renderDocument($document));
    }

    public function testEmphasisOverALineBreakOfACellIsWrittenPerLine(): void
    {
        $document = new Document(null, [TextBlock::table([
            new TableRow([new TableCell("a b\nc d", spans: [new InlineSpan(2, 5, InlineSpanKind::Bold)])]),
        ])]);

        self::assertStringContainsString('a **b**<br>**c** d', (new MarkdownRenderer())->renderDocument($document));
    }

    public function testACustomBlockIsWrittenAsAParagraphWithItsSpansAndBreaksAList(): void
    {
        $document = new Document(null, [
            TextBlock::listItem('•', 1, 'Eins'),
            TextBlock::custom('protocol-header', 'Siehe www.bs.ch', [new InlineSpan(6, 15, InlineSpanKind::Url, 'https://www.bs.ch')], ['role' => 'motion'])->onPage(2, '2'),
            TextBlock::listItem('•', 1, 'Zwei'),
        ]);

        $markdown = (new MarkdownRenderer())->renderDocument($document);

        self::assertStringContainsString("- Eins\n\n<a id=\"p-2\"></a>\n\nSiehe [www.bs.ch](<https://www.bs.ch>)\n\n- Zwei", $markdown);
        self::assertStringNotContainsString('protocol-header', $markdown);
    }

    public function testAMarginNoteIsAParagraphInItalics(): void
    {
        $document = new Document(null, [
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'Grösste Investitionsvorhaben im Jahr 2027'),
            TextBlock::custom(TextBlock::MARGIN_NOTE, '(netto)'),
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'Siehe www.bs.ch', [new InlineSpan(6, 15, InlineSpanKind::Url, 'https://www.bs.ch')]),
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'fett', [new InlineSpan(0, 4, InlineSpanKind::Bold)]),
        ]);

        $markdown = (new MarkdownRenderer())->renderDocument($document);

        self::assertStringContainsString("*Grösste Investitionsvorhaben im Jahr 2027*\n\n*(netto)*\n\n", $markdown);
        self::assertStringContainsString('*Siehe [www.bs.ch](<https://www.bs.ch>)*', $markdown);
        self::assertStringContainsString('<em>**fett**</em>', $markdown);
    }

    public function testAMarginNoteThatEndsInPunctuationOrStartsWithOneIsWrittenInStars(): void
    {
        $document = new Document(null, [
            TextBlock::custom(TextBlock::MARGIN_NOTE, 'Mehrausgaben bei der Kantonspolizei....'),
            TextBlock::custom(TextBlock::MARGIN_NOTE, '«2032/33»'),
            TextBlock::custom(TextBlock::MARGIN_NOTE, '… und total 16,5 Mio.'),
        ]);

        $markdown = (new MarkdownRenderer())->renderDocument($document);

        self::assertStringContainsString("*Mehrausgaben bei der Kantonspolizei....*\n\n*«2032/33»*\n\n*… und total 16,5 Mio.*", $markdown);
    }

    public function testAMarginNoteWithAStarInsideIsWrittenInATag(): void
    {
        $markdown = (new MarkdownRenderer())->renderDocument(new Document(null, [TextBlock::custom(TextBlock::MARGIN_NOTE, 'Preis 5 * 3')]));

        self::assertStringContainsString('<em>Preis 5 \\* 3</em>', $markdown);
    }
}
