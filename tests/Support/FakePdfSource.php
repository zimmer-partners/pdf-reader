<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Corpus\PdfSource;
use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;

/**
 * A PdfSource that answers from an array (location => bytes) and counts its loads. A value that is an exception is
 * thrown instead of returned.
 */
final class FakePdfSource implements PdfSource
{
    public int $loads = 0;

    /**
     * @param array<string, string|\Throwable> $pdfs by location
     */
    public function __construct(private readonly array $pdfs) {}

    public function supports(string $location): bool
    {
        return true;
    }

    public function loadPdf(string $location): string
    {
        ++$this->loads;

        if (!isset($this->pdfs[$location])) {
            throw new PdfSourceException('Unknown location ' . $location);
        }

        $answer = $this->pdfs[$location];

        if ($answer instanceof \Throwable) {
            throw $answer;
        }

        return $answer;
    }

    public static function tooLarge(): PdfTooLargeException
    {
        return new PdfTooLargeException('too large');
    }
}
