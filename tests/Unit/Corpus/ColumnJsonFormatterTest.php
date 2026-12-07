<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\ColumnJsonFormatter;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PHPUnit\Framework\TestCase;

final class ColumnJsonFormatterTest extends TestCase
{
    public function testWritesTheRegionsAndTheSplitterColumnsOfEveryPageFromPageOne(): void
    {
        $regionsByPage = [
            [
                new Region(70.0, 120.5, [['left' => 99.0, 'right' => 798.0]], RegionKind::Single, 0, 1),
                new Region(130.0, 600.0, [['left' => 99.0, 'right' => 444.0], ['left' => 478.0, 'right' => 798.0]], RegionKind::TextColumns, 1, 10),
            ],
            [new Region(70.0, 400.0, [['left' => 1000.0, 'right' => 1700.0]], RegionKind::Table, 0, 5, 'right', 900.0)],
            [],
        ];

        $decoded = json_decode(ColumnJsonFormatter::json($regionsByPage, [2, 1, 1]), true);

        self::assertSame(
            [
                'pages' => [
                    [
                        'page' => 1,
                        'splitterColumns' => 2,
                        'regions' => [
                            ['top' => 70.0, 'bottom' => 120.5, 'kind' => 'single', 'half' => null, 'columns' => [[99.0, 798.0]]],
                            ['top' => 130.0, 'bottom' => 600.0, 'kind' => 'text-columns', 'half' => null, 'columns' => [[99.0, 444.0], [478.0, 798.0]]],
                        ],
                    ],
                    [
                        'page' => 2,
                        'splitterColumns' => 1,
                        'regions' => [['top' => 70.0, 'bottom' => 400.0, 'kind' => 'table', 'half' => 'right', 'columns' => [[1000.0, 1700.0]]]],
                    ],
                    ['page' => 3, 'splitterColumns' => 1, 'regions' => []],
                ],
            ],
            $decoded,
        );
    }

    public function testRefusesDifferentNumbersOfPages(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ColumnJsonFormatter::json([[]], [1, 1]);
    }
}
