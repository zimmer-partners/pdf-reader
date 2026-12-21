<?php

declare(strict_types=1);

namespace PdfReader\Structure;

use PdfReader\Completeness\ScanPages;
use PdfReader\Layout\PdfLayout;
use PdfReader\Profile\Conventions;

/**
 * Finds the scan pages of a layout (ScanPages), empties them (PdfLayout::withoutTheContentOfPages) and puts their
 * reflowed plain text into the structured document (ScanPageInsertion).
 *
 * @internal Part of the conversion, not part of the public API.
 */
final readonly class PlainTextOfScanPages implements ScanPageReading
{
    public function __construct(private ScanPageInsertion $insertion) {}

    public static function forConventions(Conventions $conventions): self
    {
        return new self(new ScanPageInsertion(new TextReflower(conventions: $conventions), new InlineSpanBuilder($conventions)));
    }

    public function withoutTheScanPages(PdfLayout $layout, string $plainText): array
    {
        $scanPages = ScanPages::find($layout, $plainText);

        return [$layout->withoutTheContentOfPages($scanPages->pdfPages()), $scanPages];
    }

    public function withTheScanPages(DocumentWithRemovedTexts $document, ScanPages $scanPages): DocumentWithRemovedTexts
    {
        $inserted = $this->insertion->insertInto($document->document, $scanPages);

        return new DocumentWithRemovedTexts($inserted->document, [...$document->removedTexts, ...$inserted->removedTexts]);
    }
}
