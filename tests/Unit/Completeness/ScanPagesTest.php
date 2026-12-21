<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Completeness;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Completeness\ScanPages;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PdfLayout;
use PHPUnit\Framework\TestCase;

final class ScanPagesTest extends TestCase
{
    private const PAGE_BREAK = "\f";

    public function testAPageWithoutLayoutTextAndWithPlainTextIsAScanPage(): void
    {
        $scanText = str_repeat('Ein Satz der Abschrift. ', 20);

        $scanPages = ScanPages::find(self::layoutOfPages(['Der Bericht steht auf der ersten Seite.', null]), 'Der Bericht steht auf der ersten Seite.' . self::PAGE_BREAK . $scanText);

        self::assertSame([2], $scanPages->pdfPages());
        self::assertSame([2 => $scanText], $scanPages->plainTextsByPdfPage);
        self::assertFalse($scanPages->isEmpty());
    }

    public function testAPageWhoseLayoutHoldsTheTextOfPdftotextIsNoScanPage(): void
    {
        $text = 'Der Bericht steht auf der ersten Seite und hat genug Zeichen.';

        self::assertTrue(ScanPages::find(self::layoutOfPages([$text]), $text)->isEmpty());
    }

    public function testAPageWithOnlyAStampInTheLayoutIsAScanPage(): void
    {
        $scanText = str_repeat('x', 481);

        self::assertSame([1], ScanPages::find(self::layoutOfPages(['Annexe N']), 'Annexe N' . $scanText)->pdfPages());
    }

    public function testAPageOfLessThanTwentyCharactersOfPlainTextIsNoScanPage(): void
    {
        self::assertTrue(ScanPages::find(self::layoutOfPages([null]), str_repeat('a', 19))->isEmpty());
        self::assertSame([1], ScanPages::find(self::layoutOfPages([null]), str_repeat('a', 20))->pdfPages());
    }

    public function testAPageOfOcrNoiseIsNoScanPage(): void
    {
        $noise = str_repeat("^ \u{2022} -^y, <g ~ \u{2022}\n", 16);

        self::assertSame(160, mb_strlen((string) preg_replace('/\s+/u', '', $noise)));
        self::assertTrue(ScanPages::find(self::layoutOfPages([null]), $noise)->isEmpty());
    }

    public function testAPageWithATenthOfItsCharactersInWordsIsAScanPage(): void
    {
        self::assertSame([1], ScanPages::find(self::layoutOfPages([null]), 'Abschrifts ' . str_repeat('. ', 90))->pdfPages());
    }

    public function testAPageWithLessThanATenthOfItsCharactersInWordsIsNoScanPage(): void
    {
        self::assertTrue(ScanPages::find(self::layoutOfPages([null]), 'Abschrift ' . str_repeat('. ', 91))->isEmpty());
    }

    public function testLettersOfShortRunsDoNotCountAsWords(): void
    {
        self::assertTrue(ScanPages::find(self::layoutOfPages([null]), str_repeat('ab. ', 40))->isEmpty());
    }

    public function testAPageWhoseLayoutHoldsLessThanATenthOfThePlainTextIsAScanPage(): void
    {
        $plainText = str_repeat('Abschrifte ', 10);

        self::assertSame([1], ScanPages::find(self::layoutOfPages(['Abschrift']), $plainText)->pdfPages());
    }

    public function testAPageWhoseLayoutHoldsATenthOfThePlainTextIsNoScanPage(): void
    {
        $plainText = str_repeat('Abschrifte ', 10);

        self::assertTrue(ScanPages::find(self::layoutOfPages(['Abschrifte']), $plainText)->isEmpty());
    }

    public function testCountsTheLinesAndTheRemovedTextOfAPageTogether(): void
    {
        $layout = new PdfLayout(
            [new LayoutPage(842.0, [new LayoutLine('Seite', 10.0, false, 100.0, 50.0, 500.0, 12.0)], 595.0)],
            removedTexts: [new RemovedText(1, 'Notiz', RemovalReason::Rotated)],
        );

        self::assertTrue(ScanPages::find($layout, str_repeat('Abschrifte ', 10))->isEmpty());
    }

    public function testCountsCharactersWithoutWhiteSpace(): void
    {
        self::assertTrue(ScanPages::find(self::layoutOfPages([null]), "a b c d e f g h i j\n k l m n o p q r s")->isEmpty());
    }

    public function testCountsTheTextOfTheListOfRemovedTextOfThePage(): void
    {
        $rotated = 'Ein gedrehter Text am Rand der Seite, den die Lesung weglässt.';
        $layout = new PdfLayout(
            [new LayoutPage(842.0, [], 595.0)],
            removedTexts: [new RemovedText(1, $rotated, RemovalReason::Rotated)],
        );

        self::assertTrue(ScanPages::find($layout, $rotated)->isEmpty());
    }

    public function testTheRemovedTextOfAnotherPageDoesNotCount(): void
    {
        $rotated = 'Ein gedrehter Text am Rand der Seite, den die Lesung weglässt.';
        $layout = new PdfLayout(
            [new LayoutPage(842.0, [], 595.0), new LayoutPage(842.0, [], 595.0)],
            removedTexts: [new RemovedText(1, $rotated, RemovalReason::Rotated)],
        );

        self::assertSame([2], ScanPages::find($layout, $rotated . self::PAGE_BREAK . $rotated)->pdfPages());
    }

    public function testPagesOfPdftotextBeyondThoseOfTheLayoutAreNoScanPages(): void
    {
        $text = 'Der Bericht steht auf der ersten Seite und hat genug Zeichen.';

        self::assertTrue(ScanPages::find(self::layoutOfPages([$text]), $text . self::PAGE_BREAK . $text)->isEmpty());
    }

    public function testReadsWindowsLineBreaksOfPdftotext(): void
    {
        $scanText = "Erste Zeile der Abschrift\r\nzweite Zeile der Abschrift";

        self::assertSame([1 => "Erste Zeile der Abschrift\nzweite Zeile der Abschrift"], ScanPages::find(self::layoutOfPages([null]), $scanText)->plainTextsByPdfPage);
    }

    public function testGroupsConsecutiveScanPagesIntoRuns(): void
    {
        $scanText = str_repeat('Ein Satz der Abschrift. ', 5);
        $layoutText = 'Der Bericht steht auf dieser Seite und hat genug Zeichen.';
        $pages = [$layoutText, $layoutText, null, null, null, $layoutText, $layoutText, $layoutText, null];
        $plainTexts = array_map(static fn(?string $text): string => $text ?? $scanText, $pages);

        $scanPages = ScanPages::find(self::layoutOfPages($pages), implode(self::PAGE_BREAK, $plainTexts));

        self::assertSame([3, 4, 5, 9], $scanPages->pdfPages());
        self::assertSame([[3 => $scanText, 4 => $scanText, 5 => $scanText], [9 => $scanText]], $scanPages->runs());
    }

    public function testNoneIsEmptyAndHasNoRuns(): void
    {
        self::assertTrue(ScanPages::none()->isEmpty());
        self::assertSame([], ScanPages::none()->pdfPages());
        self::assertSame([], ScanPages::none()->runs());
    }

    /**
     * @param list<?string> $texts the text of the one line of each page, null for a page without lines
     */
    private static function layoutOfPages(array $texts): PdfLayout
    {
        return new PdfLayout(array_map(
            static fn(?string $text): LayoutPage => new LayoutPage(842.0, $text === null ? [] : [new LayoutLine($text, 10.0, false, 100.0, 50.0, 500.0, 12.0)], 595.0),
            $texts,
        ));
    }
}
