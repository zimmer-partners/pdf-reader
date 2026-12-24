<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The layout reader lists every text it leaves out, with its PDF page and the reason; what it reads stays the same.
 */
final class PopplerXmlLayoutReaderRemovedTextTest extends TestCase
{
    private const string TEXT_ON_THE_PAGE = '<text top="100" left="50" width="200" height="15" font="0">Ein gewöhnlicher Satz.</text>';

    /** The font 1 is large and pale; the watermark lies under the second and the third line. */
    private const string PAGE_WITH_A_WATERMARK = '<fontspec id="1" size="70" family="Arial" color="#d5d5d5"/>'
        . '<text top="200" left="50" width="700" height="17" font="0">Die erste Zeile steht über dem grossen Wort und</text>'
        . '<text top="222" left="200" width="400" height="80" font="1">ENTWURF</text>'
        . '<text top="230" left="50" width="700" height="17" font="0">die zweite Zeile läuft quer über seine Buchstaben,</text>'
        . '<text top="260" left="50" width="700" height="17" font="0">die dritte Zeile auch.</text>';

    private const array LINES_ACROSS_THE_WATERMARK = [
        'Die erste Zeile steht über dem grossen Wort und',
        'die zweite Zeile läuft quer über seine Buchstaben,',
        'die dritte Zeile auch.',
    ];

    private PopplerXmlLayoutReader $reader;

    protected function setUp(): void
    {
        $this->reader = new PopplerXmlLayoutReader();
    }

    public function testListsNothingWhenNothingIsLeftOut(): void
    {
        self::assertSame([], $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE]))->removedTexts);
    }

    public function testListsRotatedTextAsALossWithItsReason(): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="300" left="50" width="1" height="12" font="0">Strasse</text>']));

        self::assertEquals([new RemovedText(1, 'Strasse', RemovalReason::Rotated)], $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testRotatedTextThatPdftohtmlPlacesOutsideThePageIsListedAsRotated(): void
    {
        // 25.1827.01, page 30: pdftohtml places the rotated street names of a map far outside the page.
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="300" left="2007" width="1" height="12" font="0">Strassenname</text>']));

        self::assertEquals([new RemovedText(1, 'Strassenname', RemovalReason::Rotated)], $layout->removedTexts);
    }

    #[DataProvider('narrowUprightTexts')]
    public function testReadsNarrowUprightText(string $text, int $width, int $height): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . "<text top=\"300\" left=\"50\" width=\"$width\" height=\"$height\" font=\"0\">$text</text>"]));

        self::assertSame(['Ein gewöhnlicher Satz.', $text], $this->textsOf($layout->pages[0]->lines));
        self::assertSame([], $layout->removedTexts);
    }

    /**
     * @return iterable<string, array{string, int, int}> the text with its width and height in pixels
     */
    public static function narrowUprightTexts(): iterable
    {
        yield 'bverfg, page 14' => ['I.I.', 11, 22];
        yield 'berkshire-2023, page 10: the slash of a fraction' => ['⁄', 3, 23];
        yield 'de-skript-ulm, page 43' => ['..', 5, 21];
    }

    public function testListsNarrowUprightTextOutsideThePageAsOutsideThePage(): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="300" left="2007" width="11" height="22" font="0">I.I.</text>']));

        self::assertEquals([new RemovedText(1, 'I.I.', RemovalReason::OutsideThePage)], $layout->removedTexts);
    }

    #[DataProvider('textsWithoutRoomForTheirLetters')]
    public function testListsATextWithoutRoomForItsLettersAsRotated(string $text, int $width, int $height): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . "<text top=\"300\" left=\"50\" width=\"$width\" height=\"$height\" font=\"0\">$text</text>"]));

        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout->pages[0]->lines));
        self::assertEquals([new RemovedText(1, $text, RemovalReason::Rotated)], $layout->removedTexts);
    }

    /**
     * @return iterable<string, array{string, int, int}> the text with its width and height in pixels
     */
    public static function textsWithoutRoomForTheirLetters(): iterable
    {
        yield 'no width' => ['Strasse', 0, 12];
        yield 'neither a width nor a height' => ['Strasse', 0, 0];
        yield 'a negative width' => ['Strasse', -3, 12];
        yield 'awesome-coverletter, page 1: the name of a glyph' => ['HOUSE-CHIMNEY', 11, 20];
        yield 'two rotated lines joined to one' => ['Die erste Zeile einer Tabelle und ihre zweite', 18, 18];
    }

    public function testListsTheSecondCopyOfATextDrawnTwice(): void
    {
        $layout = $this->reader->read($this->xml([
            '<text top="100" left="50" width="90" height="16" font="0">Erfolgsrechnung</text>'
            . '<text top="101" left="50" width="90" height="16" font="0">Erfolgsrechnung</text>',
        ]));

        self::assertEquals([new RemovedText(1, 'Erfolgsrechnung', RemovalReason::DrawnTwice)], $layout->removedTexts);
        self::assertSame(['Erfolgsrechnung'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testListsTextOutsideThePage(): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="300" left="1000" width="80" height="15" font="0">Daneben</text>']));

        self::assertEquals([new RemovedText(1, 'Daneben', RemovalReason::OutsideThePage)], $layout->removedTexts);
    }

    public function testListsTheTabThatTheRightEdgeOfThePageCutsOff(): void
    {
        // bs-budget 2027, p265: the tab "GERICHTE" starts at 867 on a page 892 wide and ends at 920.
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="767" left="867" width="53" height="10" font="0"><b>GERICHTE</b></text>']));

        self::assertEquals([new RemovedText(1, 'GERICHTE', RemovalReason::TabCutByThePageEdge)], $layout->removedTexts);
    }

    public function testListsTextTooSmallToBeRead(): void
    {
        // 25.1827.01, page 30: the labels of a map are 4 pixels high.
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="500" left="200" width="60" height="4" font="0">Markgräflerstr</text>']));

        self::assertEquals([new RemovedText(1, 'Markgräflerstr', RemovalReason::UnreadablySmall)], $layout->removedTexts);
    }

    public function testAnEntryCarriesThePdfPageItStandsOn(): void
    {
        $layout = $this->reader->read($this->xml([
            self::TEXT_ON_THE_PAGE,
            self::TEXT_ON_THE_PAGE . '<text top="500" left="200" width="60" height="4" font="0">Erlenstr</text>',
        ]));

        self::assertEquals([new RemovedText(2, 'Erlenstr', RemovalReason::UnreadablySmall)], $layout->removedTexts);
    }

    public function testListsATextWrittenTwiceCharacterByCharacterAsItWasDrawn(): void
    {
        // bl-afp 2027-2030, page 435: a bold look made by writing every character twice, cut into overlapping pieces.
        $layout = $this->reader->read($this->xml([<<<'XML'
            <text top="806" left="82" width="16" height="15" font="0">ZZw</text>
            <text top="806" left="89" width="66" height="15" font="0">wiisscchheennssuum</text>
            <text top="806" left="145" width="21" height="15" font="0">mm</text>
            <text top="806" left="155" width="17" height="15" font="0">mee</text>
            <text top="315" left="82" width="8" height="15" font="0">B</text>
            <text top="315" left="82" width="118" height="15" font="0">Beesscchhlloosssseennee  PPrroojjeekkttee</text>
            XML]));

        self::assertEquals(
            [
                new RemovedText(1, 'BBeesscchhlloosssseennee PPrroojjeekkttee', RemovalReason::WrittenTwice),
                new RemovedText(1, 'ZZwwiisscchheennssuummmmee', RemovalReason::WrittenTwice),
            ],
            $layout->removedTexts,
        );
        self::assertSame(['Beschlossene Projekte', 'Zwischensumme'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testAFragmentOfOnlyFigureSpacesIsLeftOutWithoutAnEntry(): void
    {
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="500" left="200" width="20" height="4" font="0">&#x2007;&#x2007;</text>']));

        self::assertSame([], $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testALeftOutFragmentOfOnlyFormatCharactersIsNotListedAndTheReadingDoesNotFail(): void
    {
        // A zero width space is no white space of the reader, so the fragment is read and left out as too small; the
        // list must skip it instead of refusing it.
        $layout = $this->reader->read($this->xml([self::TEXT_ON_THE_PAGE . '<text top="500" left="200" width="20" height="4" font="0">&#x200B;&#x200B;</text>']));

        self::assertSame([], $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testAPageWithoutSizeKeepsTextOffThePageAndListsOnlyRotatedText(): void
    {
        // Old test input has pages without a size: nothing lies outside them, but rotated text is still left out.
        $xml = '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd"><pdf2xml producer="poppler" version="26.10.0">'
            . '<page number="1" position="absolute" top="0" left="0"><fontspec id="0" size="14" family="Arial"/>'
            . self::TEXT_ON_THE_PAGE
            . '<text top="300" left="2000" width="80" height="15" font="0">Daneben</text>'
            . '<text top="600" left="50" width="1" height="12" font="0">Strasse</text>'
            . '</page></pdf2xml>';

        $layout = $this->reader->read($xml);

        self::assertEquals([new RemovedText(1, 'Strasse', RemovalReason::Rotated)], $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.', 'Daneben'], $this->textsOf($layout->pages[0]->lines));
    }

    public function testListsAWatermarkAndReadsTheLinesAcrossItWhole(): void
    {
        $layout = $this->reader->read($this->xml([self::PAGE_WITH_A_WATERMARK]));

        self::assertEquals([new RemovedText(1, 'ENTWURF', RemovalReason::Watermark)], $layout->removedTexts);
        self::assertSame(self::LINES_ACROSS_THE_WATERMARK, $this->textsOf($layout->pages[0]->lines));
    }

    public function testFindsTheWatermarkBehindFragmentsThatAreNotRead(): void
    {
        // White space alone is no fragment, and the text outside the page is a fragment that is left out.
        $layout = $this->reader->read($this->xml([
            '<text top="90" left="50" width="20" height="15" font="0">  </text>'
            . '<text top="300" left="1000" width="80" height="15" font="0">Daneben</text>'
            . self::PAGE_WITH_A_WATERMARK,
        ]));

        self::assertEquals(
            [new RemovedText(1, 'Daneben', RemovalReason::OutsideThePage), new RemovedText(1, 'ENTWURF', RemovalReason::Watermark)],
            $layout->removedTexts,
        );
        self::assertSame(self::LINES_ACROSS_THE_WATERMARK, $this->textsOf($layout->pages[0]->lines));
    }

    public function testListsAWatermarkBeyondTheEdgeOfThePageAsAWatermark(): void
    {
        $layout = $this->reader->read($this->xml([self::PAGE_WITH_A_WATERMARK, '<text top="-90" left="200" width="400" height="80" font="1">ENTWURF</text>' . self::TEXT_ON_THE_PAGE]));

        self::assertEquals(
            [new RemovedText(1, 'ENTWURF', RemovalReason::Watermark), new RemovedText(2, 'ENTWURF', RemovalReason::Watermark)],
            $layout->removedTexts,
        );
    }

    /**
     * @return iterable<string, array{string, list<RemovedText>}> the attributes of the font of the large word
     */
    public static function provideFontsWithAnOpacity(): iterable
    {
        $watermark = [new RemovedText(1, 'ENTWURF', RemovalReason::Watermark)];

        yield 'invoice: black, nearly transparent' => ['color="#000000" opacity="0.066667"', $watermark];
        yield 'black, hardly transparent' => ['color="#000000" opacity="0.9"', []];
        yield 'white, nearly transparent' => ['color="#ffffff" opacity="0.066667"', []];
        yield 'fully transparent' => ['color="#000000" opacity="0"', []];
        yield 'pale without an opacity that is a number' => ['color="#d5d5d5" opacity="none"', $watermark];
    }

    /**
     * @param list<RemovedText> $expectedRemovedTexts
     */
    #[DataProvider('provideFontsWithAnOpacity')]
    public function testJudgesAWatermarkByTheColourThatItsOpacityLeaves(string $attributes, array $expectedRemovedTexts): void
    {
        $layout = $this->reader->read($this->xml([str_replace('color="#d5d5d5"', $attributes, self::PAGE_WITH_A_WATERMARK)]));

        self::assertEquals($expectedRemovedTexts, $layout->removedTexts);
    }

    public function testReadsTheFragmentsWithoutTheWatermark(): void
    {
        $fragments = $this->reader->readFragments($this->xml([self::PAGE_WITH_A_WATERMARK]))[0]->fragments;

        self::assertNotContains('ENTWURF', array_column($fragments, 'text'));
    }

    /**
     * @param list<LayoutLine> $lines
     *
     * @return list<string>
     */
    private function textsOf(array $lines): array
    {
        return array_map(static fn(LayoutLine $line): string => $line->text, $lines);
    }

    /**
     * @param list<string> $contentsOfPages the text elements of each page; every page has the font 0
     */
    private function xml(array $contentsOfPages): string
    {
        $pages = '';

        foreach ($contentsOfPages as $index => $content) {
            $pages .= '<page number="' . ($index + 1) . '" position="absolute" top="0" left="0" height="1262" width="892">'
                . ($index === 0 ? '<fontspec id="0" size="14" family="Arial"/>' : '') . $content . '</page>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd"><pdf2xml producer="poppler" version="26.10.0">'
            . $pages . '</pdf2xml>';
    }
}
