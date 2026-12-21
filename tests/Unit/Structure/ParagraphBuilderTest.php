<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ParagraphBuilderTest extends TestCase
{
    private const FULL = 'Ein langer Satz füllt die Zeile bis zum rechten Rand und geht dann weiter';

    public function testARaisedNumberStartsAParagraph(): void
    {
        $result = $this->build([
            $this->full('Zuständigkeiten', 200.0),
            $this->full("\u{E000}1\u{E001} Der Regierungsrat beschliesst die Übertragung.", 219.0),
        ]);

        self::assertCount(2, $this->paragraphs($result));
    }

    #[DataProvider('raisedNumbersThatAreNoClause')]
    public function testARaisedNumberThatIsNoClauseNumberStartsNoParagraph(string $firstLine, string $secondLine): void
    {
        $result = $this->build([$this->full($firstLine, 200.0), $this->full($secondLine, 219.0)]);

        self::assertCount(1, $this->paragraphs($result));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function raisedNumbersThatAreNoClause(): iterable
    {
        // bl-afp-2027-2030: the labels of a chart axis beside the text are set small and raised.
        yield 'zero' => ['in ein qualitatives Wachstum mit einer Siedlungs', "\u{E000}0\u{E001} entwicklung nach innen"];
        yield 'three digits' => ['im internationalen Vergleich besteht ein', "\u{E000}400\u{E001} signifikantes Potenzial"];
        yield 'after a hyphenated word' => ['Der Regierungsrat regelt in einer Verord-', "\u{E000}1\u{E001} nung das Weitere"];
    }

    public function testTheNextNumberOfASeriesOfNotesStartsAParagraphWithoutAFullStop(): void
    {
        // bs-budget 2027 p354: the notes 4 to 9 stand one under the other and only the last ones end in a full stop.
        $result = $this->build([
            $this->full('3 Betragsperiode ab Juli 2023.', 200.0),
            $this->full('4 Rahmenausgabenbewilligung 2023-2026/2029', 214.0),
            $this->full('5 Rahmenausgabenbewilligung 2027-2030/2033', 228.0),
            $this->full('6 Beitragssumme netto (inkl. Beitrag BL)', 242.0),
        ]);

        self::assertSame(['3 Betragsperiode ab Juli 2023.', '4 Rahmenausgabenbewilligung 2023-2026/2029', '5 Rahmenausgabenbewilligung 2027-2030/2033', '6 Beitragssumme netto (inkl. Beitrag BL)'], $this->paragraphs($result));
    }

    public function testTheNextNumberAfterAFullLineWithoutASentenceEndIsNoNote(): void
    {
        // The lines of a sentence that happens to break before a number: "... insgesamt" / "2 Millionen Franken ...".
        $result = $this->build([
            $this->full('1 Die Kosten betragen für das ganze Projekt insgesamt', 200.0),
            $this->full('2 Millionen Franken und werden vom Kanton getragen', 214.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testTheNextNumberAfterAShortLineStartsANote(): void
    {
        $result = $this->build([
            $this->full('Die Beiträge werden wie folgt von den Gemeinden aufgebracht', 186.0),
            $this->short('1 Beitrag des Bundes', 214.0),
            $this->full('2 Beitrag des Kantons und der Gemeinden', 228.0),
        ]);

        self::assertCount(3, $this->paragraphs($result));
    }

    public function testTheNextNumberAfterASentenceEndStartsANote(): void
    {
        $result = $this->build([
            $this->full('1 Die Kosten betragen für das ganze Projekt insgesamt 5.', 200.0),
            $this->full('2 Millionen Franken und werden vom Kanton getragen', 214.0),
        ]);

        self::assertCount(2, $this->paragraphs($result));
    }

    public function testANumberThatIsNotTheNextOneStartsNothingAfterASentenceEnd(): void
    {
        $result = $this->build([
            $this->full('1 Die Kosten betragen für das ganze Projekt insgesamt 5.', 200.0),
            $this->full('3 Millionen Franken und werden vom Kanton getragen', 214.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testTheNextNumberStartsNothingWhenNoCapitalLetterFollowsIt(): void
    {
        $result = $this->build([
            $this->full('1 Die Kosten betragen für das ganze Projekt insgesamt 5.', 200.0),
            $this->full('2 millionen Franken und werden vom Kanton getragen', 214.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testANumberThatDoesNotFollowTheNumberOfTheParagraphStartsNothing(): void
    {
        $result = $this->build([
            $this->full('Die Gemeinde zählt im Alter von', 200.0),
            $this->full('3 Jahren schon viele Kinder', 214.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testABlankLineBetweenTwoLinesStartsANewParagraph(): void
    {
        $result = $this->build([
            $this->full('Erster Absatz erste Zeile', 200.0),
            $this->full('und zweite Zeile.', 219.0),
            $this->full('Zweiter Absatz.', 257.0), // 38 = two line pitches: a blank line
        ]);

        self::assertSame(['Erster Absatz erste Zeile und zweite Zeile.', 'Zweiter Absatz.'], $this->paragraphs($result));
    }

    public function testASmallGapAfterASentenceEndStartsANewParagraph(): void
    {
        // 26.5406.01: lines 15 to 16 apart, paragraphs 20. The last line of the first paragraph nearly fills the column.
        $result = $this->build([
            $this->full(self::FULL, 194.0),
            $this->full(self::FULL, 209.0),
            $this->full('und endet erst kurz vor dem rechten Rand mit einem Punkt.', 225.0),
            $this->full('Der zweite Absatz ' . self::FULL, 245.0),
            $this->full('und ist dann zu Ende.', 260.0),
        ]);

        self::assertCount(2, $this->paragraphs($result));
        self::assertStringStartsWith('Der zweite Absatz', $this->paragraphs($result)[1]);
    }

    public function testASmallGapAfterAShortLineStartsANewParagraph(): void
    {
        // "B. Begründung" stands alone above its text, with the distance of a paragraph and without a full stop.
        $result = $this->build([
            $this->short('B. Begründung', 247.0),
            $this->full(self::FULL, 267.0),
            $this->full(self::FULL, 282.0),
            $this->full('und endet hier.', 298.0),
        ]);

        self::assertSame('B. Begründung', $this->paragraphs($result)[0]);
        self::assertCount(2, $this->paragraphs($result));
    }

    public function testASmallGapInsideASentenceOfFullLinesStartsNothing(): void
    {
        // 26.5190.01: a note in the margin shifts a line by a few pixels; the sentence goes on.
        $result = $this->build([
            $this->full(self::FULL, 200.0),
            $this->full(self::FULL, 219.0),
            $this->full('und geht nach einer verschobenen Zeile ' . self::FULL, 242.0),
            $this->full('bis zum Punkt.', 261.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testQuotedLinesBecomeAQuotedParagraphOfTheirOwn(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            $this->full('Der Regierungsrat hat die Anfrage zur Beantwortung erhalten', 200.0),
            $this->full('«Die Stadt kämpft mit einem hohen Verkehrsaufkommen, das', 219.0),
            $this->full('die Lebensqualität beeinträchtigt', 238.0),
            $this->full('und wir beantworten sie wie folgt', 257.0),
        ])]));
        $items = $draft->items;
        $items[1] = $items[1]->asQuoted();
        $items[2] = $items[2]->asQuoted();

        $result = (new ParagraphBuilder(new LineJoiner()))->apply($draft->withItems($items));

        self::assertSame(
            [
                ['Der Regierungsrat hat die Anfrage zur Beantwortung erhalten', false],
                ['«Die Stadt kämpft mit einem hohen Verkehrsaufkommen, das die Lebensqualität beeinträchtigt', true],
                ['und wir beantworten sie wie folgt', false],
            ],
            array_map(static fn(FlowItem $item): array => [$item->block?->text, $item->block?->quoted], $result->items),
        );
    }

    public function testClosesUpHyphenatedWordsAndKeepsEnumerations(): void
    {
        $result = $this->build([
            $this->full('Die Verwal-', 200.0),
            $this->full('tung arbeitet mit Bau-', 219.0),
            $this->full('und Strassenlinien.', 238.0),
        ]);

        self::assertSame(['Die Verwaltung arbeitet mit Bau- und Strassenlinien.'], $this->paragraphs($result));
    }

    public function testARowOfFarApartRunsThatEndsInAnAmountEndsTheParagraph(): void
    {
        // gr-24.1391.01: "Universitäre Psychiatrische Kliniken (UPK)   194   153   878" is a row of a table that was not read; the row
        // below it is another row, not the rest of the label (it begins at the same edge with a label of its own and a value).
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['Universitäre Psychiatrische Kliniken (UPK)', 94.0, 380.0], ['194', 500.0, 530.0], ['153', 600.0, 630.0], ['878', 700.0, 730.0]], 200.0),
            LayoutBuilder::lineWithRuns([['Universitätsspital Basel (USB)', 94.0, 320.0], ['1’042', 500.0, 540.0], ['1’457', 600.0, 640.0], ["6'288", 700.0, 740.0]], 219.0),
        ]);

        self::assertSame(['Universitäre Psychiatrische Kliniken (UPK) 194 153 878', "Universitätsspital Basel (USB) 1’042 1’457 6'288"], $this->paragraphs($result));
    }

    public function testARowEndsNoParagraphWithFewerThanThreeRuns(): void
    {
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['Zugang zu den Räumen der Verwaltung', 94.0, 400.0], ['120', 700.0, 730.0]], 200.0),
            LayoutBuilder::lineWithRuns([['Zugang zu den Kellern der Verwaltung', 94.0, 400.0], ['80', 700.0, 730.0]], 219.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testARowWithRunsCloseTogetherEndsNoParagraph(): void
    {
        // Three runs and a number at the end, but no gap of three font sizes: a sentence with a few fonts ("Seite 12").
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['Ein Satz mit', 94.0, 200.0], ['verschiedenen', 204.0, 300.0, true], ['Schriften auf Seite', 304.0, 700.0], ['12', 704.0, 716.0]], 200.0),
            LayoutBuilder::lineWithRuns([['und er geht weiter', 140.0, 380.0]], 219.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testTheLabelThatWrapsBelowARowStaysInItsParagraph(): void
    {
        // bl-afp-2027-2030, page 154: "VAGS-Projekt «Trägerschaft und Finanzierung" wraps to "Primarschule»" (17 px below, the rows are 32 px apart).
        $result = $this->build([
            $this->projectRow('VAGS-Projekt «Trägerschaft und Finanzierung', 586.0, '1'),
            LayoutBuilder::lineWithRuns([['Primarschule»', 86.0, 157.0]], 603.0, height: 14.0),
            $this->projectRow('VAGS-Projekt «Zukunft Feuerwehr BL»', 618.0, '2'),
        ]);

        self::assertSame(['VAGS-Projekt «Trägerschaft und Finanzierung 2024 P P P 1 Primarschule»', 'VAGS-Projekt «Zukunft Feuerwehr BL» 2024 P P P 2'], $this->paragraphs($result));
    }

    public function testTheLabelThatWrapsBelowTheLastRowOfAPageStaysInItsParagraph(): void
    {
        // bl-afp-2027-2030, page 142: "A2 Feststellungen/Empfehlungen in den ... 100" and "Revisionsberichten" 15 px below, no row pitch to measure beside it.
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['A2 Feststellungen/Empfehlungen in den', 85.0, 294.0], ['Anzahl', 371.0, 404.0], ['72', 454.0, 467.0], ['150', 513.0, 531.0], ['100', 578.0, 596.0], ['100', 640.0, 658.0]], 369.0, height: 14.0),
            LayoutBuilder::lineWithRuns([['Revisionsberichten', 108.0, 203.0]], 384.0, height: 14.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testTheCodeOfARowThatStandsBelowItsNameStaysInItsParagraph(): void
    {
        // bs-budget-2027, page 96: the entry "BVD-602" stands 8 px below the line with its name and page number.
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['BAU- UND', 77.0, 134.0], ['Bau- und Gastgewerbeinspektorat', 334.0, 546.0], ['103', 782.0, 804.0]], 463.0, height: 13.0),
            LayoutBuilder::lineWithRuns([['BVD-602', 285.0, 326.0]], 471.0, height: 10.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testARowOfYearsIsNoEntryAndKeepsTheLineBelowItAsItsHeader(): void
    {
        // gr-26.0645.01: "Anhang   2025   2024" over "CHF   CHF" are the two lines of one column heading.
        $result = $this->build([
            LayoutBuilder::lineWithRuns([['Anhang', 94.0, 150.0], ['2025', 500.0, 540.0], ['2024', 650.0, 690.0]], 200.0),
            LayoutBuilder::lineWithRuns([['CHF', 500.0, 530.0], ['CHF', 650.0, 680.0]], 219.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testAListMarkerStartsANewParagraph(): void
    {
        $result = $this->build([
            $this->full('Folgende Empfehlungen gelten:', 200.0),
            $this->full('– Kommunikation in beide Richtungen', 219.0),
            $this->full('– Personalisierte Botschaften', 238.0),
        ]);

        self::assertSame(['Folgende Empfehlungen gelten:', '– Kommunikation in beide Richtungen', '– Personalisierte Botschaften'], $this->paragraphs($result));
    }

    public function testADateAtTheStartOfALineDoesNotStartANewParagraph(): void
    {
        $result = $this->build([
            $this->full('Der Regierungsrat hat die Vorlage beschlossen am', 200.0),
            $this->full('12. März 2025 und sie dem Grossen Rat überwiesen.', 219.0),
        ]);

        self::assertSame(['Der Regierungsrat hat die Vorlage beschlossen am 12. März 2025 und sie dem Grossen Rat überwiesen.'], $this->paragraphs($result));
    }

    public function testANumberedItemAfterAColonStartsANewParagraph(): void
    {
        $result = $this->build([
            $this->full('Der Grosse Rat beschliesst:', 200.0),
            $this->full('1. Der Ratschlag wird genehmigt.', 219.0),
            $this->full('2. Die Ausgaben werden bewilligt.', 238.0),
        ]);

        self::assertSame(['Der Grosse Rat beschliesst:', '1. Der Ratschlag wird genehmigt.', '2. Die Ausgaben werden bewilligt.'], $this->paragraphs($result));
    }

    public function testAnIndentedNumberedItemStartsANewParagraph(): void
    {
        $result = $this->build([
            $this->full('Es gelten folgende Punkte', 200.0),
            LayoutBuilder::line('1) erstens die Kosten', 219.0, left: 115.0, right: 813.0),
        ]);

        self::assertSame(['Es gelten folgende Punkte', '1) erstens die Kosten'], $this->paragraphs($result));
    }

    public function testAShortLineThatEndsASentenceEndsTheParagraph(): void
    {
        $result = $this->build([
            $this->full('Eine volle Zeile des Absatzes', 200.0),
            $this->short('Ende des Absatzes.', 219.0),
            $this->full('Der nächste Absatz beginnt hier', 238.0),
        ]);

        self::assertSame(['Eine volle Zeile des Absatzes Ende des Absatzes.', 'Der nächste Absatz beginnt hier'], $this->paragraphs($result));
    }

    public function testAShortLineWithoutASentenceEndDoesNotEndTheParagraph(): void
    {
        $result = $this->build([
            $this->full('Eine volle Zeile des Absatzes', 200.0),
            $this->short('mit kurzem Rest', 219.0),
            $this->full('der trotzdem weitergeht.', 238.0),
        ]);

        self::assertCount(1, $this->paragraphs($result));
    }

    public function testTheTighterPitchOfSmallFootnotesDoesNotSplitTheBodyText(): void
    {
        // 25.0711.01, page 4: footnotes in a smaller size have a tighter pitch than the body text.
        $result = $this->build([
            $this->full('Erste Zeile des Absatzes', 200.0),
            $this->full('zweite Zeile des Absatzes', 219.0),
            $this->full('dritte Zeile des Absatzes', 238.0),
            LayoutBuilder::line('1 Fussnote erste Zeile', 1100.0, size: 8.0, left: 94.0, right: 813.0, height: 10.0),
            LayoutBuilder::line('und zweite Zeile der Fussnote', 1112.0, size: 8.0, left: 94.0, right: 813.0, height: 10.0),
        ]);

        self::assertSame(['Erste Zeile des Absatzes zweite Zeile des Absatzes dritte Zeile des Absatzes', '1 Fussnote erste Zeile und zweite Zeile der Fussnote'], $this->paragraphs($result));
    }

    public function testAParagraphContinuesOverAPageBreakWithoutASentenceEnd(): void
    {
        $result = $this->buildPages([
            [$this->full('Der Absatz beginnt unten auf der Seite und', 1100.0)],
            [$this->full('geht oben auf der nächsten Seite weiter.', 120.0)],
        ]);

        self::assertSame(['Der Absatz beginnt unten auf der Seite und geht oben auf der nächsten Seite weiter.'], $this->paragraphs($result));
    }

    public function testAParagraphDoesNotContinueOverAnEmptiedScanPage(): void
    {
        $pages = [
            [$this->full('Der Absatz beginnt unten auf der Seite und', 1100.0)],
            [LayoutBuilder::line('Annexe 1', 100.0)],
            [$this->full('geht nicht über den Scan hinweg weiter', 120.0)],
        ];
        $layout = LayoutBuilder::layout(array_map(static fn(array $lines): LayoutPage => LayoutBuilder::page($lines), $pages))->withoutTheContentOfPages([2]);

        $result = (new ParagraphBuilder(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));

        self::assertSame(['Der Absatz beginnt unten auf der Seite und', 'geht nicht über den Scan hinweg weiter'], $this->paragraphs($result));
    }

    public function testAParagraphContinuesOverAnEmptyPageThatIsNoScanPage(): void
    {
        $result = $this->buildPages([
            [$this->full('Der Absatz beginnt unten auf der Seite und', 1100.0)],
            [],
            [$this->full('geht nach einer leeren Seite weiter.', 120.0)],
        ]);

        self::assertSame(['Der Absatz beginnt unten auf der Seite und geht nach einer leeren Seite weiter.'], $this->paragraphs($result));
    }

    public function testAPageBreakAfterASentenceEndsTheParagraph(): void
    {
        $result = $this->buildPages([
            [$this->full('Der Absatz endet unten auf der Seite.', 1100.0)],
            [$this->full('Ein neuer Absatz beginnt oben.', 120.0)],
        ]);

        self::assertCount(2, $this->paragraphs($result));
    }

    public function testAParagraphDoesNotContinueFromTheFootOfAColumnIntoALineOfAnotherStyleAtTheTopOfTheNext(): void
    {
        // gr-26.0720.01-bvb-gb PDF page 28: the note of the auditor in 8 px at the foot of the left half, the heading in
        // 13 px at the top of the right half.
        $result = $this->build([
            LayoutBuilder::line('PricewaterhouseCoopers AG ist Mitglied des globalen PwC-Netzwerks, einem Netzwerk von', 1132.0, size: 8.0, left: 277.0, right: 699.0, height: 11.0),
            LayoutBuilder::line('voneinander unabhängigen Gesellschaften', 1141.0, size: 8.0, left: 277.0, right: 431.0, height: 11.0),
            LayoutBuilder::line('Verantwortlichkeiten des Verwaltungsrats für die Jahresrechnung', 177.0, size: 13.0, bold: true, left: 1034.0, right: 1446.0, height: 19.0),
        ]);

        self::assertSame([
            'PricewaterhouseCoopers AG ist Mitglied des globalen PwC-Netzwerks, einem Netzwerk von voneinander unabhängigen Gesellschaften',
            'Verantwortlichkeiten des Verwaltungsrats für die Jahresrechnung',
        ], $this->paragraphs($result));
    }

    public function testAParagraphContinuesFromTheFootOfAColumnIntoALineOfItsStyleAtTheTopOfTheNext(): void
    {
        $result = $this->build([
            LayoutBuilder::line('Der Absatz beginnt unten in der linken Spalte und', 1100.0, left: 94.0, right: 700.0),
            LayoutBuilder::line('geht oben in der rechten Spalte weiter.', 120.0, left: 800.0, right: 1406.0),
        ]);

        self::assertSame(['Der Absatz beginnt unten in der linken Spalte und geht oben in der rechten Spalte weiter.'], $this->paragraphs($result));
    }

    public function testALineOfAnotherStyleThatStartsAFewPixelsHigherInTheSameRowGoesOnTheParagraph(): void
    {
        // A larger piece of the same row (a symbol from another font) starts higher, but overlaps the line before: no new column.
        $result = $this->build([
            LayoutBuilder::line('Der Absatz geht in derselben Zeile mit einem Zeichen', 300.0, left: 94.0, right: 600.0, height: 15.0),
            LayoutBuilder::line('weiter', 297.0, size: 20.0, left: 610.0, right: 700.0, height: 20.0),
        ]);

        self::assertSame(['Der Absatz geht in derselben Zeile mit einem Zeichen weiter'], $this->paragraphs($result));
    }

    public function testBlocksSplitParagraphsAndPassThrough(): void
    {
        $heading = FlowItem::ofBlock(TextBlock::heading('Begründung', 1, 'section-begruendung'), 0);
        $lines = [
            FlowItem::ofLine($this->full('Text davor', 200.0), 0, 1262.0),
            $heading,
            FlowItem::ofLine($this->full('Text danach', 260.0), 0, 1262.0),
        ];

        $result = (new ParagraphBuilder(new LineJoiner()))->apply(new StructureDraft($lines, []));

        self::assertSame(['Text davor', 'Begründung', 'Text danach'], array_map(static fn(FlowItem $item): string => $item->block?->text ?? '', $result->items));
    }

    public function testTheLinesOfExplainingListsMeasureThePageHoweverFewTheyAre(): void
    {
        $listLines = [FlowItem::ofLine($this->full('1 Erste Zeile der Erklärung', 200.0), 0, 1262.0), FlowItem::ofLine($this->full('zweite Zeile', 219.0), 0, 1262.0)];
        $footnotes = [$this->short('1 Erstens.', 1000.0), $this->short('2 Zweitens.', 1019.0), $this->short('3 Drittens.', 1038.0)];
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page($footnotes)]));

        $result = (new ParagraphBuilder(new LineJoiner()))->apply($draft->withLinesOfExplainingLists($listLines));

        self::assertSame(['1 Erstens.', '2 Zweitens.', '3 Drittens.'], $this->paragraphs($result));
    }

    public function testTheLinesOfTakenFootnotesKeepTheRowsOfAnUndetectedTableApart(): void
    {
        // bvb p11: nine rows 23 apart in size 9; the four note lines (11 apart) were the only other size 9 lines.
        $rows = [];
        for ($row = 0; $row < 9; $row++) {
            $rows[] = LayoutBuilder::line(self::FULL . ' ' . $row, 200.0 + 23.0 * $row, size: 9.0, left: 94.0, right: 813.0, height: 12.0);
        }
        $notes = [];
        foreach ([1115.0, 1126.0, 1137.0, 1148.0] as $top) {
            $notes[] = LayoutBuilder::line('Eine Zeile einer Fussnote', $top, size: 9.0, left: 94.0, right: 813.0, height: 12.0);
        }

        $without = $this->buildWithFootnoteLines([$rows], []);
        $with = $this->buildWithFootnoteLines([$rows], $notes);

        self::assertCount(1, $this->paragraphs($without));
        self::assertCount(9, $this->paragraphs($with));
    }

    public function testTheLinesOfTakenFootnotesCountForTheUsualWidthOfTheLine(): void
    {
        // bs-budget p63: a short sentence end is short only when the long lines of the notes are counted.
        $lines = [];
        foreach ([200.0, 219.0, 238.0, 257.0] as $index => $top) {
            $lines[] = LayoutBuilder::line('Satz Nummer ' . $index . '.', $top, left: 94.0, right: 639.0);
        }
        $notes = [];
        foreach ([1000.0, 1011.0, 1022.0, 1033.0, 1044.0, 1055.0] as $top) {
            $notes[] = LayoutBuilder::line('Eine lange Zeile einer Fussnote', $top, size: 8.0, left: 94.0, right: 817.0, height: 10.0);
        }

        self::assertCount(1, $this->paragraphs($this->buildWithFootnoteLines([$lines], [])));
        self::assertCount(4, $this->paragraphs($this->buildWithFootnoteLines([$lines], $notes)));
    }

    public function testTheLinesOfFootnotesOnAnotherPageChangeNothingOnThisPage(): void
    {
        $lines = [];
        foreach ([200.0, 219.0, 238.0, 257.0] as $index => $top) {
            $lines[] = LayoutBuilder::line('Satz Nummer ' . $index . '.', $top, left: 94.0, right: 639.0);
        }
        $notes = [];
        foreach ([1000.0, 1011.0, 1022.0, 1033.0, 1044.0, 1055.0] as $top) {
            $notes[] = LayoutBuilder::line('Eine lange Zeile einer Fussnote', $top, size: 8.0, left: 94.0, right: 817.0, height: 10.0);
        }

        $result = $this->buildWithFootnoteLines([$lines, [LayoutBuilder::line('Seite zwei.', 200.0)]], $notes, 1);

        self::assertCount(1, array_filter($result->items, static fn(FlowItem $item): bool => $item->pageIndex === 0));
    }

    /**
     * @param list<list<LayoutLine>> $pages
     * @param list<LayoutLine>       $footnoteLines
     */
    private function buildWithFootnoteLines(array $pages, array $footnoteLines, int $footnotePage = 0): StructureDraft
    {
        $layoutPages = array_map(static fn(array $lines): LayoutPage => LayoutBuilder::page($lines), $pages);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout($layoutPages))->withLinesOfFootnotes(array_map(
            static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, $footnotePage, LayoutBuilder::PAGE_HEIGHT),
            $footnoteLines,
        ));

        return (new ParagraphBuilder(new LineJoiner()))->apply($draft);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private function build(array $lines): StructureDraft
    {
        return $this->buildPages([$lines]);
    }

    /**
     * @param list<list<LayoutLine>> $pages
     */
    private function buildPages(array $pages): StructureDraft
    {
        $layoutPages = array_map(static fn(array $lines): LayoutPage => LayoutBuilder::page($lines), $pages);

        return (new ParagraphBuilder(new LineJoiner()))->apply(StructureDraft::fromLayout(LayoutBuilder::layout($layoutPages)));
    }

    private function projectRow(string $label, float $top, string $reference): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$label, 86.0, 312.0], ['2024', 352.0, 377.0], ['P', 658.0, 667.0], ['P', 705.0, 714.0], ['P', 758.0, 767.0], [$reference, 787.0, 793.0]], $top, height: 14.0);
    }

    /** A line that fills the column. */
    private function full(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, left: 94.0, right: 813.0);
    }

    /** A clearly shorter line, like the last line of a paragraph. */
    private function short(string $text, float $top): LayoutLine
    {
        return LayoutBuilder::line($text, $top, left: 94.0, right: 400.0);
    }

    /**
     * @return list<string>
     */
    private function paragraphs(StructureDraft $draft): array
    {
        return array_map(static fn(FlowItem $item): string => $item->block?->text ?? throw new \LogicException('line left over'), $draft->items);
    }
}
