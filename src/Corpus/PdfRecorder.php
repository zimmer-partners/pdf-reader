<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * Records the raw poppler output of one stored PDF of the corpus, so that every git state can structure it later.
 */
interface PdfRecorder
{
    public const RECORDED = 'recorded';
    public const SKIPPED = 'skipped';

    /**
     * @return self::RECORDED|self::SKIPPED
     *
     * @throws TextExtractionFailedException when a poppler program fails
     */
    public function record(string $id): string;
}
