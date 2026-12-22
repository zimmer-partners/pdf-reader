<?php

declare(strict_types=1);

use PdfReader\Tools\LargeFileFinder;

require __DIR__ . '/../vendor/autoload.php';

$baseDirectory = dirname(__DIR__);
$listOfTrackedFiles = shell_exec('git -C ' . escapeshellarg($baseDirectory) . ' ls-files -z');

if (!is_string($listOfTrackedFiles)) {
    fwrite(STDERR, "The files of the repository could not be listed with git.\n");
    exit(2);
}

$trackedPaths = array_values(array_filter(
    explode("\0", $listOfTrackedFiles),
    static fn(string $path): bool => $path !== '',
));

$largeFiles = array_values(array_filter(
    (new LargeFileFinder($baseDirectory))->findFilesOverTheLimit($trackedPaths),
    static fn(string $path): bool => !isKeptInGitLfs($baseDirectory, $path),
));

if ($largeFiles === []) {
    echo "No committed file outside Git LFS is larger than about 1 MB.\n";
    exit(0);
}

fwrite(STDERR, "These files are larger than about 1 MB and not kept in Git LFS: add their type to the LFS rules of .gitattributes or decide first how to keep them.\n");
foreach ($largeFiles as $largeFile) {
    fwrite(STDERR, '  ' . $largeFile . "\n");
}
exit(1);

function isKeptInGitLfs(string $baseDirectory, string $path): bool
{
    $attribute = shell_exec(
        'git -C ' . escapeshellarg($baseDirectory) . ' check-attr filter -- ' . escapeshellarg($path),
    );

    return is_string($attribute) && str_ends_with(trim($attribute), ': filter: lfs');
}
