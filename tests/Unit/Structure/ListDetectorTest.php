<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Tests\Support\MadeUpGrid;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\StructureDraft;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ListDetectorTest extends TestCase
{
    public function testTurnsDashLinesWithAHangingIndentIntoBulletItems(): void
    {
        // 25.0711.01, page 5: the dash at 94, the text and its continuation lines at 115.
        $result = $this->detect([
            $this->at('den sollten:', 200.0, 94.0),
            $this->at('– Kommunikation in beide Richtungen: Interaktive Formate und Dia-', 219.0, 94.0),
            $this->at('loge sind zu bevorzugen.', 238.0, 115.0),
            $this->at('– Personalisierte Botschaften: Informationen sind an die individu-', 257.0, 94.0),
            $this->at('ellen Erfahrungen anzupassen.', 276.0, 115.0),
            $this->at('Der nächste Absatz beginnt nach einer Leerzeile', 314.0, 94.0),
        ]);

        self::assertSame([
            'den sollten:',
            '1 • Kommunikation in beide Richtungen: Interaktive Formate und Dialoge sind zu bevorzugen.',
            '1 • Personalisierte Botschaften: Informationen sind an die individuellen Erfahrungen anzupassen.',
            'Der nächste Absatz beginnt nach einer Leerzeile',
        ], $this->describe($result));
    }

    public function testALineBackAtTheMarkerEndsAnItemWithHangingIndent(): void
    {
        $result = $this->detect([
            $this->at('Folgendes gilt:', 200.0, 94.0),
            $this->at('– Ein Punkt, der über zwei Zeilen', 219.0, 94.0),
            $this->at('geht und hier endet', 238.0, 115.0),
            $this->at('Ein Absatz direkt danach', 257.0, 94.0),
        ]);

        self::assertSame(['Folgendes gilt:', '1 • Ein Punkt, der über zwei Zeilen geht und hier endet', 'Ein Absatz direkt danach'], $this->describe($result));
    }

    public function testAnItemWithoutHangingIndentContinuesUntilASentenceEnds(): void
    {
        $result = $this->detect([
            $this->at('Folgendes gilt:', 200.0, 94.0),
            $this->at('– Die erste Regel geht über', 219.0, 94.0),
            $this->at('zwei Zeilen.', 238.0, 94.0),
            $this->at('Danach folgt ein Absatz.', 257.0, 94.0),
        ]);

        self::assertSame(['Folgendes gilt:', '1 • Die erste Regel geht über zwei Zeilen.', 'Danach folgt ein Absatz.'], $this->describe($result));
    }

    public function testAGapEndsAnItem(): void
    {
        $result = $this->detect([
            $this->at('Folgendes gilt:', 200.0, 94.0),
            $this->at('– Ein Punkt', 219.0, 94.0),
            $this->at('mit eingerückter Fortsetzung', 238.0, 115.0),
            $this->at('Ein eingerückter Absatz nach einer Leerzeile', 276.0, 115.0),
        ]);

        self::assertSame(['Folgendes gilt:', '1 • Ein Punkt mit eingerückter Fortsetzung', 'Ein eingerückter Absatz nach einer Leerzeile'], $this->describe($result));
    }

    public function testNumberedQuestionsBecomeANumberedList(): void
    {
        // 24.5111.02, page 1: the numbers at 136, the text and its continuation lines at 168.
        $result = $this->detect([
            $this->at('Ich bitte um die Beantwortung der folgenden Fragen:', 674.0, 136.0),
            $this->at('1. Auf welcher Grundlage basiert die Ausserbetriebnahme?', 695.0, 136.0),
            $this->at('2. Auf welcher Grundlage basiert die temporäre Ausserbetriebnahme (bspw., wenn sich kein Tram', 717.0, 136.0),
            $this->at('ankündigt) am Tag?', 736.0, 168.0),
            $this->at('3. Wie viele Unfälle sind bekannt?', 758.0, 136.0),
            $this->at('Roger Stalder»', 780.0, 136.0),
        ]);

        self::assertSame([
            'Ich bitte um die Beantwortung der folgenden Fragen:',
            '1 1. Auf welcher Grundlage basiert die Ausserbetriebnahme?',
            '1 2. Auf welcher Grundlage basiert die temporäre Ausserbetriebnahme (bspw., wenn sich kein Tram ankündigt) am Tag?',
            '1 3. Wie viele Unfälle sind bekannt?',
            'Roger Stalder»',
        ], $this->describe($result));
    }

    public function testLettersCountUpFromA(): void
    {
        $result = $this->detect([
            $this->at('Es gelten zwei Punkte:', 200.0, 94.0),
            $this->at('a) erstens die Kosten', 219.0, 94.0),
            $this->at('b) zweitens der Nutzen', 238.0, 94.0),
        ]);

        self::assertSame(['Es gelten zwei Punkte:', '1 a) erstens die Kosten', '1 b) zweitens der Nutzen'], $this->describe($result));
    }

    public function testADashLineBelowAShortLineWithoutASentenceEndStartsAList(): void
    {
        // 26.0321.01 p7: "Beilagen" stands alone in its line, the dashes of the enclosures follow without a gap.
        $result = $this->detect([
            $this->at('Mit freundlichen Grüssen im Namen des Regierungsrates des Kantons', 100.0, 94.0),
            $this->at('Basel-Stadt und der weiteren Behörden, die an der Vorlage mitgewirkt haben', 115.0, 94.0),
            LayoutBuilder::line('Beilagen', 145.0, left: 94.0, right: 150.0),
            $this->at('- Entwurf Grossratsbeschluss', 160.0, 94.0),
            $this->at('- Änderung des Gesetzes', 175.0, 94.0),
        ]);

        self::assertSame([
            'Mit freundlichen Grüssen im Namen des Regierungsrates des Kantons',
            'Basel-Stadt und der weiteren Behörden, die an der Vorlage mitgewirkt haben',
            'Beilagen',
            '1 • Entwurf Grossratsbeschluss',
            '1 • Änderung des Gesetzes',
        ], $this->describe($result));
    }

    public function testLettersWithADotFormASubListBelowANumberedItem(): void
    {
        // 26.5439.01: "1." at 106, its text and the letters at 149; the question goes on at 149.
        $result = $this->detect([
            $this->at('Vor diesem Hintergrund möchte die Interpellantin wissen:', 281.0, 106.0),
            $this->at('1. Wie viele neue Baumstandorte wurden geschaffen? (Bitte', 302.0, 106.0),
            $this->at('aufschlüsseln nach Quartier)', 317.0, 149.0),
            $this->at('a. Wie hoch ist das Nettowachstum der Baumanzahl?', 337.0, 149.0),
            $this->at('b. Welche Baumarten werden gepflanzt', 357.0, 149.0),
            $this->at('c. Welche Erkenntnisse liegen vor?', 377.0, 149.0),
            $this->at('2. Das Stadtklimakonzept sieht Neupflanzungen dort vor.', 397.0, 106.0),
        ]);

        self::assertSame([
            'Vor diesem Hintergrund möchte die Interpellantin wissen:',
            '1 1. Wie viele neue Baumstandorte wurden geschaffen? (Bitte aufschlüsseln nach Quartier)',
            '2 a. Wie hoch ist das Nettowachstum der Baumanzahl?',
            '2 b. Welche Baumarten werden gepflanzt',
            '2 c. Welche Erkenntnisse liegen vor?',
            '1 2. Das Stadtklimakonzept sieht Neupflanzungen dort vor.',
        ], $this->describe($result));
    }

    public function testALineIndentedBeyondTheTextOfTheLastItemIsNoContinuation(): void
    {
        // 26.5439.01: the signature at 191 stands directly below "c." (marker 149, text 181) without a gap.
        $result = $this->detect([
            $this->itemAt('a.', 'Wie hoch ist das Nettowachstum?', 555.0),
            $this->itemAt('b.', 'Welche Baumarten werden gepflanzt?', 575.0),
            $this->itemAt('c.', 'Reichen die Ressourcen aus um diese Arbeit zu bewältigen?)', 611.0),
            LayoutBuilder::line('Brigitta Gerber', 630.0, left: 191.0, right: 286.0),
        ]);

        self::assertSame([
            '1 a. Wie hoch ist das Nettowachstum?',
            '1 b. Welche Baumarten werden gepflanzt?',
            '1 c. Reichen die Ressourcen aus um diese Arbeit zu bewältigen?)',
            'Brigitta Gerber',
        ], $this->describe($result));
    }

    public function testALineAtTheTextOfAnItemWhoseMarkerStandsApartContinuesIt(): void
    {
        $result = $this->detect([
            $this->itemAt('a.', 'Welche Massnahmen werden ergriffen, um den Altbaumbestand vor schwerwiegenden baulichen', 575.0),
            LayoutBuilder::line('Eingriffen zu schützen?', 590.0, left: 181.0, right: 325.0),
            $this->itemAt('b.', 'Reichen die vorhandenen Ressourcen aus?', 611.0),
        ]);

        self::assertSame([
            '1 a. Welche Massnahmen werden ergriffen, um den Altbaumbestand vor schwerwiegenden baulichen Eingriffen zu schützen?',
            '1 b. Reichen die vorhandenen Ressourcen aus?',
        ], $this->describe($result));
    }

    public function testLettersWithADotAndLettersWithAParenthesisAreTwoLists(): void
    {
        $result = $this->detect([
            $this->at('Es gelten zwei Punkte:', 200.0, 94.0),
            $this->at('a. erstens die Kosten', 219.0, 94.0),
            $this->at('b) zweitens der Nutzen', 238.0, 94.0),
        ]);

        self::assertSame(['Es gelten zwei Punkte:', 'a. erstens die Kosten', 'b) zweitens der Nutzen'], $this->describe($result));
    }

    public function testASingleNumberedLineStaysText(): void
    {
        $result = $this->detect([
            $this->at('Der Grosse Rat beschliesst:', 200.0, 94.0),
            $this->at('1. Der Ratschlag wird genehmigt.', 219.0, 94.0),
            $this->at('Weitere Bemerkungen folgen.', 238.0, 94.0),
        ]);

        self::assertSame(['Der Grosse Rat beschliesst:', '1. Der Ratschlag wird genehmigt.', 'Weitere Bemerkungen folgen.'], $this->describe($result));
    }

    public function testNumbersThatDoNotCountUpFromOneStayText(): void
    {
        $result = $this->detect([
            $this->at('Wir halten fest:', 200.0, 94.0),
            $this->at('3. Der dritte Punkt.', 219.0, 94.0),
            $this->at('4. Der vierte Punkt.', 238.0, 94.0),
        ]);

        self::assertSame(['Wir halten fest:', '3. Der dritte Punkt.', '4. Der vierte Punkt.'], $this->describe($result));
    }

    public function testDatesAtTheStartOfLinesAreNoList(): void
    {
        // 24.5111.02, page 2: a chronology whose rows start with a date.
        $result = $this->detect([
            $this->at('Chronologie zur Einführung der Blinkzeiten:', 172.0, 94.0),
            $this->at('11. Juni 1979 Versuchsweise Einführung von Gelbblinken bei', 191.0, 106.0),
            $this->at('59 von damals 111 LSA', 210.0, 243.0),
            $this->at('01. Dez. 1983 Erweiterung des Blinkbetriebs', 234.0, 106.0),
            $this->at('19. Feb. 1985 Erweiterung um 7 zusätzliche LSA', 258.0, 106.0),
        ]);

        self::assertSame([
            'Chronologie zur Einführung der Blinkzeiten:',
            '11. Juni 1979 Versuchsweise Einführung von Gelbblinken bei',
            '59 von damals 111 LSA',
            '01. Dez. 1983 Erweiterung des Blinkbetriebs',
            '19. Feb. 1985 Erweiterung um 7 zusätzliche LSA',
        ], $this->describe($result));
    }

    public function testADashInsideAWrappedSentenceStartsNoItem(): void
    {
        $result = $this->detect([
            $this->at('Eine stärkere Vermittlung präventiver Massnahmen', 200.0, 94.0),
            $this->at('– wie die persönliche Vorsorge – entspricht dem Anliegen.', 219.0, 94.0),
            $this->at('Weiter im Text.', 238.0, 94.0),
        ]);

        self::assertSame([
            'Eine stärkere Vermittlung präventiver Massnahmen',
            '– wie die persönliche Vorsorge – entspricht dem Anliegen.',
            'Weiter im Text.',
        ], $this->describe($result));
    }

    public function testAMarkerBelowARowOfADrawnGridStartsAList(): void
    {
        $draft = DrawnPageFixture::draft('gr-24.0805.01', 12);

        self::assertSame([
            'Projektorganisation und Kommunikation 800’000',
            '1 • Personalkosten',
            '1 • Externe Mandate und Expertisen',
        ], array_slice($this->describeInAGridReadInPart($draft), 1, 3));
    }

    public function testADashInsideAWrappedSentenceInACellOfADrawnGridStartsNoItem(): void
    {
        $lines = [
            LayoutBuilder::lineWithRuns([['Eine stärkere Vermittlung präventiver Massnahmen', 94.0, 390.0]], 200.0),
            LayoutBuilder::lineWithRuns([['– wie die persönliche Vorsorge – entspricht', 94.0, 390.0]], 219.0),
            LayoutBuilder::lineWithRuns([['– nach Ansicht der Kommission – dem Anliegen.', 94.0, 390.0]], 238.0),
        ];
        $items = array_map(static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT), $lines);
        $rowOfTheGrid = FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Thema', 94.0, 150.0], ['Kosten', 410.0, 460.0]], 270.0), 0, LayoutBuilder::PAGE_HEIGHT);
        $draft = new StructureDraft([...$items, $rowOfTheGrid], [], regionsJudgedAsGraphics: [], drawnGrids: [MadeUpGrid::of([90.0, 400.0, 800.0], [190.0, 260.0, 300.0])]);

        self::assertSame([...array_column($lines, 'text'), 'Thema Kosten'], $this->describeInAGridReadInPart($draft));
    }

    /**
     * @return iterable<string, array{list<array{string, float, float}>, bool}> the pieces of the two lines with a marker, and
     *                                                                         whether the bars of a chart stand on the lines of the grid
     */
    public static function provideDashesBelowALineOverTwoCells(): iterable
    {
        yield 'a second line of the texts of both cells' => [[['– wie die persönliche Vorsorge – entspricht', 94.0, 390.0], ['– soweit es das Gesetz vorsieht – mit Beiträgen', 410.0, 790.0]], false];
        yield 'a grid that is no table' => [[['– wie die persönliche Vorsorge – entspricht', 94.0, 390.0]], true];
    }

    /**
     * @param list<array{string, float, float}> $runs
     */
    #[DataProvider('provideDashesBelowALineOverTwoCells')]
    public function testADashBelowALineOverTwoCellsMayGoOnWithASentence(array $runs, bool $isAChart): void
    {
        $lines = [
            LayoutBuilder::lineWithRuns([['Eine stärkere Vermittlung der Massnahmen', 94.0, 390.0], ['Der Kanton unterstützt die Gemeinden', 410.0, 790.0]], 200.0),
            LayoutBuilder::lineWithRuns($runs, 219.0),
            LayoutBuilder::lineWithRuns($runs, 238.0),
        ];
        $grid = MadeUpGrid::of([90.0, 400.0, 800.0], [190.0, 260.0, 300.0]);
        $grid = new DrawnGrid(0, $grid->columnEdges, $grid->rowEdges, $grid->cells, $isAChart, false, $grid->sheetWidth, $grid->sheetHeight);
        $items = array_map(static fn(LayoutLine $line): FlowItem => FlowItem::ofLine($line, 0, LayoutBuilder::PAGE_HEIGHT), $lines);

        self::assertSame(array_column($lines, 'text'), $this->describeInAGridReadInPart(new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: [$grid])));
    }

    /**
     * @return iterable<string, array{list<array{string, float, float}>, int, bool}> the last line, its page, and whether the
     *                                                                               first line with a dash starts a list
     */
    public static function provideLastLinesBelowADashInACell(): iterable
    {
        yield 'a second dash in the cell' => [[['– mit einem Darlehen', 410.0, 690.0]], 0, true];
        yield 'the end of the sentence' => [[['an die Kosten der Planung.', 410.0, 690.0]], 0, false];
        yield 'a marker of another kind' => [[['1. mit einem Darlehen', 410.0, 690.0]], 0, false];
        yield 'a dash in another cell' => [[['– mit einem Darlehen', 94.0, 390.0]], 0, false];
        yield 'a line over two cells' => [[['– mit einem Darlehen', 94.0, 390.0], ['800’000', 710.0, 770.0]], 0, false];
        yield 'a dash at the same place of the next page' => [[['– mit einem Darlehen', 410.0, 690.0]], 1, false];
    }

    /**
     * @param list<array{string, float, float}> $runs
     */
    #[DataProvider('provideLastLinesBelowADashInACell')]
    public function testADashBelowARowOfAGridStartsAListOnlyWithASecondOneInItsCell(array $runs, int $pageOfTheLastLine, bool $isAList): void
    {
        $lines = [
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Massnahme A', 94.0, 190.0], ['Der Kanton unterstützt die Gemeinden', 410.0, 790.0]], 200.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['– soweit es das Gesetz vorsieht – mit Beiträgen', 410.0, 790.0]], 219.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine(LayoutBuilder::lineWithRuns($runs, 238.0), $pageOfTheLastLine, LayoutBuilder::PAGE_HEIGHT),
        ];
        $grid = MadeUpGrid::of([90.0, 400.0, 800.0], [190.0, 260.0, 290.0]);

        $result = $this->describeInAGridReadInPart(new StructureDraft($lines, [], regionsJudgedAsGraphics: [], drawnGrids: [$grid]));

        self::assertSame($isAList ? '1 • soweit es das Gesetz vorsieht – mit Beiträgen' : '– soweit es das Gesetz vorsieht – mit Beiträgen', $result[1]);
    }

    public function testAGridThatNoTableStageHasReadHasNoRows(): void
    {
        $items = [
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['Kommunikation', 94.0, 390.0], ['800’000', 710.0, 770.0]], 200.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['– Personalkosten', 94.0, 390.0]], 219.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine(LayoutBuilder::lineWithRuns([['– Website', 94.0, 390.0]], 238.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ];
        $grid = MadeUpGrid::of([90.0, 400.0, 800.0], [190.0, 260.0, 300.0]);
        $withoutAList = ['Kommunikation 800’000', '– Personalkosten', '– Website'];

        self::assertSame($withoutAList, $this->describe(new ListDetector(new LineJoiner())->apply(new StructureDraft($items, [], drawnGrids: [$grid]))), 'no stage has asked for the grids');
        self::assertSame($withoutAList, $this->describe(new ListDetector(new LineJoiner())->apply(new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: [$grid]))), 'the grid became no table');
        self::assertNotSame($withoutAList, $this->describeInAGridReadInPart(new StructureDraft($items, [], regionsJudgedAsGraphics: [], drawnGrids: [$grid])));
    }

    public function testTheIndentationOfTheMarkersGivesUpToFourLevels(): void
    {
        $result = $this->detect([
            $this->at('Aufzählung:', 200.0, 94.0),
            $this->at('– Ebene eins', 219.0, 94.0),
            $this->at('– Ebene zwei', 238.0, 115.0),
            $this->at('– Ebene drei', 257.0, 136.0),
            $this->at('– Ebene vier', 276.0, 157.0),
            $this->at('– Ebene fünf', 295.0, 178.0),
            $this->at('– wieder eins, nur leicht verschoben', 314.0, 95.5),
        ]);

        self::assertSame([
            'Aufzählung:',
            '1 • Ebene eins',
            '2 • Ebene zwei',
            '3 • Ebene drei',
            '4 • Ebene vier',
            '4 • Ebene fünf',
            '1 • wieder eins, nur leicht verschoben',
        ], $this->describe($result));
    }

    public function testANumberedRunGoesOnAfterDeeperItems(): void
    {
        $result = $this->detect([
            $this->at('Wir beantragen:', 200.0, 94.0),
            $this->at('1. Erstens', 219.0, 94.0),
            $this->at('– ein Unterpunkt', 238.0, 115.0),
            $this->at('2. Zweitens', 257.0, 94.0),
        ]);

        self::assertSame(['Wir beantragen:', '1 1. Erstens', '2 • ein Unterpunkt', '1 2. Zweitens'], $this->describe($result));
    }

    public function testAnItemContinuesOverAPageBreak(): void
    {
        $result = $this->detectPages([
            [
                $this->at('Folgendes gilt:', 1050.0, 94.0),
                $this->at('– Ein Punkt, der unten auf der Seite beginnt und', 1069.0, 94.0),
                $this->at('weitergeht über die', 1088.0, 115.0),
            ],
            [
                $this->at('Seitengrenze hinweg.', 120.0, 115.0),
                $this->at('Ein neuer Absatz.', 139.0, 94.0),
            ],
        ]);

        self::assertSame([
            'Folgendes gilt:',
            '1 • Ein Punkt, der unten auf der Seite beginnt und weitergeht über die Seitengrenze hinweg.',
            'Ein neuer Absatz.',
        ], $this->describe($result));
    }

    public function testAnItemDoesNotContinueOverAnEmptiedScanPage(): void
    {
        $layout = $this->layoutOfAnItemOverThreePages()->withoutTheContentOfPages([2]);

        $result = (new ListDetector(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));

        self::assertSame([
            'Folgendes gilt:',
            '1 • Ein Punkt, der unten auf der Seite beginnt und weitergeht über die',
            'Seitengrenze hinweg.',
            'Ein neuer Absatz.',
        ], $this->describe($result));
    }

    public function testAnItemContinuesOverAnEmptyPageThatIsNoScanPage(): void
    {
        $result = (new ListDetector(new LineJoiner()))->apply(StructureDraft::fromLayout($this->layoutOfAnItemOverThreePages()));

        self::assertSame([
            'Folgendes gilt:',
            '1 • Ein Punkt, der unten auf der Seite beginnt und weitergeht über die Seitengrenze hinweg.',
            'Ein neuer Absatz.',
        ], $this->describe($result));
    }

    public function testSymbolFontBulletsOfSlidesBecomeBulletItems(): void
    {
        // 25.0711.01, page 32: the bullet is U+F02D from the SymbolMT font, the text hangs at 143.
        $result = $this->detect([
            $this->at('Machbarkeitsstudie 2023', 230.0, 112.0),
            $this->at("\u{F02D} Anforderungen an den Erdbebensimulator", 280.0, 112.0),
            $this->at('wurden definiert.', 313.0, 143.0),
            $this->at("\u{F02D} verschiedene Anbieter / Systeme von", 346.0, 112.0),
            $this->at('Erdbebentischen wurden geprüft.', 379.0, 143.0),
        ]);

        self::assertSame([
            'Machbarkeitsstudie 2023',
            '1 • Anforderungen an den Erdbebensimulator wurden definiert.',
            '1 • verschiedene Anbieter / Systeme von Erdbebentischen wurden geprüft.',
        ], $this->describe($result));
    }

    public function testASymbolFontBulletNeedsNoSpaceBeforeTheText(): void
    {
        $result = $this->detect([
            $this->at('Empfehlungen:', 200.0, 111.0),
            $this->at("\u{F0B7}Eckige Plattform für 12 Besucher.", 219.0, 111.0),
            $this->at("\u{F0A7}\tElektrischer Antrieb.", 238.0, 111.0),
        ]);

        self::assertSame(['Empfehlungen:', '1 • Eckige Plattform für 12 Besucher.', '1 • Elektrischer Antrieb.'], $this->describe($result));
    }

    public function testAFootnotePlaceholderAtTheStartIsNoBullet(): void
    {
        $result = $this->detect([
            $this->at('Ein Satz.', 200.0, 94.0),
            $this->at("\u{E000}1\u{E001} Marti, M. (2020).", 219.0, 94.0),
        ]);

        self::assertSame(['Ein Satz.', "\u{E000}1\u{E001} Marti, M. (2020)."], $this->describe($result));
    }

    public function testAnItemThatEndsASentenceAtTheFootOfAPageStopsThere(): void
    {
        // 25.0711.01, pages 29 and 30: a slide ends with a bullet, the next slide starts with its title further right.
        $result = $this->detectPages([
            [
                $this->at('Erdbebensimulator', 1000.0, 110.0),
                $this->at("\u{F0E0} Der Erdbebensimulator soll", 1050.0, 55.0),
                $this->at('Dauerausstellung integriert.', 1069.0, 96.0),
            ],
            [
                $this->at('Erdbebensimulator', 132.0, 110.0),
            ],
        ]);

        self::assertSame([
            'Erdbebensimulator',
            '1 • Der Erdbebensimulator soll Dauerausstellung integriert.',
            'Erdbebensimulator',
        ], $this->describe($result));
    }

    public function testABlockEndsAnItemAndPassesThrough(): void
    {
        $draft = new StructureDraft([
            FlowItem::ofLine($this->at('Folgendes gilt:', 200.0, 94.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofLine($this->at('– Ein Punkt', 219.0, 94.0), 0, LayoutBuilder::PAGE_HEIGHT),
            FlowItem::ofBlock(TextBlock::heading('Begründung', 1, null), 0),
            FlowItem::ofLine($this->at('mit Text danach', 260.0, 115.0), 0, LayoutBuilder::PAGE_HEIGHT),
        ], []);

        $result = (new ListDetector(new LineJoiner()))->apply($draft);

        self::assertSame(['Folgendes gilt:', '1 • Ein Punkt', 'Begründung', 'mit Text danach'], $this->describe($result));
    }

    public function testAnItemOfQuotedLinesIsAQuotedItemAndEndsWhereTheQuoteEnds(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            $this->at('Die Fragen:', 420.0, 94.0),
            LayoutBuilder::lineWithRuns([['-', 94.0, 102.0], ['Was wird unternommen, um die Zulieferungen', 136.0, 800.0]], 437.0),
            $this->at('zu bündeln', 454.0, 136.0),
            $this->at('und was sagt der Regierungsrat dazu', 471.0, 136.0),
        ])]));
        $items = $draft->items;
        $items[1] = $items[1]->asQuoted();
        $items[2] = $items[2]->asQuoted();

        $result = (new ListDetector(new LineJoiner()))->apply($draft->withItems($items));

        self::assertSame('Was wird unternommen, um die Zulieferungen zu bündeln', $result->items[1]->block?->text);
        self::assertTrue($result->items[1]->block?->quoted);
        self::assertSame('und was sagt der Regierungsrat dazu', $result->items[2]->line?->text);
    }

    public function testItemsMarkedWithASmallOAreBullets(): void
    {
        // 26.5406.01
        $result = $this->detect([
            $this->at('Ständige Sachkommissionen sind:', 900.0, 106.0),
            LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['[... bisherige Buchstaben a–g]', 159.0, 341.0]], 917.0),
            LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['h) die Informatikkommission (IK).', 159.0, 360.0]], 940.0),
        ]);

        self::assertSame([
            'Ständige Sachkommissionen sind:',
            '1 • [... bisherige Buchstaben a–g]',
            '1 • h) die Informatikkommission (IK).',
        ], $this->describe($result));
    }

    public function testListsTheSmallOOfEveryBulletOnItsPage(): void
    {
        $result = $this->detectPages([
            [$this->at('Seite eins.', 900.0, 106.0)],
            [
                $this->at('Ständige Sachkommissionen sind:', 900.0, 106.0),
                LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['[... bisherige Buchstaben a–g]', 159.0, 341.0]], 917.0),
                LayoutBuilder::lineWithRuns([['o', 106.0, 117.0], ['h) die Informatikkommission (IK).', 159.0, 360.0]], 940.0),
                $this->at('– Ein Strich ist ein Zeichen, kein Buchstabe', 970.0, 106.0),
            ],
        ]);

        self::assertSame(
            ['2 bullet-written-as-a-letter o', '2 bullet-written-as-a-letter o'],
            array_map(static fn(RemovedText $text): string => $text->pdfPage . ' ' . $text->reason->value . ' ' . $text->text, $result->removedTexts),
        );
    }

    public function testTheTextBelowTheTitleOfTheLastItemStaysInTheItem(): void
    {
        // 26.5406.01: every item starts with a bold title that ends with a colon; its text follows after a small gap.
        // Below the last item no marker follows, but a colon announces what comes next.
        $result = $this->detect([
            $this->at('Systemgerechte Einordnung und klare Kompetenzordnung:', 775.0, 106.0),
            LayoutBuilder::lineWithRuns([['1.', 106.0, 121.0], ['Wahrung der Oberaufsicht der GPK (§ 69 GO):', 149.0, 449.0]], 795.0),
            $this->at('Die Oberaufsicht über die Staatsverwaltung verbleibt unberührt bei der GPK.', 815.0, 149.0),
            LayoutBuilder::lineWithRuns([['2.', 106.0, 121.0], ['Einbettung in die Kommissionsstruktur (13 Mitglieder):', 149.0, 505.0]], 835.0),
            $this->at('Mit 13 Mitgliedern entspricht die Informatikkommission der gesetzlichen', 855.0, 149.0),
            $this->at('Zusammensetzung der Sachkommissionen.', 870.0, 149.0),
        ]);

        self::assertSame([
            'Systemgerechte Einordnung und klare Kompetenzordnung:',
            '1 1. Wahrung der Oberaufsicht der GPK (§ 69 GO): Die Oberaufsicht über die Staatsverwaltung verbleibt unberührt bei der GPK.',
            '1 2. Einbettung in die Kommissionsstruktur (13 Mitglieder): Mit 13 Mitgliedern entspricht die Informatikkommission der gesetzlichen Zusammensetzung der Sachkommissionen.',
        ], $this->describe($result));
    }

    public function testASignatureASmallGapBelowTheLastBulletIsNotPartOfIt(): void
    {
        // 26.5405.01: lines 15 to 16 apart, the names of the signers 20 below the last item and indented further.
        $result = $this->detect([
            $this->at('Die Unterzeichnenden bitten den Regierungsrat zu prüfen und zu berichten,', 524.0, 106.0),
            LayoutBuilder::lineWithRuns([['-', 106.0, 114.0], ['ob eine Software zur Verfügung gestellt werden kann,', 149.0, 752.0]], 544.0),
            $this->at('um mit internen Fotobeständen Bildfahndung zu betreiben,', 560.0, 149.0),
            LayoutBuilder::lineWithRuns([['-', 106.0, 114.0], ['ob auch interne Bilderdatenbanken verwendet werden können und ob die', 149.0, 774.0]], 580.0),
            $this->at('Bilder der Kantonspolizei auf Anfrage zur Verfügung gestellt werden', 595.0, 149.0),
            LayoutBuilder::line('dürften.', 611.0, left: 149.0, right: 191.0),
            $this->at('Christoph Hochuli, Michael Graber, Anina Ineichen, Bruno Lötscher-Steiger,', 631.0, 191.0),
            $this->at('Iselin, Niggi Daniel Rechsteiner', 646.0, 191.0),
        ]);

        self::assertSame([
            'Die Unterzeichnenden bitten den Regierungsrat zu prüfen und zu berichten,',
            '1 • ob eine Software zur Verfügung gestellt werden kann, um mit internen Fotobeständen Bildfahndung zu betreiben,',
            '1 • ob auch interne Bilderdatenbanken verwendet werden können und ob die Bilder der Kantonspolizei auf Anfrage zur Verfügung gestellt werden dürften.',
            'Christoph Hochuli, Michael Graber, Anina Ineichen, Bruno Lötscher-Steiger,',
            'Iselin, Niggi Daniel Rechsteiner',
        ], $this->describe($result));
    }

    public function testALineBelowAShortLastLineThatEndsASentenceIsNotPartOfTheItem(): void
    {
        // 24.5311.02: the name of the questioner stands right below the last question, without any gap.
        $result = $this->detect([
            $this->at('Die Anfragestellerin dankt für die Beantwortung der folgenden Fragen:', 420.0, 94.0),
            LayoutBuilder::lineWithRuns([['1.', 94.0, 111.0], ['Was wird unternommen, um die Zulieferungen der Geschäfte in die Stadt zu bündeln und', 136.0, 812.0]], 437.0),
            LayoutBuilder::line('damit zu reduzieren?', 454.0, left: 136.0, right: 300.0),
            LayoutBuilder::lineWithRuns([['2.', 94.0, 111.0], ['In welcher der genannten Massnahmen sieht das Amt für Mobilität am meisten Potential,', 136.0, 808.0]], 471.0),
            LayoutBuilder::line('um den Pendelverkehr zu reduzieren?', 488.0, left: 136.0, right: 410.0),
            LayoutBuilder::line('Leoni Bolz»', 505.0, left: 136.0, right: 219.0),
        ]);

        self::assertSame('Leoni Bolz»', $this->describe($result)[3]);
        self::assertStringEndsWith('um den Pendelverkehr zu reduzieren?', $this->describe($result)[2]);
    }

    public function testASecondSentenceBelowAFullLineStaysInTheItem(): void
    {
        $result = $this->detect([
            $this->at('Die Fragen:', 420.0, 94.0),
            LayoutBuilder::lineWithRuns([['1.', 94.0, 111.0], ['Was wird unternommen, um die Zulieferungen der Geschäfte in die Stadt zu bündeln?', 136.0, 800.0]], 437.0),
            LayoutBuilder::line('Und was kostet das?', 454.0, left: 136.0, right: 300.0),
            LayoutBuilder::lineWithRuns([['2.', 94.0, 111.0], ['Eine zweite Frage?', 136.0, 300.0]], 471.0),
        ]);

        self::assertSame('1 1. Was wird unternommen, um die Zulieferungen der Geschäfte in die Stadt zu bündeln? Und was kostet das?', $this->describe($result)[1]);
    }

    /**
     * @param list<LayoutLine> $lines
     */
    private function detect(array $lines): StructureDraft
    {
        return $this->detectPages([$lines]);
    }

    public function testRankingKeepsBulletsOfPagesWithAlternatingMarginsOnOneLevel(): void
    {
        // bs-budget-2027, pages 19 to 21: the bullets stand at 313 on odd pages and at 305 on even ones.
        $pages = [
            [$this->at('Belastungen:', 1000.0, 305.0), $this->at('– Erster Punkt', 1030.0, 313.0), $this->at('– Zweiter Punkt', 1060.0, 313.0)],
            [$this->at('– Dritter Punkt', 120.0, 305.0), $this->at('– Vierter Punkt', 150.0, 305.0)],
            [$this->at('– Fünfter Punkt', 120.0, 313.0)],
        ];

        self::assertSame(['1 • Erster Punkt', '1 • Zweiter Punkt', '1 • Dritter Punkt', '1 • Vierter Punkt', '1 • Fünfter Punkt'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingKeepsRealNestingOnAPageAndAcrossAPageBreak(): void
    {
        $pages = [
            [$this->at('Aufzählung:', 1000.0, 94.0), $this->at('– Oben', 1030.0, 94.0), $this->at('– Unterpunkt', 1060.0, 115.0)],
            [$this->at('– noch ein Unterpunkt', 120.0, 115.0), $this->at('– Oben wieder', 150.0, 94.0), $this->at('– Unter', 180.0, 115.0)],
        ];

        self::assertSame(['1 • Oben', '2 • Unterpunkt', '2 • noch ein Unterpunkt', '1 • Oben wieder', '2 • Unter'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingTakesTheLevelsOfTheMarginOfThePageBeforeWhenTheItemsContinue(): void
    {
        // bl-afp-2027-2030, page 178: the numbers (level 3) go on from the page before, a bullet at the top level follows.
        $pages = [
            [
                $this->at('Strategie:', 1000.0, 88.0), $this->at('– Oben', 1030.0, 88.0), $this->at('– Mitte', 1060.0, 115.0),
                $this->at('1. Erste Zahl', 1090.0, 142.0),
            ],
            [$this->at('2. Zweite Zahl', 120.0, 142.0), $this->at('– Oben wieder', 150.0, 88.0)],
        ];

        self::assertSame(['1 • Oben', '2 • Mitte', '3 1. Erste Zahl', '3 2. Zweite Zahl', '1 • Oben wieder'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingKeepsNumberedRunsOverPagesWithAlternatingMargins(): void
    {
        $pages = [
            [$this->at('Fragen:', 1000.0, 305.0), $this->at('1. Erste Frage?', 1030.0, 313.0)],
            [$this->at('2. Zweite Frage?', 120.0, 305.0)],
        ];

        self::assertSame(['1 1. Erste Frage?', '1 2. Zweite Frage?'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingMatchesAMarginWithinTheToleranceOnly(): void
    {
        $first = [$this->at('Liste:', 1000.0, 100.0), $this->at('– Oben', 1030.0, 100.0), $this->at('– Unten', 1060.0, 120.0)];

        $near = $this->detectPages([$first, [$this->at('– Nah', 120.0, 121.5)]]);
        $far = $this->detectPages([$first, [$this->at('– Fern', 120.0, 122.5)]]);

        self::assertSame(['1 • Oben', '2 • Unten', '2 • Nah'], array_slice($this->describe($near), 1));
        self::assertSame(['1 • Oben', '2 • Unten', '1 • Fern'], array_slice($this->describe($far), 1));
    }

    public function testRankingTakesTheMarginOfAnyEarlierPageNotOnlyTheOneBefore(): void
    {
        $pages = [
            [$this->at('Liste:', 1000.0, 100.0), $this->at('– Oben', 1030.0, 100.0), $this->at('– Unten', 1060.0, 120.0)],
            [$this->at('– Wieder oben', 120.0, 100.0)],
            [$this->at('– Wieder unten', 120.0, 120.0)],
        ];

        self::assertSame(['1 • Oben', '2 • Unten', '1 • Wieder oben', '2 • Wieder unten'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingTakesTheLatestEarlierItemAtTheMargin(): void
    {
        // 99 and 101 are two levels on their pages; 100 on the page after is closer to the later one.
        $pages = [
            [$this->at('Liste:', 1000.0, 99.0), $this->at('– Eins', 1030.0, 99.0), $this->at('– Zwei', 1060.0, 120.0)],
            [$this->at('– Drei', 120.0, 80.0), $this->at('– Vier', 150.0, 101.0)],
            [$this->at('– Fuenf', 120.0, 100.0)],
        ];

        self::assertSame(['1 • Eins', '2 • Zwei', '1 • Drei', '2 • Vier', '2 • Fuenf'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingKeepsItemsOfOneIndentationOnOnePageOnOneLevel(): void
    {
        // On the third page 98.5 matches the item at 99 (level 1) and 100 matches the one at 101 (level 2).
        $pages = [
            [$this->at('Liste:', 1000.0, 99.0), $this->at('– Eins', 1030.0, 99.0), $this->at('– Zwei', 1060.0, 120.0)],
            [$this->at('– Drei', 120.0, 80.0), $this->at('– Vier', 150.0, 101.0)],
            [$this->at('– Fuenf', 120.0, 98.5), $this->at('– Sechs', 150.0, 100.0)],
        ];

        self::assertSame(['1 • Eins', '2 • Zwei', '1 • Drei', '2 • Vier', '1 • Fuenf', '1 • Sechs'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingPlacesItemsWithoutAMatchRelativeToTheMatchedOne(): void
    {
        $pages = [
            [$this->at('Liste:', 1000.0, 88.0), $this->at('– Eins', 1030.0, 88.0), $this->at('– Zwei', 1060.0, 115.0), $this->at('– Drei', 1090.0, 142.0)],
            [$this->at('– Vier', 120.0, 142.0), $this->at('– Fuenf', 150.0, 170.0)],
        ];

        self::assertSame(['1 • Eins', '2 • Zwei', '3 • Drei', '3 • Vier', '4 • Fuenf'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingKeepsTheOffsetOfTheFirstMatchForItemsWithoutOne(): void
    {
        $pages = [
            [
                $this->at('Liste:', 1000.0, 100.0), $this->at('– A', 1030.0, 100.0), $this->at('– B', 1060.0, 120.0),
                $this->at('– C', 1090.0, 140.0), $this->at('– D', 1120.0, 160.0), $this->at('– E', 1150.0, 180.0),
            ],
            [$this->at('– F', 120.0, 120.0), $this->at('– G', 150.0, 150.0), $this->at('– H', 180.0, 180.0)],
        ];

        self::assertSame(
            ['1 • A', '2 • B', '3 • C', '4 • D', '4 • E', '2 • F', '3 • G', '4 • H'],
            array_slice($this->describe($this->detectPages($pages)), 1),
        );
    }

    public function testRankingKeepsTheOrderOfAPageWhenItsMarginIsLeftOfTheOneSeen(): void
    {
        // The match would put the item at 120 on level 1 and the one at 100 on level 0 minus one: the page ranks stay.
        $pages = [
            [$this->at('Liste:', 1000.0, 120.0), $this->at('– Eins', 1030.0, 120.0)],
            [$this->at('– Zwei', 120.0, 100.0), $this->at('– Drei', 150.0, 120.0)],
        ];

        self::assertSame(['1 • Eins', '1 • Zwei', '2 • Drei'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    public function testRankingKeepsADeeperItemDeeperWhenOnlySomeItemsOfAPageMatch(): void
    {
        $pages = [
            [$this->at('Liste:', 1000.0, 100.0), $this->at('– Eins', 1030.0, 100.0), $this->at('– Zwei', 1060.0, 130.0)],
            [$this->at('– Drei', 120.0, 100.0), $this->at('– Vier', 150.0, 115.0), $this->at('– Fuenf', 180.0, 130.0)],
        ];

        self::assertSame(['1 • Eins', '2 • Zwei', '1 • Drei', '2 • Vier', '3 • Fuenf'], array_slice($this->describe($this->detectPages($pages)), 1));
    }

    /**
     * @param list<list<LayoutLine>> $pages
     */
    private function detectPages(array $pages): StructureDraft
    {
        $layout = LayoutBuilder::layout(array_map(static fn(array $lines) => LayoutBuilder::page($lines), $pages));

        return (new ListDetector(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));
    }

    /**
     * An item that begins at the foot of page 1 and goes on on page 3; page 2 holds a stamp only.
     */
    private function layoutOfAnItemOverThreePages(): PdfLayout
    {
        return LayoutBuilder::layout([
            LayoutBuilder::page([
                $this->at('Folgendes gilt:', 1050.0, 94.0),
                $this->at('– Ein Punkt, der unten auf der Seite beginnt und', 1069.0, 94.0),
                $this->at('weitergeht über die', 1088.0, 115.0),
            ]),
            LayoutBuilder::page([]),
            LayoutBuilder::page([
                $this->at('Seitengrenze hinweg.', 120.0, 115.0),
                $this->at('Ein neuer Absatz.', 139.0, 94.0),
            ]),
        ]);
    }

    /**
     * A line as pdftohtml delivers it for a list item: the marker and the text are two runs, the text at a tab stop.
     */
    private function itemAt(string $marker, string $text, float $top): LayoutLine
    {
        return LayoutBuilder::lineWithRuns([[$marker, 149.0, 164.0], [$text, 181.0, 716.0]], $top);
    }

    private function at(string $text, float $top, float $left): LayoutLine
    {
        return LayoutBuilder::line($text, $top, left: $left, right: 813.0);
    }

    /**
     * The lists on the page of a drawn grid whose last row a table stage has made a table of.
     *
     * @return list<string> without the table
     */
    private function describeInAGridReadInPart(StructureDraft $draft): array
    {
        $grid = $draft->drawnGrids[0];
        $bounds = new FlowBounds($grid->rowEdges[count($grid->rowEdges) - 2] + 1.0, $grid->left(), $grid->bottom(), $grid->right());
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('Total'), new TableCell('1')])]), 0, $draft->items[0]->pageHeight, $bounds);

        return array_slice($this->describe(new ListDetector(new LineJoiner())->apply($draft->withItems([...$draft->items, $table]))), 0, -1);
    }

    /**
     * @return list<string> the text of each line, "<level> <marker> <text>" for each list item, the text of other blocks
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(static function (FlowItem $item): string {
            $block = $item->block;

            if ($block?->kind === BlockKind::ListItem) {
                return sprintf('%d %s %s', $block->level, $block->marker, $block->text);
            }

            return $item->line?->text ?? $block?->text ?? '';
        }, $draft->items);
    }
}
