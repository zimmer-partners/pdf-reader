<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\ColumnReading;
use PdfReader\Structure\FlowBounds;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TextCellRegionFinder;
use PdfReader\Structure\TextCellRows;
use PdfReader\Structure\TextCellTableDetector;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * The text cell regions of the real pages of the synopsis 23.5237.03 (tests/fixtures/layout/columns) and small made up
 * regions for the header row.
 */
final class TextCellTableDetectorTest extends TestCase
{
    public function testTheRegionOfPage25BecomesOneTableBetweenTheLinesAroundIt(): void
    {
        $result = $this->detect('gr-23.5237.03-synopse-p25');

        self::assertSame(['line', 'table', 'line'], $this->kindsOf($result));
        self::assertSame('Grosser Rat des Kantons Basel-Stadt', mb_substr($result->items[0]->line->text ?? '', 0, 35));
        self::assertSame('Seite 25/44', $result->items[2]->line?->text);

        $table = $result->items[1]->block;
        self::assertSame(BlockKind::Table, $table?->kind);
        self::assertCount(8, $table->rows ?? []);
        self::assertCount(2, $table->rows[0]->cells ?? []);
    }

    public function testTheTableKeepsTheBoxOfItsLines(): void
    {
        $result = $this->detect('gr-23.5237.03-synopse-p25');

        $bounds = $result->items[1]->bounds();
        self::assertEquals(100.0, $bounds?->top);
        self::assertEquals(748.0, $bounds?->bottom);
        self::assertEquals(113.0, $bounds?->left);
    }

    public function testTheTitleRowOfTheColumnsIsTheHeaderRow(): void
    {
        $rows = $this->detect('gr-23.5237.03-synopse-p36')->items[1]->block?->rows ?? [];

        self::assertTrue($rows[0]->header);
        self::assertFalse($rows[1]->header);
        self::assertSame('Geltendes Recht', $rows[0]->cells[0]->text);
    }

    public function testTheTitleLineAboveTheBandJoinsTheTableAndAddsItsLeftColumn(): void
    {
        $result = $this->detect('gr-23.5237.03-synopse-p39');

        self::assertSame(['line', 'table', 'line'], array_slice($this->kindsOf($result), 0, 3), 'the lines of the band below the table are no cells');
        self::assertSame('- 39 -', $result->items[0]->line?->text);

        $table = $result->items[1]->block;
        self::assertCount(3, $table->rows[0]->cells ?? []);
        self::assertTrue($table->rows[0]->header ?? false);
        self::assertSame('Geltendes Recht', $table->rows[0]->cells[0]->text ?? '');
        self::assertTrue($table->rows[1]->cells[0]->isEmpty() ?? false);
        self::assertEquals(133.0, $result->items[1]->bounds()?->top);
    }

    public function testTheBoxOfADrawnGridIsReadAsTheGridDrawsIt(): void
    {
        // 24.1692.01, page 17: the cells of the box abut; only the drawn rules separate the rows.
        $rows = $this->tableRowsWithRules('gr-24.1692.01-p17', 'gr-24.1692.01-page-17');

        self::assertCount(3, $rows);
        self::assertSame(['Gesetz über Wahlen und Abstimmungen vom 21. April 1994', 'neu'], array_map(static fn(TableCell $cell): string => $cell->text, $rows[0]->cells));
        self::assertStringStartsWith('§ 35 Einreichung', $rows[1]->cells[0]->text);
        self::assertStringStartsWith('§ 35 Einreichung', $rows[1]->cells[1]->text);
        self::assertStringStartsWith('2 unverändert', $rows[2]->cells[1]->text);
    }

    /**
     * 26.5225.02, page 5: the column of the labels is narrower than a column of paragraphs, the drawn rules show the
     * table.
     */
    public function testADrawnGridWithANarrowColumnOfLabelsIsReadAsATable(): void
    {
        $rows = $this->tableRowsWithRules('gr-26.5225.02-p5', 'gr-26.5225.02-page-5');

        self::assertSame(['Vom Interpellanten gewünschte Elemente:', 'Taxi-Modelle', 'Uber-Modell (T&C 2023)'], $this->textsOf($rows[0]));
        self::assertSame('Kontrollmechanismen', $rows[array_key_last($rows) - 1]->cells[0]->text);
        self::assertStringStartsWith('Kontrolle der Kantonspolizei', $rows[array_key_last($rows) - 1]->cells[2]->text);
    }

    /**
     * 26.5225.02, page 2: pdftohtml wrote "Eigenes Fahrzeug" and "digitale Plattform (App)", the texts of two cells, as
     * one fragment across the drawn rule between them.
     */
    public function testAFragmentAcrossADrawnRuleIsCutIntoItsTwoCells(): void
    {
        $rows = $this->tableRowsWithRules('gr-26.5225.02-p2', 'gr-26.5225.02-page-2');

        self::assertSame(['Modell', 'Erwerbsform', 'Betriebsform', 'Vermittlung'], $this->textsOf($rows[0]));
        self::assertSame(['Plattformbasierte Fahrer (Uber, Bolt u.a.)', 'unselbständige Erwerbstätigkeit', 'Eigenes Fahrzeug', 'digitale Plattform (App)'], $this->textsOf($rows[4]));
        self::assertCount(5, $rows);
    }

    /**
     * 25.0711.01, page 18: the lower box is one row of two cells; a gap between the paragraphs of the left cell falls
     * inside a sentence of the right one.
     */
    public function testNoRowOfADrawnGridEndsInsideASentence(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-25.0711.01-p18.xml');
        $svg = (string) file_get_contents(__DIR__ . '/../../fixtures/svg/gr-25.0711.01-page-18.svg');
        $layout = new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml, static fn(): array => [0 => (new SvgDrawingReader())->readRuledLines($svg)]);
        $result = $this->detector()->apply(StructureDraft::fromLayout($layout));
        $tables = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        $rows = $tables[1]->block->rows ?? [];

        self::assertCount(1, $rows);
        self::assertStringContainsString('berücksichtigen alle Gebäude mit einem Schadensgrad von 2 oder mehr.', $rows[0]->cells[1]->text);
    }

    public function testEveryRuleOfADrawnGridEndsARow(): void
    {
        // 24.1692.01, page 29: the long paragraphs of the rows abut, without any gap.
        $rows = $this->tableRowsWithRules('gr-24.1692.01-p29', 'gr-24.1692.01-page-29');

        self::assertCount(5, $rows);
        self::assertStringStartsWith('2 Will der Grosse Rat', $rows[2]->cells[0]->text);
        self::assertStringStartsWith('2 Will der Grosse Rat', $rows[2]->cells[1]->text);
        self::assertStringStartsWith('4 unverändert', $rows[4]->cells[1]->text);
    }

    public function testARowOfASynopsisThatOnlyARuleSeparatesIsItsOwn(): void
    {
        // 23.5237.03, page 11: "Fondshöhe" and "Davon 20%" are two rows of the table.
        $rows = $this->tableRowsWithRules('gr-23.5237.03-synopse-p11', 'gr-23.5237.03-synopse-page-11');

        self::assertCount(9, $rows);
        self::assertStringStartsWith('Fondshöhe: 150 Mio.', $rows[2]->cells[0]->text);
        self::assertStringStartsWith('Davon 20% bis', $rows[3]->cells[0]->text);
    }

    /**
     * 26.1326.01, page 11: the titles of the two columns are set in a bold font that pdftohtml does not report as bold,
     * with no rule and no gap between them and the bullet lists below.
     */
    public function testTheLineOfAGridAboveTheListsOfAllItsColumnsIsTheHeaderRow(): void
    {
        $lines = [
            LayoutBuilder::lineWithRuns([['Herausforderungen', 100.0, 250.0], ['Handlungsbedarf', 400.0, 550.0]], 100.0),
            LayoutBuilder::lineWithRuns([['• Die Flotte', 100.0, 250.0], ['• Die Prozesse', 400.0, 550.0]], 118.0),
            LayoutBuilder::lineWithRuns([['schreitet voran.', 120.0, 250.0], ['sind anzupassen.', 420.0, 550.0]], 136.0),
        ];
        $region = new Region(100.0, 151.0, [['left' => 100.0, 'right' => 380.0], ['left' => 400.0, 'right' => 700.0]], RegionKind::TextCells, 0, 3, rowBoundaries: [95.0, 160.0], isRuledGrid: true);
        $layout = LayoutBuilder::withColumnRegions(LayoutBuilder::layout([LayoutBuilder::page($lines)]), [[$region]]);

        $rows = $this->detector()->apply(StructureDraft::fromLayout($layout))->items[0]->block->rows ?? [];

        self::assertCount(2, $rows);
        self::assertTrue($rows[0]->header);
        self::assertSame('Handlungsbedarf', $rows[0]->cells[1]->text);
        self::assertStringStartsWith('• Die Prozesse', $rows[1]->cells[1]->text);
    }

    public function testARefusedRegionLeavesItsLinesAlone(): void
    {
        $draft = $this->draftOf('gr-26.0645.01-p28');

        self::assertSame($draft->items, $this->detector()->apply($draft)->items);
    }

    public function testADraftWithoutRegionsStaysAsItIs(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('Ein Satz.', 100.0), LayoutBuilder::line('Noch ein Satz.', 120.0)])]);
        $draft = StructureDraft::fromLayout($layout);

        self::assertSame($draft, $this->detector()->apply($draft));
    }

    public function testRegionsOfOtherKindsLeaveTheLinesAlone(): void
    {
        $draft = $this->draftWithRegionKind(RegionKind::TextColumns);

        self::assertSame($draft->items, $this->detector()->apply($draft)->items);
    }

    public function testTheFirstRowIsNoHeaderWhenACellIsNotBold(): void
    {
        $rows = $this->detectTable(boldTitle: false, titleTexts: ['Geltendes Recht', 'Version Ratschlag']);

        self::assertFalse($rows[0]->header);
    }

    public function testTheFirstRowIsNoHeaderWhenACellEndsWithASentenceEnd(): void
    {
        $rows = $this->detectTable(boldTitle: true, titleTexts: ['Geltendes Recht', 'Das ist ein Satz.']);

        self::assertFalse($rows[0]->header);
    }

    public function testTheFirstRowIsNoHeaderWhenACellIsTooLong(): void
    {
        $rows = $this->detectTable(boldTitle: true, titleTexts: ['Geltendes Recht', str_repeat('Lang ', 20)]);

        self::assertFalse($rows[0]->header);
    }

    public function testTheFirstRowIsTheHeaderWhenAllCellsAreShortBoldAndWithoutASentenceEnd(): void
    {
        $rows = $this->detectTable(boldTitle: true, titleTexts: ['Geltendes Recht', 'Version Ratschlag']);

        self::assertTrue($rows[0]->header);
    }

    public function testARegionThatBeginsInsideAParagraphIsExtendedUpToItsStart(): void
    {
        // 26.0645.01, page 45: the band begins at the third line of the paragraph "Die Finanzierungsanteile ...".
        $result = $this->detect('gr-26.0645.01-p45');
        $rows = $result->items[1]->block?->rows ?? [];

        self::assertSame(['line', 'table'], $this->kindsOf($result));
        self::assertStringStartsWith('Die Finanzierungsanteile werden von den Unterzeichnern', $rows[0]->cells[0]->text);
        self::assertStringStartsWith('Les contributions financières', $rows[0]->cells[1]->text);
    }

    public function testARegionThatEndsInsideAParagraphIsExtendedDownToItsEnd(): void
    {
        // page 46: "Träger/Innen und beinhaltet ein" goes on in the line "Sonderkündigungsrecht." below the band.
        $result = $this->detect('gr-26.0645.01-p46');
        $table = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block !== null))[0]->block;
        $rows = $table->rows ?? [];

        self::assertStringContainsString('Sonderkündigungsrecht.', $rows[array_key_last($rows)]->cells[0]->text);
    }

    public function testATwoRunLineThatIsNoBoldTitleDoesNotJoinTheTable(): void
    {
        // page 46: "aufzubewahren. | conservés pendant ..." lies right above the band and starts at its column edges.
        $result = $this->detect('gr-26.0645.01-p46');
        $table = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block !== null))[0]->block;

        self::assertStringStartsWith('ARTIKEL 9', $table->rows[0]->cells[0]->text ?? '');
    }

    public function testATitleLineFarAboveTheRegionIsNoTitleRow(): void
    {
        $result = $this->detectAround(titleTop: 20.0, half: null, blockInside: false);

        self::assertSame(['line', 'table'], $this->kindsOf($result), 'the line 140 pixels above stays a line');
    }

    public function testATitleLineRightAboveTheRegionJoinsTheTable(): void
    {
        $result = $this->detectAround(titleTop: 130.0, half: null, blockInside: false);

        self::assertSame(['table'], $this->kindsOf($result));
        self::assertCount(4, $result->items[0]->block?->rows ?? []);
    }

    public function testARegionOfAHalfOfASpreadStaysAsItIs(): void
    {
        $result = $this->detectAround(titleTop: 130.0, half: 'left', blockInside: false);

        self::assertSame(['line', 'line', 'line', 'line', 'line', 'line', 'line'], $this->kindsOf($result));
    }

    public function testABlockBetweenTheLinesOfARegionLeavesItAlone(): void
    {
        $result = $this->detectAround(titleTop: 130.0, half: null, blockInside: true);

        self::assertNotContains('table', $this->kindsOf($result));
    }

    /**
     * @param 'left'|null $half
     */
    private function detectAround(float $titleTop, ?string $half, bool $blockInside): StructureDraft
    {
        $lines = [LayoutBuilder::lineWithRuns([['Geltendes Recht', 100.0, 250.0, true], ['Version Ratschlag', 400.0, 550.0, true]], $titleTop)];
        foreach ([1, 2, 3] as $number) {
            $top = 100.0 + 60.0 * $number;
            $lines[] = LayoutBuilder::lineWithRuns([['Links ' . $number, 100.0, 180.0], ['Rechts ' . $number, 400.0, 480.0]], $top);
            $lines[] = LayoutBuilder::lineWithRuns([['links weiter', 100.0, 180.0], ['rechts weiter', 400.0, 480.0]], $top + 17.0);
        }

        $layout = LayoutBuilder::withColumnRegions(
            LayoutBuilder::layout([LayoutBuilder::page($lines)]),
            [[new Region(160.0, 300.0, [['left' => 100.0, 'right' => 380.0], ['left' => 400.0, 'right' => 700.0]], RegionKind::TextCells, 0, 3, $half)]],
        );
        $draft = StructureDraft::fromLayout($layout);

        if ($blockInside) {
            $items = $draft->items;
            array_splice($items, 4, 0, [FlowItem::ofBlock(TextBlock::paragraph('Ein Block'), 0)]);
            $draft = $draft->withItems($items);
        }

        return $this->detector()->apply($draft);
    }

    private function detector(): TextCellTableDetector
    {
        return new TextCellTableDetector(new TextCellRegionFinder(new TextCellRows(new LineJoiner())));
    }

    private function detect(string $name): StructureDraft
    {
        return $this->detector()->apply($this->draftOf($name));
    }

    /**
     * @return list<TableRow> the rows of the table of the page, read with its drawn rules
     */
    private function tableRowsWithRules(string $layoutName, string $svgName): array
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $layoutName . '.xml');
        $svg = (string) file_get_contents(__DIR__ . '/../../fixtures/svg/' . $svgName . '.svg');
        $layout = new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml, static fn(): array => [0 => (new SvgDrawingReader())->readRuledLines($svg)]);
        $result = $this->detector()->apply(StructureDraft::fromLayout($layout));
        $tables = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));

        self::assertCount(1, $tables);

        return $tables[0]->block->rows ?? [];
    }

    /**
     * @return list<string>
     */
    private function textsOf(TableRow $row): array
    {
        return array_map(static fn(TableCell $cell): string => $cell->text, $row->cells);
    }

    private function draftOf(string $name): StructureDraft
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $name . '.xml');

        return StructureDraft::fromLayout(new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml));
    }

    /**
     * @return list<string> "line" or "table" for each item
     */
    private function kindsOf(StructureDraft $draft): array
    {
        return array_map(static fn(FlowItem $item): string => $item->line !== null ? 'line' : $item->block?->kind->value ?? 'none', $draft->items);
    }

    private function draftWithRegionKind(RegionKind $kind): StructureDraft
    {
        $draft = $this->draftOf('gr-23.5237.03-synopse-p25');
        $regions = array_map(static fn(Region $region): Region => new Region($region->top, $region->bottom, $region->columns, $region->kind === RegionKind::TextCells ? $kind : $region->kind, $region->firstRow, $region->rowCount), $draft->columnRegions[0]);

        return new StructureDraft($draft->items, $draft->outline, $draft->title, $draft->pageCount, $draft->images, $draft->pageSizes, $draft->vectorRegions, $draft->graphicsWithoutText, $draft->pageNumberingScheme, $draft->textFrames, [$regions]);
    }

    /**
     * A region of made up text cells: a title row and three rows of two short paragraphs of two lines.
     *
     * @param list<string> $titleTexts
     *
     * @return list<\PdfReader\Document\TableRow>
     */
    private function detectTable(bool $boldTitle, array $titleTexts): array
    {
        $lines = [LayoutBuilder::lineWithRuns([[$titleTexts[0], 100.0, 250.0, $boldTitle], [$titleTexts[1], 400.0, 550.0, $boldTitle]], 100.0)];
        foreach ([1, 2, 3] as $number) {
            $top = 100.0 + 60.0 * $number;
            $lines[] = LayoutBuilder::lineWithRuns([['Links ' . $number, 100.0, 180.0], ['Rechts ' . $number, 400.0, 480.0]], $top);
            $lines[] = LayoutBuilder::lineWithRuns([['links weiter', 100.0, 180.0], ['rechts weiter', 400.0, 480.0]], $top + 17.0);
        }

        $layout = LayoutBuilder::withColumnRegions(
            LayoutBuilder::layout([LayoutBuilder::page($lines)]),
            [[new Region(100.0, 300.0, [['left' => 100.0, 'right' => 380.0], ['left' => 400.0, 'right' => 700.0]], RegionKind::TextCells, 0, 4)]],
        );
        $result = $this->detector()->apply(StructureDraft::fromLayout($layout));

        self::assertCount(1, $result->items);

        return $result->items[0]->block?->rows ?? [];
    }
}
