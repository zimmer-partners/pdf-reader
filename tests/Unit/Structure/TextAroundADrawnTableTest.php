<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\VectorFigureStage;
use PdfReader\Tests\Support\DrawnPageFixture;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The text around the table of a drawn grid is read as without the table: the stages after it measure the page with the
 * lines that the table took (StructureDraft::itemsBeforeTheDrawnTables()).
 */
final class TextAroundADrawnTableTest extends TestCase
{
    public function testAListAboveTheLabelsOfAFormEndsAsWithoutTheTable(): void
    {
        $layout = DrawnPageFixture::layout('de-kindergeld-form', 1);
        $blocksOf = static fn(PdfLayout $layout): array => array_map(
            static fn(TextBlock $block): string => $block->kind->value . ' ' . $block->text,
            DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks,
        );
        $expected = [
            'paragraph Geburtsdatum Geschlecht Staatsangehörigkeit Telefonisch tagsüber erreichbar unter Nr.',
            'list-item Kinder des Ehegatten (Stiefkinder), Pflegekinder oder Enkelkinder eingetragen haben, bitte angeben:',
        ];

        self::assertContains(BlockKind::Table->value . ' ', $blocksOf($layout));
        self::assertNotContains(BlockKind::Table->value . ' ', $blocksOf($layout->withDrawnGrids([])));
        self::assertSame([], array_diff($expected, $blocksOf($layout->withDrawnGrids([]))));
        self::assertSame([], array_diff($expected, $blocksOf($layout)));
    }

    /**
     * @return iterable<string, array{StructureStage, list<FlowItem>, list<FlowItem>}> the stage, the lines in the table and the text below
     */
    public static function provideMeasures(): iterable
    {
        $line = static fn(string $text, float $top, float $right = 700.0, float $size = LayoutBuilder::BODY_SIZE): FlowItem
            => FlowItem::ofLine(LayoutBuilder::line($text, $top, size: $size, right: $right), 0, LayoutBuilder::PAGE_HEIGHT);
        $linesInTheTable = static fn(float $right, float $size = LayoutBuilder::BODY_SIZE): array => array_map(static fn(int $number): FlowItem => $line('Zeile ' . $number, 100.0 + 18.0 * $number, $right, $size), range(1, 9));

        yield 'the line pitch' => [new ParagraphBuilder(new LineJoiner()), $linesInTheTable(700.0), [$line('Titel der Liste', 400.0), $line('und ihr Text', 428.0)]];
        yield 'the usual width' => [new ParagraphBuilder(new LineJoiner()), $linesInTheTable(700.0), [$line('Ein Satz.', 400.0, 300.0), $line('Noch ein Satz', 418.0, 300.0), $line('geht weiter.', 436.0, 300.0)]];
        yield 'the usual right edge' => [new ListDetector(new LineJoiner()), $linesInTheTable(700.0), [$line('Beilagen', 400.0, 300.0), $line('- Plan', 418.0, 300.0), $line('- Bericht', 436.0, 300.0)]];
        yield 'the body size' => [new VectorFigureStage(), $linesInTheTable(700.0, 12.0), [$line('Schule', 600.0, 200.0, 7.0), $line('Bahnhof', 640.0, 200.0, 7.0)]];
    }

    /**
     * @param list<FlowItem> $linesOfTheTable
     * @param list<FlowItem> $textBelow
     */
    #[DataProvider('provideMeasures')]
    public function testMeasuresThePageWithTheLinesOfTheTable(StructureStage $stage, array $linesOfTheTable, array $textBelow): void
    {
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')])]), 0, LayoutBuilder::PAGE_HEIGHT);
        $region = new VectorRegion(0, 580.0, 80.0, 700.0, 500.0, 12, LayoutBuilder::PAGE_HEIGHT, rasterOnly: true);
        $readBelow = static function (FlowItem ...$itemsAbove) use ($stage, $textBelow, $region): array {
            $draft = $stage->apply(new StructureDraft([...array_values($itemsAbove), ...$textBelow], [], vectorRegions: [$region]));
            $texts = array_map(static fn(FlowItem $item): string => $item->block === null ? 'line ' . $item->line?->text : $item->block->kind->value . ' ' . $item->block->text, $draft->items);

            return array_values(array_filter($texts, static fn(string $text): bool => !str_contains($text, 'Zeile') && !str_starts_with($text, BlockKind::Table->value)));
        };

        self::assertSame($readBelow(...$linesOfTheTable), $readBelow($table->withLinesOfTheBlock($linesOfTheTable)));
        self::assertNotSame($readBelow(...$linesOfTheTable), $readBelow($table), 'without the lines the text is read in another way');
    }

    public function testTheLinesOfTheTableCountAsLeftBesideThoseOfTextCells(): void
    {
        // Text cells took 9 lines set at 16 pixels; 7 lines at 22 pixels stand in the drawn table and 2 at 24 below it.
        $linesAt = static fn(float $top, float $pitch, int $count): array => array_map(
            static fn(int $number): FlowItem => FlowItem::ofLine(LayoutBuilder::line('Zeile ' . $number, $top + $pitch * $number), 0, LayoutBuilder::PAGE_HEIGHT),
            range(1, $count),
        );
        $table = FlowItem::ofBlock(TextBlock::table([new TableRow([new TableCell('A'), new TableCell('B')])]), 0, LayoutBuilder::PAGE_HEIGHT)->withLinesOfTheBlock($linesAt(300.0, 22.0, 7));

        $draft = new StructureDraft([$table, ...$linesAt(600.0, 24.0, 2)], [], linesOfTextCellTables: $linesAt(100.0, 16.0, 9));

        self::assertSame('Zeile 1 Zeile 2', new ParagraphBuilder(new LineJoiner())->apply($draft)->items[1]->block?->text);
    }
}
