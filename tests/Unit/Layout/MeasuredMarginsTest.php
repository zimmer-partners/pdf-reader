<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Layout;

use PdfReader\Layout\LayoutPage;
use PdfReader\Layout\PopplerXmlLayoutReader;
use PdfReader\Profile\ColumnReading;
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

    /**
     * @return list<LayoutPage>
     */
    private function readMeasured(string $fixture): array
    {
        $xml = (string) file_get_contents(__DIR__ . '/../../fixtures/layout/margins/' . $fixture);

        return new PopplerXmlLayoutReader(ColumnReading::Measured)->read($xml)->pages;
    }

    /**
     * @return list<string>
     */
    private function textsOfLines(LayoutPage $page): array
    {
        return array_map(static fn($line): string => $line->text, $page->lines);
    }
}
