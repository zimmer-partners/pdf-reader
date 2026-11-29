<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

/**
 * Recorded real documents in tests/fixtures.
 */
final class Fixtures
{
    /**
     * The raw output of pdftotext for a short document, in tests/fixtures/text.
     */
    public static function text(string $name): string
    {
        $content = file_get_contents(__DIR__ . '/../fixtures/text/' . $name);

        if ($content === false) {
            throw new \RuntimeException('Missing text fixture ' . $name);
        }

        return $content;
    }
}
