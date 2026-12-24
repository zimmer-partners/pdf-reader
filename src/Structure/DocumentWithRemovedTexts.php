<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\RemovedText;
use PdfReader\Document\Document;

/**
 * A document and the text removed on the way to it, each entry on its PDF page.
 *
 * It is the result of the plain text path (TextReflower: page numbers, running headers and footers, the document
 * number under the title), of the structuring of a layout (DocumentStructurer::structureWithRemovedTexts: the entries
 * of the layout reader, of the stages and of the end step UnreadRotatedText), and of putting the scan pages in
 * (ScanPageInsertion, ScanPageReading: the entries of the document before, then those of the reflow of the scan pages).
 *
 * @internal Part of the conversion, not part of the public API.
 */
final readonly class DocumentWithRemovedTexts
{
    /**
     * @param list<RemovedText> $removedTexts in the order of the removals
     */
    public function __construct(public Document $document, public array $removedTexts) {}
}
