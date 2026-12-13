<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * Where paragraphs end on real pages, from the layout through the standard profile.
 */
final class ParagraphBuilderRealPagesTest extends TestCase
{
    public function testAParagraphDoesNotRunOverAPageBreakIntoTheColumnHeadingsOfTheNextPage(): void
    {
        // gr-26.1253.01, pages 22 to 25 (22 and 23 give the body style): a synopsis whose bold column headings "Ausgangslage" and "Ratschlag August
        // 2026" stand at the top of page 25; the last cell of page 24 has no sentence end.
        $texts = $this->textsOf('gr-26.1253.01-p22-p25');

        self::assertContains('Ausgangslage Ratschlag August 2026', $texts);
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_ends_with($text, 'notwendigen Massnahmen')));
    }

    public function testTheColumnHeadingsDoNotGlueToACellFurtherDownOnTheirPage(): void
    {
        // gr-26.1253.01, page 29 (with 22 and 23 for the body style): below the column headings, "III." stands in the second column only.
        $texts = $this->textsOf('gr-26.1253.01-p22-p23-p29');

        self::assertContains('Ausgangslage Ratschlag August 2026', $texts);
        self::assertContains('III.', $texts);
    }

    public function testASentenceRunsOverAPageBreakWhenAMarginNoteInASmallerSizeComesLastOnThePage(): void
    {
        // gr-26.5190.01, pages 31 to 34 (the running header repeats): the word "Baugesuche" is hyphenated over the page break, and the note in the
        // right margin, set smaller, is the last thing of page 33 in the flow.
        $texts = $this->textsOf('gr-26.5190.01-p31-p34');

        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_contains($text, 'suche che. Diese hätten')));
    }

    /**
     * @return list<string> the texts of the blocks
     */
    private function textsOf(string $fixture): array
    {
        $layout = new PopplerXmlLayoutReader()->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/page-breaks/' . $fixture . '.xml'));
        $document = DocumentStructurer::forProfile(Profile::standard())->structure($layout);

        return array_values(array_map(static fn(TextBlock $block): string => $block->text, $document->blocks));
    }
}
