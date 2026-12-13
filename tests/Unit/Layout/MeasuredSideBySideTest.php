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

    /**
     * @return list<string> the lines of the page as the measured reading orders them
     */
    private function readLinesOfPage(string $name): array
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/columns/' . $name . '.xml');
        $layout = new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml);

        return array_map(
            static fn(LayoutLine $line): string => implode(' ', array_map(static fn(LayoutRun $run): string => $run->text, $line->runs)),
            $layout->pages[0]->lines,
        );
    }
}
