<?php

declare(strict_types=1);

use PdfReader\Tools\CheckPartList;
use PdfReader\Tools\ParallelCheckRunner;

require __DIR__ . '/../vendor/autoload.php';

const MAX_PROCESSES = 4;
const TIMEOUT_PER_PART_IN_SECONDS = 240;
// Shorter than the limit above, so that Composer ends its program itself: the runner would end only Composer.
const COMPOSER_TIMEOUT_IN_SECONDS = 200;

// This setting goes before TMPDIR, so the parts would share one temporary directory and could disturb each other.
if (ini_get('sys_temp_dir') !== '') {
    fwrite(STDERR, "The check needs an empty sys_temp_dir in php.ini, so that each part can have its own temporary directory.\n");
    exit(2);
}

$projectDirectory = dirname(__DIR__);
chdir($projectDirectory);
putenv('COMPOSER_PROCESS_TIMEOUT=' . COMPOSER_TIMEOUT_IN_SECONDS);

// Composer names its own program to its scripts; without it the one of the PATH is taken.
$composerBinary = getenv('COMPOSER_BINARY');
$composerCommand = is_string($composerBinary) && $composerBinary !== '' ? [PHP_BINARY, $composerBinary] : ['composer'];
$parts = (new CheckPartList($projectDirectory, $composerCommand))->buildParts();

$startedAtNanoseconds = hrtime(true);
$failedLabels = (new ParallelCheckRunner(MAX_PROCESSES, TIMEOUT_PER_PART_IN_SECONDS, STDOUT))->runAllParts($parts);
$seconds = (hrtime(true) - $startedAtNanoseconds) / 1_000_000_000;

if ($failedLabels === []) {
    printf("\nAll %d parts of the check are green (%.1f s).\n", count($parts), $seconds);
    exit(0);
}

fwrite(STDERR, sprintf("\n%d of %d parts of the check failed (%.1f s):\n", count($failedLabels), count($parts), $seconds));
foreach ($failedLabels as $failedLabel) {
    fwrite(STDERR, '  ' . $failedLabel . "\n");
}
exit(1);
