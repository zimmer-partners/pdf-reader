<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Profile\ColumnReading;
use PHPUnit\Framework\TestCase;

/**
 * The extractor with stand-ins for pdftohtml and pdftocairo that write recorded pages: which pages it draws for the rules.
 */
final class PopplerPdfTextExtractorRulesTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../../fixtures/';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdfreader-rules-' . bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->writeProgram('pdftohtml', 'cat ' . escapeshellarg(self::FIXTURES . 'layout/columns/gr-24.1692.01-p17.xml'));
        $this->writeProgram('pdftocairo', 'echo "$3" >> ' . escapeshellarg($this->directory . '/drawn') . "\n" . 'cat ' . escapeshellarg(self::FIXTURES . 'svg/gr-24.1692.01-page-17.svg'));
        $this->writeProgram('pdftocairo-failing', 'exit 1');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }

    public function testDrawsOnlyThePagesWithCandidateColumnsForTheRules(): void
    {
        $layout = $this->extractor('pdftocairo', ColumnReading::Measured)->extractLayout('%PDF-');

        self::assertSame("1\n", file_get_contents($this->directory . '/drawn'));
        self::assertNull($layout->ruledLinesShortfall);
    }

    public function testTheSplitterReadingDrawsNoPage(): void
    {
        $this->extractor('pdftocairo', ColumnReading::Splitter)->extractLayout('%PDF-');

        self::assertFileDoesNotExist($this->directory . '/drawn');
    }

    public function testAPageThatCannotBeDrawnIsReportedOnTheLayout(): void
    {
        $layout = $this->extractor('pdftocairo-failing', ColumnReading::Measured)->extractLayout('%PDF-');

        self::assertStringContainsString('page 1:', (string) $layout->ruledLinesShortfall);
    }

    private function extractor(string $cairo, ColumnReading $reading): PopplerPdfTextExtractor
    {
        return new PopplerPdfTextExtractor(
            pdftohtmlProgram: $this->directory . '/pdftohtml',
            pdftocairoProgram: $this->directory . '/' . $cairo,
            temporaryDirectory: $this->directory,
            columnReading: $reading,
        );
    }

    private function writeProgram(string $name, string $script): void
    {
        file_put_contents($this->directory . '/' . $name, "#!/bin/sh\n" . $script . "\n");
        chmod($this->directory . '/' . $name, 0700);
    }
}
