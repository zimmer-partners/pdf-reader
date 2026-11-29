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
 * - Every store also deletes all entries older than the lifetime, before the size is counted: entries of an old
 *   format or profile have other keys, are never looked up and would stay until the size limit pushes them out.
 * - A directory that cannot be used never breaks a parse: the cache is simply empty. The first problem is passed to the
 *   problem reporter (if there is one) without the directory's path, because logs can be readable from the web. A
 *   problem is reported only once per instance.
 */
final class FileParseCache implements ParseCache
{
    private const DIRECTORY_PERMISSIONS = 0750;
    private const FILE_PERMISSIONS = 0640;
    private const ENTRY_FILE_NAME_PATTERN = '/^[0-9a-f]{64}\.json$/D';
    private const TEMPORARY_FILE_PREFIX = 'tmp';
    private const LEFTOVER_TEMPORARY_FILE_LIFETIME_IN_SECONDS = 3600;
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

        if ($modifiedAt === false || $this->isOlderThanTheLifetime($modifiedAt, $this->now())) {
            @unlink($file);

            return null;
        }

        $content = @file_get_contents($file);
        $data = $content === false ? null : json_decode($content, true);
        $document = is_array($data) ? Document::fromArray($data) : null;

        if ($document === null) {
            @unlink($file);
        }

        return $document;
    }

    public function storeDocument(CacheKey $key, Document $document): void
    {
        $json = $this->encodeDocumentWithinTheSizeLimit($document);

        if ($json === null) {
            return;
        }

        if (!$this->createDirectoryUnlessItExists()) {
            return;
        }

        $temporaryFile = $this->createTemporaryFileInsideTheDirectory();

        if ($temporaryFile === null) {
            $this->reportProblemOnce('cannot write into the cache directory');

            return;
        }

        $file = $this->fileOf($key);

        if (!$this->publishEntryThroughTemporaryFile($temporaryFile, $json, $file)) {
            // The temporary file is unused leftover; failing to delete it changes nothing for the cache.
            @unlink($temporaryFile);
            $this->reportProblemOnce('cannot write a cache entry');

            return;
        }

        $this->deleteExpiredEntries();
        $this->deleteOldestEntriesOverTheSizeLimit($file);
        $this->deleteLeftoverTemporaryFiles();
    }

    /**
     * @return string|null null (and a report) when the document cannot be encoded or is bigger than the whole cache
     */
    private function encodeDocumentWithinTheSizeLimit(Document $document): ?string
    {
        $json = json_encode($document->toArray(), self::JSON_FLAGS);

        if ($json === false) {
            $this->reportProblemOnce('a document cannot be written as JSON');

            return null;
        }

        if (strlen($json) > $this->maxTotalSizeInBytes) {
            $this->reportProblemOnce('a document is bigger than the size limit of the cache');

            return null;
        }

        return $json;
    }

    /**
     * @return string|null null when no temporary file can be made inside the cache directory
     */
    private function createTemporaryFileInsideTheDirectory(): ?string
    {
        $temporaryFile = @tempnam($this->directory, self::TEMPORARY_FILE_PREFIX);

        if ($temporaryFile === false) {
            return null;
        }

        // tempnam() falls back to the system's temporary directory when the cache directory is not writable.
        if (realpath(dirname($temporaryFile)) !== realpath($this->directory)) {
            // Only a stray empty file in another directory; failing to delete it changes nothing for the cache.
            @unlink($temporaryFile);

            return null;
        }

        return $temporaryFile;
    }

    /**
     * The mode and the age are set on the temporary file, because the rename keeps them and the entry is complete from
     * the moment a reader can see it.
     */
    private function publishEntryThroughTemporaryFile(string $temporaryFile, string $json, string $file): bool
    {
        // A full disk must not raise a warning that a strict error handler turns into an exception.
        if (@file_put_contents($temporaryFile, $json) === false) {
            return false;
        }

        // Without the mode the entry only keeps the default permissions of the temporary file.
        @chmod($temporaryFile, self::FILE_PERMISSIONS);
        // Without the age from the cache's own clock the entry is aged by the real clock instead.
        @touch($temporaryFile, $this->now());

        return @rename($temporaryFile, $file);
    }

    public function forgetDocument(CacheKey $key): void
    {
        // Nothing to forget is not an error: the interface promises that nothing happens.
        @unlink($this->fileOf($key));
    }

    /**
     * Runs before the size sweep, which then counts only live entries. The entry just written has the cache's own
     * current time and never goes.
     */
    private function deleteExpiredEntries(): void
    {
        $now = $this->now();

        foreach ($this->entryFilesInTheDirectory() as $file) {
            $modifiedAt = @filemtime($file);

            if ($modifiedAt !== false && $this->isOlderThanTheLifetime($modifiedAt, $now)) {
                // The entry may be gone already; a failure leaves it for the next sweep.
                @unlink($file);
            }
        }
    }

    /**
     * Only files that are named like cache entries count and can be deleted: the directory may hold other files.
     * The entry that was just written stays, whatever its age: a document that alone is bigger than the limit is never
     * stored.
     */
    private function deleteOldestEntriesOverTheSizeLimit(string $fileJustWritten): void
    {
        $sizesInBytes = [];
        $modifiedTimes = [];

        foreach ($this->entryFilesInTheDirectory() as $file) {
            // A file that another process deleted meanwhile counts nothing: 0 is right.
            $sizesInBytes[$file] = (int) @filesize($file);
            if ($file !== $fileJustWritten) {
                $modifiedTimes[$file] = (int) @filemtime($file);
            }
        }

        asort($modifiedTimes);
        $totalSizeInBytes = array_sum($sizesInBytes);

        foreach (array_keys($modifiedTimes) as $file) {
            if ($totalSizeInBytes <= $this->maxTotalSizeInBytes) {
                return;
            }

            $totalSizeInBytes -= $sizesInBytes[$file];
            // The entry may be gone already; the cache only gets smaller, so a failure changes nothing.
            @unlink($file);
        }
    }

    /**
     * A process that was killed while writing leaves its temporary file behind. A temporary file lives only for the
     * moment of a write, so it is deleted after an hour at the latest, even when entries live longer.
     */
    private function deleteLeftoverTemporaryFiles(): void
    {
        $maxAgeInSeconds = min($this->lifetimeInSeconds, self::LEFTOVER_TEMPORARY_FILE_LIFETIME_IN_SECONDS);

        foreach ($this->namesOfFilesInTheDirectory() as $name) {
            if (!str_starts_with($name, self::TEMPORARY_FILE_PREFIX)) {
                continue;
            }

            $file = $this->directory . '/' . $name;
            $modifiedAt = @filemtime($file);

            if ($modifiedAt !== false && $this->now() - $modifiedAt > $maxAgeInSeconds) {
                // The file may be gone already; a failure leaves a small file for the next sweep.
                @unlink($file);
            }
        }
    }

    /**
     * @return list<string> the paths of the files that are named like cache entries
     */
    private function entryFilesInTheDirectory(): array
    {
        $files = [];

        foreach ($this->namesOfFilesInTheDirectory() as $name) {
            if (preg_match(self::ENTRY_FILE_NAME_PATTERN, $name) === 1) {
                $files[] = $this->directory . '/' . $name;
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function namesOfFilesInTheDirectory(): array
    {
        // scandir() instead of glob(): a directory name may contain the characters [ * ? that glob() reads as patterns.
        $names = @scandir($this->directory);

        return $names === false ? [] : array_values(array_diff($names, ['.', '..']));
    }

    private function createDirectoryUnlessItExists(): bool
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

    private function isOlderThanTheLifetime(int $modifiedAt, int $now): bool
    {
        return $now - $modifiedAt > $this->lifetimeInSeconds;
    }

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }
}
