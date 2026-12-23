<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Layout\PageFragments;
use PdfReader\Layout\PopplerXml;
use PdfReader\Layout\TextFragment;

/**
 * Reads the fragments that `pdftohtml -xml` gives no width or one far too small for their letters: rotated text, a few
 * upright characters and the names of glyphs. The layout reader leaves them out. As there, a text is trimmed, its spaces
 * at the ends are only noted, and a blank one is no fragment. The pages with such a fragment are the ones that a corpus
 * records the word boxes of: the layout reader asks for some of them, never for another one.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class NarrowFragments
{
    private const string WHITESPACE = '[\s\x{00A0}]';

    /**
     * @return list<PageFragments> every page in the order of the document, also one without such a fragment
     *
     * @throws \RuntimeException when the XML cannot be read
     */
    public static function readPages(string $layoutXml): array
    {
        $document = PopplerXml::loadDocument($layoutXml);

        if ($document === null || PopplerXml::hasOwnEntityDefinitions($document)) {
            throw new \RuntimeException('The XML of the layout cannot be read');
        }

        $fontSizes = [];
        $pages = [];

        foreach ($document->getElementsByTagName('page') as $page) {
            foreach ($page->getElementsByTagName('fontspec') as $font) {
                $fontSizes[$font->getAttribute('id')] = (float) $font->getAttribute('size');
            }

            $pages[] = new PageFragments((float) $page->getAttribute('width'), (float) $page->getAttribute('height'), self::readFragments($page, $fontSizes));
        }

        return $pages;
    }

    /**
     * @param array<string, float> $fontSizes by font id
     *
     * @return list<TextFragment>
     */
    private static function readFragments(\DOMElement $page, array $fontSizes): array
    {
        $fragments = [];

        foreach ($page->getElementsByTagName('text') as $element) {
            $text = trim((string) preg_replace('/' . self::WHITESPACE . '+/u', ' ', $element->textContent));

            if ($text === '') {
                continue;
            }

            $left = (float) $element->getAttribute('left');
            $fragment = new TextFragment(
                $text,
                spaceBefore: preg_match('/^' . self::WHITESPACE . '/u', $element->textContent) === 1,
                spaceAfter: preg_match('/' . self::WHITESPACE . '$/u', $element->textContent) === 1,
                top: (float) $element->getAttribute('top'),
                left: $left,
                right: $left + (float) $element->getAttribute('width'),
                height: (float) $element->getAttribute('height'),
                fontSize: $fontSizes[$element->getAttribute('font')] ?? 0.0,
                bold: $element->getElementsByTagName('b')->length > 0,
                italic: $element->getElementsByTagName('i')->length > 0,
            );

            if ($fragment->isFarTooNarrow()) {
                $fragments[] = $fragment;
            }
        }

        return $fragments;
    }
}
