<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Render;

use InvalidArgumentException;
use PdfReader\Render\Labels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LabelsTest extends TestCase
{
    public function testTheDefaultIsGerman(): void
    {
        $labels = Labels::german();

        self::assertEquals(new Labels(), $labels);
        self::assertSame('Fussnoten', $labels->footnotes);
        self::assertSame('Tabelle 3', $labels->nameTable(3));
        self::assertSame('Fussnote 2', $labels->nameFootnoteReference('2'));
        self::assertSame('Abbildung im PDF, Seite 17', $labels->nameHintAtPdfPage('Abbildung', 17));
    }

    public function testEnglishHasEveryTextOfItsOwn(): void
    {
        $english = Labels::english();

        self::assertSame('Footnotes', $english->footnotes);
        self::assertSame('Table 3', $english->nameTable(3));
        self::assertSame('Footnote 2', $english->nameFootnoteReference('2'));
        self::assertSame('Figure in PDF, page 17', $english->nameHintAtPdfPage($english->figureSingular, 17));
        self::assertNotEquals(Labels::german(), $english);
    }

    public function testASingleTextCanBeReplacedByName(): void
    {
        $labels = new Labels(footnotes: 'Notes');

        self::assertSame('Notes', $labels->footnotes);
        self::assertSame('Inhalt', $labels->tableOfContents);
    }

    public function testAPlaceholderInsideATextIsNotFilledIn(): void
    {
        $labels = new Labels(figureSingular: 'Bild {page}');

        self::assertSame('Bild {page} im PDF, Seite 5', $labels->nameHintAtPdfPage('Bild {page}', 5));
    }

    /**
     * @param array<string, string> $arguments
     */
    #[DataProvider('provideInvalidTexts')]
    public function testRefusesATextThatIsEmptyBrokenOrWithoutItsPlaceholder(array $arguments): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Labels(...$arguments);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function provideInvalidTexts(): iterable
    {
        yield 'empty text' => [['footnotes' => '']];
        yield 'broken UTF-8' => [['backToText' => "Zur\xFCck"]];
        yield 'line break' => [['tableOfContents' => "In\nhalt"]];
        yield 'line separator' => [['tableOfContents' => "In\u{2028}halt"]];
        yield 'paragraph separator' => [['tableOfContents' => "In\u{2029}halt"]];
        yield 'table without number' => [['table' => 'Tabelle']];
        yield 'footnote reference without label' => [['footnoteReference' => 'Fussnote']];
        yield 'hint without subject' => [['hintAtPdfPage' => 'im PDF, Seite {page}']];
        yield 'hint without page' => [['hintAtPdfPage' => '{subject} im PDF']];
    }
}
