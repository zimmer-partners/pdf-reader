<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\PageMarks;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;

final class PageMarksTest extends TestCase
{
    public function testTheFirstBlockOfEachPrintedPageOpensIt(): void
    {
        $blocks = [
            TextBlock::paragraph('a'),
            TextBlock::paragraph('b')->onPage(1, '1'),
            TextBlock::paragraph('c')->onPage(1, '1'),
            TextBlock::paragraph('d')->onPage(2, '2'),
            TextBlock::footnote(1, '1', 'f')->onPage(3, '3'),
            TextBlock::paragraph('e')->onPage(2, '2'),
            TextBlock::paragraph('f')->onPage(9, '1'),
        ];

        self::assertSame([1 => '1', 3 => '2'], PageMarks::of($blocks));
    }

    public function testAPageWithoutPrintedNumbersAndAnUnsafePageGiveNoMarks(): void
    {
        self::assertSame([], PageMarks::of([TextBlock::paragraph('a')->onPage(1, null), TextBlock::paragraph('b')->onPage(2, 'a b')]));
        self::assertSame('p-12', PageMarks::anchorOf('12'));
    }
}
