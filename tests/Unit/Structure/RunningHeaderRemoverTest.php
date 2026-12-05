<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Tests\Support\LayoutBuilder;
use PdfReader\Layout\LayoutPage;
use PdfReader\Profile\Conventions;
use PdfReader\Structure\RunningHeaderRemover;
use PdfReader\Structure\StructureDraft;
use PHPUnit\Framework\TestCase;

final class RunningHeaderRemoverTest extends TestCase
{
    public function testRemovesAHeaderThatRepeatsOnThreePagesEvenWhenOtherPagesHaveNone(): void
    {
        // A merged document: the header sits on 3 of 6 pages.
        $pages = [];
        foreach ([true, true, true, false, false, false] as $hasHeader) {
            $lines = $hasHeader ? [LayoutBuilder::line('Regierungsrat des Kantons Basel-Stadt', 75.0, bold: true)] : [];
            $pages[] = LayoutBuilder::page([...$lines, ...LayoutBuilder::bodyLines(['Fliesstext hier'], 300.0)]);
        }

        $result = $this->remove($pages);

        self::assertNotContains('Regierungsrat des Kantons Basel-Stadt', $this->texts($result));
        self::assertCount(6, array_filter($this->texts($result), static fn(string $text): bool => $text === 'Fliesstext hier'));
    }

    public function testRemovesFootersThatDifferOnlyInTheirDigits(): void
    {
        $pages = [];
        foreach ([1, 2, 3, 4] as $number) {
            $pages[] = LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), LayoutBuilder::line("Seite $number/16", 1201.0, left: 747.0, height: 13.0)]);
        }

        self::assertNotContains('Seite 1/16', $this->texts($this->remove($pages)));
        self::assertSame(['Fliesstext', 'Fliesstext', 'Fliesstext', 'Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testRemovesAPlainPageNumberAtTheFootEvenInAShortDocument(): void
    {
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), LayoutBuilder::line('2', 1200.0, height: 13.0)])];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testReadsThePageNumberWordsFromTheConventions(): void
    {
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), LayoutBuilder::line('Page 3 of 7', 1200.0, height: 13.0)])];
        $english = new Conventions(pageWord: 'Page', pageOfWords: ['of']);

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages, $english)));
        self::assertSame(['Fliesstext', 'Page 3 of 7'], $this->texts($this->remove($pages)));
    }

    public function testRemovesANoteThatSharesTheFootLineWithALabelledPageNumberOfOtherConventions(): void
    {
        $footer = LayoutBuilder::lineWithRuns(
            [['Published on grosserrat.bs.ch', 94.0, 376.0], ['Page 1/8', 755.0, 808.0]],
            1201.0,
            height: 12.0,
        );
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer])];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages, new Conventions(pageWord: 'Page'))));
        self::assertSame(['Fliesstext', 'Published on grosserrat.bs.ch Page 1/8'], $this->texts($this->remove($pages)));
    }

    public function testKeepsARepeatedKindOfLabelOfOtherConventions(): void
    {
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), LayoutBuilder::line('Publiziert am 3. Juli', 1201.0, left: 94.0, height: 13.0), LayoutBuilder::line('Seite 3', 1201.0, left: 747.0, height: 13.0)])];

        self::assertSame(['Fliesstext', 'Publiziert am 3. Juli', 'Seite 3'], $this->texts($this->remove($pages, new Conventions(pageWord: 'Page'))));
    }

    public function testKeepsRepeatedTextOutsideTheHeaderAndFooterZones(): void
    {
        $pages = [];
        foreach ([1, 2, 3, 4] as $unused) {
            $pages[] = LayoutBuilder::page(LayoutBuilder::bodyLines(['Mit freundlichen Grüssen'], 500.0));
        }

        self::assertCount(4, $this->remove($pages)->items);
    }

    public function testKeepsAUniqueLineInTheHeaderZone(): void
    {
        $pages = [LayoutBuilder::page([LayoutBuilder::line('1. Begehren', 110.0, size: 20.0, bold: true), ...LayoutBuilder::bodyLines(['Text'], 300.0)])];

        self::assertContains('1. Begehren', $this->texts($this->remove($pages)));
    }

    public function testKeepsRepeatedLinesInADocumentOfTwoPages(): void
    {
        $pages = [];
        foreach ([1, 2] as $unused) {
            $pages[] = LayoutBuilder::page([LayoutBuilder::line('Kopfzeile', 75.0), ...LayoutBuilder::bodyLines(['Text'], 300.0)]);
        }

        self::assertContains('Kopfzeile', $this->texts($this->remove($pages)));
    }

    public function testCountsTrailingPagesWithoutTextForTheQuarterOfAllPages(): void
    {
        // 3 pages with text and a header, then 13 scanned pages without text: 3 of 16 pages are less than a quarter.
        $pages = [];
        foreach (range(1, 16) as $pageNumber) {
            $pages[] = LayoutBuilder::page($pageNumber <= 3 ? [LayoutBuilder::line('Kopfzeile', 75.0), ...LayoutBuilder::bodyLines(['Text'], 300.0)] : []);
        }

        self::assertContains('Kopfzeile', $this->texts($this->remove($pages)));
    }

    public function testRemovesANoteThatSharesTheFootLineWithThePageNumber(): void
    {
        // The first page of a letter of the Regierungsrat: the publication note stands left of "Seite 1/8".
        $footer = LayoutBuilder::lineWithRuns(
            [['Publiziert am 3. Juli 2026 auf: grosserrat.bs.ch', 94.0, 376.0], ['Seite 1/8', 755.0, 808.0]],
            1201.0,
            height: 12.0,
        );
        $pages = [LayoutBuilder::page([...LayoutBuilder::bodyLines(['Fliesstext'], 300.0), $footer])];

        self::assertSame(['Fliesstext'], $this->texts($this->remove($pages)));
    }

    public function testKeepsALineWithAPageNumberLikeEndOutsideTheFootZone(): void
    {
        $line = LayoutBuilder::lineWithRuns([['Total', 94.0, 140.0], ['12', 755.0, 780.0]], 500.0);
        $pages = [LayoutBuilder::page([$line])];

        self::assertSame(['Total 12'], $this->texts($this->remove($pages)));
    }

    public function testKeepsATextLineInTheFootZoneThatEndsInANumberOfItsOwnRun(): void
    {
        // The last rows of a table at the foot of a page: a label and a count, or two tram lines (26.0939.01), no page number.
        $count = LayoutBuilder::lineWithRuns([['Zwischentotal', 94.0, 200.0], ['12', 755.0, 780.0]], 1170.0);
        $lines = LayoutBuilder::lineWithRuns([['Riehenring', 94.0, 200.0], ['Pratteln', 300.0, 380.0], ['14 / 21', 755.0, 800.0]], 1190.0);
        $pages = [LayoutBuilder::page([$count, $lines])];

        self::assertSame(['Zwischentotal 12', 'Riehenring Pratteln 14 / 21'], $this->texts($this->remove($pages)));
    }

    /**
     * @param list<LayoutPage> $pages
     */
    private function remove(array $pages, Conventions $conventions = new Conventions()): StructureDraft
    {
        return (new RunningHeaderRemover($conventions))->apply(StructureDraft::fromLayout(LayoutBuilder::layout($pages)));
    }

    /**
     * @return list<string>
     */
    private function texts(StructureDraft $draft): array
    {
        return array_map(static fn($item): string => $item->line?->text ?? '', $draft->items);
    }
}
