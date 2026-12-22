<?php

declare(strict_types=1);

namespace PdfReader\Tools;

/**
 * Finds files that are larger than the limit. A large file outside Git LFS must never be committed: it would stay in the
 * history for good (the build check leaves out the files that `.gitattributes` keeps in LFS).
 */
final readonly class LargeFileFinder
{
    public const DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES = 1_000_000;

    public function __construct(
        private string $baseDirectory,
        private int $maximumFileSizeInBytes = self::DEFAULT_MAXIMUM_FILE_SIZE_IN_BYTES,
    ) {}

    /**
     * @param list<string> $relativePaths paths below the base directory
     *
     * @return list<string> the paths of the files that are larger than the limit
     */
    public function findFilesOverTheLimit(array $relativePaths): array
    {
        $filesOverTheLimit = [];

        foreach ($relativePaths as $relativePath) {
            $absolutePath = $this->baseDirectory . '/' . $relativePath;

            // A tracked file that is deleted in the working directory has no size; the deletion is not a problem here.
            if (!is_file($absolutePath)) {
                continue;
            }

            if (filesize($absolutePath) > $this->maximumFileSizeInBytes) {
                $filesOverTheLimit[] = $relativePath;
            }
        }

        return $filesOverTheLimit;
    }
}
