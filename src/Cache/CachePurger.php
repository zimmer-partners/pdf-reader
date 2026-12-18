<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use PdfReader\Document\Document;

/**
 * Deletes the entries of a cache directory (see FileParseCache) that no key of the current library reaches any more, in
 * one pass: entries of an older format, of another schema version, of an outdated profile version and entries without
 * the clear text header that FileParseCache writes (all entries of releases before it). Their file names are hashes, so
 * the header inside the entry is the only way to tell them.
 *
 * - Only files named like cache entries are looked at, and only regular files (never a link): everything else in the
 *   directory stays, including the temporary files of a write that is going on (a write is renamed into place complete).
 * - A file that vanishes meanwhile is ignored. An entry that another process rewrote between the check and the delete
 *   is kept (its age and size are compared again); a small window remains, and the loss is one cache miss.
 * - Which profile versions are outdated is only known when the project names its current profiles. A profile that is
 *   not named, and an entry that does not know its profile, is never purged for its profile.
 */
final class CachePurger
{
    private const ENTRY_FILE_NAME_PATTERN = '/^[0-9a-f]{64}\.json$/D';

    public function __construct(private readonly string $directory) {}

    /**
     * @param int                   $currentFormatVersion the CacheKey::FORMAT_VERSION that is current
     * @param array<string, string> $currentProfiles      the current version of each profile by name; a profile of the
     *                                                    entry that is named here with another version is outdated
     */
    public function purgeOutdated(int $currentFormatVersion, array $currentProfiles = []): PurgeReport
    {
        $removedEntries = 0;
        $keptEntries = 0;
        $removedBytes = 0;
        $keptBytes = 0;

        foreach ($this->entryFiles() as $file) {
            $content = @file_get_contents($file);
            $size = @filesize($file);
            $modifiedAt = @filemtime($file);

            if ($content === false || $size === false || $modifiedAt === false) {
                continue;
            }

            if (!$this->isOutdated($content, $currentFormatVersion, $currentProfiles)) {
                ++$keptEntries;
                $keptBytes += $size;

                continue;
            }

            clearstatcache(true, $file);

            if (@filemtime($file) !== $modifiedAt || @filesize($file) !== $size) {
                // Rewritten meanwhile, or gone: not ours to judge any more.
                if (is_file($file)) {
                    ++$keptEntries;
                    $keptBytes += (int) @filesize($file);
                }

                continue;
            }

            if (@unlink($file)) {
                ++$removedEntries;
                $removedBytes += $size;
            } elseif (is_file($file)) {
                ++$keptEntries;
                $keptBytes += $size;
            }
        }

        return new PurgeReport($removedEntries, $keptEntries, $removedBytes, $keptBytes);
    }

    /**
     * @param array<string, string> $currentProfiles
     */
    private function isOutdated(string $content, int $currentFormatVersion, array $currentProfiles): bool
    {
        $data = json_decode($content, true);
        $header = is_array($data) ? ($data[FileParseCache::HEADER_KEY] ?? null) : null;

        if (!is_array($data) || !is_array($header) || ($data['schemaVersion'] ?? null) !== Document::SCHEMA_VERSION) {
            return true;
        }

        if (($header['formatVersion'] ?? null) !== $currentFormatVersion) {
            return true;
        }

        $name = $header['profileName'] ?? null;
        $version = $header['profileVersion'] ?? null;

        return is_string($name) && isset($currentProfiles[$name]) && $currentProfiles[$name] !== $version;
    }

    /**
     * @return list<string>
     */
    private function entryFiles(): array
    {
        // scandir() instead of glob(): a directory name may contain the characters [ * ? that glob() reads as patterns.
        $names = @scandir($this->directory);
        $files = [];

        foreach ($names === false ? [] : $names as $name) {
            $file = $this->directory . '/' . $name;

            if (preg_match(self::ENTRY_FILE_NAME_PATTERN, $name) === 1 && !is_link($file) && is_file($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }
}
