<?php

declare(strict_types=1);

namespace PdfReader\Tools;

/**
 * Finds the files of the integration suite of `phpunit.xml.dist`, so that `composer check` can run them side by side.
 */
final readonly class IntegrationTestFiles
{
    private const DIRECTORY = 'tests/Integration';
    /** The ending by which PHPUnit finds the test files of a directory. */
    private const FILE_NAME_ENDING = 'Test.php';

    public function __construct(private string $projectDirectory) {}

    /**
     * @return list<string> sorted paths below the project directory
     */
    public function listRelativePaths(): array
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            $this->projectDirectory . '/' . self::DIRECTORY,
            \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME,
        ));
        $relativePaths = [];

        foreach ($files as $path) {
            if (str_ends_with($path, self::FILE_NAME_ENDING)) {
                $relativePaths[] = substr($path, strlen($this->projectDirectory . '/'));
            }
        }
        sort($relativePaths);

        return $relativePaths;
    }
}
