<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutRun;
use PdfReader\Structure\AmountText;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\TableHeader;
use PHPUnit\Framework\TestCase;

final class EmphasisPartTest extends TestCase
{
    public function testNeighboursOfOneStyleAreMergedAndOneStyleLeavesNoParts(): void
    {
        self::assertSame([], EmphasisPart::mergedIfStyled([new EmphasisPart('a', true), new EmphasisPart('b', true)]));
        self::assertEquals(
            [new EmphasisPart('ab', true), new EmphasisPart('c')],
            EmphasisPart::mergedIfStyled([new EmphasisPart('a', true), new EmphasisPart('b', true), new EmphasisPart('c')]),
        );
    }

    public function testJoinedWithASpaceTheSeparatorTakesTheStyleOfBothNeighboursWhenTheyAreEqual(): void
    {
        $parts = EmphasisPart::joined([new EmphasisPart('Das', true)], [new EmphasisPart('neue', true)], 'Das neue');

        self::assertSame([], $parts);
        self::assertEquals(
            [new EmphasisPart('Das', true), new EmphasisPart(' neue')],
            EmphasisPart::joined([new EmphasisPart('Das', true)], [new EmphasisPart('neue')], 'Das neue'),
        );
    }

    public function testJoinedAcrossAHyphenRemovesItFromTheLastPart(): void
    {
        $parts = EmphasisPart::joined([new EmphasisPart('Haupt-', true)], [new EmphasisPart('stadt')], 'Hauptstadt');

        self::assertEquals([new EmphasisPart('Haupt', true), new EmphasisPart('stadt')], $parts);
        self::assertEquals(
            [new EmphasisPart('Nord-', true), new EmphasisPart('Süd')],
            EmphasisPart::joined([new EmphasisPart('Nord-', true)], [new EmphasisPart('Süd')], 'Nord-Süd'),
        );
    }

    public function testAnyOtherJoinedTextDropsTheParts(): void
    {
        self::assertNull(EmphasisPart::joined([new EmphasisPart('a', true)], [new EmphasisPart('b')], 'a / b'));
    }

    public function testThePartsOfAPieceOfTheText(): void
    {
        $parts = [new EmphasisPart('Das ', true), new EmphasisPart('neue'), new EmphasisPart(' Haus', false, true)];

        self::assertEquals([new EmphasisPart('as ', true), new EmphasisPart('ne')], EmphasisPart::cutOut($parts, 1, 5));
        self::assertEquals([new EmphasisPart('Haus', false, true)], EmphasisPart::cutOut($parts, 9, 4));
        self::assertSame([], EmphasisPart::cutOut([], 0, 4));
    }

    public function testWithTextKeepsThePartsOnlyWhileTheyWriteTheText(): void
    {
        $run = new LayoutRun('IntranetBL', 0.0, 10.0, parts: [new EmphasisPart('Intranet', true), new EmphasisPart('BL')]);

        self::assertCount(2, $run->withText('IntranetBL')->parts);
        self::assertSame([], $run->withText('IntranetBL2')->parts);
    }

    public function testJoinLinesKeepsTheStyleOfTheLinesAndDropsItWhenTheJoinedTextIsOther(): void
    {
        $header = new TableHeader(new AmountText(), new LineJoiner());
        $first = new LayoutRun('Das neue', 0.0, 10.0, parts: [new EmphasisPart('Das ', true), new EmphasisPart('neue')]);
        $second = new LayoutRun('Intranet', 0.0, 10.0);

        $joined = $header->joinLines($first, $second);
        self::assertSame('Das neue Intranet', $joined->text);
        self::assertEquals([new EmphasisPart('Das ', true), new EmphasisPart('neue Intranet')], $joined->parts);

        $hyphen = $header->joinLines(new LayoutRun('Haupt-', 0.0, 10.0, true), new LayoutRun('stadt', 0.0, 10.0));
        self::assertSame('Hauptstadt', $hyphen->text);
        self::assertEquals([new EmphasisPart('Haupt', true), new EmphasisPart('stadt')], $hyphen->parts);
    }
}
