<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * A text that the reading left out: on which PDF page (counted from 1), what, and why.
 *
 * @internal Part of the list of removed text, not part of the public API.
 */
final readonly class RemovedText
{
    /**
     * @throws \InvalidArgumentException when the page is before the first or the text is empty
     */
    public function __construct(public int $pdfPage, public string $text, public RemovalReason $reason)
    {
        if ($pdfPage < 1) {
            throw new \InvalidArgumentException(sprintf('A removed text stands on a page from 1 on, not on %d.', $pdfPage));
        }

        if (trim($text) === '') {
            throw new \InvalidArgumentException('A removed text has a text.');
        }
    }
}
