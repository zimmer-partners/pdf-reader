<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;

/**
 * Fetches the PDF of a manifest entry into the store. A PDF that is already there is not fetched again. The SHA-256 is
 * checked against the manifest: a load that differs is reported and not stored, so the corpus never changes quietly.
 * The first source that supports the location of the entry loads it; the size limit and the pace of requests belong to
 * the sources.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PdfFetcher
{
    /**
     * @param list<PdfSource> $sources asked in this order
     */
    public function __construct(
        private readonly array $sources,
        private readonly CorpusStore $store,
    ) {}

    public function fetch(ManifestEntry $entry): FetchResult
    {
        $path = $this->store->pdfPath($entry->id);

        if (is_file($path)) {
            if (file_get_contents($path, false, null, 0, 4) !== '%PDF') {
                return new FetchResult($entry->id, FetchResult::FAILED, '', 'the stored file is no PDF');
            }

            $hash = (string) hash_file('sha256', $path);

            if ($entry->sha256 === '' || $entry->sha256 === $hash) {
                return new FetchResult($entry->id, FetchResult::PRESENT, $hash);
            }

            return new FetchResult($entry->id, FetchResult::REPLACED, $hash, 'the stored PDF differs from the manifest');
        }

        $source = $this->sourceFor($entry->location);

        if ($source === null) {
            return new FetchResult($entry->id, FetchResult::FAILED, '', 'no source loads this location');
        }

        try {
            $bytes = $source->loadPdf($entry->location);
        } catch (PdfTooLargeException) {
            return new FetchResult($entry->id, FetchResult::TOO_LARGE, '', 'the PDF is larger than the limit');
        } catch (PdfSourceException $error) {
            return new FetchResult($entry->id, FetchResult::FAILED, '', $error->getMessage());
        }

        if (!str_starts_with($bytes, '%PDF')) {
            return new FetchResult($entry->id, FetchResult::FAILED, '', 'the loaded file is no PDF');
        }

        $hash = hash('sha256', $bytes);

        if ($entry->sha256 !== '' && $entry->sha256 !== $hash) {
            return new FetchResult($entry->id, FetchResult::REPLACED, $hash, 'replaced at the source: the loaded file differs from the manifest');
        }

        $this->store->writeFile($path, $bytes);

        return new FetchResult($entry->id, FetchResult::DOWNLOADED, $hash);
    }

    private function sourceFor(string $location): ?PdfSource
    {
        foreach ($this->sources as $source) {
            if ($source->supports($location)) {
                return $source;
            }
        }

        return null;
    }
}
