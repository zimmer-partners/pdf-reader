<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\BoxedLine;
use PdfReader\Layout\BoxedWord;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PageWordBoxes;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Layout\WordBoxShortfall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the layout reader makes of text that is far too narrow for its letters, with and without the word boxes of
 * pdftotext. Everything else on the page is read the same either way.
 */
final class PopplerXmlLayoutReaderRotatedTextTest extends TestCase
{
    private const string SENTENCE = '<text top="100" left="50" width="200" height="15" font="0">Ein gewöhnlicher Satz.</text>';

    /** A label that runs from the bottom up, and the box that pdftotext gives it. */
    private const string LABEL = '<text top="300" left="50" width="0" height="12" font="0">Strasse</text>';
    private const array BOX_OF_THE_LABEL = [40.0, 270.0, 52.0, 309.6];

    /** A tab in the right margin, furniture when it stands on three pages, and the box that pdftotext gives it. */
    private const string TAB = '<text top="700" left="860" width="0" height="12" font="0">BKB</text>';
    private const array BOX_OF_THE_TAB = [850.0, 680.0, 862.0, 709.6];

    private PopplerXmlLayoutReader $reader;

    protected function setUp(): void
    {
        $this->reader = new PopplerXmlLayoutReader();
    }

    public function testTheLayoutHoldsTheRotatedWordsOfAPage(): void
    {
        $words = $this->readRecordedPage('w9-page-1')->rotatedWords;

        self::assertSame([0], array_keys($words));
        self::assertSame(
            ['Print', 'or', 'type.', 'See', 'Specific', 'Instructions', 'on', 'page', '3.'],
            array_map(static fn(RotatedWord $word): string => $word->text, $words[0]),
        );
        self::assertSame(TextDirection::QuarterTurnLeft, $words[0][0]->direction);
        self::assertTrue($words[0][4]->style?->isItalic);
    }

    public function testRotatedWordsDoNotChangeTheLinesOfThePage(): void
    {
        self::assertEquals($this->reader->read($this->recordedXml('w9-page-1'))->pages, $this->readRecordedPage('w9-page-1')->pages);
    }

    public function testListsNoRotatedLineThatItHandsOnAsWords(): void
    {
        $layout = $this->readRecordedPage('w9-page-1');

        self::assertSame(['Print or type.', 'See Specific Instructions on page 3.'], RotatedWord::textsOfLines($layout->rotatedWords[0]));
        self::assertSame([], $layout->removedTexts);
    }

    public function testListsRotatedTextFragmentByFragmentWithoutWordBoxes(): void
    {
        self::assertEquals(
            [
                new RemovedText(1, 'Print or type.', RemovalReason::Rotated),
                new RemovedText(1, 'See', RemovalReason::Rotated),
                new RemovedText(1, 'Specific Instructions', RemovalReason::Rotated),
                new RemovedText(1, 'on page 3.', RemovalReason::Rotated),
            ],
            $this->reader->read($this->recordedXml('w9-page-1'))->removedTexts,
        );
    }

    public function testReadsAnUprightCharacterWithoutAWidthInItsLine(): void
    {
        // The stroke of a "not equal" sign, which pdftohtml and pdftotext write as "6".
        $layout = $this->readRecordedPage('de-skript-ulm-page-7');
        $textsWithoutBoxes = $this->textsOf($this->reader->read($this->recordedXml('de-skript-ulm-page-7')));
        $texts = $this->textsOf($layout);
        $changedLines = array_keys(array_diff_assoc($texts, $textsWithoutBoxes));

        self::assertCount(count($textsWithoutBoxes), $texts);
        self::assertCount(1, $changedLines);
        self::assertSame($textsWithoutBoxes[$changedLines[0]], (string) preg_replace('/6 ?(?==)/u', '', $texts[$changedLines[0]]));
        self::assertNotContains(RemovalReason::Rotated, $this->reasonsOf($layout));
        self::assertSame([], $layout->rotatedWords);
    }

    public function testListsInvisibleSpecksOfUprightTextAsUnreadablySmall(): void
    {
        $specks = array_values(array_filter(
            $this->readRecordedPage('bl-afp-2027-2030-page-137')->removedTexts,
            static fn(RemovedText $removed): bool => $removed->text === 't',
        ));

        self::assertEquals(array_fill(0, 2, new RemovedText(1, 't', RemovalReason::UnreadablySmall)), $specks);
    }

    #[DataProvider('charactersWithoutAnExtent')]
    public function testReadsAnUprightCharacterWithoutAWidthOnlyWhenItIsNoBareSign(string $character, bool $isRead): void
    {
        // The places of 26.5293.01, page 1 (grosserrat.bs.ch), where the page shows no "_" in the word.
        $layout = $this->reader->read(
            $this->xml([
                '<text top="423" left="120" width="386" height="18" font="0">Mischungen aus gefährlichen Chemikalie</text>'
                . "<text top=\"423\" left=\"506\" width=\"0\" height=\"18\" font=\"0\">$character</text>"
                . '<text top="423" left="506" width="258" height="18" font="0">n wie Dihydrogensulfat </text>',
            ]),
            null,
            $this->answer([0 => new PageWordBoxes([$this->lineOfOneWord("Chemikalie{$character}n", 432.1, 423.2, 514.5, 441.5)])]),
        );

        self::assertSame(['Mischungen aus gefährlichen Chemikalie' . ($isRead ? $character : '') . 'n wie Dihydrogensulfat'], $this->textsOf($layout));
        self::assertEquals($isRead ? [] : [new RemovedText(1, $character, RemovalReason::UnreadablySmall)], $layout->removedTexts);
    }

    /**
     * @return iterable<string, array{string, bool}> the character and whether it is read
     */
    public static function charactersWithoutAnExtent(): iterable
    {
        yield 'the "_" of the page' => ['_', false];
        yield 'a punctuation mark' => ['.', false];
        yield 'a letter' => ['x', true];
        yield 'a digit' => ['6', true];
        yield 'a combining mark' => ["\u{0308}", true];
    }

    public function testListsATextOfSeveralLettersWithoutAWidthOverAnUprightLineAsRotated(): void
    {
        $layout = $this->reader->read(
            $this->xml([
                '<text top="300" left="100" width="300" height="15" font="0">Entwicklung der Ergebnisse</text>'
                . '<text top="300" left="250" width="0" height="15" font="0">Umsatz in Mio.</text>',
            ]),
            null,
            $this->answer([0 => new PageWordBoxes([$this->lineOfOneWord('Entwicklung', 100.0, 300.0, 260.0, 315.0)])]),
        );

        self::assertSame(['Entwicklung der Ergebnisse'], $this->textsOf($layout));
        self::assertEquals([new RemovedText(1, 'Umsatz in Mio.', RemovalReason::Rotated)], $layout->removedTexts);
    }

    #[DataProvider('narrowTextsInNoRotatedLine')]
    public function testListsANarrowTextInNoRotatedLineWithItsReason(string $narrowText, string $text, RemovalReason $reason): void
    {
        $boxes = new PageWordBoxes([$this->lineOfOneWord('Haus', 400.0, 299.0, 440.0, 311.0)]);
        $layout = $this->reader->read($this->xml([self::SENTENCE . $narrowText]), null, $this->answer([0 => $boxes]));

        self::assertEquals([new RemovedText(1, $text, $reason)], $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout));
        self::assertSame([], $layout->rotatedWords);
    }

    /**
     * @return iterable<string, array{string, string, RemovalReason}> the text element, its text and why it is left out
     */
    public static function narrowTextsInNoRotatedLine(): iterable
    {
        yield 'a text on the page that pdftotext does not place' => ['<text top="600" left="50" width="0" height="12" font="0">Gasse</text>', 'Gasse', RemovalReason::Rotated];
        yield 'a character with a negative width at the upper edge of a word' => ['<text top="299" left="440" width="-40" height="12" font="0">6</text>', '6', RemovalReason::Rotated];
        yield 'the name of a glyph over its word' => ['<text top="298" left="401" width="11" height="20" font="0">HOUSE-CHIMNEY</text>', 'HOUSE-CHIMNEY', RemovalReason::SqueezedText];
    }

    public function testListsRotatedTextOfAnotherPageAsOutsideThePage(): void
    {
        $layout = $this->reader->read(
            $this->xml([self::SENTENCE . self::LABEL . '<text top="300" left="-30" width="0" height="12" font="0">Gasse</text>']),
            null,
            $this->answer([0 => $this->boxesOfTheLabel()]),
        );

        self::assertEquals([new RemovedText(1, 'Gasse', RemovalReason::OutsideThePage)], $layout->removedTexts);
    }

    public function testAnUprightCharacterWithoutAWidthTakesItsOwnPlaceAmongTheFragments(): void
    {
        // Of two layers in one place the first one is read, so the second one is the copy although only it has a width.
        $layout = $this->reader->read(
            $this->xml(['<text top="300" left="400" width="0" height="12" font="0">6</text><text top="300" left="400" width="8" height="12" font="0">6</text>']),
            null,
            $this->answer([0 => new PageWordBoxes([$this->lineOfOneWord('6', 400.0, 300.0, 408.0, 312.0)])]),
        );

        self::assertEquals([new RemovedText(1, '6', RemovalReason::DrawnTwice)], $layout->removedTexts);
        self::assertSame([[400.0, 400.0]], array_map(static fn(LayoutRun $run): array => [$run->left, $run->right], $layout->pages[0]->lines[0]->runs));
    }

    #[DataProvider('recordedPages')]
    public function testAShortfallLeavesTheReadingAsItIsWithoutWordBoxes(string $name): void
    {
        $shortfall = WordBoxShortfall::ofThisReading('pdftotext timed out');
        $withoutBoxes = $this->reader->read($this->recordedXml($name));
        $layout = $this->reader->read($this->recordedXml($name), null, static fn(): WordBoxScan => new WordBoxScan([], [0 => $shortfall]));

        self::assertSame([0 => $shortfall], $layout->wordBoxShortfalls);
        self::assertEquals($withoutBoxes->pages, $layout->pages);
        self::assertEquals($withoutBoxes->removedTexts, $layout->removedTexts);
        self::assertSame([], $layout->rotatedWords);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function recordedPages(): iterable
    {
        yield 'a side label' => ['w9-page-1'];
        yield 'an upright character without a width' => ['de-skript-ulm-page-7'];
        yield 'turned column heads, a tab and specks' => ['bl-afp-2027-2030-page-137'];
    }

    public function testAFaultInMatchingTheWordBoxesCostsOnlyThoseOfItsPage(): void
    {
        // On every page of a document of two the label would be furniture of the margin.
        $contentsOfPages = [self::SENTENCE . self::LABEL, self::SENTENCE . self::LABEL, self::SENTENCE];
        // The words of this line are no words: comparing the label with them breaks.
        $brokenBoxes = new PageWordBoxes([new BoxedLine(400.0, 600.0, 440.0, 612.0, ['Haus'])]);
        $layout = $this->reader->read($this->xml($contentsOfPages), null, $this->answer([0 => $brokenBoxes, 1 => $this->boxesOfTheLabel()]));

        self::assertSame([0], array_keys($layout->wordBoxShortfalls));
        self::assertSame('unexpected TypeError', $layout->wordBoxShortfalls[0]->reason);
        self::assertTrue($layout->wordBoxShortfalls[0]->isSameOnEveryReading);
        self::assertSame([1], array_keys($layout->rotatedWords));
        self::assertEquals($this->reader->read($this->xml($contentsOfPages))->pages, $layout->pages);
        self::assertEquals([new RemovedText(1, 'Strasse', RemovalReason::Rotated)], $layout->removedTexts);
    }

    public function testAPageWithoutAnyAnswerIsReadAsWithoutWordBoxes(): void
    {
        $layout = $this->reader->read($this->xml([self::SENTENCE . self::LABEL]), null, static fn(): WordBoxScan => new WordBoxScan([], []));

        self::assertEquals($this->reader->read($this->xml([self::SENTENCE . self::LABEL])), $layout);
    }

    public function testAsksOnceForThePagesThatNeedTheWordBoxesAndKeepsTheWordsByPage(): void
    {
        $askedPages = [];
        $shortfall = WordBoxShortfall::onEveryReading('pdftotext wrote more than 8000000 bytes');
        $layout = $this->reader->read(
            $this->xml([self::SENTENCE, self::SENTENCE . self::LABEL, self::SENTENCE, self::LABEL]),
            null,
            function (array $pageIndexes) use (&$askedPages, $shortfall): WordBoxScan {
                $askedPages[] = $pageIndexes;

                return new WordBoxScan([1 => $this->boxesOfTheLabel()], [3 => $shortfall]);
            },
        );

        self::assertSame([[1, 3]], $askedPages);
        self::assertSame([1], array_keys($layout->rotatedWords));
        self::assertSame([3 => $shortfall], $layout->wordBoxShortfalls);
        self::assertEquals([new RemovedText(4, 'Strasse', RemovalReason::Rotated)], $layout->removedTexts);
    }

    public function testUsesNoAnswerForAPageItDidNotAskFor(): void
    {
        // The tab stands on three pages, so its pages are not asked for; a recorded answer can hold them all the same.
        $contentsOfPages = [...array_fill(0, 3, self::SENTENCE . self::LABEL), self::SENTENCE . '<text top="600" left="400" width="0" height="12" font="0">Gasse</text>'];
        $answer = new WordBoxScan([0 => $this->boxesOfTheLabel()], [1 => WordBoxShortfall::onEveryReading('not recorded')]);

        self::assertEquals($this->reader->read($this->xml($contentsOfPages)), $this->reader->read($this->xml($contentsOfPages), null, static fn(): WordBoxScan => $answer));
    }

    /**
     * @param list<string> $contentsOfPages
     */
    #[DataProvider('documentsThatNeedNoWordBoxes')]
    public function testNeverAsksForWordBoxesThatNoPageNeeds(array $contentsOfPages): void
    {
        $layout = $this->reader->read($this->xml($contentsOfPages), null, static fn(): never => self::fail('no page needs word boxes'));

        self::assertSame([], $layout->rotatedWords);
        self::assertSame([], $layout->wordBoxShortfalls);
    }

    /**
     * @return iterable<string, array{list<string>}>
     */
    public static function documentsThatNeedNoWordBoxes(): iterable
    {
        yield 'only upright text with a width' => [[self::SENTENCE, self::SENTENCE]];
        yield 'the same tab in the margin of three pages' => [array_fill(0, 3, self::SENTENCE . self::LABEL)];
    }

    public function testListsATabOnPagesThatAreNotAskedForAsMarginFurniture(): void
    {
        $contentsOfPages = array_fill(0, 3, self::SENTENCE . self::TAB);
        $layout = $this->reader->read($this->xml($contentsOfPages), null, static fn(): never => self::fail('no page needs word boxes'));

        self::assertEquals($this->tabsAsMarginFurniture(), $layout->removedTexts);
        self::assertEquals($layout, $this->reader->read($this->xml($contentsOfPages)));
    }

    public function testATabBesideASideLabelLeavesTheRotatedWordsOfItsPage(): void
    {
        $boxes = new PageWordBoxes([$this->lineOfOneWord('BKB', ...self::BOX_OF_THE_TAB), ...$this->boxesOfTheLabel()->lines]);
        $layout = $this->reader->read($this->xml($this->pagesWithATabAndALabelOnTheFirst()), null, $this->answer([0 => $boxes]));

        self::assertSame([0], array_keys($layout->rotatedWords));
        self::assertSame(['Strasse'], array_map(static fn(RotatedWord $word): string => $word->text, $layout->rotatedWords[0]));
        self::assertEquals($this->tabsAsMarginFurniture(), $layout->removedTexts);
        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout));
    }

    public function testListsATabFromTheFragmentsAloneWhereTheWordBoxesOfThePageAreMissing(): void
    {
        $shortfall = WordBoxShortfall::ofThisReading('pdftotext timed out');
        $askedPages = [];
        $layout = $this->reader->read(
            $this->xml($this->pagesWithATabAndALabelOnTheFirst()),
            null,
            static function (array $pageIndexes) use (&$askedPages, $shortfall): WordBoxScan {
                $askedPages[] = $pageIndexes;

                return new WordBoxScan([], [0 => $shortfall]);
            },
        );

        self::assertSame([[0]], $askedPages);
        [$tabOnTheFirstPage, $tabOnTheSecondPage, $tabOnTheThirdPage] = $this->tabsAsMarginFurniture();
        self::assertEquals([$tabOnTheFirstPage, new RemovedText(1, 'Strasse', RemovalReason::Rotated), $tabOnTheSecondPage, $tabOnTheThirdPage], $layout->removedTexts);
        self::assertSame([], $layout->rotatedWords);
        self::assertSame([0 => $shortfall], $layout->wordBoxShortfalls);
    }

    public function testListsTurnedNumbersThatRiseFromPageToPageAsPageNumbers(): void
    {
        $contentsOfPages = array_map(static fn(int $number): string => self::SENTENCE . "<text top=\"300\" left=\"50\" width=\"0\" height=\"12\" font=\"0\">$number</text>", [5, 6, 7]);

        self::assertEquals(
            [new RemovedText(1, '5', RemovalReason::PageNumber), new RemovedText(2, '6', RemovalReason::PageNumber), new RemovedText(3, '7', RemovalReason::PageNumber)],
            $this->reader->read($this->xml($contentsOfPages))->removedTexts,
        );
    }

    public function testARunOfTurnedPageNumbersStaysOutOfTheRotatedWordsOfAPageWithWordBoxes(): void
    {
        $contentsOfPages = array_map(static fn(int $number): string => self::SENTENCE . "<text top=\"700\" left=\"860\" width=\"0\" height=\"12\" font=\"0\">$number</text>", [5, 6, 7]);
        $contentsOfPages[0] .= self::LABEL;
        $boxes = new PageWordBoxes([$this->lineOfOneWord('5', 850.0, 703.0, 862.0, 709.6), ...$this->boxesOfTheLabel()->lines]);
        $layout = $this->reader->read($this->xml($contentsOfPages), null, $this->answer([0 => $boxes]));

        self::assertSame([['Strasse']], array_map(RotatedWord::textsOfLines(...), $layout->rotatedWords));
        self::assertEquals(
            [new RemovedText(1, '5', RemovalReason::PageNumber), new RemovedText(2, '6', RemovalReason::PageNumber), new RemovedText(3, '7', RemovalReason::PageNumber)],
            $layout->removedTexts,
        );
    }

    public function testKeepsARotatedLineOfWhichOnlyAPieceIsFurniture(): void
    {
        // The tab "BKB" goes on with a bold piece, which is no furniture, on the first page.
        $line = new BoxedLine(850.0, 640.0, 862.0, 709.6, [new BoxedWord('BKB', 850.0, 680.0, 862.0, 709.6), new BoxedWord('Anhang', 850.0, 640.0, 862.0, 676.0)]);
        $pages = [self::SENTENCE . self::TAB . '<text top="666" left="860" width="0" height="12" font="0"><b>Anhang</b></text>', self::SENTENCE . self::TAB, self::SENTENCE . self::TAB];
        $layout = $this->reader->read($this->xml($pages), null, $this->answer([0 => new PageWordBoxes([$line])]));

        self::assertSame(['BKB Anhang'], RotatedWord::textsOfLines($layout->rotatedWords[0]));
        self::assertEquals(
            [new RemovedText(2, 'BKB', RemovalReason::MarginFurniture), new RemovedText(3, 'BKB', RemovalReason::MarginFurniture)],
            $layout->removedTexts,
        );
    }

    public function testKeepsEveryRotatedLineThatFurnitureJoinsWithAStayingOne(): void
    {
        // Furniture: one fragment that holds the starts of both lines, and the end of the second line. The bold end of
        // the first line, on the first page only, is none.
        $firstLine = new BoxedLine(47.1, 640.0, 63.7, 750.0, [new BoxedWord('First', 47.1, 706.0, 63.7, 750.0), new BoxedWord('header', 47.1, 640.0, 63.7, 700.0)]);
        $secondLine = new BoxedLine(62.1, 650.0, 78.7, 750.0, [new BoxedWord('second', 62.1, 690.0, 78.7, 750.0), new BoxedWord('line', 62.1, 650.0, 78.7, 684.0)]);
        $furniture = '<text top="737" left="60" width="15" height="17" font="0">First second</text><text top="670" left="75" width="0" height="17" font="0">line</text>';
        $pages = [self::SENTENCE . $furniture . '<text top="686" left="60" width="0" height="17" font="0"><b>header</b></text>', self::SENTENCE . $furniture, self::SENTENCE . $furniture];
        $layout = $this->reader->read($this->xml($pages), null, $this->answer([0 => new PageWordBoxes([$firstLine, $secondLine])]));

        self::assertSame(['First header', 'second line'], RotatedWord::textsOfLines($layout->rotatedWords[0]));
        self::assertEquals(
            [
                new RemovedText(2, 'First second', RemovalReason::MarginFurniture),
                new RemovedText(2, 'line', RemovalReason::MarginFurniture),
                new RemovedText(3, 'First second', RemovalReason::MarginFurniture),
                new RemovedText(3, 'line', RemovalReason::MarginFurniture),
            ],
            $layout->removedTexts,
        );
    }

    public function testFurnitureWinsOverTheWordBoxesThatTakeItForUprightText(): void
    {
        $number = '<text top="300" left="60" width="0" height="12" font="0">6</text>';
        $textThatNeedsTheBoxes = '<text top="600" left="400" width="0" height="12" font="0">Gasse</text>';
        $boxes = new PageWordBoxes([$this->lineOfOneWord('a6b', 52.0, 300.0, 70.0, 312.0)]);
        $layout = $this->reader->read($this->xml([self::SENTENCE . $number . $textThatNeedsTheBoxes, self::SENTENCE . $number, self::SENTENCE . $number]), null, $this->answer([0 => $boxes]));

        self::assertSame(['Ein gewöhnlicher Satz.'], $this->textsOf($layout));
        self::assertEquals(
            [
                new RemovedText(1, '6', RemovalReason::MarginFurniture),
                new RemovedText(1, 'Gasse', RemovalReason::Rotated),
                new RemovedText(2, '6', RemovalReason::MarginFurniture),
                new RemovedText(3, '6', RemovalReason::MarginFurniture),
            ],
            $layout->removedTexts,
        );
    }

    /**
     * @return list<string>
     */
    private function pagesWithATabAndALabelOnTheFirst(): array
    {
        return [self::SENTENCE . self::TAB . self::LABEL, self::SENTENCE . self::TAB, self::SENTENCE . self::TAB];
    }

    /**
     * @return list<RemovedText> the tab on each of three pages
     */
    private function tabsAsMarginFurniture(): array
    {
        return array_map(static fn(int $page): RemovedText => new RemovedText($page, 'BKB', RemovalReason::MarginFurniture), [1, 2, 3]);
    }

    private function readRecordedPage(string $name): PdfLayout
    {
        $boxes = new WordBoxReader()->readPages((string) file_get_contents(self::fixturePath($name) . '.bbox.xhtml'), 0);

        return $this->reader->read($this->recordedXml($name), null, $this->answer($boxes));
    }

    private function recordedXml(string $name): string
    {
        return (string) file_get_contents(self::fixturePath($name) . '.xml');
    }

    private static function fixturePath(string $name): string
    {
        return __DIR__ . '/../../fixtures/word-boxes/' . $name;
    }

    /**
     * @param array<int, PageWordBoxes> $boxesByPageIndex
     *
     * @return \Closure(): WordBoxScan
     */
    private function answer(array $boxesByPageIndex): \Closure
    {
        return static fn(): WordBoxScan => new WordBoxScan($boxesByPageIndex, []);
    }

    private function boxesOfTheLabel(): PageWordBoxes
    {
        return new PageWordBoxes([$this->lineOfOneWord('Strasse', ...self::BOX_OF_THE_LABEL)]);
    }

    private function lineOfOneWord(string $text, float $left, float $top, float $right, float $bottom): BoxedLine
    {
        return new BoxedLine($left, $top, $right, $bottom, [new BoxedWord($text, $left, $top, $right, $bottom)]);
    }

    /**
     * @return list<string> the lines of the first page
     */
    private function textsOf(PdfLayout $layout): array
    {
        return array_map(static fn(LayoutLine $line): string => $line->text, $layout->pages[0]->lines);
    }

    /**
     * @return list<RemovalReason>
     */
    private function reasonsOf(PdfLayout $layout): array
    {
        return array_map(static fn(RemovedText $removed): RemovalReason => $removed->reason, $layout->removedTexts);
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
