<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\MarginNotePlacing;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class MarginNotePlacingTest extends TestCase
{
    public function testFindsTheStartOfTheParagraphTwoLinesAbove(): void
    {
        self::assertSame(3, MarginNotePlacing::findParagraphStart(5, [0 => true, 3 => true, 6 => true]));
    }

    public function testTakesThePositionItselfWhenItStartsAParagraph(): void
    {
        self::assertSame(3, MarginNotePlacing::findParagraphStart(3, [0 => true, 3 => true]));
    }

    public function testFindsTheParagraphThatStartsAtTheFirstPosition(): void
    {
        self::assertSame(0, MarginNotePlacing::findParagraphStart(2, [0 => true, 3 => true]));
    }

    public function testKeepsThePositionWhenNoParagraphStartsAtOrBeforeIt(): void
    {
        self::assertSame(2, MarginNotePlacing::findParagraphStart(2, [4 => true]));
    }

    public function testBuildsANoteOnThePageOfTheItem(): void
    {
        $bounds = new FlowBounds(100.0, 200.0, 300.0, 400.0);
        $item = FlowItem::ofBlock(TextBlock::paragraph('beside'), 4, LayoutBuilder::PAGE_HEIGHT, $bounds, 12);

        $note = MarginNotePlacing::noteAt($item, 'Note');

        self::assertEquals(FlowItem::ofBlock(TextBlock::custom(TextBlock::MARGIN_NOTE, 'Note'), 4, LayoutBuilder::PAGE_HEIGHT, null, 12), $note);
    }

    public function testPutsNotesBeforeAndAfterOnePositionInTheirOrder(): void
    {
        $items = [self::paragraph('first'), self::paragraph('second'), self::paragraph('third')];
        $notesBefore = [1 => [self::paragraph('before 1'), self::paragraph('before 2')]];
        $notesAfter = [1 => [self::paragraph('after 1'), self::paragraph('after 2')]];

        $flow = MarginNotePlacing::insert($items, $notesBefore, $notesAfter);

        self::assertSame(['first', 'before 1', 'before 2', 'second', 'after 1', 'after 2', 'third'], self::textsOf($flow));
    }

    public function testSkipsAHoleInTheItemsButKeepsItsNotes(): void
    {
        $items = [0 => self::paragraph('first'), 2 => self::paragraph('third')];
        $notesBefore = [1 => [self::paragraph('before')], 3 => [self::paragraph('before the end')]];
        $notesAfter = [1 => [self::paragraph('after')]];

        $flow = MarginNotePlacing::insert($items, $notesBefore, $notesAfter);

        self::assertSame(['first', 'before', 'after', 'third', 'before the end'], self::textsOf($flow));
    }

    private static function paragraph(string $text): FlowItem
    {
        return FlowItem::ofBlock(TextBlock::paragraph($text), 0);
    }

    /**
     * @param list<FlowItem> $flow
     *
     * @return list<string|null>
     */
    private static function textsOf(array $flow): array
    {
        return array_map(static fn(FlowItem $item): ?string => $item->block?->text, $flow);
    }
}
