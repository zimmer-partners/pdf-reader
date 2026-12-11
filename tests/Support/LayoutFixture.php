<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXmlLayoutReader;

/**
 * Real pages of the corpus recorded as layout XML in tests/fixtures/layout/columns (single pages) and
 * tests/fixtures/layout/pages (runs of pages with the text of the header and footer zone only) and tests/fixtures/layout/frames
 * (runs of whole pages for the text frame analysis).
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

    /**
     * @param string $name file name without the extension, for example "efd-oecd-qa-2023-04-p1-p5"
     *
     * @return list<PageFragments> the pages of a fixture of tests/fixtures/layout/pages in their order
     */
    public static function pages(string $name): array
    {
        $content = file_get_contents(__DIR__ . '/../fixtures/layout/pages/' . $name . '.xml');

        if ($content === false) {
            throw new \RuntimeException('Missing layout fixture ' . $name);
        }

        return new PopplerXmlLayoutReader()->readFragments($content);
    }

    /**
     * @param string $name file name without the extension, for example "efd-oecd-qa-2023-04-p1-p5"
     *
     * @return list<PageFragments> the whole pages of a fixture of tests/fixtures/layout/frames in their order
     */
    public static function wholePages(string $name): array
    {
        $content = file_get_contents(__DIR__ . '/../fixtures/layout/frames/' . $name . '.xml');

        if ($content === false) {
            throw new \RuntimeException('Missing layout fixture ' . $name);
        }

        return new PopplerXmlLayoutReader()->readFragments($content);
    }
}
