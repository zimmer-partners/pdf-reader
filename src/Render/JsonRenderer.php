<?php

declare(strict_types=1);

namespace PdfReader\Render;

use JsonException;
use PdfReader\Document\Document;

/**
 * Writes the raw data of a document as JSON: the schema version, the title and the blocks. Footnote markers stay in the
 * text as the private use characters U+E000, the number and U+E001 (see FootnoteMarker).
 */
final readonly class JsonRenderer implements Renderer
{
    private const COMPACT_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function __construct(private bool $shouldIndent = false) {}

    /**
     * @throws JsonException when a text is not valid UTF-8; the error is not hidden, because JSON without the text
     *                       would be wrong data
     */
    public function renderDocument(Document $document): string
    {
        $flags = $this->shouldIndent ? self::COMPACT_FLAGS | JSON_PRETTY_PRINT : self::COMPACT_FLAGS;

        return json_encode($document->toArray(), $flags);
    }
}
