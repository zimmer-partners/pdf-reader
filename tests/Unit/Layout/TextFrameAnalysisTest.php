<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\BodyTextStyle;
use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\RowMeasure;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TextFrameAnalysis;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

final class TextFrameAnalysisTest extends TestCase
{
    /** A row of body text that is a line of a paragraph, not a page number or a label, has at least this many characters. */
    private const MIN_CHARACTERS_OF_A_PARAGRAPH_ROW = 25;

    /** A paragraph row stands between these shares of the page height; rows nearer to an edge may be a header or a footer set like the body. */
    private const PARAGRAPH_AREA_FROM_SHARE = 0.11;
    private const PARAGRAPH_AREA_TO_SHARE = 0.9;

    private const BODY_TEXT = 'Dies ist eine Zeile Fliesstext im Dokument';

    public function testTheFrameEdgesAreThoseOfTheBodyRowsAndHeaderAndNumberAreInTheZones(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Kopfzeile des Berichts', top: 40.0, fontSize: 12.0, height: 14.0),
            ...$this->bodyRows(30),
            $this->row('12', top: 750.0, fontSize: 12.0, height: 14.0),
        ]));

        $frame = $frames->frameOfPage(3);

        self::assertNotNull($frame);
        self::assertSame(100.0, $frame->top);
        self::assertSame(698.0, $frame->bodyBottom);
        self::assertSame(698.0, $frame->textBottom);
        self::assertSame(100.0, $frame->left);
        self::assertSame(700.0, $frame->right);
        self::assertTrue($frames->isInHeaderZone(3, 40.0, 14.0));
        self::assertTrue($frames->isInFooterZone(3, 750.0, 14.0));
        self::assertFalse($frames->isInHeaderZone(3, 300.0, 18.0));
        self::assertFalse($frames->isInFooterZone(3, 300.0, 18.0));
    }

    public function testATableSetSmallerUnderTheBodyTextAfterAGapIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20),
            ...array_map(fn(int $k): TextFragment => $this->row('Betriebsaufwand ' . $k, top: 540.0 + $k * 16.0, fontSize: 10.0, height: 14.0), range(0, 5)),
        ]));

        self::assertSame(634.0, $frames->frameOfPage(0)?->textBottom);
        self::assertFalse($frames->isInFooterZone(0, 620.0, 14.0));
    }

    public function testATableSetSmallerAboveTheBodyTextAfterAGapIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...array_map(fn(int $k): TextFragment => $this->row('Betriebsaufwand ' . $k . chr(65 + $pageIndex), top: 140.0 + $k * 16.0, fontSize: 10.0, height: 14.0), range(0, 3)),
            ...$this->bodyRows(20, firstTop: 250.0),
        ]));

        self::assertSame(140.0, $frames->frameOfPage(0)?->top);
        self::assertFalse($frames->isInHeaderZone(0, 140.0, 14.0));
    }

    public function testARunningHeaderSetLikeTheBodyAndRepeatedOnEveryPageIsNoPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Anhang 2', top: 20.0),
            $this->row('Budgetentwurf ' . (2026 + $pageIndex), top: 40.0),
            ...$this->bodyRows(20, firstTop: 100.0),
        ]));

        self::assertSame(100.0, $frames->measuredFrameOfPage(3)?->top);
        self::assertTrue($frames->isInHeaderZone(3, 40.0, 18.0));
    }

    public function testAPageNumberSetLikeTheBodyAndRepeatedOnEveryPageIsNoPartOfTheTextBelow(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, firstTop: 100.0),
            $this->row((string) (361 + $pageIndex), top: 560.0),
        ]));

        self::assertSame(498.0, $frames->measuredFrameOfPage(3)?->bodyBottom);
        self::assertTrue($frames->isInFooterZone(3, 560.0, 18.0));
    }

    public function testARepeatedRowCloseToTheTextIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, firstTop: 100.0),
            $this->row('Legende', top: 500.0),
        ]));

        self::assertSame(518.0, $frames->measuredFrameOfPage(3)?->textBottom);
    }

    public function testAPageHeadingFarAboveTheTextIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Editorial ' . chr(65 + $pageIndex), top: 100.0, fontSize: 34.0, height: 36.0),
            ...$this->bodyRows(20, firstTop: 320.0),
        ]));

        self::assertSame(100.0, $frames->measuredFrameOfPage(3)?->top);
        self::assertFalse($frames->isInHeaderZone(3, 100.0, 36.0));
    }

    public function testALargePageNumeralAboveTheHeadingOfAChapterOpenerIsNoHeadingAndStaysOutsideTheFrame(): void
    {
        // gr-26.0720.01 page 10: the numeral "10" is set in 53 px, larger than any heading, but it is a page number;
        // it stands on one page only (the other pages of the document have none), so no repetition peels it.
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => $pageIndex !== 3 ? $this->bodyRows(20, firstTop: 174.0) : [
            new TextFragment('10', false, false, 16.0, 38.0, 95.0, 53.0, 53.0, false),
            new TextFragment('Geschäftsbericht 2025', false, false, 38.0, 171.0, 261.0, 11.0, 9.0, false),
            new TextFragment('Basler Verkehrs-Betriebe', false, false, 59.0, 171.0, 261.0, 11.0, 9.0, false),
            $this->row('Mitarbeiter', top: 109.0, fontSize: 34.0, height: 36.0),
            ...$this->bodyRows(20, firstTop: 174.0),
        ]));

        self::assertSame(109.0, $frames->measuredFrameOfPage(3)?->top);
        self::assertTrue($frames->isInHeaderZone(3, 16.0, 53.0));
    }

    public function testABoldTitleFarAboveTheTextIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Grafik ' . chr(65 + $pageIndex), top: 100.0, fontSize: 17.0, height: 20.0, bold: true),
            ...$this->bodyRows(20, firstTop: 320.0),
        ]));

        self::assertSame(100.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testABodySizedRunningHeaderThatRepeatsOnTwoPagesOnlyIsNoHeadingAndStaysInTheHeaderZone(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Kapitel ' . chr(65 + intdiv($pageIndex, 2)), top: 20.0),
            ...$this->bodyRows(20, firstTop: 320.0, variant: chr(65 + $pageIndex)),
        ]));

        self::assertSame(320.0, $frames->measuredFrameOfPage(3)?->top);
        self::assertTrue($frames->isInHeaderZone(3, 20.0, 18.0));
    }

    public function testAHeadingAfterSmallRunningHeaderRowsFarAboveTheTextIsPartOfTheTextAndTheSmallRowsAreNot(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Kapitel ' . chr(65 + $pageIndex), top: 20.0, fontSize: 9.0, height: 11.0),
            $this->row('Bericht ' . chr(65 + $pageIndex), top: 70.0, fontSize: 9.0, height: 11.0),
            $this->row('Titel ' . chr(65 + $pageIndex), top: 120.0, fontSize: 34.0, height: 36.0),
            ...$this->bodyRows(20, firstTop: 320.0),
        ]));

        self::assertSame(120.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testATitleBlockOfSixRowsFarAboveTheTextIsPartOfTheTextWithoutTheRowsInFrontOfTheTitle(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('12 Seite ' . chr(65 + $pageIndex), top: 20.0, fontSize: 40.0, height: 42.0),
            $this->row('Kopf ' . chr(65 + $pageIndex), top: 66.0, fontSize: 9.0, height: 11.0),
            $this->row('Titel ' . chr(65 + $pageIndex), top: 120.0, fontSize: 34.0, height: 36.0),
            $this->row('Spalten ' . chr(65 + $pageIndex), top: 180.0, fontSize: 22.0, height: 24.0),
            $this->row('Unterspalten ' . chr(65 + $pageIndex), top: 210.0, fontSize: 22.0, height: 24.0),
            $this->row('Tabellenkopf ' . chr(65 + $pageIndex), top: 240.0, fontSize: 22.0, height: 24.0),
            ...$this->bodyRows(20, firstTop: 420.0),
        ]));

        self::assertSame(120.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testASmallRepeatedRowDirectlyAboveALargerRowIsARunningHeaderEvenWithoutAGap(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Grosser Rat des Kantons Basel-Stadt', top: 80.0, fontSize: 14.0, height: 16.0),
            ...$this->bodyRows(20, firstTop: 98.0, variant: chr(65 + $pageIndex)),
        ]));

        self::assertSame(98.0, $frames->measuredFrameOfPage(3)?->top);
        self::assertTrue($frames->isInHeaderZone(3, 80.0, 16.0));
    }

    public function testARepeatedHeadingSetAsLargeAsTheTextDirectlyAboveItIsNotARunningHeader(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('FINANZIELLE ENTWICKLUNG', top: 80.0, fontSize: 17.0, height: 18.0),
            ...$this->bodyRows(20, firstTop: 100.0, variant: chr(65 + $pageIndex)),
        ]));

        self::assertSame(80.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testASmallRepeatedRowDirectlyBelowALargerRowIsARunningFooterEvenWithoutAGap(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, firstTop: 100.0, variant: chr(65 + $pageIndex)),
            $this->row('Seite ' . $pageIndex . ' von 12', top: 500.0, fontSize: 14.0, height: 16.0),
        ]));

        self::assertSame(498.0, $frames->measuredFrameOfPage(3)?->bodyBottom);
        self::assertTrue($frames->isInFooterZone(3, 500.0, 16.0));
    }

    public function testShortPagesDoNotPullTheBottomOfTheDocumentFrameUp(): void
    {
        $frames = $this->analyse($this->pagesLike(17, fn(int $pageIndex): array => match (true) {
            $pageIndex < 5 => $this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $pageIndex < 15 => $this->bodyRows(8, variant: chr(65 + $pageIndex)),
            default => $this->bodyRows(3, variant: chr(65 + $pageIndex)),
        }));

        self::assertSame(698.0, $frames->frameOfPage(16)?->bodyBottom);
    }

    public function testADateRowSetSmallerIsNoFootnoteButTheFootnoteAtTheFootOfARealPageIs(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-21.1729.02-p13-p18'));

        self::assertFalse($frames->isInFootnoteArea(3, 1087.0, 12.0), 'date 27.09.2022 under the text');
        self::assertTrue($frames->isInFootnoteArea(3, 1165.0, 8.0), 'footnote 1) SG 780.100');
    }

    public function testAFootnoteWithASuperscriptInsideItsLineIsOneFootnoteOnARealPage(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-24.1692.01-p6-p10'));

        self::assertTrue($frames->isInFootnoteArea(2, 1137.0, 10.0), 'Vgl. Hangartner/Kley ... Zürich 2023');
    }

    public function testAPrintStampSetSmallerIsNoFootnoteButTheFootnoteAtTheFootOfARealPageIs(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-24.1692.01-p35-p39'));

        self::assertFalse($frames->isInFootnoteArea(2, 514.0, 16.0), 'date 04.06.2026');
        self::assertTrue($frames->isInFootnoteArea(2, 1165.0, 8.0), 'footnote 5) SG 162.300');
    }

    public function testAPageNumberSetLikeTheBodyUnderTheFootnotesIsNoLastBodyRowOnARealPage(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-26.0508.01-p6-p10'));

        self::assertTrue($frames->isInFootnoteArea(2, 1164.0, 8.0), 'footnote 1) SG 494.300');
        self::assertTrue($frames->isInFooterZone(2, 1193.0, 18.0), 'page number 1');
    }

    public function testAHeadingFollowedByAGapOfLessThanTwiceTheRunGapKeepsTheLineAfterItInTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, variant: chr(65 + $pageIndex)),
            $this->row('Schluss ' . chr(65 + $pageIndex), top: 520.0, fontSize: 22.0, height: 24.0, bold: true),
            $this->row('Basel, im Mai ' . chr(65 + $pageIndex), top: 624.0),
        ]));

        self::assertSame(642.0, $frames->measuredFrameOfPage(3)?->textBottom);
    }

    public function testASmallRowAtTwoThirdsOfALineHeightBelowTheTextIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, variant: chr(65 + $pageIndex)),
            $this->row('Quelle ' . chr(65 + $pageIndex), top: 512.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertSame(526.0, $frames->measuredFrameOfPage(3)?->textBottom);
    }

    public function testAPageWithFourBodyRowsHasNoFrameAndOneWithFiveHas(): void
    {
        $frames = $this->analyse([
            $this->page($this->bodyRows(4)),
            $this->page($this->bodyRows(5)),
        ]);

        self::assertNull($frames->measuredFrameOfPage(0));
        self::assertNotNull($frames->measuredFrameOfPage(1));
    }

    public function testARunOfTwoBodyRowsAfterAGapIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, variant: chr(65 + $pageIndex)),
            ...$this->bodyRows(2, firstTop: 568.0, variant: 'Z' . chr(65 + $pageIndex)),
        ]));

        self::assertSame(606.0, $frames->measuredFrameOfPage(3)?->textBottom);
    }

    public function testExactlyThreePagesWithBodyTextGiveTheDocumentFrameToAPageWithoutText(): void
    {
        $frames = $this->analyse($this->pagesLike(4, fn(int $pageIndex): array => $pageIndex < 3
            ? $this->bodyRows(20, variant: chr(65 + $pageIndex))
            : $this->bodyRows(2, variant: 'Z')));

        self::assertSame(100.0, $frames->frameOfPage(3)?->top);
    }

    public function testAPageThatIsOnePointFivePercentTallerStillTakesTheDocumentFrameButOneThatIsThreePercentTallerDoesNot(): void
    {
        $tall = fn(float $height): PageFragments => new PageFragments(892.0, $height, $this->bodyRows(3));
        $full = fn(int $pageIndex): PageFragments => $this->page($this->bodyRows(20, variant: chr(65 + $pageIndex)));
        $frames = $this->analyse([$full(0), $full(1), $full(2), $full(3), $full(4), $tall(1262.0 * 1.015), $tall(1262.0 * 1.03)]);

        self::assertNotNull($frames->frameOfPage(5));
        self::assertNull($frames->frameOfPage(6));
    }

    public function testThreeSmallRowsAfterAGapBelowTheTextAreNoText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20, variant: chr(65 + $pageIndex)),
            ...array_map(fn(int $k): TextFragment => $this->row('Zeile ' . $k . chr(65 + $pageIndex), top: 540.0 + $k * 16.0, fontSize: 10.0, height: 14.0), range(0, 2)),
        ]));

        self::assertSame(498.0, $frames->measuredFrameOfPage(3)?->textBottom);
    }

    public function testAHeaderOfThreeRepeatedRowsIsCutAndOneOfFourIsNot(): void
    {
        $header = fn(int $rowCount, int $pageIndex): array => array_map(
            fn(int $k): TextFragment => $this->row('Kopf ' . $k . chr(65 + $k) . ' fest', top: 20.0 + $k * 18.0, fontSize: 12.0, height: 14.0),
            range(0, $rowCount - 1),
        );
        $three = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [...$header(3, $pageIndex), ...$this->bodyRows(20, firstTop: 110.0, variant: chr(65 + $pageIndex))]));
        $four = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [...$header(4, $pageIndex), ...$this->bodyRows(20, firstTop: 110.0, variant: chr(65 + $pageIndex))]));

        self::assertSame(110.0, $three->measuredFrameOfPage(3)?->top);
        self::assertSame(20.0, $four->measuredFrameOfPage(3)?->top);
    }

    public function testATitleBlockOfSevenRowsAboveTheTextIsNoPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...array_map(fn(int $k): TextFragment => $this->row('Titelzeile ' . $k . chr(65 + $pageIndex), top: 20.0 + $k * 30.0, fontSize: 24.0, height: 26.0), range(0, 6)),
            ...$this->bodyRows(20, firstTop: 400.0, variant: chr(65 + $pageIndex)),
        ]));

        self::assertSame(400.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testPagesWithAnEighthLessTextStillCountAsFullPagesForTheDocumentFrame(): void
    {
        $frames = $this->analyse($this->pagesLike(11, fn(int $pageIndex): array => match (true) {
            $pageIndex === 10 => $this->bodyRows(3),
            $pageIndex < 4 && $pageIndex % 2 === 0 => $this->bodyRows(30, variant: chr(65 + $pageIndex)),
            default => $this->bodyRows(26, variant: chr(65 + $pageIndex)),
        }));

        self::assertSame(618.0, $frames->frameOfPage(10)?->bodyBottom);
    }

    public function testAFootnoteNumberOfTwoDigitsStartsAFootnoteButOneOfFourDigitsDoesNot(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row('12 Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), top: 720.0, fontSize: 10.0, height: 12.0),
        ]));
        $four = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row('1234 Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), top: 720.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 720.0, 12.0));
        self::assertFalse($four->isInFootnoteArea(0, 720.0, 12.0));
    }

    public function testASecondFootnoteRowAtOneLineHeightContinuesTheFootnotesButOneAtThreeDoesNot(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row($this->footnoteText($pageIndex), top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('2 Zweite Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), top: 745.0, fontSize: 10.0, height: 12.0),
            $this->row('3 Dritte Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), top: 800.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 745.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 800.0, 12.0));
    }

    public function testARowWithTwoFragmentsFiveLineHeightsApartIsATableRowButOneAtOneAndAHalfIsAFootnote(): void
    {
        $wide = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            new TextFragment('1 Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), false, false, 720.0, 100.0, 200.0, 12.0, 10.0, false),
            new TextFragment('Rest ' . chr(65 + $pageIndex), false, false, 720.0, 290.0, 400.0, 12.0, 10.0, false),
        ]));
        $near = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            new TextFragment('1 Fussnote ' . str_repeat(chr(65 + $pageIndex), 5), false, false, 720.0, 100.0, 200.0, 12.0, 10.0, false),
            new TextFragment('Rest ' . chr(65 + $pageIndex), false, false, 720.0, 227.0, 400.0, 12.0, 10.0, false),
        ]));

        self::assertFalse($wide->isInFootnoteArea(0, 720.0, 12.0));
        self::assertTrue($near->isInFootnoteArea(0, 720.0, 12.0));
    }

    public function testARepeatedFooterWithLettersEndsTheChainOfFootnotes(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row($this->footnoteText($pageIndex), top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row($pageIndex . ' Geschäftsbericht 2025', top: 735.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertSame(732.0, $frames->measuredFrameOfPage(0)?->textBottom);
        self::assertFalse($frames->isInFootnoteArea(0, 735.0, 12.0));
    }

    public function testAShortRepeatedReferenceUnderTheTextStaysAFootnote(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row($pageIndex . ') SG ' . $pageIndex . '.1', top: 720.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 720.0, 12.0));
    }

    public function testASmallRowDirectlyAbove40PixelsIsNoTextWhenItDoesNotRepeat(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Kopf ' . str_repeat(chr(65 + $pageIndex), 4), top: 40.0, fontSize: 12.0, height: 14.0),
            ...$this->bodyRows(20, firstTop: 94.0, variant: chr(65 + $pageIndex)),
        ]));

        self::assertSame(94.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testASmallLineFarAboveTheTextIsStillNoText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Bericht ' . chr(65 + $pageIndex), top: 100.0, fontSize: 10.0, height: 12.0),
            ...$this->bodyRows(20, firstTop: 320.0),
        ]));

        self::assertSame(320.0, $frames->measuredFrameOfPage(3)?->top);
    }

    public function testALonelyRowSetLikeTheBodyAboveTheTextIsNoTextAndStaysInTheHeaderZone(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Kopfzeile im Stil des Fliesstexts ' . chr(65 + $pageIndex), top: 20.0),
            ...$this->bodyRows(30),
        ]));

        self::assertSame(100.0, $frames->frameOfPage(0)?->top);
        self::assertTrue($frames->isInHeaderZone(0, 20.0, 18.0));
    }

    public function testARowSetLikeTheBodyDirectlyAboveTheTextIsPartOfTheTextAndNeverInTheHeaderZone(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            $this->row('Titel im Stil des Fliesstexts', top: 80.0),
            ...$this->bodyRows(30),
        ]));

        self::assertSame(80.0, $frames->frameOfPage(0)?->top);
        self::assertFalse($frames->isInHeaderZone(0, 80.0, 18.0));
    }

    public function testFootnotesInASmallerSizeDirectlyBelowTheTextEndTheTextButNotTheBody(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row($this->footnoteText($pageIndex), top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('zweite Zeile der Fussnote ' . $this->footnoteText($pageIndex), top: 733.0, fontSize: 10.0, height: 12.0),
        ]));

        $frame = $frames->frameOfPage(0);

        self::assertSame(745.0, $frame?->textBottom);
        self::assertTrue($frames->isInFootnoteArea(0, 720.0, 12.0));
        self::assertTrue($frames->isInFootnoteArea(0, 733.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 600.0, 18.0));
        self::assertFalse($frames->isInFooterZone(0, 733.0, 12.0));
    }

    public function testFootnotesFarBelowTheTextAreFoundButTheFooterIsNot(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row($this->footnoteText($pageIndex), top: 860.0, fontSize: 10.0, height: 12.0),
            $this->row('Seite 7/8', top: 1000.0, fontSize: 14.0, height: 12.0),
        ]));

        self::assertSame(872.0, $frames->frameOfPage(0)?->textBottom);
        self::assertTrue($frames->isInFootnoteArea(0, 860.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 1000.0, 12.0));
        self::assertTrue($frames->isInFooterZone(0, 1000.0, 12.0));
    }

    public function testABarePageNumberInASmallerSizeBelowTheTextIsNotSweptIntoTheFootnoteArea(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row('12', top: 738.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertSame(698.0, $frames->frameOfPage(0)?->textBottom);
        self::assertFalse($frames->isInFootnoteArea(0, 738.0, 14.0));
        self::assertTrue($frames->isInFooterZone(0, 738.0, 14.0));
    }

    public function testEvenAndOddPagesGetTheirOwnDocumentFrames(): void
    {
        $frames = $this->analyse(array_map(
            fn(int $pageIndex): PageFragments => $this->page($this->bodyRows(30, firstTop: $pageIndex % 2 === 0 ? 100.0 : 140.0)),
            range(0, 11),
        ));

        self::assertSame(100.0, $frames->frameOfPage(0)?->top);
        self::assertSame(140.0, $frames->frameOfPage(1)?->top);
        self::assertSame(100.0, $frames->frameOfPage(10)?->top);
        self::assertSame(140.0, $frames->frameOfPage(11)?->top);
    }

    public function testAPageWithLittleBodyTextTakesTheFrameOfTheDocument(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[4] = $this->page([$this->row('Titelseite', top: 400.0), $this->row('Untertitel', top: 440.0)]);

        $frames = $this->analyse($pages);

        self::assertSame(100.0, $frames->frameOfPage(4)?->top);
        self::assertSame(698.0, $frames->frameOfPage(4)?->textBottom);
        self::assertTrue($frames->isInHeaderZone(4, 40.0, 18.0));
        self::assertFalse($frames->isInFootnoteArea(4, 720.0, 12.0));
    }

    public function testAPageWhoseTextReachesClearlyFurtherDownTakesItsOwnFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[5] = $this->page($this->bodyRows(33));

        $frames = $this->analyse($pages);

        self::assertSame(698.0, $frames->frameOfPage(4)?->textBottom);
        self::assertSame(758.0, $frames->frameOfPage(5)?->textBottom);
    }

    public function testAPageWhoseTextIsShiftedByLessThanALineHeightKeepsTheDocumentFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[5] = $this->page($this->bodyRows(30, firstTop: 108.0));

        $frame = $this->analyse($pages)->frameOfPage(5);

        self::assertSame(100.0, $frame?->top);
        self::assertSame(706.0, $frame->textBottom, 'the frame of the document, widened by the page');
    }

    public function testAPageWithAShorterTextNeverShrinksTheDocumentFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[5] = $this->page($this->bodyRows(12, firstTop: 160.0));

        $frame = $this->analyse($pages)->frameOfPage(5);

        self::assertSame(100.0, $frame?->top);
        self::assertSame(698.0, $frame->textBottom);
    }

    public function testAPageOfAnotherHeightWithoutEnoughBodyTextHasNoFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[6] = new PageFragments(1262.0, 892.0, [$this->row('Querformat', top: 100.0)]);
        $pages[7] = new PageFragments(892.0, 1262.0, [$this->row('Hochformat', top: 100.0)]);

        $frames = $this->analyse($pages);

        self::assertFalse($frames->hasFrame(6));
        self::assertFalse($frames->isInHeaderZone(6, 10.0, 18.0));
        self::assertTrue($frames->hasFrame(7));
    }

    public function testADocumentWithTooFewPagesWithBodyTextHasNoDocumentFrameButTheQualifiedPagesKeepTheirOwn(): void
    {
        $pages = $this->pagesLike(2, fn(): array => $this->bodyRows(30));
        $pages[] = $this->page([$this->row('Titel', top: 100.0)]);

        $frames = $this->analyse($pages);

        self::assertSame(100.0, $frames->frameOfPage(0)?->top);
        self::assertSame(698.0, $frames->frameOfPage(1)?->textBottom);
        self::assertFalse($frames->hasFrame(2));
        self::assertTrue($frames->isInHeaderZone(0, 10.0, 18.0));
    }

    public function testADocumentOfOnePageWithBodyTextHasItsOwnFrame(): void
    {
        $frames = $this->analyse([$this->page($this->bodyRows(30))]);

        self::assertSame(698.0, $frames->frameOfPage(0)?->textBottom);
    }

    public function testALandscapePageTakesOnlyItsOwnMeasureAndNeverTheEnvelopeWithTheDocumentFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[6] = new PageFragments(1262.0, 892.0, $this->bodyRows(20, firstTop: 150.0));

        $frame = $this->analyse($pages)->frameOfPage(6);

        self::assertSame(150.0, $frame?->top);
        self::assertSame(150.0 + 19 * 20.0 + 18.0, $frame->textBottom);
    }

    public function testAClosingHeadingWithTwoLinesAfterAHeadingGapIsPartOfTheText(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row('Schlussüberschrift ' . chr(65 + $pageIndex), top: 738.0, bold: true),
            $this->row('Erste Zeile des letzten Absatzes ' . chr(65 + $pageIndex), top: 760.0),
            $this->row('Zweite Zeile ' . chr(65 + $pageIndex), top: 780.0),
        ]));

        self::assertSame(798.0, $frames->frameOfPage(4)?->textBottom);
        self::assertFalse($frames->isInFooterZone(4, 780.0, 18.0));
    }

    public function testALastLineLowerThanTheDocumentFrameByLessThanALineIsNeverInTheFooterZone(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[4] = $this->page($this->bodyRows(30, firstTop: 114.0));

        $frames = $this->analyse($pages);

        self::assertFalse($frames->isInFooterZone(4, 694.0, 18.0));
        self::assertFalse($frames->isInHeaderZone(4, 114.0, 18.0));
    }

    public function testAHeadingAboveTheTextOfAPageThatStartsLowerStaysInsideTheFrame(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[4] = $this->page([$this->row('3. Kapitel', top: 100.0, fontSize: 24.0, height: 26.0, bold: true), ...$this->bodyRows(26, firstTop: 180.0)]);

        self::assertFalse($this->analyse($pages)->isInHeaderZone(4, 100.0, 26.0));
    }

    public function testAFooterSetSmallAndRepeatedOnManyPagesIsNeverAFootnote(): void
    {
        $pages = array_map(
            fn(int $pageNumber): PageFragments => $this->page([
                ...$this->bodyRows(30),
                $this->row($pageNumber . ' Geschäftsbericht 2025', top: 900.0, fontSize: 10.0, height: 12.0),
            ]),
            range(1, 12),
        );

        $frames = $this->analyse($pages);

        self::assertFalse($frames->isInFootnoteArea(3, 900.0, 12.0));
        self::assertTrue($frames->isInFooterZone(3, 900.0, 12.0));
    }

    public function testAFootnoteTextRepeatedOnTwoPagesOnlyIsStillAFootnote(): void
    {
        $pages = $this->pagesLike(12, fn(): array => $this->bodyRows(30));
        $pages[2] = $this->page([...$this->bodyRows(30), $this->row($this->footnoteText(0), top: 720.0, fontSize: 10.0, height: 12.0)]);
        $pages[3] = $this->page([...$this->bodyRows(30), $this->row($this->footnoteText(0), top: 720.0, fontSize: 10.0, height: 12.0)]);

        self::assertTrue($this->analyse($pages)->isInFootnoteArea(2, 720.0, 12.0));
    }

    public function testAPageFormRowUnderTheFootnotesIsNotChainedIntoThem(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row($this->footnoteText($pageIndex), top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('Seite 7/8', top: 735.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertSame(732.0, $frames->frameOfPage(0)?->textBottom);
        self::assertFalse($frames->isInFootnoteArea(0, 735.0, 12.0));
        self::assertTrue($frames->isInFooterZone(0, 735.0, 12.0));
    }

    public function testANumberRowUnderTheFootnotesIsNotChainedIntoThem(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row($this->footnoteText($pageIndex) . '.', top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('12', top: 735.0, fontSize: 10.0, height: 12.0),
        ]));

        self::assertSame(732.0, $frames->frameOfPage(0)?->textBottom);
    }

    public function testAShortRowWithANumberAndAWordBelowTheTextIsNoFootnoteStart(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row('7 ' . chr(65 + $pageIndex) . '.', top: 740.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertFalse($frames->isInFootnoteArea(0, 740.0, 14.0));
        self::assertSame(698.0, $frames->frameOfPage(0)?->textBottom);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function rowsThatNeedNoFootnoteStartProvider(): iterable
    {
        yield 'date' => ['23.04.2025 Beschluss des Regierungsrates'];
        yield 'print stamp' => ['17.08.2026, 13:38h Ausdruck des Dokuments'];
        yield 'number and hyphen' => ['30-Zielnetz der Verkehrsplanung'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rowsThatNeedNoFootnoteStartProvider')]
    public function testARowThatStartsWithANumberButNotWithAWordIsNoFootnoteStart(string $text): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row($text . ' ' . chr(65 + $pageIndex), top: 730.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertFalse($frames->isInFootnoteArea(0, 730.0, 14.0));
    }

    public function testAFootnoteThatCitesAPageNumberRightAfterItsNumberIsAFootnoteStart(): void
    {
        // bl-afp-2027-2030 page 114: "10   118. Geschäftsbericht Schweizerische Nationalbank 2025".
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            new TextFragment('10', false, false, 730.0, 85.0, 100.0, 14.0, 12.0, false),
            new TextFragment('118. Geschäftsbericht Schweizerische Nationalbank ' . chr(65 + $pageIndex), false, false, 730.0, 106.0, 500.0, 14.0, 12.0, false),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 730.0, 14.0));
    }

    public function testABareNumberAfterAFootnoteRowThatEndsASentenceIsAPageNumberAndEndsTheFootnotes(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row('1 Siehe die Botschaft des Regierungsrates ' . chr(65 + $pageIndex) . '.', top: 730.0, fontSize: 12.0, height: 14.0),
            $this->row((string) (20 + $pageIndex), top: 746.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 730.0, 14.0));
        self::assertFalse($frames->isInFootnoteArea(0, 746.0, 14.0));
    }

    public function testABareNumberAfterAFootnoteRowThatDoesNotEndASentenceContinuesTheFootnote(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row('1 Siehe Randnummern 7, 14 und ' . chr(65 + $pageIndex), top: 730.0, fontSize: 12.0, height: 14.0),
            $this->row((string) (20 + $pageIndex), top: 746.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 746.0, 14.0));
    }

    public function testARowWithANumberAndAWordIsAFootnoteStartBeforeAnArticleSign(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30, variant: chr(65 + $pageIndex)),
            $this->row('3 § 12 des Gesetzes ' . chr(65 + $pageIndex), top: 730.0, fontSize: 12.0, height: 14.0),
        ]));

        self::assertTrue($frames->isInFootnoteArea(0, 730.0, 14.0));
    }

    public function testATableUnderTheBodyTextWithNumberedRowsGivesNoFootnoteArea(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(20),
            ...array_merge(...array_map(
                fn(int $k): array => $this->columnRow($k . '06 Mobilien', '-652.0 0.0 100.0%', top: 520.0 + $k * 16.0),
                range(1, 6),
            )),
        ]));

        self::assertFalse($frames->isInFootnoteArea(0, 552.0, 14.0));
        self::assertFalse($frames->isInFootnoteArea(0, 600.0, 14.0));
    }

    public function testASynopsisRowOfTwoColumnsThatEachStartWithANumberIsNoFootnote(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            new TextFragment('1', false, false, 720.0, 98.0, 106.0, 12.0, 9.0, false),
            new TextFragment('Der Kanton kann ' . chr(65 + $pageIndex), false, false, 720.0, 106.0, 450.0, 18.0, 14.0, false),
            new TextFragment('1', false, false, 720.0, 455.0, 463.0, 12.0, 9.0, false),
            new TextFragment('Der Kanton kann ' . chr(65 + $pageIndex), false, false, 720.0, 463.0, 807.0, 18.0, 14.0, false),
        ]));

        self::assertFalse($frames->isInFootnoteArea(0, 720.0, 18.0));
    }

    public function testALineIsNeverInTheFooterZoneAndTheFootnoteAreaAtOnce(): void
    {
        $pages = $this->pagesLike(12, fn(int $pageIndex): array => [
            ...$this->bodyRows(30),
            $this->row($this->footnoteText($pageIndex), top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('zweite Zeile der Fussnote ' . $this->footnoteText($pageIndex), top: 733.0, fontSize: 10.0, height: 12.0),
        ]);
        $frames = $this->analyse($pages);

        self::assertTrue($frames->isInFootnoteArea(0, 720.0, 12.0), 'the page has a footnote area, so the loop below tests something');

        for ($top = 0.0; $top < 1262.0; $top += 5.0) {
            self::assertFalse($frames->isInFooterZone(0, $top, 12.0) && $frames->isInFootnoteArea(0, $top, 12.0), 'top ' . $top);
        }
    }

    public function testNoBodyRowOfARealPageLiesInTheHeaderOrTheFooterZone(): void
    {
        foreach (self::realFixtures() as $name) {
            $pages = LayoutFixture::wholePages($name);
            $frames = $this->analyse($pages);

            foreach ($pages as $pageIndex => $page) {
                $style = BodyTextStyle::ofPage($page);

                foreach (FragmentRows::of($page->fragments) as $row) {
                    $top = min(array_map(static fn(TextFragment $fragment): float => $fragment->top, $row));
                    $height = max(array_map(static fn(TextFragment $fragment): float => $fragment->height, $row));

                    if ($style !== null && $this->isBodyParagraphRow($row, $style, $page->height) && $frames->hasFrame($pageIndex)) {
                        $text = $name . ' page ' . ($pageIndex + 1) . ' row ' . $top . ': ' . $row[0]->text;
                        self::assertFalse($frames->isInHeaderZone($pageIndex, $top, $height), 'header ' . $text);
                        self::assertFalse($frames->isInFooterZone($pageIndex, $top, $height), 'footer ' . $text);
                    }
                }
            }
        }
    }

    public function testTheTableHeadingAndTheClosingSectionsOfRealPagesAreInsideTheFrame(): void
    {
        $report = $this->analyse(LayoutFixture::wholePages('bs-fkom-budget-2027-p8-p14'));
        $questions = $this->analyse(LayoutFixture::wholePages('efd-oecd-qa-2023-04-p1-p5'));

        self::assertFalse($report->isInHeaderZone(5, 104.0, 20.0));
        self::assertFalse($questions->isInFooterZone(0, 1131.0, 18.0));
        self::assertFalse($questions->isInFooterZone(2, 1029.0, 18.0));
    }

    public function testTheCoverOfARealBudgetTakesTheFrameOfTheDocument(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('bs-budget-2027-p10-p16'));

        self::assertTrue($frames->hasFrame(0));
        self::assertTrue($frames->hasFrame(1));
        self::assertFalse($frames->isInHeaderZone(2, 172.0, 22.0), 'heading of page 12');
        self::assertTrue($frames->isInHeaderZone(2, 76.0, 12.0), 'running header of page 12');
    }

    public function testThePageOfARealBudgetWithABoldLeadParagraphAndATableHasItsTextInsideTheFrame(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('bs-budget-2027-p176-p182'));

        self::assertFalse($frames->isInHeaderZone(4, 176.0, 17.0), 'heading of page 180');
        self::assertFalse($frames->isInHeaderZone(4, 251.0, 13.0), 'bold lead paragraph of page 180');
        self::assertTrue($frames->isInHeaderZone(4, 76.0, 10.0), 'running header of page 180');
        self::assertFalse($frames->isInFooterZone(4, 1080.0, 13.0), 'last table row of page 180');
    }

    public function testTheHeadingOfARealBudgetPageStandingFarAboveItsTextIsInsideTheFrame(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('bs-budget-2027-p10-p16'));

        self::assertFalse($frames->isInHeaderZone(2, 172.0, 18.0), 'heading of page 12');
        self::assertFalse($frames->isInHeaderZone(2, 232.0, 14.0), 'first paragraph of page 12');
        self::assertTrue($frames->isInHeaderZone(2, 76.0, 10.0), 'running header of page 12');
    }

    public function testTheHalvesOfARealSpreadHaveTheirHeaderAndTheirTextInsideOneFrame(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-26.0720.01-bvb-gb-p2-p8'));

        self::assertTrue($frames->isInHeaderZone(3, 16.0, 67.0), 'page number of page 5');
        self::assertTrue($frames->isInHeaderZone(3, 59.0, 12.0), 'running title of page 5');
        self::assertFalse($frames->isInHeaderZone(3, 323.0, 18.0), 'text of page 5');
        self::assertFalse($frames->isInFootnoteArea(3, 1100.0, 12.0));
    }

    public function testNoRowOfATableOfARealBudgetIsAFootnoteButTheNotesUnderATableOfARealReportAre(): void
    {
        $budget = $this->analyse(LayoutFixture::wholePages('bs-budget-2027-p176-p182'));
        $report = $this->analyse(LayoutFixture::wholePages('gr-26.0720.01-bvb-gb-p23-p27'));

        self::assertFalse($budget->isInFootnoteArea(1, 285.0, 14.0));
        self::assertFalse($budget->isInFootnoteArea(1, 551.0, 14.0));
        // bvb p25: five lines of notes under the table, the first at 844.
        self::assertTrue($report->isInFootnoteArea(2, 844.0, 12.0));
        self::assertTrue($report->isInFootnoteArea(2, 922.0, 12.0));
        self::assertFalse($report->isInFootnoteArea(2, 408.0, 11.0), 'a row of the table is no note');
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

    public function testTheTwoHalvesOfASpreadAreMeasuredTogether(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => $this->spreadRows(30, 35), width: 1785.0));

        $frame = $frames->frameOfPage(0);

        self::assertSame(100.0, $frame?->top);
        self::assertSame(100.0 + 34 * 20.0 + 18.0, $frame?->bodyBottom);
        self::assertSame(100.0, $frame?->left);
        self::assertSame(1600.0, $frame?->right);
    }

    public function testAnEmptyDocumentHasNoFrame(): void
    {
        self::assertFalse($this->analyse([])->hasFrame(0));
    }

    public function testAReportPageWithRunningHeaderAndFooterIsMeasuredOnRealPages(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('bs-fkom-budget-2027-p8-p14'));

        foreach ([1, 3, 6] as $pageIndex) {
            $frame = $frames->frameOfPage($pageIndex);

            self::assertEqualsWithDelta(104.0, $frame?->top, 2.0);
            self::assertGreaterThan(1070.0, $frame->bodyBottom);
            self::assertLessThan(1120.0, $frame->textBottom);
            self::assertTrue($frames->isInHeaderZone($pageIndex, 34.0, 13.0), 'running header');
            self::assertTrue($frames->isInFooterZone($pageIndex, 1193.0, 15.0), 'page number');
        }
    }

    public function testAHeadingAboveTheTextOfATablePageIsInsideTheRealFrame(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('bs-fkom-budget-2027-p8-p14'));

        self::assertLessThanOrEqual(131.0, $frames->frameOfPage(0)?->top);
        self::assertFalse($frames->isInHeaderZone(0, 131.0, 20.0));
        self::assertTrue($frames->isInHeaderZone(0, 34.0, 13.0));
    }

    public function testATitlePageOfARealDocumentTakesItsTitleIntoTheFrameAndTheFooterStaysOutside(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('efd-oecd-qa-2023-04-p1-p5'));

        self::assertLessThanOrEqual(268.0, $frames->frameOfPage(0)?->top);
        self::assertFalse($frames->isInHeaderZone(0, 304.0, 35.0));
        self::assertTrue($frames->isInHeaderZone(0, 51.0, 13.0));
        self::assertTrue($frames->isInFooterZone(0, 1199.0, 13.0));
        self::assertEqualsWithDelta(86.0, $frames->frameOfPage(1)?->top, 2.0);
    }

    public function testTheFootnotesOfARealPageFarBelowTheTextAreTheFootnoteAreaAndTheFooterIsNot(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-26.0720.01-bvb-gb-p34-p38'));

        self::assertFalse($frames->isInFootnoteArea(3, 976.0, 15.0), 'the last row of the body text');
        self::assertEqualsWithDelta(1159.0, $frames->frameOfPage(3)?->textBottom, 2.0);
        self::assertTrue($frames->isInFootnoteArea(3, 1136.0, 10.0));
        self::assertTrue($frames->isInFootnoteArea(3, 1149.0, 10.0));
        self::assertFalse($frames->isInFootnoteArea(3, 1201.0, 12.0));
        self::assertTrue($frames->isInFooterZone(3, 1201.0, 12.0));
        self::assertTrue($frames->isInHeaderZone(3, 60.0, 11.0));

        foreach ([0, 1, 2, 4] as $pageIndex) {
            self::assertFalse($frames->isInFootnoteArea($pageIndex, 1136.0, 10.0), 'page ' . $pageIndex);
        }
    }

    public function testASpreadOfARealReportIsMeasuredAcrossBothHalves(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-26.0720.01-bvb-gb-p8-p12'));

        $frame = $frames->frameOfPage(3);

        self::assertNotNull($frame);
        self::assertLessThan(60.0, $frame->left);
        self::assertGreaterThan(1500.0, $frame->right);
        self::assertTrue($frames->isInFootnoteArea(3, 1115.0, 12.0));
    }

    /**
     * @return string a footnote that differs from page to page (a footnote that repeats at one height is a footer)
     */
    private function footnoteText(int $pageIndex): string
    {
        return '1 Fussnote ' . str_repeat(chr(65 + $pageIndex), 5);
    }

    /**
     * @return list<string>
     */
    private static function realFixtures(): array
    {
        return [
            'efd-oecd-qa-2023-04-p1-p5',
            'bs-fkom-budget-2027-p8-p14',
            'gr-26.0720.01-bvb-gb-p34-p38',
            'gr-26.0720.01-bvb-gb-p2-p8',
            'bs-budget-2027-p10-p16',
            'bs-budget-2027-p176-p182',
        ];
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isBodyParagraphRow(array $row, BodyTextStyle $style, float $pageHeight): bool
    {
        $share = RowMeasure::topOf($row) / $pageHeight;
        $text = implode('', array_map(static fn(TextFragment $fragment): string => $fragment->text, $row));

        return $share > self::PARAGRAPH_AREA_FROM_SHARE && $share < self::PARAGRAPH_AREA_TO_SHARE
            && mb_strlen(trim($text)) >= self::MIN_CHARACTERS_OF_A_PARAGRAPH_ROW
            && $this->isMostlySetIn($row, $style);
    }

    /**
     * @param non-empty-list<TextFragment> $row
     */
    private function isMostlySetIn(array $row, BodyTextStyle $style): bool
    {
        $bodyCharacters = 0;
        $allCharacters = 0;

        foreach ($row as $fragment) {
            $length = mb_strlen(trim($fragment->text));
            $allCharacters += $length;
            $bodyCharacters += $style->matches($fragment) ? $length : 0;
        }

        return $allCharacters > 0 && $bodyCharacters * 2 >= $allCharacters;
    }

    /**
     * @param list<PageFragments> $pages
     */
    private function analyse(array $pages): \PdfReader\Layout\TextFrames
    {
        return new TextFrameAnalysis()->analyse($pages);
    }

    /**
     * @param callable(int): list<TextFragment> $fragmentsOfPage the fragments of the page with the given index (counted from 0)
     *
     * @return list<PageFragments>
     */
    private function pagesLike(int $pageCount, callable $fragmentsOfPage, float $width = 892.0): array
    {
        return array_map(
            fn(int $pageIndex): PageFragments => $this->page($fragmentsOfPage($pageIndex), $width),
            range(0, $pageCount - 1),
        );
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private function page(array $fragments, float $width = 892.0): PageFragments
    {
        return new PageFragments($width, 1262.0, $fragments);
    }

    /**
     * @return list<TextFragment> rows of body text, every 20 pixels, each 18 pixels high
     */
    private function bodyRows(int $count, float $firstTop = 100.0, string $variant = ''): array
    {
        return array_map(
            fn(int $rowIndex): TextFragment => $this->row(self::BODY_TEXT . $variant . $rowIndex, top: $firstTop + $rowIndex * 20.0),
            range(0, $count - 1),
        );
    }

    /**
     * @return list<TextFragment> a left and a right block of text side by side; the right block has more rows
     */
    private function spreadRows(int $leftRowCount, int $rightRowCount): array
    {
        return [
            ...$this->bodyRows($leftRowCount),
            ...array_map(
                fn(TextFragment $fragment): TextFragment => new TextFragment($fragment->text, false, false, $fragment->top, 1000.0, 1600.0, 18.0, 17.0, false),
                $this->bodyRows($rightRowCount),
            ),
        ];
    }

    private function row(string $text, float $top, float $fontSize = 17.0, float $height = 18.0, bool $bold = false): TextFragment
    {
        return new TextFragment($text, false, false, $top, 100.0, 700.0, $height, $fontSize, $bold);
    }

    /**
     * @return list<TextFragment> one row of a table: a label on the left and the figures far to the right of it
     */
    private function columnRow(string $label, string $figures, float $top): array
    {
        return [
            new TextFragment($label, false, false, $top, 100.0, 300.0, 14.0, 12.0, false),
            new TextFragment($figures, false, false, $top, 600.0, 750.0, 14.0, 12.0, false),
        ];
    }
}
