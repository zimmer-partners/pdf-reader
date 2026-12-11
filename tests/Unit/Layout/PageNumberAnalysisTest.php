<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageFrame;
use PdfReader\Layout\PageNumberAnalysis;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageNumberSide;
use PdfReader\Layout\PageNumberZone;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TextFrames;
use PdfReader\Profile\Conventions;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageNumberAnalysisTest extends TestCase
{
    private const WIDTH = 600.0;
    private const HEIGHT = 800.0;
    private const SPREAD_WIDTH = 1785.0;

    public function testNumbersInTheFooterOfThreePagesAreOneSectionWithTheirOffset(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['1', '2', '3']));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(0, $pageNumberingScheme->sections[0]->offset);
        self::assertSame(PageNumberZone::Footer, $pageNumberingScheme->sections[0]->zone);
        self::assertSame([2], $this->numbersOf($pageNumberingScheme, 1));
        self::assertSame(0, $pageNumberingScheme->numbersOfPage(1)->marks[0]->fragmentIndex);
    }

    public function testTheOffsetIsThePrintedNumberMinusThePageOfThePdf(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['3', '4', '5', '6']));

        self::assertSame(2, $pageNumberingScheme->sections[0]->offset);
        self::assertSame([3], $pageNumberingScheme->numbersOfPage(0)->expectedNumbers);
    }

    public function testNumbersInTheHeaderAreFoundAsHeaderNumbers(): void
    {
        $pages = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 40.0, 300.0)]), ['1', '2', '3']);

        self::assertSame(PageNumberZone::Header, $this->analyse($pages)->sections[0]->zone);
    }

    public function testTheZonesAreTheOnesOfTheFrameAndNotABandOfThePageHeight(): void
    {
        // A number at 13 % of the page height stands above a frame that starts at 15 %: the band of 12 % would have missed it.
        $pages = array_map(fn(string $text): PageFragments => $this->page([$this->fragment($text, 104.0, 300.0)]), ['1', '2', '3']);

        $pageNumberingScheme = $this->analyse($pages, textFrames: $this->framesWithEdges($pages, 120.0, 700.0));

        self::assertSame(PageNumberZone::Header, $pageNumberingScheme->sections[0]->zone);
    }

    public function testANumberBetweenTheBodyRowsInsideTheFrameIsNoCandidateWhereverItStands(): void
    {
        $pages = array_map(fn(string $text): PageFragments => $this->page([$this->fragment($text, 60.0, 300.0)]), ['1', '2', '3']);

        self::assertSame([], $this->analyse($pages, textFrames: $this->framesWithEdges($pages, 40.0, 700.0))->sections);
    }

    public function testPagesWithoutFramesHaveNoZoneAndNoCandidate(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3']);

        self::assertSame([], $this->analyse($pages, textFrames: TextFrames::ofPages([null, null, null]))->sections);
    }

    public function testNumbersInTheMiddleOfThePageAreNoCandidates(): void
    {
        $pages = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 400.0, 300.0)]), ['1', '2', '3']);

        self::assertSame([], $this->analyse($pages)->sections);
    }

    #[DataProvider('formsOfPageNumbers')]
    public function testReadsTheFormsOfPageNumbers(string $text, ?int $expectedNumber): void
    {
        $pages = [];

        foreach ([0, 1, 2] as $index) {
            $pages[] = $this->page([$this->fragment($text === 'N' ? (string) ($index + 1) : str_replace('N', (string) ($index + 1), $text), 740.0, 500.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        if ($expectedNumber === null) {
            self::assertSame([], $pageNumberingScheme->sections);
        } else {
            self::assertSame([$expectedNumber], $this->numbersOf($pageNumberingScheme, 0));
        }
    }

    /**
     * @return iterable<string, array{string, int|null}>
     */
    public static function formsOfPageNumbers(): iterable
    {
        yield 'the bare number' => ['N', 1];
        yield 'with the word' => ['Seite N', 1];
        yield 'with the word and no space' => ['SeiteN', 1];
        yield 'with a count' => ['N/9', 1];
        yield 'with a count and spaces' => ['N / 9', 1];
        yield 'with von' => ['Seite N von 9', 1];
        yield 'with the word and the count without spaces' => ['Seite N/9', 1];
        yield 'a count that is lower than the number is no page' => ['N/0', null];
        yield 'four digits are no page number' => ['N000', null];
        yield 'a decimal number is no page number' => ['N.5', null];
        yield 'another word is no page word' => ['Page N', null];
        yield 'between dashes' => ['- N -', 1];
        yield 'between en dashes' => ['– N –', 1];
        yield 'between dashes without spaces' => ['-N-', 1];
        yield 'a dash on one side only is no page number' => ['- N', null];
        yield 'two different dashes are no page number' => ['- N –', null];
    }

    public function testOtherDashesBuildOtherForms(): void
    {
        $pages = $this->footerNumbers(['~ 1 ~', '~ 2 ~', '~ 3 ~']);

        self::assertSame([], $this->analyse($pages)->sections);
        self::assertSame([2], $this->numbersOf($this->analyse($pages, new Conventions(pageNumberDashes: ['~'])), 1));
        self::assertSame([], $this->analyse($this->footerNumbers(['- 1 -', '- 2 -', '- 3 -']), new Conventions(pageNumberDashes: ['~']))->sections);
    }

    public function testAPageWithOnlyADifferentFormStillCountsInTheSectionOfTheDashedNumbers(): void
    {
        $pages = $this->footerNumbers(['- 34 -', '35', '- 36 -', '- 37 -']);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(33, $pageNumberingScheme->sections[0]->offset);
        self::assertSame([35], $this->numbersOf($pageNumberingScheme, 1));
    }

    public function testNumbersThatMoveFromTheFooterToTheHeaderAreOneCount(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4']);

        foreach ([5, 6, 7] as $number) {
            $pages[] = $this->page([$this->fragment('- ' . $number . ' -', 40.0, 300.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame([0, 0], [$pageNumberingScheme->sections[0]->offset, $pageNumberingScheme->sections[1]->offset]);
        self::assertSame([[1], [4], [5], [7]], array_map(fn(int $index): array => $this->numbersOf($pageNumberingScheme, $index), [0, 3, 4, 6]));
    }

    public function testAPageBetweenTwoSectionsOfTheSameOffsetKeepsItsNumberWhereverItStands(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4']);
        $pages[] = $this->page([$this->fragment('5', 740.0, 60.0)]);

        foreach ([6, 7, 8] as $number) {
            $pages[] = $this->page([$this->fragment('- ' . $number . ' -', 40.0, 300.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame([5], $this->numbersOf($pageNumberingScheme, 4));
        self::assertSame([5], $pageNumberingScheme->numbersOfPage(4)->expectedNumbers);
    }

    public function testAPageBetweenTwoSectionsWithoutAnyNumberHasTheExpectedNumberOnly(): void
    {
        $pages = array_merge($this->footerNumbers(['1', '2', '3', null]), [$this->page([$this->fragment('- 5 -', 40.0, 300.0)]), $this->page([$this->fragment('- 6 -', 40.0, 300.0)]), $this->page([$this->fragment('- 7 -', 40.0, 300.0)])]);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame([], $this->numbersOf($pageNumberingScheme, 3));
        self::assertSame([4], $pageNumberingScheme->numbersOfPage(3)->expectedNumbers);
    }

    public function testSectionsWithAnotherOffsetAreNotBridged(): void
    {
        $pages = array_merge($this->footerNumbers(['1', '2', '3', null]), [$this->page([$this->fragment('- 1 -', 40.0, 300.0)]), $this->page([$this->fragment('- 2 -', 40.0, 300.0)]), $this->page([$this->fragment('- 3 -', 40.0, 300.0)])]);

        self::assertSame([], $this->analyse($pages)->numbersOfPage(3)->expectedNumbers);
    }

    public function testAStrayNumberInTheOtherZoneDoesNotMakeTheCountUnclear(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4', '5', '6']);

        foreach ([2, 3, 4] as $index) {
            $pages[$index] = $this->page([$this->fragment((string) ($index + 1), 740.0, 500.0), $this->fragment((string) ($index + 1), 40.0, 100.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(PageNumberZone::Footer, $pageNumberingScheme->sections[0]->zone);
        self::assertSame([6], $this->numbersOf($pageNumberingScheme, 5));
    }

    public function testTwoCountsDrawnOnTheSamePagesTheLastDrawnWinsAndTheOtherIsCovered(): void
    {
        // the budget draft of Zurich: a layer of the page before is still in the file under the visible number
        $pages = [];

        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = $this->page([$this->fragment((string) ($number + 358), 740.0, 500.0), $this->fragment((string) ($number + 360), 740.0, 560.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(360, $pageNumberingScheme->sections[0]->offset);
        self::assertSame([363], $this->numbersOf($pageNumberingScheme, 2));
        self::assertSame([361], array_map(static fn($mark): int => $mark->number, $pageNumberingScheme->numbersOfPage(2)->coveredMarks));
    }

    public function testTwoCountsOnTheSamePagesThatAreNotDrawnInOneOrderAreNotClear(): void
    {
        $pages = [];

        foreach ([1, 2, 3, 4] as $number) {
            $hidden = $this->fragment((string) ($number + 358), 740.0, 500.0);
            $shown = $this->fragment((string) ($number + 360), 740.0, 560.0);
            $pages[] = $this->page($number === 3 ? [$shown, $hidden] : [$hidden, $shown]);
        }

        self::assertSame([], $this->analyse($pages)->sections);
    }

    public function testDigitsWithGapsAreAPageNumberWhenTheSchemeAgrees(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['8', '9', '1 0', '1 1']));

        self::assertSame([10], $this->numbersOf($pageNumberingScheme, 2));
        self::assertSame([11], $this->numbersOf($pageNumberingScheme, 3));
    }

    public function testDigitsWithGapsThatDoNotAgreeWithTheSchemeAreDropped(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['1', '2', '3 4', '4']));

        self::assertSame([], $this->numbersOf($pageNumberingScheme, 2));
        self::assertSame([3], $pageNumberingScheme->numbersOfPage(2)->expectedNumbers);
    }

    public function testACandidateThatDoesNotFitTheSectionIsDroppedAndNeverForcesAnOffset(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4', '5']);
        $pages[2] = $this->page([$this->fragment('3', 740.0, 500.0), $this->fragment('9', 740.0, 100.0)]);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(0, $pageNumberingScheme->sections[0]->offset);
        self::assertSame([3], $this->numbersOf($pageNumberingScheme, 2));
    }

    public function testASingleNumberThatFitsNoSectionIsNoSection(): void
    {
        $pages = [$this->page([]), $this->page([$this->fragment('7', 740.0, 500.0)]), $this->page([])];

        self::assertSame([], $this->analyse($pages)->sections);
    }

    public function testTwoPagesAreNotEnoughForABareNumber(): void
    {
        self::assertSame([], $this->analyse($this->footerNumbers(['1', '2']))->sections);
    }

    public function testTwoPagesAreEnoughWhenTheNumbersCarryThePageWord(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['Seite 1/2', 'Seite 2/2']));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(2, $pageNumberingScheme->sections[0]->pageCount);
    }

    public function testPagesWithoutANumberInsideASectionBelongToItAndKnowTheirNumber(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['1', '2', null, null, '5', '6']));

        self::assertSame([], $pageNumberingScheme->numbersOfPage(2)->marks);
        self::assertSame([3], $pageNumberingScheme->numbersOfPage(2)->expectedNumbers);
        self::assertSame([4], $pageNumberingScheme->numbersOfPage(3)->expectedNumbers);
        self::assertSame(0, $pageNumberingScheme->numbersOfPage(3)->sectionIndex);
    }

    public function testPagesBeforeAndAfterASectionDoNotBelongToIt(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers([null, null, '3', '4', '5', null]));

        self::assertNull($pageNumberingScheme->numbersOfPage(0)->sectionIndex);
        self::assertSame([], $pageNumberingScheme->numbersOfPage(0)->expectedNumbers);
        self::assertNull($pageNumberingScheme->numbersOfPage(5)->sectionIndex);
    }

    public function testManyPagesWithoutANumberCutTheSameOffsetIntoTwoSections(): void
    {
        $numbers = ['1', '2', '3', ...array_fill(0, 20, null), '24', '25', '26'];

        $pageNumberingScheme = $this->analyse($this->footerNumbers($numbers));

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame(2, $pageNumberingScheme->sections[0]->lastPageIndex);
        self::assertSame(23, $pageNumberingScheme->sections[1]->firstPageIndex);
    }

    public function testARestartOfTheCountStartsANewSection(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['1', '2', '3', '4', '1', '2', '3']));

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame(0, $pageNumberingScheme->sections[0]->offset);
        self::assertSame(-4, $pageNumberingScheme->sections[1]->offset);
        self::assertSame([1], $this->numbersOf($pageNumberingScheme, 4));
        self::assertSame(1, $pageNumberingScheme->numbersOfPage(4)->sectionIndex);
    }

    public function testTheCountBehindTheNumberIsKeptAndTheOtherCountsAreDropped(): void
    {
        $pages = $this->footerNumbers(['1/9', '2/9', '3/9', '4/7']);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame(9, $pageNumberingScheme->sections[0]->pageCount);
        self::assertSame([], $this->numbersOf($pageNumberingScheme, 3));
    }

    public function testNumbersOfAlternatingSidesAreOneSection(): void
    {
        $pages = [];

        foreach ([1, 2, 3, 4, 5, 6] as $number) {
            $pages[] = $this->page([$this->fragment((string) $number, 740.0, $number % 2 === 0 ? 40.0 : 520.0)]);
        }

        $section = $this->analyse($pages)->sections[0];

        self::assertTrue($section->isAlternating());
        self::assertSame(PageNumberSide::Right, $section->sideOfEvenSlots);
        self::assertSame(PageNumberSide::Left, $section->sideOfOddSlots);
    }

    public function testNumbersOnTheSameSideAreNotAlternating(): void
    {
        $section = $this->analyse($this->footerNumbers(['1', '2', '3']))->sections[0];

        self::assertFalse($section->isAlternating());
        self::assertSame(PageNumberSide::Right, $section->sideOfEvenSlots);
    }

    public function testANumberOnTheWrongSideOfItsSectionIsDropped(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4', '5']);
        $pages[1] = $this->page([$this->fragment('2', 740.0, 20.0)]);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame([], $this->numbersOf($pageNumberingScheme, 1));
        self::assertSame([2], $pageNumberingScheme->numbersOfPage(1)->expectedNumbers);
    }

    public function testACentredNumberHasTheSideCenter(): void
    {
        $pages = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 740.0, 290.0)]), ['1', '2', '3']);

        self::assertSame(PageNumberSide::Center, $this->analyse($pages)->sections[0]->sideOfEvenSlots);
    }

    public function testTwoOffsetsWithTheSameSupportOnTheSamePagesAreNotClear(): void
    {
        $pages = [];

        foreach ([1, 2, 3, 4] as $index) {
            $pages[] = $this->page([$this->fragment((string) $index, 740.0, 500.0), $this->fragment((string) ($index + 2), 740.0, 100.0)]);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame([], $pageNumberingScheme->sections);
        self::assertSame([], $pageNumberingScheme->numbersOfPage(1)->expectedNumbers);
    }

    public function testASectionWithClearlyMoreSupportWinsAgainstAWeakRival(): void
    {
        $pages = [];

        foreach ([1, 2, 3, 4, 5, 6, 7, 8] as $index) {
            $fragments = [$this->fragment((string) $index, 740.0, 500.0)];

            if ($index <= 3) {
                $fragments[] = $this->fragment((string) ($index + 5), 740.0, 100.0);
            }

            $pages[] = $this->page($fragments);
        }

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(0, $pageNumberingScheme->sections[0]->offset);
    }

    public function testTheConventionsDecideThePageWord(): void
    {
        $pages = $this->footerNumbers(['Page 1', 'Page 2', 'Page 3']);

        self::assertSame([], $this->analyse($pages)->sections);
        self::assertCount(1, $this->analyse($pages, new Conventions(pageWord: 'Page'))->sections);
    }

    public function testTheConventionsDecideTheDigitsOfAPageNumber(): void
    {
        $pages = $this->footerNumbers(['1000', '1001', '1002']);

        self::assertSame([], $this->analyse($pages)->sections);
        self::assertCount(1, $this->analyse($pages, new Conventions(maxPageNumberDigits: 4))->sections);
    }

    public function testEachHalfOfADoublePageSpreadHasItsOwnNumber(): void
    {
        $pageNumberingScheme = $this->analyse($this->spreadsWithNumbers([[2, 3], [4, 5], [6, 7], [8, 9]]));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame([4, 5], $this->numbersOf($pageNumberingScheme, 2));
        self::assertSame([4, 5], $pageNumberingScheme->numbersOfPage(2)->expectedNumbers);
        self::assertSame(PageNumberSide::Left, $pageNumberingScheme->numbersOfPage(2)->marks[0]->side);
        self::assertSame(PageNumberSide::Right, $pageNumberingScheme->numbersOfPage(2)->marks[1]->side);
    }

    public function testASpreadThatPrintsOneNumberKnowsTheNumberOfItsOtherHalf(): void
    {
        $pageNumberingScheme = $this->analyse($this->spreadsWithNumbers([[2, 3], [4, 5], [6, null], [8, 9]]));

        self::assertSame([6], $this->numbersOf($pageNumberingScheme, 3));
        self::assertSame([6, 7], $pageNumberingScheme->numbersOfPage(3)->expectedNumbers);
    }

    public function testTheCountingOfSlotsContinuesAfterASpread(): void
    {
        $pages = $this->spreadsWithNumbers([[2, 3], [4, 5], [6, 7]]);
        // after three spreads the numbers of the single pages stand on the sides of the slots 7, 8 and 9
        $pages[] = $this->page([$this->fragment('8', 40.0, 40.0)]);
        $pages[] = $this->page([$this->fragment('9', 40.0, 500.0)]);
        $pages[] = $this->page([$this->fragment('10', 40.0, 40.0)]);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame([8], $this->numbersOf($pageNumberingScheme, 4));
        self::assertSame([10], $this->numbersOf($pageNumberingScheme, 6));
    }

    public function testALandscapePageOfAPortraitDocumentIsNoSpread(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4']);
        $pages[1] = new PageFragments(self::HEIGHT, self::WIDTH, [new TextFragment('2', false, false, 560.0, 500.0, 520.0, 12.0, 10.0, false)]);

        $pageNumberingScheme = $this->analyse($pages);

        self::assertSame([2], $this->numbersOf($pageNumberingScheme, 1));
        self::assertSame(1, $pageNumberingScheme->numbersOfPage(1)->marks[0]->slot);
    }

    public function testAPdfWithoutPagesHasNoScheme(): void
    {
        self::assertSame([], $this->analyse([])->sections);
    }

    public function testTheNumbersOfAPageThatDoesNotExistAreEmpty(): void
    {
        $pageNumberingScheme = $this->analyse($this->footerNumbers(['1', '2', '3']));

        self::assertSame([], $pageNumberingScheme->numbersOfPage(40)->marks);
    }

    public function testTheBudgetReportCountsOnWithAnOffsetOfTwoAndHasPagesWithoutANumberInside(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('bs-budget-2027-p1-p16'));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(PageNumberZone::Header, $pageNumberingScheme->sections[0]->zone);
        self::assertTrue($pageNumberingScheme->sections[0]->isAlternating());
        self::assertSame(3, $pageNumberingScheme->sections[0]->firstPageIndex);
        self::assertSame(15, $pageNumberingScheme->sections[0]->lastPageIndex);
        self::assertSame([2], $this->numbersOf($pageNumberingScheme, 3));
        self::assertSame([], $this->numbersOf($pageNumberingScheme, 0));
        self::assertNull($pageNumberingScheme->numbersOfPage(2)->sectionIndex);
        // pages 8 to 10 of the PDF are numbered in the print but show no number
        self::assertSame([], $this->numbersOf($pageNumberingScheme, 8));
        self::assertSame([7], $pageNumberingScheme->numbersOfPage(8)->expectedNumbers);
        self::assertSame([14], $this->numbersOf($pageNumberingScheme, 15));
    }

    public function testTheFinanzkommissionRestartsItsCountWithAnotherPageCount(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('bs-fkom-budget-2027-p70-p76'));

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame(72, $pageNumberingScheme->sections[0]->pageCount);
        self::assertSame(10, $pageNumberingScheme->sections[1]->pageCount);
        self::assertSame([72], $this->numbersOf($pageNumberingScheme, 2));
        // "Seite1/10": the word is written without a space
        self::assertSame([1], $this->numbersOf($pageNumberingScheme, 3));
        self::assertSame([4], $this->numbersOf($pageNumberingScheme, 6));
    }

    public function testTheFederalFinanceDepartmentPrintsNOfFiveInTheFooter(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('efd-oecd-qa-2023-04-p1-p5'));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(5, $pageNumberingScheme->sections[0]->pageCount);
        self::assertSame([5], $this->numbersOf($pageNumberingScheme, 4));
        // "25.00%" in the header of page 3 is no page number
        self::assertSame([3], $this->numbersOf($pageNumberingScheme, 2));
    }

    public function testTheAnnualReportHasALetterASpreadsPartAndATextPartWithTheirOwnSchemes(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('gr-26.0720.01-bvb-gb-p1-p14'));

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame(3, $pageNumberingScheme->sections[0]->pageCount);
        self::assertSame(PageNumberZone::Header, $pageNumberingScheme->sections[1]->zone);
        self::assertTrue($pageNumberingScheme->sections[1]->isAlternating());
        // the empty fourth page is between the parts
        self::assertNull($pageNumberingScheme->numbersOfPage(3)->sectionIndex);
        // page 5 is a spread of which only the right half is numbered: the left half is the inside of the cover
        self::assertSame([1], $this->numbersOf($pageNumberingScheme, 4));
        self::assertSame([null, 1], $pageNumberingScheme->numbersOfPage(4)->expectedNumbers);
        self::assertNull($pageNumberingScheme->numbersOfPage(4)->printedPageAt(10.0));
        self::assertSame(1, $pageNumberingScheme->numbersOfPage(4)->printedPageAt(self::SPREAD_WIDTH - 10.0));
        self::assertSame([2, 3], $this->numbersOf($pageNumberingScheme, 5));
        // page 12 is a picture over both halves
        self::assertSame([], $this->numbersOf($pageNumberingScheme, 11));
        self::assertSame([14, 15], $pageNumberingScheme->numbersOfPage(11)->expectedNumbers);
        self::assertSame([16, 17], $this->numbersOf($pageNumberingScheme, 12));
    }

    public function testEachHalfOfASpreadOfTheAnnualReportPrintsItsOwnNumberWhereverTheMarksStand(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('gr-26.0720.01-bvb-gb-p1-p14'));

        // page 10 prints 10 top left and 11 top right
        self::assertSame([10, 11], $pageNumberingScheme->numbersOfPage(9)->expectedNumbers);
        self::assertSame(10, $pageNumberingScheme->numbersOfPage(9)->printedPageAt(10.0));
        self::assertSame(11, $pageNumberingScheme->numbersOfPage(9)->printedPageAt(self::SPREAD_WIDTH - 10.0));
    }

    public function testTheEndOfTheAnnualReportHasSpreadsWithOneNumberAndANewLetterPart(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('gr-26.0720.01-bvb-gb-p26-p38'));

        self::assertCount(2, $pageNumberingScheme->sections);
        self::assertSame([44], $this->numbersOf($pageNumberingScheme, 1));
        self::assertSame([44, 45], $pageNumberingScheme->numbersOfPage(1)->expectedNumbers);
        self::assertSame([48], $this->numbersOf($pageNumberingScheme, 3));
        self::assertSame(8, $pageNumberingScheme->sections[1]->pageCount);
        self::assertSame([8], $this->numbersOf($pageNumberingScheme, 12));
    }

    public function testTheCantonOfBaselLandschaftCountsInTheFooterAndIgnoresTheChapterPagesInTheHeader(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('bl-afp-2027-2030-p148-p156'));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(PageNumberZone::Footer, $pageNumberingScheme->sections[0]->zone);
        self::assertTrue($pageNumberingScheme->sections[0]->isAlternating());
        self::assertSame([146], $this->numbersOf($pageNumberingScheme, 0));
        // page 149 of the PDF prints no number
        self::assertSame([], $this->numbersOf($pageNumberingScheme, 1));
        self::assertSame([147], $pageNumberingScheme->numbersOfPage(1)->expectedNumbers);
        self::assertSame([154], $this->numbersOf($pageNumberingScheme, 8));
    }

    public function testTheSynopsisContinuesItsSchemeOnTheLandscapePages(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('gr-23.5237.03-synopse-p30-p38'));

        self::assertSame(44, $pageNumberingScheme->sections[0]->pageCount);
        self::assertSame(3, $pageNumberingScheme->sections[0]->lastPageIndex);
        // page 34 prints a bare "34" at the foot on the left, the next ones "- 35 -" at the head
        self::assertSame([34], $this->numbersOf($pageNumberingScheme, 4));
        self::assertSame([35], $this->numbersOf($pageNumberingScheme, 5));
        self::assertSame([38], $this->numbersOf($pageNumberingScheme, 8));
        self::assertSame(array_fill(0, 3, 29), array_map(static fn($section): int => $section->offset, $pageNumberingScheme->sections));
    }

    public function testTheBudgetDraftOfZurichShowsTheLastDrawnOfTwoNumbersOnEveryPage(): void
    {
        $pageNumberingScheme = $this->analyse(LayoutFixture::pages('zh-budgetentwurf-2027-p1-p6'));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame([361], $this->numbersOf($pageNumberingScheme, 0));
        self::assertSame([359], array_map(static fn($mark): int => $mark->number, $pageNumberingScheme->numbersOfPage(0)->coveredMarks));
        self::assertSame([366], $this->numbersOf($pageNumberingScheme, 5));
    }

    public function testOneSectionRunsOverTenPagesWithoutANumber(): void
    {
        // five numbered pages, ten without a number (a long picture part), five numbered pages: a half of the span is numbered
        $texts = [...['1', '2', '3', '4', '5'], ...array_fill(0, 10, null), ...['16', '17', '18', '19', '20']];
        $pageNumberingScheme = $this->analyse($this->footerNumbers($texts));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(20, $pageNumberingScheme->sections[0]->lastPageIndex + 1);
    }

    public function testMoreThanTwelvePagesWithoutANumberStartANewSection(): void
    {
        $texts = [...['1', '2', '3', '4', '5'], ...array_fill(0, 13, null), ...['19', '20', '21', '22', '23']];

        self::assertCount(2, $this->analyse($this->footerNumbers($texts))->sections);
    }

    public function testNumbersOnLessThanAHalfOfTheSpanAreNoSection(): void
    {
        // 3 numbered pages of 7: 43 %
        $texts = ['1', null, null, '4', null, null, '7'];

        self::assertSame([], $this->analyse($this->footerNumbers($texts))->sections);
    }

    public function testNumbersOnExactlyAHalfOfTheSpanAreASection(): void
    {
        // 3 numbered pages of 6
        $texts = ['1', null, '3', null, null, '6'];

        self::assertCount(1, $this->analyse($this->footerNumbers($texts))->sections);
    }

    public function testANumberAtAThirdOfTheWidthStandsOnTheLeftAndOneBelowTheMiddleIsInTheCentre(): void
    {
        $left = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 740.0, 200.0)]), ['1', '2', '3']);
        $centre = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 740.0, 255.0)]), ['1', '2', '3']);
        $right = array_map(fn(string $number): PageFragments => $this->page([$this->fragment($number, 740.0, 330.0)]), ['1', '2', '3']);

        // the centre of a fragment of two characters is 10 pixels right of its left edge: 35 %, 44 % and 57 % of the width
        self::assertSame(PageNumberSide::Left, $this->analyse($left)->numbersOfPage(0)->marks[0]->side);
        self::assertSame(PageNumberSide::Center, $this->analyse($centre)->numbersOfPage(0)->marks[0]->side);
        self::assertSame(PageNumberSide::Center, $this->analyse($right)->numbersOfPage(0)->marks[0]->side);
    }

    public function testTheNumberCloserToTheMiddleOfTheVerticalPositionsWinsAmongTwoForOneSlot(): void
    {
        $pages = $this->footerNumbers(['1', '2', '3', '4']);
        // a table cell with the same number lower on the page, found before the real number
        $pages[1] = $this->page([$this->fragment('2', 780.0, 500.0), ...$pages[1]->fragments]);

        self::assertSame([740.0], array_map(static fn($mark): float => $mark->top, $this->analyse($pages)->numbersOfPage(1)->marks));
    }

    public function testASectionThatClaimsTheNumbersOfAnotherWithLessThanFourFifthsOfItsSupportIsIgnored(): void
    {
        $pageNumberingScheme = $this->analyse($this->rivalCounts(20, 14));

        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(PageNumberZone::Footer, $pageNumberingScheme->sections[0]->zone);
    }

    public function testTwoCountsOfNearlyTheSameSupportOnTheSamePagesAreNotClearAndGiveNoSection(): void
    {
        self::assertSame([], $this->analyse($this->rivalCounts(20, 17))->sections);
    }

    public function testADocumentWithoutPageNumbersHasNoSection(): void
    {
        self::assertSame([], $this->analyse(LayoutFixture::pages('zp-lebenslauf-p1-p4'))->sections);
    }

    /**
     * @param list<PageFragments> $pages
     */
    private function analyse(array $pages, Conventions $conventions = new Conventions(), ?TextFrames $textFrames = null): PageNumberingScheme
    {
        return new PageNumberAnalysis($conventions)->analyse($pages, $textFrames ?? $this->framesOfZoneFixtures($pages));
    }

    /**
     * The pages of these tests hold only the text of the header and footer zone, so their frame is given and not measured:
     * a frame whose edges are the old 12 % bands (the reader tests measure real frames).
     *
     * @param list<PageFragments> $pages
     */
    private function framesOfZoneFixtures(array $pages): TextFrames
    {
        return TextFrames::ofPages(array_map(
            static fn(PageFragments $page): PageFrame => new PageFrame(round(0.12 * $page->height), round(0.88 * $page->height), round(0.88 * $page->height), 0.0, $page->width, 12.0),
            $pages,
        ));
    }

    /**
     * @param list<PageFragments> $pages
     */
    private function framesWithEdges(array $pages, float $top, float $bottom): TextFrames
    {
        return TextFrames::ofPages(array_map(
            static fn(PageFragments $page): PageFrame => new PageFrame($top, $bottom, $bottom, 0.0, $page->width, 12.0),
            $pages,
        ));
    }

    /**
     * @return list<int>
     */
    private function numbersOf(PageNumberingScheme $pageNumberingScheme, int $pageIndex): array
    {
        return array_map(static fn($mark): int => $mark->number, $pageNumberingScheme->numbersOfPage($pageIndex)->marks);
    }

    /**
     * @param list<string|null> $texts the text of the number of every page, null for a page without one
     *
     * @return list<PageFragments>
     */
    private function footerNumbers(array $texts): array
    {
        return array_map(fn(?string $text): PageFragments => $this->page($text === null ? [] : [$this->fragment($text, 740.0, 500.0)]), $texts);
    }

    /**
     * Double-page spreads of text in two columns with a gutter, after a portrait page that gives the width of one page.
     *
     * @param list<array{int|null, int|null}> $numbers the numbers of the left and the right half of every spread
     *
     * @return list<PageFragments>
     */
    private function spreadsWithNumbers(array $numbers): array
    {
        $pages = [$this->page([$this->fragment('1', 40.0, 500.0)])];

        foreach ($numbers as [$left, $right]) {
            $fragments = [];

            for ($row = 0; $row < 12; $row++) {
                $fragments[] = new TextFragment('Text of the left page', false, false, 100.0 + $row * 20, 60.0, 500.0, 12.0, 10.0, false);
                $fragments[] = new TextFragment('Text of the right page', false, false, 100.0 + $row * 20, 700.0, 1140.0, 12.0, 10.0, false);
            }

            if ($left !== null) {
                $fragments[] = $this->fragment((string) $left, 40.0, 60.0);
            }

            if ($right !== null) {
                $fragments[] = $this->fragment((string) $right, 40.0, 1120.0);
            }

            $pages[] = new PageFragments(2 * self::WIDTH, self::HEIGHT, $fragments);
        }

        return $pages;
    }

    /**
     * A count in the footer on every page, and another in the header (a different offset) on the first pages: they claim the same pages.
     *
     * @return list<PageFragments>
     */
    private function rivalCounts(int $footerPages, int $headerPages): array
    {
        $pages = [];

        for ($index = 0; $index < $footerPages; $index++) {
            $fragments = [$this->fragment((string) ($index + 1), 740.0, 500.0)];

            if ($index < $headerPages) {
                $fragments[] = $this->fragment((string) ($index + 101), 40.0, 500.0);
            }

            $pages[] = $this->page($fragments);
        }

        return $pages;
    }

    /**
     * @param list<TextFragment> $fragments
     */
    private function page(array $fragments): PageFragments
    {
        return new PageFragments(self::WIDTH, self::HEIGHT, $fragments);
    }

    private function fragment(string $text, float $top, float $left): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, $left + 10.0 * max(strlen($text), 1), 12.0, 10.0, false);
    }
}
