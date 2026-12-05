<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\TextFragment;
use PHPUnit\Framework\TestCase;

final class FragmentRowsTest extends TestCase
{
    public function testFragmentsOfOneVisibleLineWhoseTopsDifferByAFewPixelsAreOneRowFromLeftToRight(): void
    {
        $title = $this->fragment('eine Herausforderung', top: 237.0, left: 453.0, height: 17.0);
        $number = $this->fragment('2.2', top: 240.0, left: 128.0, height: 14.0);

        $rows = FragmentRows::of([$title, $number]);

        self::assertSame([[$number, $title]], $rows);
    }

    public function testTwoLinesAreTwoRowsFromTopToBottom(): void
    {
        $lower = $this->fragment('Zweite', top: 300.0, left: 94.0, height: 14.0);
        $upper = $this->fragment('Erste', top: 240.0, left: 94.0, height: 14.0);

        self::assertSame([[$upper], [$lower]], FragmentRows::of([$lower, $upper]));
    }

    public function testNoFragmentsGiveNoRows(): void
    {
        self::assertSame([], FragmentRows::of([]));
    }

    private function fragment(string $text, float $top, float $left, float $height): TextFragment
    {
        return new TextFragment($text, false, false, $top, $left, $left + 50.0, $height, 14.0, false);
    }
}
