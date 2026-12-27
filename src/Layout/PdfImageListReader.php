<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Reads the table that `pdfimages -list` writes: two header lines, then one line per image with the columns
 * page, num, type, width, height, color, comp, bpc, enc, interp, object, ID, x-ppi, y-ppi, size and ratio.
 * Lines of another shape are skipped, so a changed or damaged output yields fewer images, never an error. An inline
 * image (drawn in the content of the page, without an object of its own) shows "[inline]" in place of the columns object
 * and ID, so its line has 15 columns and is skipped, too: without an object it could not be told from a repeated logo,
 * and inline images are small by the PDF rules of thumb anyway.
 *
 * Poppler writes a resolution under one pixel per inch as a fraction ("0.385"): a strip one pixel high that the page
 * stretches over inches. It is read as 0, which PdfImage takes for unknown. The entry must not be skipped, because it
 * tells that the image is repeated when its object stands on many pages (a watermark in strips); without it the strips
 * that the drawing places would be a figure on every page.
 *
 * @internal Used by PopplerPdfTextExtractor, not part of the public API.
 */
final class PdfImageListReader
{
    private const COLUMN_COUNT = 16;
    private const PAGE = 0;
    private const TYPE = 2;
    private const WIDTH = 3;
    private const HEIGHT = 4;
    private const OBJECT = 10;
    private const HORIZONTAL_PPI = 12;
    private const VERTICAL_PPI = 13;

    /**
     * @return list<PdfImage>
     */
    public function read(string $list): array
    {
        $images = [];

        foreach (preg_split('/\R/', $list) ?: [] as $line) {
            $columns = preg_split('/\s+/', trim($line)) ?: [];

            if (count($columns) !== self::COLUMN_COUNT || !$this->hasNumbersIn($columns)) {
                continue;
            }

            $images[] = new PdfImage(
                (int) $columns[self::PAGE],
                (int) $columns[self::WIDTH],
                (int) $columns[self::HEIGHT],
                (int) $columns[self::HORIZONTAL_PPI],
                (int) $columns[self::VERTICAL_PPI],
                (int) $columns[self::OBJECT],
                $columns[self::TYPE] === 'smask',
            );
        }

        return $images;
    }

    /**
     * @param list<string> $columns
     */
    private function hasNumbersIn(array $columns): bool
    {
        foreach ([self::PAGE, self::WIDTH, self::HEIGHT, self::OBJECT] as $index) {
            if (preg_match('/^\d{1,9}$/', $columns[$index]) !== 1) {
                return false;
            }
        }

        foreach ([self::HORIZONTAL_PPI, self::VERTICAL_PPI] as $index) {
            if (preg_match('/^\d{1,9}(\.\d{1,9})?$/', $columns[$index]) !== 1) {
                return false;
            }
        }

        return (int) $columns[self::PAGE] >= 1;
    }
}
