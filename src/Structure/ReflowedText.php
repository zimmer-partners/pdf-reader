<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Document\Document;

/**
 * The document of the plain text path and the text it removed on the way (page numbers, running headers and
 * footers, the document number under the title), each on its PDF page.
 *
 * It is also the result of ScanPageInsertion::insertInto(): the document of the layout with the blocks of the scan
 * pages put in, and the text that the reflow of the scan pages removed.
 *
 * @internal Result of TextReflower and ScanPageInsertion, not part of the public API.
 */
final readonly class ReflowedText
{
    /**
     * @param list<RemovedText> $removedTexts in the order of the removals
     */
    public function __construct(public Document $document, public array $removedTexts) {}
}
