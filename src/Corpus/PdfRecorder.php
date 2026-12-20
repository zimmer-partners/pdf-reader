<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * Records the raw poppler output of one stored PDF of the corpus, so that every git state can structure it later.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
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

    /**
     * Writes the plain text of pdftotext, pages separated by form feeds.
     *
     * @throws TextExtractionFailedException when pdftotext fails
     */
    public function recordText(string $id): void;
}
