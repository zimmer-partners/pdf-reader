<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\QuoteDetector;
use PdfReader\Structure\StructureDraft;
use PdfReader\Document\TextBlock;
use PHPUnit\Framework\TestCase;
use PdfReader\Tests\Support\MadeUpGrid;

final class QuoteDetectorTest extends TestCase
{
    private const BODY = [
        'Der Regierungsrat verweist auf die Ausführungen im Zwischenbericht und auf die Beantwortung der Anfrage,',
        'die er dem Grossen Rat im vergangenen Jahr vorgelegt hat. Die rechtliche Grundlage ist unverändert.',
    ];

    public function testAQuestionRepeatedInItalicsIsAQuote(): void
    {
        // 22.5123.03: "1." at the left edge, the question in italics at a tab stop and wrapped below it.
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['1.', 94.0, 112.0, false, true], ['Ob auf folgenden Velorouten die Sicherheit durch die Markierung von Randlinien und', 136.0, 808.0, false, true]], 159.0),
            LayoutBuilder::lineWithRuns([['Installation einer Beleuchtung verbessert werden kann:', 136.0, 503.0, false, true]], 178.0),
            ...LayoutBuilder::bodyLines(self::BODY, 216.0),
        ]]);

        self::assertSame([true, true, false, false], $this->quoted($result));
    }

    public function testAnItalicMarkerIsNotNeeded(): void
    {
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['1.', 94.0, 112.0], ['Wie steht die Regierung zu einer Plakette für schadstoffarme Autos, die in die', 136.0, 808.0, false, true]], 159.0),
            LayoutBuilder::lineWithRuns([['Stadt fahren?', 136.0, 240.0, false, true]], 178.0),
            ...LayoutBuilder::bodyLines(self::BODY, 216.0),
        ]]);

        self::assertSame([true, true, false, false], $this->quoted($result));
    }

    public function testItalicsWithoutANumberOrAQuotationMarkAreNoQuote(): void
    {
        // The name of a law (26.5406.01), the formulas and the paragraphs of a draft law are set in italics, too. Their
        // paragraphs start with a raised number without a dot.
        $italic = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 665.0, false, true]], $top);
        $result = $this->detect([[
            $italic('Ausführungsbestimmungen zur Geschäftsordnung des Grossen Rates (AB GO; SG 152.110)', 100.0),
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            $italic('Keine Änderung anderer Erlasse.', 220.0),
            ...LayoutBuilder::bodyLines(self::BODY, 260.0),
            $italic('1 Referendumspflichtige Vorlagen, welche Auswirkungen auf den Klimaschutz haben', 340.0),
            $italic('können, bedürfen einer Klimawirkungsabschätzung, die der Regierungsrat', 359.0),
            $italic('auf dem Verordnungsweg regelt.', 378.0),
        ]]);

        self::assertNotContains(true, $this->quoted($result));
    }

    public function testASingleItalicLineWithANumberIsAQuote(): void
    {
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            LayoutBuilder::lineWithRuns([['2. Kann der Kantonspolizei die Bildfahndung ermöglicht werden?', 94.0, 600.0, false, true]], 220.0),
            ...LayoutBuilder::bodyLines(self::BODY, 260.0),
            LayoutBuilder::lineWithRuns([['5.1 Falls ja, welche messbaren Parameter belegen diese These?', 94.0, 600.0, false, true]], 340.0),
            ...LayoutBuilder::bodyLines(self::BODY, 380.0),
        ]]);

        self::assertSame([false, false, true, false, false, true, false, false], $this->quoted($result));
    }

    public function testItalicsThatStartWithAQuotationMarkAreAQuote(): void
    {
        // 26.5190.01: a report quotes statements in italics between guillemets, as wide as the body text.
        $italic = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 808.0, false, true]], $top);
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 140.0),
            $italic('«Die für einen effizienten Planungs- und Bewilligungsprozess notwendige Verbindlichkeit', 220.0),
            $italic('der Aussagen erlebten wir nicht.»', 239.0),
            ...LayoutBuilder::bodyLines(self::BODY, 280.0),
        ]]);

        self::assertSame([false, false, true, true, false, false], $this->quoted($result));
    }

    public function testAnItalicQuestionGoesOnAtTheTopOfTheNextPage(): void
    {
        $result = $this->detect([
            [
                ...LayoutBuilder::bodyLines(self::BODY, 1000.0),
                LayoutBuilder::lineWithRuns([['3.', 94.0, 112.0, false, true], ['Hat der Regierungsrat das Gutachten zur Stellungnahme erhalten und hat sich das', 136.0, 808.0, false, true]], 1080.0),
            ],
            [
                LayoutBuilder::lineWithRuns([['zwischenzeitlich geändert?', 136.0, 400.0, false, true]], 110.0),
                ...LayoutBuilder::bodyLines(self::BODY, 150.0),
            ],
        ]);

        self::assertSame([false, false, true, true, false, false], $this->quoted($result));
    }

    public function testAnItalicTextInACellOfADrawnGridIsNoQuote(): void
    {
        $lines = [
            LayoutBuilder::lineWithRuns([['1.', 100.0, 112.0, false, true], ['Ob auf folgenden Velorouten', 236.0, 508.0, false, true]], 159.0),
            LayoutBuilder::lineWithRuns([['2.', 100.0, 112.0, false, true], ['Ob die Sicherheit', 236.0, 408.0, false, true]], 199.0),
            ...LayoutBuilder::bodyLines(self::BODY, 256.0),
        ];
        $layout = LayoutBuilder::layout([LayoutBuilder::page($lines)]);
        $detect = static fn(bool $isEnclosed): StructureDraft => new QuoteDetector()->apply(StructureDraft::fromLayout(
            $layout->withDrawnGrids([MadeUpGrid::of([94.0, 200.0, 800.0], [150.0, 190.0, 230.0], $isEnclosed)]),
        ));

        self::assertSame([false, false, false, false], $this->quoted($detect(true)));
        self::assertSame([true, true, false, false], $this->quoted($detect(false)), 'the lines of a grid that is no table are judged as before');
    }

    public function testAWordInItalicsInsideALineMakesNoQuote(): void
    {
        $result = $this->detect([[
            LayoutBuilder::lineWithRuns([['So ist zwischen Diensten zu unterscheiden, die', 94.0, 400.0], ['eigene', 404.0, 450.0, false, true], ['Datenbanken aufbauen, und', 454.0, 808.0]], 100.0),
            LayoutBuilder::lineWithRuns([['solchen, die', 94.0, 187.0], ['primär als internetbasierte', 190.0, 377.0, false, true], ['Suchdienste arbeiten.', 380.0, 720.0]], 119.0),
        ]]);

        self::assertSame([false, false], $this->quoted($result));
    }

    public function testADocumentSetInItalicsThroughoutHasNoQuotes(): void
    {
        $italic = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 808.0, false, true]], $top);
        $result = $this->detect([[
            $italic('1. ' . self::BODY[0], 100.0),
            $italic(self::BODY[1], 119.0),
            $italic(self::BODY[0], 138.0),
            LayoutBuilder::line('Ein Name', 180.0),
        ]]);

        self::assertSame([false, false, false, false], $this->quoted($result));
    }

    public function testTheQuotedTextOfAQuestionBetweenGuillemetsIsAQuote(): void
    {
        // 26.5151.02: the letter repeats the question, indented and smaller, from « to the name of the questioner ».
        // The quote has paragraphs and a list and goes on over the page break.
        $small = static fn(string $text, float $top, float $left = 136.0): LayoutLine => LayoutBuilder::line($text, $top, size: 9.0, left: $left, right: 808.0, height: 14.0);
        $result = $this->detect([
            [
                ...LayoutBuilder::bodyLines(self::BODY, 534.0),
                LayoutBuilder::line('dem Regierungsrat zur Beantwortung überwiesen:', 572.0),
                $small('«Im Rahmen der Demonstration wurden zahlreiche Straftaten begangen. Die Polizei', 610.0),
                $small('nutzt «Griffeye», andere Korps «Better Tool».', 627.0),
                $small('Bei den Auswertungen konnten 101 Personen identifiziert werden.', 653.0),
            ],
            [
                $small('In diesem Zusammenhang bitte ich um die Beantwortung der folgenden Fragen:', 110.0),
                LayoutBuilder::lineWithRuns([['1.', 94.0, 111.0], ['Kann der Kantonspolizei die Bildfahndung ermöglicht werden?', 136.0, 700.0]], 136.0, size: 9.0, height: 14.0),
                $small('Christoph Hochuli»', 170.0, 168.0),
                LayoutBuilder::line('Wir beantworten diese Schriftliche Anfrage wie folgt:', 230.0),
                ...LayoutBuilder::bodyLines(self::BODY, 270.0),
            ],
        ]);

        self::assertSame([false, false, false, true, true, true, true, true, true, false, false, false], $this->quoted($result));
    }

    public function testAQuoteOfTheBodySizeThatIsIndentedCountsAsWell(): void
    {
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            LayoutBuilder::line('«Die Fachstelle stellt den Bezug zum Schulstoff her und', 180.0, left: 136.0),
            LayoutBuilder::line('bettet die Besuche ein.»', 199.0, left: 136.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
        ]]);

        self::assertSame([false, false, true, true, false, false], $this->quoted($result));
    }

    public function testAGuillemetInTheBodyTextStartsNoQuote(): void
    {
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            LayoutBuilder::line('«Basel unterwegs» heisst die Strategie, die der Regierungsrat', 180.0),
            LayoutBuilder::line('im Januar beschlossen hat, zusammen mit dem Aktionsplan «Klima».', 199.0),
        ]]);

        self::assertSame([false, false, false, false], $this->quoted($result));
    }

    public function testAnIndentedLineInsideAListThatStartsWithAGuillemetStartsNoQuote(): void
    {
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            LayoutBuilder::lineWithRuns([['-', 94.0, 102.0], ['Der Kanton hat die Strategie mit dem Namen', 136.0, 808.0]], 160.0),
            LayoutBuilder::line('«Basel unterwegs» beschlossen und setzt sie um.', 179.0, left: 136.0),
            LayoutBuilder::lineWithRuns([['-', 94.0, 102.0], ['Er prüft den Aktionsplan «Klima»', 136.0, 500.0]], 198.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
        ]]);

        self::assertNotContains(true, $this->quoted($result));
    }

    public function testAnIndentedTextThatNeverClosesItsGuillemetIsNoQuote(): void
    {
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            LayoutBuilder::line('«Die Fachstelle stellt den Bezug zum Schulstoff her und', 180.0, left: 136.0),
            LayoutBuilder::line('bettet die Besuche ein.', 199.0, left: 136.0),
            ...LayoutBuilder::bodyLines(self::BODY, 240.0),
        ]]);

        self::assertNotContains(true, $this->quoted($result));
    }

    public function testATextOnAPageWithAnotherMarginStartsNoQuote(): void
    {
        // Mirrored margins: every line of the second page stands right of the body text of the first one.
        $shifted = static fn(string $text, float $top): LayoutLine => LayoutBuilder::line($text, $top, left: 114.0);
        $result = $this->detect([
            [...LayoutBuilder::bodyLines(self::BODY, 100.0), ...LayoutBuilder::bodyLines(self::BODY, 180.0)],
            [
                $shifted('«Basel 2030» ist die Strategie, die der Regierungsrat beschlossen hat. Sie gilt', 100.0),
                $shifted('für alle Departemente und wird jährlich überprüft.', 119.0),
                $shifted('Der Aktionsplan heisst «Klima»', 160.0),
            ],
        ]);

        self::assertNotContains(true, $this->quoted($result));
    }

    public function testATextBelowAHeadingOnAPageInASmallSizeStartsNoQuote(): void
    {
        $small = static fn(string $text, float $top): LayoutLine => LayoutBuilder::line($text, $top, size: 9.0, height: 12.0);
        $heading = FlowItem::ofBlock(TextBlock::heading('Anhang', 1, 'section-anhang'), 1);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([
            LayoutBuilder::page([...LayoutBuilder::bodyLines(self::BODY, 100.0), ...LayoutBuilder::bodyLines(self::BODY, 180.0)]),
            LayoutBuilder::page([$small('«Basel 2030» ist die Strategie des Regierungsrates.', 100.0), $small('Der Aktionsplan heisst «Klima»', 114.0)]),
        ]));
        $items = $draft->items;
        array_splice($items, 4, 0, [$heading]);

        self::assertNotContains(true, $this->quoted((new QuoteDetector())->apply($draft->withItems($items))));
    }

    public function testAnItalicEnumerationOfALawBelowItsItalicLeadInIsNoQuote(): void
    {
        $italic = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 665.0, false, true]], $top);
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            $italic('Der Regierungsrat regelt durch Verordnung:', 180.0),
            $italic('a) die Zuständigkeiten der Departemente;', 220.0),
            $italic('b) die Fristen des Verfahrens.', 239.0),
        ]]);

        self::assertNotContains(true, $this->quoted($result));
    }

    public function testAnItalicSubQuestionWithALetterIsAQuote(): void
    {
        // 26.5225.02: the sub-questions "a.", "b." stand in italics above their answers.
        $italic = static fn(string $text, float $top): LayoutLine => LayoutBuilder::lineWithRuns([[$text, 94.0, 665.0, false, true]], $top);
        $result = $this->detect([[
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            $italic('a. Wer bestimmt in den jeweiligen Modellen die Preise und die Gebühren?', 180.0),
            ...LayoutBuilder::bodyLines(self::BODY, 220.0),
        ]]);

        self::assertSame([false, false, true, false, false], $this->quoted($result));
    }

    public function testBlocksInsideAQuoteStayAsTheyAre(): void
    {
        $heading = FlowItem::ofBlock(TextBlock::heading('Begründung', 2, 'section-begruendung'), 0);
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([
            ...LayoutBuilder::bodyLines(self::BODY, 100.0),
            LayoutBuilder::line('«Die Fachstelle stellt den Bezug zum Schulstoff her.', 180.0, left: 136.0),
            LayoutBuilder::line('Sie bettet die Besuche ein.»', 240.0, left: 136.0),
        ])]));
        $items = $draft->items;
        array_splice($items, 3, 0, [$heading]);

        $result = (new QuoteDetector())->apply($draft->withItems($items));

        self::assertSame([false, false, true, false, true], $this->quoted($result));
        self::assertSame($heading, $result->items[3]);
    }

    public function testAQuoteInItalicsDoesNotContinueOverAnEmptiedScanPage(): void
    {
        $layout = self::layoutOfAQuestionOverThreePages()->withoutTheContentOfPages([2]);

        $result = (new QuoteDetector())->apply(StructureDraft::fromLayout($layout));

        self::assertSame([false, false, true, false, false, false], $this->quoted($result));
    }

    public function testAQuoteInItalicsContinuesOverAnEmptyPageThatIsNoScanPage(): void
    {
        $result = (new QuoteDetector())->apply(StructureDraft::fromLayout(self::layoutOfAQuestionOverThreePages()));

        self::assertSame([false, false, true, true, false, false], $this->quoted($result));
    }

    /**
     * A numbered question in italics at the foot of page 1 that goes on on page 3; page 2 holds a stamp only.
     */
    private static function layoutOfAQuestionOverThreePages(): PdfLayout
    {
        return LayoutBuilder::layout([
            LayoutBuilder::page([
                ...LayoutBuilder::bodyLines(self::BODY, 1000.0),
                LayoutBuilder::lineWithRuns([['1.', 94.0, 112.0], ['Ob auf folgenden Velorouten die Sicherheit durch die Markierung von Randlinien und', 136.0, 808.0, false, true]], 1080.0),
            ]),
            LayoutBuilder::page([]),
            LayoutBuilder::page([
                LayoutBuilder::lineWithRuns([['Installation einer Beleuchtung verbessert werden kann:', 136.0, 503.0, false, true]], 120.0),
                ...LayoutBuilder::bodyLines(self::BODY, 160.0),
            ]),
        ]);
    }

    /**
     * @param list<list<LayoutLine>> $pages
     */
    private function detect(array $pages): StructureDraft
    {
        $layout = LayoutBuilder::layout(array_map(static fn(array $lines) => LayoutBuilder::page($lines), $pages));

        return (new QuoteDetector())->apply(StructureDraft::fromLayout($layout));
    }

    /**
     * @return list<bool>
     */
    private function quoted(StructureDraft $draft): array
    {
        return array_map(static fn(FlowItem $item): bool => $item->quoted, $draft->items);
    }
}
