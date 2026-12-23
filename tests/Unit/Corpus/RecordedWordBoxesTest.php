<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\RecordedWordBoxes;
use PdfReader\Layout\PdfLayout;
use PHPUnit\Framework\TestCase;

final class RecordedWordBoxesTest extends TestCase
{
    public function testNamesThePagesThatCouldNotBeTurnedPerReason(): void
    {
        $layout = new PdfLayout([], pagesNotTurned: [1 => 'unexpected TypeError', 4 => 'unexpected LogicException', 5 => 'unexpected TypeError']);

        self::assertSame(
            "a: could not turn page 2, 6 (unexpected TypeError)\na: could not turn page 5 (unexpected LogicException)\n",
            RecordedWordBoxes::noticeOfPagesNotTurned('a', $layout),
        );
    }

    public function testSaysNothingWhenNoPageFailedToTurnOrTheGitStateDoesNotKnowTheTurn(): void
    {
        self::assertSame('', RecordedWordBoxes::noticeOfPagesNotTurned('a', new PdfLayout([])));
        self::assertSame('', RecordedWordBoxes::noticeOfPagesNotTurned('a', new \stdClass()));
    }
}
