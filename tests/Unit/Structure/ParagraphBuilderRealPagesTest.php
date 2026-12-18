<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\TableDetector;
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
        // right margin, set smaller, is the last thing of page 33 in the flow. The note is a block of its own (MarginGlossExtractor), so the
        // word is whole again.
        $texts = $this->textsOf('gr-26.5190.01-p31-p34');

        self::assertContains('Negativtrend bei der Laufzeit der Baugesuche', $texts);
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Zur Erläuterung gab die Bauherrschaft')
            && str_contains($text, 'Baugesuche. Diese hätten')));
    }

    public function testASentenceRunsOverAPageBreakIntoALineSetLikeTheLastOneThoughTheParagraphBeginsBold(): void
    {
        // gr-26.0939.01, pages 13 to 15, 20 and 21: the paragraph begins with a bold line that is not read as a heading
        // here, the text is regular on both sides of the page break.
        $texts = $this->textsOf('gr-26.0939.01-p13-p15-p20-p21');

        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_contains($text, 'Wintermonate unter Auflagen zugestimmt')));
    }

    public function testARegularLineCutIntoColumnsDoesNotEndAtTheDistanceOfARowOfColumnHeadings(): void
    {
        // bs-budget-2027, page 355: the column headings of a table, not bold, with "Beitrags-" and "periode" on two lines.
        // The standard profile reads this page as tables, so the lines only reach ParagraphBuilder without TableDetector.
        $texts = $this->textsOf('bs-budget-2027-p355', profile: Profile::standard()->withoutStage(TableDetector::class));

        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_contains($text, 'nicht Beitragsperiode summe')));
    }

    public function testAClauseNumberSetRaisedStartsAParagraphBelowAnArticleTitleWithoutSentenceEnd(): void
    {
        // gr-24.1692.01, page 30: "§ 25a Rücktritt ... von Mitgliedern des Regierungsrates" in italics, then the
        // clauses "1 Die ..." and "2 Bei ..." with raised small numbers.
        $texts = $this->textsOf('gr-24.1692.01-p30', 'headings');

        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_ends_with($text, 'von Mitgliedern des Regierungsrates')));
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, '1 Die Regierungspräsidentin oder der Regierungspräsident')));
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, '2 Bei Vorliegen besonderer Umstände')));
    }

    public function testTheLastEntryOfAListOfContentsDoesNotRunOverAPageBreakIntoTheTextOfTheNextPage(): void
    {
        // bs-budget-2027, PDF pages 94 to 98: the box "INHALT" of the BVD chapter ends page 96 with "BVD  Öffentlicher Verkehr (Globalbudget)  122"
        // (code, name and page number far apart, no sentence end), the preface begins page 97.
        $texts = $this->textsOf('bs-budget-2027-p94-p98', 'margin-glosses');

        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'BVD Öffentlicher Verkehr (Globalbudget) 122') && !str_contains($text, 'Im Juni')));
        self::assertEmpty(array_filter($texts, static fn(string $text): bool => str_contains($text, '122 Im Juni') || str_contains($text, '122 3.3 Bau')));
    }

    /**
     * @return list<string> the texts of the blocks
     */
    private function textsOf(string $fixture, string $directory = 'page-breaks', ?Profile $profile = null): array
    {
        $layout = new PopplerXmlLayoutReader()->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/' . $directory . '/' . $fixture . '.xml'));
        $document = DocumentStructurer::forProfile($profile ?? Profile::standard())->structure($layout);

        return array_values(array_map(static fn(TextBlock $block): string => $block->text, $document->blocks));
    }
}
