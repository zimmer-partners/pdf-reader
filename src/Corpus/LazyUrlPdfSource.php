<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The URL source, built on its first load: asking what it supports needs no curl, so a corpus of files works on a machine
 * without the extension, and the constructor's message appears only when an address has to be loaded.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LazyUrlPdfSource implements PdfSource
{
    private ?UrlPdfSource $source = null;

    /**
     * @param \Closure(): UrlPdfSource $create
     */
    public function __construct(private readonly \Closure $create) {}

    public function supports(string $location): bool
    {
        return UrlPdfSource::isAddress($location);
    }

    public function loadPdf(string $location): string
    {
        $this->source ??= ($this->create)();

        return $this->source->loadPdf($location);
    }
}
