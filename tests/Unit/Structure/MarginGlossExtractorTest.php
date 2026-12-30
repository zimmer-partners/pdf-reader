<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\BlockKind;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\Region;
use PdfReader\Layout\RegionKind;
use PdfReader\Structure\FlowItem;
use PdfReader\Structure\LineJoiner;
use PdfReader\Structure\MarginGlossExtractor;
use PdfReader\Structure\StructureDraft;
use PdfReader\Tests\Support\LayoutBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Made up pages with the positions of the glosses of the budget report of Basel-Stadt (bs-fkom page 14: body text up to
 * 664, glosses right aligned up to 807) and of the report 26.5190.01 (left aligned glosses at 701).
 */
final class MarginGlossExtractorTest extends TestCase
{
    public function testTakesAGlossBesideTheFirstLineOfAParagraphOutOfTheText(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Zu den finanziell bedeutendsten Vorhaben des Jahres zählen', 128.0, 664.0], ['Grösste Investitions-', 692.0, 804.0]],
            1 => [['2027 (87.9 Mio. Franken), die Rahmenausgaben und weitere', 128.0, 664.0], ['vorhaben im Jahr 2027', 678.0, 807.0]],
            2 => [['(31.4 Mio. Franken), die Sanierung des Schulhauses am Rhein.', 128.0, 660.0]],
        ], 12));

        self::assertSame([
            'margin-note: Grösste Investitionsvorhaben im Jahr 2027',
            'Zu den finanziell bedeutendsten Vorhaben des Jahres zählen',
            '2027 (87.9 Mio. Franken), die Rahmenausgaben und weitere',
            '(31.4 Mio. Franken), die Sanierung des Schulhauses am Rhein.',
        ], array_slice($this->describe($result), 0, 4));
    }

    public function testKeepsTheLinesOfTheGlossWithoutTheTextBesideThem(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Zu den finanziell bedeutendsten Vorhaben des Jahres zählen', 128.0, 664.0], ['Grösste Investitions-', 692.0, 804.0]],
            1 => [['2027 (87.9 Mio. Franken), die Rahmenausgaben und weitere', 128.0, 664.0], ['vorhaben im Jahr 2027', 678.0, 807.0]],
            2 => [['(31.4 Mio. Franken), die Sanierung des Schulhauses am Rhein.', 128.0, 660.0]],
        ], 12));

        self::assertSame(
            [['Grösste Investitions-', 692.0], ['vorhaben im Jahr 2027', 678.0]],
            array_map(static fn(FlowItem $item): array => [$item->line?->text, $item->line?->left], $result->linesOfMarginNotes),
        );
    }

    public function testAGlossBesideTheMiddleOfAParagraphStandsBeforeTheParagraphSoNoneIsTorn(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Der vom Regierungsrat budgetierte Saldo der Rechnung beträgt', 128.0, 664.0]],
            1 => [['gegenüber dem Vorjahr eine deutliche Verbesserung, wie die', 128.0, 664.0], ['steigende', 751.0, 808.0]],
            2 => [['Nettoschulden ergeben, die in den kommenden Jahren sinken.', 128.0, 664.0], ['Nettoschulden', 725.0, 807.0]],
        ], 12));
        $described = $this->describe($result);

        self::assertSame('margin-note: steigende Nettoschulden', $described[0]);
        self::assertSame('Der vom Regierungsrat budgetierte Saldo der Rechnung beträgt', $described[1]);
        self::assertSame('gegenüber dem Vorjahr eine deutliche Verbesserung, wie die', $described[2]);
    }

    public function testAGlossLongerThanTheTextBesideItTakesTheLinesBelowIt(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Damit auch bei Projektverzögerungen oder anderen Gründen mehr', 128.0, 664.0], ['Investitionsprogramm', 686.0, 807.0]],
            1 => [['möglichst der gesamte zur Verfügung stehende Betrag auch', 128.0, 664.0], ['übersteigt budgetierten', 678.0, 807.0]],
            2 => [['ausgeschöpft werden kann.', 128.0, 330.0], ['Plafond', 762.0, 807.0]],
        ], 12));
        $described = $this->describe($result);

        self::assertSame('margin-note: Investitionsprogramm übersteigt budgetierten Plafond', $described[0]);
        self::assertContains('ausgeschöpft werden kann.', $described);
    }

    public function testAGlossLineWithNothingBesideItIsPartOfTheGlossAboveAndLeavesNoLine(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Damit auch bei Projektverzögerungen oder anderen Gründen mehr', 128.0, 664.0], ['Investitionsprogramm', 686.0, 807.0]],
            1 => [['möglichst der gesamte zur Verfügung stehende Betrag auch', 128.0, 664.0], ['übersteigt budgetierten', 678.0, 807.0]],
            2 => [['Plafond', 762.0, 807.0]],
        ], 12));
        $described = $this->describe($result);

        self::assertSame('margin-note: Investitionsprogramm übersteigt budgetierten Plafond', $described[0]);
        self::assertNotContains('Plafond', $described);
        self::assertCount(1 + 12 - 1, $described);
    }

    public function testAGlossAtTheTopOfAPageStandsBeforeTheParagraphThatBeganOnThePageBeforeAndTakesItsPage(): void
    {
        $body = static fn(float $top): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und geht', 128.0, 664.0]], $top, 17.0, 18.0);
        $glossed = static fn(float $top, string $gloss): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['erwarteten höheren Zahlungen des Steueramts an andere Betreibungsämter', 128.0, 664.0], [$gloss, 726.0, 807.0]], $top, 17.0, 18.0);
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page([LayoutBuilder::lineWithRuns([['Das Ende des Absatzes davor.', 128.0, 300.0]], 200.0, 17.0, 18.0), $body(219.0), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0), $body(352.0), $body(371.0)]),
            LayoutBuilder::page([$glossed(200.0, 'Leicht höhere'), $glossed(219.0, 'Abschreibungen'), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0)]),
        ]);

        $result = $this->extract($layout);
        $note = $result->items[1];

        self::assertSame('Leicht höhere Abschreibungen', $note->block?->text);
        self::assertSame(0, $note->pageIndex);
        self::assertSame(11, array_search(true, array_map(static fn($item): bool => $item->pageIndex === 1, $result->items), true));
    }

    public function testAGlossAtTheTopOfThePageAfterAnEmptiedScanPageStandsBeforeItsOwnLine(): void
    {
        $body = static fn(float $top): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und geht', 128.0, 664.0]], $top, 17.0, 18.0);
        $glossed = static fn(float $top, string $gloss): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['erwarteten höheren Zahlungen des Steueramts an andere Betreibungsämter', 128.0, 664.0], [$gloss, 726.0, 807.0]], $top, 17.0, 18.0);
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page([LayoutBuilder::lineWithRuns([['Das Ende des Absatzes davor.', 128.0, 300.0]], 200.0, 17.0, 18.0), $body(219.0), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0), $body(352.0), $body(371.0)]),
            LayoutBuilder::page([LayoutBuilder::lineWithRuns([['Annexe 1', 128.0, 200.0]], 200.0, 17.0, 18.0)]),
            LayoutBuilder::page([$glossed(200.0, 'Leicht höhere'), $glossed(219.0, 'Abschreibungen'), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0)]),
        ])->withoutTheContentOfPages([2]);

        $result = $this->extract($layout);
        $notes = array_values(array_filter($result->items, static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Custom));
        $positionOfTheNote = array_search(true, array_map(static fn(FlowItem $item): bool => $item->block?->kind === BlockKind::Custom, $result->items), true);

        self::assertCount(1, $notes);
        self::assertSame('Leicht höhere Abschreibungen', $notes[0]->block?->text);
        self::assertSame(2, $notes[0]->pageIndex, 'the paragraph of page 1 does not go on over the scan page');
        self::assertSame(10, $positionOfTheNote, 'the note stands before the first line of page 3, not before the paragraph of page 1');
    }

    public function testAGlossAtTheTopOfThePageAfterAnEmptyPageStandsBeforeTheParagraphOfThePageBefore(): void
    {
        $body = static fn(float $top): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und geht', 128.0, 664.0]], $top, 17.0, 18.0);
        $glossed = static fn(float $top, string $gloss): \PdfReader\Layout\LayoutLine => LayoutBuilder::lineWithRuns([['erwarteten höheren Zahlungen des Steueramts an andere Betreibungsämter', 128.0, 664.0], [$gloss, 726.0, 807.0]], $top, 17.0, 18.0);
        $layout = LayoutBuilder::layout([
            LayoutBuilder::page([LayoutBuilder::lineWithRuns([['Das Ende des Absatzes davor.', 128.0, 300.0]], 200.0, 17.0, 18.0), $body(219.0), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0), $body(352.0), $body(371.0)]),
            LayoutBuilder::page([]),
            LayoutBuilder::page([$glossed(200.0, 'Leicht höhere'), $glossed(219.0, 'Abschreibungen'), $body(238.0), $body(257.0), $body(276.0), $body(295.0), $body(314.0), $body(333.0)]),
        ]);

        $result = $this->extract($layout);
        $note = $result->items[1];

        self::assertSame('Leicht höhere Abschreibungen', $note->block?->text);
        self::assertSame(0, $note->pageIndex, 'the paragraph of page 1 goes on over the empty page');
    }

    public function testAGlossWithANumberAndAWordIsTakenButANumberAloneIsNot(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Gegenüber dem Vorjahr sinken die Nettoschulden um einen Betrag', 128.0, 664.0], ['grad 58.4%', 741.0, 807.0]],
            2 => [['Die Selbstfinanzierung der Investitionen nimmt weiter deutlich zu', 128.0, 664.0], ['Neu: 500m2 Fläche', 712.0, 807.0]],
            5 => [['Eine weitere Zeile im Haupttext der Seite, die lang genug ist.', 128.0, 664.0], ['58.4%', 741.0, 807.0]],
        ], 12));
        $described = $this->describe($result);

        self::assertContains('margin-note: grad 58.4%', $described);
        self::assertContains('margin-note: Neu: 500m2 Fläche', $described);
        self::assertContains('Eine weitere Zeile im Haupttext der Seite, die lang genug ist. 58.4%', $described);
    }

    public function testLeftAlignedGlossesAreTakenToo(): void
    {
        $result = $this->extract($this->bodyPage([
            0 => [['Die Geschäftsprüfungskommission hat im Berichtsjahr die Arbeit', 128.0, 664.0], ['Aufgaben der GPK', 701.0, 800.0]],
            2 => [['Im Frühjahr wurde der Bericht zum Jahresablauf diskutiert.', 128.0, 640.0], ['Besuche', 701.0, 760.0]],
        ], 12));

        self::assertSame('margin-note: Aufgaben der GPK', $this->describe($result)[0]);
        self::assertContains('margin-note: Besuche', $this->describe($result));
    }

    public function testAPageWithOneGlossLineStaysAsItIs(): void
    {
        $this->assertUntouched($this->bodyPage([
            0 => [['Die Geschäftsprüfungskommission hat im Berichtsjahr die Arbeit', 128.0, 664.0], ['Aufgaben der GPK', 701.0, 800.0]],
        ], 12));
    }

    public function testARowOfATableWithAShortNumberCellIsNoGloss(): void
    {
        $this->assertUntouched($this->bodyPage([
            0 => [['Beitrag an die Organisation für kulturelle Veranstaltungen', 128.0, 664.0], ['1’250', 700.0, 760.0]],
            1 => [['Beitrag an die Organisation für sportliche Veranstaltungen', 128.0, 664.0], ['2’300', 700.0, 760.0]],
        ], 12));
    }

    public function testALineInATableRegionIsNoGloss(): void
    {
        $page = $this->bodyPage([
            0 => [['Beitrag an die Organisation für kulturelle Veranstaltungen', 128.0, 664.0], ['Kultur', 701.0, 760.0]],
            1 => [['Beitrag an die Organisation für sportliche Veranstaltungen', 128.0, 664.0], ['Sport', 701.0, 760.0]],
        ], 12);

        $this->assertUntouched(LayoutBuilder::withColumnRegions($page, [[new Region(150.0, 400.0, [['left' => 128.0, 'right' => 760.0]], RegionKind::Table, 0, 2)]]));
    }

    public function testASideTabAloneIsNoGloss(): void
    {
        $this->assertUntouched($this->bodyPage([0 => [['GERICHTE', 850.0, 880.0]]], 12));
    }

    public function testAGlossWithAFootnoteMarkerStaysWhereItIs(): void
    {
        $this->assertUntouched($this->bodyPage([
            0 => [['Die Geschäftsprüfungskommission hat im Berichtsjahr die Arbeit', 128.0, 664.0], ["Aufgaben\u{E000}1\u{E001}", 701.0, 800.0]],
            2 => [['Im Frühjahr wurde der Bericht zum Jahresablauf diskutiert.', 128.0, 640.0], ['Besuche', 701.0, 760.0]],
        ], 12));
    }

    /**
     * A page of $count body lines; the lines named in $special are built from the runs given (text, left, right) instead.
     *
     * @param array<int, non-empty-list<array{0: string, 1: float, 2: float}>> $special
     */
    private function bodyPage(array $special, int $count): PdfLayout
    {
        $lines = [];
        $top = 200.0;

        for ($index = 0; $index < $count; ++$index) {
            $lines[] = isset($special[$index])
                ? LayoutBuilder::lineWithRuns($special[$index], $top + $index * 19.0, 17.0, 18.0)
                : LayoutBuilder::lineWithRuns([['Ein Satz Text, der fast bis zum rechten Rand der Seite reicht und weitergeht.', 128.0, 664.0]], $top + $index * 19.0, 17.0, 18.0);
        }

        return LayoutBuilder::layout([LayoutBuilder::page($lines)]);
    }

    private function extract(PdfLayout $layout): StructureDraft
    {
        return (new MarginGlossExtractor(new LineJoiner()))->apply(StructureDraft::fromLayout($layout));
    }

    private function assertUntouched(PdfLayout $layout): void
    {
        self::assertSame($this->describe(StructureDraft::fromLayout($layout)), $this->describe($this->extract($layout)));
    }

    /**
     * @return list<string>
     */
    private function describe(StructureDraft $draft): array
    {
        return array_map(
            static fn(FlowItem $item): string => $item->block !== null
                ? ($item->block->kind === BlockKind::Custom ? $item->block->customKind . ': ' : $item->block->kind->value . ': ') . $item->block->text
                : ($item->line->text ?? ''),
            $draft->items,
        );
    }
}
