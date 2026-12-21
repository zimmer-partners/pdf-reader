<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\MarginGlossExtractor;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Made up pages that pin one guard of the margin gloss reading each: a gloss that breaks the guard stays in its line. The
 * pages of the right margin have their body text from 128 to 664 (line height 18, pitch 19), those of the left margin from
 * 260 to 796, their glosses stand at 50 to 190.
 */
final class MarginGlossGuardsTest extends TestCase
{
    private const BODY = 'Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und weitergeht.';

    public function testALeftGlossOfTwoLinesIsTakenOutOfTheLines(): void
    {
        $described = $this->describe($this->extract($this->page([
            0 => [['Wohnraum für alle', 50.0, 150.0]],
            1 => [['bezahlbar halten', 50.0, 140.0]],
        ], 12, true)));

        self::assertSame('margin-note: Wohnraum für alle bezahlbar halten', $described[0]);
        self::assertSame(self::BODY, $described[1]);
        self::assertCount(13, $described);
    }

    public function testALineThatGoesOnAGlossMayBeMostlyDigitsButTheFirstLineMayNot(): void
    {
        $described = $this->describe($this->extract($this->page([
            0 => [['Kantonsjubiläum', 692.0, 790.0]],
            1 => [['2032/33 «BL200»', 692.0, 770.0]],
            6 => [['2032/33 «BL200»', 692.0, 770.0]],
        ], 12)));

        self::assertSame('margin-note: Kantonsjubiläum 2032/33 «BL200»', $described[0]);
        self::assertContains(self::BODY . ' 2032/33 «BL200»', $described);
    }

    public function testAGlossBesideAParagraphWithAWrappedDateDoesNotTearTheParagraph(): void
    {
        $page = $this->page([
            0 => [['Die Kommission hat nach intensiver Beratung die Vorlage verabschiedet und zwar am', 128.0, 664.0]],
            1 => [['12. März 2025 nach langer Diskussion wurde sie dem Rat vorgelegt und angenommen.', 128.0, 664.0], ['Beschluss vom März', 700.0, 804.0]],
            2 => [['Die Kommission hat nach intensiver Beratung die Vorlage verabschiedet und zwar am', 128.0, 664.0], ['Kommission schlägt vor', 700.0, 804.0]],
        ], 12);
        $described = $this->describe($this->extract($page));

        self::assertSame('margin-note: Beschluss vom März Kommission schlägt vor', $described[0]);
        self::assertStringStartsWith('Die Kommission hat nach intensiver Beratung', $described[1]);
        self::assertStringStartsWith('12. März 2025', $described[2]);
    }

    public function testANoteStandsBeforeTheLineAfterABlankLineOrAShortSentence(): void
    {
        $page = $this->page([
            3 => [['Das war der erste Absatz und er endet jetzt hier.', 128.0, 400.0]],
            4 => [['Ein neuer Absatz beginnt hier mit einer eigenen langen Zeile, die lang ist.', 128.0, 664.0], ['Neuer Gedanke', 700.0, 790.0]],
            5 => [['und er geht noch eine Zeile weiter und weiter bis zum Ende dieser Zeile.', 128.0, 664.0], ['dazu mehr', 700.0, 790.0]],
        ], 12);
        $described = $this->describe($this->extract($page));

        self::assertSame('margin-note: Neuer Gedanke dazu mehr', $described[4]);
        self::assertStringStartsWith('Ein neuer Absatz', $described[5]);
    }

    public function testANoteStandsBetweenAHeadingAndTheParagraphItsFirstLineIsBeside(): void
    {
        $lines = $this->lines($this->page([1 => [['Betriebskosten erst im', 692.0, 800.0]], 2 => [['Vollbetrieb bezifferbar', 692.0, 800.0]]], 12));
        $lines[0] = LayoutBuilder::lineWithRuns([['5.1.2 Unsichere Betriebskosten beim Museum', 128.0, 648.0, true]], 200.0, 17.0, 18.0);
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertSame('5.1.2 Unsichere Betriebskosten beim Museum', $described[0]);
        self::assertSame('margin-note: Betriebskosten erst im Vollbetrieb bezifferbar', $described[1]);
        self::assertSame(self::BODY, $described[2]);
    }

    public function testAnEightLineGlossIsTakenAndANineLineGlossStays(): void
    {
        $short = ['Das ist ein', 'Wort nach', 'dem andern', 'wie so oft', 'und mehr dazu', 'weiter geht', 'es nun hier', 'und endet'];
        $taken = $this->page($this->glossLines(array_slice($short, 0, 8)), 14);
        $stays = $this->page($this->glossLines([...array_slice($short, 0, 8), 'neun']), 14);

        self::assertSame(1, $this->countNotes($this->extract($taken)));
        self::assertSame(0, $this->countNotes($this->extract($stays)));
    }

    public function testAGlossOf159CharactersIsTakenAndOneOf161Stays(): void
    {
        $full = 'Aaaa bbbb cccc dddd eeee ffff';
        $taken = $this->page($this->glossLines([$full, $full, $full, $full, $full, 'Aaaa bbbb']), 14);
        $stays = $this->page($this->glossLines([$full, $full, $full, $full, $full, 'Aaaa bbbbbb']), 14);

        self::assertSame(1, $this->countNotes($this->extract($taken)));
        self::assertSame(0, $this->countNotes($this->extract($stays)));
    }

    public function testAGlossMustStandAGoodHalfLineHeightBeyondTheEdge(): void
    {
        $near = $this->page([0 => [['Zu nah am Rand', 671.0, 790.0]], 3 => [['Auch zu nah', 671.0, 790.0]]], 12);
        $far = $this->page([0 => [['Weit genug weg', 675.0, 790.0]], 3 => [['Auch weit genug', 675.0, 790.0]]], 12);

        self::assertSame(0, $this->countNotes($this->extract($near)));
        self::assertSame(2, $this->countNotes($this->extract($far)));
    }

    public function testTheSpaceBesideTheBodyTextIsNoMarginWhenItIsWiderThanTheBodyText(): void
    {
        // A chart set in the right half of the page beside text in the left half: its titles stand where glosses would.
        $glosses = [0 => [['Weit genug weg', 692.0, 790.0]], 3 => [['Auch weit genug', 692.0, 790.0]]];
        $column = $this->page([...$glosses, 10 => [['Abbildung 3: Entwicklung der Ausgaben der Gemeinden seit dem Jahr 2010', 692.0, 1250.0]]], 12);
        $margin = $this->page([...$glosses, 10 => [['Abbildung 3: Entwicklung der Ausgaben der Gemeinden seit dem Jahr 2010', 692.0, 1150.0]]], 12);

        self::assertSame(0, $this->countNotes($this->extract($column)));
        self::assertSame(1, $this->countNotes($this->extract($margin)));
    }

    public function testAGlossHasAtMostSixWordsAndFortyCharacters(): void
    {
        $words = $this->page([0 => [['Die so ist es an ja ob', 692.0, 804.0]], 3 => [['Die so ist es an ja ob', 692.0, 804.0]]], 12);
        $sixWords = $this->page([0 => [['Die so ist es an ja', 692.0, 804.0]], 3 => [['Die so ist es an ja', 692.0, 804.0]]], 12);
        $long = $this->page([0 => [['Aaaaaaa bbbbbbb ccccccc ddddddd eeeeeeeee', 692.0, 804.0]], 3 => [['Aaaaaaa bbbbbbb ccccccc ddddddd eeeeeeeee', 692.0, 804.0]]], 12);
        $limit = $this->page([0 => [['Aaaaaaa bbbbbbb ccccccc ddddddd eeeeeeee', 692.0, 804.0]], 3 => [['Aaaaaaa bbbbbbb ccccccc ddddddd eeeeeeee', 692.0, 804.0]]], 12);

        self::assertSame(0, $this->countNotes($this->extract($words)));
        self::assertSame(2, $this->countNotes($this->extract($sixWords)));
        self::assertSame(2, $this->countNotes($this->extract($limit)));
        self::assertSame(0, $this->countNotes($this->extract($long)));
    }

    public function testTheTextBesideAGlossHasFortyCharactersOrMore(): void
    {
        $forty = str_repeat('x', 39) . 'y';
        $short = str_repeat('x', 39);
        $taken = $this->page([0 => [[$forty, 128.0, 400.0], ['Beschluss vom März', 700.0, 804.0]], 3 => [[$forty, 128.0, 400.0], ['Zweiter Beschluss', 700.0, 804.0]]], 12);
        $stays = $this->page([0 => [[$short, 128.0, 400.0], ['Beschluss vom März', 700.0, 804.0]], 3 => [[$short, 128.0, 400.0], ['Zweiter Beschluss', 700.0, 804.0]]], 12);

        self::assertSame(2, $this->countNotes($this->extract($taken)));
        self::assertSame(0, $this->countNotes($this->extract($stays)));
    }

    public function testTwoGlossLinesMustShareTheirLeftOrRightEdgeWithinFourPixels(): void
    {
        $shared = $this->page([0 => [['Erste Notiz', 692.0, 780.0]], 4 => [['Zweite Notiz', 695.0, 800.0]]], 12);
        $rightShared = $this->page([0 => [['Erste Notiz', 692.0, 780.0]], 4 => [['Zweite lange Notiz', 700.0, 783.0]]], 12);
        $apart = $this->page([0 => [['Erste Notiz', 692.0, 780.0]], 4 => [['Zweite Notiz', 697.0, 800.0]]], 12);

        self::assertSame(2, $this->countNotes($this->extract($shared)));
        self::assertSame(2, $this->countNotes($this->extract($rightShared)));
        self::assertSame(0, $this->countNotes($this->extract($apart)));
    }

    public function testALineWhoseTextIsNotTheTextOfItsRunsIsLeftAlone(): void
    {
        $lines = $this->lines($this->page([0 => [['Erste Notiz', 692.0, 780.0]], 4 => [['Zweite Notiz', 692.0, 780.0]], 8 => [['Dritte Notiz', 692.0, 780.0]]], 12));
        $odd = $lines[8];
        $lines[8] = new LayoutLine('Anderer Text als die Runs', $odd->fontSize, $odd->bold, $odd->top, $odd->left, $odd->right, $odd->height, $odd->runs);
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertSame(2, $this->countNotes($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)]))));
        self::assertContains('Anderer Text als die Runs', $described);
    }

    public function testALongRunLineWithBodyTextReachingOverTheEdgeIsNoGlossLine(): void
    {
        $body = [['Eine lange Zeile mit viel Text darin', 128.0, 500.0], ['bis zum Rand hin', 600.0, 690.0], ['Notiz am Rand', 720.0, 810.0]];
        $described = $this->describe($this->extract($this->page([0 => $body, 4 => [['Zweite Notiz', 692.0, 780.0]], 8 => [['Dritte Notiz', 692.0, 780.0]]], 12)));

        self::assertContains('Eine lange Zeile mit viel Text darin bis zum Rand hin Notiz am Rand', $described);
    }

    public function testARunBeyondTheEdgeAloneOnALineThatContinuesNoGlossIsNoGloss(): void
    {
        $lines = $this->lines($this->page([0 => [['Erste Notiz', 692.0, 780.0]], 1 => [['zweite Zeile', 692.0, 780.0]]], 12));
        $lines[6] = LayoutBuilder::lineWithRuns([['Allein am Rand', 692.0, 780.0]], 200.0 + 6 * 19.0, 17.0, 18.0);
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertContains('Allein am Rand', $described);
        self::assertSame(1, count(array_filter($described, static fn(string $text): bool => str_starts_with($text, 'margin-note:'))));
    }

    public function testALeftGlossLineWhoseBodyTextBeginsLeftOfTheEdgeIsNoGlossLine(): void
    {
        $lines = [];
        foreach (range(0, 13) as $index) {
            $glosses = [0 => 'Wohnraum für alle', 1 => 'bezahlbar halten', 5 => 'Verkehr neu denken', 6 => 'und planen', 9 => 'Lärm schützen', 10 => 'und dämpfen'];
            $runs = isset($glosses[$index]) ? [[$glosses[$index], 50.0, 150.0], $index === 5 ? ['Ein Satz Text, der fast bis zum Rand geht.', 240.0, 560.0] : [self::BODY, 260.0, 796.0]] : [[self::BODY, 260.0, 796.0]];
            $lines[] = LayoutBuilder::lineWithRuns($runs, 200.0 + $index * 19.0, 17.0, 18.0);
        }
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertContains('Verkehr neu denken Ein Satz Text, der fast bis zum Rand geht.', $described);
        self::assertContains('margin-note: Wohnraum für alle bezahlbar halten', $described);
    }

    public function testTheFirstLineOfAGlossNeedsAWordAndMostlyLettersOnTheFollowingLinesNot(): void
    {
        $noWord = $this->page([0 => [['ab cd ef', 692.0, 780.0]], 4 => [['ab cd ef', 692.0, 780.0]]], 12);
        $digits = $this->page([0 => [['Total 2027 2028 2029', 692.0, 800.0]], 4 => [['Total 2027 2028 2029', 692.0, 800.0]]], 12);
        $mixed = $this->page([0 => [['Total 2027 28', 692.0, 800.0]], 4 => [['Total 2027 28', 692.0, 800.0]]], 12);

        self::assertSame(0, $this->countNotes($this->extract($noWord)));
        self::assertSame(0, $this->countNotes($this->extract($digits)));
        self::assertSame(2, $this->countNotes($this->extract($mixed)));
    }

    public function testAGlossBesideAMarginLineThatIsNoGlossIsPartOfALongerTextAndStays(): void
    {
        // Two glosses, each of two lines; a line of numbers stands in the margin a little below the first one.
        $described = $this->describe($this->extract($this->pageAt([
            200.0 => [['Erste Notiz', 692.0, 780.0]],
            219.0 => [['zweite Zeile', 692.0, 780.0]],
            254.0 => [['2027 2028', 692.0, 780.0]],
            400.0 => [['Andere Notiz', 692.0, 780.0]],
            419.0 => [['zweite Zeile', 692.0, 780.0]],
        ], 12)));

        self::assertContains('margin-note: Andere Notiz zweite Zeile', $described);
        self::assertNotContains('margin-note: Erste Notiz zweite Zeile', $described);
    }

    public function testAStackOfMoreThanEightLinesOfSeparateGlossesIsASidebarNoneOfThemIsAGloss(): void
    {
        $tops = [];
        foreach (range(0, 8) as $index) {
            $tops[200.0 + $index * 35.0] = [['Randtext ' . ['eins', 'zwei', 'drei', 'vier', 'fünf', 'sechs', 'sieben', 'acht', 'neun'][$index], 692.0, 800.0]];
        }

        self::assertSame(8, $this->countNotes($this->extract($this->pageAt(array_slice($tops, 0, 8, true), 14))));
        self::assertSame(0, $this->countNotes($this->extract($this->pageAt($tops, 14))));
    }

    public function testAPageNeedsEightLongRunsOrNothingBesideItToHaveEdges(): void
    {
        $eight = $this->page([1 => [['Erste Notiz', 692.0, 780.0]], 5 => [['Zweite Notiz', 692.0, 780.0]]], 8);
        $seven = $this->page([1 => [['Erste Notiz', 692.0, 780.0]], 5 => [['Zweite Notiz', 692.0, 780.0]]], 7);

        self::assertSame(2, $this->countNotes($this->extract($eight)));
        self::assertSame(0, $this->countNotes($this->extract($seven)));
    }

    public function testAPageWithFewLongRunsTakesTheEdgesOfThePageBesideItWhenItsOwnAgree(): void
    {
        $glossed = [0 => [['Erste Notiz', 692.0, 780.0]], 1 => [['Zweite Zeile', 692.0, 780.0]]];

        self::assertSame(1, $this->countNotes($this->extract($this->twoPages($glossed, 3, 664.0))));
        self::assertSame(0, $this->countNotes($this->extract($this->twoPages($glossed, 2, 664.0))), 'two long runs are too few to trust');
        self::assertSame(1, $this->countNotes($this->extract($this->twoPages($glossed, 3, 660.0))), 'edges 4 px apart agree');
        self::assertSame(0, $this->countNotes($this->extract($this->twoPages($glossed, 3, 659.0))), 'edges 5 px apart do not');
    }

    public function testAPageTakesTheEdgesOfThePageOfTheSameParityBeforeThoseOfTheNextPage(): void
    {
        // Pages 1 and 2 are set to 664, page 3 to 600: page 4 (few long runs, 664) takes the edges of page 2 (the same parity), not those of page 3.
        $glossed = [0 => [['Erste Notiz', 692.0, 780.0]], 2 => [['Zweite Notiz', 692.0, 780.0]]];
        $layout = LayoutBuilder::layout([
            $this->pageOf($this->page([], 10), 664.0),
            $this->pageOf($this->page([], 10), 664.0),
            $this->pageOf($this->page([], 10), 600.0),
            $this->pageOf($this->page($glossed, 3), 664.0),
        ]);

        self::assertSame(2, $this->countNotes($this->extract($layout)));
    }

    public function testAPageTakesTheEdgesOfTheNearestPageThatAgreesNotOfTheNearestOneThatHasEdges(): void
    {
        // Page 3 (few long runs, 664) has pages 1 and 5 at the same distance: page 1 is set to 600 (a table page), page 5 to 664.
        // The edges of page 1 do not agree, so those of page 5 are taken (bs-budget-2027 PDF page 96 beside page 94 and 98).
        $glossed = [0 => [['Erste Notiz', 692.0, 780.0]], 2 => [['Zweite Notiz', 692.0, 780.0]]];
        $layout = LayoutBuilder::layout([
            $this->pageOf($this->page([], 10), 600.0),
            $this->pageOf($this->page([], 10), 600.0),
            $this->pageOf($this->page($glossed, 3), 664.0),
            $this->pageOf($this->page([], 10), 600.0),
            $this->pageOf($this->page([], 10), 664.0),
        ]);

        self::assertSame(2, $this->countNotes($this->extract($layout)));
    }

    public function testAGlossFarFromTheEdgeIsAChartLabel(): void
    {
        $near = $this->page([0 => [['Gleich daneben', 820.0, 900.0]], 4 => [['Auch daneben', 820.0, 900.0]]], 12);
        $far = $this->page([0 => [['Weit weg am Rand', 860.0, 940.0]], 4 => [['Auch weit weg', 860.0, 940.0]]], 12);

        self::assertSame(2, $this->countNotes($this->extract($near)));
        self::assertSame(0, $this->countNotes($this->extract($far)));
    }

    public function testTheRunsOfAGlossStandInOneColumn(): void
    {
        $oneColumn = $this->page([0 => [['Erste Notiz', 692.0, 780.0], ['dazu mehr', 790.0, 850.0]], 4 => [['Zweite Notiz', 692.0, 780.0], ['dazu mehr', 790.0, 850.0]]], 12);
        $boxes = $this->page([0 => [['Erste Notiz', 692.0, 780.0], ['dazu mehr', 880.0, 940.0]], 4 => [['Zweite Notiz', 692.0, 780.0], ['dazu mehr', 880.0, 940.0]]], 12);

        self::assertSame(2, $this->countNotes($this->extract($oneColumn)));
        self::assertSame(0, $this->countNotes($this->extract($boxes)));
    }

    public function testOnTheLeftMoreThanHalfOfTheGlossesMustWrap(): void
    {
        $wrapping = $this->page([
            0 => [['Wohnraum für alle', 50.0, 150.0]],
            1 => [['bezahlbar halten', 50.0, 140.0]],
            5 => [['Verkehr neu denken', 50.0, 150.0]],
            6 => [['und planen', 50.0, 120.0]],
            10 => [['Einzeilige Notiz', 50.0, 150.0]],
        ], 14, true);
        $labels = $this->page([0 => [['Begründung', 50.0, 150.0]], 5 => [['Stellungnahme', 50.0, 150.0]], 10 => [['Antrag', 50.0, 150.0]]], 14, true);
        $half = $this->page([0 => [['Wohnraum für alle', 50.0, 150.0]], 1 => [['bezahlbar halten', 50.0, 140.0]], 5 => [['Einzeilige Notiz', 50.0, 150.0]]], 14, true);

        self::assertSame(3, $this->countNotes($this->extract($wrapping)));
        self::assertSame(0, $this->countNotes($this->extract($labels)));
        self::assertSame(0, $this->countNotes($this->extract($half)));
    }

    public function testOnAPageThatPassesTheTagsOfTheGlossColumnFarFromTheTextAreGlossesTooButOnAPageThatFailsTheyAreNot(): void
    {
        $passing = $this->page([
            0 => [['Wohnraum für alle', 150.0, 240.0]],
            1 => [['bezahlbar halten', 150.0, 230.0]],
            5 => [['Verkehr', 30.0, 62.0]],
            6 => [['sichern', 30.0, 60.0]],
            10 => [['Bildung', 30.0, 62.0]],
        ], 14, true);
        $failing = $this->page([
            0 => [['Wohnraum', 150.0, 240.0]],
            5 => [['Verkehr', 30.0, 62.0]],
            6 => [['sichern', 30.0, 60.0]],
            10 => [['Bildung', 30.0, 62.0]],
        ], 14, true);

        self::assertSame(['margin-note: Wohnraum für alle bezahlbar halten', 'margin-note: Verkehr sichern', 'margin-note: Bildung'], $this->notesOf($passing));
        self::assertSame([], $this->notesOf($failing));
    }

    public function testASingleGlossOfTheGlossColumnFarFromTheTextIsANoteWhenItWrapsAndNoneWhenItIsOneLine(): void
    {
        $wrapping = $this->page([4 => [['Hundesteuer', 30.0, 62.0]], 5 => [['merkblatt', 30.0, 60.0]]], 14, true);
        $oneLine = $this->page([4 => [['Hundesteuer', 30.0, 62.0]], 9 => [['Merkblatt', 30.0, 60.0]]], 14, true);

        self::assertSame(['margin-note: Hundesteuer merkblatt'], $this->notesOf($wrapping));
        self::assertSame([], $this->notesOf($oneLine));
    }

    public function testARunFarFromTheTextThatIsNotInTheGlossColumnIsAChartLabel(): void
    {
        $page = $this->page([
            0 => [['Wohnraum für alle', 150.0, 240.0]],
            1 => [['bezahlbar halten', 150.0, 230.0]],
            5 => [['Verkehr', 20.0, 52.0]],
            6 => [['sichern', 20.0, 50.0]],
            10 => [['Bildung', 40.0, 72.0]],
            11 => [['Kultur', 40.0, 70.0]],
        ], 14, true);

        self::assertSame(['margin-note: Wohnraum für alle bezahlbar halten', 'margin-note: Verkehr sichern'], $this->notesOf($page));
    }

    public function testTheLinesBelowColumnHeadingsAndOfTheNextPageAreNoGlosses(): void
    {
        $headed = [
            0 => [['Begriff', 50.0, 120.0, true], ['Erläuterung', 260.0, 380.0, true]],
            1 => [['Verkehrsrecht betreffend', 50.0, 190.0]],
            2 => [['Tempo dreissig', 50.0, 180.0]],
            6 => [['Strassenlärm sanieren', 50.0, 190.0]],
            7 => [['und schützen', 50.0, 150.0]],
        ];
        $continued = [1 => [['Wohnraum für alle', 50.0, 150.0]], 2 => [['bezahlbar halten', 50.0, 140.0]], 6 => [['Verkehr neu denken', 50.0, 150.0]], 7 => [['und planen', 50.0, 120.0]]];
        $withoutHeadings = [1 => $headed[1], 2 => $headed[2], 6 => $headed[6], 7 => $headed[7]];
        $layout = LayoutBuilder::layout([$this->pageOf($this->page($headed, 12, true), 796.0), $this->pageOf($this->page($continued, 12, true), 796.0)]);
        $plain = LayoutBuilder::layout([$this->pageOf($this->page($withoutHeadings, 12, true), 796.0)]);
        $later = LayoutBuilder::layout([$this->pageOf($this->page($headed, 12, true), 796.0), $this->pageOf($this->page([], 12, true), 796.0), $this->pageOf($this->page($continued, 12, true), 796.0)]);

        self::assertSame(0, $this->countNotes($this->extract($layout)));
        self::assertSame(2, $this->countNotes($this->extract($plain)));
        self::assertSame(2, $this->countNotes($this->extract($later)));
    }

    public function testALineThatGoesOnAGlossMayHaveFortyFourCharactersAndTenWordsAndTheFirstLineMayNot(): void
    {
        $tail = [7 => [['Zweite Notiz', 692.0, 800.0]], 8 => [['dazu', 692.0, 780.0]]];
        $long = $this->extract($this->page([2 => [['Strafverfolgung', 692.0, 800.0]], 3 => [['Strafverfolgung starken und Justizvollzug', 692.0, 900.0]]] + $tail, 14));
        $max = $this->extract($this->page([2 => [['Strafverfolgung', 692.0, 800.0]], 3 => [[str_repeat('a', 21) . ' ' . str_repeat('b', 22), 692.0, 900.0]]] + $tail, 14));
        $tenWords = $this->extract($this->page([2 => [['Strafverfolgung', 692.0, 800.0]], 3 => [['ab cd ef gh ij kl mn op qr st', 692.0, 900.0]]] + $tail, 14));
        $elevenWords = $this->extract($this->page([2 => [['Strafverfolgung', 692.0, 800.0]], 3 => [['ab cd ef gh ij kl mn op qr st uv', 692.0, 900.0]]] + $tail, 14));
        $longFirstLine = $this->extract($this->page([2 => [['Strafverfolgung starken und Justizvollzug', 692.0, 900.0]], 3 => [['dazu', 692.0, 780.0]]] + $tail, 14));

        self::assertContains('margin-note: Strafverfolgung Strafverfolgung starken und Justizvollzug', $this->describe($long));
        self::assertContains('margin-note: Strafverfolgung ' . str_repeat('a', 21) . ' ' . str_repeat('b', 22), $this->describe($max));
        self::assertContains('margin-note: Strafverfolgung ab cd ef gh ij kl mn op qr st', $this->describe($tenWords));
        // The line of eleven words is no gloss line: it cuts the chain above it, which is half a gloss then.
        self::assertNotContains('margin-note: Strafverfolgung', $this->describe($elevenWords));
        self::assertContains('margin-note: Zweite Notiz dazu', $this->describe($elevenWords));
        self::assertNotContains('margin-note: Strafverfolgung starken und Justizvollzug dazu', $this->describe($longFirstLine));
    }

    public function testAMarginLineOfBoldWordsWithoutTextBesideItIsNoColumnHeadingRowOfATable(): void
    {
        $lines = [];
        foreach (range(0, 13) as $index) {
            $runs = [[self::BODY, 128.0, 664.0]];
            if ($index === 3) {
                $runs = [['TIPP', 692.0, 760.0, true]];
            }
            if ($index === 4) {
                $runs[] = ['Erste Notiz', 692.0, 800.0];
            }
            if ($index === 5) {
                $runs[] = ['dazu mehr', 692.0, 780.0];
            }
            if ($index === 9) {
                $runs[] = ['Zweite Notiz', 692.0, 800.0];
            }
            if ($index === 10) {
                $runs[] = ['dazu mehr', 692.0, 780.0];
            }
            $lines[] = LayoutBuilder::lineWithRuns($runs, 200.0 + $index * 19.0, 17.0, 18.0);
        }
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertContains('margin-note: Zweite Notiz dazu mehr', $described);
    }

    public function testTheLinesBelowColumnHeadingsOnTheRightAndOfTheNextPageAreNoGlosses(): void
    {
        $headed = [
            0 => [['Begriff', 128.0, 200.0, true], ['Erläuterung', 692.0, 800.0, true]],
            1 => [['Verkehrsrecht betreffend', 692.0, 804.0]],
            2 => [['Tempo dreissig', 692.0, 804.0]],
            6 => [['Strassenlärm sanieren', 692.0, 804.0]],
            7 => [['und schützen', 692.0, 780.0]],
        ];
        $continued = [1 => [['Wohnraum für alle', 692.0, 804.0]], 2 => [['bezahlbar halten', 692.0, 780.0]], 6 => [['Verkehr neu denken', 692.0, 804.0]], 7 => [['und planen', 692.0, 770.0]]];
        $layout = LayoutBuilder::layout([$this->pageOf($this->page($headed, 12), 664.0), $this->pageOf($this->page($continued, 12), 664.0)]);
        $later = LayoutBuilder::layout([$this->pageOf($this->page($headed, 12), 664.0), $this->pageOf($this->page([], 12), 664.0), $this->pageOf($this->page($continued, 12), 664.0)]);

        self::assertSame(0, $this->countNotes($this->extract($layout)));
        self::assertSame(2, $this->countNotes($this->extract($later)));
    }

    public function testATableOfTwoColumnsDoesNotGoOnOverAnEmptiedScanPage(): void
    {
        $headed = [
            0 => [['Begriff', 128.0, 200.0, true], ['Erläuterung', 692.0, 800.0, true]],
            1 => [['Verkehrsrecht betreffend', 692.0, 804.0]],
            2 => [['Tempo dreissig', 692.0, 804.0]],
        ];
        $continued = [1 => [['Wohnraum für alle', 692.0, 804.0]], 2 => [['bezahlbar halten', 692.0, 780.0]], 6 => [['Verkehr neu denken', 692.0, 804.0]], 7 => [['und planen', 692.0, 770.0]]];
        $stamp = LayoutBuilder::page([LayoutBuilder::lineWithRuns([['Annexe 1', 128.0, 200.0]], 200.0, 17.0, 18.0)]);
        $overAScan = LayoutBuilder::layout([$this->page($headed, 12), $stamp, $this->page($continued, 12)])->withoutTheContentOfPages([2]);
        $overAnEmptyPage = LayoutBuilder::layout([$this->page($headed, 12), LayoutBuilder::page([]), $this->page($continued, 12)]);

        self::assertSame(2, $this->countNotes($this->extract($overAScan)), 'the table ends before the scan page');
        self::assertSame(0, $this->countNotes($this->extract($overAnEmptyPage)), 'an empty page does not end the table');
    }

    public function testAMarginTextOfMoreThanEightLinesIsNoGlossAndNoPieceOfItIs(): void
    {
        $sidebar = [];
        foreach (range(0, 11) as $index) {
            $sidebar[$index] = [['Zeile ' . $index . ' der Randspalte', 692.0, 800.0]];
        }
        $cutSidebar = [0 => [['Erste Notiz hier', 692.0, 780.0]], 1 => [['zweite Zeile', 692.0, 780.0]], 2 => [['dritte Zeile', 692.0, 780.0]], 4 => [['Ein Rest ohne Text daneben', 692.0, 780.0]], 8 => [['Dritte Notiz', 692.0, 780.0]], 9 => [['vierte Zeile', 692.0, 780.0]]];
        $cutDescribed = $this->describe($this->extract($this->page($cutSidebar, 14)));

        self::assertSame(0, $this->countNotes($this->extract($this->page($sidebar, 14))));
        self::assertContains('margin-note: Dritte Notiz vierte Zeile', $cutDescribed);
    }

    public function testTheRestOfALineAfterAGlossIsTakenOutHasTheSizeAndWeightOfItsOwnRuns(): void
    {
        $bodyRun = ['möglichst der gesamte zur Verfügung stehende Betrag auch', 128.0, 664.0, false, false, false, [], 17.0];
        $glossRun = ['Plafond Nummer eins wichtig', 690.0, 800.0, true, false, false, [], 20.0];
        $line = new LayoutLine('möglichst der gesamte zur Verfügung stehende Betrag auch Plafond Nummer eins wichtig', 20.0, true, 219.0, 128.0, 800.0, 18.0, [
            new LayoutRun($bodyRun[0], 128.0, 664.0, false, false, false, [], 17.0),
            new LayoutRun($glossRun[0], 690.0, 800.0, true, false, false, [], 20.0),
        ]);
        $lines = $this->lines($this->page([0 => [['Damit auch bei Projektverzögerungen oder anderen Gründen mehr', 128.0, 664.0], ['Investitionsprogramm', 686.0, 807.0, true]]], 12));
        $lines[1] = $line;
        $described = $this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)]));
        $rest = $described->items[2]->line;

        self::assertSame('möglichst der gesamte zur Verfügung stehende Betrag auch', $rest?->text);
        self::assertFalse($rest?->bold);
        self::assertSame(17.0, $rest?->fontSize);
    }

    public function testAGlossOnTheLeftOrTheRightIsTakenOnPagesWithGlossesOnBothSidesTheSideWithMoreLinesWins(): void
    {
        $lines = [];
        foreach (range(0, 11) as $index) {
            $runs = [[self::BODY, 260.0, 796.0]];
            if ($index <= 2) {
                array_unshift($runs, [['Wohnraum für alle', 'bezahlbar halten', 'und mehr'][$index], 50.0, 150.0]);
            }
            if ($index === 5) {
                $runs[] = ['Rechte Notiz', 830.0, 920.0];
            }
            if ($index === 8) {
                $runs[] = ['Zweite Notiz', 830.0, 920.0];
            }
            $lines[] = LayoutBuilder::lineWithRuns($runs, 200.0 + $index * 19.0, 17.0, 18.0);
        }
        $described = $this->describe($this->extract(LayoutBuilder::layout([LayoutBuilder::page($lines)])));

        self::assertContains('margin-note: Wohnraum für alle bezahlbar halten und mehr', $described);
        self::assertNotContains('margin-note: Rechte Notiz', $described);
    }

    /**
     * @param list<string> $texts the lines of one gloss, one to a line of the page from the second line on
     *
     * @return array<int, non-empty-list<array{0: string, 1: float, 2: float}>>
     */
    private function glossLines(array $texts): array
    {
        $special = [];
        foreach ($texts as $index => $text) {
            $special[$index + 1] = [[$text, 692.0, 804.0]];
        }

        return $special;
    }

    /**
     * @param array<int, non-empty-list<array{0: string, 1: float, 2: float, 3?: bool}>> $glossed the lines of page two
     */
    private function twoPages(array $glossed, int $longLines, float $rightEdge): PdfLayout
    {
        return LayoutBuilder::layout([
            $this->pageOf($this->page([], 10), 664.0),
            $this->pageOf($this->page($glossed, $longLines), $rightEdge),
        ]);
    }

    private function pageOf(LayoutPage $page, float $rightEdge): LayoutPage
    {
        $lines = array_map(static function (LayoutLine $line) use ($rightEdge): LayoutLine {
            $runs = array_map(static fn(LayoutRun $run): LayoutRun => $run->text === self::BODY ? new LayoutRun($run->text, $run->left, $rightEdge) : $run, $line->runs);

            return $runs === $line->runs ? $line : new LayoutLine($line->text, $line->fontSize, $line->bold, $line->top, $line->left, $line->right, $line->height, $runs);
        }, $page->lines);

        return LayoutBuilder::page($lines);
    }

    /**
     * A page of $count lines of body text; the lines named in $special are built from the given runs (text, left, right,
     * bold) instead, those on the left with their body text to the right of the glosses.
     *
     * @param array<int, non-empty-list<array{0: string, 1: float, 2: float, 3?: bool}>> $special the runs to add to the body text of a line, or alone where they carry their own text
     */
    private function page(array $special, int $count, bool $left = false): LayoutPage
    {
        $lines = [];

        for ($index = 0; $index < $count; ++$index) {
            $top = 200.0 + $index * 19.0;
            $body = $left ? [self::BODY, 260.0, 796.0] : [self::BODY, 128.0, 664.0];
            $runs = [$body];

            if (isset($special[$index])) {
                $runs = $this->withBody($special[$index], $left, $body);
            }

            $lines[] = LayoutBuilder::lineWithRuns($runs, $top, 17.0, 18.0);
        }

        return LayoutBuilder::page($lines);
    }

    /**
     * @param non-empty-list<array{0: string, 1: float, 2: float, 3?: bool}> $special
     * @param array{0: string, 1: float, 2: float}                           $body
     *
     * @return non-empty-list<array{0: string, 1: float, 2: float, 3?: bool}>
     */
    private function withBody(array $special, bool $left, array $body): array
    {
        // A line that has a run among the body text (a left edge of 128 on the right, 260 and more on the left) brings its own body.
        if ($left) {
            return $special[array_key_last($special)][1] >= 260.0 ? $special : [...$special, $body];
        }

        return $special[0][1] < 400.0 ? $special : [$body, ...$special];
    }

    /**
     * A page whose lines stand at the given tops (the body text from 128 to 664 on the other lines of the grid of 19 px).
     *
     * @param array<float, non-empty-list<array{0: string, 1: float, 2: float}>> $runsByTop lines at their own tops, beside body text
     */
    private function pageAt(array $runsByTop, int $count): LayoutPage
    {
        $lines = [];
        for ($index = 0; $index < $count; ++$index) {
            $lines[200.0 + $index * 19.0 + 1000.0] = LayoutBuilder::lineWithRuns([[self::BODY, 128.0, 664.0]], 1200.0 + $index * 19.0, 17.0, 18.0);
        }
        foreach ($runsByTop as $top => $runs) {
            $lines[(float) $top] = LayoutBuilder::lineWithRuns([[self::BODY, 128.0, 664.0], ...$runs], (float) $top, 17.0, 18.0);
        }
        ksort($lines);

        return LayoutBuilder::page(array_values($lines));
    }

    /**
     * @return list<LayoutLine>
     */
    private function lines(LayoutPage $page): array
    {
        return array_values($page->lines);
    }

    private function extract(PdfLayout|LayoutPage $layout): StructureDraft
    {
        $layout = $layout instanceof LayoutPage ? LayoutBuilder::layout([$layout]) : $layout;

        return (new MarginGlossExtractor(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));
    }

    /**
     * @return list<string>
     */
    private function notesOf(LayoutPage $page): array
    {
        return array_values(array_filter($this->describe($this->extract($page)), static fn(string $text): bool => str_starts_with($text, 'margin-note: ')));
    }

    private function countNotes(StructureDraft $draft): int
    {
        return count(array_filter($draft->items, static fn(FlowItem $item): bool => $item->block !== null));
    }

    /**
     * @return list<string>
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(
            static fn(FlowItem $item): string => $item->block !== null ? ($item->block->customKind ?? $item->block->kind->value) . ': ' . $item->block->text : ($item->line->text ?? ''),
            $draft->items,
        );
    }
}
