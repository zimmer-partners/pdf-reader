<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Profile;

use PdfReader\Document\BlockKind;
use PdfReader\Document\CellAlignment;
use PdfReader\Document\Document;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Conventions;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Every stage that reads conventions must get them from Profile::standard(): each test runs a layout through the
 * stages of the standard profile built with other conventions and with the defaults, and the two results differ in
 * the way of this stage only.
 */
final class StandardProfileConventionsTest extends TestCase
{
    private const DOTS = ' ......................................... ';

    public function testThePageWordOfTheConventionsRemovesTheFootersThroughTheStandardProfile(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><pdf2xml producer="poppler" version="26.10.0">';
        foreach ([1, 2, 3] as $number) {
            $xml .= '<page number="' . $number . '" position="absolute" top="0" left="0" height="1262" width="892">'
                . '<fontspec id="0" size="11" family="ArialMT" color="#000000"/>'
                . '<text top="300" left="106" width="500" height="13" font="0">Fliesstext der Seite ' . $number . ' </text>'
                . implode('', array_map(static fn(int $row): string => '<text top="' . (320 + 20 * $row) . '" left="106" width="500" height="13" font="0">Weiterer Fliesstext Zeile ' . $row . ' </text>', range(0, 5)))
                . '<text top="1199" left="400" width="90" height="13" font="0">Page ' . $number . ' of 3 </text></page>';
        }
        $xml .= '</pdf2xml>';

        $custom = $this->custom();
        $withPageWord = DocumentStructurer::forProfile(Profile::standard($custom))->structure((new PopplerXmlLayoutReader(conventions: $custom))->read($xml));
        $withoutPageWord = DocumentStructurer::forProfile(Profile::standard())->structure((new PopplerXmlLayoutReader())->read($xml));

        self::assertStringNotContainsString('Page 2 of 3', implode(' ', $this->texts($withPageWord)));
        self::assertStringContainsString('Page 2 of 3', implode(' ', $this->texts($withoutPageWord)));
    }

    public function testTableOfContentsDetectorReadsTheTitles(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('contents', 110.0, size: 23.0, bold: true),
            $this->entry('Introduction', 1, 164.0),
            $this->entry('Background', 2, 193.0),
            $this->entry('Conclusion', 3, 222.0),
        ])]);

        $custom = $this->structure($layout, $this->custom());
        $default = $this->structure($layout);

        self::assertSame([BlockKind::TableOfContents], array_map(static fn(TextBlock $block): BlockKind => $block->kind, $custom->blocks));
        self::assertSame('contents', $custom->blocks[0]->text, 'the heading is taken as the title');
        self::assertGreaterThan(count($custom->blocks), count($default->blocks), 'the default conventions leave the word as a block of its own');
    }

    public function testTitleExtractorReadsTheBusinessNumber(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([...LayoutBuilder::bodyLines(['Motion betreffend Velowege in Basel 2024/123 Anzug von Jo Beispiel und Konsorten'], 300.0)])]);

        self::assertSame('Motion betreffend Velowege in Basel Anzug von Jo Beispiel und Konsorten', $this->structure($layout, $this->custom())->title);
        self::assertNull($this->structure($layout)->title);
    }

    public function testHeadingDetectorReadsTheBusinessNumber(): void
    {
        $layout = LayoutBuilder::layout([LayoutBuilder::page([
            LayoutBuilder::line('Motion betreffend Schaffung einer Fachstelle nach 2024/123', 100.0, bold: true),
            LayoutBuilder::line('dem Vorbild des Kantons Zürich', 119.0, bold: true),
            ...LayoutBuilder::bodyLines(['Der Kanton verfügt über eine Vielfalt von Angeboten.', 'Er unterstützt sie auch weiterhin mit Beiträgen.'], 160.0),
        ])]);

        $headings = static fn(Document $document): array => array_filter($document->blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Heading);

        self::assertSame([], $headings($this->structure($layout, $this->custom())));
        self::assertNotSame([], $headings($this->structure($layout)));
    }

    public function testTableBuilderReadsTheThousandsSeparators(): void
    {
        $rows = [
            ['Hardware', '1,533,000'],
            ['Software', '220,000'],
            ['Betrieb', '2,100,000'],
            ['Total', '3,853,000'],
        ];
        $lines = [];
        foreach ($rows as $index => [$label, $amount]) {
            $lines[] = LayoutBuilder::lineWithRuns([[$label, 99.0, 99.0 + 7.0 * strlen($label)], [$amount, 815.0 - 7.0 * strlen($amount), 815.0]], 300.0 + $index * LayoutBuilder::LINE_PITCH);
        }
        $layout = LayoutBuilder::layout([LayoutBuilder::page($lines)]);

        self::assertContains(CellAlignment::Right, $this->alignmentsOfTheSecondColumn($this->structure($layout, $this->custom())));
        self::assertNotContains(CellAlignment::Right, $this->alignmentsOfTheSecondColumn($this->structure($layout)));
    }

    private function custom(): Conventions
    {
        return new Conventions(
            pageWord: 'Page',
            pageOfWords: ['of'],
            contentsTitles: ['contents'],
            defaultContentsTitle: 'Contents',
            businessNumberPattern: '\d{4}\/\d{3}',
            thousandsSeparators: [','],
        );
    }

    private function structure(PdfLayout $layout, ?Conventions $conventions = null): Document
    {
        return DocumentStructurer::forProfile(Profile::standard($conventions ?? new Conventions()))->structure($layout);
    }

    /**
     * @return list<string>
     */
    private function texts(Document $document): array
    {
        return array_map(static fn(TextBlock $block): string => $block->text, $document->blocks);
    }

    private function entry(string $title, int $page, float $top): LayoutLine
    {
        return new LayoutLine($title . self::DOTS . $page, 11.0, false, $top, 94.0, 807.0, 15.0);
    }

    /**
     * @return list<CellAlignment>
     */
    private function alignmentsOfTheSecondColumn(Document $document): array
    {
        $alignments = [];
        foreach ($document->blocks as $block) {
            foreach ($block->rows as $row) {
                if (isset($row->cells[1])) {
                    $alignments[] = $row->cells[1]->alignment;
                }
            }
        }

        return $alignments;
    }
}
