<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\StructureDraft;
use PHPUnit\Framework\TestCase;

final class HeadingDetectorTest extends TestCase
{
    private const BODY = ['Der Regierungsrat beantragt dem Grossen Rat, den Ratschlag zu genehmigen und die Ausgaben zu bewilligen.', 'Die Kommission hat den Ratschlag an ihrer Sitzung beraten und stimmt dem Antrag einstimmig zu.'];

    public function testTakesTheLevelOfNumberedHeadingsFromTheNumber(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('1. Begehren', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('2.1 Ausgangslage', 300.0, size: 18.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('2.2.1 Stellenwert und Ziel', 500.0, size: 16.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ]);

        self::assertSame([['1. Begehren', 1, 'section-1'], ['2.1 Ausgangslage', 2, 'section-2-1'], ['2.2.1 Stellenwert und Ziel', 3, 'section-2-2-1']], $this->headings($result));
    }

    public function testABookmarkOutranksTheNumberForTheLevel(): void
    {
        $result = $this->detect(
            [LayoutBuilder::line('2.1 Ausgangslage', 100.0, size: 18.0, bold: true), ...LayoutBuilder::bodyLines(self::BODY, 140.0)],
            [new OutlineEntry('2.1 Ausgangslage', 1, 1)],
        );

        self::assertSame([['2.1 Ausgangslage', 1, 'section-2-1']], $this->headings($result));
    }

    public function testABookmarkOnAnotherPageDoesNotMatch(): void
    {
        $result = $this->detect(
            [LayoutBuilder::line('Antrag', 100.0, size: 11.0), ...LayoutBuilder::bodyLines(self::BODY, 140.0)],
            [new OutlineEntry('Antrag', 5, 1)],
        );

        self::assertSame([], $this->headings($result));
    }

    public function testAMatchingBookmarkMakesAPlainLineAHeading(): void
    {
        $result = $this->detect(
            [LayoutBuilder::line('Antrag', 100.0), ...LayoutBuilder::bodyLines(self::BODY, 140.0)],
            [new OutlineEntry('Antrag', 1, 1)],
        );

        self::assertSame([['Antrag', 1, 'section-antrag']], $this->headings($result));
    }

    public function testRanksTheStylesWhenThereAreNoNumbersAndNoBookmarks(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Erstes Kapitel', 100.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Ein Abschnitt', 300.0, size: 16.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('Zweites Kapitel', 500.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
            LayoutBuilder::line('Noch ein Abschnitt', 700.0, size: 16.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 740.0),
        ]);

        self::assertSame([['Erstes Kapitel', 1], ['Ein Abschnitt', 2], ['Zweites Kapitel', 1], ['Noch ein Abschnitt', 2]], array_map(static fn(array $heading): array => [$heading[0], $heading[1]], $this->headings($result)));
    }

    public function testBoldLinesInTheBodySizeAreHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Antrag', 300.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame(['Begründung', 'Antrag'], array_column($this->headings($result), 0));
    }

    public function testAStyleThatOccursOnlyOnceIsNotAHeading(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Ratschlag', 100.0, size: 23.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testATitleLineWithTheDocumentNumberIsNotAHeading(): void
    {
        // 23.5123.01: the title is bold in the body size, wraps over two lines and carries the document number.
        $result = $this->detect([
            LayoutBuilder::line('Motion betreffend Schaffung einer Fachstelle nach 23.5123.01', 100.0, bold: true),
            LayoutBuilder::line('dem Vorbild des Kantons Zürich', 119.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 160.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testTheLinesBelowATitleLineWithTheDocumentNumberBelongToTheTitle(): void
    {
        // 26.5406.01: the title wraps over three bold lines, the number stands in a box right of the first one. Other
        // bold lines of the document are headings, so the style recurs. The reader takes the style of a line from most
        // of its characters: the first line counts as bold.
        $result = $this->detect([
            LayoutBuilder::line('Anzug betreffend Überweisung eines Antrags zur Änderung der 26.5406.01', 138.0, bold: true, left: 106.0),
            LayoutBuilder::line('Ausführungsbestimmungen zur Geschäftsordnung des Grossen Rates (Schaffung', 153.0, bold: true, left: 106.0),
            LayoutBuilder::line('einer ständigen Sachkommission «Informatik und Digitalisierung»)', 169.0, bold: true, left: 106.0),
            ...LayoutBuilder::bodyLines(self::BODY, 194.0),
            LayoutBuilder::line('§ 43 Abs. 1 lit. h (neu) Ständige Sachkommissionen', 300.0, bold: true, left: 106.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('§ 43b (neu) Informatikkommission (IK)', 500.0, bold: true, left: 106.0),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ]);

        self::assertSame(['§ 43 Abs. 1 lit. h (neu) Ständige Sachkommissionen', '§ 43b (neu) Informatikkommission (IK)'], array_column($this->headings($result), 0));
    }

    public function testAHeadingMayEndWithAClosingQuote(): void
    {
        // 26.5151.02: the title of a letter of the Regierungsrat quotes the title of the question and wraps twice.
        $result = $this->detect([
            LayoutBuilder::line('Schriftliche Anfrage Christoph Hochuli betreffend «der Kantonspo-', 439.0, size: 23.0, bold: true, height: 21.0),
            LayoutBuilder::line('lizei und der Staatsanwaltschaft die Bildfahndung mit KI-Tools er-', 465.0, size: 23.0, bold: true, height: 21.0),
            LayoutBuilder::line('möglichen»', 491.0, size: 23.0, bold: true, height: 21.0),
            ...LayoutBuilder::bodyLines(self::BODY, 534.0),
        ]);

        self::assertSame(
            ['Schriftliche Anfrage Christoph Hochuli betreffend «der Kantonspolizei und der Staatsanwaltschaft die Bildfahndung mit KI-Tools ermöglichen»'],
            array_column($this->headings($result), 0),
        );
    }

    public function testALargeTitleThatWrapsAfterAColonStaysOneHeading(): void
    {
        // 24.xxxx: "... betreffend «Lohngleichheit:" / "Lohngleichheitsanalysen für Unternehmen ab 50 Mitarbeitenden»"
        $result = $this->detect([
            LayoutBuilder::line('Motion Nicole Amacher und Konsorten betreffend «Lohngleichheit:', 439.0, size: 23.0, bold: true, height: 21.0),
            LayoutBuilder::line('Lohngleichheitsanalysen für Unternehmen ab 50 Mitarbeitenden»', 465.0, size: 23.0, bold: true, height: 21.0),
            ...LayoutBuilder::bodyLines(self::BODY, 534.0),
        ]);

        self::assertSame(
            ['Motion Nicole Amacher und Konsorten betreffend «Lohngleichheit: Lohngleichheitsanalysen für Unternehmen ab 50 Mitarbeitenden»'],
            array_column($this->headings($result), 0),
        );
    }

    public function testABoldLeadInWithAColonAboveABoldLineStaysText(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Der Grosse Rat beschliesst:', 300.0, bold: true),
            LayoutBuilder::line('Antrag', 319.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 360.0),
        ]);

        self::assertSame(['Begründung', 'Antrag'], array_column($this->headings($result), 0));
    }

    public function testAQuotedSentenceInTheStyleOfAHeadingStaysText(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('«Das Volk hat immer recht.»', 300.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('Antrag', 500.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ]);

        self::assertSame(['Begründung', 'Antrag'], array_column($this->headings($result), 0));
    }

    public function testLinesCountedWithCapitalLettersThatStandAloneAreHeadings(): void
    {
        // 26.5406.01: "A. Antrag ..." and "B. Begründung" are set like the text (in italics), each alone above its text.
        $result = $this->detect([
            LayoutBuilder::line('1. Ausgangslage', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('A. Antrag auf Änderung der Ausführungsbestimmungen', 200.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('B. Begründung', 300.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame([
            ['1. Ausgangslage', 1, 'section-1'],
            ['A. Antrag auf Änderung der Ausführungsbestimmungen', 2, 'section-a-antrag-auf-aenderung-der-ausfuehrungsbestimmungen'],
            ['B. Begründung', 2, 'section-b-begruendung'],
        ], $this->headings($result));
    }

    public function testALetteredLineInACellOfADrawnGridIsNoHeadingButCounts(): void
    {
        $item = static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT);
        $items = array_map($item, [
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::lineWithRuns([['A. Antrag', 100.0, 180.0]], 200.0),
            LayoutBuilder::lineWithRuns([['Frist', 100.0, 140.0], ['Mai', 620.0, 640.0]], 240.0),
            LayoutBuilder::line('B. Begründung', 300.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);
        $headingsWith = fn(DrawnGrid ...$grids): array => array_column($this->headings(new HeadingDetector()->apply(new StructureDraft($items, [], drawnGrids: array_values($grids)))), 0);

        self::assertSame(['A. Antrag', 'B. Begründung'], $headingsWith());
        self::assertSame(['B. Begründung'], $headingsWith(MadeUpGrid::of([94.0, 600.0, 700.0], [190.0, 230.0, 270.0])));
    }

    public function testLetteredHeadingsWithoutAHeadingAboveAreChapters(): void
    {
        $result = $this->detect([
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('A. Antrag', 200.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('B. Begründung', 300.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame([['A. Antrag', 1], ['B. Begründung', 1]], array_map(static fn(array $heading): array => [$heading[0], $heading[1]], $this->headings($result)));
    }

    public function testSmallLettersCountAgainBelowEveryQuestion(): void
    {
        // 26.5151.02: the answer to a question is divided by "a. ...", "b. ..."; a later answer starts again at a.
        $result = $this->detect([
            LayoutBuilder::line('2. Zu den einzelnen Fragen', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('a. Gegenstand der Datenbearbeitung', 200.0, left: 148.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('b. Art und Weise der Datenbearbeitung', 300.0, left: 148.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('a. Rechtliche Grundlage', 400.0, left: 148.0),
            ...LayoutBuilder::bodyLines(self::BODY, 440.0),
            LayoutBuilder::line('b. Würdigung', 500.0, left: 148.0),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ]);

        self::assertSame(
            [['2. Zu den einzelnen Fragen', 1], ['a. Gegenstand der Datenbearbeitung', 2], ['b. Art und Weise der Datenbearbeitung', 2], ['a. Rechtliche Grundlage', 2], ['b. Würdigung', 2]],
            array_map(static fn(array $heading): array => [$heading[0], $heading[1]], $this->headings($result)),
        );
    }

    public function testLetteredLinesThatFollowEachOtherAreAListAndNoHeadings(): void
    {
        // 26.5114.01: the items of a list stand a little apart, but nothing stands between them.
        $result = $this->detect([
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('a) barrierefreie Kurzinformationen', 200.0),
            LayoutBuilder::line('b) eine Hotline oder einen Chat', 224.0),
            LayoutBuilder::line('c) temporäre Assistenzpunkte', 248.0),
            ...LayoutBuilder::bodyLines(self::BODY, 290.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testLetteredQuestionsWithTheirAnswersAreNoHeadings(): void
    {
        $result = $this->detect([
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('a. Wie viele Stellen sind betroffen?', 200.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('b. Was kostet die Massnahme?', 300.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testASingleLetteredLineIsNoHeading(): void
    {
        $result = $this->detect([
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('A. Muster und Konsorten', 200.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('C. Anderes', 300.0),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testALetteredLineInsideAParagraphIsNoHeading(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Der Regierungsrat hat die Vorlage geprüft, namentlich die Varianten', 140.0),
            LayoutBuilder::line('A. Sanierung des bestehenden Gebäudes und', 159.0),
            LayoutBuilder::line('die damit verbundenen Kosten, sowie die Variante', 178.0),
            LayoutBuilder::line('B. Neubau an einem anderen Standort mit', 197.0),
            LayoutBuilder::line('den entsprechenden Folgekosten für den Kanton.', 216.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testALineWithAnAmountAtATabStopIsNoHeading(): void
    {
        // 25.0711.01, page 12: the last row of the cost table is bold and set larger than the body text.
        $result = $this->detect([
            LayoutBuilder::line('6. Finanzielle Auswirkungen', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::lineWithRuns([['Gesamtkosten', 99.0, 222.0, true], ['5’661’000', 737.0, 815.0, true]], 300.0, size: 13.0),
            LayoutBuilder::line('7. Anzug Jo Vergeat', 400.0, size: 13.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 440.0),
        ]);

        self::assertSame(['6. Finanzielle Auswirkungen', '7. Anzug Jo Vergeat'], array_column($this->headings($result), 0));
    }

    public function testTheBusinessNumberOfTheConventionsMarksATitleLine(): void
    {
        $custom = new Conventions(businessNumberPattern: '\d{4}\/\d{3}|[A-Z]{2}-\d+');

        foreach ([[null, '23.5123.01', true], [$custom, 'AB-17', true], [$custom, '2024/123', true], [$custom, '23.5123.01', false], [null, 'AB-17', false]] as [$conventions, $number, $isTitle]) {
            $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
                LayoutBuilder::line('Motion betreffend Schaffung einer Fachstelle nach ' . $number, 100.0, bold: true),
                LayoutBuilder::line('dem Vorbild des Kantons Zürich', 119.0, bold: true),
                ...LayoutBuilder::bodyLines(self::BODY, 160.0),
            ])], []));
            $result = ($conventions === null ? new HeadingDetector() : new HeadingDetector($conventions))->apply($draft);

            self::assertSame($isTitle, $this->headings($result) === [], $number);
        }
    }

    public function testTheThousandsSeparatorsOfTheConventionsDecideWhatAnAmountIs(): void
    {
        $lines = [
            LayoutBuilder::line('6. Finanzielle Auswirkungen', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::lineWithRuns([['Gesamtkosten', 99.0, 222.0, true], ['5,661,000', 737.0, 815.0, true]], 300.0, size: 13.0),
            LayoutBuilder::line('7. Anzug Jo Vergeat', 400.0, size: 13.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 440.0),
        ];
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($lines)], []));

        $withComma = (new HeadingDetector(new Conventions(thousandsSeparators: [','])))->apply($draft);

        self::assertSame(['6. Finanzielle Auswirkungen', '7. Anzug Jo Vergeat'], array_column($this->headings($withComma), 0));
        self::assertContains('Gesamtkosten 5,661,000', array_column($this->headings($this->detect($lines)), 0));
    }

    public function testTheWrappedLabelOfASumRowIsNoHeadingEither(): void
    {
        // A Ratschlag of 2025 on public toilets, page 15: "Zwischentotal definitive / Standorte   3'470'000", the label
        // wraps; pdftohtml puts the amount on the first line, the second line is bold and alone.
        $result = $this->detect([
            LayoutBuilder::line('7. Kosten', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::lineWithRuns([['Zwischentotal definitive', 97.0, 294.0, true], ["3'470'000", 680.0, 746.0, true]], 300.0, height: 16.0),
            LayoutBuilder::line('Standorte', 322.0, bold: true, left: 97.0, right: 175.0, height: 16.0),
            LayoutBuilder::line('Spielplatz Spülweiher', 346.0, left: 97.0, right: 277.0, height: 16.0),
            LayoutBuilder::line('8. Weiteres', 400.0, bold: true),
            LayoutBuilder::line('Fazit', 440.0, bold: true, left: 97.0),
            ...LayoutBuilder::bodyLines(self::BODY, 480.0),
        ]);

        self::assertSame(['7. Kosten', '8. Weiteres', 'Fazit'], array_column($this->headings($result), 0));
    }

    public function testACoverLineWithTheDocumentNumberDoesNotLearnTheStyleOfTheHeadings(): void
    {
        // 25.0711.01, cover page: "An den Grossen Rat" and the number share the style of the numbered headings.
        $result = $this->detect([
            LayoutBuilder::line('An den Grossen Rat 25.0711.01', 100.0, bold: true),
            LayoutBuilder::line('1. Begehren', 200.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
        ]);

        self::assertSame(['1. Begehren'], array_column($this->headings($result), 0));
    }

    public function testALineEndingInAHyphenatedWordIsNotAHeading(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Wiederholung um das Bewusstsein aufrechtzu-', 300.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('Antrag', 500.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ]);

        self::assertSame(['Begründung', 'Antrag'], array_column($this->headings($result), 0));
    }

    public function testAHeadingKeepsTheBoxAroundItsLines(): void
    {
        $draft = $this->detect([
            LayoutBuilder::line('1. Bericht über die Verwaltung', 100.0, 16.0, bold: true, left: 90.0, right: 500.0, height: 20.0),
            LayoutBuilder::line('und die Gerichte', 122.0, 16.0, bold: true, left: 110.0, right: 520.0, height: 20.0),
            ...LayoutBuilder::bodyLines(array_fill(0, 12, 'Ein Satz Text, der die Schrift des Fliesstextes zeigt.')),
        ]);

        self::assertSame('1. Bericht über die Verwaltung und die Gerichte', $draft->items[0]->block?->text);
        self::assertEquals(new FlowBounds(100.0, 90.0, 142.0, 520.0), $draft->items[0]->bounds());
    }

    public function testAHeadingWrappedAtAHyphenatedWordStaysOneHeading(): void
    {
        // 25.0711.01, cover page: the title wraps inside "Naturhistori-schen".
        $result = $this->detect([
            LayoutBuilder::line('Ratschlag', 100.0, size: 23.0, bold: true),
            LayoutBuilder::line('Realisierung eines Erdbebensimulators im neuen Naturhistori-', 180.0, size: 23.0, bold: true, height: 21.0),
            LayoutBuilder::line('schen Museum Basel', 206.0, size: 23.0, bold: true, height: 21.0),
            ...LayoutBuilder::bodyLines(self::BODY, 260.0),
        ]);

        self::assertSame(['Ratschlag', 'Realisierung eines Erdbebensimulators im neuen Naturhistorischen Museum Basel'], array_column($this->headings($result), 0));
    }

    public function testALineStartingWithAListMarkerIsNotAHeading(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('– Langfristiges Angebot', 300.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
            LayoutBuilder::line('• Ressourcen', 500.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
            LayoutBuilder::line('- Dialog', 700.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 740.0),
            LayoutBuilder::line('Antrag', 900.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 940.0),
        ]);

        self::assertSame(['Begründung', 'Antrag'], array_column($this->headings($result), 0));
    }

    public function testAStyleOfNumberedHeadingsIsLearnedForUnnumberedOnes(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Inhalt', 100.0, size: 21.0, bold: true),
            LayoutBuilder::line('1. Begehren', 200.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
            LayoutBuilder::line('Grosse Zahl am Rand', 400.0, size: 17.0, bold: true),
        ]);

        self::assertSame([['Inhalt', 1, 'section-inhalt'], ['1. Begehren', 1, 'section-1']], $this->headings($result));
    }

    public function testRanksRecurringUnnumberedStylesNextToTheNumberedHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Erster Teil', 100.0, size: 23.0, bold: true),
            LayoutBuilder::line('1. Begehren', 160.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 200.0),
            LayoutBuilder::line('2. Hintergrund', 300.0, size: 20.0, bold: true),
            LayoutBuilder::line('2.1 Ausgangslage', 340.0, size: 18.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 380.0),
            LayoutBuilder::line('Zwischentitel', 480.0, size: 17.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 520.0),
            LayoutBuilder::line('Zweiter Teil', 620.0, size: 23.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 660.0),
            LayoutBuilder::line('Noch ein Zwischentitel', 760.0, size: 17.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 800.0),
            LayoutBuilder::line('Einmaliger Stil', 900.0, size: 19.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 940.0),
        ]);

        self::assertSame(
            [['Erster Teil', 1], ['1. Begehren', 1], ['2. Hintergrund', 1], ['2.1 Ausgangslage', 2], ['Zwischentitel', 2], ['Zweiter Teil', 1], ['Noch ein Zwischentitel', 2]],
            array_map(static fn(array $heading): array => [$heading[0], $heading[1]], $this->headings($result)),
        );
    }

    public function testSlidesOnPagesOfAnotherSizeGetNoHeadingsFromTheirStyle(): void
    {
        // 25.0711.01: a landscape slide presentation is attached to the portrait Ratschlag.
        $portrait = LayoutBuilder::page([
            LayoutBuilder::line('1. Begehren', 100.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('2. Hintergrund', 300.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);
        $slide = static fn(string $title): LayoutPage => LayoutBuilder::page([
            LayoutBuilder::line($title, 60.0, size: 30.0, bold: true),
            LayoutBuilder::line('Die Besuchenden spüren die Heftigkeit der Erdstösse und erfahren, wie sie', 200.0, size: 24.0, bold: true),
            LayoutBuilder::line('BS', 700.0, size: 26.0, bold: true),
        ], 810.0);
        $numberedSlide = LayoutBuilder::page([LayoutBuilder::line('3. Projektidee', 60.0, size: 30.0, bold: true)], 810.0);

        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([$portrait, $portrait, $slide('Erdbebensimulator'), $slide('Erdbebensimulator'), $numberedSlide]));
        $result = (new HeadingDetector())->apply($draft);

        self::assertSame(
            ['1. Begehren', '2. Hintergrund', '1. Begehren', '2. Hintergrund', '3. Projektidee'],
            array_column($this->headings($result), 0),
            'numbered headings count on every page, the style only on pages of the usual size',
        );
    }

    public function testAttachedSheetsWithoutRunningTextGetNoHeadingsFromTheirStyle(): void
    {
        // 25.0711.01, pages 17 to 20: attached scenario sheets of the same size, set in their own fonts.
        $text = LayoutBuilder::page([
            LayoutBuilder::line('1. Begehren', 100.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('2. Hintergrund', 300.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);
        $sheet = LayoutBuilder::page([
            LayoutBuilder::line('BS', 24.0, size: 26.0, bold: true),
            LayoutBuilder::line('Erdbeben bei Basel (BS)', 113.0, size: 23.0),
            LayoutBuilder::line('Überblick', 273.0, size: 18.0),
            LayoutBuilder::line('Die Magnitude gibt Auskunft über die freigesetzte Energie', 300.0, size: 8.0),
        ]);

        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([$text, $text, $sheet, $sheet]));
        $result = (new HeadingDetector())->apply($draft);

        self::assertSame(['1. Begehren', '2. Hintergrund', '1. Begehren', '2. Hintergrund'], array_column($this->headings($result), 0));
    }

    public function testSentencesAndLongLinesAreNotHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Dies ist ein fetter Satz.', 100.0, size: 20.0, bold: true),
            LayoutBuilder::line(str_repeat('Sehr lang ', 15), 140.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 200.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testLinesWithDotLeadersAreNeverHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('1. Begehren ........................ 3', 100.0, size: 20.0, bold: true),
            LayoutBuilder::line('2. Hintergrund ...................... 3', 130.0, size: 20.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 200.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    public function testJoinsAHeadingThatWrapsOverTwoLines(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('6. Anzug Jo Vergeat und Konsorten betreffend', 100.0, size: 18.0, bold: true),
            LayoutBuilder::line('Erdbebenübungen Basel-Stadt', 120.0, size: 18.0, bold: true),
            LayoutBuilder::line('7. Prüfungen', 300.0, size: 18.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame(
            ['6. Anzug Jo Vergeat und Konsorten betreffend Erdbebenübungen Basel-Stadt', '7. Prüfungen'],
            array_column($this->headings($result), 0),
        );
    }

    public function testDoesNotJoinTwoNumberedHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('2. Hintergrund', 100.0, size: 18.0, bold: true),
            LayoutBuilder::line('2.1 Ausgangslage', 120.0, size: 16.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 160.0),
        ]);

        self::assertCount(2, $this->headings($result));
    }

    public function testGivesRepeatedHeadingsDifferentAnchors(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Antrag', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Antrag', 300.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 340.0),
        ]);

        self::assertSame(['section-antrag', 'section-antrag-2'], array_column($this->headings($result), 2));
    }

    public function testLeavesTheOtherLinesAsTheyAre(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Begründung', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Antrag', 300.0, bold: true),
        ]);

        self::assertCount(2, array_filter($result->items, static fn($item): bool => $item->line !== null));
    }

    public function testALineInsideAGraphicIsNoHeading(): void
    {
        $result = $this->detect(
            [
                LayoutBuilder::line('4. Projektorganisation', 100.0, size: 21.0, bold: true),
                ...LayoutBuilder::bodyLines(self::BODY, 140.0),
                LayoutBuilder::line('Lenkungsausschuss', 457.0, size: 21.0, bold: true, left: 452.0, right: 600.0),
                LayoutBuilder::line('Geschäftsstelle Kantonale', 601.0, size: 21.0, bold: true, left: 568.0, right: 664.0),
            ],
            vectorRegions: [new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT)],
        );

        self::assertSame([['4. Projektorganisation', 1, 'section-4']], $this->headings($result), 'the labels of the organigram are no headings');
        self::assertSame('Lenkungsausschuss', $result->items[3]->line?->text, 'they stay lines for VectorFigureStage');
    }

    public function testAHeadlineOnABackgroundCanBeAHeading(): void
    {
        // The numbered heading above the region teaches the level of the style.
        $lines = [
            LayoutBuilder::line('4. Projektorganisation', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Lenkungsausschuss', 457.0, size: 21.0, bold: true, left: 452.0, right: 600.0),
        ];
        $background = ['top' => 445.0, 'left' => 165.0, 'bottom' => 804.0, 'right' => 682.0];
        $regionOfABackground = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT, backgroundBoxes: [$background]);
        $regionOfAGraphic = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT, backgroundBoxes: []);

        self::assertSame(['4. Projektorganisation', 'Lenkungsausschuss'], array_column($this->headings($this->detect($lines, vectorRegions: [$regionOfABackground])), 0));
        self::assertSame(['4. Projektorganisation'], array_column($this->headings($this->detect($lines, vectorRegions: [$regionOfAGraphic])), 0), 'in a graphic the same line is a label');
    }

    public function testStoresWhichRegionsItJudgedAsGraphics(): void
    {
        $region = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT);
        $lines = [...LayoutBuilder::bodyLines(self::BODY, 140.0), LayoutBuilder::line('Lenkungsausschuss', 457.0, left: 452.0, right: 600.0)];

        $result = $this->detect($lines, vectorRegions: [$region]);

        self::assertSame([], $this->headings($result));
        self::assertSame([$region], $result->regionsJudgedAsGraphics);
    }

    public function testStoresItsAnswerForADocumentWithNothingButLabels(): void
    {
        $region = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT);

        $result = $this->detect([LayoutBuilder::line('Lenkungsausschuss', 457.0, left: 452.0, right: 600.0)], vectorRegions: [$region]);

        self::assertSame([$region], $result->regionsJudgedAsGraphics, 'no line is left to look for headings in');
    }

    public function testTakesAnAnswerThatIsAlreadyStored(): void
    {
        $lines = [
            LayoutBuilder::line('4. Projektorganisation', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Lenkungsausschuss', 457.0, size: 21.0, bold: true, left: 452.0, right: 600.0),
        ];
        $regionOfAGraphic = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT, backgroundBoxes: []);

        $result = $this->detect($lines, vectorRegions: [$regionOfAGraphic], regionsJudgedAsGraphics: []);

        self::assertSame(['4. Projektorganisation', 'Lenkungsausschuss'], array_column($this->headings($result), 0));
        self::assertSame([], $result->regionsJudgedAsGraphics);
    }

    public function testALineInARegionThatWasJudgedAsAGraphicIsNoHeadingAlthoughItStandsOnABackground(): void
    {
        $lines = [
            LayoutBuilder::line('4. Projektorganisation', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::line('Lenkungsausschuss', 457.0, size: 21.0, bold: true, left: 452.0, right: 600.0),
        ];
        $background = ['top' => 445.0, 'left' => 165.0, 'bottom' => 804.0, 'right' => 682.0];
        $regionOfABackground = new VectorRegion(0, 445.0, 165.0, 804.0, 682.0, 20, LayoutBuilder::PAGE_HEIGHT, backgroundBoxes: [$background]);

        $result = $this->detect($lines, vectorRegions: [$regionOfABackground], regionsJudgedAsGraphics: [$regionOfABackground]);

        self::assertSame(['4. Projektorganisation'], array_column($this->headings($result), 0));
        self::assertSame([$regionOfABackground], $result->regionsJudgedAsGraphics);
    }

    public function testAHeadingInsideARegionOfRunningTextIsStillAHeading(): void
    {
        $lines = [LayoutBuilder::line('1. Einleitung', 150.0, size: 16.0, bold: true, left: 94.0, right: 300.0)];
        foreach (range(0, 24) as $index) {
            $lines[] = LayoutBuilder::line('Fliesstext Zeile ' . $index . ' mit genug Wörtern damit es Text ist', 200.0 + 19.0 * $index, left: 94.0, right: 700.0);
        }

        $result = $this->detect($lines, vectorRegions: [new VectorRegion(0, 130.0, 80.0, 690.0, 720.0, 1, LayoutBuilder::PAGE_HEIGHT)]);

        self::assertSame([['1. Einleitung', 1, 'section-1']], $this->headings($result), 'VectorFigureStage refuses this region, so its lines are no labels');
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function titleRowsOfTextCells(): iterable
    {
        yield 'the title row lies in the band' => [300.0, 300.0];
        yield 'the title row lies right above the band' => [300.0, 340.0];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('titleRowsOfTextCells')]
    public function testTheTitleRowOfTheColumnsOfATextCellRegionIsNoHeading(float $titleTop, float $regionTop): void
    {
        $lines = [
            ...LayoutBuilder::bodyLines([...self::BODY, ...self::BODY, ...self::BODY], 100.0),
            LayoutBuilder::lineWithRuns([['Geltendes Recht', 94.0, 250.0, true], ['Version Ratschlag', 465.0, 600.0, true]], $titleTop, size: 14.0),
            LayoutBuilder::lineWithRuns([['1 Links', 94.0, 200.0], ['1 Rechts', 465.0, 600.0]], 340.0),
            LayoutBuilder::lineWithRuns([['2 Links', 94.0, 200.0], ['2 Rechts', 465.0, 600.0]], 400.0),
            LayoutBuilder::line('Zusammenfassung', 500.0, size: 14.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ];
        $layout = LayoutBuilder::layout([LayoutBuilder::page($lines)]);
        $region = new Region($regionTop, 420.0, [['left' => 94.0, 'right' => 400.0], ['left' => 465.0, 'right' => 700.0]], RegionKind::TextCells, 0, 3);

        $withoutRegions = (new HeadingDetector())->apply(StructureDraft::fromLayout($layout));
        $withRegion = (new HeadingDetector())->apply(StructureDraft::fromLayout(LayoutBuilder::withColumnRegions($layout, [[$region]])));

        self::assertCount(2, $this->headings($withoutRegions), 'without the region the title row is a heading');
        self::assertSame([], $this->headings($withRegion), 'the title row does not count for the style, so "Zusammenfassung" is the only line in it');
    }

    public function testAHeadingInARegionOfTextCellsThatIsNoTableStaysAHeading(): void
    {
        $lines = [
            ...LayoutBuilder::bodyLines([...self::BODY, ...self::BODY, ...self::BODY], 100.0),
            LayoutBuilder::lineWithRuns([['Geltendes Recht', 94.0, 150.0, true], ['Version', 160.0, 200.0, true]], 300.0, size: 14.0),
            LayoutBuilder::lineWithRuns([['1 Links', 94.0, 150.0], ['1 Rechts', 160.0, 200.0]], 340.0),
            LayoutBuilder::lineWithRuns([['2 Links', 94.0, 150.0], ['2 Rechts', 160.0, 200.0]], 400.0),
            LayoutBuilder::line('Zusammenfassung', 500.0, size: 14.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 540.0),
        ];
        // the columns lie 66 pixels apart: TextCellRows refuses the region, so its lines are lines like all others
        $region = new Region(300.0, 420.0, [['left' => 94.0, 'right' => 150.0], ['left' => 160.0, 'right' => 200.0]], RegionKind::TextCells, 0, 3);
        $draft = StructureDraft::fromLayout(LayoutBuilder::withColumnRegions(LayoutBuilder::layout([LayoutBuilder::page($lines)]), [[$region]]));

        self::assertCount(2, $this->headings((new HeadingDetector())->apply($draft)));
    }

    public function testOnlyALineThatRepeatsNumberAndTitleOfAnEntryIsAHeading(): void
    {
        $draft = $this->detect([
            ...$this->tableOfContentsLines('1.1 Ausgangslage', '1.2 Ziele', '1.3 Antrag'),
            LayoutBuilder::line('1.2 Ziele', 300.0),
            LayoutBuilder::line('1.1 Vorgeschichte', 340.0),
            LayoutBuilder::line('2.4 Antrag', 380.0),
        ]);

        self::assertSame([['1.2 Ziele', 2, 'section-1-2']], $this->headings($draft));
    }

    public function testALineInACellOfADrawnGridListsNoHeading(): void
    {
        $row = static fn(string $title, int $page, float $top): FlowItem => FlowItem::ofLine(
            LayoutBuilder::lineWithRuns([[$title . ' ..........', 100.0, 500.0], [(string) $page, 620.0, 640.0]], $top),
            0,
            LayoutBuilder::PAGE_HEIGHT,
        );
        $items = [
            $row('1.1 Ausgangslage', 1, 100.0),
            $row('1.2 Ziele', 2, 130.0),
            $row('1.3 Antrag', 3, 160.0),
            FlowItem::ofLine(LayoutBuilder::line('1.2 Ziele', 300.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ];
        $headingsWith = fn(bool $isEnclosed): array => $this->headings(new HeadingDetector()->apply(
            new StructureDraft($items, [], drawnGrids: [MadeUpGrid::of([94.0, 600.0, 700.0], [95.0, 125.0, 155.0, 185.0], $isEnclosed)]),
        ));

        self::assertSame([['1.2 Ziele', 2, 'section-1-2']], $headingsWith(false), 'a grid that is no table changes nothing');
        self::assertSame([], $headingsWith(true));
    }

    public function testAListedLineThatCouldBeAListItemIsLeftToTheLists(): void
    {
        $draft = $this->detect([
            ...$this->tableOfContentsLines('1. Ausgangslage', '2. Ziele', '3. Antrag'),
            LayoutBuilder::line('1. Ausgangslage', 300.0),
        ]);

        self::assertSame([], $this->headings($draft));
    }

    public function testTwoLinesWithDotLeadersAreNoTableOfContents(): void
    {
        $draft = $this->detect([
            ...$this->tableOfContentsLines('1.1 Ausgangslage', '1.2 Ziele'),
            LayoutBuilder::line('1.2 Ziele', 300.0),
        ]);

        self::assertSame([], $this->headings($draft));
    }

    public function testAListedLineOfATableOfTextCellsStaysACell(): void
    {
        $lines = [
            ...$this->tableOfContentsLines('2.1 Geltendes Recht Version Ratschlag', '2.2 Ziele', '2.3 Antrag'),
            ...LayoutBuilder::bodyLines([...self::BODY, ...self::BODY, ...self::BODY], 160.0),
            LayoutBuilder::lineWithRuns([['2.1 Geltendes Recht', 94.0, 250.0, true], ['Version Ratschlag', 465.0, 600.0, true]], 400.0, size: 14.0),
            LayoutBuilder::lineWithRuns([['1 Links', 94.0, 200.0], ['1 Rechts', 465.0, 600.0]], 440.0),
            LayoutBuilder::lineWithRuns([['2 Links', 94.0, 200.0], ['2 Rechts', 465.0, 600.0]], 500.0),
        ];
        $region = new Region(400.0, 520.0, [['left' => 94.0, 'right' => 400.0], ['left' => 465.0, 'right' => 700.0]], RegionKind::TextCells, 0, 3);
        $layout = LayoutBuilder::withColumnRegions(LayoutBuilder::layout([LayoutBuilder::page($lines)]), [[$region]]);

        self::assertSame([], $this->headings((new HeadingDetector())->apply(StructureDraft::fromLayout($layout))));
    }

    /**
     * Lines that stand below another line without continuing it: each keeps its heading.
     *
     * @return iterable<string, array{list<LayoutLine>}>
     */
    public static function linesThatDoNotContinueTheLineAbove(): iterable
    {
        $heading = static fn(float $top, float $left = 94.0): LayoutLine => LayoutBuilder::line('2.1 Ziele', $top, bold: true, left: $left, right: $left + 200.0);

        yield 'a bullet item in another style' => [[LayoutBuilder::line('- ein Punkt', 200.0), $heading(219.0, 115.0)]];
        yield 'not indented past the bullet' => [[LayoutBuilder::line('- ein Punkt', 200.0, bold: true), $heading(219.0)]];
        yield 'below a line indented differently' => [[
            LayoutBuilder::line('- ein Punkt', 200.0, bold: true),
            LayoutBuilder::line('der weitergeht', 219.0, bold: true, left: 150.0),
            $heading(238.0, 115.0),
        ]];
        yield 'below a numbered line' => [[LayoutBuilder::line('1. Ein Punkt', 200.0, bold: true), $heading(219.0, 115.0)]];
        yield 'below a hyphen in another size' => [[LayoutBuilder::line('Die Quel-', 200.0, size: 8.0), $heading(219.0)]];
        yield 'far below a hyphen' => [[LayoutBuilder::line('Die Quel-', 200.0), $heading(260.0)]];
        yield 'beside the column of a hyphen' => [[LayoutBuilder::line('Die Quel-', 200.0, right: 300.0), $heading(219.0, 400.0)]];
    }

    /**
     * @param list<LayoutLine> $lines
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('linesThatDoNotContinueTheLineAbove')]
    public function testALineThatDoesNotContinueTheLineAboveKeepsItsHeading(array $lines): void
    {
        $draft = $this->detect([...LayoutBuilder::bodyLines([...self::BODY, ...self::BODY, ...self::BODY], 40.0), ...$lines]);

        self::assertContains('2.1 Ziele', array_column($this->headings($draft), 0));
    }

    public function testALineAfterAHyphenOnThePageBeforeKeepsItsHeading(): void
    {
        $body = LayoutBuilder::bodyLines(self::BODY, 40.0);
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page([...$body, LayoutBuilder::line('Die Quel-', 200.0)]),
            LayoutBuilder::page([LayoutBuilder::line('2.1 Ziele', 219.0, bold: true), ...LayoutBuilder::bodyLines(self::BODY, 260.0)]),
        ]);

        self::assertContains('2.1 Ziele', array_column($this->headings((new HeadingDetector())->apply(StructureDraft::fromLayout($layout))), 0));
    }

    public function testAListOfFiguresIsNoEvidenceForHeadings(): void
    {
        $draft = $this->detect([
            LayoutBuilder::line('Abbildungsverzeichnis', 60.0),
            ...$this->tableOfContentsLines('1.1 Ausgangslage', '1.2 Ziele', '1.3 Antrag'),
            LayoutBuilder::line('1.2 Ziele', 300.0),
        ]);

        self::assertSame([], $this->headings($draft));
    }

    /**
     * @return list<LayoutLine>
     */
    private function tableOfContentsLines(string ...$titles): array
    {
        $lines = [];
        foreach ($titles as $position => $title) {
            $lines[] = LayoutBuilder::line($title . ' ........ 4', 100.0 + 20.0 * $position);
        }

        return $lines;
    }

    public function testTheGroupRowsOfAListOfAmountsAreNoHeadings(): void
    {
        $result = $this->detect([
            LayoutBuilder::line('Antrag', 100.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 120.0),
            ...$this->groupedListOfAmounts(200.0),
            LayoutBuilder::line('Begründung', 440.0, bold: true),
            ...LayoutBuilder::bodyLines(self::BODY, 460.0),
        ]);

        self::assertSame(['Antrag', 'Begründung'], array_column($this->headings($result), 0));
    }

    public function testAGroupRowWithABookmarkOfTheSameTextStaysARowOfItsList(): void
    {
        $result = $this->detect(
            [...LayoutBuilder::bodyLines(self::BODY, 120.0), ...$this->groupedListOfAmounts(200.0)],
            [new OutlineEntry('2204 Staatsanwaltschaft', 1, 1)],
        );

        self::assertSame([], $this->headings($result));
    }

    public function testTheLetteredRowsOfAListOfAmountsAreNoLetteredHeadings(): void
    {
        $result = $this->detect([
            ...LayoutBuilder::bodyLines(self::BODY, 80.0),
            $this->groupRow('Direktion der Justiz', 164.0),
            $this->groupRow('2201 Generalsekretariat', 182.0),
            $this->valueRow('–34 190 364', 200.0),
            $this->groupRow('a) Personal', 230.0),
            $this->valueRow('–8 187 780', 260.0),
            $this->valueRow('–115 952 917', 278.0),
            $this->groupRow('b) Sachaufwand', 308.0),
            $this->valueRow('0', 338.0),
            $this->valueRow('–42 292 033', 356.0),
        ]);

        self::assertSame([], $this->headings($result));
    }

    /**
     * A line is left alone only when the stage for the lists builds a table of it: a lettered heading ends a list, so
     * parts that are too small for a list keep their headings.
     */
    public function testLetteredHeadingsAroundGroupRowsDoNotMakeOneListOfTheirParts(): void
    {
        $lines = [...LayoutBuilder::bodyLines(self::BODY, 80.0)];
        foreach (['A. Erfolgsrechnung' => 164.0, 'B. Investitionsrechnung' => 334.0] as $title => $top) {
            array_push(
                $lines,
                $this->groupRow($title, $top),
                $this->groupRow('Direktion der Justiz', $top + 30.0),
                $this->groupRow('2201 Generalsekretariat', $top + 48.0),
                $this->valueRow('–34 190 364', $top + 66.0),
                $this->valueRow('–8 187 780', $top + 84.0),
                $this->valueRow('–115 952 917', $top + 102.0),
            );
        }

        $titles = array_column($this->headings($this->detect($lines)), 0);

        self::assertContains('A. Erfolgsrechnung', $titles);
        self::assertContains('B. Investitionsrechnung', $titles);
        self::assertContains('Direktion der Justiz 2201 Generalsekretariat', $titles);
    }

    /**
     * @return list<LayoutLine> a grouped list of amounts with five value rows
     */
    private function groupedListOfAmounts(float $top): array
    {
        $group = static fn(string $text, int $row): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 400.0, true]], $top + 18.0 * $row);
        $value = static fn(string $amount, int $row): LayoutLine => LayoutBuilder::lineWithRuns([['Budgetkredit', 94.0, 300.0], [$amount, 780.0, 844.0]], $top + 18.0 * $row);

        return [
            $group('Direktion der Justiz', 0),
            $group('2201 Generalsekretariat', 1),
            $value('–34 190 364', 2),
            $value('–8 187 780', 3),
            $group('2204 Staatsanwaltschaft', 4),
            $value('–115 952 917', 5),
            $value('0', 6),
            LayoutBuilder::lineWithRuns([['Leistungsindikatoren L6', 94.0, 400.0]], $top + 18.0 * 7),
            $group('2205 Jugendstrafrechtspflege', 8),
            $value('–42 292 033', 9),
        ];
    }

    private function groupRow(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$text, 94.0, 400.0, true]], $top);
    }

    private function valueRow(string $amount, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([['Budgetkredit', 94.0, 300.0], [$amount, 780.0, 844.0]], $top);
    }

    /**
     * @param list<LayoutLine>    $lines
     * @param list<OutlineEntry>  $outline
     * @param list<VectorRegion>  $vectorRegions
     * @param ?list<VectorRegion> $regionsJudgedAsGraphics the answer of an earlier stage; null when none has asked
     */
    private function detect(array $lines, array $outline = [], array $vectorRegions = [], ?array $regionsJudgedAsGraphics = null): StructureDraft
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($lines)], $outline)->withVectorRegions($vectorRegions));

        return (new HeadingDetector())->apply($regionsJudgedAsGraphics === null ? $draft : $draft->withRegionsJudgedAsGraphics($regionsJudgedAsGraphics));
    }

    /**
     * @return list<array{string, int, ?string}>
     */
    private function headings(StructureDraft $draft): array
    {
        $headings = [];
        foreach ($draft->items as $item) {
            if ($item->block !== null && $item->block->kind === BlockKind::Heading) {
                $headings[] = [$item->block->text, $item->block->level, $item->block->anchor];
            }
        }

        return $headings;
    }
}
