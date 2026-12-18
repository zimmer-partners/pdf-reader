<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Render\BlockGroups;
use PHPUnit\Framework\TestCase;

final class BlockGroupsTest extends TestCase
{
    public function testConsecutiveListItemsAreOneGroup(): void
    {
        $groups = BlockGroups::of([
            TextBlock::paragraph('text'),
            TextBlock::listItem('-', 1, 'a'),
            TextBlock::listItem('-', 1, 'b'),
            TextBlock::paragraph('more'),
        ]);

        self::assertCount(3, $groups);
        self::assertFalse($groups[0]->isList);
        self::assertTrue($groups[1]->isList);
        self::assertCount(2, $groups[1]->blocks);
    }

    public function testAChangeOfTheQuoteStateSplitsAList(): void
    {
        $groups = BlockGroups::of([
            TextBlock::listItem('-', 1, 'a'),
            TextBlock::listItem('-', 1, 'b')->asQuote(),
        ]);

        self::assertCount(2, $groups);
        self::assertFalse($groups[0]->isQuoted);
        self::assertTrue($groups[1]->isQuoted);
    }

    public function testFootnotesAreLeftOutAndInterruptNothing(): void
    {
        $blocks = [TextBlock::listItem('-', 1, 'a'), TextBlock::footnote(1, '1', 'note'), TextBlock::listItem('-', 1, 'b')];

        self::assertCount(1, BlockGroups::of($blocks));
    }

    public function testAGroupCarriesTheAnchorsOfThePrintedPagesItsBlocksOpen(): void
    {
        $groups = BlockGroups::of([
            TextBlock::paragraph('a')->onPage(1, '7'),
            TextBlock::listItem('-', 1, 'b')->onPage(2, '8'),
            TextBlock::listItem('-', 1, 'c')->onPage(2, '8'),
            TextBlock::listItem('-', 1, 'd')->onPage(3, '9'),
        ]);

        self::assertSame(['p-7'], $groups[0]->pageAnchors);
        self::assertSame(['p-8', 'p-9'], $groups[1]->pageAnchors);
    }
}
