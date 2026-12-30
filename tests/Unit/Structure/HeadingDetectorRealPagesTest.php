<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;
use PdfReader\Layout\DrawnGrid;
use PdfReader\Layout\OutlineEntry;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\HeadingDetector;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\DrawnPageFixture;

/**
 * Which lines are headings on real pages, from the layout through the standard profile.
 */
final class HeadingDetectorRealPagesTest extends TestCase
{
    public function testTheSecondLineOfAListItemIsNoHeadingThoughItIsSetLikeOne(): void
    {
        // gr-25.2044.01, pages 1 and 3 (page 3 gives the body style): the titles of the list are set large and bold, each over two or three lines.
        $blocks = $this->blocksOf('gr-25.2044.01-p1-p3');

        self::assertContains('Lea Steinle und Konsorten betreffend «Tempo 30 in der Erlenstrasse»', $this->textsOfKind($blocks, BlockKind::ListItem));
        self::assertContains('Brigitte Heilbronner und Konsorten betreffend «Tempo 30 in der ganzen Stadt Basel während der Nacht»', $this->textsOfKind($blocks, BlockKind::ListItem));
        self::assertContains('Berichte zu den Anzügen', $this->textsOfKind($blocks, BlockKind::Heading));
        self::assertEmpty(array_filter($this->textsOfKind($blocks, BlockKind::Heading), static fn(string $text): bool => str_starts_with($text, 'lenstrasse')));
    }

    public function testTheRestOfAWordHyphenatedInRunningTextIsNoHeadingThoughItIsBold(): void
    {
        // gr-25.1428.01, pages 5 and 6: "interreligiöse Betreiberge-" at the end of a regular line goes on in a bold line.
        $blocks = $this->blocksOf('gr-25.1428.01-p5-p6');

        self::assertEmpty(array_filter($this->textsOfKind($blocks, BlockKind::Heading), static fn(string $text): bool => str_starts_with($text, 'sellschaft')));
        self::assertNotEmpty(array_filter($this->textsOfKind($blocks, BlockKind::Paragraph), static fn(string $text): bool => str_contains($text, 'interreligiöse Betreibergesellschaft bzw.')));
    }

    public function testANumberedLineWithoutAHeadingStyleIsAHeadingWhenTheTableOfContentsListsIt(): void
    {
        // gr-26.1326.01, pages 6 (the table of contents of the annex) and 19: "3.3.3 Herausforderungen und
        // Handlungsbedarf" has the size of the body text and a bold font that pdftohtml does not report.
        $headings = array_values(array_filter($this->blocksOf('gr-26.1326.01-p6-p19'), static fn(TextBlock $block): bool => $block->kind === BlockKind::Heading));

        self::assertContains('[3] 3.3.3 Herausforderungen und Handlungsbedarf', array_map(static fn(TextBlock $block): string => '[' . $block->level . '] ' . $block->text, $headings));
    }

    public function testABoldLineInACellOfADrawnGridIsNoHeading(): void
    {
        // bl-afp-2027-2030, page 211: the bold header rows of the two plans; their titles stand above the grids.
        $headings = $this->headingsOf(DrawnPageFixture::draft('bl-afp-2027-2030', 211));

        self::assertSame(['INDIKATOREN', 'PROJEKTE', 'GESETZE'], $headings);
    }

    public function testABookmarkMakesNoHeadingOfALineInACellOfADrawnGrid(): void
    {
        $page = DrawnPageFixture::draft('ag-zofingen-er', 15);
        $draftWith = static fn(DrawnGrid ...$grids): StructureDraft => new StructureDraft(
            $page->items,
            [new OutlineEntry('Kremer Franziska SP X', 1, 0)],
            regionsJudgedAsGraphics: [],
            drawnGrids: array_values($grids),
        );

        self::assertSame(['Kremer Franziska SP X'], $this->headingsOf($draftWith()));
        self::assertSame([], $this->headingsOf($draftWith(...$page->drawnGrids)));
    }

    public function testABoldLineInACellOfADrawnGridStillShowsTheStyleOfTheHeadings(): void
    {
        // gr-26.1253.01, pages 8 and 19: the only two lines of their style. "§ 57a Zugriff auf Daten der Kantonspolizei"
        // stands in a cell on page 8 and "Beilagen" on page 19, where nothing is drawn.
        $draft = StructureDraft::fromLayout(DrawnPageFixture::layout('gr-26.1253.01', 8, 19));

        self::assertSame(['8. Antrag', 'Beilagen'], $this->headingsOf($draft));
    }

    public function testAWrappedEntryInsideATableOfContentsIsNoHeading(): void
    {
        // gr-26.1326.01, page 6: the entry "3. Treibhausgasemissionen ... je / Handlungsfeld ..... 4" wraps in the middle
        // of the table of contents, and its first line is set large.
        $blocks = $this->blocksOf('gr-26.1326.01-p6-p19');
        $contents = array_values(array_filter($blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::TableOfContents));

        self::assertEmpty(array_filter($this->textsOfKind($blocks, BlockKind::Heading), static fn(string $text): bool => str_contains($text, 'Massnahmenumsetzung je')));
        self::assertCount(1, $contents);
        self::assertContains('3. Treibhausgasemissionen, Zielerreichung und Massnahmenumsetzung je Handlungsfeld', array_map(static fn($entry): string => $entry->title, $contents[0]->entries));
    }

    /**
     * @return list<TextBlock>
     */
    private function blocksOf(string $fixture): array
    {
        $layout = new PopplerXmlLayoutReader()->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/headings/' . $fixture . '.xml'));

        return DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks;
    }

    /**
     * @param list<TextBlock> $blocks
     *
     * @return list<string>
     */
    private function textsOfKind(array $blocks, BlockKind $kind): array
    {
        return array_values(array_map(
            static fn(TextBlock $block): string => $block->text,
            array_filter($blocks, static fn(TextBlock $block): bool => $block->kind === $kind),
        ));
    }

    /**
     * @return list<string>
     */
    private function headingsOf(StructureDraft $draft): array
    {
        $headings = array_filter(new HeadingDetector()->apply($draft)->items, static fn(FlowItem $item): bool => $item->isHeading());

        return array_values(array_map(static fn(FlowItem $item): string => $item->block->text ?? '', $headings));
    }
}
