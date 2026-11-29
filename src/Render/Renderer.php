<?php

declare(strict_types=1);

namespace PdfReader\Render;

use PdfReader\Document\Document;

/**
 * An output plugin: writes a parsed document in one format (raw data, HTML, Markdown, ...). Options of a format come
 * through the constructor of the plugin.
 */
interface Renderer
{
    public function renderDocument(Document $document): string;
}
