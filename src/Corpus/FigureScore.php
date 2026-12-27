<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the measure of figures for one reference page: what the figure hints and the graphic hints of the page
 * count, both null when the document of the page was not measured (then nothing is right).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class FigureScore
{
    private function __construct(
        public FigureReference $reference,
        public ?int $figuresHinted,
        public ?int $graphicsHinted,
        public bool $isMeasured,
    ) {}

    public static function measured(FigureReference $reference, int $figuresHinted, int $graphicsHinted): self
    {
        return new self($reference, $figuresHinted, $graphicsHinted, true);
    }

    public static function notMeasured(FigureReference $reference): self
    {
        return new self($reference, null, null, false);
    }

    /** A figure hint stands on the page exactly when it has a figure. */
    public function hasRightPresence(): bool
    {
        return $this->isMeasured && ($this->figuresHinted > 0) === ($this->reference->figures > 0);
    }

    public function hasRightCount(): bool
    {
        return $this->figuresHinted === $this->reference->figures;
    }
}
