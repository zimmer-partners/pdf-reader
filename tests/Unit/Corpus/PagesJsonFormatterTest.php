<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\PagesJsonFormatter;
use PHPUnit\Framework\TestCase;

final class PagesJsonFormatterTest extends TestCase
{
    public function testWritesThePrintedNumbersAndTheLinesLeftPerPageNumberedFrom1(): void
    {
        $json = PagesJsonFormatter::json([[3], [], [4, 5]], [[], [['footer', 'Seite x']], []]);

        self::assertSame([
            'pages' => [
                ['page' => 1, 'numbers' => [3], 'linesLeft' => []],
                ['page' => 2, 'numbers' => [], 'linesLeft' => [['zone' => 'footer', 'text' => 'Seite x']]],
                ['page' => 3, 'numbers' => [4, 5], 'linesLeft' => []],
            ],
        ], json_decode($json, true));
    }

    public function testWritesTheHalvesOfTheNumbersWhenTheyAreGiven(): void
    {
        $json = PagesJsonFormatter::json([[1], []], [[], []], [[1], []]);

        self::assertSame([[1], []], array_column(json_decode($json, true)['pages'], 'sides'));
    }

    public function testNumbersAndLinesMustBeGivenForTheSamePages(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PagesJsonFormatter::json([[1]], []);
    }
}
