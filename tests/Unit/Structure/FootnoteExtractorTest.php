<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\LayoutLine;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Document\TextBlock;
use PdfReader\Document\TocEntry;
use PHPUnit\Framework\TestCase;

final class FootnoteExtractorTest extends TestCase
{
    private const FOOTNOTE_SIZE = 8.0;

    /** Fills a row of a table with more characters than the running text of a page has. */
    private const FIGURES = ' 1’118 1’160 1’084 1’120 1’100 17’811 18’984 18’221 19’000 18’000 1’118 1’160 1’084 1’120 1’100 17’811 18’984 18’221 19’000 18’000 1’118 1’160 1’084';

    /** Starts every page, so that the body style is clear; describe() leaves it out. */
    private const RUNNING_TEXT = 'Der Regierungsrat legt dem Grossen Rat einen ausführlichen Bericht über die Massnahmen vor, '
        . 'die in den letzten Jahren zur Vorsorge getroffen wurden, und beantragt die nötigen Mittel für die kommenden Jahre.';

    public function testMovesAFootnoteToTheEndAndKeepsItsMarker(): void
    {
        $result = $this->extract([[
            $this->body('Gemäss wissenschaftlichen Studien' . FootnoteMarker::encode(1) . ' liegen die', 200.0),
            $this->body('Herausforderungen in mehreren Bereichen.', 219.0),
            $this->small(FootnoteMarker::encode(1) . ' Marti, M. (2020): Understanding', 1137.0),
            $this->small('earthquake communication.', 1149.0),
        ]]);

        self::assertSame([
            'Gemäss wissenschaftlichen Studien' . FootnoteMarker::encode(1) . ' liegen die',
            'Herausforderungen in mehreren Bereichen.',
            'footnote 1 (1): Marti, M. (2020): Understanding earthquake communication.',
        ], $this->describe($result));
    }

    public function testKeepsTheHyphenOfADoiInsideAFootnote(): void
    {
        $result = $this->extract([[
            $this->body('Studien' . FootnoteMarker::encode(1) . ' zeigen das.', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Marti, M. (2020): PhD Thesis, ETH Zürich, doi: 10.3929/ethz-', 1137.0),
            $this->small('b-000417933 – und darin zitierte Quellen.', 1147.0),
        ]]);

        self::assertSame('footnote 1 (1): Marti, M. (2020): PhD Thesis, ETH Zürich, doi: 10.3929/ethz-b-000417933 – und darin zitierte Quellen.', $this->describe($result)[1]);
    }

    public function testAFootnoteStartingWithAPlainNumberIsFoundAsWell(): void
    {
        $result = $this->extract([[
            $this->body('Ein Bericht' . FootnoteMarker::encode(2) . ' liegt vor.', 200.0),
            $this->small('2 Bericht des Regierungsrates vom 1. März 2024.', 1137.0),
        ]]);

        self::assertSame('footnote 1 (2): Bericht des Regierungsrates vom 1. März 2024.', $this->describe($result)[1]);
    }

    public function testNumbersTheFootnotesThroughTheDocumentWhenAPageStartsAgainAtOne(): void
    {
        $result = $this->extract([
            [
                $this->body('Erste Seite' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
                $this->small(FootnoteMarker::encode(1) . ' Erste Quelle.', 1137.0),
            ],
            [
                $this->body('Zweite Seite' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
                $this->small(FootnoteMarker::encode(1) . ' Zweite Quelle.', 1137.0),
            ],
        ]);

        self::assertSame([
            'Erste Seite' . FootnoteMarker::encode(1) . ' mit Verweis.',
            'Zweite Seite' . FootnoteMarker::encode(2) . ' mit Verweis.',
            'footnote 1 (1): Erste Quelle.',
            'footnote 2 (1): Zweite Quelle.',
        ], $this->describe($result));
    }

    public function testAMarkerWithoutFootnoteOnItsPageBecomesItsNumberAgain(): void
    {
        $result = $this->extract([[
            $this->body('Eine Fläche von 20 m' . FootnoteMarker::encode(2) . ' genügt.', 200.0),
        ]]);

        self::assertSame(['Eine Fläche von 20 m2 genügt.'], $this->describe($result));
    }

    public function testRewritesTheMarkersInsideTheRunsOfALineAsWell(): void
    {
        $result = $this->extract([[
            LayoutBuilder::lineWithRuns([['Kosten' . FootnoteMarker::encode(2), 94.0, 200.0], ['302’000', 700.0, 760.0]], 200.0),
            $this->body('Ein Satz mit Verweis' . FootnoteMarker::encode(1) . ' im Text.', 219.0),
            $this->small(FootnoteMarker::encode(1) . ' Eine Quelle.', 1137.0),
        ]]);

        $line = $result->items[1]->line;
        self::assertNotNull($line);
        self::assertSame('Kosten2 302’000', $line->text);
        self::assertSame(['Kosten2', '302’000'], array_map(static fn($run): string => $run->text, $line->runs));
        self::assertSame(700.0, $line->runs[1]->left, 'the positions stay');
    }

    public function testAFootnoteWithoutMarkerStaysText(): void
    {
        $result = $this->extract([[
            $this->body('Ein Text ohne Verweis.', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Eine Quelle ohne Verweis.', 1137.0),
            $this->small('3 Noch eine Quelle.', 1149.0),
        ]]);

        self::assertSame(['Ein Text ohne Verweis.', '1 Eine Quelle ohne Verweis.', '3 Noch eine Quelle.'], $this->describe($result));
    }

    public function testFootnotesBelowAQuotedTextOnTheNextPageBelongToItsMarkers(): void
    {
        // 26.5151.02: the quoted question has three footnotes. They stand below its last line in the middle of the
        // second page, the markers on the first page.
        $result = $this->extract([
            [
                $this->body('Straftaten begangen zu haben' . FootnoteMarker::encode(1) . '. Gemäss einem Artikel', 200.0),
                $this->body('der Basler Zeitung' . FootnoteMarker::encode(2) . ' gelang es einer Privatperson.', 219.0),
            ],
            [
                $this->body('5. Bei welchen Delikten sollen KI-Tools erlaubt werden?', 474.0),
                $this->small(FootnoteMarker::encode(1) . ' https://www.police.be.ch/de/start.html', 516.0),
                $this->small(FootnoteMarker::encode(2) . ' https://www.bazonline.ch/bern-kantonspolizei-', 539.0),
                $this->small('fahndet-nach-31-teilnehmern', 551.0),
                $this->body('Christoph Hochuli»', 586.0),
            ],
        ]);

        self::assertSame([
            'Straftaten begangen zu haben' . FootnoteMarker::encode(1) . '. Gemäss einem Artikel',
            'der Basler Zeitung' . FootnoteMarker::encode(2) . ' gelang es einer Privatperson.',
            '5. Bei welchen Delikten sollen KI-Tools erlaubt werden?',
            'Christoph Hochuli»',
            'footnote 1 (1): https://www.police.be.ch/de/start.html',
            'footnote 2 (2): https://www.bazonline.ch/bern-kantonspolizei-fahndet-nach-31-teilnehmern',
        ], $this->describe($result));
    }

    public function testFootnotesAwayFromTheFootAndFootnotesAtTheFootAreNumberedInTheirOrder(): void
    {
        $result = $this->extract([
            [
                $this->body('Ein Zitat' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            ],
            [
                $this->small(FootnoteMarker::encode(1) . ' Quelle des Zitats.', 300.0),
                $this->body('Die Antwort' . FootnoteMarker::encode(1) . ' mit eigenem Verweis.', 500.0),
                $this->small(FootnoteMarker::encode(1) . ' Quelle der Antwort.', 1137.0),
            ],
        ]);

        self::assertSame([
            'Ein Zitat' . FootnoteMarker::encode(1) . ' mit Verweis.',
            'Die Antwort' . FootnoteMarker::encode(2) . ' mit eigenem Verweis.',
            'footnote 1 (1): Quelle des Zitats.',
            'footnote 2 (1): Quelle der Antwort.',
        ], $this->describe($result));
    }

    public function testANoteBelowATableBelongsToTheMarkerAboveItOnTheSamePage(): void
    {
        $result = $this->extract([[
            $this->body('Kosten' . FootnoteMarker::encode(1) . ' 302’000', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Inklusive Mehrwertsteuer.', 240.0),
            $this->body('Der Text geht weiter.', 300.0),
        ]]);

        self::assertSame([
            'Kosten' . FootnoteMarker::encode(1) . ' 302’000',
            'Der Text geht weiter.',
            'footnote 1 (1): Inklusive Mehrwertsteuer.',
        ], $this->describe($result));
    }

    public function testTheRaisedParagraphNumbersOfALawAreNoFootnotes(): void
    {
        // A draft of a law: every paragraph starts with a raised number and a reference to another law carries a
        // marker. The lines are as large as the line with the marker.
        $result = $this->extract([[
            $this->small('Die Beiträge nach dem Gesetz' . FootnoteMarker::encode(1) . ' werden gewährt.', 300.0),
            $this->small(FootnoteMarker::encode(1) . ' Der Regierungsrat kann den Kreis einschränken.', 340.0),
            $this->small(FootnoteMarker::encode(2) . ' Höhere Beiträge können gewährt werden.', 360.0),
        ]]);

        self::assertSame([
            'Die Beiträge nach dem Gesetz1 werden gewährt.',
            '1 Der Regierungsrat kann den Kreis einschränken.',
            '2 Höhere Beiträge können gewährt werden.',
        ], $this->describe($result));
    }

    public function testANoteAwayFromTheFootClaimsOnlyTheMarkerOfItsOwnPageWhenThatPageHasOne(): void
    {
        // zh budget 2027: "Konsolidierte Rechnung1" on page 1 has its note in the size of the text; the note "1 Legende"
        // of page 3 belongs to the marker "Budgetkredite1" of page 3, not to the one two pages back.
        $result = $this->extract([
            [$this->body('Konsolidierte Rechnung' . FootnoteMarker::encode(1) . ', in Franken', 200.0)],
            [$this->body('Zweite Seite.', 200.0)],
            [
                $this->body('Budgetkredite' . FootnoteMarker::encode(1) . ' in Franken', 200.0),
                $this->small(FootnoteMarker::encode(1) . ' Legende zu den Budgetkrediten.', 300.0),
            ],
        ]);

        self::assertSame([
            'Konsolidierte Rechnung1, in Franken',
            'Zweite Seite.',
            'Budgetkredite' . FootnoteMarker::encode(1) . ' in Franken',
            'footnote 1 (1): Legende zu den Budgetkrediten.',
        ], $this->describe($result));
    }

    public function testANoteClaimsTheMarkersOfTheRepeatedHeaderOfItsTableOnEarlierPages(): void
    {
        // bl-afp 2027-2030, pages 402 to 404: the header "Eigenkapital1 (in Mio.)" of a table repeats on every page, the
        // notes stand under its last page.
        $header = 'Eigenkapital' . FootnoteMarker::encode(1) . ' (in Mio.)';
        $result = $this->extract([
            [$this->body($header, 100.0)],
            [$this->body($header, 100.0)],
            [
                $this->body($header, 100.0),
                $this->small(FootnoteMarker::encode(1) . ' Eigenkapital der Beteiligungen.', 300.0),
            ],
        ]);

        self::assertSame([$header, $header, $header, 'footnote 1 (1): Eigenkapital der Beteiligungen.'], $this->describe($result));
    }

    public function testAFootnoteAtTheFootClaimsTheMarkersOfTheRepeatedHeaderOfItsTableOnEarlierPages(): void
    {
        $header = 'Eigenkapital' . FootnoteMarker::encode(1) . ' (in Mio.)';
        $result = $this->extract([
            [$this->body($header, 200.0)],
            [$this->body($header, 200.0)],
            [
                $this->body($header, 200.0),
                $this->small(FootnoteMarker::encode(1) . ' Eigenkapital der Beteiligungen.', 1137.0),
            ],
            [$this->body('Eigenkapital' . FootnoteMarker::encode(1) . ' anderswo', 200.0)],
        ]);

        self::assertSame([$header, $header, $header, 'Eigenkapital1 anderswo', 'footnote 1 (1): Eigenkapital der Beteiligungen.'], $this->describe($result));
    }

    public function testNotesBelowATableSetLargerThanItsRowsButSmallerThanTheBodyAreFootnotes(): void
    {
        // bs-budget 2027 p120: the table is set in 8 px, the notes below it in 10 px, the text of the document in 12 px;
        // the notes start with a plain number and stand above the footnote area.
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows([
                    'Projekte in Vorprojektierung «design»' . FootnoteMarker::encode(1) . ' Anz. 42 45 62 82 80' . self::FIGURES,
                    'Bauvolumen im VV Mio. Fr. 150 149 164 170 -' . FootnoteMarker::encode(2) . self::FIGURES,
                ], 200.0),
                $this->note('1 Bei dieser Kennzahl sind ebenfalls Projekte aufgeführt, die', 300.0),
                $this->note('gestalterische Leistungen erbringen.', 312.0),
                $this->note('2 Eine Prognose ist nicht möglich.', 324.0),
                $this->body('Der Text geht weiter.', 400.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Projekte in Vorprojektierung «design»' . FootnoteMarker::encode(1) . ' Anz. 42 45 62 82 80' . self::FIGURES,
            'Bauvolumen im VV Mio. Fr. 150 149 164 170 -' . FootnoteMarker::encode(2) . self::FIGURES,
            'Der Text geht weiter.',
            'footnote 1 (1): Bei dieser Kennzahl sind ebenfalls Projekte aufgeführt, die gestalterische Leistungen erbringen.',
            'footnote 2 (2): Eine Prognose ist nicht möglich.',
        ], $this->describe($result));
    }

    public function testARaisedNumberInsideTheTextOfANoteStaysItsPlainNumber(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Kosten' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES, 'Zweite Zeile' . self::FIGURES], 200.0),
                $this->note('1 Misst die Kosten pro m' . FootnoteMarker::encode(2) . ' Fläche.', 300.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame('Misst die Kosten pro m2 Fläche.', $result->items[array_key_last($result->items)]->block?->text);
    }

    public function testANumberedLineSetInTheSizeOfTheBodyBelowATableIsNoFootnote(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Kosten' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES], 200.0),
                $this->body('1 Der Regierungsrat kann den Kreis einschränken.', 300.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Kosten1' . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            '1 Der Regierungsrat kann den Kreis einschränken.',
        ], $this->describe($result));
    }

    public function testANumberWithoutMarkerOnItsPageStaysAParagraphBelowATable(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Kosten' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES, 'Zweite Zeile' . self::FIGURES], 200.0),
                $this->note('4 Eine Anmerkung ohne Verweis.', 300.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Kosten1' . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            'Zweite Zeile' . self::FIGURES,
            '4 Eine Anmerkung ohne Verweis.',
        ], $this->describe($result));
    }

    public function testANumberedNameBetweenNumberedNamesWithoutMarkersIsNoNote(): void
    {
        // 26.0939.01 p18: a street list "23 Forellenweg" on a page with a raised 23 in its table.
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows([
                    'Syn' . FootnoteMarker::encode(23) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
                    'Univ Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
                ], 200.0),
                $this->note('22 Gartenweg', 288.0),
                $this->note('23 Forellenweg', 300.0),
                $this->note('24 Hirschgasse', 312.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Syn23 Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            'Univ Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            '22 Gartenweg',
            '23 Forellenweg',
            '24 Hirschgasse',
        ], $this->describe($result));
    }

    public function testALineThatStartsWithANumberContinuesTheNoteAboveItWhenNoMarkerHasThatNumber(): void
    {
        // bs-budget 2027 p235: the note 2 ends in "(§ 98 Abs." and its last line starts with "1 Ziff. 3 GOG).";
        // the page has no marker 1 (source: https://media.bs.ch/original_file/8e87be7e2b85ff0c0642d099e76549265c945e3b/budget-2027.pdf).
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                $this->note('1 Ziff. 3 GOG).', 312.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs. 1 Ziff. 3 GOG).',
        ], $this->describe($result));
    }

    public function testALineThatStartsWithANumberOfAMarkerOnThePageStartsANoteOfItsOwn(): void
    {
        // The same shape, but nothing took the marker 1 yet: the line starts the note 1 as before.
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows([
                    'Kosten' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
                    'Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
                ], 200.0),
                $this->note('2 Anzahl der Verfahren (§ 98 Abs.', 300.0),
                $this->note('1 Ziff. 3 GOG).', 312.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Kosten' . FootnoteMarker::encode(2) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            'Zeile' . FootnoteMarker::encode(1) . self::FIGURES,
            'footnote 1 (2): Anzahl der Verfahren (§ 98 Abs.',
            'footnote 2 (1): Ziff. 3 GOG).',
        ], $this->describe($result));
    }

    public function testANumberedLineFartherAwayThanANoteLineStaysAParagraph(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                $this->note('1 Ziff. 3 GOG).', 340.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            '1 Ziff. 3 GOG).',
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.',
        ], $this->describe($result));
    }

    public function testANumberedLineInAnotherSizeDirectlyUnderTheNoteStaysAParagraph(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                LayoutBuilder::line('1 Ziff. 3 GOG).', 312.0, size: 9.0, right: 813.0, height: 11.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            '1 Ziff. 3 GOG).',
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.',
        ], $this->describe($result));
    }

    public function testALineThatStartsWithARaisedNumberDirectlyUnderANoteIsNoContinuation(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                $this->note('geht weiter.', 312.0),
                $this->note(FootnoteMarker::encode(3) . ' Eine weitere Anmerkung.', 324.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            '3 Eine weitere Anmerkung.',
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs. geht weiter.',
        ], $this->describe($result));
    }

    public function testALineThatStartsWithARaisedNumberDirectlyUnderANoteIsNoContinuationEvenWhenItIsNotTheNextNumber(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                $this->note('geht weiter.', 312.0),
                $this->note(FootnoteMarker::encode(5) . ' Eine weitere Anmerkung.', 324.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            '5 Eine weitere Anmerkung.',
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs. geht weiter.',
        ], $this->describe($result));
    }

    public function testTheNextNumberInSequenceWithoutMarkerIsNoContinuation(): void
    {
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES, 'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES], 200.0),
                $this->note('1 Keine Prognose möglich', 288.0),
                $this->note('2 Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs.', 300.0),
                $this->note('geht weiter.', 312.0),
                $this->note('3 Eine weitere Anmerkung.', 324.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Jugendanwaltschaft' . FootnoteMarker::encode(1) . ' Anz. 28 30 29 -' . self::FIGURES,
            'Zweite Zeile' . FootnoteMarker::encode(2) . self::FIGURES,
            '3 Eine weitere Anmerkung.',
            'footnote 1 (1): Keine Prognose möglich',
            'footnote 2 (2): Anzahl der per Ende Jahr hängigen Verfahren (§ 98 Abs. geht weiter.',
        ], $this->describe($result));
    }

    public function testStreetNamesBelowANoteStayParagraphs(): void
    {
        // 26.0939.01 p18: a street list "23 Forellenweg" on a page with a note and a raised number in its table.
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows([
                    'Syn' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
                    'Univ Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
                ], 200.0),
                $this->note('1 Eine Anmerkung, die über', 250.0),
                $this->note('zwei Zeilen geht.', 262.0),
                $this->note('23 Forellenweg', 274.0),
                $this->note('24 Gartenweg', 286.0),
                $this->note('25 Hirschgasse', 298.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Syn' . FootnoteMarker::encode(1) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            'Univ Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            '23 Forellenweg',
            '24 Gartenweg',
            '25 Hirschgasse',
            'footnote 1 (1): Eine Anmerkung, die über zwei Zeilen geht.',
        ], $this->describe($result));
    }

    public function testARowOfATableThatStartsWithANumberIsNoNote(): void
    {
        // bs-budget 2027 p232: the row "5 Investitionsausgaben ..." of a table of accounts, one run per cell.
        $result = $this->extract([
            [],
            [],
            [],
            [
                ...$this->tableRows(['Kosten' . FootnoteMarker::encode(5) . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES, 'Zweite Zeile' . self::FIGURES], 200.0),
                LayoutBuilder::lineWithRuns([
                    ['5 Investitionsausgaben', 94.0, 250.0],
                    ['-2’295.7', 300.0, 340.0],
                    ['0.0', 360.0, 380.0],
                    ['0.0', 400.0, 420.0],
                ], 300.0, size: 10.0),
            ],
        ], footnoteAreaTop: null);

        self::assertSame([
            'Kosten5' . ' Fr. 302’000 301’000 300’000 299’000 298’000' . self::FIGURES,
            'Zweite Zeile' . self::FIGURES,
            '5 Investitionsausgaben -2’295.7 0.0 0.0',
        ], $this->describe($result));
    }

    public function testASmallRaisedNumberAwayFromTheFootNeedsAMarkerBeforeIt(): void
    {
        $result = $this->extract([[
            $this->small(FootnoteMarker::encode(1) . ' Klein und oben, der Verweis folgt erst.', 200.0),
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 300.0),
        ]]);

        self::assertSame(['1 Klein und oben, der Verweis folgt erst.', 'Ein Text1 mit Verweis.'], $this->describe($result));
    }

    public function testAMarkerThreePagesBeforeIsTooFarAway(): void
    {
        $result = $this->extract([
            [$this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0)],
            [$this->body('Zweite Seite.', 200.0)],
            [$this->body('Dritte Seite.', 200.0)],
            [$this->small(FootnoteMarker::encode(1) . ' Eine Anmerkung.', 300.0)],
        ]);

        self::assertSame(['Ein Text1 mit Verweis.', 'Zweite Seite.', 'Dritte Seite.', '1 Eine Anmerkung.'], $this->describe($result));
    }

    public function testOnlySmallLinesInTheLowerPartOfThePageAreFootnotes(): void
    {
        $result = $this->extract([[
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small('1 Klein, aber oben auf der Seite.', 300.0),
            LayoutBuilder::line('1 Unten, aber in der Grösse des Textes.', 1137.0),
        ]]);

        self::assertSame([
            'Ein Text1 mit Verweis.',
            '1 Klein, aber oben auf der Seite.',
            '1 Unten, aber in der Grösse des Textes.',
        ], $this->describe($result));
    }

    public function testASmallLineAboveTheBodyBottomOfTheFrameIsNoFootnoteAtTheFoot(): void
    {
        // The line stands low on the page (1000 of 1262) but the frame says the body text reaches down to 1100.
        $page = [
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small('1 Klein, aber noch im Text.', 1000.0),
        ];

        self::assertSame(['Ein Text1 mit Verweis.', '1 Klein, aber noch im Text.'], $this->describe($this->extract([$page], footnoteAreaTop: 1100.0)));
    }

    public function testAPageWithoutAFootnoteAreaTakesNoFootnoteAtTheFoot(): void
    {
        $page = [
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small('1 Klein, am Fuss einer Tabellenseite.', 1137.0),
        ];

        self::assertSame(['Ein Text1 mit Verweis.', '1 Klein, am Fuss einer Tabellenseite.'], $this->describe($this->extract([$page], footnoteAreaTop: null)));
    }

    public function testADraftWithoutFramesTakesNoFootnoteAtTheFoot(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line(self::RUNNING_TEXT, 120.0, right: 813.0),
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small('1 Eine Anmerkung.', 1137.0),
        ])]);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));

        self::assertSame(['Ein Text1 mit Verweis.', '1 Eine Anmerkung.'], $this->describe($result));
    }

    public function testAFootnoteBlockThatStartsAtSixtyTwoPercentOfThePageHeightIsFound(): void
    {
        // 62 % of 1262 = 782: the old band of the lower 30 % started at 883 and missed the first three notes.
        $page = [
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' und' . FootnoteMarker::encode(2) . ' und' . FootnoteMarker::encode(3) . ' mit Verweisen.', 200.0),
            $this->small('1 Erste Anmerkung.', 782.0),
            $this->small('2 Zweite Anmerkung.', 800.0),
            $this->small('3 Dritte Anmerkung.', 818.0),
        ];

        self::assertSame([
            'Ein Text' . FootnoteMarker::encode(1) . ' und' . FootnoteMarker::encode(2) . ' und' . FootnoteMarker::encode(3) . ' mit Verweisen.',
            'footnote 1 (1): Erste Anmerkung.',
            'footnote 2 (2): Zweite Anmerkung.',
            'footnote 3 (3): Dritte Anmerkung.',
        ], $this->describe($this->extract([$page], footnoteAreaTop: 770.0)));
    }

    public function testAFooterFarBelowTheFootnoteDoesNotJoinIt(): void
    {
        $result = $this->extract([[
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Eine Quelle.', 1137.0),
            $this->small('Den Mitgliedern des Grossen Rates zugestellt am 31. Mai 2024.', 1201.0),
        ]]);

        self::assertSame([
            'Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.',
            'Den Mitgliedern des Grossen Rates zugestellt am 31. Mai 2024.',
            'footnote 1 (1): Eine Quelle.',
        ], $this->describe($result));
    }

    public function testAFootnoteDoesNotContinueOnTheNextPage(): void
    {
        $result = $this->extract([
            [
                $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
                $this->small(FootnoteMarker::encode(1) . ' Eine Quelle, die auf der', 1240.0),
            ],
            [
                $this->small('nächsten Seite weitergeht.', 900.0),
            ],
        ]);

        self::assertSame([
            'Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.',
            'nächsten Seite weitergeht.',
            'footnote 1 (1): Eine Quelle, die auf der',
        ], $this->describe($result));
    }

    public function testALineOfTheBodySizeOfItsPageDoesNotJoinASmallerFootnote(): void
    {
        // Ratschlag 25.0711.01, page 13: the page quotes a motion in size 15 (its body size), the footnote is set in 14.
        $quote = str_repeat('Der Regierungsrat wird gebeten, die Massnahmen zu prüfen und zu berichten. ', 5);
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page(array_map(
                static fn(float $top) => LayoutBuilder::line(self::RUNNING_TEXT, $top, size: 17.0, right: 813.0),
                [120.0, 140.0, 160.0, 180.0],
            )),
            LayoutBuilder::page([
                LayoutBuilder::line($quote . 'Studien' . FootnoteMarker::encode(1) . ' zeigen es.', 200.0, size: 15.0, right: 813.0),
                LayoutBuilder::line(FootnoteMarker::encode(1) . ' Eine Quelle, 9, 23 (2022).', 1137.0, size: 14.0, right: 813.0, height: 12.0),
                LayoutBuilder::line('Jo Vergeat, Oliver Thommen', 1150.0, size: 15.0, right: 813.0, height: 12.0),
            ]),
        ]);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));

        self::assertSame([
            $quote . 'Studien' . FootnoteMarker::encode(1) . ' zeigen es.',
            'Jo Vergeat, Oliver Thommen',
            'footnote 1 (1): Eine Quelle, 9, 23 (2022).',
        ], $this->describe($result));
    }

    public function testASmallLineWithAnotherNumberIsNotJoinedIntoTheFootnoteBefore(): void
    {
        $result = $this->extract([[
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Eine Quelle.', 1137.0),
            $this->small('3 Noch eine Quelle ohne Verweis.', 1149.0),
        ]]);

        self::assertSame([
            'Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.',
            '3 Noch eine Quelle ohne Verweis.',
            'footnote 1 (1): Eine Quelle.',
        ], $this->describe($result));
    }

    public function testAMarkerInAHeadingCountsForTheFootnoteOfThePage(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien' . FootnoteMarker::encode(1), 2, 'section-studien'), 0),
            FlowItem::ofLine($this->body(self::RUNNING_TEXT, 120.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine($this->small(FootnoteMarker::encode(1) . ' Eine Quelle.', 1137.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], [], textFrames: LayoutBuilder::withFrames(LayoutBuilder::layout([LayoutBuilder::page([])]), top: 100.0, bottom: 1180.0, footnoteAreaTop: 900.0)->textFrames);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply($draft);

        self::assertSame(['footnote 1 (1): Eine Quelle.'], array_slice($this->describe($result), -1));
        self::assertEquals(TextBlock::heading('Studien', 2, 'section-studien'), $result->items[0]->block);
    }

    public function testTheLinesOfAHeadingKeepTheirMarkersForTheCellOfATable(): void
    {
        $line = FlowItem::ofLine($this->body('Studien' . FootnoteMarker::encode(4), 80.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien' . FootnoteMarker::encode(4), 2, 'section-studien'), 0)->withLinesOfTheHeading([$line]),
            FlowItem::ofLine($this->body(self::RUNNING_TEXT, 120.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine($this->small(FootnoteMarker::encode(4) . ' Eine Quelle.', 1137.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], [], textFrames: LayoutBuilder::withFrames(LayoutBuilder::layout([LayoutBuilder::page([])]), top: 100.0, bottom: 1180.0, footnoteAreaTop: 900.0)->textFrames);

        $heading = (new FootnoteExtractor(new LineJoiner()))->apply($draft)->items[0];

        self::assertSame('Studien', $heading->block?->text);
        self::assertSame(['Studien' . FootnoteMarker::encode(1)], array_map(static fn(FlowItem $item): ?string => $item->line?->text, $heading->linesOfTheHeading));
    }

    public function testTheLinesOfAllTakenNotesAreKeptInFlowOrder(): void
    {
        $result = $this->extract([
            [
                $this->body('Ein Zitat' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            ],
            [
                $this->small(FootnoteMarker::encode(1) . ' Quelle des Zitats', 300.0),
                $this->small('mit Fortsetzung.', 310.0),
                $this->body('Die Antwort' . FootnoteMarker::encode(1) . ' mit eigenem Verweis.', 500.0),
                $this->small(FootnoteMarker::encode(1) . ' Quelle der Antwort', 1137.0),
                $this->small('und Fortsetzung.', 1147.0),
            ],
        ]);

        self::assertSame(
            [
                FootnoteMarker::encode(1) . ' Quelle des Zitats',
                'mit Fortsetzung.',
                FootnoteMarker::encode(1) . ' Quelle der Antwort',
                'und Fortsetzung.',
            ],
            array_map(static fn(FlowItem $item): ?string => $item->line?->text, $result->linesOfFootnotes),
        );
    }

    public function testADraftWithoutNotesKeepsNoLinesOfFootnotes(): void
    {
        $result = $this->extract([[$this->body('Ein Text.', 200.0)]]);

        self::assertSame([], $result->linesOfFootnotes);
    }

    public function testALineAboveTheFootnoteNeverContinuesIt(): void
    {
        $result = $this->extract([[
            $this->body('Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.', 200.0),
            $this->small(FootnoteMarker::encode(1) . ' Eine Quelle.', 1149.0),
            $this->small('Eine Zeile der zweiten Spalte.', 1137.0),
        ]]);

        self::assertSame([
            'Ein Text' . FootnoteMarker::encode(1) . ' mit Verweis.',
            'Eine Zeile der zweiten Spalte.',
            'footnote 1 (1): Eine Quelle.',
        ], $this->describe($result));
    }

    public function testHeadingsAndTablesOfContentsShowNoMarkers(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien' . FootnoteMarker::encode(1), 2, 'section-studien'), 0),
            FlowItem::ofBlock(TextBlock::tableOfContents('Inhalt', [new TocEntry('Studien' . FootnoteMarker::encode(1), 1, null)]), 0),
            FlowItem::ofLine($this->body('Ein Text.', 200.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], []);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply($draft);

        self::assertEquals(TextBlock::heading('Studien', 2, 'section-studien'), $result->items[0]->block);
        self::assertSame('Studien', $result->items[1]->block?->entries[0]->title);
    }

    public function testHeadingsAndTablesOfContentsKeepTheirBoxes(): void
    {
        $boxOfTheHeading = new FlowBounds(100.0, 94.0, 120.0, 400.0);
        $boxOfTheContents = new FlowBounds(140.0, 94.0, 180.0, 807.0);
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien', 2, 'section-studien'), 0, LayoutBuilder::PAGE_HEIGHT, $boxOfTheHeading),
            FlowItem::ofBlock(TextBlock::tableOfContents('Inhalt', [new TocEntry('Studien', 1, null)]), 0, LayoutBuilder::PAGE_HEIGHT, $boxOfTheContents),
            FlowItem::ofLine($this->body('Ein Text.', 200.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], []);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply($draft);

        self::assertSame([$boxOfTheHeading, $boxOfTheContents], [$result->items[0]->bounds(), $result->items[1]->bounds()]);
    }

    public function testListsTheMarkersThatHeadingsAndContentsEntriesLose(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien' . FootnoteMarker::encode(217), 2, 'section-studien'), 0),
            FlowItem::ofBlock(TextBlock::tableOfContents('Inhalt', [new TocEntry('Quellen' . FootnoteMarker::encode(2) . FootnoteMarker::encode(3), 1, null)]), 1),
            FlowItem::ofLine($this->body('Ein Text.', 200.0), 1, LayoutBuilder::PAGE_HEIGHT),
        ], []);

        $result = (new FootnoteExtractor(new LineJoiner()))->apply($draft);

        self::assertSame(
            ['1 footnote-marker-of-a-heading 217', '2 footnote-marker-of-a-heading 2', '2 footnote-marker-of-a-heading 3'],
            array_map(static fn(RemovedText $text): string => $text->pdfPage . ' ' . $text->reason->value . ' ' . $text->text, $result->removedTexts),
        );
    }

    public function testListsNothingForHeadingsWithoutMarkers(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofBlock(TextBlock::heading('Studien', 2, 'section-studien'), 0),
            FlowItem::ofLine($this->body('Ein Text' . FootnoteMarker::encode(1) . ' ohne Note.', 200.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], []);

        self::assertSame([], (new FootnoteExtractor(new LineJoiner()))->apply($draft)->removedTexts);
    }

    public function testADraftWithoutLinesStaysAsItIs(): void
    {
        $draft = new StructureDraft([FlowItem::ofBlock(TextBlock::paragraph('Fertig.'), 0)], []);

        self::assertSame($draft, (new FootnoteExtractor(new LineJoiner()))->apply($draft));
    }

    /**
     * @param list<list<LayoutLine>> $pages
     */
    private function extract(array $pages, ?float $footnoteAreaTop = 900.0): StructureDraft
    {
        $layout = LayoutBuilder::withFrames(LayoutBuilder::layout(array_map(
            static fn(array $lines) => LayoutBuilder::page([LayoutBuilder::line(self::RUNNING_TEXT, 120.0, right: 813.0), ...$lines]),
            $pages,
        )), top: 100.0, bottom: 1180.0, footnoteAreaTop: $footnoteAreaTop);

        return (new FootnoteExtractor(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));
    }

    private function body(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, right: 813.0);
    }

    /** Set larger than the rows of a table and smaller than the body text. */
    private function note(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, size: 10.0, right: 813.0, height: 11.0);
    }

    /**
     * Long rows of a table in 8 px: they carry more characters than the running text, so a page of them is set in 8 px.
     *
     * @param list<string> $texts
     *
     * @return list<LayoutLine>
     */
    private function tableRows(array $texts, float $top): array
    {
        $lines = [];

        foreach ($texts as $index => $text) {
            $lines[] = LayoutBuilder::line($text, $top + 20.0 * $index, size: 8.0, right: 813.0, height: 8.0);
        }

        return $lines;
    }

    private function small(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, size: self::FOOTNOTE_SIZE, right: 813.0, height: 10.0);
    }

    /**
     * @return list<string> the text of each line, and "footnote <number> (<printed number>): <text>" for each footnote
     */
    private function describe(StructureDraft $draft): array
    {
        $descriptions = array_map(
            static fn(FlowItem $item): string => $item->line?->text
                ?? sprintf('footnote %d (%s): %s', $item->block?->number ?? 0, $item->block?->marker ?? '', $item->block?->text ?? ''),
            $draft->items,
        );

        return array_values(array_filter($descriptions, static fn(string $description): bool => $description !== self::RUNNING_TEXT));
    }
}
