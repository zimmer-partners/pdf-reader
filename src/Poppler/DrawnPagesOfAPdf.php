<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Layout\PageDrawing;
use PdfReader\Layout\PageRules;

/**
 * What was read from the drawings of one PDF, by page index, so that the pass for the graphics does not draw a page that
 * the pass for the rules has drawn. It knows its PDF by a fingerprint of the bytes and holds neither them nor an SVG.
 *
 * @internal Helper of the poppler extractor, not part of the public API.
 */
final class DrawnPagesOfAPdf
{
    /** Fast and with few collisions; the PDFs are not compared against an attacker who would build one. */
    private const HASH_ALGORITHM = 'xxh128';

    /** @var array<int, PageRules|string> the rules, or the message why the drawing gives none */
    private array $rules = [];

    /** @var array<int, PageDrawing> */
    private array $drawings = [];

    private function __construct(private readonly string $hash, private readonly int $lengthInBytes) {}

    public static function of(string $pdf): self
    {
        return new self(hash(self::HASH_ALGORITHM, $pdf), strlen($pdf));
    }

    /**
     * The hash alone decides; the length only saves the hashing of a PDF that is another one anyway.
     */
    public function isOf(string $pdf): bool
    {
        return strlen($pdf) === $this->lengthInBytes && hash(self::HASH_ALGORITHM, $pdf) === $this->hash;
    }

    /**
     * Of an exception only the message is kept: its trace may hold the arguments of the calls, and one of them is the SVG.
     *
     * @param array{rules: PageRules|TextExtractionFailedException, drawing: PageDrawing} $read what SvgDrawingReader::readPage() gave
     */
    public function remember(int $pageIndex, array $read): void
    {
        $this->rules[$pageIndex] = $read['rules'] instanceof TextExtractionFailedException ? $read['rules']->getMessage() : $read['rules'];
        $this->drawings[$pageIndex] = $read['drawing'];
    }

    /**
     * @return PageRules|TextExtractionFailedException|null the exception when the drawing gives no rules, null for a page
     *                                                      that was not read yet
     */
    public function rulesOf(int $pageIndex): PageRules|TextExtractionFailedException|null
    {
        $rules = $this->rules[$pageIndex] ?? null;

        return is_string($rules) ? new TextExtractionFailedException($rules) : $rules;
    }

    public function drawingOf(int $pageIndex): ?PageDrawing
    {
        return $this->drawings[$pageIndex] ?? null;
    }
}
