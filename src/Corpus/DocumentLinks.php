<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Shows a worker a store with a single document. The worker of a project structures every document of the store it is
 * given, so one process per document needs one store per document. It is made of links; no recording is copied.
 *
 * All of them stand in one temporary folder, which is made with the first and removed by remove().
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class DocumentLinks
{
    private ?string $directory = null;

    /** @var array<string, string> document id => root of its store */
    private array $roots = [];

    public function __construct(private readonly CorpusStore $store) {}

    /**
     * @return string the root of a store that holds only this document, made of links
     *
     * @throws \RuntimeException when a link cannot be made
     */
    public function rootFor(string $id): string
    {
        return $this->roots[$id] ??= $this->makeStoreWithOneDocument($id);
    }

    /**
     * Removes the links; the recordings stay.
     */
    public function remove(): void
    {
        if ($this->directory !== null) {
            TemporaryDirectory::remove($this->directory);
        }

        $this->directory = null;
        $this->roots = [];
    }

    /**
     * @throws \RuntimeException
     */
    private function makeStoreWithOneDocument(string $id): string
    {
        $this->directory ??= TemporaryDirectory::create();
        $linkedStore = new CorpusStore($this->directory . '/' . $id);
        $linkedStore->makeDirectory(dirname($linkedStore->recordingDirectory($id)));
        $this->link($this->store->recordingDirectory($id), $linkedStore->recordingDirectory($id));

        if (is_file($this->store->pdfPath($id))) {
            $linkedStore->makeDirectory(dirname($linkedStore->pdfPath($id)));
            $this->link($this->store->pdfPath($id), $linkedStore->pdfPath($id));
        }

        return $linkedStore->root;
    }

    /**
     * @throws \RuntimeException
     */
    private function link(string $target, string $link): void
    {
        // A host can switch the function off.
        if (!function_exists('symlink')) {
            throw self::failureToLink($target, 'symlink() is not available');
        }

        // A relative target would be looked up from the folder of the link, not from the working directory.
        $absoluteTarget = realpath($target);

        if ($absoluteTarget === false) {
            throw self::failureToLink($target, 'it does not exist');
        }

        if (!@symlink($absoluteTarget, $link)) {
            throw self::failureToLink($target, error_get_last()['message'] ?? 'unknown reason');
        }
    }

    private static function failureToLink(string $target, string $reason): \RuntimeException
    {
        return new \RuntimeException(sprintf('Cannot make a link to "%s" (%s). Several processes need it; use --jobs 1.', $target, $reason));
    }
}
