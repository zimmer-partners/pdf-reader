<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\RemovedFlowItem;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class RemovedFlowItemTest extends TestCase
{
    public function testALineItemGivesItsLineTextOnThePageCountedFromOne(): void
    {
        $item = FlowItem::ofLine(LayoutBuilder::line('Seite 3', 40.0), 2, LayoutBuilder::PAGE_HEIGHT);

        self::assertEquals(new RemovedText(3, 'Seite 3', RemovalReason::PageNumber), RemovedFlowItem::of($item, RemovalReason::PageNumber));
    }

    public function testABlockItemGivesItsReadableText(): void
    {
        $rows = [new TableRow([new TableCell('Phasen'), new TableCell('von')])];
        $item = FlowItem::ofBlock(TextBlock::table($rows), 0);

        self::assertEquals(new RemovedText(1, 'Phasen von', RemovalReason::TextOfAGraphic), RemovedFlowItem::of($item, RemovalReason::TextOfAGraphic));
    }

    public function testABlankLineGivesNoEntry(): void
    {
        $item = FlowItem::ofLine(LayoutBuilder::line(" \u{00A0}\u{200B}", 40.0), 0, LayoutBuilder::PAGE_HEIGHT);

        self::assertNull(RemovedFlowItem::of($item, RemovalReason::RunningHeaderOrFooter));
    }

    public function testABlockWithoutTextGivesNoEntry(): void
    {
        $item = FlowItem::ofBlock(TextBlock::table([]), 0);

        self::assertNull(RemovedFlowItem::of($item, RemovalReason::TextOfAGraphic));
    }
}
