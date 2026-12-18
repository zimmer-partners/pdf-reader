<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use PdfReader\Document\Document;

/**
 * Deletes the entries of a cache directory (see FileParseCache) that no key of the current library reaches any more, in
 * one pass: entries of an older format, of another schema version, of an outdated profile version and entries without
 * the clear text header that FileParseCache writes (all entries of releases before it). Their file names are hashes, so
 * the header inside the entry is the only way to tell them; only its first bytes are read (CacheEntryHeader), never the
 * document, so a purge of a full cache stays cheap. An entry whose header is current is kept even when its body is damaged:
 * FileParseCache deletes it when it is looked up.
 *
 * - Only files named like cache entries are looked at, and only regular files (never a link): everything else in the
 *   directory stays, including the temporary files of a write that is going on (a write is renamed into place complete).
 * - A file that vanishes meanwhile is ignored. An entry that another process rewrote or replaced between the check and
 *   the delete is kept (its inode, size and age are compared again); a small window remains, and the loss is one cache
 *   miss.
 * - Which profile versions are outdated is only known when the project names its current profiles. A profile that is
 *   not named, and an entry that does not know its profile, is never purged for its profile.
 */
final class CachePurger
{
    public function __construct(private readonly string $directory) {}

    /**
     * @param int                                $currentFormatVersion the CacheKey::FORMAT_VERSION that is current
     * @param array<string, string|list<string>> $currentProfiles      the current version of each profile by name (a
     *                                                                 name may have several current versions, as a project
     *                                                                 with several conventions has); a profile of the
     *                                                                 entry that is named here with none of its current
     *                                                                 versions is outdated
     * @param string|null                        $pathOfEntryToKeep    an entry that is never deleted, for example the one
     *                                                                 that was just written
     */
    public function purgeOutdated(int $currentFormatVersion, array $currentProfiles = [], ?string $pathOfEntryToKeep = null): PurgeReport
    {
        $numberOfRemovedEntries = 0;
        $numberOfKeptEntries = 0;
        $removedSizeInBytes = 0;
        $keptSizeInBytes = 0;

        $isCurrent = static fn(?CacheEntryHeader $header): bool => $header !== null && self::isCurrent($header, $currentFormatVersion, $currentProfiles);

        foreach (CacheEntryFiles::in($this->directory) as $file) {
            $outcome = $file === $pathOfEntryToKeep ? $this->keepOrIgnore($file) : $this->deleteUnlessCurrentOrChanged($file, $isCurrent);

            if ($outcome === null) {
                continue;
            }

            if ($outcome['wasRemoved']) {
                ++$numberOfRemovedEntries;
                $removedSizeInBytes += $outcome['sizeInBytes'];
            } else {
                ++$numberOfKeptEntries;
                $keptSizeInBytes += $outcome['sizeInBytes'];
            }
        }

        return new PurgeReport($numberOfRemovedEntries, $numberOfKeptEntries, $removedSizeInBytes, $keptSizeInBytes);
    }

    /**
     * @param callable(?CacheEntryHeader): bool $isCurrent
     *
     * @return array{wasRemoved: bool, sizeInBytes: int}|null null when the file is gone or cannot be read
     */
    private function deleteUnlessCurrentOrChanged(string $file, callable $isCurrent): ?array
    {
        // The state is taken before the file is read, so that a rewrite during the read is seen below.
        $before = self::stateOf($file);

        if ($before === null || !is_readable($file)) {
            return null;
        }

        if ($isCurrent(CacheEntryHeader::readFrom($file))) {
            return ['wasRemoved' => false, 'sizeInBytes' => $before['sizeInBytes']];
        }

        $after = self::stateOf($file);

        if ($after !== $before) {
            // Rewritten or replaced meanwhile (not ours to judge any more), or gone.
            return $after === null ? null : ['wasRemoved' => false, 'sizeInBytes' => $after['sizeInBytes']];
        }

        if (@unlink($file)) {
            return ['wasRemoved' => true, 'sizeInBytes' => $before['sizeInBytes']];
        }

        // Not deletable: it stays, unless another process deleted it meanwhile.
        return is_file($file) ? ['wasRemoved' => false, 'sizeInBytes' => $before['sizeInBytes']] : null;
    }

    /**
     * @return array{wasRemoved: bool, sizeInBytes: int}|null
     */
    private function keepOrIgnore(string $file): ?array
    {
        $state = self::stateOf($file);

        return $state === null ? null : ['wasRemoved' => false, 'sizeInBytes' => $state['sizeInBytes']];
    }

    /**
     * @return array{identity: string, sizeInBytes: int}|null null when the file is gone; the identity changes when the
     *                                                        file is rewritten or replaced
     */
    private static function stateOf(string $file): ?array
    {
        clearstatcache(true, $file);
        $status = @stat($file);

        if ($status === false) {
            return null;
        }

        return ['identity' => $status['ino'] . ':' . $status['size'] . ':' . $status['mtime'], 'sizeInBytes' => $status['size']];
    }

    /**
     * @param array<string, string|list<string>> $currentProfiles
     */
    private static function isCurrent(CacheEntryHeader $header, int $currentFormatVersion, array $currentProfiles): bool
    {
        if ($header->schemaVersion !== Document::SCHEMA_VERSION || $header->formatVersion !== $currentFormatVersion) {
            return false;
        }

        $currentVersions = $header->profileName === null ? [] : (array) ($currentProfiles[$header->profileName] ?? []);

        return $currentVersions === [] || $header->profileVersion === null || in_array($header->profileVersion, $currentVersions, true);
    }
}
