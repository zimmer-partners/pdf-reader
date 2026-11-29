<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\LineDiff;
use PHPUnit\Framework\TestCase;

final class LineDiffTest extends TestCase
{
    public function testListsOnlyTheLinesThatDiffer(): void
    {
        $before = ['[H1] Titel', '[PARAGRAPH] a', '[PARAGRAPH] b', '[PARAGRAPH] c'];
        $after = ['[H1] Titel', '[PARAGRAPH] a b', '[PARAGRAPH] c', '[FN 1] Quelle'];

        self::assertSame(['- [PARAGRAPH] a', '- [PARAGRAPH] b', '+ [PARAGRAPH] a b', '+ [FN 1] Quelle'], LineDiff::changes($before, $after));
    }

    public function testEqualListsHaveNoChanges(): void
    {
        self::assertSame([], LineDiff::changes(['a', 'b'], ['a', 'b']));
    }

    public function testHandlesEmptySides(): void
    {
        self::assertSame(['+ a'], LineDiff::changes([], ['a']));
        self::assertSame(['- a'], LineDiff::changes(['a'], []));
    }
}
