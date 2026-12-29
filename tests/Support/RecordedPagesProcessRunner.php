<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\ProcessRunner;

/**
 * Answers for pdftohtml with a recorded layout and for pdftocairo with the recorded drawing of the page of the PDF that
 * the temporary file holds, and records which pages were drawn, in order. The hooks run around every drawing and let a
 * test move a fake clock on.
 */
final class RecordedPagesProcessRunner extends ProcessRunner
{
    /** @var list<int> */
    public array $drawnPages = [];

    /** @var list<int> the pages whose next drawing fails */
    public array $pagesThatFailOnce = [];

    public ?\Closure $afterDrawing = null;

    /**
     * @param array<string, array<int, string>> $drawingsByPdf the SVG of every page (from 1), by the bytes of the PDF
     */
    public function __construct(private readonly string $layoutXml, private readonly array $drawingsByPdf) {}

    public function run(array $command, string $input, int $timeoutSeconds, int $maxOutputBytes): string
    {
        return match ($command[0]) {
            'pdftohtml' => $this->layoutXml,
            'pdftocairo' => $this->draw((string) file_get_contents($command[6]), (int) $command[3]),
            default => throw new \LogicException('No recorded answer for ' . $command[0]),
        };
    }

    private function draw(string $pdf, int $page): string
    {
        $this->drawnPages[] = $page;

        if ($this->afterDrawing !== null) {
            ($this->afterDrawing)();
        }

        if (in_array($page, $this->pagesThatFailOnce, true)) {
            $this->pagesThatFailOnce = array_values(array_diff($this->pagesThatFailOnce, [$page]));

            throw new TextExtractionFailedException('pdftocairo failed');
        }

        return $this->drawingsByPdf[$pdf][$page];
    }
}
