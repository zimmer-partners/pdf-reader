<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The result of the measure of losses for one reference page: the words of the page that are out as rotated text or text
 * of a graphic and those lost without a reason, both null when the document of the page was not measured (then it is
 * never right).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final readonly class LossScore
{
    private function __construct(
        public LossReference $reference,
        public ?int $measuredWordsOut,
        public ?int $measuredWordsLost,
        public bool $isMeasured,
        public bool $isRight,
    ) {}

    public static function measured(LossReference $reference, int $wordsOut, int $wordsLost, bool $isRight): self
    {
        return new self($reference, $wordsOut, $wordsLost, true, $isRight);
    }

    public static function notMeasured(LossReference $reference): self
    {
        return new self($reference, null, null, false, false);
    }
}
