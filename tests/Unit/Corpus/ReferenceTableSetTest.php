<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\Manifest;
use PdfReader\Corpus\ReferenceTableSet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReferenceTableSetTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdf-reader-reference-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function testTheCommittedReferenceTablesAreCompleteAndBelongToTheManifest(): void
    {
        $corpus = __DIR__ . '/../../Corpus';
        $tables = ReferenceTableSet::fromDirectory($corpus . '/tables');
        $manifest = Manifest::fromFile($corpus . '/manifest.tsv');

        self::assertCount(20, $tables);

        foreach ($tables as $table) {
            self::assertNotSame([], $table->rows, $table->id);
            self::assertCount(1, array_unique(array_map(count(...), $table->rows)), $table->id . ' has rows of different widths');
            self::assertTrue($manifest->has($table->documentId), $table->id . ': ' . $table->documentId . ' is not in the manifest');
        }
    }

    public function testLoadsTheTablesOfTheIndexInItsOrder(): void
    {
        $this->write('index.tsv', "# table\tdocument\tpage\theader rows\tdescription\n"
            . "fkom-eckwerte\tbs-fkom-budget-2027\t7\t1\theader of two lines, percent and >100.0%\n");
        $this->write('fkom-eckwerte.csv', "In Mio. Franken,2025 Rechnung,2026 Budget\n"
            . "Abschreibungen,-251.2,-238.5\n"
            . "\"Nettoschuldenquote (in ‰)\",-0.3%,0.0%\n");

        $tables = ReferenceTableSet::fromDirectory($this->directory);

        self::assertCount(1, $tables);
        self::assertSame('fkom-eckwerte', $tables[0]->id);
        self::assertSame('bs-fkom-budget-2027', $tables[0]->documentId);
        self::assertSame(7, $tables[0]->pdfPage);
        self::assertSame(1, $tables[0]->headerRowCount);
        self::assertSame(['Nettoschuldenquote (in ‰)', '-0.3%', '0.0%'], $tables[0]->rows[2]);
    }

    public function testCollapsesTheWhitespaceOfACell(): void
    {
        $this->write('index.tsv', "t1\tdoc\t1\t0\tx\n");
        $this->write('t1.csv', "\"  Nicht zweckgebundenes\nBetriebsergebnis \",3’386.0\n");

        self::assertSame(['Nicht zweckgebundenes Betriebsergebnis', '3’386.0'], ReferenceTableSet::fromDirectory($this->directory)[0]->rows[0]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function provideBadIndexLines(): array
    {
        return [
            'too few columns' => ["t1\tdoc\t1\t0\n", 'index.tsv line 1 needs 5 columns'],
            'page no number' => ["t1\tdoc\tseven\t0\tx\n", 'index.tsv line 1: the page must be a whole number'],
            'bad id' => ["../t1\tdoc\t1\t0\tx\n", 'is no table id'],
            'missing csv' => ["t2\tdoc\t1\t0\tx\n", 't2.csv cannot be read'],
        ];
    }

    #[DataProvider('provideBadIndexLines')]
    public function testRefusesABadIndex(string $index, string $message): void
    {
        $this->write('index.tsv', $index);
        $this->write('t1.csv', "a,b\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ReferenceTableSet::fromDirectory($this->directory);
    }

    public function testIgnoresAByteOrderMarkInTheIndexAndInTheCsvFiles(): void
    {
        $this->write('index.tsv', "\xEF\xBB\xBFt1\tdoc\t1\t0\tx\n");
        $this->write('t1.csv', "\xEF\xBB\xBF\"Abschreibungen\",-251.2\n");

        $tables = ReferenceTableSet::fromDirectory($this->directory);

        self::assertSame('t1', $tables[0]->id);
        self::assertSame(['Abschreibungen', '-251.2'], $tables[0]->rows[0]);
    }

    public function testRefusesTheSameTableIdTwice(): void
    {
        $this->write('index.tsv', "t1\tdoc\t1\t0\tx\nt1\tdoc\t2\t0\ty\n");
        $this->write('t1.csv', "a,b\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('index.tsv line 2: the table id "t1" is listed twice');

        ReferenceTableSet::fromDirectory($this->directory);
    }

    public function testRefusesMoreHeaderRowsThanRows(): void
    {
        $this->write('index.tsv', "t1\tdoc\t1\t3\tx\n");
        $this->write('t1.csv', "a,b\nc,d\n");

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('table "t1" has 3 header rows but only 2 rows');

        ReferenceTableSet::fromDirectory($this->directory);
    }

    public function testADirectoryWithoutAnIndexIsABadCall(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('has no index.tsv');

        ReferenceTableSet::fromDirectory($this->directory . '/missing');
    }

    private function write(string $name, string $content): void
    {
        file_put_contents($this->directory . '/' . $name, $content);
    }
}
