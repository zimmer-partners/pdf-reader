<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PageNumberMark;
use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PageNumberSide;
use PdfReader\Layout\PageNumberZone;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RunningRowMark;
use PdfReader\Layout\TextFrames;
use PdfReader\Structure\PageNumberRemover;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class PageNumberRemoverTest extends TestCase
{
    private const FOOT = 1201.0;
    private const HEAD = 40.0;

    public function testRemovesTheLineOfAMarkedPageNumber(): void
    {
        $pages = [];
        foreach ([1, 2, 3] as $number) {
            $pages[] = [[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare((string) $number, self::FOOT)], $this->numbers($number, [$this->mark($number, self::FOOT, 94.0, 110.0)])];
        }

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesALineOfTheNumberAndTheNumberThatLiesUnderIt(): void
    {
        $footer = LayoutBuilder::lineWithRuns([['359', 609.0, 636.0], ['361', 656.0, 683.0]], self::FOOT, height: 13.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], new PageNumbers([$this->mark(361, self::FOOT, 656.0, 683.0)], [361], 0, [$this->mark(359, self::FOOT, 609.0, 636.0)])]];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineWithACoveredNumberAndOtherText(): void
    {
        $footer = LayoutBuilder::lineWithRuns([['Hinweis', 94.0, 300.0], ['359', 609.0, 636.0], ['361', 656.0, 683.0]], self::FOOT, height: 13.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], new PageNumbers([$this->mark(361, self::FOOT, 656.0, 683.0)], [361], 0, [$this->mark(359, self::FOOT, 609.0, 636.0)])]];

        self::assertCount(2, $this->texts($this->remove($pages)));
    }

    public function testKeepsANumberInTheFootThatNoMarkNames(): void
    {
        // The page numbering scheme found no number on this page: a number in the foot is never taken for one.
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('7', self::FOOT)], new PageNumbers([], [2], 0)]];

        self::assertSame(['Fliesstext', '7'], $this->texts($this->remove($pages)));
    }

    public function testRemovesANoteThatSharesTheFootLineWithALabelledNumberAtItsEnd(): void
    {
        $footer = LayoutBuilder::lineWithRuns([['Publiziert am 3. Mai auf: grosserrat.bs.ch', 94.0, 500.0], ['Seite 1/8', 700.0, 760.0]], self::FOOT, height: 13.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], $this->numbers(1, [$this->mark(1, self::FOOT, 700.0, 760.0, labelled: true)])]];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderWithTheNumberOfThePageAndATitleThatRecursInTheSection(): void
    {
        $pages = $this->headerPages(['Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen']);

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderWhoseTitleStandsAloneButInThePlaceOfTheTitlesOfOtherPages(): void
    {
        // bs-budget-2027 printed p13: "1.2 Zusammenfassung 13" is the only odd page of its chapter, its title stands where
        // "1.3 Erfolgsrechnung" stands on the odd pages after it.
        $pages = $this->headerPages(['Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Anderes Kapitel', 'Weiteres Kapitel']);

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderWhoseTitleSharesOnlyOneEdgeWithTheTitlesOfOtherPages(): void
    {
        // A title that ends beside the number (right-aligned) or starts at the same place (left-aligned): its other edge moves with its length.
        $pages = [];
        foreach (['Editorial', 'Interview mit der Direktorin', 'Jahresrückblick'] as $index => $title) {
            $number = 301 + $index;
            $header = LayoutBuilder::lineWithRuns([[$title, 500.0 - 10.0 * mb_strlen($title), 690.0], [(string) $number, 700.0, 730.0]], self::HEAD, height: 13.0);
            $pages[] = [[$header, ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], $this->numbers($number, [$this->mark($number, self::HEAD, 700.0, 730.0, PageNumberZone::Header)])];
        }

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderWhoseTitleStandsTwoPixelsBesideThePlaceOfTheTitlesOfOtherPages(): void
    {
        // gr-26.0720.01-bvb-gb: "Linienstatistik" starts at 173 px, the titles of the other left pages at 171 px.
        $pages = $this->headerPages(['Anderes Kapitel', 'Weiteres Kapitel', 'Letztes Kapitel']);
        $pages[2][0][0] = LayoutBuilder::lineWithRuns([['Letztes Kapitel', 96.0, 400.0], ['303', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertNotContains('Letztes Kapitel 303', $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeaderWhoseTitleNeitherRecursNorStandsInThePlaceOfOtherTitles(): void
    {
        $pages = $this->headerPages(['Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Anderes Kapitel']);
        $pages[3][0][0] = LayoutBuilder::lineWithRuns([['Anderes Kapitel', 200.0, 600.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertContains('Anderes Kapitel 304', $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeaderWhoseTitleStandsInThePlaceOfOtherTitlesButIsSetInAnotherStyle(): void
    {
        // A chapter title in large bold type beside its page number is no running title of the size of the others.
        $pages = $this->headerPages(['Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Anderes Kapitel']);
        $pages[3][0][0] = LayoutBuilder::lineWithRuns([['Anderes Kapitel', 94.0, 500.0, true, false, false, [], 24.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);
        foreach ([0, 1, 2] as $index) {
            $pages[$index][0][0] = LayoutBuilder::lineWithRuns([['Nichtzweckgebundene Positionen', 94.0, 500.0, false, false, false, [], 10.0], [(string) (301 + $index), 700.0, 730.0]], self::HEAD, height: 13.0);
        }

        self::assertContains('Anderes Kapitel 304', $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeaderWhoseTitleStandsInTheFooterZoneWhereTheOtherTitlesStandInTheHeaderZone(): void
    {
        // Only the zone of the mark differs: row, edges and style are those of the header titles.
        $header = LayoutBuilder::lineWithRuns([['Viertes Kapitel', 94.0, 500.0, false, false, false, [], 10.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertContains('Viertes Kapitel 304', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, self::HEAD, 700.0, 730.0, PageNumberZone::Footer)))));
    }

    public function testKeepsAHeaderWhoseNumberStandsInFrontWhereTheOtherNumbersStandBehindTheirTitles(): void
    {
        $header = LayoutBuilder::lineWithRuns([['304', 50.0, 80.0], ['Viertes Kapitel', 94.0, 500.0, false, false, false, [], 10.0]], self::HEAD, height: 13.0);

        self::assertContains('304 Viertes Kapitel', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, self::HEAD, 50.0, 80.0, PageNumberZone::Header)))));
    }

    public function testKeepsAHeaderWhoseTitleStandsOneRowLowerInTheSameZone(): void
    {
        $top = self::HEAD + 20.0;
        $header = LayoutBuilder::lineWithRuns([['Viertes Kapitel', 94.0, 500.0, false, false, false, [], 10.0], ['304', 700.0, 730.0]], $top, height: 13.0);

        self::assertContains('Viertes Kapitel 304', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, $top, 700.0, 730.0, PageNumberZone::Header)))));
    }

    public function testKeepsAHeaderWhoseTitleDiffersFromTheOtherTitlesInWeightOnly(): void
    {
        $header = LayoutBuilder::lineWithRuns([['Viertes Kapitel', 94.0, 500.0, true, false, false, [], 10.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertContains('Viertes Kapitel 304', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, self::HEAD, 700.0, 730.0, PageNumberZone::Header)))));
    }

    public function testKeepsAHeaderWhoseTitleDiffersFromTheOtherTitlesInSizeOnly(): void
    {
        $header = LayoutBuilder::lineWithRuns([['Viertes Kapitel', 94.0, 500.0, false, false, false, [], 24.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertContains('Viertes Kapitel 304', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, self::HEAD, 700.0, 730.0, PageNumberZone::Header)))));
    }

    public function testRemovesAFourthHeaderSetInThePlaceAndStyleOfTheOtherTitles(): void
    {
        // The counterpart of the five tests above: the same fourth page with nothing changed goes.
        $header = LayoutBuilder::lineWithRuns([['Viertes Kapitel', 94.0, 500.0, false, false, false, [], 10.0], ['304', 700.0, 730.0]], self::HEAD, height: 13.0);

        self::assertNotContains('Viertes Kapitel 304', $this->texts($this->remove($this->pagesWithAFourthTitle($header, $this->mark(304, self::HEAD, 700.0, 730.0, PageNumberZone::Header)))));
    }

    public function testKeepsAHeaderWhoseTitleStandsInThePlaceOfTheTitleOfOnlyOneOtherPage(): void
    {
        $pages = $this->headerPages(['Anderes Kapitel', 'Weiteres Kapitel']);

        self::assertContains('Anderes Kapitel 301', $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeaderWhoseNumberIsNotTheExpectedNumberOfItsPage(): void
    {
        $pages = $this->headerPages(['Titel', 'Titel', 'Titel', 'Titel']);
        $pages[1][1] = new PageNumbers($pages[1][1]->marks, [999], 0);

        $texts = $this->texts($this->remove($pages));

        self::assertContains('Titel 302', $texts);
        self::assertNotContains('Titel 301', $texts);
    }

    public function testKeepsATableOfContentsEntryThatLooksLikeTheHeader(): void
    {
        // The header "3.12 Nichtzweckgebundene Positionen 30n" runs on four pages; on a fifth page without a number the
        // table of contents has the entry in the foot, with the page number of its target.
        $pages = $this->headerPages(array_fill(0, 4, '3.12 Nichtzweckgebundene Positionen'));
        $entry = LayoutBuilder::lineWithRuns([['3.12 Nichtzweckgebundene Positionen', 94.0, 500.0], ['303', 700.0, 730.0]], self::FOOT, height: 13.0);
        $pages[] = [[...LayoutBuilder::bodyLines(['Inhalt'], 300.0), $entry], new PageNumbers([], [], null)];

        $texts = $this->texts($this->remove($pages));

        self::assertContains('3.12 Nichtzweckgebundene Positionen 303', $texts);
        self::assertCount(1, array_filter($texts, static fn(string $text): bool => str_starts_with($text, '3.12')));
    }

    public function testRemovesLinesWithoutNumberThatRepeatOnEnoughPages(): void
    {
        $pages = [];
        foreach ([true, true, true, false, false, false] as $hasHeader) {
            $lines = $hasHeader ? [LayoutBuilder::line('Regierungsrat des Kantons Basel-Stadt', 75.0, bold: true)] : [];
            $pages[] = [[...$lines, ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)], new PageNumbers()];
        }

        $texts = $this->texts($this->remove($pages));

        self::assertNotContains('Regierungsrat des Kantons Basel-Stadt', $texts);
        self::assertCount(6, $texts);
    }

    public function testRemovesRepeatedLabelledPageNumbersThatNoMarkNamesAlsoInCapitals(): void
    {
        // The chapter pages "SEITE 2" in the head are no page numbers of the document page numbering scheme, but they are page numbers.
        $pages = [];
        foreach ([2, 3, 4, 5] as $number) {
            $pages[] = [[LayoutBuilder::line('SEITE ' . $number, self::HEAD, left: 85.0, right: 128.0, height: 13.0), ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], new PageNumbers()];
        }

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderThatEndsInTheSameNumberOnEveryPage(): void
    {
        // "Anhang 2" is a running header, not a page number: the number does not change from page to page.
        $pages = [];
        foreach ([1, 2, 3, 4] as $unused) {
            $pages[] = [[LayoutBuilder::line('Anhang 2', self::HEAD, height: 13.0), ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], new PageNumbers()];
        }

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesLinesOfNumbersOnlyThatRepeatOnEnoughPagesWhenTheSchemeFoundNone(): void
    {
        // The page numbering scheme is not clear here; "359 361" with other numbers on every page is a page number line all the same.
        $pages = [];
        foreach ([[359, 361], [361, 363], [363, 365], [365, 367]] as [$left, $right]) {
            $pages[] = [[LayoutBuilder::line($left . ' ' . $right, self::FOOT, height: 13.0), ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], new PageNumbers()];
        }

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesALineOfTwoMarksOfASpreadThatNoNumberLiesUnder(): void
    {
        $footer = LayoutBuilder::lineWithRuns([['10', 94.0, 110.0], ['11', 900.0, 916.0]], self::FOOT, height: 13.0);
        $numbers = new PageNumbers([$this->mark(10, self::FOOT, 94.0, 110.0), $this->mark(11, self::FOOT, 900.0, 916.0)], [10, 11], 0, [], 600.0);

        self::assertSame(['Fliesstext'], $this->texts($this->remove([[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], $numbers]])));
    }

    public function testFindsTheLineOfAMarkThatSticksOutOfItByARoundingError(): void
    {
        // the fragment of the mark is 1 pixel wider than the line that holds it
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('5', self::FOOT)], $this->numbers(5, [$this->mark(5, self::FOOT, 94.0, 111.0)])]];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testDoesNotTakeALineForTheLineOfAMarkThatSticksOutOfItByMoreThanARoundingError(): void
    {
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('5', self::FOOT)], $this->numbers(5, [$this->mark(5, self::FOOT, 94.0, 115.0)])]];

        self::assertSame(['Fliesstext', '5'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAHeaderThatRecursOnExactlyTwoOtherPagesOfTheSection(): void
    {
        $pages = $this->headerPages(['Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen', 'Nichtzweckgebundene Positionen']);

        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeaderWhoseTitleRecursOnOtherPagesOfAnotherSectionOnly(): void
    {
        $pages = $this->headerPages(['Titel', 'Titel', 'Titel']);
        foreach ([1, 2] as $index) {
            $pages[$index][1] = new PageNumbers($pages[$index][1]->marks, $pages[$index][1]->expectedNumbers, 1);
        }

        self::assertContains('Titel 301', $this->texts($this->remove($pages)));
    }

    public function testKeepsLinesOutsideOfTheZones(): void
    {
        $pages = [[[...LayoutBuilder::bodyLines(['5'], 300.0)], $this->numbers(5, [$this->mark(5, self::FOOT, 94.0, 110.0)])]];

        self::assertSame(['5'], $this->texts($this->remove($pages)));
    }

    public function testKeepsAHeadingInsideTheFrameThatRepeatsOnThreePagesWhereTheOldBandWouldHaveCutIt(): void
    {
        // 23.5344.03: "§ 5k Fonds für Innovation" stands 135 px from the top, inside the text, and was removed with the 12 % band.
        $pages = [];
        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = [[LayoutBuilder::line('§ 5k Fonds für Innovation', 135.0, bold: true), ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)], new PageNumbers()];
        }

        $texts = $this->texts($this->remove($pages, frameTop: 120.0));

        self::assertCount(8, $texts);
        self::assertContains('§ 5k Fonds für Innovation', $texts);
    }

    public function testRemovesTheSameHeadingWhenItStandsAboveTheFrame(): void
    {
        $pages = [];
        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = [[LayoutBuilder::line('§ 5k Fonds für Innovation', 135.0, bold: true), ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)], new PageNumbers()];
        }

        self::assertNotContains('§ 5k Fonds für Innovation', $this->texts($this->remove($pages, frameTop: 160.0)));
    }

    public function testRemovesALoneNumberThatTheTextFrameFoundAsTheRunningPageNumberOfItsPage(): void
    {
        $pages = [
            [[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('2', 1201.0)], new PageNumbers()],
            [[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('7', 1201.0)], new PageNumbers()],
        ];
        $layoutPages = array_map(static fn(array $page) => LayoutBuilder::page($page[0]), $pages);
        $marks = [[new RunningRowMark(1201.0, 1214.0, \PdfReader\Layout\FrameEdge::Bottom, true)], []];
        $layout = new PdfLayout($layoutPages, textFrames: TextFrames::ofPages([null, null], [], $marks));

        $texts = $this->texts((new PageNumberRemover())->apply(StructureDraft::fromLayout($layout)));

        self::assertSame(['Fliesstext', 'Fliesstext', '7'], $texts);
    }

    public function testRemovesNothingThroughAZoneWhenTheLayoutHasNoFrames(): void
    {
        $pages = [];
        foreach ([true, true, true, false] as $hasHeader) {
            $lines = $hasHeader ? [LayoutBuilder::line('Regierungsrat des Kantons Basel-Stadt', 75.0, bold: true)] : [];
            $pages[] = [[...$lines, ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)], new PageNumbers()];
        }

        self::assertContains('Regierungsrat des Kantons Basel-Stadt', $this->texts($this->remove($pages, frameTop: null)));
    }

    public function testListsTheLinesOfMarkedPageNumbersAsPageNumbers(): void
    {
        $pages = [];
        foreach ([1, 2] as $number) {
            $pages[] = [[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare((string) $number, self::FOOT)], $this->numbers($number, [$this->mark($number, self::FOOT, 94.0, 110.0)])];
        }

        self::assertSame(['1 page-number 1', '2 page-number 2'], $this->removedTexts($this->remove($pages)));
    }

    public function testListsALineOfMarksOnlyAsAPageNumber(): void
    {
        $footer = LayoutBuilder::lineWithRuns([['10', 94.0, 110.0], ['11', 900.0, 916.0]], self::FOOT, height: 13.0);
        $numbers = new PageNumbers([$this->mark(10, self::FOOT, 94.0, 110.0), $this->mark(11, self::FOOT, 900.0, 916.0)], [10, 11], 0, [], 600.0);

        self::assertSame(['1 page-number 10 11'], $this->removedTexts($this->remove([[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], $numbers]])));
    }

    public function testListsALoneNumberThatTheTextFrameFoundAsAPageNumber(): void
    {
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('2', 1201.0)])];
        $marks = [[new RunningRowMark(1201.0, 1214.0, \PdfReader\Layout\FrameEdge::Bottom, true)]];
        $layout = new PdfLayout($pages, textFrames: TextFrames::ofPages([null], [], $marks));

        self::assertSame(['1 page-number 2'], $this->removedTexts((new PageNumberRemover())->apply(StructureDraft::fromLayout($layout))));
    }

    public function testListsARunningHeaderWithItsNumberAndAFooterNoteAsRunningHeaderOrFooter(): void
    {
        $header = $this->removedTexts($this->remove($this->headerPages(['Positionen', 'Positionen', 'Positionen'])));
        $footer = LayoutBuilder::lineWithRuns([['Publiziert am 3. Mai', 94.0, 500.0], ['Seite 1/8', 700.0, 760.0]], self::FOOT, height: 13.0);
        $note = $this->removedTexts($this->remove([[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer], $this->numbers(1, [$this->mark(1, self::FOOT, 700.0, 760.0, labelled: true)])]]));

        self::assertSame(['1 running-header-or-footer Positionen 301', '2 running-header-or-footer Positionen 302', '3 running-header-or-footer Positionen 303'], $header);
        self::assertSame(['1 running-header-or-footer Publiziert am 3. Mai Seite 1/8'], $note);
    }

    public function testListsALineThatRepeatsInTheZoneAsRunningHeaderOrFooter(): void
    {
        $pages = [];
        foreach ([true, true, true, false] as $hasHeader) {
            $lines = $hasHeader ? [LayoutBuilder::line('Regierungsrat', 75.0, bold: true)] : [];
            $pages[] = [[...$lines, ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)], new PageNumbers()];
        }

        self::assertSame(['1 running-header-or-footer Regierungsrat', '2 running-header-or-footer Regierungsrat', '3 running-header-or-footer Regierungsrat'], $this->removedTexts($this->remove($pages)));
    }

    public function testRemovesThePrintersSlugOfAPlacedPageBelowTheFrame(): void
    {
        // bs-budget-2027 PDF page 18: a placed InDesign page keeps its slug line, 1230 px down a page of 1262 px.
        $slug = LayoutBuilder::lineWithRuns([['tabelle_wichtigste_abweichungen_bb_27.indd 2', 16.0, 194.0], ['19.08.2026 14:19:34', 802.0, 877.0]], 1230.0, size: 9.0, height: 12.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $slug], new PageNumbers()]];

        $draft = $this->remove($pages);

        self::assertSame(['Fliesstext'], $this->texts($draft));
        self::assertSame(['1 printers-slug tabelle_wichtigste_abweichungen_bb_27.indd 2 19.08.2026 14:19:34'], $this->removedTexts($draft));
    }

    public function testRemovesAPrintersSlugAboveTheFrameInOtherFormsOfDateAndTime(): void
    {
        $slug = LayoutBuilder::line('Umschlag Budget 2027.qxp 08/19/2026 2:19 PM Page 3', 40.0, size: 9.0, height: 12.0);
        $pages = [[[$slug, ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], new PageNumbers()]];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAPrintersSlugInsideTheHeightOfTheFrameThatReachesOutOfItsSides(): void
    {
        // bs-budget-2027 PDF page 23: the placed page ends above the foot of the page, its slug stands at 1119 px, beside the frame (94 to 700).
        $slug = LayoutBuilder::lineWithRuns([['tabelle_wichtigste_abweichungen_bb_27.indd 3', 15.0, 193.0], ['20.08.2026 09:03:06', 802.0, 877.0]], 1000.0, size: 9.0, height: 12.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $slug], new PageNumbers()]];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineInTheFormOfASlugInsideTheFrame(): void
    {
        $line = LayoutBuilder::line('bericht.indd 2 19.08.2026 14:19:34', 300.0);
        $pages = [[[$line], new PageNumbers()]];

        self::assertSame(['bericht.indd 2 19.08.2026 14:19:34'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineInTheFormOfASlugInsideTheFrameThatSticksOutOfItsSideByARoundingError(): void
    {
        // The frame runs from 94 to 700 px; the measured edges are rounded, so 3 px beyond the left side is still inside.
        $line = LayoutBuilder::line('bericht.indd 2 19.08.2026 14:19:34', 300.0, left: 91.0, right: 600.0);
        $pages = [[[$line], new PageNumbers()]];

        self::assertSame(['bericht.indd 2 19.08.2026 14:19:34'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineBelowTheFrameThatNamesAFileWithoutTheDateAndTimeOfASlug(): void
    {
        $line = LayoutBuilder::line('Vorlage: bericht.indd 2', 1230.0, size: 9.0, height: 12.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $line], new PageNumbers()]];

        self::assertSame(['Fliesstext', 'Vorlage: bericht.indd 2'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineBelowTheFrameWithADateAndTimeButNoFileOfALayoutProgram(): void
    {
        $line = LayoutBuilder::line('Stand 19.08.2026 14:19', 1230.0, size: 9.0, height: 12.0);
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $line], new PageNumbers()]];

        self::assertSame(['Fliesstext', 'Stand 19.08.2026 14:19'], $this->texts($this->remove($pages)));
    }

    public function testListsNothingWhenNothingIsRemoved(): void
    {
        $pages = [[[...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $this->bare('7', self::FOOT)], new PageNumbers([], [2], 0)]];

        self::assertSame([], $this->remove($pages)->removedTexts);
    }

    /**
     * @param list<string> $titles
     *
     * @return list<array{list<LayoutLine>, PageNumbers}>
     */
    private function headerPages(array $titles): array
    {
        $pages = [];
        foreach ($titles as $index => $title) {
            $number = 301 + $index;
            $header = LayoutBuilder::lineWithRuns([[$title, 94.0, 500.0], [(string) $number, 700.0, 730.0]], self::HEAD, height: 13.0);
            $pages[] = [[$header, ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], $this->numbers($number, [$this->mark($number, self::HEAD, 700.0, 730.0, PageNumberZone::Header)])];
        }

        return $pages;
    }

    /**
     * Three pages whose different titles stand in one place and style (10 pt, regular, number behind) and a fourth page
     * with the given header line and mark.
     *
     * @return list<array{list<LayoutLine>, PageNumbers}>
     */
    private function pagesWithAFourthTitle(LayoutLine $header, PageNumberMark $mark): array
    {
        $pages = [];
        foreach (['Anderes Kapitel', 'Weiteres Kapitel', 'Letztes Kapitel'] as $index => $title) {
            $number = 301 + $index;
            $line = LayoutBuilder::lineWithRuns([[$title, 94.0, 500.0, false, false, false, [], 10.0], [(string) $number, 700.0, 730.0]], self::HEAD, height: 13.0);
            $pages[] = [[$line, ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], $this->numbers($number, [$this->mark($number, self::HEAD, 700.0, 730.0, PageNumberZone::Header)])];
        }
        $pages[] = [[$header, ...LayoutBuilder::bodyLines(['Fliesstext'], 300.0)], $this->numbers(304, [$mark])];

        return $pages;
    }

    private function bare(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, left: 94.0, right: 110.0, height: 13.0);
    }

    private function mark(int $number, float $top, float $left, float $right, PageNumberZone $zone = PageNumberZone::Footer, bool $labelled = false): PageNumberMark
    {
        return new PageNumberMark($number, null, $labelled, $zone, PageNumberSide::Left, 0, 0, $top, $left, $right, 13.0);
    }

    /**
     * @param list<PageNumberMark> $marks
     */
    private function numbers(int $number, array $marks): PageNumbers
    {
        return new PageNumbers($marks, [$number], 0);
    }

    /**
     * @param list<array{list<LayoutLine>, PageNumbers}> $pages lines and numbers of every page
     */
    private function remove(array $pages, ?float $frameTop = 150.0): StructureDraft
    {
        $layoutPages = array_map(static fn(array $page) => LayoutBuilder::page($page[0]), $pages);
        $pageNumberingScheme = new PageNumberingScheme([], array_map(static fn(array $page): PageNumbers => $page[1], $pages));
        $layout = new PdfLayout($layoutPages, pageNumberingScheme: $pageNumberingScheme);

        return (new PageNumberRemover())->apply(StructureDraft::fromLayout($frameTop === null ? $layout : LayoutBuilder::withFrames($layout, $frameTop)));
    }

    /**
     * @return list<string>
     */
    private function texts(StructureDraft $draft): array
    {
        return array_map(static fn($item): string => $item->line?->text ?? '', $draft->items);
    }

    /**
     * @return list<string> "<page> <reason> <text>" of every entry of the list of removed text
     */
    private function removedTexts(StructureDraft $draft): array
    {
        return array_map(static fn(RemovedText $removed): string => $removed->pdfPage . ' ' . $removed->reason->value . ' ' . $removed->text, $draft->removedTexts);
    }
}
