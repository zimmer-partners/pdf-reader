<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Corpus;

use PdfReader\Corpus\UrlPdfSource;
use PHPUnit\Framework\TestCase;

final class UrlPdfSourceTest extends TestCase
{
    protected function setUp(): void
    {
        if (!function_exists('curl_init')) {
            self::markTestSkipped('The PHP extension curl is needed');
        }
    }

    public function testSupportsHttpAndHttpsLocationsOnly(): void
    {
        $source = new UrlPdfSource(secondsBetweenRequests: 0);

        self::assertTrue($source->supports('https://example.org/a.pdf'));
        self::assertTrue($source->supports('http://example.org/a.pdf'));
        self::assertFalse($source->supports('docs/a.pdf'));
        self::assertFalse($source->supports('ftp://example.org/a.pdf'));
        self::assertFalse($source->supports('file:///etc/passwd'));
    }
}
