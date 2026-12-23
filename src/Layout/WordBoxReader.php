<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Reads the XHTML of "pdftotext -bbox-layout": the lines of each page with their words and boxes. The blocks and flows
 * around the lines are ignored, because pdftotext does not group rotated text dependably.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final class WordBoxReader
{
    /**
     * pdftotext measures in points, the layout of pdftohtml in pixels, both from the upper left corner of the page.
     */
    public const float PIXELS_PER_POINT = SvgDrawingReader::PIXELS_PER_POINT;

    /**
     * @param int $firstPageIndex the index of the first page of the text in the document, counted from 0
     *
     * @return array<int, PageWordBoxes> by page index; a page that cannot be read is missing
     */
    public function readPages(string $xhtml, int $firstPageIndex): array
    {
        $document = PopplerXml::loadDocument($xhtml);

        if ($document === null || PopplerXml::hasOwnEntityDefinitions($document)) {
            return [];
        }

        $pages = [];
        $pageIndex = $firstPageIndex;

        foreach ($document->getElementsByTagName('page') as $pageElement) {
            $page = $this->readPage($pageElement);

            if ($page !== null) {
                $pages[$pageIndex] = $page;
            }

            ++$pageIndex;
        }

        return $pages;
    }

    /**
     * @return PageWordBoxes|null null when a line or a word with a text has no readable box
     */
    private function readPage(\DOMElement $pageElement): ?PageWordBoxes
    {
        $lines = [];

        foreach ($pageElement->getElementsByTagName('line') as $lineElement) {
            $words = $this->readWords($lineElement);

            if ($words === []) {
                continue;
            }

            $box = $this->readBoxInPixels($lineElement);

            if ($box === null || $words === null) {
                return null;
            }

            $lines[] = new BoxedLine(...$box, words: $words);
        }

        return new PageWordBoxes($lines);
    }

    /**
     * @return list<BoxedWord>|null the words with a text; null when one of them has no readable box
     */
    private function readWords(\DOMElement $lineElement): ?array
    {
        $words = [];

        foreach ($lineElement->getElementsByTagName('word') as $wordElement) {
            if ($wordElement->textContent === '') {
                continue;
            }

            $box = $this->readBoxInPixels($wordElement);

            if ($box === null) {
                return null;
            }

            $words[] = new BoxedWord($wordElement->textContent, ...$box);
        }

        return $words;
    }

    /**
     * @return array{float, float, float, float}|null left, top, right and bottom; null when one of them is no number
     */
    private function readBoxInPixels(\DOMElement $element): ?array
    {
        $left = $this->readPixels($element, 'xMin');
        $top = $this->readPixels($element, 'yMin');
        $right = $this->readPixels($element, 'xMax');
        $bottom = $this->readPixels($element, 'yMax');

        if ($left === null || $top === null || $right === null || $bottom === null) {
            return null;
        }

        return [$left, $top, $right, $bottom];
    }

    private function readPixels(\DOMElement $element, string $attribute): ?float
    {
        $points = filter_var($element->getAttribute($attribute), FILTER_VALIDATE_FLOAT);

        return $points === false ? null : $points * self::PIXELS_PER_POINT;
    }
}
