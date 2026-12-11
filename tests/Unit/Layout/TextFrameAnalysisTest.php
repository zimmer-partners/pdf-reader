<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TextFrameAnalysis;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\TestCase;

final class TextFrameAnalysisTest extends TestCase
{
    private const BODY_TEXT = 'Dies ist eine Zeile Fliesstext im Dokument';

    public function testTheFrameEdgesAreThoseOfTheBodyRowsAndHeaderAndNumberAreInTheZones(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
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

    public function testALonelyRowSetLikeTheBodyAboveTheTextIsNoTextAndStaysInTheHeaderZone(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
            $this->row('Kopfzeile im Stil des Fliesstexts', top: 20.0),
            ...$this->bodyRows(30),
        ]));

        self::assertSame(100.0, $frames->frameOfPage(0)?->top);
        self::assertTrue($frames->isInHeaderZone(0, 20.0, 18.0));
    }

    public function testARowSetLikeTheBodyDirectlyAboveTheTextIsPartOfTheTextAndNeverInTheHeaderZone(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
            $this->row('Titel im Stil des Fliesstexts', top: 80.0),
            ...$this->bodyRows(30),
        ]));

        self::assertSame(80.0, $frames->frameOfPage(0)?->top);
        self::assertFalse($frames->isInHeaderZone(0, 80.0, 18.0));
    }

    public function testFootnotesInASmallerSizeDirectlyBelowTheTextEndTheTextButNotTheBody(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
            ...$this->bodyRows(30),
            $this->row('1 Eine Fussnote mit Text', top: 720.0, fontSize: 10.0, height: 12.0),
            $this->row('zweite Zeile der Fussnote', top: 733.0, fontSize: 10.0, height: 12.0),
        ]));

        $frame = $frames->frameOfPage(0);

        self::assertSame(698.0, $frame?->bodyBottom);
        self::assertSame(745.0, $frame?->textBottom);
        self::assertTrue($frames->isInFootnoteArea(0, 720.0, 12.0));
        self::assertTrue($frames->isInFootnoteArea(0, 733.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 600.0, 18.0));
        self::assertFalse($frames->isInFooterZone(0, 733.0, 12.0));
    }

    public function testFootnotesFarBelowTheTextAreFoundButTheFooterIsNot(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
            ...$this->bodyRows(30),
            $this->row('1Netto-Null-Ziel des Kantons', top: 860.0, fontSize: 10.0, height: 12.0),
            $this->row('Seite 7/8', top: 1000.0, fontSize: 14.0, height: 12.0),
        ]));

        self::assertSame(698.0, $frames->frameOfPage(0)?->bodyBottom);
        self::assertSame(872.0, $frames->frameOfPage(0)?->textBottom);
        self::assertTrue($frames->isInFootnoteArea(0, 860.0, 12.0));
        self::assertFalse($frames->isInFootnoteArea(0, 1000.0, 12.0));
        self::assertTrue($frames->isInFooterZone(0, 1000.0, 12.0));
    }

    public function testABarePageNumberInASmallerSizeBelowTheTextIsNotSweptIntoTheFootnoteArea(): void
    {
        $frames = $this->analyse($this->pagesLike(12, fn(): array => [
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

    public function testADocumentWithTooFewPagesWithBodyTextHasNoFrameAtAll(): void
    {
        $pages = $this->pagesLike(2, fn(): array => $this->bodyRows(30));
        $pages[] = $this->page([$this->row('Titel', top: 100.0)]);

        $frames = $this->analyse($pages);

        self::assertFalse($frames->hasFrame(0));
        self::assertFalse($frames->hasFrame(2));
        self::assertFalse($frames->isInHeaderZone(0, 10.0, 18.0));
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

        self::assertEqualsWithDelta(131.0, $frames->frameOfPage(0)?->top, 2.0);
        self::assertFalse($frames->isInHeaderZone(0, 131.0, 20.0));
        self::assertTrue($frames->isInHeaderZone(0, 34.0, 13.0));
    }

    public function testATitlePageOfARealDocumentTakesItsTitleIntoTheFrameAndTheFooterStaysOutside(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('efd-oecd-qa-2023-04-p1-p5'));

        self::assertEqualsWithDelta(268.0, $frames->frameOfPage(0)?->top, 2.0);
        self::assertFalse($frames->isInHeaderZone(0, 304.0, 35.0));
        self::assertTrue($frames->isInHeaderZone(0, 51.0, 13.0));
        self::assertTrue($frames->isInFooterZone(0, 1199.0, 13.0));
        self::assertEqualsWithDelta(86.0, $frames->frameOfPage(1)?->top, 2.0);
    }

    public function testTheFootnotesOfARealPageFarBelowTheTextAreTheFootnoteAreaAndTheFooterIsNot(): void
    {
        $frames = $this->analyse(LayoutFixture::wholePages('gr-26.0720.01-bvb-gb-p34-p38'));

        self::assertEqualsWithDelta(991.0, $frames->frameOfPage(3)?->bodyBottom, 2.0);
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
     * @param list<PageFragments> $pages
     */
    private function analyse(array $pages): \PdfReader\Layout\TextFrames
    {
        return new TextFrameAnalysis()->analyse($pages);
    }

    /**
     * @param callable(): list<TextFragment> $fragmentsOfPage
     *
     * @return list<PageFragments>
     */
    private function pagesLike(int $pageCount, callable $fragmentsOfPage, float $width = 892.0): array
    {
        return array_map(
            fn(int $pageIndex): PageFragments => $this->page($fragmentsOfPage(), $width),
            range(1, $pageCount),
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
    private function bodyRows(int $count, float $firstTop = 100.0): array
    {
        return array_map(
            fn(int $rowIndex): TextFragment => $this->row(self::BODY_TEXT, top: $firstTop + $rowIndex * 20.0),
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

    private function row(string $text, float $top, float $fontSize = 17.0, float $height = 18.0): TextFragment
    {
        return new TextFragment($text, false, false, $top, 100.0, 700.0, $height, $fontSize, false);
    }
}
