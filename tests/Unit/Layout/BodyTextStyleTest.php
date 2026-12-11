<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\BodyTextStyle;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\TextFragment;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

final class BodyTextStyleTest extends TestCase
{
    public function testBoldAndPlainTextOfOneSizeAreOneStyleSoThatTheirCharactersAdd(): void
    {
        $page = $this->page([
            $this->fragment('Ein langer Absatz im Fliesstext', fontSize: 17.0, bold: true),
            $this->fragment('Noch ein langer Absatz im Fliesstext', fontSize: 17.0, bold: true),
            $this->fragment('Ein Absatz in einer anderen Grösse', fontSize: 12.0),
        ]);

        self::assertEquals(new BodyTextStyle(17), BodyTextStyle::ofPage($page));
    }

    public function testTheSizeWithTheMostCharactersWinsOverAShortHeading(): void
    {
        $page = $this->page([
            $this->fragment('Ein langer Absatz im Fliesstext des Dokuments', fontSize: 17.0),
            $this->fragment('Titel', fontSize: 24.0),
            $this->fragment('Noch ein langer Absatz im Fliesstext', fontSize: 17.0),
        ]);

        self::assertEquals(new BodyTextStyle(17), BodyTextStyle::ofPage($page));
    }

    public function testSizesThatRoundToTheSameWholeNumberAreOneStyle(): void
    {
        $page = $this->page([
            $this->fragment('Erste Zeile', fontSize: 16.6),
            $this->fragment('Zweite Zeile', fontSize: 17.4),
            $this->fragment('Eine kurze andere Zeile', fontSize: 12.0),
        ]);

        self::assertEquals(new BodyTextStyle(17), BodyTextStyle::ofPage($page));
    }

    public function testAQuotedPassageSetSmallerDoesNotWinThePageWhenTheDocumentBodyHasEnoughRowsOnIt(): void
    {
        $pages = LayoutFixture::wholePages('gr-26.5287.02-p1-p6');
        $documentStyle = BodyTextStyle::ofPages($pages);

        self::assertEquals(new BodyTextStyle(17), $documentStyle);
        self::assertEquals(new BodyTextStyle(15), BodyTextStyle::ofPage($pages[1]));
        self::assertEquals(new BodyTextStyle(17), BodyTextStyle::ofPage($pages[1], $documentStyle));
    }

    public function testTheFirstPageWithOnlyTheLetterHeadInTheDocumentStyleKeepsItsOwnSmallerStyle(): void
    {
        $pages = LayoutFixture::wholePages('gr-26.5287.02-p1-p6');

        self::assertEquals(new BodyTextStyle(15), BodyTextStyle::ofPage($pages[0], BodyTextStyle::ofPages($pages)));
    }

    public function testAQuotedPassageOfTheSecondRealDocumentIsTreatedTheSameWay(): void
    {
        $pages = LayoutFixture::wholePages('gr-26.5365.02-p1-p8');

        self::assertEquals(new BodyTextStyle(17), BodyTextStyle::ofPage($pages[1], BodyTextStyle::ofPages($pages)));
    }

    public function testASmallerStyleStaysTheStyleOfAPageWithFewRowsInTheDocumentStyle(): void
    {
        $page = $this->page([
            $this->fragment('Ein langer Absatz im kleineren Stil der Seite', fontSize: 12.0),
            $this->fragment('Noch ein langer Absatz im kleineren Stil', fontSize: 12.0),
            $this->fragment('Eine Zeile im Stil des Dokuments', fontSize: 17.0),
        ]);

        self::assertEquals(new BodyTextStyle(12), BodyTextStyle::ofPage($page, new BodyTextStyle(17)));
    }

    public function testAnEmptyPageAndAPageOfBlankFragmentsHaveNoStyle(): void
    {
        self::assertNull(BodyTextStyle::ofPage($this->page([])));
        self::assertNull(BodyTextStyle::ofPage($this->page([$this->fragment('   ', fontSize: 17.0)])));
    }

    public function testAFragmentMatchesTheStyleWhenItsRoundedSizeIsTheSameBoldOrNot(): void
    {
        $style = new BodyTextStyle(17);

        self::assertTrue($style->matches($this->fragment('Text', fontSize: 17.3)));
        self::assertTrue($style->matches($this->fragment('Text', fontSize: 17.0, bold: true)));
        self::assertFalse($style->matches($this->fragment('Text', fontSize: 12.0)));
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private function page(array $fragments): PageFragments
    {
        return new PageFragments(892.0, 1262.0, $fragments);
    }

    private function fragment(string $text, float $fontSize, bool $bold = false): TextFragment
    {
        return new TextFragment($text, false, false, 100.0, 100.0, 300.0, 18.0, $fontSize, $bold);
    }
}
