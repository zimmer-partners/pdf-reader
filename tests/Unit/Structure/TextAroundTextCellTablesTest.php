<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * The lines that a table of text cells takes still tell how the page is set: the lines above a synopsis keep their
 * paragraphs.
 */
final class TextAroundTextCellTablesTest extends TestCase
{
    /**
     * 24.1692.01, page 38: the cover of the synopsis, a title and a block of numbers above the grid.
     */
    public function testTheTitleBlockAboveAGridKeepsItsLineBreaks(): void
    {
        $fixtures = __DIR__ . '/../../fixtures';
        $xml = (string) file_get_contents($fixtures . '/layout/columns/gr-24.1692.01-p38.xml');
        $layout = new PopplerXmlLayoutReader()->read($xml, static fn(array $pageIndexes): array => [0 => new SvgDrawingReader()->readRuledLines((string) file_get_contents($fixtures . '/svg/gr-24.1692.01-page-38.svg'))]);

        $blocks = DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);

        self::assertContains('Synopse', $texts);
        self::assertContains('Von diesem Geschäft tangierte Erlasse (SG Nummern)', $texts);
    }
}
