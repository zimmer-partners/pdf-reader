<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Layout\RotatedWord;
use PdfReader\Layout\TextDirection;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\UnreadRotatedText;
use PHPUnit\Framework\TestCase;

final class UnreadRotatedTextTest extends TestCase
{
    public function testListsEveryRotatedLineLeftInTheDraftAfterTheEntriesItHas(): void
    {
        $pageNumber = new RemovedText(3, '3', RemovalReason::PageNumber);
        $draft = new StructureDraft([], [], removedTexts: [$pageNumber], rotatedWords: [
            0 => [self::word('Print', 4), self::word('or', 4), self::word('type.', 4), self::word('Instructions', 2)],
            2 => [self::word('Anhang', 0)],
        ]);

        $result = new UnreadRotatedText()->apply($draft);

        self::assertEquals(
            [
                $pageNumber,
                new RemovedText(1, 'Print or type.', RemovalReason::Rotated),
                new RemovedText(1, 'Instructions', RemovalReason::Rotated),
                new RemovedText(3, 'Anhang', RemovalReason::Rotated),
            ],
            $result->removedTexts,
        );
        self::assertSame([], $result->rotatedWords);
    }

    public function testListsThePagesFromTheFirstToTheLast(): void
    {
        $draft = new StructureDraft([], [], rotatedWords: [4 => [self::word('Anhang', 0)], 1 => [self::word('Kapitel', 0)]]);

        self::assertEquals(
            [new RemovedText(2, 'Kapitel', RemovalReason::Rotated), new RemovedText(5, 'Anhang', RemovalReason::Rotated)],
            new UnreadRotatedText()->apply($draft)->removedTexts,
        );
    }

    public function testListsNoLineWithoutAVisibleCharacter(): void
    {
        $draft = new StructureDraft([], [], rotatedWords: [0 => [self::word("\u{200B}", 0), self::word('Kapitel', 1)]]);

        self::assertEquals([new RemovedText(1, 'Kapitel', RemovalReason::Rotated)], new UnreadRotatedText()->apply($draft)->removedTexts);
    }

    public function testReturnsADraftWithoutRotatedWordsAsItIs(): void
    {
        $draft = new StructureDraft([], [], removedTexts: [new RemovedText(1, '1', RemovalReason::PageNumber)]);

        self::assertSame($draft, new UnreadRotatedText()->apply($draft));
    }

    private static function word(string $text, int $lineIndex): RotatedWord
    {
        return new RotatedWord($text, 40.0, 270.0, 52.0, 310.0, TextDirection::QuarterTurnLeft, $lineIndex, null);
    }
}
