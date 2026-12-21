<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TextBlock;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PdfReader\Structure\SentenceEnd;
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

    public function testGlossesOnTheLeftOfTheBudgetPlanOfBaselLandschaftAreNotesAndTheTextBesideThemStaysWhole(): void
    {
        $blocks = $this->blocksOf('bl-afp-2027-2030-p41-p43');
        $notes = $this->notesOf($blocks);

        self::assertCount(9, $notes);
        self::assertStringStartsWith('Digitale Partizipationsformen; Aufbau kanto', $notes[0]);
        self::assertContains('Interessen des Kantons im Metropolitanraum Basel aktiv vertreten', $notes);
        self::assertContains('Assessmentcenter schliesst Lücke und entlastet Sozialhilfe', $notes);

        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Die im Kanton stimmberechtigten Personen sollen ihre politischen Rechte einfach, zeitgemäss')));
    }

    public function testAGlossWhoseSecondLineIsMostlyDigitsIsOneNote(): void
    {
        self::assertContains('Kantonsjubiläum 2032/33 «BL200»', $this->notesOf($this->blocksOf('bl-afp-2027-2030-p41-p43')));
    }

    public function testAPageWithFewLongRunsTakesTheEdgesOfThePageBesideIt(): void
    {
        self::assertContains('Finanzkommission prüft finanzrechtlichen Status aller Vorhaben', $this->notesOf($this->blocksOf('bs-fkom-budget-2027-p62-p63')));
    }

    public function testTheGlossOfTheLeftMarginOfTheBudgetOfBaselStadtIsANoteAndTheOrganisationChartIsNone(): void
    {
        self::assertSame([
            'Gesundheitsdepartement www.bs.ch/gd',
            'VORWORT',
            'Legislaturziel 1.1 Massnahmenpaket: Fach- und Arbeitskräftemangel entgegenwirken',
            'Umsetzung Pflegeinitiative www.bs.ch/gd/umsetzung-pflegeinitiative',
        ], $this->notesOf($this->blocksOf('bs-budget-2027-p183-p184')));
    }

    public function testAChapterOpeningPageTakesTheEdgesOfThePageThatAgreesNotOfTheNearestOneWithEdges(): void
    {
        // bs-budget-2027, PDF pages 94 to 98: page 96 (the lead of the BVD chapter, seven long runs) has the table page 94 and the
        // page 98 at the same distance; page 94 is set to other edges, so those of page 98 are taken and the gloss of the lead is a note.
        self::assertContains('Bau-und Verkehrsdepartement www.bs.ch/bvd', $this->notesOf($this->blocksOf('bs-budget-2027-p94-p98')));
    }

    public function testTheTitleAndTheCaptionOfAChartDoNotMoveTheEdgeOfTheText(): void
    {
        // bs-budget-2027, PDF page 16: the chart title (48 characters) stands far left of the text, the gloss beside the text
        // below the chart stood inside the edge that the title had moved and was woven into the paragraph.
        $blocks = $this->blocksOf('bs-budget-2027-p14-p16');

        self::assertContains('WEITERHIN HOHES INVESTITIONSNIVEAU', $this->notesOf($blocks));
        $texts = array_map(static fn(TextBlock $block): string => $block->text, $blocks);
        self::assertNotEmpty(array_filter($texts, static fn(string $text): bool => str_starts_with($text, 'Im Jahr 2027 sind Investitionen von 513 Mio. Franken geplant. Das Investitionsniveau ist nach wie vor hoch.') && str_ends_with($text, 'selbst finanzieren.')));
    }

    public function testABoldRowOfTotalsAboveAGlossIsNoRowOfColumnHeadingsAndTheGlossesOfTheNextPagesAreNotes(): void
    {
        // bs-budget-2027, PDF pages 327 to 331: the bold row "Total 256.3 0.0 256.3" of the table of the largest projects stood
        // above the gloss "BUSSYSTEM 2027" and was taken for the heading row of a table of two columns, which then went on over
        // the four pages after it, so none of their glosses was a note ("BUSSYSTEM 2027" itself is a single gloss of one line on
        // the left, which stays woven).
        $notes = $this->notesOf($this->blocksOf('bs-budget-2027-p327-p331'));

        foreach (['RAHMENAUSGABEN ERHALTUNG GLEISANLAGEN', 'STADTENTWICKLUNG UND ALLMENDINFRASTRUKTUR', 'INFORMATIK', 'BILDUNG'] as $note) {
            self::assertContains($note, $notes);
        }
    }

    public function testTheTitlesOfChartsInAColumnBesideTheTextAreNoNotes(): void
    {
        // bl-afp-2027-2030, PDF page 30: the charts fill the left half of the page beside the text of the right half; the
        // space left of the text is wider than the text, so it is no margin.
        self::assertSame([], $this->notesOf($this->blocksOf('bl-afp-2027-2030-p30')));
    }

    public function testTheTagsOfTheLeftMarginFarFromTheTextAreNotesWhereOthersOfThePageWrap(): void
    {
        $tagsOf331 = $this->notesOf($this->blocksOf('bs-budget-2027-p331'));

        self::assertContains('INFORMATIK', $tagsOf331);
        self::assertContains('BILDUNG', $tagsOf331);
        self::assertContains('GERICHTE', $this->notesOf($this->blocksOf('bs-budget-2027-p349')));
        self::assertContains('Biosicherheit www.bs.ch/mikroorganismen-gvo-biosicherheit', $this->notesOf($this->blocksOf('bs-budget-2027-p206')));
    }

    public function testASingleGlossFarFromTheTextIsANoteWhenItWraps(): void
    {
        self::assertSame(['Hundesteuer www.bs.ch/merkblatt-hundesteuer'], $this->notesOf($this->blocksOf('bs-budget-2027-p304-p306')));
        self::assertSame(['Legislaturplan www.bs.ch/regierungsrat/legislaturplan'], $this->notesOf($this->blocksOf('bs-budget-2027-p36-p38')));
        self::assertContains('Staatskanzlei www.bs.ch/regierungsrat/staatskanzlei', $this->notesOf($this->blocksOf('bs-budget-2027-p51-p53')));
    }

    public function testALongLineOfAGlossThatGoesOnIsPartOfTheNote(): void
    {
        self::assertContains(
            'Legislaturziel 2.1 Massnahmenpakete: Sicherheit im öffentlichen Raum erhöhen, Strafverfolgung starken und Justizvollzug modernisieren',
            $this->notesOf($this->blocksOf('bs-budget-2027-p216')),
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePagesWithoutGlosses(): iterable
    {
        yield 'axis labels of charts (bl-afp p26)' => ['bl-afp-2027-2030-p26'];
        yield 'a glossary of single lines (bl-afp p442)' => ['bl-afp-2027-2030-p442'];
        yield 'a glossary table under its column headings (25.2044.01)' => ['gr-25.2044.01-p36-p37'];
        yield 'a list of persons in four columns (bvb p9)' => ['gr-26.0720.01-bvb-gb-p9'];
        yield 'labels of a form (bs-budget p28)' => ['bs-budget-2027-p28'];
        yield 'the labels of a form (25.2064.01 p2)' => ['gr-25.2064.01-p2'];
        yield 'table labels (26.0645.01 p21)' => ['gr-26.0645.01-p21'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('providePagesWithoutGlosses')]
    public function testPagesThatOnlyLookLikeTheyHadGlossesHaveNone(string $fixture): void
    {
        self::assertSame([], $this->notesOf($this->blocksOf($fixture)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function providePagesWhereAStyleChangeInTheTextWasTakenForAParagraphStart(): iterable
    {
        yield 'a link of the margin set smaller, woven into the lines (p206)' => ['bs-budget-2027-p206'];
        yield 'a word that is split by the margin text (p216)' => ['bs-budget-2027-p216'];
        yield 'a bold lead-in set in the margin (p222)' => ['bs-budget-2027-p222'];
        yield 'a date at a line start under a margin heading (p247)' => ['bs-budget-2027-p247'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('providePagesWhereAStyleChangeInTheTextWasTakenForAParagraphStart')]
    public function testANoteNeverStandsInsideASentenceOfTheTextBesideIt(string $fixture): void
    {
        $blocks = $this->blocksOf($fixture);

        foreach ($blocks as $position => $block) {
            $before = $blocks[$position - 1] ?? null;
            $after = $blocks[$position + 1] ?? null;

            if ($block->customKind !== TextBlock::MARGIN_NOTE || $before === null || $after === null || $before->kind !== BlockKind::Paragraph || $after->kind !== BlockKind::Paragraph) {
                continue;
            }

            $tearsASentence = !SentenceEnd::isAt($before->text) || preg_match('/\p{L}-$/u', $before->text) === 1;
            self::assertFalse($tearsASentence, 'The note "' . $block->text . '" stands between "' . mb_substr($before->text, -40) . '" and "' . mb_substr($after->text, 0, 40) . '".');
        }

        self::assertNotSame([], $this->notesOf($blocks));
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
