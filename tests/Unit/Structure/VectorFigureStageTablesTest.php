<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\VectorRegion;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * A shaded box around the rows of a table is no graphic, whether the rows became a table or not (real page,
 * tests/fixtures/SOURCES.md).
 */
final class VectorFigureStageTablesTest extends TestCase
{
    public function testTheRowsOfValuesInAShadedBoxStayInTheText(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/margins/bs-budget-2027-p307.xml');
        $layout = new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml);
        // The two shaded boxes that SvgDrawingReader finds on the page.
        $boxes = [
            new VectorRegion(0, 479.88, 84.94, 699.35, 823.45, 9, $layout->pages[0]->height),
            new VectorRegion(0, 722.82, 84.94, 975.33, 823.70, 18, $layout->pages[0]->height),
        ];

        $document = DocumentStructurer::forProfile(Profile::standard(columnReading: ColumnReading::Measured))->structure($layout->withVectorRegions($boxes));

        $text = implode("\n", array_map(static fn(TextBlock $block): string => $block->readableText(), $document->blocks));
        self::assertStringContainsString('Neuzulassungen von Personenwagen', $text);
        self::assertStringContainsString('80’490', $text);
        self::assertNotContains(BlockKind::GraphicHint, array_map(static fn(TextBlock $block): BlockKind => $block->kind, $document->blocks));
    }
}
