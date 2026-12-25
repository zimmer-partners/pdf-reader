<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\PositionsByPage;
use PHPUnit\Framework\TestCase;

final class PositionsByPageTest extends TestCase
{
    public function testThePositionsOfAPageStandInTheOrderOfTheFlow(): void
    {
        $positions = PositionsByPage::of([self::itemOn(0), self::itemOn(2), self::itemOn(0), self::itemOn(2)]);

        self::assertSame([0, 2], $positions->onPage(0));
        self::assertSame([], $positions->onPage(1));
        self::assertSame([1, 3], $positions->onPage(2));
        self::assertSame([], $positions->onPage(3));
    }

    public function testAFootnoteAtTheEndOfTheFlowIsNoItemOfItsPage(): void
    {
        $positions = PositionsByPage::of([self::itemOn(0), self::itemOn(1), self::footnoteOn(0)]);

        self::assertSame([0], $positions->onPage(0));
        self::assertSame(1, $positions->endOfPage(0));
        self::assertSame(2, $positions->endOfPage(1));
    }

    public function testThePageWithoutItemsEndsWhereThePagesBeforeItEnd(): void
    {
        $positions = PositionsByPage::of([self::itemOn(1), self::itemOn(1), self::itemOn(3)]);

        self::assertSame(0, $positions->endOfPage(0));
        self::assertSame(2, $positions->endOfPage(1));
        self::assertSame(2, $positions->endOfPage(2));
        self::assertSame(3, $positions->endOfPage(3));
        self::assertSame(3, $positions->endOfPage(9), 'a page behind the last one with an item');
    }

    public function testAPageEndsBehindAnItemOfAnEarlierPageThatStandsFurtherBack(): void
    {
        $positions = PositionsByPage::of([self::itemOn(1), self::itemOn(0), self::itemOn(2)]);

        self::assertSame(2, $positions->endOfPage(1));
    }

    public function testAFlowWithoutItemsEndsAtItsStart(): void
    {
        self::assertSame(0, PositionsByPage::of([])->endOfPage(4));
    }

    private static function itemOn(int $pageIndex): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::paragraph('Text'), $pageIndex);
    }

    private static function footnoteOn(int $pageIndex): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::footnote(1, '1', 'Note'), $pageIndex);
    }
}
