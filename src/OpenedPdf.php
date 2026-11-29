<?php

declare(strict_types=1);

namespace PdfReader;

use PdfReader\Document\Document;
use PdfReader\Exception\NoTextException;
use PdfReader\Exception\TextExtractionFailedException;

/**
 * A PDF that PdfReader::openPdf() looked up in the cache or counted the pages of. It exists because a project may want
 * to send a page frame or a loading hint between the quick opening and the slow conversion: parseDocument() converts.
 *
 * The time budget of the conversion starts in openPdf(), not in parseDocument(). The bytes of the PDF stay in memory
 * until the conversion has run.
 */
final class OpenedPdf
{
    private readonly bool $isFoundInCache;

    /**
     * @param int|null                $pageCount  the pages of the PDF; null when the document came from the cache
     * @param Document|null           $document   the cached document; null when a conversion is needed
     * @param (\Closure(): Document)|null $conversion converts the PDF and stores the result in the cache
     *
     * @internal only PdfReader builds an OpenedPdf
     */
    public function __construct(
        public readonly ?int $pageCount,
        private ?Document $document,
        private ?\Closure $conversion,
    ) {
        $this->isFoundInCache = $document !== null;
    }

    /**
     * Whether the document came from the cache; it stays false for a converted PDF after parseDocument().
     */
    public function isCached(): bool
    {
        return $this->isFoundInCache;
    }

    /**
     * When the conversion throws, a second call converts again with the same budget, which may be used up by then, and
     * the bytes of the PDF stay held.
     *
     * @throws TextExtractionFailedException when a poppler step fails or the time budget is used up
     * @throws NoTextException               when the PDF holds too little text
     */
    public function parseDocument(): Document
    {
        if ($this->document === null && $this->conversion !== null) {
            $this->document = ($this->conversion)();
            $this->conversion = null;
        }

        return $this->document ?? throw new \LogicException('An opened PDF has a document or a conversion.');
    }
}
