<?php

declare(strict_types=1);

namespace PdfReader\Cache;

/**
 * The files of a cache directory: the one place that says which names are cache entries (the key, 64 hex characters,
 * and `.json`) and how the directory is listed.
 *
 * @internal Helper of FileParseCache and CachePurger, not part of the public API.
 */
final class CacheEntryFiles
{
    private const ENTRY_FILE_NAME_PATTERN = '/^[0-9a-f]{64}\.json$/D';

    /**
     * @return list<string> the paths of the regular files that are named like cache entries (never a link)
     */
    public static function in(string $directory): array
    {
        $files = [];

        foreach (self::namesIn($directory) as $name) {
            $file = $directory . '/' . $name;

            if (preg_match(self::ENTRY_FILE_NAME_PATTERN, $name) === 1 && !is_link($file) && is_file($file)) {
                $files[] = $file;
            }
        }

        return $files;
    }

    /**
     * @return list<string> the names of everything in the directory (none when it cannot be read)
     */
    public static function namesIn(string $directory): array
    {
        // scandir() instead of glob(): a directory name may contain the characters [ * ? that glob() reads as patterns.
        $names = @scandir($directory);

        return $names === false ? [] : array_values(array_diff($names, ['.', '..']));
    }
}
