<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Render\ReferenceLinker;

/**
 * The linker of bs-docs: a document number ("23.5123.01") links to its web view, a business number ("23.5123") to
 * its search page.
 */
final class DocumentNumberReferenceLinker implements ReferenceLinker
{
    public function providePatternOfReferences(): string
    {
        return '(?<![\w./-])\d{2}\.\d{4}(?:\.\d{2})?(?![\w/-]|\.\d)';
    }

    public function buildLinkTargetForReference(string $reference): string
    {
        if (substr_count($reference, '.') === 2) {
            return '/read/' . rawurlencode($reference);
        }

        return '/' . rawurlencode($reference);
    }
}
