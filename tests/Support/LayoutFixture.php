<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXmlLayoutReader;

/**
 * Real pages of the corpus recorded as layout XML in tests/fixtures/layout/columns.
 */
final class LayoutFixture
{
    /**
     * @param string $name file name without the extension, for example "zp-lebenslauf-p2"
     */
    public static function page(string $name): PageFragments
    {
        $content = file_get_contents(__DIR__ . '/../fixtures/layout/columns/' . $name . '.xml');

        if ($content === false) {
            throw new \RuntimeException('Missing layout fixture ' . $name);
        }

        $pages = new PopplerXmlLayoutReader()->readFragments($content);

        return $pages[0] ?? throw new \RuntimeException('Layout fixture without a page: ' . $name);
    }
}
