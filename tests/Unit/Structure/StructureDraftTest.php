<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberScheme;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

final class StructureDraftTest extends TestCase
{
    public function testItemsOfALayoutWithoutSchemeHaveNoPrintedPage(): void
    {
        $draft = StructureDraft::fromLayout(LayoutBuilder::layout([LayoutBuilder::page([LayoutBuilder::line('Text', 300.0)])]));

        self::assertNull($draft->items[0]->printedPage);
    }

    public function testItemsGetThePrintedPageOfTheirPageFromTheScheme(): void
    {
        $pages = [
            LayoutBuilder::page([LayoutBuilder::line('Erste', 300.0)]),
            LayoutBuilder::page([LayoutBuilder::line('Zweite', 300.0)]),
            LayoutBuilder::page([LayoutBuilder::line('Dritte', 300.0)]),
        ];
        $scheme = new PageNumberScheme([], [new PageNumbers(), new PageNumbers([], [7], 0), new PageNumbers([], [8], 0)]);

        $draft = StructureDraft::fromLayout(new PdfLayout($pages, pageNumberScheme: $scheme));

        self::assertSame([null, 7, 8], array_map(static fn($item): ?int => $item->printedPage, $draft->items));
    }

    public function testTheSchemeSurvivesTheWithMethods(): void
    {
        $scheme = new PageNumberScheme([], []);
        $draft = StructureDraft::fromLayout(new PdfLayout([LayoutBuilder::page([])], pageNumberScheme: $scheme));

        self::assertSame($scheme, $draft->withItems([])->withTitle('T')->withGraphicsWithoutText([])->pageNumberScheme);
    }
}
