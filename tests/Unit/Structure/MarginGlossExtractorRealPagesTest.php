<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * Real pages of the budget report of the Finanzkommission (right-aligned glosses), of the report 26.5190.01 (left-aligned
 * glosses) and of the budget of Basel-Stadt (the tab "GERICHTE" and tables: no glosses).
 */
final class MarginGlossExtractorRealPagesTest extends TestCase
{
    public function testGlossesOfTheFinanzkommissionAreBlocksOfTheirOwnAndTheParagraphsAreWhole(): void
    {
        $blocks = $this->blocksOf('bs-fkom-budget-2027-p5-p14');
        $notes = $this->notesOf($blocks);

        self::assertSame([
            'Regierungsrat budgetiert ausgeglichenes Ergebnis',
            'Deutlich höhere Gewinnsteuern',
            'NFA 15 Mio. Fr. höher',
            'Selbstfinanzierungsgrad 58.4%',
            'Negativer Ausblick im Finanzplan',
            'Investitionsprogramm übersteigt budgetierten Plafond',
            'Grösste Investitionsvorhaben im Jahr 2027',
            'steigende Nettoschulden',
            'Nettoschuldenquote steigt um 0.3‰',
        ], $notes);

        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Der Regierungsrat budgetiert für das Jahr 2027') && str_contains($text, 'Betriebsaufwand von 6.1 Mrd.')));
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Die Einzahlungen in den Nationalen Finanzausgleich') && str_contains($text, 'in diesem Jahr')));
    }

    public function testANoteStandsBeforeTheParagraphItsFirstLineIsBeside(): void
    {
        $blocks = $this->blocksOf('bs-fkom-budget-2027-p5-p14');

        foreach ($blocks as $position => $block) {
            if ($block->customKind === TextBlock::MARGIN_NOTE && $block->text === 'Deutlich höhere Gewinnsteuern') {
                self::assertStringStartsWith('Der Regierungsrat rechnet im Budget 2027 mit deutlich höheren Gewinnsteuern', $blocks[$position + 1]->text);
                self::assertSame($block->pdfPage, $blocks[$position + 1]->pdfPage);

                return;
            }
        }

        self::fail('The note "Deutlich höhere Gewinnsteuern" was not found.');
    }

    public function testLeftAlignedGlossesOfSeveralLinesAreOneNote(): void
    {
        $notes = $this->notesOf($this->blocksOf('gr-26.5190.01-p23'));

        self::assertContains('2023: Neu drei Teams bei den Bauinspektorinnen und -inspektoren', $notes);
        self::assertContains('Ab 2022: Rückgang bei den neu eingereichten Baugesuchen', $notes);
    }

    public function testGlossesOfTwoNeighbouringBulletsAreTwoNotes(): void
    {
        $notes = $this->notesOf($this->blocksOf('gr-26.5190.01-p38'));

        self::assertContains('Schwelende Konflikte', $notes);
        self::assertContains('Problematische Arbeitsbeziehung zwischen Leiterin und Stellvertreterin', $notes);
    }

    public function testThePagesOfTheBudgetWithATabAndTablesHaveNoNotes(): void
    {
        $blocks = $this->blocksOf('bs-budget-2027-p267-p273');

        self::assertSame([], $this->notesOf($blocks));
        self::assertNotSame([], $blocks);
    }

    public function testTheNumbersOfAWideTableAreNoNotesAndTheTableStaysWhole(): void
    {
        $blocks = $this->blocksOf('bs-fkom-budget-2027-p50');
        $tables = array_values(array_filter($blocks, static fn(TextBlock $block): bool => $block->kind === BlockKind::Table));

        self::assertSame([
            'Personelle Ressourcen deutlich ausgebaut',
            'FKom formuliert Erwartungen',
            'Mehrbelastung von 1.6 Mio. Fr. erwartet',
        ], $this->notesOf($blocks));
        self::assertCount(1, $tables);
        self::assertSame(['Total', '323.8', '305.7'], array_map(static fn($cell): string => $cell->text, array_slice($tables[0]->rows[array_key_last($tables[0]->rows)]->cells, 0, 3)));
    }

    /**
     * @param list<TextBlock> $blocks
     *
     * @return list<string>
     */
    private function notesOf(array $blocks): array
    {
        return array_values(array_map(
            static fn(TextBlock $block): string => $block->text,
            array_filter($blocks, static fn(TextBlock $block): bool => $block->customKind === TextBlock::MARGIN_NOTE),
        ));
    }

    /**
     * @return list<TextBlock>
     */
    private function blocksOf(string $fixture): array
    {
        $layout = new PopplerXmlLayoutReader()->read((string) file_get_contents(__DIR__ . '/../../fixtures/layout/margin-glosses/' . $fixture . '.xml'));

        return array_values(DocumentStructurer::forProfile(Profile::standard())->structure($layout)->blocks);
    }
}
