<?php

declare(strict_types=1);

namespace PdfReader\Tests\Support;

use PdfReader\Cache\CacheKey;
use PdfReader\Cache\ParseCache;
use PdfReader\Document\Document;

/**
 * A ParseCache that keeps the documents in memory.
 */
final class ArrayParseCache implements ParseCache
{
    /** @var array<string, Document> */
    public array $documents = [];

    public function findDocument(CacheKey $key): ?Document
    {
        return $this->documents[$key->value] ?? null;
    }

    public function storeDocument(CacheKey $key, Document $document): void
    {
        $this->documents[$key->value] = $document;
    }

    public function forgetDocument(CacheKey $key): void
    {
        unset($this->documents[$key->value]);
    }
}
