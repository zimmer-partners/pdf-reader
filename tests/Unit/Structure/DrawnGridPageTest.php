<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Structure\DrawnGridPage;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\UprightDrawnGrids;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every recorded page with its text and its drawing (tests/fixtures/SOURCES.md).
 */
final class DrawnGridPageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function provideRecordedPagesWithGrids(): iterable
    {
        foreach (glob(__DIR__ . '/../../fixtures/svg/*.svg') ?: [] as $drawing) {
            $isAPage = preg_match('/^(.+)-page-(\d+)\.svg$/', basename($drawing), $match) === 1;

            if ($isAPage && is_file(sprintf('%s/../../fixtures/layout/columns/%s-p%s.xml', __DIR__, $match[1], $match[2])) && DrawnPageFixture::layout($match[1], (int) $match[2])->drawnGrids !== []) {
                yield $match[1] . ' p' . $match[2] => [$match[1], (int) $match[2]];
            }
        }
    }

    /**
     * All grids of the page are read, also those that the rule of the stage leaves: what the tables take out of the lines
     * stands in their cells, after the rows and the columns from the text too, and the rest stays in the lines.
     */
    #[DataProvider('provideRecordedPagesWithGrids')]
    public function testNoLetterOfThePageIsLostOrDoubled(string $document, int $pageNumber): void
    {
        $draft = DrawnPageFixture::draft($document, $pageNumber);
        $grids = UprightDrawnGrids::of($draft);
        $page = new DrawnGridPage($draft->items, $grids);

        foreach ($grids as $grid) {
            $page->readTableOf($grid);
        }

        $itemsAfter = array_merge(...array_values(array_replace(array_map(static fn(FlowItem $item): array => [$item], $draft->items), $page->changedItems())));

        self::assertSame($this->lettersOf($draft->items), $this->lettersOf(array_values($itemsAfter)));
    }

    public function testAnAmountStandsInTheColumnItBelongsTo(): void
    {
        $draft = DrawnPageFixture::draft('gr-405350', 9);
        $grids = UprightDrawnGrids::of($draft);
        $page = new DrawnGridPage($draft->items, $grids);
        $page->readTableOf($grids[0]);
        $tables = array_values(array_filter(array_merge(...array_values($page->changedItems())), static fn(FlowItem $item): bool => $item->block !== null));

        self::assertSame(['Beitrag Kirchen', "35'883", "19'150", '17’020', "12'500", "12'500"], array_column($tables[0]->block->rows[6]->cells ?? [], 'text'));
    }

    /**
     * @param list<FlowItem> $items
     *
     * @return array<string, int> how often each letter, digit or sign stands in the items; without the hyphens, which a
     *                            joined word loses, and the signs of symbol fonts, which a cell writes in Unicode
     */
    private function lettersOf(array $items): array
    {
        $text = implode('', array_map($this->textOf(...), $items));
        $letters = array_count_values(mb_str_split((string) preg_replace('/[\s\p{Co}•\x{00AD}-]+/u', '', $text)));
        ksort($letters);

        return $letters;
    }

    private function textOf(FlowItem $item): string
    {
        if ($item->line !== null) {
            return $item->line->text;
        }

        $cells = array_merge(...array_map(static fn($row): array => $row->cells, $item->block->rows ?? []));

        return implode('', array_map(static fn(TableCell $cell): string => $cell->text, $cells));
    }
}
