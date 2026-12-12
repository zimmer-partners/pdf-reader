<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Layout\RulesShortfall;
use PdfReader\Layout\SvgDrawingReader;
use PdfReader\Poppler\PageRulesCollector;
use PdfReader\Poppler\PopplerPdfTextExtractor;
use PdfReader\Poppler\TimeBudget;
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

        self::assertStringContainsString('page 1:', (string) $layout->ruledLinesShortfall?->reason);
        self::assertFalse($layout->ruledLinesShortfall?->isSameOnEveryReading, 'a failing program may work the next time');
    }

    public function testADrawingOverTheSizeLimitIsTheSameShortfallOnEveryReading(): void
    {
        $layout = $this->extractor('pdftocairo', ColumnReading::Measured, maxPageSvgBytes: 100)->extractLayout('%PDF-');

        self::assertStringContainsString('more than 100 bytes', (string) $layout->ruledLinesShortfall?->reason);
        self::assertTrue($layout->ruledLinesShortfall?->isSameOnEveryReading);
    }

    public function testADamagedDrawingIsTheSameShortfallOnEveryReading(): void
    {
        $this->writeProgram('pdftocairo-damaged', 'echo "<svg width=\'10\' height=\'10\'><g></svg>"');

        $layout = $this->extractor('pdftocairo-damaged', ColumnReading::Measured)->extractLayout('%PDF-');

        self::assertTrue($layout->ruledLinesShortfall?->isSameOnEveryReading);
    }

    public function testADrawingWithTooManyPathsIsTheSameShortfallOnEveryReading(): void
    {
        $layout = $this->extractor('pdftocairo', ColumnReading::Measured, new SvgDrawingReader(maxDrawnPathsPerPage: 1))->extractLayout('%PDF-');

        self::assertStringContainsString('more than 1', (string) $layout->ruledLinesShortfall?->reason);
        self::assertTrue($layout->ruledLinesShortfall?->isSameOnEveryReading);
    }

    public function testAPageTimeoutIsAShortfallOfThisReadingOnly(): void
    {
        $this->writeProgram('pdftocairo-slow', 'exec sleep 3');

        $layout = $this->extractor('pdftocairo-slow', ColumnReading::Measured, pageTimeoutSeconds: 1)->extractLayout('%PDF-');

        self::assertStringContainsString('timed out', (string) $layout->ruledLinesShortfall?->reason);
        self::assertFalse($layout->ruledLinesShortfall?->isSameOnEveryReading);
    }

    public function testAUsedUpBudgetIsAShortfallOfThisReadingOnly(): void
    {
        $collector = new PageRulesCollector(new SvgDrawingReader(), static fn(): string => self::fail('no page is drawn'), 5, TimeBudget::startingNow(0));

        $shortfall = $collector->collect([0]);

        self::assertInstanceOf(RulesShortfall::class, $shortfall);
        self::assertFalse($shortfall->isSameOnEveryReading);
    }

    private function extractor(
        string $cairo,
        ColumnReading $reading,
        SvgDrawingReader $drawingReader = new SvgDrawingReader(),
        int $maxPageSvgBytes = 8_000_000,
        int $pageTimeoutSeconds = 5,
    ): PopplerPdfTextExtractor {
        return new PopplerPdfTextExtractor(
            pdftohtmlProgram: $this->directory . '/pdftohtml',
            pdftocairoProgram: $this->directory . '/' . $cairo,
            maxPageSvgBytes: $maxPageSvgBytes,
            drawingReader: $drawingReader,
            temporaryDirectory: $this->directory,
            pdftocairoPageTimeoutSeconds: $pageTimeoutSeconds,
            columnReading: $reading,
        );
    }

    private function writeProgram(string $name, string $script): void
    {
        file_put_contents($this->directory . '/' . $name, "#!/bin/sh\n" . $script . "\n");
        chmod($this->directory . '/' . $name, 0700);
    }
}
