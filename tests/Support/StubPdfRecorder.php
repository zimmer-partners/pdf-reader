<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Corpus\PdfRecorder;
use PdfReader\Corpus\PopplerRecorder;

/**
 * A PdfRecorder that calls no poppler: it remembers the ids it was asked for and reports them as recorded.
 */
final class StubPdfRecorder implements PdfRecorder
{
    /** @var list<string> */
    public array $recordedIds = [];

    public function record(string $id): string
    {
        $this->recordedIds[] = $id;

        return PopplerRecorder::RECORDED;
    }
}
