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
