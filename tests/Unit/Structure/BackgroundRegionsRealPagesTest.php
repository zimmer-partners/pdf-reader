<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * Real pages with their drawings through the layout reader and the standard profile (tests/fixtures/layout/columns and
 * tests/fixtures/svg): the text on colour boxes and tints is text of the document and not of a graphic.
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

    public function testTheLabelsOfABarChartOfRectanglesStayOut(): void
    {
        $document = $this->read('bl-afp-2027-2030-p76', ['bl-afp-2027-2030-page-76.svg']);
        $paragraphs = array_map(
            static fn(TextBlock $block): string => $block->text,
            array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Paragraph),
        );

        self::assertSame(1, $this->countGraphicHints($document));
        self::assertNotContains('20 –15', $paragraphs);
        self::assertStringNotContainsString('–10 41', implode("\n", $paragraphs));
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
        $layoutXml = (string) file_get_contents(self::FIXTURES . '/layout/columns/' . $layout . '.xml');
        self::assertSame(substr_count($layoutXml, '<page '), count($drawings), 'every page of ' . $layout . ' needs its drawing');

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

                foreach ($pageIndexes as $pageIndex) {
                    $rules[$pageIndex] = $drawingReader->readRuledLines($svgs[$pageIndex]);
                }

                return $rules;
            },
        );

        return DocumentStructurer::forProfile(Profile::standard())->structure($pages->withVectorRegions($regions));
    }
}
