<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\ColumnReading;
use PHPUnit\Framework\TestCase;

/**
 * Pages whose columns the analysis calls unclear: sentences that go on within their column must not be woven into the
 * lines of the neighbour, rows of a table must stay whole.
 */
final class MeasuredSideBySideTest extends TestCase
{
    public function testACaptionBesideABoxIsReadColumnByColumn(): void
    {
        $lines = $this->readLinesOfPage('gr-25.2044.01-p11');

        $start = array_search('Abb. 4: Abhängigkeiten bei Projektierung und Einfüh-', $lines, true);

        self::assertNotFalse($start);
        self::assertSame(
            [
                'rung von Tempo 30 bei Überlagerung des Zielnetzes',
                'aus dem Konzept zur Motion und aus dem Projekt',
                'Strassenlärmsanierung',
                'dem Projekt Strassenlärmsanierung wie auch dem Zielnetz ge-',
                'mäss Motion',
            ],
            array_slice($lines, $start + 1, 5),
        );
    }

    public function testTheRowsOfATableWithoutRunningTextInEveryColumnStayWhole(): void
    {
        $lines = $this->readLinesOfPage('bl-afp-2027-2030-p160');

        self::assertContains('Programm Zukunftstag BL 2016 P P P', $lines);
        self::assertContains('Aktionsplan Gleichstellung BL 2026-2029 2026 P P P', $lines);
    }

    public function testEveryQuestionOfAGridKeepsItsAnswers(): void
    {
        $lines = $this->readLinesOfPage('gr-21.1729.02-p1-p2-p13', 2);

        $start = array_search('Auf welcher räumlichen Skala sind Veränderungen aufgrund', $lines, true);

        self::assertNotFalse($start);
        self::assertSame(
            [
                'der Umsetzung des Vorhabens zu erwarten?',
                '☐ lokal (Quartier/Stadtteil)',
                '☐ kantonal (Basel-Stadt)',
                '☐ regional (Agglomeration Basel)',
                '☐ grossräumig (> Agglomeration Basel)',
                'Zeitliche Skala der Auswirkungen',
            ],
            array_slice($lines, $start + 1, 6),
        );
    }

    public function testEveryRowOfAGoalsTableIsReadCellByCell(): void
    {
        $lines = $this->readLinesOfPage('gr-26.1326.01-p1-p28', 1);

        $start = array_search('VM1', $lines, true);

        self::assertNotFalse($start);
        self::assertSame(
            [
                'Mobilität',
                'Der Fahrzeugpark des Kantons ist 2030 fast voll-',
                'ständig emissionsfrei. Wo technisch möglich, wer-',
                'den lokal emissionsfreie Fahrzeuge beschafft.',
                'Anteil der lokal emissionsfreien Fahrzeuge',
                '(exkl. E-Bike) im Besitz der Verwaltung',
            ],
            array_slice($lines, $start + 1, 6),
        );
    }

    public function testCaptionsSideBySideAreReadOneByOne(): void
    {
        $lines = $this->readLinesOfPage('bl-afp-2027-2030-p3');

        $start = array_search('Volkswirtschafts-', $lines, true);

        self::assertNotFalse($start);
        self::assertSame(['und Gesundheits-', 'direktion'], array_slice($lines, $start + 1, 2));
    }

    public function testProfilesSideBySideAreReadOneByOneUpToTheirLastLine(): void
    {
        $lines = $this->readLinesOfPage('gr-26.0720.01-bvb-gb-p1-p3-p9', 2);

        $start = array_search('Leiter Unternehmensstab', $lines, true);

        self::assertNotFalse($start);
        self::assertSame(
            [
                'Marco Fuster',
                'Volkswirt (lic. rer. pol.)',
                'SKU Executive Management',
                'Programm (CAS-HSG), 1975',
                'Mitglied der Geschäftsleitung',
                'seit 23.10.2023',
                'Leiter Technik',
            ],
            array_slice($lines, $start + 1, 7),
        );
    }

    /**
     * @return list<string> the lines of a page of the fixture as the measured reading orders them
     */
    private function readLinesOfPage(string $name, int $pageIndex = 0): array
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $name . '.xml');
        $layout = new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml);

        return array_map(
            static fn(LayoutLine $line): string => implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $line->runs)),
            $layout->pages[$pageIndex]->lines,
        );
    }
}
