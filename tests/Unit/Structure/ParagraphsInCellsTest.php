<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Structure;

use PdfReader\Document\TableCell;
use PdfReader\Document\TableRow;
use PdfReader\Layout\LayoutLine;
use PdfReader\Layout\LayoutRun;
use PdfReader\Layout\RunPiece;
use PdfReader\Structure\DrawnGridRows;
use PdfReader\Structure\ParagraphsInCells;
use PdfReader\Tests\Support\DrawnPageFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The cells of drawn grids on real pages (tests/fixtures/SOURCES.md).
 */
#[CoversClass(ParagraphsInCells::class)]
final class ParagraphsInCellsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, non-empty-list<int>, string}>
     */
    public static function provideCellsWithParagraphs(): iterable
    {
        yield 'a title and a clause with a raised number' => ['gr-26.1253.01', [8, 19], "Neu\n§ 57a Zugriff auf Daten der Kantonspolizei\n"];
        yield 'a paragraph after a short line that ends a sentence' => ['gr-25.2044.01', [37], "Planungsgrundlagen haben.\nDas schweizerische Verkehrsrecht"];
        yield 'the lines of a table in the cell' => ['gr-25.2044.01', [37], "\nHauptverkehrsstrasse (HVS) x x\nHauptsammelstrasse (HSS) x x\n"];
        yield 'a paragraph after a blank line below a full line' => ['gr-25.2044.01', [37], "Geoportal ersichtlich.\nInfolge der"];
        yield 'an explanation below a name with room beside it' => ['ff-it', [221], "sistemi di test\nServono a verificare"];
        yield 'a small letter below a line left out' => ['bl-afp-2027-2030', [296], "Beschluss Landrat\ngeplanter Vollzug"];
        yield 'sentences on lines of their own that are nearly as long as the others' => ['bgbl-2020-jstg', [93], "BI: [I]: P.\nGS: [II]: P.\nSP: [I]: R“."];
    }

    /**
     * @param non-empty-list<int> $pages
     */
    #[DataProvider('provideCellsWithParagraphs')]
    public function testAParagraphInACellStandsOnALineOfItsOwn(string $document, array $pages, string $expected): void
    {
        self::assertStringContainsString($expected, implode("\n\n", $this->textsOfCells($document, $pages)));
    }

    /**
     * @return iterable<string, array{string, non-empty-list<int>, string, string}>
     */
    public static function provideCellsOfWrappedLines(): iterable
    {
        yield 'a date below an indented first line' => ['bt-drs-19-25160', [131], '21 treten am 1. Juli 2021 in Kraft.', "am\n1. Juli"];
        yield 'a word cut at the end of a line, with a gap below it' => ['jorf-20230930-p000', [124], 'Eau chaude ou retour de condensats en circuit fermé', "cir-\ncuit"];
        yield 'a sentence that goes on below a gap' => ['jorf-20230930-p000', [136], 'système de gestion technique', "système de\ngestion"];
        yield 'an abbreviation, below which the next word had no room' => ['bl-afp-2027-2030', [343], 'Abw. VJ abs.', "Abw.\nVJ"];
        yield 'an abbreviation with room beside it' => ['bt-drs-19-25160', [115], '(BGBl. I S. …) [einsetzen:', "S.\n…"];
    }

    /**
     * @param non-empty-list<int> $pages
     */
    #[DataProvider('provideCellsOfWrappedLines')]
    public function testWrappedLinesOfACellStayTogether(string $document, array $pages, string $expected, string $torn): void
    {
        $texts = implode("\n\n", $this->textsOfCells($document, $pages));

        self::assertStringContainsString($expected, $texts);
        self::assertStringNotContainsString($torn, $texts);
    }

    public function testCodesUnderEachOtherAreEntriesHoweverCloseTheyStand(): void
    {
        $rows = DrawnGridRows::of(DrawnPageFixture::grid('bl-afp-2027-2030', 296), DrawnPageFixture::layout('bl-afp-2027-2030', 296)->pages[0]->lines) ?? [];

        self::assertSame(["Q2\nQ1", "Q3\nQ1", "Q3\nQ2", "Q2\nQ1"], array_map(static fn(TableRow $row): string => $row->cells[8]->text, array_slice($rows, 1)));
    }

    public function testTheRaisedNumberOfAClauseStartsAParagraph(): void
    {
        // gr-26.1253.01, page 8: the title is as long as the lines of the clause and less than a blank line above it.
        $lines = [
            new LayoutLine('§ 57a Zugriff auf Daten der Kantonspolizei', 17.0, true, 494.0, 438.0, 773.0, 15.0, [new LayoutRun('§ 57a Zugriff auf Daten der Kantonspolizei', 438.0, 773.0, true)]),
            new LayoutLine('1 Die Angehörigen der Staatsanwaltschaft gemäss', 17.0, false, 520.0, 438.0, 808.0, 15.0, [
                new LayoutRun('1', 438.0, 444.0, false, pieces: [new RunPiece('1', 438.0, 444.0, isRaisedNumber: true)]),
                new LayoutRun('Die Angehörigen der Staatsanwaltschaft gemäss', 444.0, 808.0, false),
            ]),
            new LayoutLine('§ 10 EG StPO sind im Rahmen ihrer polizeilichen', 17.0, false, 541.0, 438.0, 808.0, 15.0, [new LayoutRun('§ 10 EG StPO sind im Rahmen ihrer polizeilichen', 438.0, 808.0, false)]),
        ];

        self::assertSame([[1 => true]], ParagraphsInCells::findStarts([$lines], ['0+1']));
    }

    public function testASubitemBelowAFullLineStartsAParagraph(): void
    {
        $line = static fn(string $text, float $top): LayoutLine => new LayoutLine($text, 13.0, false, $top, 100.0, 400.0, 15.0, [new LayoutRun($text, 100.0, 400.0, false)]);

        self::assertSame([[1 => true]], ParagraphsInCells::findStarts([[$line('a) 80% des Gesamtbetrages stehen dem Fonds zu;', 100.0), $line('b) 20% des Gesamtbetrages stehen dem Fonds zu,', 117.0), $line('wobei 15 Millionen für Kooperationen im Bereich', 134.0)]], ['0+1']));
    }

    /**
     * @param non-empty-list<int> $pages
     *
     * @return list<string> of all grids of the first page
     */
    private function textsOfCells(string $document, array $pages): array
    {
        $layout = DrawnPageFixture::layout($document, ...$pages);
        $texts = [];

        foreach ($layout->drawnGrids as $grid) {
            $rows = $grid->pageIndex === 0 ? DrawnGridRows::of($grid, $layout->pages[0]->lines) ?? [] : [];
            array_push($texts, ...array_merge(...array_map(static fn(TableRow $row): array => array_map(static fn(TableCell $cell): string => $cell->text, $row->cells), $rows)));
        }

        return $texts;
    }
}
