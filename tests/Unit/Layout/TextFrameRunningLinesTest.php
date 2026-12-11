<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\RunningRows;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TextFrameAnalysis;
use PdfReader\Layout\TextFrames;
use PHPUnit\Framework\TestCase;

/**
 * Running lines are found by the identity of their text before the frame is measured: the first or the last row of a page whose
 * text is the first or last row of enough pages is page furniture, wherever it stands and however it is set.
 */
final class TextFrameRunningLinesTest extends TestCase
{
    private const BODY_TEXT = 'Dies ist eine Zeile Fliesstext im Dokument';

    public function testALetterheadThatStandsLowerOnTheFirstPageIsRunningOnAllThreePages(): void
    {
        // 24.5111.02: bold 17 px at 91 on page 1 (110 above the address), bold 12 px at 75 on pages 2 and 3.
        $pages = [
            $this->page([$this->row('Regierungsrat des Kantons Basel-Stadt', 91.0, size: 17.0, bold: true), ...$this->bodyRows(25, 216.0, 'a')]),
            $this->page([$this->row('Regierungsrat des Kantons Basel-Stadt', 75.0, size: 12.0, height: 11.0, bold: true), ...$this->bodyRows(25, 109.0, 'b')]),
            $this->page([$this->row('Regierungsrat des Kantons Basel-Stadt', 75.0, size: 12.0, height: 11.0, bold: true), ...$this->bodyRows(25, 109.0, 'c')]),
        ];

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInHeaderZone(0, 91.0, 15.0));
        self::assertTrue($frames->isInHeaderZone(1, 75.0, 11.0));
        self::assertTrue($frames->isInHeaderZone(2, 75.0, 11.0));
        self::assertSame(216.0, $frames->measuredFrameOfPage(0)?->top);
        self::assertSame(109.0, $frames->measuredFrameOfPage(1)?->top);
    }

    public function testATextThatIsTheFirstRowOfTwoPagesOnlyIsNoRunningLine(): void
    {
        $pages = [
            $this->page([$this->row('Regierungsrat des Kantons Basel-Stadt', 91.0, size: 17.0, bold: true), ...$this->bodyRows(25, 216.0, 'a')]),
            $this->page([$this->row('Regierungsrat des Kantons Basel-Stadt', 75.0, size: 12.0, height: 11.0), ...$this->bodyRows(25, 109.0, 'b')]),
            $this->page($this->bodyRows(25, 109.0, 'c')),
        ];

        self::assertFalse($this->analyse($pages)->isInHeaderZone(0, 91.0, 15.0));
    }

    public function testAHeaderSetSmallerAndCloseAboveTheTextIsRunningEvenWhenTheTableHeadRepeatsBelowIt(): void
    {
        // 23.5237.03: the header (14 px) stands 16 px above the column heads (17 px) that repeat on every page as well.
        $frames = $this->analyse($this->pagesOfHeaderAndTableHead());

        self::assertTrue($frames->isInHeaderZone(4, 66.0, 18.0));
        self::assertFalse($frames->isInHeaderZone(4, 100.0, 23.0));
        self::assertSame(100.0, $frames->measuredFrameOfPage(4)?->top);
    }

    public function testAHeaderIsRunningOnThePagesWhereItStandsCloseToTextOfItsSizeWhenItIsSetApartOnMostPages(): void
    {
        // 23.5237.03 p13: no table head under the header, the text of 14 px starts 22 px below it.
        $pages = array_map(fn(int $index): PageFragments => $index < 5
            ? $this->page([$this->row('Grosser Rat des Kantons Basel-Stadt, Kommission', 66.0, size: 14.0), $this->row('Geltendes Recht Version Ratschlag', 100.0, size: 17.0, height: 23.0, bold: true), ...$this->bodyRows(25, 139.0, (string) $index)])
            : $this->page([$this->row('Grosser Rat des Kantons Basel-Stadt, Kommission', 66.0, size: 14.0), ...$this->bodyRows(25, 106.0, (string) $index, size: 14.0)]), range(0, 7));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInHeaderZone(6, 66.0, 18.0));
        self::assertSame(106.0, $frames->measuredFrameOfPage(6)?->top);
    }

    public function testAHeaderOfTwoRowsSetLikeTheTextIsRunningAsAWhole(): void
    {
        // 26.5272.02: two rows of 12 px (the second bold), 2 px apart, 143 px above the title; on page 1 the rows stand elsewhere.
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            $this->row('Grosser Rat des Kantons Basel-Stadt', 44.0 + 18.0 * ($index === 0), size: 12.0, height: 13.0),
            $this->row('Wahlvorbereitungskommission', 59.0 + 30.0 * ($index === 0), size: 12.0, height: 13.0, bold: true),
            $this->row('Antrag ' . chr(65 + $index), 215.0, size: 21.0, height: 23.0, bold: true),
            ...$this->bodyRows(20, 249.0, (string) $index),
        ]), range(0, 3));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInHeaderZone(2, 44.0, 13.0));
        self::assertTrue($frames->isInHeaderZone(2, 59.0, 13.0));
        self::assertFalse($frames->isInHeaderZone(2, 215.0, 23.0));
    }

    public function testAHeaderDrawnTwiceInTwoLayersIsRunningInBothPlaces(): void
    {
        // bs-budget-2027 p18: the header of the page before shines through at 19, the header of the page at 76.
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            ...($index === 4 ? [$this->row('2 1 Übersicht', 19.0, size: 11.0, height: 13.0, bold: true)] : []),
            $this->row((string) (10 + $index) . ' 1 Übersicht', 76.0, size: 10.0, height: 10.0, bold: true),
            $this->row('Abweichungen ' . chr(65 + $index), 174.0, size: 11.0, height: 13.0, bold: true),
            ...$this->bodyRows(25, 218.0, (string) $index, size: 11.0),
        ]), range(0, 7));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInHeaderZone(4, 19.0, 13.0));
        self::assertTrue($frames->isInHeaderZone(4, 76.0, 10.0));
        self::assertSame(174.0, $frames->measuredFrameOfPage(4)?->top);
    }

    public function testTheRunningHeaderOfAChapterUnderTheCoveredLayerOfTheHeaderBeforeIsNoHeadingOnARealPage(): void
    {
        // bs-budget-2027 p18: "2 1 Übersicht" shines through at 19, the running header "16 1 Übersicht" (bold, 10 px against 11 px) stands at 76.
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/frames/bs-budget-2027-p16-p20.xml');
        $layout = new \PdfReader\Layout\PopplerXmlLayoutReader()->read($xml);
        $frames = $layout->textFrames;

        self::assertNotNull($frames);
        self::assertTrue($frames->isInHeaderZone(2, 76.0, 10.0));
        self::assertTrue($frames->isInHeaderZone(2, 19.0, 13.0));
        // p16: the axis value "700" of a chart among the first rows is no page number.
        self::assertFalse($frames->isRunningPageNumber(0, 229.0, 9.0));
    }

    public function testAPageNumberAboveARunningLabelAtTheFootIsRunningWhateverItsGapToTheTable(): void
    {
        // bl-afp-2027-2030 p405: "403" 20 px under the table, the label "Anhang" under it.
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            ...$this->bodyRows(25, 100.0, (string) $index),
            $this->row((string) (400 + $index), 601.0, size: 18.0, height: 20.0, left: 400.0),
            $this->row('Anhang', 628.0, size: 21.0, height: 22.0, bold: true),
        ]), range(0, 7));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInFooterZone(3, 601.0, 20.0));
        self::assertTrue($frames->isInFooterZone(3, 628.0, 22.0));
        self::assertTrue($frames->isRunningPageNumber(3, 601.0, 20.0));
    }

    public function testAChapterNumeralBehindThePageNumberOfAChapterOpenerIsNoRunningLine(): void
    {
        // bs-budget-2027 p11: the page number "9" at 76, the chapter numeral "1" (275 px) and the title "Übersicht" (69 px).
        $pages = array_map(fn(int $index): PageFragments => $index === 4
            ? $this->page([$this->row('9', 76.0, size: 10.0, height: 10.0, bold: true), $this->row('1', 222.0, size: 275.0, height: 258.0, bold: true), $this->row('Übersicht', 446.0, size: 69.0, height: 65.0, bold: true)])
            : $this->page([$this->row((string) (5 + $index), 76.0, size: 10.0, height: 10.0, bold: true), ...$this->bodyRows(25, 172.0, (string) $index)]), range(0, 7));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isRunningPageNumber(4, 76.0, 10.0));
        self::assertFalse($frames->isInHeaderZone(4, 222.0, 258.0));
        self::assertFalse($frames->isInHeaderZone(4, 446.0, 65.0));
    }

    public function testTheTitleRowOfASpreadWithPageNumbersAboveTheRunningHeaderIsPartOfTheChainOnARealPage(): void
    {
        // bvb p11 (the fourth page of the extract of the pages 6, 8, 10 and 11): "12 Linienstatistik Basler Verkehrs-Betriebe ... 13" at 16, "Geschäftsbericht 2025" (drawn twice) at 59.
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/frames/gr-26.0720.01-bvb-gb-p6-p8-p10-p11.xml');
        $frames = new \PdfReader\Layout\PopplerXmlLayoutReader()->read($xml)->textFrames;

        self::assertNotNull($frames);
        self::assertTrue($frames->isInHeaderZone(3, 59.0, 12.0));
        self::assertSame(109.0, $frames->frameOfPage(3)?->top);
    }

    public function testTheKeyOfARunningLineIgnoresThePageNumbersAtItsEndsAndASecondCopy(): void
    {
        // bvb p26 and p27: "44Finanzen..." on a single page, "42Finanzen...Finanzen...43" on a spread, both drawn twice by the layout.
        $single = RunningRows::keyOfText('44FinanzenBasler Verkehrs-Betriebe');
        $spread = RunningRows::keyOfText('42FinanzenBasler Verkehrs-BetriebeFinanzenBasler Verkehrs-Betriebe43');

        self::assertSame($single, $spread);
        self::assertSame('0', RunningRows::keyOfText('12'));
    }

    public function testAPageNumberAboveALabelThatRunsOnFewPagesIsStillAPageNumber(): void
    {
        // bl-afp-2027-2030: the label "Anhang" stands on a tenth of the pages only, the page number "403" above it on every page.
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            ...$this->bodyRows(25, 100.0, (string) $index),
            $this->row((string) (400 + $index), 601.0, size: 12.0, height: 14.0, left: 400.0),
            ...($index < 4 ? [$this->row('Anhang', 628.0, size: 21.0, height: 22.0, bold: true)] : []),
        ]), range(0, 19));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isRunningPageNumber(1, 601.0, 14.0));
        self::assertTrue($frames->isRunningPageNumber(10, 601.0, 14.0));
    }

    public function testANumberAboveALabelThatFitsNoSequenceOfPagesIsNoPageNumber(): void
    {
        // bs-budget-2027 p16: the axis value "700" of a chart stands above a label at the foot, and no other page has such a number.
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            ...$this->bodyRows(25, 100.0, (string) $index),
            ...($index === 5 ? [$this->row('700', 601.0, size: 12.0, height: 14.0, left: 400.0), $this->row('Anhang', 628.0, size: 21.0, height: 22.0, bold: true)] : []),
        ]), range(0, 19));

        $frames = $this->analyse($pages);

        self::assertFalse($frames->isRunningPageNumber(5, 601.0, 14.0));
    }

    public function testATitleSetAsLargeAsTheTextDirectlyAboveItStaysInsideTheFrameEvenWhenItRepeatsOnEveryPage(): void
    {
        // zh budget p4 to p11: the table title is the first row of every page and part of the table.
        $pages = array_map(fn(int $index): PageFragments => $this->page([$this->row('Erfolgsrechnung', 100.0), ...$this->bodyRows(25, 122.0, (string) $index)]), range(0, 5));

        $frames = $this->analyse($pages);

        self::assertFalse($frames->isInHeaderZone(2, 100.0, 18.0));
        self::assertSame(100.0, $frames->measuredFrameOfPage(2)?->top);
    }

    public function testTheTitleOfTheSamePageDrawnAgainUnderTheRunningHeaderIsRunningToo(): void
    {
        // zh budget p3 to p11: "Budgetentwurf 2027" runs at the top (small, bold), and the same words stand again, drawn twice, as the title of the table (large, bold, 28 px below).
        $pages = array_map(fn(int $index): PageFragments => $this->page([
            $this->row('Anhang 2', 16.0, size: 18.0, height: 21.0, bold: true),
            $this->row('Budgetentwurf 2027', 35.0, size: 14.0, height: 16.0, bold: true),
            $this->row('Budgetentwurf 2027Budgetentwurf 2027', 79.0, size: 18.0, height: 21.0, bold: true),
            ...$this->bodyRows(25, 104.0, (string) $index, size: 12.0),
        ]), range(0, 7));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInHeaderZone(3, 79.0, 21.0));
        self::assertSame(104.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testARunningHeaderIsRemovedOnPagesOfAnotherHeightThatHaveNoFrame(): void
    {
        $pages = array_map(fn(int $index): PageFragments => $this->page([$this->row('Kopfzeile des Berichts', 20.0, size: 12.0, height: 11.0), ...$this->bodyRows(25, 100.0, (string) $index)]), range(0, 4));
        $pages[] = new PageFragments(1262.0, 892.0, [$this->row('Kopfzeile des Berichts', 20.0, size: 12.0, height: 11.0), $this->row('Eine Zeile', 100.0)]);
        $pages[] = new PageFragments(1262.0, 892.0, [$this->row('Kopfzeile des Berichts', 20.0, size: 12.0, height: 11.0), $this->row('Noch eine Zeile', 100.0)]);

        $frames = $this->analyse($pages);

        self::assertFalse($frames->hasFrame(5));
        self::assertTrue($frames->isInHeaderZone(5, 20.0, 11.0));
    }

    public function testAPageNumberRightUnderTheTextWithoutAGapIsRunning(): void
    {
        // bl-afp: the number stands under the last row of the text, as large as the text.
        $pages = array_map(fn(int $index): PageFragments => $this->page([...$this->bodyRows(25, 100.0, (string) $index), $this->row((string) (180 + $index), 601.0, left: 400.0)]), range(0, 5));

        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInFooterZone(2, 601.0, 18.0));
        self::assertTrue($frames->isRunningPageNumber(2, 601.0, 18.0));
    }

    public function testALoneNumberAtTheTopOfOnePageIsAPageNumber(): void
    {
        $pages = array_map(fn(int $index): PageFragments => $this->page([...($index === 1 ? [$this->row('2', 40.0, size: 10.0, height: 11.0)] : []), ...$this->bodyRows(25, 100.0, (string) $index)]), range(0, 3));

        self::assertTrue($this->analyse($pages)->isRunningPageNumber(1, 40.0, 11.0));
    }

    public function testTheFrameOfAParityIsNotSetByOneFirstPageAloneWhenThereAreFewFullPages(): void
    {
        // 25.2064.01: a letter page with its letterhead and five pages of another layout; the frame of the document comes from the five.
        $pages = [
            $this->page([...$this->bodyRows(40, 90.0, 'a')]),
            $this->page($this->bodyRows(30, 188.0, 'b')),
            $this->page($this->bodyRows(30, 188.0, 'c')),
            $this->page($this->bodyRows(30, 188.0, 'd')),
            $this->page($this->bodyRows(12, 188.0, 'e')),
        ];

        $frames = $this->analyse($pages);

        self::assertSame(188.0, $frames->frameOfPage(4)?->top);
    }

    public function testEachGroupOfPagesOfOneHeightHasItsOwnFrameOfTheDocument(): void
    {
        $portrait = array_map(fn(int $index): PageFragments => new PageFragments(892.0, 1262.0, [...$this->bodyRows(25, 100.0, (string) $index)]), range(0, 3));
        $landscape = array_map(fn(int $index): PageFragments => new PageFragments(1262.0, 892.0, [...$this->bodyRows(25, 66.0, 'l' . $index)]), range(0, 3));
        // the page 4 of the landscape group has too little text for a frame of its own: it takes the frame of its group.
        $landscape[3] = new PageFragments(1262.0, 892.0, [$this->row('Kurz', 66.0)]);

        $frames = $this->analyse([...$portrait, ...$landscape]);

        self::assertSame(100.0, $frames->frameOfPage(0)?->top);
        self::assertSame(66.0, $frames->frameOfPage(7)?->top);
    }

    public function testRunningRowsNeedThreePagesAndAQuarterOfThePages(): void
    {
        $rowsOfPage = array_map(fn(int $index): array => [[$this->row($index < 3 ? 'Kopf 1' . $index : 'Seite ' . $index, 20.0)], [$this->row('Text ' . chr(65 + $index), 100.0)]], range(0, 19));

        $runningRows = RunningRows::ofPages($rowsOfPage, static fn(): bool => false);

        self::assertSame(0, $runningRows->countRunningRowsAtTop($rowsOfPage[0]));
        self::assertSame(1, $runningRows->countRunningRowsAtTop($rowsOfPage[10]));
        self::assertSame(0, $runningRows->countRunningRowsAtBottom($rowsOfPage[10]));
    }

    /**
     * @return list<PageFragments>
     */
    private function pagesOfHeaderAndTableHead(): array
    {
        return array_map(fn(int $index): PageFragments => $this->page([
            $this->row('Grosser Rat des Kantons Basel-Stadt, Kommission', 66.0, size: 14.0),
            $this->row('Geltendes Recht Version Ratschlag', 100.0, size: 17.0, height: 23.0, bold: true),
            ...$this->bodyRows(25, 139.0, (string) $index),
        ]), range(0, 7));
    }

    /**
     * @param list<PageFragments> $pages
     */
    private function analyse(array $pages): TextFrames
    {
        return new TextFrameAnalysis()->analyse($pages);
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private function page(array $fragments): PageFragments
    {
        return new PageFragments(892.0, 1262.0, $fragments);
    }

    /**
     * @return list<TextFragment>
     */
    private function bodyRows(int $count, float $firstTop, string $variant, float $size = 17.0): array
    {
        return array_map(fn(int $index): TextFragment => $this->row(self::BODY_TEXT . $variant . $index, $firstTop + $index * 20.0, size: $size), range(0, $count - 1));
    }

    private function row(string $text, float $top, float $size = 17.0, float $height = 18.0, bool $bold = false, float $left = 100.0): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, 700.0, $height, $size, $bold);
    }
}
