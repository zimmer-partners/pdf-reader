<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use PdfReader\Document\Document;

/**
 * The clear text header at the start of a cache entry (`cache`: the format version of the library, the name and the
 * version of the profile), written as the first key of the entry's JSON, right before the `schemaVersion` of the
 * document. File names are hashes, so the header is the only way to tell an outdated entry; and because it stands at the
 * start, a purge reads a short prefix of a file instead of decoding the whole document.
 *
 * @internal Part of the entry format of FileParseCache, not part of the public API.
 */
final readonly class CacheEntryHeader
{
    public const KEY = 'cache';

    private const FORMAT_VERSION_KEY = 'formatVersion';
    private const PROFILE_NAME_KEY = 'profileName';
    private const PROFILE_VERSION_KEY = 'profileVersion';
    private const SCHEMA_VERSION_KEY = 'schemaVersion';
    /**
     * A header is a few dozen bytes plus the name and the version of the profile; a header that does not end inside
     * this prefix counts as no header.
     */
    private const PREFIX_LENGTH_IN_BYTES = 4096;
    private const JSON_STRING_PATTERN = '"(?:[^"\\\\]|\\\\.)*"';

    public function __construct(
        public int $formatVersion,
        public ?string $profileName,
        public ?string $profileVersion,
        public int $schemaVersion = Document::SCHEMA_VERSION,
    ) {}

    /**
     * @return array<string, int|string|null> the value of the key KEY in the entry
     */
    public function toArray(): array
    {
        return [
            self::FORMAT_VERSION_KEY => $this->formatVersion,
            self::PROFILE_NAME_KEY => $this->profileName,
            self::PROFILE_VERSION_KEY => $this->profileVersion,
        ];
    }

    /**
     * Reads only the first bytes of the file and accepts exactly the shape that FileParseCache writes (the header as
     * the first key, the schema version right behind it). The rest of the file is never looked at, so a body that is
     * damaged does not matter here.
     *
     * @return self|null null when the file cannot be read or does not start with a header (an entry of a release
     *                   before the header, a damaged one)
     */
    public static function readFrom(string $file): ?self
    {
        $handle = @fopen($file, 'rb');

        if ($handle === false) {
            return null;
        }

        $prefix = (string) fread($handle, self::PREFIX_LENGTH_IN_BYTES);
        fclose($handle);

        $pattern = sprintf(
            '/\A\{"%s":\{"%s":(\d+),"%s":(null|%s),"%s":(null|%s)\},"%s":(\d+)[,}]/',
            self::KEY,
            self::FORMAT_VERSION_KEY,
            self::PROFILE_NAME_KEY,
            self::JSON_STRING_PATTERN,
            self::PROFILE_VERSION_KEY,
            self::JSON_STRING_PATTERN,
            self::SCHEMA_VERSION_KEY,
        );

        if (preg_match($pattern, $prefix, $matches) !== 1) {
            return null;
        }

        $profileName = json_decode($matches[2], true);
        $profileVersion = json_decode($matches[3], true);

        if (!(is_string($profileName) || $profileName === null) || !(is_string($profileVersion) || $profileVersion === null)) {
            return null;
        }

        return new self((int) $matches[1], $profileName, $profileVersion, (int) $matches[4]);
    }
}
