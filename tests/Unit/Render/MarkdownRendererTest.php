<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Document\Document;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PdfReader\Render\MarkdownRenderer;
use PdfReader\Render\Renderer;
use PdfReader\Tests\Support\DocumentNumberReferenceLinker;
use PdfReader\Tests\Support\InvalidPatternReferenceLinker;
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

    public function testWritesProjectReferencesThroughTheReferenceLinker(): void
    {
        $renderer = new MarkdownRenderer(new DocumentNumberReferenceLinker());
        $document = new Document(null, [TextBlock::paragraph('Siehe 23.5123.01.')]);

        self::assertSame("Siehe [23.5123.01](</read/23.5123.01>).\n", $renderer->renderDocument($document));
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

    public function testARealReferencePatternThatDoesNotCompileIsRefusedAtConstruction(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new MarkdownRenderer(new InvalidPatternReferenceLinker('(abc'));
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

    private function render(Document $document): string
    {
        return (new MarkdownRenderer())->renderDocument($document);
    }
}
