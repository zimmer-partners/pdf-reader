<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Document\FootnoteMarker;
use PdfReader\Layout\EmphasisPart;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\RunPiece;
use PdfReader\Layout\ColumnAnalysis;
use PdfReader\Layout\FragmentRows;
use PdfReader\Layout\MeasuredRows;
use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PageNumberZone;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\TableBuilder;
use PdfReader\Tests\Support\LayoutFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PopplerXmlLayoutReaderTest extends TestCase
{
    private PopplerXmlLayoutReader $reader;

    protected function setUp(): void
    {
        $this->reader = new PopplerXmlLayoutReader();
    }

    public function testJoinsFragmentsOfOneRowEvenWhenTheirTopsDifferByAFewPixels(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <fontspec id="1" size="17" family="Arial"/>
            <text top="240" left="128" width="21" height="14" font="0">2.2</text>
            <text top="237" left="453" width="354" height="17" font="1">– eine Herausforderung .... 4</text>
            <text top="240" left="170" width="282" height="14" font="0">Sensibilisierung für Katastrophenvorsorge </text>
            <text top="300" left="94" width="100" height="14" font="0">Nächste Zeile</text>
            XML));

        $lines = $layout->pages[0]->lines;

        self::assertCount(2, $lines);
        self::assertSame('2.2 Sensibilisierung für Katastrophenvorsorge – eine Herausforderung .... 4', $lines[0]->text);
        self::assertSame(128.0, $lines[0]->left);
        self::assertSame(807.0, $lines[0]->right);
        self::assertSame('Nächste Zeile', $lines[1]->text);
    }

    public function testReadsTwoTextColumnsOneAfterTheOther(): void
    {
        // 25.1827.01, page 5 (2.1 Die Rosentalanlage): two columns of running text, set at the same heights.
        $fragments = '';
        $leftTexts = ['Die Rosentalanlage liegt im Rosentalquartier, an der', 'Schnittstelle zum Wettsteinquartier. Sie ist eingebettet', 'zwischen Messegebäuden, Blockrandbauten und einer', 'Hauptverkehrsachse. Das Rosentalquartier ist ein', 'fehlen. Im Zuge der Entwicklung des Quartiers von'];
        $rightTexts = ['landwirtschaftlicher Nutzung vor den Toren der Stadt,', 'über die aufkommenden Industrieareale bis hin zur', 'heutigen Messe-, Wohn- und Life-Science-Nutzung blieb', 'die Rosentalanlage ein räumlicher Fixpunkt.', 'Auch die Rosentalanlage selbst hat sich in ihrer Nutzung'];

        foreach ($leftTexts as $index => $text) {
            $top = 450 + 27 * $index;
            $fragments .= '<text top="' . $top . '" left="81" width="520" height="17" font="0">' . $text . '</text>';
            $fragments .= '<text top="' . $top . '" left="687" width="530" height="17" font="0">' . $rightTexts[$index] . '</text>';
        }

        $layout = $this->reader->read($this->xml('<fontspec id="0" size="14" family="Arial"/>' . $fragments));
        $texts = array_map(static fn($line): string => $line->text, $layout->pages[0]->lines);

        self::assertSame(array_merge($leftTexts, $rightTexts), $texts);
    }

    public function testTheColumnsEndWhereALargeGapFollowsTheText(): void
    {
        // The captions of two pictures below the columns are not part of the columns (25.1827.01, page 5).
        $fragments = '';

        for ($index = 0; $index < 5; ++$index) {
            $top = 450 + 27 * $index;
            $fragments .= '<text top="' . $top . '" left="81" width="520" height="17" font="0">Linke Spalte Zeile ' . $index . ' mit Text</text>';
            $fragments .= '<text top="' . $top . '" left="687" width="530" height="17" font="0">Rechte Spalte Zeile ' . $index . ' mit Text</text>';
        }

        $fragments .= '<text top="1100" left="81" width="300" height="12" font="0">Bildunterschrift links des Plans</text>';
        $fragments .= '<text top="1100" left="687" width="300" height="12" font="0">Bildunterschrift rechts des Plans</text>';

        $lines = $this->reader->read($this->xml('<fontspec id="0" size="14" family="Arial"/>' . $fragments))->pages[0]->lines;

        self::assertCount(11, $lines);
        self::assertSame('Rechte Spalte Zeile 4 mit Text', $lines[9]->text);
        self::assertSame('Bildunterschrift links des Plans Bildunterschrift rechts des Plans', $lines[10]->text);
    }

    public function testDropsTextThatLiesOutsideThePage(): void
    {
        // 25.1827.01, page 30: pdftohtml places the rotated street names of a map far outside the page (left 2007, top -26).
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="-26" left="2007" width="12" height="5" font="0">ne</text>
            <text top="300" left="2005" width="12" height="5" font="0">att</text>
            <text top="-40" left="100" width="30" height="5" font="0">mn</text>
            <text top="1400" left="100" width="30" height="5" font="0">ore</text>
            <text top="100" left="94" width="200" height="15" font="0">Text auf der Seite</text>
            <text top="-3" left="94" width="200" height="15" font="0">Kopfzeile am oberen Rand</text>
            XML));

        self::assertSame(['Kopfzeile am oberen Rand', 'Text auf der Seite'], array_map(static fn($line): string => $line->text, $layout->pages[0]->lines));
    }

    public function testDropsTheSideTabThatTheRightEdgeOfThePageCutsOff(): void
    {
        // bs-budget 2027, p265: the tab "GERICHTE" at the right edge starts at 867 on a page 892 wide and ends at 920, and
        // "BVD" at 875; both leaked into the paragraphs and table rows beside them. A long line that merely runs over the
        // edge (bl-afp 2027-2030 p397) starts far from it and is kept.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="767" left="867" width="53" height="10" font="0"><b>GERICHTE</b></text>
            <text top="500" left="875" width="22" height="10" font="0"><b>BVD</b></text>
            <text top="100" left="94" width="200" height="15" font="0">Text auf der Seite</text>
            <text top="300" left="77" width="1077" height="15" font="0">Eine Zeile, die über den rechten Seitenrand hinausläuft</text>
            XML));

        self::assertSame(['Text auf der Seite', 'Eine Zeile, die über den rechten Seitenrand hinausläuft'], array_map(static fn($line): string => $line->text, $layout->pages[0]->lines));
    }

    public function testTwoCaptionsSideBySideAreReadOneAfterTheOther(): void
    {
        // 25.1827.01, page 29: captions of two pictures; both break a word at a line end, the right one before a capital.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="10" family="Arial"/>
            <text top="1131" left="54" width="371" height="13" font="0">Ausschnitt aus dem Freiraumversorgungsmodell der Stadt Basel (öffentliche</text>
            <text top="1131" left="457" width="372" height="13" font="0">Ausschnitt Fokusgebiete Hitzeentwicklung (Quelle: Stadtklimakonzept Basel-</text>
            <text top="1144" left="54" width="387" height="13" font="0">Freiräume) (Stand 2022): Die dunkelroten Bereiche zeigen eine starke Unterver-</text>
            <text top="1144" left="457" width="61" height="13" font="0">Stadt, 2022)</text>
            <text top="1157" left="54" width="38" height="13" font="0">sorgung</text>
            XML));

        self::assertSame(
            [
                'Ausschnitt aus dem Freiraumversorgungsmodell der Stadt Basel (öffentliche',
                'Freiräume) (Stand 2022): Die dunkelroten Bereiche zeigen eine starke Unterver-',
                'sorgung',
                'Ausschnitt Fokusgebiete Hitzeentwicklung (Quelle: Stadtklimakonzept Basel-',
                'Stadt, 2022)',
            ],
            array_map(static fn($line): string => $line->text, $layout->pages[0]->lines),
        );
    }

    public function testDropsRotatedTextThatPdftohtmlSqueezesIntoANarrowColumn(): void
    {
        // 25.1827.01, page 30: the street names at the edge of a map arrive as letters one pixel wide and four high.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="212" left="856" width="1" height="4" font="0">ne</text>
            <text top="216" left="855" width="1" height="4" font="0">tt</text>
            <text top="235" left="851" width="0" height="4" font="0">c</text>
            <text top="300" left="94" width="9" height="15" font="0">I</text>
            <text top="300" left="120" width="120" height="15" font="0">Text auf der Seite</text>
            XML));

        self::assertSame(['I Text auf der Seite'], array_map(static fn($line): string => $line->text, $layout->pages[0]->lines));
    }

    public function testDropsTextTooSmallToBeRead(): void
    {
        // 25.1827.01, page 30: the labels of a map are 4 pixels high (a footnote marker is 6 or more).
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="500" left="200" width="60" height="4" font="0">Markgräflerstr</text>
            <text top="500" left="300" width="40" height="5" font="0">Erlenstr</text>
            <text top="300" left="94" width="120" height="15" font="0">Text auf der Seite</text>
            XML));

        self::assertSame(['Text auf der Seite'], array_map(static fn($line): string => $line->text, $layout->pages[0]->lines));
    }

    public function testKeepsTheColumnsOfATableInOneRow(): void
    {
        // A number column is not a text column: the rows stay whole so that the table detection can read them.
        $fragments = '';

        foreach (['Personalkosten', 'Sachkosten', 'Investitionen', 'Beiträge', 'Übrige Kosten'] as $index => $label) {
            $top = 450 + 27 * $index;
            $fragments .= '<text top="' . $top . '" left="81" width="200" height="17" font="0">' . $label . '</text>';
            $fragments .= '<text top="' . $top . '" left="687" width="60" height="17" font="0">1’000.-</text>';
        }

        $layout = $this->reader->read($this->xml('<fontspec id="0" size="14" family="Arial"/>' . $fragments));

        self::assertCount(5, $layout->pages[0]->lines);
        self::assertSame('Personalkosten 1’000.-', $layout->pages[0]->lines[0]->text);
    }

    public function testASingleRowWithTwoGroupsOfTextIsNotSplit(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="450" left="81" width="520" height="17" font="0">Linker Text mit genug Breite für eine Spalte</text>
            <text top="450" left="687" width="530" height="17" font="0">Rechter Text mit genug Breite für eine Spalte</text>
            XML));

        self::assertCount(1, $layout->pages[0]->lines);
    }

    /**
     * 26.0720.01 (bvb-gb), page 9: a double-page spread has text side by side by its nature; its drawing is not read.
     */
    public function testAsksForNoRulesOfADoublePageSpread(): void
    {
        $asked = [];
        $this->reader->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-26.0720.01-bvb-gb-p1-p3-p9.xml'), static function (array $pageIndexes) use (&$asked): array {
            array_push($asked, ...$pageIndexes);

            return [];
        });

        self::assertNotContains(2, $asked);
    }

    public function testGluesFragmentsThatTouchAndHaveNoSpace(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="12" family="Arial"/>
            <text top="100" left="94" width="50" height="15" font="0">Studien</text>
            <text top="100" left="144" width="40" height="15" font="0">gang</text>
            <text top="100" left="186" width="60" height="15" font="0">liegen</text>
            XML));

        self::assertSame('Studiengang liegen', $layout->pages[0]->lines[0]->text);
    }

    public function testATextWrittenTwiceCharacterByCharacterIsReadOnce(): void
    {
        // bl-afp 2027-2030, page 435: a bold look made by writing every character twice, cut into overlapping pieces.
        $layout = $this->reader->read($this->landscapeXml(<<<'XML'
            <fontspec id="112" size="12" family="Arial"/>
            <text top="807" left="792" width="421" height="15" font="112">  228800..8877   332222..6688   335533..5599</text>
            <text top="806" left="82" width="16" height="15" font="112">ZZw</text>
            <text top="806" left="89" width="66" height="15" font="112">wiisscchheennssuum</text>
            <text top="806" left="145" width="21" height="15" font="112">mm</text>
            <text top="806" left="155" width="17" height="15" font="112">mee</text>
            <text top="315" left="82" width="8" height="15" font="112">B</text>
            <text top="315" left="82" width="118" height="15" font="112">Beesscchhlloosssseennee  PPrroojjeekkttee</text>
            XML));

        $texts = array_map(static fn(LayoutLine $line): string => $line->text, $layout->pages[0]->lines);

        self::assertSame(['Beschlossene Projekte', 'Zwischensumme 280.87 322.68 353.59'], $texts);
    }

    public function testRepeatedCharactersThatAreNoDoubledTextStayAsTheyAre(): void
    {
        $layout = $this->reader->read($this->landscapeXml(<<<'XML'
            <fontspec id="112" size="12" family="Arial"/>
            <text top="807" left="82" width="200" height="15" font="112">........................</text>
            <text top="827" left="82" width="100" height="15" font="112">1100 2200 3300</text>
            <text top="847" left="82" width="100" height="15" font="112">Aabbaa</text>
            XML));

        $texts = array_map(static fn(LayoutLine $line): string => $line->text, $layout->pages[0]->lines);

        self::assertSame(['........................', '1100 2200 3300', 'Aabbaa'], $texts);
    }

    public function testARaisedNumberInAColumnHeaderOfSeveralLinesIsAFootnoteMarkerOfTheWordBeforeIt(): void
    {
        // bl-afp 2027-2030, page 403: the header cell "Eigen- kapital 1 (in Mio.)" of three lines; the first line of
        // the row is higher than the marker, so the marker is raised only beside the word before it.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="100" size="12" family="Arial"/>
            <fontspec id="101" size="10" family="Arial"/>
            <fontspec id="102" size="8" family="Arial"/>
            <text top="91" left="367" width="28" height="14" font="100"><b>R2025</b></text>
            <text top="111" left="311" width="27" height="12" font="101"><b>Eigen-</b></text>
            <text top="121" left="307" width="32" height="12" font="101"><b>kapital </b></text>
            <text top="120" left="338" width="5" height="9" font="102"><b>1 </b></text>
            <text top="132" left="306" width="35" height="12" font="101"><b>(in Mio.)</b></text>
            <text top="111" left="428" width="22" height="12" font="101"><b>Rest-</b></text>
            <text top="121" left="416" width="43" height="12" font="101"><b>buchwert  </b></text>
            <text top="120" left="459" width="5" height="9" font="102"><b>2 </b></text>
            <text top="132" left="421" width="35" height="12" font="101"><b>(in Mio.)</b></text>
            XML));

        $texts = array_map(static fn(LayoutLine $line): string => $line->text, $layout->pages[0]->lines);

        self::assertContains('kapital' . FootnoteMarker::encode(1) . ' buchwert' . FootnoteMarker::encode(2), $texts);
    }

    public function testWritesARaisedSmallNumberAsAFootnoteMarker(): void
    {
        // 25.0711.01, page 4: the marker is lower than the text and its middle lies above the middle of the row.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="6" size="17" family="Arial"/>
            <fontspec id="14" size="10" family="Arial"/>
            <text top="923" left="94" width="263" height="15" font="6">Gemäss wissenschaftlichen Studien</text>
            <text top="921" left="357" width="6" height="10" font="14">1</text>
            <text top="923" left="363" width="445" height="15" font="6"> liegen die Herausforderungen</text>
            XML));

        $line = $layout->pages[0]->lines[0];
        self::assertSame('Gemäss wissenschaftlichen Studien' . FootnoteMarker::encode(1) . ' liegen die Herausforderungen', $line->text);
        self::assertSame(17.0, $line->fontSize, 'the marker does not count for the style of the line');
    }

    public function testAMarkerEightPixelsHighNextToTenPixelTextIsAFootnoteMarker(): void
    {
        // bs-budget 2027, page 120: the label is 10 pixels high, its marker 8 and raised by 2; also behind a dash.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="242" left="77" width="292" height="10" font="5">Projekte in Vorprojektierung Phase «design»</text>
            <text top="240" left="369" width="4" height="8" font="6">1</text>
            <text top="242" left="390" width="21" height="10" font="5">Anz.</text>
            <text top="242" left="804" width="4" height="10" font="5">-</text>
            <text top="240" left="808" width="4" height="8" font="6">2</text>
            XML));

        $runs = $layout->pages[0]->lines[0]->runs;
        self::assertSame('Projekte in Vorprojektierung Phase «design»' . FootnoteMarker::encode(1), $runs[0]->text);
        self::assertSame('-' . FootnoteMarker::encode(2), $runs[2]->text);
    }

    #[DataProvider('rowsWithARaisedListOfNumbers')]
    public function testARaisedListOfNumbersIsTheMarkerOfSeveralNotes(string $label, string $raised, string $expected): void
    {
        // bs-budget 2027, pages 50, 63 and 235: one raised fragment "2, 3" behind the label.
        $layout = $this->reader->read($this->xml(<<<XML
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="260" left="77" width="212" height="10" font="5">{$label}</text>
            <text top="258" left="289" width="12" height="8" font="6">{$raised}</text>
            <text top="260" left="390" width="21" height="10" font="5">Anz.</text>
            XML));

        self::assertSame($expected, $layout->pages[0]->lines[0]->runs[0]->text);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function rowsWithARaisedListOfNumbers(): iterable
    {
        $marker = static fn(int ...$numbers): string => implode(', ', array_map(FootnoteMarker::encode(...), $numbers));

        yield 'two notes' => ['Klimawirkungsabschätzungen', '2, 3', 'Klimawirkungsabschätzungen' . $marker(2, 3)];
        yield 'notes 3 and 4' => ['Statistik', '3, 4', 'Statistik' . $marker(3, 4)];
        yield 'notes 1 and 3' => ['Anklageschriften', '1, 3', 'Anklageschriften' . $marker(1, 3)];
        yield 'notes 1 and 4' => ['Staatsanwälten', '1, 4', 'Staatsanwälten' . $marker(1, 4)];
        // Made up: the corpora hold no list of three, it pins the limit of three notes.
        yield 'three notes' => ['Gebäude', '1, 2, 3', 'Gebäude' . $marker(1, 2, 3)];
    }

    #[DataProvider('raisedTextsThatAreNoListOfMarkers')]
    public function testARaisedTextThatIsNoListOfNumbersStaysText(string $raised): void
    {
        $layout = $this->reader->read($this->xml(<<<XML
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="260" left="77" width="212" height="10" font="5">Wert</text>
            <text top="258" left="289" width="12" height="8" font="6">{$raised}</text>
            XML));

        self::assertStringNotContainsString(FootnoteMarker::START, $layout->pages[0]->lines[0]->text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function raisedTextsThatAreNoListOfMarkers(): iterable
    {
        // Most of these were refused by the single-number pattern, too: they only pin that the list rule does not widen
        // it. Only "descending" and "four numbers" are cases that the list rule itself has to refuse.
        yield 'years' => ['2025, 2026'];
        yield 'project and stage' => ['93, 3. Etappe'];
        yield 'page' => ['1/10'];
        yield 'budget code' => ['27/26'];
        yield 'quarters' => ['2/3'];
        yield 'descending' => ['4, 3'];
        yield 'four numbers, one more than the limit' => ['1, 2, 3, 4'];
    }

    public function testAListOfNumbersSetInTheSizeOfTheTextStaysText(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <text top="260" left="77" width="100" height="10" font="5">Realisierung AV</text>
            <text top="260" left="177" width="30" height="10" font="5">93, 3</text>
            XML));

        self::assertStringNotContainsString(FootnoteMarker::START, $layout->pages[0]->lines[0]->text);
    }

    public function testWritesTheNumberInFrontOfAFootnoteAsAMarker(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="14" size="10" family="Arial"/>
            <fontspec id="15" size="7" family="Arial"/>
            <text top="1137" left="94" width="4" height="6" font="15">1</text>
            <text top="1137" left="98" width="710" height="10" font="14"> Marti, M. (2020): Understanding earthquake communication</text>
            XML));

        self::assertSame(FootnoteMarker::encode(1) . ' Marti, M. (2020): Understanding earthquake communication', $layout->pages[0]->lines[0]->text);
    }

    public function testGluesAMarkerToTheWordEvenAcrossAGap(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="17" family="Arial"/>
            <fontspec id="1" size="10" family="Arial"/>
            <text top="100" left="94" width="60" height="15" font="0">Studien </text>
            <text top="98" left="160" width="6" height="9" font="1">12</text>
            <text top="100" left="170" width="60" height="15" font="0">zeigen</text>
            XML));

        self::assertSame('Studien' . FootnoteMarker::encode(12) . ' zeigen', $layout->pages[0]->lines[0]->text);
    }

    public function testARaisedTwoBehindAUnitSymbolIsAnExponentNoMarker(): void
    {
        // bs-budget 2027, page 296 ("Flächeneffizienz: m" + raised 2 + "pro Arbeitsplatz"): geometry equals a marker's.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="656" left="77" width="91" height="10" font="5">Flächeneffizienz: m</text>
            <text top="654" left="168" width="4" height="8" font="6">2</text>
            <text top="656" left="175" width="75" height="10" font="5">pro Arbeitsplatz</text>
            XML));

        self::assertStringNotContainsString(FootnoteMarker::START, $layout->pages[0]->lines[0]->text);
        self::assertSame('Flächeneffizienz: m2 pro Arbeitsplatz', $layout->pages[0]->lines[0]->text);
    }

    public function testARaisedTwoBehindAFigureWithAUnitSymbolIsAnExponent(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="656" left="77" width="91" height="10" font="5">Fläche 1'200m</text>
            <text top="654" left="168" width="4" height="8" font="6">2</text>
            <text top="656" left="175" width="75" height="10" font="5">pro Platz</text>
            XML));

        self::assertSame("Fläche 1'200m2 pro Platz", $layout->pages[0]->lines[0]->text);
    }

    public function testARaisedNumberBehindProgrammIsStillAMarker(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="656" left="77" width="91" height="10" font="5">Das Programm</text>
            <text top="654" left="168" width="4" height="8" font="6">2</text>
            XML));

        self::assertSame('Das Programm' . FootnoteMarker::encode(2), $layout->pages[0]->lines[0]->text);
    }

    public function testARaisedNumberBehindAWordThatEndsInTheLetterMIsStillAMarker(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="5" size="10" family="Arial"/>
            <fontspec id="6" size="8" family="Arial"/>
            <text top="656" left="77" width="91" height="10" font="5">Das Gremium</text>
            <text top="654" left="168" width="4" height="8" font="6">2</text>
            XML));

        self::assertSame('Das Gremium' . FootnoteMarker::encode(2), $layout->pages[0]->lines[0]->text);
    }

    public function testASmallNumberOnTheBaselineStaysText(): void
    {
        // Clearly smaller than its row (10 < 0.8 x 15) but not raised: its middle is below the middle of the row.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="17" family="Arial"/>
            <fontspec id="1" size="10" family="Arial"/>
            <text top="100" left="94" width="60" height="15" font="0">Studien </text>
            <text top="105" left="160" width="6" height="10" font="1">12</text>
            <text top="100" left="170" width="60" height="15" font="0">zeigen</text>
            XML));

        self::assertSame('Studien 12 zeigen', $layout->pages[0]->lines[0]->text);
    }

    public function testANumberOfTheSameSizeStaysText(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="17" family="Arial"/>
            <text top="100" left="94" width="200" height="15" font="0">Die Massnahme startet im Jahr</text>
            <text top="100" left="298" width="40" height="15" font="0">2025</text>
            XML));

        self::assertSame('Die Massnahme startet im Jahr 2025', $layout->pages[0]->lines[0]->text);
    }

    public function testALoweredSmallNumberStaysText(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="17" family="Arial"/>
            <fontspec id="1" size="10" family="Arial"/>
            <text top="100" left="94" width="30" height="15" font="0">CO</text>
            <text top="108" left="124" width="6" height="9" font="1">2</text>
            <text top="100" left="132" width="80" height="15" font="0"> Ausstoss</text>
            XML));

        self::assertSame('CO2 Ausstoss', $layout->pages[0]->lines[0]->text);
    }

    public function testTheNumberOfAHeadingInASlightlySmallerFontStaysText(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <fontspec id="1" size="17" family="Arial"/>
            <text top="240" left="94" width="10" height="14" font="0">3 </text>
            <text top="237" left="128" width="300" height="17" font="1">Finanzielle Auswirkungen</text>
            XML));

        self::assertSame('3 Finanzielle Auswirkungen', $layout->pages[0]->lines[0]->text);
    }
    public function testKeepsThePiecesOfARowAsRunsWithTheirPositions(): void
    {
        // 25.0711.01, page 12: a label of the cost table and its right-aligned amount, the amount a few pixels higher.
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="2" size="14" family="Arial"/>
            <text top="417" left="99" width="4" height="13" font="2"> </text>
            <text top="417" left="207" width="164" height="13" font="2">Übergeordnete Leistungen </text>
            <text top="414" left="763" width="52" height="15" font="2">302’000 </text>
            XML));

        $line = $layout->pages[0]->lines[0];

        self::assertSame('Übergeordnete Leistungen 302’000', $line->text);
        self::assertEquals([
            new LayoutRun('Übergeordnete Leistungen', 207.0, 371.0, fontSize: 14.0, pieces: [new RunPiece('Übergeordnete Leistungen', 207.0, 371.0, 'Übergeordnete Leistungen ')]),
            new LayoutRun('302’000', 763.0, 815.0, fontSize: 14.0, pieces: [new RunPiece('302’000', 763.0, 815.0, '302’000 ')]),
        ], $line->runs);
    }

    public function testARunOfOnePieceWithoutFurtherBlanksKeepsNoPieces(): void
    {
        $layout = $this->reader->read($this->xml('<fontspec id="2" size="14" family="Arial"/><text top="417" left="99" width="60" height="13" font="2">Kosten im Jahr</text>'));

        self::assertSame([], $layout->pages[0]->lines[0]->runs[0]->pieces);
    }

    public function testFragmentsThatTouchFormOneRun(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="2" size="14" family="Arial"/>
            <text top="455" left="207" width="119" height="13" font="2">Systementwicklung </text>
            <text top="455" left="763" width="15" height="13" font="2">11</text>
            <text top="453" left="778" width="37" height="15" font="2">3’000 </text>
            XML));

        $line = $layout->pages[0]->lines[0];

        self::assertSame('Systementwicklung 113’000', $line->text);
        $pieces = [new RunPiece('11', 763.0, 778.0), new RunPiece('3’000', 778.0, 815.0, '3’000 ')];
        self::assertEquals(new LayoutRun('113’000', 763.0, 815.0, fontSize: 14.0, pieces: $pieces), $line->runs[1]);
    }

    public function testARunKnowsTheFontSizeOfMostOfItsCharacters(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="2" size="14" family="Arial"/>
            <fontspec id="3" size="9" family="Arial"/>
            <text top="455" left="207" width="119" height="13" font="2">Systementwicklung </text>
            <text top="455" left="326" width="20" height="9" font="3">mit </text>
            <text top="455" left="763" width="37" height="13" font="3">3’000 </text>
            XML));

        $runs = $layout->pages[0]->lines[0]->runs;

        self::assertSame(14.0, $runs[0]->fontSize);
        self::assertSame(9.0, $runs[1]->fontSize);
    }

    public function testAFootnoteMarkerStaysInTheRunBeforeIt(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="6" size="17" family="Arial"/>
            <fontspec id="14" size="10" family="Arial"/>
            <text top="923" left="94" width="263" height="15" font="6">Gemäss wissenschaftlichen Studien</text>
            <text top="921" left="357" width="6" height="10" font="14">1</text>
            <text top="923" left="363" width="445" height="15" font="6"> liegen die Herausforderungen</text>
            XML));

        $runs = $layout->pages[0]->lines[0]->runs;

        self::assertCount(2, $runs);
        self::assertSame('Gemäss wissenschaftlichen Studien' . FootnoteMarker::encode(1), $runs[0]->text);
        self::assertSame(363.0, $runs[0]->right);
        self::assertSame('liegen die Herausforderungen', $runs[1]->text);
    }

    public function testReadsBoldAndItalicPerRun(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="9" size="14" family="Arial,Bold"/>
            <fontspec id="13" size="14" family="Arial,Italic"/>
            <fontspec id="2" size="14" family="Arial"/>
            <text top="571" left="99" width="94" height="13" font="13"><i>Zwischentotal I </i></text>
            <text top="568" left="752" width="63" height="15" font="13"><i>3’743’000 </i></text>
            <text top="827" left="99" width="120" height="13" font="9"><b>Ausgaben gesamt </b></text>
            <text top="825" left="753" width="62" height="15" font="2">5'811’000 </text>
            XML));

        [$subtotal, $expenses] = $layout->pages[0]->lines;

        self::assertTrue($subtotal->runs[0]->italic);
        self::assertTrue($subtotal->runs[1]->italic);
        self::assertFalse($subtotal->runs[0]->bold);
        self::assertTrue($expenses->runs[0]->bold);
        self::assertFalse($expenses->runs[1]->bold);
        self::assertFalse($expenses->runs[1]->italic);
    }

    public function testDropsFragmentsWithoutVisibleText(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="12" family="Arial"/>
            <text top="61" left="94" width="3" height="11" font="0"> </text>
            <text top="100" left="94" width="50" height="15" font="0">Text</text>
            <text top="120" left="94" width="0" height="1" font="0"><b> </b></text>
            XML));

        self::assertCount(1, $layout->pages[0]->lines);
    }

    public function testTakesSizeFromTheFontspecAndBoldFromTheMarkup(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="11" family="Arial"/>
            <fontspec id="1" size="20" family="Arial,Bold"/>
            <text top="100" left="94" width="100" height="19" font="1"><b>Begehren </b></text>
            <text top="150" left="94" width="100" height="15" font="0">Fliesstext</text>
            XML));

        [$heading, $body] = $layout->pages[0]->lines;

        self::assertSame(20.0, $heading->fontSize);
        self::assertTrue($heading->bold);
        self::assertSame(11.0, $body->fontSize);
        self::assertFalse($body->bold);
    }

    public function testTakesTheStyleOfTheLongestFragmentOfARow(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="11" family="Arial"/>
            <fontspec id="1" size="8" family="Arial"/>
            <text top="100" left="94" width="400" height="15" font="0">Ein langer Satz im Fliesstext</text>
            <text top="100" left="500" width="30" height="10" font="1">Seite</text>
            XML));

        self::assertSame(11.0, $layout->pages[0]->lines[0]->fontSize);
    }

    public function testCollapsesWhitespaceAndReadsEntities(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="12" family="Arial"/>
            <text top="100" left="94" width="400" height="15" font="0">Das  kantonale   Bau- &amp; Planungsgesetz</text>
            XML));

        self::assertSame('Das kantonale Bau- & Planungsgesetz', $layout->pages[0]->lines[0]->text);
    }

    public function testReadsThePageHeightAndTheNestedOutline(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="12" family="Arial"/>
            <text top="100" left="94" width="50" height="15" font="0">Text</text>
            XML, <<<'XML'
            <outline>
            <item page="3">1.  Begehren</item>
            <item page="3">2. Hintergrund</item>
            <outline>
            <item page="3">2.1 Ausgangslage</item>
            <outline>
            <item page="4">2.1.1 Tiefe</item>
            </outline>
            </outline>
            </outline>
            XML));

        self::assertSame(1262.0, $layout->pages[0]->height);
        self::assertSame(892.0, $layout->pages[0]->width);
        // pdftohtml writes pixels at a zoom of 1.5: 892 px are 595 pt, an A4 page of 8.26 by 11.69 inches.
        self::assertEqualsWithDelta(8.26, $layout->pages[0]->size()->widthInches, 0.01);
        self::assertEqualsWithDelta(11.69, $layout->pages[0]->size()->heightInches, 0.01);
        self::assertCount(4, $layout->outline);
        self::assertSame('1. Begehren', $layout->outline[0]->title);
        self::assertSame(1, $layout->outline[0]->depth);
        self::assertSame(2, $layout->outline[2]->depth);
        self::assertSame(3, $layout->outline[3]->depth);
        self::assertSame(4, $layout->outline[3]->page);
    }

    public function testRefusesUnreadableXml(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->reader->read('<pdf2xml><page');
    }

    public function testRefusesXmlOfAnotherKind(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->reader->read('<html><body>hello</body></html>');
    }

    public function testRefusesEmptyInput(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->reader->read('');
    }

    public function testRefusesInputThatIsEmptyAfterCleaning(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->reader->read("\x01\x02");
    }

    public function testRefusesADoctypeWithAnInternalSubset(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        $this->reader->read('<?xml version="1.0"?><!DOCTYPE pdf2xml [<!ENTITY a "aaaa"><!ENTITY b "&a;&a;&a;&a;">]><pdf2xml><page number="1" height="100" width="100"><text top="1" left="1" width="5" height="5" font="0">&b;</text></page></pdf2xml>');
    }

    public function testSkipsOutlineItemsWithoutAPage(): void
    {
        $layout = $this->reader->read($this->xml(
            '<fontspec id="0" size="12" family="Arial"/><text top="100" left="94" width="50" height="15" font="0">Text</text>',
            '<outline><item>No target</item><item page="2">With target</item></outline>',
        ));

        self::assertCount(1, $layout->outline);
        self::assertSame('With target', $layout->outline[0]->title);
    }

    public function testHandsOutTheFragmentsOfEachPageBeforeAnyLineIsBuilt(): void
    {
        $fragmentPages = $this->reader->readFragments($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="300" left="94" width="100" height="14" font="0">Zweite Zeile</text>
            <text top="240" left="128" width="21" height="14" font="0">2.2</text>
            <text top="240" left="170" width="282" height="14" font="0">Sensibilisierung</text>
            XML));

        self::assertCount(1, $fragmentPages);
        self::assertSame(892.0, $fragmentPages[0]->width);
        self::assertSame(1262.0, $fragmentPages[0]->height);
        self::assertSame(['Zweite Zeile', '2.2', 'Sensibilisierung'], array_map(static fn($fragment): string => $fragment->text, $fragmentPages[0]->fragments));
        self::assertSame(14.0, $fragmentPages[0]->fragments[0]->fontSize);
    }

    public function testAsksForTheRulesOfThePagesWithCandidateColumns(): void
    {
        $asked = [];

        new PopplerXmlLayoutReader()->read($this->columnFixture('gr-24.1692.01-p17'), function (array $pageIndexes) use (&$asked): array {
            $asked[] = $pageIndexes;

            return [];
        });

        self::assertSame([[0]], $asked);
    }

    /**
     * The column analysis finds no band on these pages (the rows cross its criteria), yet text stands on both sides of a
     * gutter: a drawn rule may separate two columns there.
     */
    #[DataProvider('pagesWithoutABandButWithTextSideBySide')]
    public function testAsksForTheRulesOfAPageWithTextSideBySideButNoBand(string $fixture): void
    {
        $asked = [];

        new PopplerXmlLayoutReader()->read($this->columnFixture($fixture), function (array $pageIndexes) use (&$asked): array {
            $asked[] = $pageIndexes;

            return [];
        });

        self::assertSame([[0]], $asked);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pagesWithoutABandButWithTextSideBySide(): iterable
    {
        yield 'bilingual, German and French' => ['gr-26.0645.01-p47'];
        yield 'framed table of the old and the new law' => ['gr-24.1391.01-p13'];
        yield 'small framed box of a proposal and an amendment' => ['gr-26.0508.02-p6'];
    }

    public function testAsksForTheRulesOfAPageOfAmountsWithoutColumnCandidates(): void
    {
        $asked = [];

        new PopplerXmlLayoutReader()->read($this->columnFixture('bl-afp-2027-2030-p406'), function (array $pageIndexes) use (&$asked): array {
            $asked[] = $pageIndexes;

            return [];
        });

        self::assertSame([[0]], $asked);
    }

    public function testACompleteGridOfAmountsIsOneRegionThatNoOtherRegionSharesARowWith(): void
    {
        $regions = $this->readAmountGridPage()->columnRegions[0];
        $grids = array_values(array_filter($regions, static fn(Region $region): bool => $region->kind === RegionKind::AmountGrid));

        self::assertCount(1, $grids);
        self::assertCount(13, $grids[0]->columns);

        foreach ($regions as $region) {
            if ($region !== $grids[0]) {
                self::assertTrue($region->firstRow + $region->rowCount <= $grids[0]->firstRow || $region->firstRow >= $grids[0]->firstRow + $grids[0]->rowCount);
            }
        }
    }

    public function testTheTitlesOfAGridOfAmountsAreRunsOfTheirCells(): void
    {
        $header = $this->findRunsOfTheLineWith($this->readAmountGridPage(), 'Auftrag');

        self::assertSame(['LRV', 'LRB', 'Auftrag'], array_slice($header, 2, 3));
    }

    public function testTextsOfNeighbouringCellsThatTouchAreTwoRuns(): void
    {
        $touching = str_replace('left="217" width="22"', 'left="217" width="59"', $this->columnFixture('bl-afp-2027-2030-p406'));

        $header = $this->findRunsOfTheLineWith($this->readAmountGridPage($touching), 'Auftrag');

        self::assertSame(['LRV', 'LRB', 'Auftrag'], array_slice($header, 2, 3));
    }

    public function testARaisedNumberAtTheLeftEdgeOfACellOfAGridOfAmountsStartsItsOwnRun(): void
    {
        $xml = str_replace('</page>', '<text top="93" left="143" width="5" height="9" font="2">1</text>'
            . '<text top="93" left="760" width="4" height="9" font="2">2</text></page>', $this->columnFixture('bl-afp-2027-2030-p406'));

        $row = $this->findRunsOfTheLineWith($this->readAmountGridPage($xml), '0.194');

        self::assertSame(['Besondere', '1'], array_slice($row, 0, 2), 'a number at the edge of a column is no marker of the cell before');
        self::assertContains('0.168' . FootnoteMarker::encode(2), $row);
    }

    public function testTheBoxAfterAGridOfAmountsIsNotAskedForAsItsContinuation(): void
    {
        $xml = str_replace('</pdf2xml>', '<page number="407" top="0" left="0" height="892" width="1262">'
            . '<text top="100" left="81" width="90" height="15" font="1">Ein Satz.</text></page></pdf2xml>', $this->columnFixture('bl-afp-2027-2030-p406'));
        $asked = [];

        new PopplerXmlLayoutReader()->read($xml, function (array $pageIndexes) use (&$asked): array {
            $asked[] = $pageIndexes;

            return [0 => $this->amountGridRules()];
        });

        self::assertSame([[0]], $asked);
    }

    public function testATextOfTwoCellsIsCutAtTheGapNearestToTheRuleAmongWordsOfVeryDifferentWidth(): void
    {
        // Page 405 of the same document: "2022-1898 BL digital+ AB 2 ..." is written as one text over two cells.
        $runs = array_merge(...array_map(
            static fn(LayoutLine $line): array => array_map(static fn(LayoutRun $run): string => $run->text, $line->runs),
            $this->readPage405()->pages[0]->lines,
        ));

        self::assertContains('BL digital+ AB 2 2022/529 Intranet', $runs);
        self::assertNotContains('2022-1898 BL', $runs);
    }

    private function readPage405(): PdfLayout
    {
        $rules = new SvgDrawingReader()->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bl-afp-2027-2030-page-405.svg'));

        return new PopplerXmlLayoutReader()->read($this->columnFixture('bl-afp-2027-2030-p405'), fn(): array => [0 => $rules]);
    }

    private function readAmountGridPage(?string $xml = null): PdfLayout
    {
        return new PopplerXmlLayoutReader()->read($xml ?? $this->columnFixture('bl-afp-2027-2030-p406'), fn(): array => [0 => $this->amountGridRules()]);
    }

    private function amountGridRules(): PageRules
    {
        return new SvgDrawingReader()->readRuledLines((string) file_get_contents(__DIR__ . '/../../fixtures/svg/bl-afp-2027-2030-page-406.svg'));
    }

    /**
     * @return list<string> the texts of the runs of the first line that has a run with the text
     */
    private function findRunsOfTheLineWith(PdfLayout $layout, string $text): array
    {
        foreach ($layout->pages[0]->lines as $line) {
            $texts = array_map(static fn(LayoutRun $run): string => $run->text, $line->runs);

            if (array_any($texts, static fn(string $run): bool => str_starts_with($run, $text))) {
                return $texts;
            }
        }

        self::fail('no line with ' . $text);
    }

    public function testAsksForNoRulesForAPageWithoutColumnsAndWithFewAmounts(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/motion-23.5123.01.xml');

        $layout = new PopplerXmlLayoutReader()->read($xml, static fn(): array => throw new \LogicException('not asked'));

        self::assertNull($layout->ruledLinesShortfall);
    }

    public function testKeepsWhyTheRulesCouldNotBeRead(): void
    {
        $layout = new PopplerXmlLayoutReader()->read($this->columnFixture('gr-24.1692.01-p17'), static fn(): RulesShortfall => RulesShortfall::ofThisReading('page 1: too slow'));

        self::assertSame('page 1: too slow', $layout->ruledLinesShortfall?->reason);
    }

    public function testTheLeftColumnOfARecordedPageComesBeforeTheRightColumn(): void
    {
        $xml = $this->columnFixture('zp-lebenslauf-p2');

        $lines = array_map(static fn($line): string => $line->text, $this->reader->read($xml)->pages[0]->lines);

        self::assertLessThan(array_search('2003-2006', $lines, true), array_search('2003-2006 Entwickler und Student', $lines, true));
    }

    public function testANumberAtTheEdgeOfATextCellColumnIsNoFootnoteMarkerOfTheCellBeforeIt(): void
    {
        // Synopsis 23.5237.03, page 36: the paragraph number "1" of the right column is raised and lies 11 pixels right of the
        // end of the full line of the middle column; it is the start of a cell, not the marker of the word before it.
        $lines = new PopplerXmlLayoutReader()->read($this->columnFixture('gr-23.5237.03-synopse-p36'))->pages[0]->lines;
        $firstRow = array_values(array_filter($lines, static fn($line): bool => abs($line->top - 172.0) < 1.0))[0];

        self::assertSame(['1', 'Der Kanton kann auf der Grundlage des massgebenden', '1', 'Der Kanton kann auf der Grundlage des massgebenden'], array_map(static fn($run): string => $run->text, $firstRow->runs));
        self::assertSame([true, false, true, false], array_map(static fn(LayoutRun $run): bool => $run->beginsWithARaisedNumber(), $firstRow->runs));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function tablePagesWithGuttersBetweenTheirColumns(): iterable
    {
        yield 'budget Basel-Stadt p. 103 (footnote references in the margin)' => ['bs-budget-2027-p103'];
        yield 'Aufgaben- und Finanzplan Basel-Landschaft p. 154' => ['bl-afp-2027-2030-p154'];
        yield 'Finanzkommission p. 7 (cells at the right edge stay)' => ['bs-fkom-budget-2027-p7'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('tablePagesWithGuttersBetweenTheirColumns')]
    public function testTheRowsOfATablePageStayWhole(string $name): void
    {
        $xml = $this->columnFixture($name);
        $rows = FragmentRows::of($this->reader->readFragments($xml)[0]->fragments);

        $lines = $this->reader->read($xml)->pages[0]->lines;

        self::assertCount(count($rows), $lines, 'no piece leaves its row');
    }

    public function testTheFootnoteReferencesInTheMarginOfATableStayInTheirRows(): void
    {
        $lines = array_map(static fn($line): string => $line->text, new PopplerXmlLayoutReader()->read($this->columnFixture('bs-budget-2027-p103'))->pages[0]->lines);

        self::assertContains('333 Abschreibung Kleininvestitionen -389.9 -371.7 -506.2 -134.6 -36.2% -116.3 -29.8% 1', $lines);
        self::assertContains('40 Fiskalertrag 15’769.2 16’000.0 16’000.0 0.0 0.0% 230.8 1.5%', $lines);
        self::assertEmpty(preg_grep('/^[\d ]+$/', $lines), 'no reference stands alone');
        self::assertEmpty(preg_grep('/BVD/', $lines), 'the tab of the department is no text of the page');
    }

    public function testTheCellsAtTheRightEdgeOfATableStayInTheirRows(): void
    {
        $lines = array_map(static fn($line): string => $line->text, new PopplerXmlLayoutReader()->read($this->columnFixture('bs-fkom-budget-2027-p7'))->pages[0]->lines);

        self::assertCount(1, array_filter($lines, static fn(string $line): bool => str_contains($line, '<-100.0%') && strlen($line) > strlen('<-100.0%') + 5));
        self::assertCount(1, array_filter($lines, static fn(string $line): bool => str_contains($line, '0.2 PP') && strlen($line) > strlen('0.2 PP') + 5));
    }

    public function testTheConventionsOfTheProfileDecideWhatAnAmountIs(): void
    {
        $xml = $this->columnFixture('bs-budget-2027-p337');
        $kindsOf = static fn(PopplerXmlLayoutReader $reader): array => array_map(static fn($region): RegionKind => $region->kind, $reader->read($xml)->columnRegions[0]);

        $standard = $kindsOf(new PopplerXmlLayoutReader());
        $commaOnly = $kindsOf(new PopplerXmlLayoutReader(new Conventions(thousandsSeparators: [','])));

        self::assertSame($standard, $kindsOf(new PopplerXmlLayoutReader(new Conventions())));
        self::assertContains(RegionKind::Table, $standard);
        self::assertNotContains(RegionKind::Table, $commaOnly, 'without the apostrophe as a separator a table of the page is no table of amounts any more');
    }

    public function testTheLeftPageOfASpreadIsReadBeforeTheRightPage(): void
    {
        $page = LayoutFixture::page('gr-26.0720.01-bvb-gb-p10');
        $regions = new ColumnAnalysis()->analyse([new PageFragments(892.0, 1262.0, []), $page])[1];

        $rows = MeasuredRows::of($page, $regions);

        $centers = array_map(static fn(array $row): float => ($row[0]->left + $row[0]->right) / 2, $rows);
        $firstRightRow = array_search(true, array_map(static fn(float $center): bool => $center > $page->width / 2, $centers), true);

        self::assertIsInt($firstRightRow);
        self::assertGreaterThan(0, $firstRightRow);
        self::assertSame(count($page->fragments), count(array_merge(...$rows)));

        foreach ($centers as $index => $center) {
            self::assertSame($index >= $firstRightRow, $center > $page->width / 2, 'row ' . $index);
        }
    }

    public function testReadsATextThatIsDrawnTwiceInOnePlaceOnce(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="100" left="50" width="90" height="16" font="0">Erfolgsrechnung</text>
            <text top="101" left="50" width="90" height="16" font="0">Erfolgsrechnung</text>
            XML));

        self::assertCount(1, $layout->pages[0]->lines);
        self::assertSame('Erfolgsrechnung', $layout->pages[0]->lines[0]->text);
    }

    public function testKeepsATextThatStandsTwiceInDifferentPlaces(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="100" left="50" width="30" height="16" font="0">76.0</text>
            <text top="100" left="200" width="30" height="16" font="0">76.0</text>
            <text top="103" left="300" width="6" height="16" font="0">1</text>
            <text top="100" left="300" width="6" height="16" font="0">1</text>
            XML));

        $text = implode(' ', array_map(static fn($line): string => $line->text, $layout->pages[0]->lines));

        self::assertSame(2, substr_count($text, '76.0'));
        self::assertSame(2, substr_count($text, '1'));
    }

    public function testReadsTheSecondLayerOfTheBudgetOfZurichOnce(): void
    {
        $lines = array_map(static fn($line): string => $line->text, $this->reader->read($this->columnFixture('zh-budgetentwurf-2027-p1'))->pages[0]->lines);

        self::assertContains('Erfolgsrechnung', $lines);
        self::assertContains('Kennzahlen', $lines);
        self::assertContains('Zürich, 26. August 2026', $lines);
    }

    public function testTellsApartCellsThatPdftohtmlJoinedWithSpaces(): void
    {
        $line = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="100" left="100" width="320" height="16" font="0">20 300 679 847  19 613 457 323</text>
            XML))->pages[0]->lines[0];

        self::assertSame(['20 300 679 847', '19 613 457 323'], array_map(static fn(LayoutRun $run): string => $run->text, $line->runs));
        self::assertSame(100.0, $line->runs[0]->left);
        self::assertSame(420.0, $line->runs[1]->right);
        self::assertGreaterThan($line->runs[0]->right + 4.0, $line->runs[1]->left);
    }

    /** @return iterable<string, array{string}> */
    public static function textsWithTwoSpacesThatAreNoCells(): iterable
    {
        yield 'two spaces after a full stop' => ['Das war 2025.  Danach kam mehr.'];
        yield 'justified line with a range of years (23.0719.01)' => ['Der Legislaturplan des Regierungsrats 2021  - 2025 beschreibt drei '];
        yield 'footnote with its number (26.0720.01)' => ['1  2022 wurde ein langjähriger Mietvertrag'];
        yield 'account number (26.0645.01)' => ['DE02  6005  0101  7495  5301  02,  BIC '];
    }

    #[DataProvider('textsWithTwoSpacesThatAreNoCells')]
    public function testKeepsATextWithTwoSpacesThatIsNotOnlyNumbersWhole(string $text): void
    {
        $line = $this->reader->read($this->xml('<fontspec id="0" size="14" family="Arial"/><text top="100" left="100" width="500" height="16" font="0">' . $text . '</text>'))->pages[0]->lines[0];

        self::assertCount(1, $line->runs);
    }

    public function testTheCellsOfAFusedFragmentStandInTheColumnsOfTheBudgetOfZurich(): void
    {
        $lines = $this->reader->read($this->columnFixture('zh-budgetentwurf-2027-p1'))->pages[0]->lines;
        $line = array_values(array_filter($lines, static fn($line): bool => str_starts_with($line->text, 'Total Ertrag')))[0];
        $texts = array_map(static fn(LayoutRun $run): string => $run->text, $line->runs);

        self::assertSame(['Total Ertrag', '20 880 671 347', '20 056 581 930', '20 982 944 746', '926 362 816', '4.6'], $texts);

        // The right edges of the columns R25, B26 and P27, taken from rows whose cells pdftohtml kept apart.
        foreach ([1 => 503.0, 2 => 615.0, 3 => 726.0] as $index => $right) {
            self::assertEqualsWithDelta($right, $line->runs[$index]->right, 5.0);
        }
    }

    /**
     * Positions of the investment programme of bl-afp-2027-2030 (pdftohtml 26.10): for each row the right edges of the
     * columns are those of the numbers that pdftohtml kept apart in other rows of the page. A cell lines up with its
     * column when it ends no further from it than the table builder allows.
     *
     * @return iterable<string, array{string, list<float>}>
     */
    public static function rowsWithFusedCellsThatStandFurtherApartThanTheirSpaces(): iterable
    {
        yield 'bl-afp-2027-2030 page 426, Instandsetzung Gebäude 2025-2028' => [<<<'XML'
            <fontspec id="109" size="11" family="Univers"/>
            <text top="221" left="1054" width="159" height="14" font="109"> 15.00  15.00  15.00  15.00</text>
            <text top="221" left="798" width="31" height="14" font="109"> 25.00</text>
            <text top="221" left="883" width="159" height="14" font="109"> 20.00  20.00  20.00  20.00</text>
            <text top="221" left="841" width="31" height="14" font="109"> 25.00</text>
            <text top="221" left="761" width="25" height="14" font="109"> 0.70</text>
            XML, [786.0, 829.0, 872.0, 915.0, 957.0, 1000.0, 1042.0, 1085.0, 1127.0, 1170.0, 1213.0]];

        yield 'bl-afp-2027-2030 page 426, the bold total row' => [<<<'XML'
            <fontspec id="108" size="11" family="Univers"/>
            <text top="771" left="1048" width="165" height="15" font="108"><b> 170.94  127.15  64.85  52.28</b></text>
            <text top="771" left="793" width="37" height="15" font="108"><b> 210.66</b></text>
            <text top="771" left="878" width="165" height="15" font="108"><b> 170.34  185.91  181.10  180.06</b></text>
            <text top="771" left="836" width="37" height="15" font="108"><b> 208.10</b></text>
            XML, [830.0, 873.0, 915.0, 958.0, 1000.0, 1043.0, 1085.0, 1128.0, 1170.0, 1213.0]];

        yield 'bl-afp-2027-2030 page 431, Zubringer Bachgraben' => [<<<'XML'
            <fontspec id="109" size="11" family="Univers"/>
            <text top="231" left="1054" width="116" height="14" font="109"> 63.50  63.50  44.00</text>
            <text top="231" left="1188" width="25" height="14" font="109"> 7.50</text>
            <text top="231" left="932" width="25" height="14" font="109"> 3.00</text>
            <text top="231" left="975" width="68" height="14" font="109"> 3.00  48.50</text>
            <text top="231" left="761" width="25" height="14" font="109"> 0.70</text>
            XML, [786.0, 957.0, 1000.0, 1042.0, 1085.0, 1127.0, 1170.0, 1213.0]];
    }

    /** @param list<float> $columnRightEdges */
    #[DataProvider('rowsWithFusedCellsThatStandFurtherApartThanTheirSpaces')]
    public function testEndsFusedCellsWhereTheirColumnsEnd(string $pageContent, array $columnRightEdges): void
    {
        $line = $this->reader->read($this->landscapeXml($pageContent))->pages[0]->lines[0];

        self::assertCount(count($columnRightEdges), $line->runs);
        foreach ($columnRightEdges as $index => $right) {
            self::assertEqualsWithDelta($right, $line->runs[$index]->right, TableBuilder::ANCHOR_TOLERANCE);
        }
    }

    /**
     * Page 7 of 26.5145.02 of the corpus of bs-docs: pdftohtml writes a wider gap as more spaces. The columns are
     * those of the years above the totals.
     */
    public function testSharesTheWidthOfTheGapsByTheirSpaces(): void
    {
        $lines = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="18" size="14" family="Arial"/>
            <text top="611" left="341" width="30" height="13" font="18"><b>2025</b></text>
            <text top="611" left="436" width="30" height="13" font="18"><b>2024</b></text>
            <text top="611" left="520" width="30" height="13" font="18"><b>2023</b></text>
            <text top="611" left="603" width="30" height="13" font="18"><b>2022</b></text>
            <text top="611" left="699" width="30" height="13" font="18"><b>2021</b></text>
            <text top="631" left="286" width="447" height="13" font="18"><b>       2'311'383         2'279'927      1'618'250      1'135'929         2'527'828 </b></text>
            <text top="651" left="285" width="447" height="13" font="18"><b>          222'882            126'860           78'824         173'500            221'400 </b></text>
            XML))->pages[0]->lines;

        foreach ([$lines[1], $lines[2]] as $total) {
            self::assertCount(5, $total->runs);
            foreach ([371.0, 466.0, 550.0, 633.0, 729.0] as $index => $right) {
                self::assertEqualsWithDelta($right, $total->runs[$index]->right, TableBuilder::ANCHOR_TOLERANCE);
            }
        }
    }

    private function pagesFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/layout/pages/' . $name . '.xml');
    }

    private function framesFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/layout/frames/' . $name . '.xml');
    }

    public function testFindsThePageNumberingSchemeOfTheDocument(): void
    {
        $xml = $this->framesFixture('efd-oecd-qa-2023-04-p1-p5');

        $pageNumberingScheme = new PopplerXmlLayoutReader()->read($xml)->pageNumberingScheme;

        self::assertNotNull($pageNumberingScheme);
        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(5, $pageNumberingScheme->sections[0]->pageCount);
        self::assertCount(5, $pageNumberingScheme->pages);
    }

    public function testMeasuresTheTextFramesOfTheDocument(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/frames/bs-fkom-budget-2027-p8-p14.xml');

        $textFrames = new PopplerXmlLayoutReader()->read($xml)->textFrames;

        self::assertNotNull($textFrames);
        self::assertTrue($textFrames->hasFrame(1));
        self::assertTrue($textFrames->isInHeaderZone(1, 34.0, 13.0));
    }

    public function testTheLayoutCarriesTheRegionsOfEveryPage(): void
    {
        $xml = $this->columnFixture('gr-23.5237.03-synopse-p11');

        $layout = new PopplerXmlLayoutReader()->read($xml);

        self::assertCount(count($layout->pages), $layout->columnRegions);
        self::assertContains(RegionKind::TextCells, array_map(static fn(Region $region): RegionKind => $region->kind, $layout->columnRegions[0]));
    }

    public function testTheColumnRegionsOfTheLayoutAreExactlyWhatTheColumnAnalysisMeasuresOnTheFragments(): void
    {
        // A page of a spread: its regions name the half they lie in, and the layout carries those of both halves.
        $xml = $this->columnFixture('gr-26.0720.01-bvb-gb-p6');
        $reader = new PopplerXmlLayoutReader();

        $regions = $reader->read($xml)->columnRegions;

        self::assertEquals(new ColumnAnalysis()->analyse($reader->readFragments($xml)), $regions);
        self::assertNotSame([], $regions[0]);
    }

    public function testAPageNumberAtEightPercentOfThePageHeightAboveTheFrameIsFoundByTheReader(): void
    {
        $pageNumberingScheme = new PopplerXmlLayoutReader()->read($this->documentWithANumberAt(100.0, bodyTop: 180.0))->pageNumberingScheme;

        self::assertNotNull($pageNumberingScheme);
        self::assertCount(1, $pageNumberingScheme->sections);
        self::assertSame(PageNumberZone::Header, $pageNumberingScheme->sections[0]->zone);
    }

    public function testABareNumberBetweenTheBodyRowsInsideTheFrameIsNoCandidateForTheReader(): void
    {
        $pageNumberingScheme = new PopplerXmlLayoutReader()->read($this->documentWithANumberAt(220.0, bodyTop: 100.0))->pageNumberingScheme;

        self::assertNotNull($pageNumberingScheme);
        self::assertSame([], $pageNumberingScheme->sections);
    }

    public function testThePageNumberingSchemeUsesTheConventionsOfTheReader(): void
    {
        $xml = $this->framesFixture('bs-fkom-budget-2027-p8-p14');

        $standard = new PopplerXmlLayoutReader()->read($xml)->pageNumberingScheme;
        $english = new PopplerXmlLayoutReader(conventions: new Conventions(pageWord: 'Page'))->read($xml)->pageNumberingScheme;

        self::assertNotNull($standard);
        self::assertNotNull($english);
        self::assertNotSame([], $standard->sections);
        self::assertSame(72, $standard->sections[0]->pageCount);
        self::assertSame([], $english->sections);
    }

    private function columnFixture(string $name): string
    {
        return (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $name . '.xml');
    }

    public function testHandsOutAsManyPagesAsTheRecordedRatschlagHas(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/ratschlag-25.0711.01-pages-1-6.xml');

        self::assertCount(6, $this->reader->readFragments($xml));
        self::assertSame(
            array_map(static fn($page): float => $page->height, $this->reader->read($xml)->pages),
            array_map(static fn($page): float => $page->height, $this->reader->readFragments($xml)),
        );
    }

    public function testReadsTheRecordedMotion(): void
    {
        $layout = $this->reader->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/motion-23.5123.01.xml'));

        self::assertCount(2, $layout->pages);
        self::assertSame([], $layout->outline);
        $firstLine = $layout->pages[0]->lines[0];
        self::assertStringStartsWith('Motion betreffend Schaffung einer Fachstelle «Schule und Kultur» nach', $firstLine->text);
        self::assertStringEndsWith('23.5123.01', $firstLine->text, 'the document number sits on the first title line');
        self::assertSame('dem Vorbild des Kanton Zürichs - aus bestehenden Ressourcen', $layout->pages[0]->lines[1]->text);
    }

    public function testReadsTheRecordedRatschlagWithItsBookmarks(): void
    {
        $layout = $this->reader->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/ratschlag-25.0711.01-pages-1-6.xml'));

        self::assertCount(6, $layout->pages);
        self::assertCount(30, $layout->outline);
        self::assertSame('2.1 Ausgangslage', $layout->outline[2]->title);
        self::assertSame(2, $layout->outline[2]->depth);
        $texts = array_map(static fn($line): string => $line->text, $layout->pages[1]->lines);
        self::assertContains('Inhalt', $texts);
        $tableOfContentsLines = array_values(array_filter($texts, static fn(string $text): bool => str_starts_with($text, '2.2.1 Stellenwert und Ziel der Sensibilisierung')));
        self::assertCount(1, $tableOfContentsLines);
        self::assertMatchesRegularExpression('/\.{4,}\s*4$/', $tableOfContentsLines[0]);
    }

    /**
     * @param string $pageContent the fontspec and text elements of page 1
     */
    /**
     * @return string four pages of ten body rows 40 pixels apart from $bodyTop, each with the number of its page at $numberTop
     */
    private function documentWithANumberAt(float $numberTop, float $bodyTop): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><pdf2xml producer="poppler" version="26.10.0">';

        foreach ([1, 2, 3, 4] as $number) {
            $xml .= '<page number="' . $number . '" position="absolute" top="0" left="0" height="1262" width="892"><fontspec id="0" size="11" family="ArialMT" color="#000000"/>';

            foreach (range(0, 9) as $row) {
                $xml .= '<text top="' . ($bodyTop + 40 * $row) . '" left="106" width="500" height="13" font="0">Fliesstext Zeile ' . $row . ' der Seite ' . chr(64 + $number) . ' </text>';
            }

            $xml .= '<text top="' . $numberTop . '" left="440" width="12" height="13" font="0">' . $number . '</text></page>';
        }

        return $xml . '</pdf2xml>';
    }

    public function testTouchingFragmentsOfAnotherStyleGiveARunWithParts(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="240" left="100" width="60" height="14" font="0"><b>Intranet</b></text>
            <text top="240" left="160" width="20" height="14" font="0">BL</text>
            XML));

        $run = $layout->pages[0]->lines[0]->runs[0];

        self::assertSame('IntranetBL', $run->text);
        self::assertFalse($run->bold);
        self::assertEquals([new EmphasisPart('Intranet', true), new EmphasisPart('BL')], $run->parts);
    }

    public function testFragmentsOfOneStyleGiveARunWithoutParts(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <text top="240" left="100" width="60" height="14" font="0"><b>Intranet</b></text>
            <text top="240" left="160" width="20" height="14" font="0"><b>BL</b></text>
            XML));

        $run = $layout->pages[0]->lines[0]->runs[0];

        self::assertSame('IntranetBL', $run->text);
        self::assertTrue($run->bold);
        self::assertSame([], $run->parts);
    }

    public function testAFootnoteMarkerIsWrittenWithThePartBeforeIt(): void
    {
        $layout = $this->reader->read($this->xml(<<<'XML'
            <fontspec id="0" size="14" family="Arial"/>
            <fontspec id="1" size="10" family="Arial"/>
            <text top="240" left="100" width="60" height="14" font="0"><b>Intranet</b></text>
            <text top="240" left="160" width="20" height="14" font="0">BL</text>
            <text top="238" left="180" width="5" height="10" font="1">1</text>
            XML));

        $run = $layout->pages[0]->lines[0]->runs[0];

        self::assertSame('IntranetBL' . FootnoteMarker::encode(1), $run->text);
        self::assertEquals([new EmphasisPart('Intranet', true), new EmphasisPart('BL' . FootnoteMarker::encode(1))], $run->parts);
    }

    private function landscapeXml(string $pageContent): string
    {
        return str_replace('height="1262" width="892"', 'height="892" width="1262"', $this->xml($pageContent));
    }

    private function xml(string $pageContent, string $outline = ''): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE pdf2xml SYSTEM "pdf2xml.dtd"><pdf2xml producer="poppler" version="26.10.0">'
            . '<page number="1" position="absolute" top="0" left="0" height="1262" width="892">' . $pageContent . '</page>'
            . $outline . '</pdf2xml>';
    }
}
