<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\FootnoteMarker;
use PdfReader\Structure\SentenceEnd;
use PHPUnit\Framework\TestCase;

final class SentenceEndTest extends TestCase
{
    public function testPunctuationAndQuotesEndASentence(): void
    {
        foreach (['Ein Satz.', 'Wirklich?', 'Nein!', 'Folgendes:', 'Erstens;', 'Er sagte «ja»', 'Er sagte "ja"', 'Reichen sie aus?)', 'Siehe oben.)', 'Eine Liste [wirklich!]'] as $text) {
            self::assertTrue(SentenceEnd::isAt($text), $text);
        }
    }

    public function testAWordWithoutPunctuationDoesNotEndASentence(): void
    {
        self::assertFalse(SentenceEnd::isAt('der Regierungsrat und'));
        self::assertFalse(SentenceEnd::isAt('aufschlüsseln nach Quartier)'));
    }

    public function testAFootnoteMarkerAfterTheFullStopIsIgnored(): void
    {
        self::assertTrue(SentenceEnd::isAt('Das muss gemacht werden.' . FootnoteMarker::encode(3)));
        self::assertFalse(SentenceEnd::isAt('Das muss gemacht' . FootnoteMarker::encode(3)));
    }

    public function testAClosingQuoteAloneEndsNoSentenceWhenQuotesAreIgnored(): void
    {
        self::assertFalse(SentenceEnd::isAtIgnoringClosingQuotes('Anzug betreffend «Bildfahndung mit KI-Tools ermöglichen»'));
        self::assertTrue(SentenceEnd::isAtIgnoringClosingQuotes('«Das Volk hat immer recht.»'));
        self::assertTrue(SentenceEnd::isAtIgnoringClosingQuotes('Der Rat beschliesst:'));
        self::assertFalse(SentenceEnd::isAtIgnoringClosingQuotes('»'));
    }

    public function testAColonOrASemicolonAnnouncesWhatFollows(): void
    {
        self::assertTrue(SentenceEnd::announcesWhatFollows('Einbettung in die Kommissionsstruktur (13 Mitglieder):'));
        self::assertTrue(SentenceEnd::announcesWhatFollows('Mitglieder des Grossen Rates;'));
        self::assertFalse(SentenceEnd::announcesWhatFollows('zur Verfügung stellen dürfte.'));
    }
}
