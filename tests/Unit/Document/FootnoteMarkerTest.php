<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Document;

use PdfReader\Document\FootnoteMarker;
use PHPUnit\Framework\TestCase;

final class FootnoteMarkerTest extends TestCase
{
    public function testEncodesTheNumberBetweenTwoPrivateCharacters(): void
    {
        self::assertSame("\u{E000}12\u{E001}", FootnoteMarker::encode(12));
    }

    public function testReplacesEveryMarkerWithWhatTheCallbackReturns(): void
    {
        $text = 'Studien' . FootnoteMarker::encode(1) . ' und Quellen' . FootnoteMarker::encode(2) . '.';

        self::assertSame('Studien[1] und Quellen[2].', FootnoteMarker::replace($text, static fn(int $number): string => '[' . $number . ']'));
        self::assertSame('Studien und Quellen.', FootnoteMarker::strip($text));
    }

    public function testStripsAWholeListOfMarkersWithItsCommaAndASingleMarkerAsBefore(): void
    {
        self::assertSame('Einleitung Text', FootnoteMarker::strip('Einleitung' . FootnoteMarker::encode(1) . ', ' . FootnoteMarker::encode(2) . ' Text'));
        self::assertSame('Einleitung Text', FootnoteMarker::strip('Einleitung' . FootnoteMarker::encode(1) . ' Text'));
        self::assertSame('Eins, zwei', FootnoteMarker::strip('Eins' . FootnoteMarker::encode(1) . ', zwei'));
    }

    public function testFindsTheMarkersInsideTheTextButNotAtItsStart(): void
    {
        $text = FootnoteMarker::encode(3) . ' Quelle mit Verweis' . FootnoteMarker::encode(4);

        self::assertSame([4], FootnoteMarker::numbersAfterTheStart($text));
        self::assertSame([], FootnoteMarker::numbersAfterTheStart('Kein Verweis 5'));
    }

    public function testReadsTheNumberAFootnoteLineStartsWith(): void
    {
        self::assertSame([1, 'Marti, M. (2020)'], FootnoteMarker::leadingNumber(FootnoteMarker::encode(1) . ' Marti, M. (2020)'));
        self::assertSame([12, 'Bericht des Bundesrates'], FootnoteMarker::leadingNumber('12 Bericht des Bundesrates'));
        self::assertNull(FootnoteMarker::leadingNumber('1. Auf welcher Grundlage'));
        self::assertNull(FootnoteMarker::leadingNumber('Marti, M. (2020)'));
        // bvb p26: "2 838 980 (Vorjahr ...)" is an amount, "10 118. Geschäftsbericht" a footnote 10 with a cited page.
        self::assertNull(FootnoteMarker::leadingNumber('2 838 980 (Vorjahr: CHF 3 235 211) enthalten.'));
        self::assertNull(FootnoteMarker::leadingNumber('2 838'));
        self::assertSame([10, '118. Geschäftsbericht'], FootnoteMarker::leadingNumber('10 118. Geschäftsbericht'));
    }

    public function testTellsARaisedNumberAtTheStartFromAPlainOne(): void
    {
        self::assertTrue(FootnoteMarker::startsWithMarker(FootnoteMarker::encode(1) . ' https://www.police.be.ch'));
        self::assertFalse(FootnoteMarker::startsWithMarker('12 Monate nach der Abstimmung'));
        self::assertFalse(FootnoteMarker::startsWithMarker('Studien' . FootnoteMarker::encode(1) . ' zeigen'));
    }
}
