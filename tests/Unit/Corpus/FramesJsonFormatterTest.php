<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\FramesJsonFormatter;
use PHPUnit\Framework\TestCase;

final class FramesJsonFormatterTest extends TestCase
{
    public function testWritesTheFrameInPerMilleAndTheThreeFlagsPerPageNumberedFrom1(): void
    {
        $json = FramesJsonFormatter::json([
            ['frame' => [104, 905], 'hasHeader' => true, 'hasFooter' => true, 'hasFootnotes' => false],
            ['frame' => null, 'hasHeader' => false, 'hasFooter' => false, 'hasFootnotes' => false],
        ]);

        self::assertSame([
            'pages' => [
                ['page' => 1, 'frame' => ['top' => 104, 'bottom' => 905], 'header' => true, 'footer' => true, 'footnotes' => false],
                ['page' => 2, 'frame' => null, 'header' => false, 'footer' => false, 'footnotes' => false],
            ],
        ], json_decode($json, true));
    }

    public function testConvertsPixelsToPerMilleOfThePageHeight(): void
    {
        self::assertSame([104, 905], FramesJsonFormatter::perMille(131.0, 1142.0, 1262.0));
        self::assertSame([0, 1000], FramesJsonFormatter::perMille(-5.0, 1300.0, 1262.0));
    }
}
