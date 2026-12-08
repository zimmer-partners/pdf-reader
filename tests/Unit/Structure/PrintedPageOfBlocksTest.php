<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Layout\PageNumbers;
use PdfReader\Layout\PageNumberingScheme;
use PdfReader\Layout\PdfLayout;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\ListDetector;
use PdfReader\Structure\ParagraphBuilder;
use PdfReader\Structure\StructureDraft;
use PdfReader\Structure\StructureStage;
use PdfReader\Structure\TableBuilder;
use PdfReader\Structure\TableDetector;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * The blocks that the stages make keep the printed page of the page their first line stood on (internal, for the
 * stages that run later).
 */
final class PrintedPageOfBlocksTest extends TestCase
{
    public function testAParagraphKeepsThePrintedPageOfItsFirstLine(): void
    {
        $result = $this->applyOnPage(new ParagraphBuilder(new LineJoiner()), LayoutBuilder::bodyLines(['Erste Zeile des Absatzes', 'zweite Zeile des Absatzes'], 300.0));

        self::assertSame([7], $this->printedPages($result));
    }

    public function testAHeadingKeepsThePrintedPageOfItsLine(): void
    {
        $body = ['Der Regierungsrat beantragt dem Grossen Rat, den Ratschlag zu genehmigen und die Ausgaben zu bewilligen.'];
        $result = $this->applyOnPage(new HeadingDetector(), [
            LayoutBuilder::line('1. Begehren', 100.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines($body, 140.0),
            LayoutBuilder::line('2. Ausgangslage', 300.0, size: 21.0, bold: true),
            ...LayoutBuilder::bodyLines($body, 340.0),
        ]);

        self::assertSame(7, $result->items[0]->printedPage);
    }

    public function testATableKeepsThePrintedPageOfItsFirstLine(): void
    {
        $result = $this->applyOnPage(new TableDetector(new TableBuilder(new LineJoiner())), [
            LayoutBuilder::lineWithRuns([['Nr.', 94.0, 110.0], ['23/23/11.9G', 200.0, 290.0]], 100.0),
            LayoutBuilder::lineWithRuns([['Vom', 94.0, 120.0], ['07.06.2023', 200.0, 280.0]], 119.0),
            LayoutBuilder::lineWithRuns([['Basel,', 94.0, 130.0], ['7. Juni 2023', 200.0, 290.0]], 138.0),
        ]);

        self::assertSame([7], $this->printedPages($result));
    }

    public function testAListItemKeepsThePrintedPageOfItsFirstLine(): void
    {
        $result = $this->applyOnPage(new ListDetector(new LineJoiner()), [
            LayoutBuilder::lineWithRuns([['1.', 149.0, 164.0], ['Erster Punkt der Liste', 181.0, 716.0]], 200.0),
            LayoutBuilder::lineWithRuns([['2.', 149.0, 164.0], ['Zweiter Punkt der Liste', 181.0, 716.0]], 219.0),
        ]);

        self::assertSame([7, 7], $this->printedPages($result));
    }

    /**
     * @param list<\PdfReader\Layout\LayoutLine> $lines
     */
    private function applyOnPage(StructureStage $stage, array $lines): StructureDraft
    {
        $pageNumberingScheme = new PageNumberingScheme([], [new PageNumbers([], [7], 0)]);
        $layout = new PdfLayout([LayoutBuilder::page($lines)], pageNumberingScheme: $pageNumberingScheme);

        return $stage->apply(StructureDraft::fromLayout($layout));
    }

    /**
     * @return list<int|null>
     */
    private function printedPages(StructureDraft $draft): array
    {
        return array_map(static fn($item): ?int => $item->printedPage, $draft->items);
    }
}
