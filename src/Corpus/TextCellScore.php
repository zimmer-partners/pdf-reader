<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the text cell measure for one reference page: the measure as a label, whether the page is right, whether
 * the table was found, whether it has the shape of the reference and how many of its cells start as the reference says.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class TextCellScore
{
    public function __construct(
        public TextCellReference $reference,
        public string $measured,
        public bool $isRight,
        public bool $isTableFound,
        public bool $isShapeRight,
        public int $rightCells,
        public int $totalCells,
    ) {}
}
