<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * Real pages with their drawings through the layout reader and the standard profile (tests/fixtures/layout and
 * tests/fixtures/svg): the text on colour boxes and tints is text of the document and not of a graphic. The class also
 * holds real pages with ruled grids of narrow columns, which need the same path from the drawing to the document, and
 * made-up pages of step 9E, for shapes of a page that no document of the corpora shows; each is said to be made up at
 * its test.
 */
final class BackgroundRegionsRealPagesTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    public function testTheRowsUnderTheColourBoxesOfATableAreRead(): void
    {
        $document = $this->read('gr-26.1326.01-p11-p12', ['gr-26.1326.01-page-11.svg', 'gr-26.1326.01-page-12.svg']);
        $text = $this->readText($document);

        self::assertStringContainsString('VM1: Der Fahrzeugpark des Kantons ist 2030 fast vollständig emissionsfrei.', $text);
        self::assertStringContainsString('MVM1-3: Erarbeitung und Umsetzung Mobilitätsmanagementkonzept', $text);
        self::assertSame(0, $this->countGraphicHints($document));
    }

    /**
     * 26.1326.01, page 11: the goals and measures in a drawn grid of four columns, the first two (Scope, goal or measure)
     * about 50 pixels wide. The turned heads of these two are left out, so their cells in the head row are empty.
     */
    public function testARuledGridWithNarrowColumnsIsReadAsATable(): void
    {
        $layout = $this->readLayout('gr-26.1326.01-p11-p12', ['gr-26.1326.01-page-11.svg', 'gr-26.1326.01-page-12.svg']);
        $grids = array_filter($layout->columnRegions[0], static fn(Region $region): bool => $region->isRuledGrid && count($region->columns) === 4);
        $document = $this->structure($layout);

        self::assertSame([RegionKind::TextCells], array_values(array_map(static fn(Region $region): RegionKind => $region->kind, $grids)));
        self::assertSame(
            [
                ['', '', 'Titel', 'Beurteilung'],
                ['1', 'Z', 'VM1: Der Fahrzeugpark des Kantons ist 2030 fast vollständig emissionsfrei. Wo technisch möglich, werden lokal emissionsfreie Fahrzeuge beschafft.', ''],
                ['3', 'Z', 'VM2: Der MIV-Anteil auf dem Arbeitsweg der Kantonsmitarbeitenden beschränkt sich 2030 auf 10 %.', 'k.A.'],
                ['3', 'Z', 'VM3: Die Benutzung von Personenwagen für Dienstreisen ist auf das notwendige Minimum beschränkt.', 'k.A.'],
                ['1&3', 'M', 'MVM1-3: Erarbeitung und Umsetzung Mobilitätsmanagementkonzept', ''],
            ],
            $this->readTables($document)[0],
        );
        self::assertStringNotContainsString('beschränkt k.A. sich', $this->readText($document));
    }

    /**
     * bs-fkom-budget-2027, page 9: signed amounts in a narrow column beside their labels. The PDF sets a space after the
     * minus sign of the amounts below ten ("– 5.5") and none after that of the others ("–12.0").
     */
    public function testTheMinusSignOfAnAmountInARuledGridIsNoBullet(): void
    {
        $layoutXml = (string) file_get_contents(self::FIXTURES . '/layout/frames/bs-fkom-budget-2027-p8-p14.xml');
        $document = $this->structure($this->readLayoutXml($layoutXml, [1 => 'bs-fkom-budget-2027-page-9.svg']));
        $table = array_find($this->readTables($document), static fn(array $rows): bool => in_array('Anzahl Schülerinnen und Schüler', $rows[0], true)) ?? [];

        self::assertContains(['– 5.5', 'Stabilität und Betrieb IT-Infrastruktur'], $table);
        self::assertContains(['–12.0', 'Anzahl Schülerinnen und Schüler'], $table);
        self::assertSame([], array_filter(array_merge(...$table), static fn(string $text): bool => str_starts_with($text, '•')));
    }

    public function testTheHeadlineOnAPhotographIsRead(): void
    {
        $document = $this->read('newsletter-nhcf-p8', ['newsletter-nhcf-page-8.svg']);
        $text = $this->readText($document);

        self::assertStringContainsString('GIVING WITH PURPOSE', $text);
        self::assertStringContainsString('‘YOU DON’T HAVE TO', $text);
        self::assertStringContainsString('BE A ROCKEFELLER’', $text);
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testTheSentenceInTheTintedCellsOfASynopsisIsRead(): void
    {
        $document = $this->read('gr-23.5237.03-synopse-p24', ['gr-23.5237.03-synopse-page-24.svg']);

        self::assertStringContainsString('(Stand 1. März 2024) wird wie folgt geändert:', $this->readText($document));
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testTheTintedRowsOfATableAreRead(): void
    {
        $document = $this->read('gr-24.1391.01-p8', ['gr-24.1391.01-page-8.svg']);
        $text = $this->readText($document);

        self::assertStringContainsString('Phasenziele und', $text, 'the head band');
        self::assertStringContainsString('Machbarkeitsstudie', $text, 'a tinted row');
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testATableWithATintedHeadBandIsReadAsATable(): void
    {
        $document = $this->read('gr-24.1391.01-p8', ['gr-24.1391.01-page-8.svg']);
        $tables = $this->readTables($document);
        $headings = array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Heading);

        self::assertCount(1, $tables);
        self::assertSame([4, 4, 4, 4, 4], array_map(count(...), $tables[0]));
        self::assertSame(['Phasen', 'Teilphasen'], array_slice($tables[0][0], 0, 2));
        self::assertStringStartsWith('Phasenziele und Kostengenauigkeit', $tables[0][0][2]);
        self::assertStringStartsWith('Bsp.: USB K2 Phase 1 Turm', $tables[0][0][3]);
        self::assertSame('32.6', $tables[0][4][3]);
        self::assertFalse(array_any($headings, static fn(TextBlock $block): bool => str_starts_with($block->text, 'Bsp.:')), 'a head cell is no heading');
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testATableWithTintedCellsDrawnTwiceIsReadAsATable(): void
    {
        $document = $this->read('gr-23.5237.03-synopse-p24', ['gr-23.5237.03-synopse-page-24.svg']);
        $tables = $this->readTables($document);

        self::assertCount(1, $tables);
        self::assertSame([2, 2, 2, 2, 2, 2, 2], array_map(count(...), $tables[0]));
        self::assertSame(['Geltendes Recht', 'Version Ratschlag = Antrag der WAK'], $tables[0][0]);
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testTheLabelsOfABarChartOfRectanglesStayOut(): void
    {
        $document = $this->read('bl-afp-2027-2030-p76', ['bl-afp-2027-2030-page-76.svg']);
        $paragraphs = array_map(
            static fn(TextBlock $block): string => $block->text,
            array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Paragraph),
        );

        self::assertSame(1, $this->countGraphicHints($document));
        self::assertSame([], $this->readTables($document));
        self::assertNotContains('20 –15', $paragraphs);
        self::assertStringNotContainsString('–10 41', implode("\n", $paragraphs));
    }

    /**
     * A made-up page: seven filled boxes as a tree, joined by six connectors, between paragraphs.
     */
    public function testAnOrganigramOfFilledBoxesJoinedByConnectorsIsAGraphic(): void
    {
        $document = $this->read('made-up-organigram-tree', ['made-up-organigram-tree.svg']);
        $text = $this->readText($document);

        self::assertSame(1, $this->countGraphicHints($document));
        self::assertStringNotContainsString('Leitung Dienststelle', $text);
        self::assertStringNotContainsString('Fachbereich Hochbau', $text);
        self::assertStringContainsString('Die Fachbereiche werden jährlich überprüft.', $text);
    }

    /**
     * A made-up page: a plan as an image with six labels and three filled squares of 6 pt, between paragraphs. The body
     * text names three of the labels too, so only the other three are looked for.
     */
    public function testTheLabelsOnAnImageWithSmallMarksLeaveTheText(): void
    {
        $document = $this->read('made-up-plan-with-marks', ['made-up-plan-with-marks.svg']);
        $text = $this->readText($document);

        self::assertStringNotContainsString('Schulhaus A', $text);
        self::assertStringNotContainsString('Turnhalle', $text);
        self::assertStringNotContainsString('Velounterstand', $text);
        self::assertStringContainsString('Der Pausenplatz bleibt während der Bauzeit offen.', $text);
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testATitleOnPanelsOverAPhotographStaysRead(): void
    {
        $document = $this->read('ch-efk-whistleblowing-p1', ['ch-efk-whistleblowing-page-1.svg']);
        $text = $this->readText($document);

        self::assertStringContainsString('Korruptionsprävention und Whistleblowing', $text);
        self::assertStringContainsString('Hinschauen, handeln, informieren und reagieren', $text);
        self::assertSame(0, $this->countGraphicHints($document));
    }

    public function testTextOnATintedPageWithRuledTablesStaysRead(): void
    {
        $document = $this->read('gr-26.0720.01-bvb-gb-p18', ['gr-26.0720.01-bvb-gb-page-18.svg']);

        self::assertSame(0, $this->countGraphicHints($document));
        self::assertStringContainsString('Die Buchführung und Rechnungslegung erfolgt in Schweizer Franken (CHF).', $this->readText($document));
    }

    public function testATableWithTintedBandsAndABridgingRuleStaysATable(): void
    {
        $document = $this->read('bs-budget-2027-p17', ['bs-budget-2027-page-17.svg']);

        self::assertSame(0, $this->countGraphicHints($document));
        self::assertSame(
            [[
                ['in Mio. Franken', '2025', '2026', '2027', 'Abweichungen', ''],
                ['', 'Rechnung', 'Budget', 'Budget', 'B27/B26', ''],
                ['Betriebsaufwand', '-5’190.4', '-5’719.2', '-6’057.1', '-337.9', '-5.9%'],
                ['Betriebsertrag', '4’841.9', '5’438.7', '5’799.9', '361.2', '6.6%'],
                ['Betriebsergebnis', '-348.5', '-280.5', '-257.2', '23.2', '8.3%'],
                ['Finanzergebnis', '360.4', '281.1', '300.4', '19.3', '6.9%'],
                ['Gesamtergebnis', '11.9', '0.6', '43.2', '42.5', '>100.0%'],
            ]],
            $this->readTables($document),
        );
    }

    /**
     * ch-sz-stipendium-form, page 3: the region of the form is running text while its lines are lines, and a graphic once
     * some of them have become a table.
     */
    public function testAFormPageJudgedAsTextIsReadWhole(): void
    {
        $document = $this->read('ch-sz-stipendium-form-p3', ['ch-sz-stipendium-form-page-3.svg']);
        $text = $this->readText($document);

        self::assertSame(0, $this->countGraphicHints($document));
        self::assertStringContainsString('Waren Sie früher während mindestens zwei Jahren ununterbrochen erwerbstätig', $text);
        self::assertStringContainsString('Sozialversicherungs-Nr. 756.', $text);
        self::assertSame(['Lernendenlohn / Praktikumslohn (gemäss Vertrag)', 'Fr. (pro Jahr)'], $this->readTables($document)[0][0] ?? []);
    }

    /**
     * A made-up page: ten filled boxes in rows and columns, joined by nine connectors, between paragraphs. Its labels stand
     * on the boxes, so without the mark of the connectors the first answer would be text, and it would hold.
     */
    public function testAnOrganigramInRowsAndColumnsKeepsItsHint(): void
    {
        $document = $this->read('made-up-organigram-rows', ['made-up-organigram-rows.svg']);
        $text = $this->readText($document);

        self::assertSame(1, $this->countGraphicHints($document));
        self::assertStringNotContainsString('Leitung Dienststelle', $text);
        self::assertStringNotContainsString('Abteilung Betrieb', $text);
    }

    /**
     * The text of all blocks with every run of white space as one space: a sentence reads the same whether it stands in a
     * paragraph or in a cell of a table.
     */
    private function readText(Document $document): string
    {
        $texts = array_map(static fn(TextBlock $block): string => $block->readableText(), $document->blocks);

        return (string) preg_replace('/\s+/u', ' ', implode(' ', $texts));
    }

    /**
     * @return list<list<list<string>>> the texts of the cells by table and row
     */
    private function readTables(Document $document): array
    {
        $tables = array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Table);

        return array_values(array_map(
            static fn(TextBlock $table): array => array_map(
                static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells),
                $table->rows,
            ),
            $tables,
        ));
    }

    private function countGraphicHints(Document $document): int
    {
        return count(array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::GraphicHint));
    }

    /**
     * @param string       $layout   file name in tests/fixtures/layout/columns without the extension
     * @param list<string> $drawings file names in tests/fixtures/svg, by page index, one for every page of the layout
     */
    private function read(string $layout, array $drawings): Document
    {
        return $this->structure($this->readLayout($layout, $drawings));
    }

    private function structure(PdfLayout $layout): Document
    {
        return DocumentStructurer::forProfile(Profile::standard())->structure($layout);
    }

    /**
     * @param string       $layout   as in read()
     * @param list<string> $drawings as in read()
     */
    private function readLayout(string $layout, array $drawings): PdfLayout
    {
        $layoutXml = (string) file_get_contents(self::FIXTURES . '/layout/columns/' . $layout . '.xml');
        self::assertSame(substr_count($layoutXml, '<page '), count($drawings), 'every page of ' . $layout . ' needs its drawing');

        return $this->readLayoutXml($layoutXml, $drawings);
    }

    /**
     * @param array<int, string> $drawings file names in tests/fixtures/svg by page index; a page without one is read
     *                                     without rules
     */
    private function readLayoutXml(string $layoutXml, array $drawings): PdfLayout
    {
        $drawingReader = new SvgDrawingReader();
        $svgs = array_map(static fn(string $name): string => (string) file_get_contents(self::FIXTURES . '/svg/' . $name), $drawings);
        $regions = [];

        foreach ($svgs as $pageIndex => $svg) {
            array_push($regions, ...$drawingReader->read($svg, $pageIndex));
        }

        $pages = (new PopplerXmlLayoutReader())->read(
            $layoutXml,
            /**
             * @param list<int> $pageIndexes
             *
             * @return array<int, PageRules>
             */
            static function (array $pageIndexes) use ($drawingReader, $svgs): array {
                $rules = [];

                foreach (array_intersect($pageIndexes, array_keys($svgs)) as $pageIndex) {
                    $rules[$pageIndex] = $drawingReader->readRuledLines($svgs[$pageIndex]);
                }

                return $rules;
            },
        );

        return $pages->withVectorRegions($regions);
    }
}
