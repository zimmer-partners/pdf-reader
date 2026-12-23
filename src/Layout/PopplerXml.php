<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * Loads the XML that a poppler program wrote, without loading anything it refers to.
 *
 * @internal Helper of the readers of poppler output, not part of the public API.
 */
final class PopplerXml
{
    /**
     * The caller must check hasOwnEntityDefinitions() before it reads a text of the document.
     *
     * @return \DOMDocument|null null when the text is no well-formed XML
     */
    public static function loadDocument(string $xml): ?\DOMDocument
    {
        $cleaned = self::withoutInvalidCharacters($xml);

        if (trim($cleaned) === '') {
            return null;
        }

        $document = new \DOMDocument();
        $previousErrorHandling = libxml_use_internal_errors(true);
        $isLoaded = $document->loadXML($cleaned, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previousErrorHandling);

        return $isLoaded ? $document : null;
    }

    /**
     * Real poppler output only refers to an external DTD, which is not loaded. Own entity definitions would allow
     * expansion attacks, so the text of such a document must not be read.
     */
    public static function hasOwnEntityDefinitions(\DOMDocument $document): bool
    {
        return trim((string) $document->doctype?->internalSubset) !== '';
    }

    /**
     * Poppler writes control characters of the PDF as they are, which XML does not allow.
     */
    private static function withoutInvalidCharacters(string $xml): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($xml));
    }
}
