<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Structure\ComparisonKey;
use PdfReader\Structure\DotLeaderLine;
use PdfReader\Structure\HeadingNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HelpersTest extends TestCase
{
    public function testComparisonKeyIgnoresCaseSpacesAndPunctuation(): void
    {
        self::assertSame(ComparisonKey::of('2.2  Erdbeben «Basel»'), ComparisonKey::of('2.2 erdbeben basel'));
        self::assertSame('2ausgangslage', ComparisonKey::of('2. Ausgangslage'));
    }

    /** @return array<string, array{string, ?string, ?int, ?string}> */
    public static function headingNumbers(): array
    {
        return [
            'chapter with dot' => ['1. Begehren', '1', 1, 'Begehren'],
            'chapter without dot' => ['2 Hintergrund', '2', 1, 'Hintergrund'],
            'section' => ['2.1 Ausgangslage', '2.1', 2, 'Ausgangslage'],
            'subsection' => ['2.2.1 Stellenwert und Ziel', '2.2.1', 3, 'Stellenwert und Ziel'],
            'no number' => ['Ausgangslage', null, null, null],
            'number only' => ['2.2.1', null, null, null],
            'amount' => ['5.571 Franken', null, null, null],
        ];
    }

    #[DataProvider('headingNumbers')]
    public function testParsesTheNumberOfAHeading(string $text, ?string $number, ?int $depth, ?string $title): void
    {
        $parsed = HeadingNumber::parse($text);

        self::assertSame($number, $parsed?->number);
        self::assertSame($depth, $parsed?->depth);
        self::assertSame($title, $parsed?->title);
    }

    public function testRecognisesTableOfContentsEntriesByTheirDotLeaders(): void
    {
        self::assertTrue(DotLeaderLine::isEntry('2.2.1 Stellenwert ........................ 4'));
        self::assertTrue(DotLeaderLine::isEntry('Begehren .................... 12 '));
        self::assertFalse(DotLeaderLine::isEntry('Er sagte ... und ging.'));
        self::assertFalse(DotLeaderLine::isEntry('Ein Satz mit der Zahl 4'));
    }

    public function testRecognisesAnEntryWhoseTitleLeavesRoomForTwoDotsOnly(): void
    {
        // 25.0711.01, chapter 6: the long title leaves room for two dots before the page number.
        self::assertTrue(DotLeaderLine::isEntry('Anzug Jo Vergeat und Konsorten betreffend Erdbebenübungen Basel-Stadt .. 13'));
        self::assertSame('Anzug Jo Vergeat und Konsorten betreffend Erdbebenübungen Basel-Stadt', DotLeaderLine::withoutLeaderAndPage('Anzug Jo Vergeat und Konsorten betreffend Erdbebenübungen Basel-Stadt .. 13'));
        self::assertFalse(DotLeaderLine::isEntry('gemäss Art. 13'));
    }

    public function testStripsLeadersAndPageNumber(): void
    {
        self::assertSame('2.2.1 Stellenwert und Ziel', DotLeaderLine::withoutLeaderAndPage('2.2.1 Stellenwert und Ziel .............. 4'));
    }
}
