<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\DrawingBox;
use PHPUnit\Framework\TestCase;

final class DrawingBoxTest extends TestCase
{
    public function testAFinishedGroupCarriesBothFactsInEitherOrder(): void
    {
        $group = new DrawingBox(0.0, 0.0, 100.0, 100.0);

        foreach ([$group->asJoinedByConnector()->asImageWithMarksOnly(), $group->asImageWithMarksOnly()->asJoinedByConnector()] as $marked) {
            self::assertTrue($marked->isJoinedByConnector);
            self::assertTrue($marked->isImageWithMarksOnly);
        }
    }
}
