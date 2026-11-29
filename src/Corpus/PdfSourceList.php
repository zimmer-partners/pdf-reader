<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * The sources a corpus run asks, in order: the default pair (files, then addresses) or the list that a PHP file returns.
 */
final class PdfSourceList
{
    /**
     * @return list<PdfSource> files relative to the base directory first, then http and https addresses
     */
    public static function defaults(string $baseDirectory): array
    {
        return [new FilePdfSource($baseDirectory), self::lazyUrlSource(static fn(): UrlPdfSource => new UrlPdfSource())];
    }

    /**
     * @param \Closure(): UrlPdfSource $create
     */
    public static function lazyUrlSource(\Closure $create): PdfSource
    {
        return new LazyUrlPdfSource($create);
    }

    /**
     * @return list<PdfSource>
     *
     * @throws \InvalidArgumentException when the file is missing or does not return a list of PdfSource objects
     */
    public static function fromFile(string $path): array
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException(sprintf('The sources file "%s" does not exist', $path));
        }

        $sources = (static fn(): mixed => require $path)();

        if (!is_array($sources) || $sources === []) {
            throw new \InvalidArgumentException(sprintf('The sources file "%s" must return a list of PdfSource objects', $path));
        }

        foreach ($sources as $source) {
            if (!$source instanceof PdfSource) {
                throw new \InvalidArgumentException(sprintf('The sources file "%s" must return only PdfSource objects', $path));
            }
        }

        return array_values($sources);
    }
}
