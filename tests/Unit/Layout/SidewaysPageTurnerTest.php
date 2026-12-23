<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawnPage;
use PdfReader\Layout\NarrowTextOfPage;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\SidewaysPageTurner;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PdfReader\Layout\TurnedPage;
use PdfReader\Tests\Support\MadeUpSidewaysSheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The upright page that a made-up sheet was built from is what the turner has to give back. Its first line stands at the
 * height where the page number of the sheet would stand if it were turned with the text.
 */
final class SidewaysPageTurnerTest extends TestCase
{
    /** pdftohtml writes whole pixels, and a word box ends with its last letter. */
    private const float TOLERANCE_IN_PIXELS = 2.0;

    #[DataProvider('directions')]
    public function testGivesTheTextsOfTheUprightPageBack(TextDirection $direction): void
    {
        $cells = self::cells();
        $turnedPage = self::turn(new MadeUpSidewaysSheet($direction, $cells, uprightTexts: [self::pageNumber()]));

        self::assertNotNull($turnedPage);
        $fragments = $turnedPage->page->page->fragments;
        self::assertSame(self::textsOf($cells), self::textsOf($fragments));

        foreach ($cells as $index => $cell) {
            self::assertEqualsWithDelta(self::boxOf($cell), self::boxOf($fragments[$index]), self::TOLERANCE_IN_PIXELS);
            self::assertSame([$cell->fontSize, $cell->bold, $cell->italic], [$fragments[$index]->fontSize, $fragments[$index]->bold, $fragments[$index]->italic]);
        }
    }

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function directions(): iterable
    {
        yield 'read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'read from the top down' => [TextDirection::QuarterTurnRight];
    }

    public function testKeepsTheNumberOfTheSheetAboveTheTurnedText(): void
    {
        $turnedPage = self::turn(new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), uprightTexts: [self::pageNumber()]));

        self::assertNotNull($turnedPage);
        self::assertCount(1, $turnedPage->uprightFragments);
        $number = $turnedPage->uprightFragments[0];
        $firstLine = $turnedPage->page->page->fragments[0];
        self::assertSame('31', $number->text);
        self::assertLessThan($firstLine->top, $number->top + $number->height);
    }

    public function testTheTurnedPageHasTheSizeOfTheSheetSwappedAndTheTextsOfItsFragments(): void
    {
        $turnedPage = self::turn(new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), uprightTexts: [self::pageNumber()]));

        self::assertNotNull($turnedPage);
        self::assertSame([MadeUpSidewaysSheet::SHEET_HEIGHT, MadeUpSidewaysSheet::SHEET_WIDTH], [$turnedPage->page->page->width, $turnedPage->page->page->height]);
        self::assertSame(TextDirection::QuarterTurnLeft, $turnedPage->turn->direction);
        self::assertSame(self::textsOf($turnedPage->page->page->fragments), $turnedPage->page->rawTexts);
        self::assertSame([], $turnedPage->wordsLeftOut);
    }

    public function testNamesTheWordsOfTheOtherDirectionAsLeftOut(): void
    {
        $sheet = new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells());
        $wordsOfTheOtherWay = [new RotatedWord('Zeta', 10.0, 10.0, 25.0, 40.0, TextDirection::QuarterTurnRight, 99, null)];
        $turnedPage = new SidewaysPageTurner()->turn($sheet->drawnPage(), [], [...self::rotatedWordsOf($sheet), ...$wordsOfTheOtherWay]);

        self::assertSame($wordsOfTheOtherWay, $turnedPage?->wordsLeftOut);
    }

    public function testDoesNotTurnASheetWithMuchUprightText(): void
    {
        $uprightText = new TextFragment('Alpha beta gamma delta epsilon', false, false, 600.0, 100.0, 300.0, 15.0, 11.0, false);

        self::assertNull(self::turn(new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, self::cells(), uprightTexts: [$uprightText])));
    }

    public function testDoesNotTurnASheetWithoutRotatedWords(): void
    {
        self::assertNull(new SidewaysPageTurner()->turn(self::sheetWithoutRotatedText(), [self::pageNumber()], []));
    }

    private static function sheetWithoutRotatedText(): DrawnPage
    {
        return new MadeUpSidewaysSheet(TextDirection::QuarterTurnLeft, [], uprightTexts: [self::pageNumber()])->drawnPage();
    }

    private static function turn(MadeUpSidewaysSheet $sheet): ?TurnedPage
    {
        $drawnPage = $sheet->drawnPage();
        $uprightFragments = array_values(array_filter($drawnPage->page->fragments, static fn(TextFragment $fragment): bool => !$fragment->isFarTooNarrow()));

        return new SidewaysPageTurner()->turn($drawnPage, $uprightFragments, self::rotatedWordsOf($sheet));
    }

    /**
     * @return list<RotatedWord>
     */
    private static function rotatedWordsOf(MadeUpSidewaysSheet $sheet): array
    {
        return NarrowTextOfPage::of($sheet->drawnPage()->page, $sheet->wordBoxes())->rotatedWords;
    }

    /**
     * @return list<TextFragment> from top to bottom, then from left to right
     */
    private static function cells(): array
    {
        return [
            new TextFragment('Alpha Beta', false, false, 42.0, 100.0, 220.0, 20.0, 16.0, true),
            new TextFragment('Gamma one', false, false, 128.0, 105.0, 175.0, 15.0, 11.0, false, true),
            new TextFragment('4210.50', false, false, 128.0, 500.0, 550.0, 15.0, 11.0, false),
            new TextFragment('Delta two', false, false, 158.0, 105.0, 175.0, 15.0, 11.0, false),
            new TextFragment('4380.75', false, false, 158.0, 500.0, 550.0, 15.0, 11.0, false),
        ];
    }

    private static function pageNumber(): TextFragment
    {
        return new TextFragment('31', false, false, 20.0, 43.0, 59.0, 15.0, 11.0, false);
    }

    /**
     * @param list<TextFragment> $fragments
     *
     * @return list<string>
     */
    private static function textsOf(array $fragments): array
    {
        return array_map(static fn(TextFragment $fragment): string => $fragment->text, $fragments);
    }

    /**
     * @return list<float>
     */
    private static function boxOf(TextFragment $fragment): array
    {
        return [$fragment->left, $fragment->top, $fragment->right, $fragment->height];
    }
}
