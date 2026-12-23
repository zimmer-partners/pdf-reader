<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\RotatedTextMatcher;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\RotatedWordStyle;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\TextDirection;
use PdfReader\Layout\TextFragment;
use PdfReader\Tests\Support\MadeUpSidewaysSheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The made-up sheet stands for what poppler reports, so its words have to be recognised as rotated text of the right way
 * and style.
 */
final class MadeUpSidewaysSheetTest extends TestCase
{
    #[DataProvider('directions')]
    public function testTheMatcherGivesEveryWordBackWithItsWayAndItsStyle(TextDirection $direction): void
    {
        $page = self::sheet($direction)->drawnPage()->page;
        $narrowFragments = array_values(array_filter($page->fragments, static fn(TextFragment $fragment): bool => $fragment->isFarTooNarrow()));
        $rotatedText = new RotatedTextMatcher()->match(self::sheet($direction)->wordBoxes(), $narrowFragments, $page->width, $page->height);

        self::assertCount(3, $narrowFragments);
        self::assertEquals(
            [
                ['Alpha', $direction, new RotatedWordStyle(16.0, true, false)],
                ['Beta', $direction, new RotatedWordStyle(16.0, true, false)],
                ['Gamma', $direction, new RotatedWordStyle(11.0, false, true)],
                ['1', $direction, new RotatedWordStyle(11.0, false, false)],
            ],
            array_map(static fn(RotatedWord $word): array => [$word->text, $word->direction, $word->style], $rotatedText->words),
        );
        self::assertSame([[], [], [], []], [$rotatedText->uprightFragmentIndexes, $rotatedText->outsideFragmentIndexes, $rotatedText->unplacedFragmentIndexes, $rotatedText->squeezedFragmentIndexes]);
    }

    /**
     * @return iterable<string, array{TextDirection}>
     */
    public static function directions(): iterable
    {
        yield 'read from the bottom up' => [TextDirection::QuarterTurnLeft];
        yield 'read from the top down' => [TextDirection::QuarterTurnRight];
    }

    public function testThePlacesOnTheSheetFollowTheWayOfTheText(): void
    {
        $lineUp = self::sheet(TextDirection::QuarterTurnLeft)->wordBoxes()->lines[1];
        $lineDown = self::sheet(TextDirection::QuarterTurnRight)->wordBoxes()->lines[1];

        self::assertSame([40.0, 962.0, 60.0, 1162.0], [$lineUp->left, $lineUp->top, $lineUp->right, $lineUp->bottom]);
        self::assertSame([832.0, 100.0, 852.0, 300.0], [$lineDown->left, $lineDown->top, $lineDown->right, $lineDown->bottom]);
    }

    public function testTheRulesStandInPositionsOfTheSheet(): void
    {
        self::assertEquals([new RuledLine(false, 120.0, 362.0, 1162.0), new RuledLine(true, 1162.0, 120.0, 240.0)], self::sheet(TextDirection::QuarterTurnLeft)->rules()->lines);
        self::assertEquals([new RuledLine(false, 772.0, 100.0, 900.0), new RuledLine(true, 100.0, 652.0, 772.0)], self::sheet(TextDirection::QuarterTurnRight)->rules()->lines);
    }

    private static function sheet(TextDirection $direction): MadeUpSidewaysSheet
    {
        return new MadeUpSidewaysSheet(
            $direction,
            [
                new TextFragment('Alpha Beta', false, false, 40.0, 100.0, 300.0, 20.0, 16.0, true),
                new TextFragment('Gamma', false, false, 128.0, 105.0, 145.0, 15.0, 11.0, false, true),
                new TextFragment('1', false, false, 158.0, 545.0, 552.0, 15.0, 11.0, false),
            ],
            [new RuledLine(true, 120.0, 100.0, 900.0), new RuledLine(false, 100.0, 120.0, 240.0)],
            [new TextFragment('31', false, false, 20.0, 43.0, 59.0, 15.0, 11.0, false)],
        );
    }
}
