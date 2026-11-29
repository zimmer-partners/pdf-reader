<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use PdfReader\Document\Document;

/**
 * Remembers parsed documents, so that a PDF is converted only once per profile.
 *
 * A cache is best effort: when it cannot store or read something, it behaves as if it were empty, it never makes a
 * parse fail.
 */
interface ParseCache
{
    /**
     * @return Document|null null when nothing usable is remembered under the key
     */
    public function findDocument(CacheKey $key): ?Document;

    public function storeDocument(CacheKey $key, Document $document): void;

    /**
     * Nothing happens when nothing is remembered under the key.
     */
    public function forgetDocument(CacheKey $key): void;
}
