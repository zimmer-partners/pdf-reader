<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Corpus\CorpusStore;
use PdfReader\Corpus\PdfRecorder;

/**
 * A PdfRecorder that calls no poppler: it remembers the ids it was asked for and reports them as recorded; it
 * writes no files unless it is told to, so a document it recorded has no layout and no text.
 */
final class StubPdfRecorder implements PdfRecorder
{
    /** @var list<string> */
    public array $recordedIds = [];

    /** @var list<string> */
    public array $textIds = [];

    /** Thrown by recordText when set. */
    public ?\RuntimeException $textFailure = null;

    /** When set with a store, record() names this failure of pdftotext in the meta file, as the real recorder does. */
    public ?string $textFailureWhenRecorded = null;

    /** @var list<string> */
    public array $wordBoxesIds = [];

    /** Thrown by recordWordBoxes when set. */
    public ?\RuntimeException $wordBoxesFailure = null;

    /** When set with a store, record() writes a layout without a page, as the last file of the recording. */
    public bool $writesLayouts = false;

    public ?CorpusStore $store = null;

    public function record(string $id): string
    {
        $this->recordedIds[] = $id;

        if ($this->textFailureWhenRecorded !== null && $this->store !== null) {
            $this->store->writeFile($this->store->metaPath($id), (string) json_encode(['textFailed' => $this->textFailureWhenRecorded]));
        }

        if ($this->writesLayouts && $this->store !== null) {
            $this->store->writeFile($this->store->layoutPath($id), '<pdf2xml/>');
        }

        return self::RECORDED;
    }

    public function recordText(string $id): void
    {
        if ($this->textFailure !== null) {
            throw $this->textFailure;
        }

        $this->textIds[] = $id;
    }

    public function recordWordBoxes(string $id): void
    {
        if ($this->wordBoxesFailure !== null) {
            throw $this->wordBoxesFailure;
        }

        $this->wordBoxesIds[] = $id;
    }
}
