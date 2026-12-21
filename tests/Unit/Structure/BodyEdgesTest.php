<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\BodyEdges;
use PdfReader\Structure\FlowItem;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class BodyEdgesTest extends TestCase
{
    private const LONG = 'Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und weitergeht.';

    public function testALongRunThatStandsAloneAtItsLeftEdgeDoesNotMoveTheEdges(): void
    {
        $lefts = [...array_fill(0, 8, 285.0), 84.0];
        $edges = BodyEdges::ofPages($this->items($lefts), [0 => array_keys($lefts)]);

        self::assertEquals([0 => new BodyEdges(285.0, 885.0)], $edges);
    }

    public function testAPageWhoseLongRunsShareNoLeftEdgeHasNoEdges(): void
    {
        $lefts = array_map(static fn(int $index): float => 80.0 + 10.0 * $index, range(0, 8));

        self::assertSame([], BodyEdges::ofPages($this->items($lefts), [0 => array_keys($lefts)]));
    }

    /**
     * @param list<float> $lefts
     *
     * @return list<FlowItem>
     */
    private function items(array $lefts): array
    {
        return array_map(
            static fn(float $left, int $index): FlowItem => FlowItem::ofLine(LayoutBuilder::lineWithRuns([[self::LONG, $left, $left + 600.0]], 200.0 + $index * 19.0), 0, LayoutBuilder::PAGE_HEIGHT),
            $lefts,
            array_keys($lefts),
        );
    }
}
