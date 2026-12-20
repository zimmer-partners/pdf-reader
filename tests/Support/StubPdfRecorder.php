<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Corpus\PdfRecorder;

/**
 * A PdfRecorder that calls no poppler: it remembers the ids it was asked for and reports them as recorded; it
 * writes no files, so a document it recorded has no layout and no text.
 */
final class StubPdfRecorder implements PdfRecorder
{
    /** @var list<string> */
    public array $recordedIds = [];

    /** @var list<string> */
    public array $textIds = [];

    /** Thrown by recordText when set. */
    public ?\RuntimeException $textFailure = null;

    public function record(string $id): string
    {
        $this->recordedIds[] = $id;

        return self::RECORDED;
    }

    public function recordText(string $id): void
    {
        if ($this->textFailure !== null) {
            throw $this->textFailure;
        }

        $this->textIds[] = $id;
    }
}
