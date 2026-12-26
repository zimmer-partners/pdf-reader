<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\Region;
use PdfReader\Layout\RuledGridRefiner;
use PdfReader\Layout\RuledLine;
use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\VectorRegion;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\FootnoteExtractor;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\TextCellContinuation;
use PdfReader\Structure\TextCellRegionFinder;
use PdfReader\Structure\TextCellRows;
use PdfReader\Structure\TextCellTableDetector;
use PHPUnit\Framework\TestCase;

/**
 * A cell of a ruled table that a page break cuts: the rest of it stands in a box at the top of the next page with the
 * same column rules. The rest goes back to its cell, so no word stays split.
 */
final class TextCellContinuationTest extends TestCase
{
    public function testAHyphenatedWordOfACellCutByThePageBreakIsJoined(): void
    {
        $result = $this->detect('24.1692.01', 30, 31);

        $cells = $this->lastRowOfTheFirstTable($result);
        self::assertStringContainsString('können die Regierungspräsidentin oder der Regierungspräsident und die Mitglieder des Regierungsrates ihren Rücktritt', $cells[1]);
        self::assertStringEndsWith('oder per sofort erklären.', $cells[1]);
        self::assertSame([], array_values(array_filter($this->textsOfTheLines($result), static fn(string $text): bool => str_starts_with($text, 'rungspräsident'))));
    }

    public function testASentenceOfOneColumnThatGoesOnWithASmallLetterIsJoined(): void
    {
        $result = $this->detect('26.1326.01', 11, 12);

        // The box that the page break cuts is the last table of page 11.
        $tablesOfTheFirstPage = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table && $item->pageIndex === 0));
        $rows = $tablesOfTheFirstPage[count($tablesOfTheFirstPage) - 1]->block?->rows ?? [];
        self::assertStringContainsString('(25.0427), der sich zurzeit in parlamentarischer Beratung befindet.', $rows[1]->cells[0]->text);
        self::assertStringEndsWith('Mobilitätsmanagementkonzepts.', $rows[1]->cells[0]->text);
        self::assertSame('• Keiner.', $rows[1]->cells[1]->text);
        self::assertStringNotContainsString('zurzeit', implode(' ', $this->textsOfTheLines($result)));
    }

    public function testAListThatGoesOnAfterACommaIsJoinedInTheMiddleColumn(): void
    {
        $result = $this->detect('26.5225.02', 3, 4);

        $tables = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        $rows = $tables[count($tables) - 1]->block?->rows ?? [];
        $last = $rows[count($rows) - 1]->cells;
        self::assertStringEndsWith('Vorbestellungen, Taxizentrale und digitale Plattform (App)', $last[1]->text);
        self::assertStringNotContainsString('Taxizentrale und', implode(' ', $this->textsOfTheLines($result)));
    }

    /**
     * 23.5237.03, pages 16 and 17: the box on page 17 has its border only, its rows stand apart by white lines. Only the
     * first of them ends the cell of page 16; the others stay rows of their own.
     */
    public function testABoxWithoutRowRulesGivesOnlyItsFirstParagraphsBack(): void
    {
        $result = $this->detect('23.5237.03', 16, 17);

        $last = $this->lastRowOfTheFirstTable($result);
        foreach ($last as $cell) {
            self::assertStringStartsWith('2 Wird vom Regierungsrat', $cell);
            self::assertStringEndsWith('ausschliesslich über diese Plattform entgegengenommen.', $cell);
        }

        $tables = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        self::assertCount(3, $tables);
        $rows = $tables[1]->block?->rows ?? [];
        foreach ([0, 1] as $column) {
            self::assertStringStartsWith('3 Die Höhe der Beiträge', $rows[0]->cells[$column]->text);
            self::assertStringStartsWith('4 Beiträge gemäss', $rows[1]->cells[$column]->text);
            self::assertStringStartsWith('5 Die Beiträge', $rows[2]->cells[$column]->text);
            self::assertStringStartsWith('6 ', $rows[3]->cells[$column]->text);
        }
    }

    /**
     * The same pages with one row rule drawn into the box of page 17, below its paragraph "5": every paragraph above it
     * is part of the cell, whatever white lines stand between them.
     */
    public function testARowRuleInTheBoxEndsWhatGoesBackToTheCell(): void
    {
        $result = $this->detect('23.5237.03', 16, 17, [new RuledLine(true, 395.0, 80.0, 800.0)]);

        $last = $this->lastRowOfTheFirstTable($result);
        self::assertStringContainsString("\n5 Die Beiträge", $last[0]);
        self::assertStringEndsWith('können beschränkt werden.', $last[1]);
        $tables = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        self::assertStringStartsWith('6 ', $tables[1]->block?->rows[0]->cells[0]->text ?? '');
    }

    /**
     * A comma is no sure sign: it counts only where its column is the only one that the box has text in.
     */
    public function testACommaJoinsOnlyTheOneColumnThatGoesOn(): void
    {
        $continuation = new TextCellContinuation(new LineJoiner());

        self::assertNull($continuation->join([new TableCell('Liste,'), new TableCell('Fertig.')], [[new TableCell('Herausforderungen'), new TableCell('Handlungsbedarf')]]));
        self::assertNotNull($continuation->join([new TableCell('Liste,'), new TableCell('Fertig.')], [[new TableCell('Telefon'), new TableCell('')]]));
    }

    /**
     * The reader asks once for the pages worth drawing, and once more for the pages after a grid that it did not get.
     */
    public function testThePageAfterAGridIsDrawnForItsBox(): void
    {
        $asked = [];
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-24.1692.01-p30-p31.xml');

        new PopplerXmlLayoutReader()->read($xml, function (array $pageIndexes) use (&$asked): array {
            $asked[] = $pageIndexes;

            return count($asked) === 1 ? [0 => $this->rulesOf('24.1692.01', 30)] : [];
        });

        self::assertSame([[0, 1], [1]], $asked);
    }

    public function testNoPageKeepsRulesWhenTheSecondRequestFallsShort(): void
    {
        $calls = 0;
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-24.1692.01-p30-p31.xml');
        $shortfall = RulesShortfall::ofThisReading('the time is used up');

        $layout = new PopplerXmlLayoutReader()->read($xml, function (array $pageIndexes) use (&$calls, $shortfall): array|RulesShortfall {
            return ++$calls === 1 ? [0 => $this->rulesOf('24.1692.01', 30)] : $shortfall;
        });

        self::assertSame($shortfall, $layout->ruledLinesShortfall);
        self::assertSame([], array_merge(...array_map(static fn(array $regions): array => array_values(array_filter($regions, static fn(Region $region): bool => $region->isRuledGrid)), $layout->columnRegions)));
    }

    /**
     * A box that only its columns tie to the grid above is no table of its own when text stands between the two.
     */
    public function testABoxBelowOtherTextThanTheTableStaysText(): void
    {
        $draft = StructureDraft::fromLayout($this->readLayout('24.1692.01', 30, 31));
        $items = array_values(array_filter($draft->items, static fn(FlowItem $item): bool => !str_starts_with($item->line?->text ?? '', 'Regierungsrat des Kantons') && !str_starts_with($item->line?->text ?? '', 'Seite ')));
        $firstOfTheSecondPage = array_find_key($items, static fn(FlowItem $item): bool => $item->pageIndex === 1);
        self::assertNotNull($firstOfTheSecondPage);
        array_splice($items, $firstOfTheSecondPage, 0, [FlowItem::ofBlock(TextBlock::paragraph('Dazwischen.'), 1)]);

        $result = new TextCellTableDetector(new TextCellRegionFinder(new TextCellRows(new LineJoiner())))->apply($draft->withItems($items));

        self::assertCount(1, array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        self::assertNotSame([], array_filter($this->textsOfTheLines($result), static fn(string $text): bool => str_starts_with($text, 'rungspräsident')));
    }

    /**
     * A box with a graphic is a dashboard or a layout of boxes, also with the column rules of the grid above.
     */
    public function testABoxThatHoldsAGraphicIsNoContinuation(): void
    {
        $asked = [];
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/gr-24.1692.01-p30-p31.xml');
        $page = new PopplerXmlLayoutReader()->readFragments($xml)[1];
        $gridAbove = array_values(array_filter($this->readLayout('24.1692.01', 30, 31, $asked)->columnRegions[0], static fn(Region $region): bool => $region->isRuledGrid))[0];
        $rules = $this->rulesOf('24.1692.01', 31);
        $refiner = new RuledGridRefiner();
        $box = $refiner->markContinuationOfGrid($page, [], $rules, $gridAbove);
        self::assertCount(1, $box);
        $graphic = new VectorRegion(0, $box[0]->top, $box[0]->columns[1]['left'], $box[0]->bottom, $box[0]->columns[1]['left'] + 100.0, 50, $rules->pageHeight);

        self::assertSame([], $refiner->markContinuationOfGrid($page, [], new PageRules($rules->pageHeight, $rules->lines, [$graphic]), $gridAbove));
    }

    /**
     * The box of a page that no cell goes on into stays what it was: the first cell of the table above ends its sentence.
     */
    public function testARowThatStartsAfterASentenceEndIsNotJoined(): void
    {
        $continuation = new TextCellContinuation(new LineJoiner());

        self::assertNull($continuation->join([new TableCell('Der erste Satz.'), new TableCell('')], [[new TableCell('Ein neuer Satz.'), new TableCell('')]]));
        self::assertNull($continuation->join([new TableCell('Die Liste'), new TableCell('')], [[new TableCell('a) erstens'), new TableCell('')]]));
        self::assertNull($continuation->join([new TableCell('Regie-'), new TableCell('')], [[new TableCell('rung')]]));
    }

    public function testTheParagraphsOfTheBoxGoIntoTheCellsOfTheRow(): void
    {
        $continuation = new TextCellContinuation(new LineJoiner());

        $row = $continuation->join(
            [new TableCell('Ab-'), new TableCell('Fertig.')],
            [[new TableCell('lauf der Frist.'), new TableCell('Neuer Absatz.')], [new TableCell('• Punkt'), new TableCell('')]],
        );

        self::assertSame(["Ablauf der Frist.\n• Punkt", "Fertig.\nNeuer Absatz."], array_map(static fn(TableCell $cell): string => $cell->text, $row ?? []));
    }

    /**
     * @return list<string>
     */
    private function lastRowOfTheFirstTable(StructureDraft $draft): array
    {
        $tables = array_values(array_filter($draft->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Table));
        $rows = $tables[0]->block?->rows ?? [];

        return array_map(static fn($cell): string => $cell->text, $rows[count($rows) - 1]->cells);
    }

    /**
     * @return list<string>
     */
    private function textsOfTheLines(StructureDraft $draft): array
    {
        return array_values(array_filter(array_map(static fn(FlowItem $item): ?string => $item->line?->text, $draft->items)));
    }

    /**
     * The two pages with their drawings, without the running header and footer, after the footnotes.
     *
     * @param list<RuledLine> $furtherRulesOfTheSecondPage
     */
    private function detect(string $document, int $first, int $second, array $furtherRulesOfTheSecondPage = []): StructureDraft
    {
        $asked = [];
        $draft = StructureDraft::fromLayout($this->readLayout($document, $first, $second, $asked, $furtherRulesOfTheSecondPage));
        $draft = $draft->withItems(array_values(array_filter($draft->items, static fn(FlowItem $item): bool => !str_starts_with($item->line?->text ?? '', 'Regierungsrat des Kantons') && !str_starts_with($item->line?->text ?? '', 'Grosser Rat des Kantons') && !str_starts_with($item->line?->text ?? '', 'Seite '))));
        $draft = new FootnoteExtractor(new LineJoiner())->apply($draft);

        return new TextCellTableDetector(new TextCellRegionFinder(new TextCellRows(new LineJoiner())))->apply($draft);
    }

    /**
     * @param list<list<int>> $asked the page indexes of every request for rules
     * @param list<RuledLine> $furtherRulesOfTheSecondPage
     */
    private function readLayout(string $document, int $first, int $second, array &$asked = [], array $furtherRulesOfTheSecondPage = []): PdfLayout
    {
        $xml = (string) file_get_contents(sprintf('%s/../../fixtures/layout/columns/gr-%s-p%d-p%d.xml', __DIR__, $document, $first, $second));
        $drawings = [$first, $second];

        return new PopplerXmlLayoutReader()->read($xml, function (array $pageIndexes) use ($document, $drawings, &$asked, $furtherRulesOfTheSecondPage): array {
            $asked[] = $pageIndexes;
            $rules = [];

            foreach ($pageIndexes as $pageIndex) {
                $drawn = $this->rulesOf($document, $drawings[$pageIndex]);
                $rules[$pageIndex] = $pageIndex === 1 ? new PageRules($drawn->pageHeight, [...$drawn->lines, ...$furtherRulesOfTheSecondPage], $drawn->graphics) : $drawn;
            }

            return $rules;
        });
    }

    private function rulesOf(string $document, int $page): PageRules
    {
        return new SvgDrawingReader()->readRuledLines((string) file_get_contents(sprintf('%s/../../fixtures/svg/gr-%s-page-%d.svg', __DIR__, $document, $page)));
    }
}
