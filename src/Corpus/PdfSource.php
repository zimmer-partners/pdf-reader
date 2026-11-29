<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\PdfSourceException;

/**
 * Brings the PDF for a location of the manifest: a source knows which locations it can load (an address, a file path,
 * a business number of a project) and loads one of them. The corpus tool asks the sources in the order they were given
 * and takes the first that supports the location.
 */
interface PdfSource
{
    public function supports(string $location): bool;

    /**
     * @return string the bytes of the file (the tool checks that they start with %PDF)
     *
     * @throws PdfSourceException when the location cannot be loaded
     */
    public function loadPdf(string $location): string;
}
