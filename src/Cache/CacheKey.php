<?php

declare(strict_types=1);

namespace PdfReader\Cache;

use InvalidArgumentException;
use PdfReader\Exception\PdfFileNotReadableException;
use PdfReader\Profile\ColumnReading;
use PdfReader\Profile\PageNumberReading;
use PdfReader\Profile\Profile;
use PdfReader\Structure\StructureStage;

/**
 * Names one cached result: the document that a profile made from a PDF file.
 *
 * The key is a hash of the PDF file's content, the name and the version of the profile, FORMAT_VERSION, the ordered
 * class names of the profile's stages and, for the measured column reading and for the scheme reading of page numbers only, those readings. Two profiles for the same PDF never share an entry. The class names are a safety
 * net: they catch added, removed and reordered stages, but not changed constructor arguments of a stage, so whoever
 * changes those raises the profile's version.
 *
 * The value is 64 hex characters, so it is safe as a file name.
 */
final readonly class CacheKey
{
    /**
     * Belongs to the library because it depends on the heuristics. Raise it when a change of the library changes what
     * a profile makes of a PDF (a stage, the layout reader, the raw data), so that every older entry becomes unused.
     */
    public const FORMAT_VERSION = 1;

    private const VALUE_PATTERN = '/^[0-9a-f]{64}$/D';
    private const HASH_ALGORITHM = 'sha256';

    /**
     * @throws InvalidArgumentException when the value is not a 64 character hex string
     */
    public function __construct(public string $value)
    {
        if (preg_match(self::VALUE_PATTERN, $value) !== 1) {
            throw new InvalidArgumentException('A cache key is a 64 character hex string.');
        }
    }

    /**
     * @throws PdfFileNotReadableException when the PDF file does not exist or cannot be read
     */
    public static function forPdfFileAndProfile(string $pdfFilePath, Profile $profile): self
    {
        // The warning is suppressed on purpose: a false result is turned into PdfFileNotReadableException right below.
        $pdfHash = is_file($pdfFilePath) ? @hash_file(self::HASH_ALGORITHM, $pdfFilePath) : false;

        if ($pdfHash === false) {
            throw new PdfFileNotReadableException('The PDF file cannot be read, so no cache key can be made for it.');
        }

        return self::fromPdfHash($pdfHash, $profile);
    }

    public static function forPdfAndProfile(string $pdf, Profile $profile): self
    {
        return self::fromPdfHash(hash(self::HASH_ALGORITHM, $pdf), $profile);
    }

    private static function fromPdfHash(string $pdfHash, Profile $profile): self
    {
        $stageClassNames = array_map(static fn(StructureStage $stage): string => $stage::class, $profile->stages);

        // Cannot throw: a Profile refuses a name or a version that is not valid UTF-8, and everything else is ASCII.
        // The readings are part of the key for Measured and Scheme only, so that every key of the standard readings stays as it was.
        $readings = [
            ...($profile->columnReading === ColumnReading::Measured ? [ColumnReading::Measured->value] : []),
            ...($profile->pageNumberReading === PageNumberReading::NumberingScheme ? [PageNumberReading::NumberingScheme->value] : []),
        ];
        $parts = json_encode(
            [self::FORMAT_VERSION, $pdfHash, $profile->name, $profile->version, $stageClassNames, ...$readings],
            JSON_THROW_ON_ERROR,
        );

        return new self(hash(self::HASH_ALGORITHM, $parts));
    }
}
