<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use PdfReader\Document\TextBlock;
use PdfReader\Render\FootnoteIndex;
use PHPUnit\Framework\TestCase;

final class FootnoteIndexTest extends TestCase
{
    public function testFootnotesAreFoundByTheirNumberAndOfTwoWithOneNumberTheFirstWins(): void
    {
        $first = TextBlock::footnote(2, '2', 'first');
        $blocks = [TextBlock::paragraph('text'), $first, TextBlock::footnote(2, '2', 'second'), TextBlock::footnote(1, '1', 'one')];

        $footnotes = FootnoteIndex::byNumber($blocks);

        self::assertSame([2, 1], array_keys($footnotes));
        self::assertSame($first, $footnotes[2]);
    }
}
