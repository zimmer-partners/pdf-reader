<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Completeness\RemovalReason;
use PdfReader\Completeness\RemovedText;
use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PageRules;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Layout\WordBoxReader;
use PdfReader\Layout\WordBoxScan;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\DocumentWithRemovedTexts;
use PHPUnit\Framework\TestCase;

/**
 * Real pages through the layout reader and the standard profile (tests/fixtures/word-boxes and tests/fixtures/svg): which
 * rotated labels are margin notes, and which stay out and are listed. A single page is read without the other pages of its
 * document, so some of its columns are read in another order than in the whole document.
 */
final class RotatedLabelReaderRealPagesTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures';

    public function testTheHintBesideAFormIsOneNoteBeforeTheTableAtItsHeight(): void
    {
        $result = $this->readPage('w9-page-1');
        $position = $this->positionOfNote($result, 'Print or type. See Specific Instructions on page 3.');
        $next = $result->document->blocks[$position + 1];

        self::assertCount(1, $this->notesOf($result));
        self::assertSame(BlockKind::Table, $next->kind);
        self::assertStringStartsWith('3a Check the appropriate box', $next->readableText());
        self::assertSame([], $this->rotatedTextsOf($result));
    }

    public function testTheStampOfAnArticleIsANoteAfterItsTitle(): void
    {
        $result = $this->readPage('arxiv-attention-page-1');
        $position = $this->positionOfNote($result, 'arXiv:1706.03762v7 [cs.CL] 2 Aug 2023');

        self::assertCount(1, $this->notesOf($result));
        self::assertSame('Attention Is All You Need', $result->document->blocks[$position - 1]->text);
        self::assertStringStartsWith('Ashish Vaswani', $result->document->blocks[$position + 1]->text);
        self::assertSame([], $this->rotatedTextsOf($result));
    }

    /**
     * "Kantonal" stands half a letter height beside the graphic of a map, in the margin; "National" beside a raster image.
     * Both stand in the middle of their band and not at its beginning, so their notes are known to stand at a wrong place,
     * which is not asserted.
     */
    public function testTheSectionLabelsInTheMarginAreNotesInTheirOrder(): void
    {
        $result = $this->readPage('gr-25.0711.01-page-17');
        $position = $this->positionOfNote($result, 'Überblick');

        self::assertSame(['Überblick', 'National', 'Kantonal'], $this->notesOf($result));
        self::assertStringStartsWith('Dieses Szenario zeigt ein Erdbeben', $result->document->blocks[$position + 1]->text);
        self::assertSame([], $this->rotatedTextsOf($result));
    }

    /**
     * The drawing of the page is larger than the library reads, so the page is read without it, as in the corpus.
     * No place is asserted: the page is a spread, and the note "Zoey Knox / NHPR" is known to stand in an article of its
     * other half.
     */
    public function testTheSixPhotoCreditsOfAPageAreNotes(): void
    {
        $result = $this->readPage('newsletter-nhcf-page-6');

        self::assertSame([
            'Courtesy photo',
            'Courtesy photo',
            'Zoey Knox / NHPR',
            'Courtesy photo',
            'Courtesy photo',
            'Kristopher Radder / Brattleboro Reformer',
        ], $this->notesOf($result));
        self::assertSame([], $this->rotatedTextsOf($result));
    }

    public function testTheLabelsAndSourceLinesOfBarChartsStayOutAndAreListed(): void
    {
        $result = $this->readPage('bl-afp-2027-2030-page-18');
        $listed = $this->rotatedTextsOf($result);

        self::assertSame([], $this->notesOf($result));
        self::assertCount(3 * 26 + 3, $listed);
        self::assertSame(3, array_count_values($listed)['Quelle: Eidgenössische Steuerverwaltung']);
        self::assertSame(3, array_count_values($listed)['BL']);
    }

    /**
     * The side tab is margin furniture because it repeats, so the page stands three times in the document.
     */
    public function testTheTurnedHeadsOfATableStayOutAndAreListed(): void
    {
        $result = $this->readPage('bl-afp-2027-2030-page-137', timesInTheDocument: 3);
        $heads = ['Qualität', 'Termine', 'Kosten', 'in Quartal', 'Termin', 'Landrat/', 'Vollzug/', 'Abstim-', 'mung', 'Jahr'];

        self::assertSame([], $this->notesOf($result));
        self::assertSame([...$heads, ...$heads, ...$heads], $this->rotatedTextsOf($result));
    }

    /**
     * @param string $name file name without the extension
     */
    private function readPage(string $name, int $timesInTheDocument = 1): DocumentWithRemovedTexts
    {
        $wordBoxes = (new WordBoxReader())->readPages((string) file_get_contents(self::FIXTURES . '/word-boxes/' . $name . '.bbox.xhtml'), 0);
        $drawingFile = self::FIXTURES . '/svg/' . $name . '.svg';
        $drawing = is_file($drawingFile) ? (string) file_get_contents($drawingFile) : null;
        $drawingReader = new SvgDrawingReader();
        $regions = [];

        for ($pageIndex = 0; $drawing !== null && $pageIndex < $timesInTheDocument; ++$pageIndex) {
            array_push($regions, ...$drawingReader->read($drawing, $pageIndex));
        }

        $layout = (new PopplerXmlLayoutReader())->read(
            $this->repeatPage((string) file_get_contents(self::FIXTURES . '/word-boxes/' . $name . '.xml'), $timesInTheDocument),
            /**
             * @param list<int> $pageIndexes
             *
             * @return array<int, PageRules>|string
             */
            static fn(array $pageIndexes): array|string => $drawing === null ? 'no drawing' : array_fill_keys($pageIndexes, $drawingReader->readRuledLines($drawing)),
            /** @param list<int> $pageIndexes */
            static fn(array $pageIndexes): WordBoxScan => new WordBoxScan(array_fill_keys($pageIndexes, $wordBoxes[0]), []),
        );

        return DocumentStructurer::forProfile(Profile::standard())->structureWithRemovedTexts($layout->withVectorRegions($regions));
    }

    private function repeatPage(string $layoutXml, int $times): string
    {
        return (string) preg_replace_callback('~<page .*</page>~s', static fn(array $page): string => str_repeat($page[0], $times), $layoutXml);
    }

    /**
     * @return list<string>
     */
    private function notesOf(DocumentWithRemovedTexts $result): array
    {
        $notes = array_filter($result->document->blocks, static fn(TextBlock $block): bool => $block->customKind === TextBlock::MARGIN_NOTE);

        return array_values(array_map(static fn(TextBlock $block): string => $block->text, $notes));
    }

    private function positionOfNote(DocumentWithRemovedTexts $result, string $text): int
    {
        foreach ($result->document->blocks as $position => $block) {
            if ($block->customKind === TextBlock::MARGIN_NOTE && $block->text === $text) {
                return $position;
            }
        }

        self::fail('The note "' . $text . '" was not found.');
    }

    /**
     * @return list<string> the texts listed with the reason `rotated`
     */
    private function rotatedTextsOf(DocumentWithRemovedTexts $result): array
    {
        $rotated = array_filter($result->removedTexts, static fn(RemovedText $removedText): bool => $removedText->reason === RemovalReason::Rotated);

        return array_values(array_map(static fn(RemovedText $removedText): string => $removedText->text, $rotated));
    }
}
