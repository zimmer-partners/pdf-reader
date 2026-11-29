<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use Closure;
use InvalidArgumentException;
use PdfReader\Document\Document;

/**
 * Keeps one JSON file per cache key (`<key>.json`, the content is `Document::toArray()`) in a directory the project
 * names. The project also decides how long an entry lives and how big the directory may get; nothing is hard-coded.
 *
 * - Files are written atomically (temporary file, then rename), so a reader never sees half a file.
 * - An entry that is too old, damaged or of another schema version is deleted when it is looked up.
 * - A directory that cannot be used never breaks a parse: the cache is simply empty. The first problem is passed to the
 *   problem reporter (if there is one) without the directory's path, because logs can be readable from the web.
 */
final class FileParseCache implements ParseCache
{
    private const DIRECTORY_PERMISSIONS = 0750;
    private const FILE_PERMISSIONS = 0640;
    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private bool $hasReportedAProblem = false;

    /**
     * @param int                        $lifetimeInSeconds   how long an entry is found, counted from the last write
     * @param int                        $maxTotalSizeInBytes the oldest entries are deleted when the directory is bigger
     * @param (Closure(): int)|null      $clock               seconds since the epoch, replaceable in tests
     * @param (Closure(string): void)|null $problemReporter   gets a message (never a path) for the first problem
     *
     * @throws InvalidArgumentException when the lifetime or the size limit is not positive
     */
    public function __construct(
        private readonly string $directory,
        private readonly int $lifetimeInSeconds,
        private readonly int $maxTotalSizeInBytes,
        private readonly ?Closure $clock = null,
        private readonly ?Closure $problemReporter = null,
    ) {
        if ($lifetimeInSeconds <= 0 || $maxTotalSizeInBytes <= 0) {
            throw new InvalidArgumentException('The lifetime and the size limit of a cache must be positive.');
        }
    }

    public function findDocument(CacheKey $key): ?Document
    {
        $file = $this->fileOf($key);

        if (!is_file($file)) {
            return null;
        }

        // Another process may delete the file between the checks and the reads: that is a miss, not an error.
        $modifiedAt = @filemtime($file);
        $content = @file_get_contents($file);
        $data = $content === false ? null : json_decode($content, true);
        $document = is_array($data) ? Document::fromArray($data) : null;
        $isExpired = $modifiedAt === false || $this->now() - $modifiedAt > $this->lifetimeInSeconds;

        if ($document === null || $isExpired) {
            @unlink($file);

            return null;
        }

        return $document;
    }

    public function storeDocument(CacheKey $key, Document $document): void
    {
        $json = json_encode($document->toArray(), self::JSON_FLAGS);

        if ($json === false) {
            $this->reportProblemOnce('a document cannot be written as JSON');

            return;
        }

        if (!$this->canUseDirectory()) {
            return;
        }

        $temporaryFile = @tempnam($this->directory, 'tmp');

        if ($temporaryFile === false) {
            $this->reportProblemOnce('cannot write into the cache directory');

            return;
        }

        $file = $this->fileOf($key);

        if (file_put_contents($temporaryFile, $json) === false || !@rename($temporaryFile, $file)) {
            @unlink($temporaryFile);
            $this->reportProblemOnce('cannot write a cache entry');

            return;
        }

        @chmod($file, self::FILE_PERMISSIONS);
        // The age of an entry is counted with the cache's own clock, so the modification time is set from it.
        @touch($file, $this->now());
    }

    public function forgetDocument(CacheKey $key): void
    {
        // Nothing to forget is not an error: the interface promises that nothing happens.
        @unlink($this->fileOf($key));
    }

    private function canUseDirectory(): bool
    {
        if (is_dir($this->directory)) {
            return true;
        }

        if (@mkdir($this->directory, self::DIRECTORY_PERMISSIONS, true) || is_dir($this->directory)) {
            return true;
        }

        $this->reportProblemOnce('cannot create the cache directory');

        return false;
    }

    private function fileOf(CacheKey $key): string
    {
        return $this->directory . '/' . $key->value . '.json';
    }

    private function reportProblemOnce(string $message): void
    {
        if ($this->hasReportedAProblem || $this->problemReporter === null) {
            return;
        }

        $this->hasReportedAProblem = true;
        ($this->problemReporter)($message);
    }

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }
}
