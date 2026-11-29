<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Structure\ListMarker;
use PHPUnit\Framework\TestCase;

final class ListMarkerTest extends TestCase
{
    public function testRecognisesATextThatIsOnlyAMarker(): void
    {
        foreach (['•', '–', '-', 'o', '1.', '12)', 'a)', 'a.', 'c.', "\u{F0B7}"] as $marker) {
            self::assertTrue(ListMarker::isOnlyAMarker($marker), $marker);
        }
    }

    public function testATextWithMoreThanAMarkerIsNone(): void
    {
        foreach (['1. Auf welcher Grundlage', '11. Juni 1979', '01.', 'Juli 1995', 'ab)', 'ab.', 'A.', '100.', ''] as $text) {
            self::assertFalse(ListMarker::isOnlyAMarker($text), $text);
        }
    }

    public function testALetterWithADotIsAMarkerLikeALetterWithAParenthesis(): void
    {
        // 26.5439.01: "a." at the tab stop, the question after it.
        $marker = ListMarker::parse('a. Wie hoch ist das Nettowachstum der Baumanzahl?');

        self::assertNotNull($marker);
        self::assertSame('a.', $marker->label);
        self::assertSame(1, $marker->ordinal);
        self::assertSame('Wie hoch ist das Nettowachstum der Baumanzahl?', $marker->text);
        self::assertNotSame(ListMarker::parse('a) Wie hoch')?->style, $marker->style);
    }

    public function testALetterWithoutASpaceAfterTheDotIsNoMarker(): void
    {
        foreach (['z.B. die Kosten', 'a.a.O. Seite 3', 'Ab. 3'] as $text) {
            self::assertNull(ListMarker::parse($text), $text);
        }
    }

    public function testASmallOAtItsOwnTabStopIsABullet(): void
    {
        // 26.5406.01: the second bullet of Word is a small "o", set apart from the text of the item.
        $marker = ListMarker::ofLine(LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['h) die Informatikkommission (IK).', 159.0, 360.0]], 940.0));

        self::assertNotNull($marker);
        self::assertSame(ListMarker::BULLET, $marker->label);
        self::assertSame('h) die Informatikkommission (IK).', $marker->text);
    }

    public function testAWordThatStartsALineIsNoBulletEvenWhenItIsAnO(): void
    {
        self::assertNull(ListMarker::ofLine(LayoutBuilder::line('o sole mio, sang der Chor am Jubiläum', 200.0)));
        self::assertNull(ListMarker::ofLine(LayoutBuilder::lineWithRuns([['oder', 106.0, 140.0], ['auch nicht', 159.0, 360.0]], 200.0)));
    }

    public function testALineIsReadLikeItsText(): void
    {
        self::assertSame('1.', ListMarker::ofLine(LayoutBuilder::line('1. Auf welcher Grundlage', 200.0))?->label);
        self::assertNull(ListMarker::ofLine(LayoutBuilder::line('Auf welcher Grundlage', 200.0)));
    }
}
