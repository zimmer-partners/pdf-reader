<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Document\BlockKind;
use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PdfLayout;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\Profile;
use PdfReader\Structure\DocumentStructurer;
use PHPUnit\Framework\TestCase;

/**
 * What the measured column reading does with the text at the right of a table: cells, footnote references and the
 * tab labels of the page margin, on real pages (tests/fixtures/SOURCES.md).
 */
final class MeasuredMarginsTest extends TestCase
{
    public function testTheTabLabelsOfThePageMarginThatRecurOnOtherPagesAreDropped(): void
    {
        $pages = $this->readMeasured('bs-budget-2027-p47-p49.xml');

        foreach ($pages as $page) {
            foreach ($this->textsOfLines($page) as $text) {
                // "PD Dienstellen" in a sentence stays; the tab stands alone, doubled, or at the end of a row.
                self::assertDoesNotMatchRegularExpression('/PDPD|^PD$|\sPD$/', $text);
            }
        }
    }

    public function testNumbersNearTheOuterEdgesThatStandAtOnePlaceOnlyStay(): void
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/margins/gr-26.0720.01-bvb-gb-p5-p6-p11.xml');
        $texts = [];

        foreach (new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml)->pages as $page) {
            array_push($texts, ...$this->textsOfLines($page));
        }

        // A tram line number in the first column of a table and a page number of the table of contents.
        self::assertNotEmpty(preg_grep('/^2 Binningen Kronenplatz/', $texts));
        self::assertNotEmpty(preg_grep('/Verwaltungsrat 8$/', $texts));
    }

    public function testTheCellsRightOfTheEdgeWhereMostRowsOfATableEndStayInTheirRows(): void
    {
        $texts = $this->textsOfLines($this->readMeasured('bl-afp-2027-2030-p403.xml')[0]);

        self::assertContains('Hardwasser AG Aktiengesellschaft 8.1 41% 0.0 Wasserzins (Entnahmegebühr) 0.400 0.400 0.400 0.400', $texts);
    }

    public function testTheColumnsOfValuesBelowLongLabelsStayInTheirRows(): void
    {
        $texts = $this->textsOfLines($this->readMeasured('bs-budget-2027-p126.xml')[0]);

        // Label and values stand in one line, not the labels first and the values at the foot of the page.
        self::assertContains('Hohe Nachfrage Ortsverkehr Anzahl (Mio.) Einsteigende >= 116.0 118.7 120.1 122.1', $texts);
    }

    public function testAFootnoteReferenceRightOfARowOfATableStaysWithItsRow(): void
    {
        $document = DocumentStructurer::forProfile(Profile::standard(columnReading: ColumnReading::Measured))
            ->structure($this->readLayout('bs-budget-2027-p47-p49.xml'));

        $rows = [];

        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Table) {
                array_push($rows, ...array_map(
                    static fn(TableRow $row): string => implode(' | ', array_map(static fn(TableCell $cell): string => $cell->text, $row->cells)),
                    $block->rows,
                ));
            } else {
                self::assertDoesNotMatchRegularExpression('/^[\d ]+$/', $block->readableText(), 'a reference stands alone');
            }
        }

        self::assertContains('30 Personalaufwand | -6’250.3 | -6’302.4 | -6’492.8 | -190.4 | -3.0% | -242.5 | -3.9% | 1', $rows);
        self::assertContains('31 Sach- und Betriebsaufwand | -1’565.3 | -1’897.2 | -1’719.9 | 177.3 | 9.3% | -154.6 | -9.9% | 2', $rows);
    }

    public function testANumberSetAsLargeAsTheTextInAColumnOfItsOwnRightOfTheValuesIsAReference(): void
    {
        $lines = $this->readMeasured('bl-afp-2027-2030-p356.xml')[0]->lines;
        $rows = array_values(array_filter($lines, static fn(LayoutLine $line): bool => str_starts_with($line->text, 'ZV: Weiterbildung Lehrpersonen')));

        self::assertCount(1, $rows);
        $last = $rows[0]->runs[count($rows[0]->runs) - 1];
        self::assertSame(['1', true], [$last->text, $last->isMarginReference]);
    }

    public function testReferencesThatRepeatInTheirColumnKeepTheTableWhole(): void
    {
        $document = DocumentStructurer::forProfile(Profile::standard(columnReading: ColumnReading::Measured))
            ->structure($this->readLayout('bl-afp-2027-2030-p234.xml'));

        $rows = [];

        foreach ($document->blocks as $block) {
            if ($block->kind === BlockKind::Table) {
                array_push($rows, ...array_map(
                    static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells),
                    $block->rows,
                ));
            }
        }

        $references = [];

        foreach ($rows as $cells) {
            if (str_starts_with($cells[0], 'Aufbau intermediäre Strukturen') || str_starts_with($cells[0], 'Hospital at Home') || str_starts_with($cells[0], 'KTK 2026')) {
                $references[] = [mb_substr($cells[0], 0, 3), $cells[count($cells) - 1]];
            }
        }

        self::assertSame([['Auf', '1'], ['Hos', '2'], ['Hos', '2'], ['KTK', '1'], ['Hos', '']], $references);
    }

    public function testAFootnoteMarkBesideAValueInsideTheTableIsNoReferenceOfTheMargin(): void
    {
        $lines = $this->readMeasured('bs-budget-2027-p219.xml')[0]->lines;
        $rows = array_values(array_filter($lines, static fn(LayoutLine $line): bool => str_starts_with($line->text, 'Inkasso-Strafbefehle')));

        self::assertCount(1, $rows);
        self::assertSame([], array_values(array_filter($rows[0]->runs, static fn(LayoutRun $run): bool => $run->isMarginReference)));
    }

    /**
     * @return list<LayoutPage>
     */
    private function readMeasured(string $fixture): array
    {
        return $this->readLayout($fixture)->pages;
    }

    private function readLayout(string $fixture): PdfLayout
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/margins/' . $fixture);

        return new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml);
    }

    /**
     * @return list<string>
     */
    private function textsOfLines(LayoutPage $page): array
    {
        return array_map(static fn($line): string => $line->text, $page->lines);
    }
}
