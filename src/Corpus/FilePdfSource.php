<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;

/**
 * Loads the PDF of a location that is a file path. A relative path is resolved against the base directory (default: the
 * current directory of the process).
 */
final readonly class FilePdfSource implements PdfSource
{
    public function __construct(
        private ?string $baseDirectory = null,
        private int $maxBytes = 25_000_000,
    ) {}

    public function supports(string $location): bool
    {
        return preg_match('#^[A-Za-z][A-Za-z0-9+.-]*://#', $location) !== 1;
    }

    public function loadPdf(string $location): string
    {
        $path = $this->pathOf($location);

        if (!is_file($path)) {
            throw new PdfSourceException(sprintf('"%s" is no file', $path));
        }

        $size = filesize($path);

        if ($size === false) {
            throw new PdfSourceException(sprintf('The size of "%s" cannot be read', $path));
        }

        if ($size > $this->maxBytes) {
            throw new PdfTooLargeException(sprintf('"%s" is larger than %d bytes', $path, $this->maxBytes));
        }

        $bytes = file_get_contents($path);

        if ($bytes === false) {
            throw new PdfSourceException(sprintf('"%s" cannot be read', $path));
        }

        return $bytes;
    }

    private function pathOf(string $location): string
    {
        if ($this->baseDirectory === null || str_starts_with($location, '/')) {
            return $location;
        }

        return rtrim($this->baseDirectory, '/') . '/' . $location;
    }
}
