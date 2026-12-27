<?php

declare(strict_types=1);

use PdfReader\Tools\CheckPart;
use PdfReader\Tools\IntegrationTestFiles;
use PdfReader\Tools\ParallelCheckRunner;

require __DIR__ . '/../vendor/autoload.php';

const MAX_PROCESSES = 4;
const TIMEOUT_PER_PART_IN_SECONDS = 240;
// Shorter than the limit above, so that Composer ends its program itself: the runner would end only Composer.
const COMPOSER_TIMEOUT_IN_SECONDS = 200;

$projectDirectory = dirname(__DIR__);
chdir($projectDirectory);
putenv('COMPOSER_PROCESS_TIMEOUT=' . COMPOSER_TIMEOUT_IN_SECONDS);

// Composer names its own program to its scripts; without it the one of the PATH is taken.
$composerBinary = getenv('COMPOSER_BINARY');
$composerCommand = is_string($composerBinary) && $composerBinary !== '' ? [PHP_BINARY, $composerBinary] : ['composer'];
$parts = [];

// The unit tests take longest, so they start with the first ones.
foreach (['check:style', 'check:analyse', 'test', 'check:file-sizes'] as $script) {
    $parts[] = new CheckPart('composer ' . $script, [...$composerCommand, $script]);
}

foreach ((new IntegrationTestFiles($projectDirectory))->listRelativePaths() as $testFile) {
    // Without the history of the test runs, which all of them would write at the same time.
    $parts[] = new CheckPart($testFile, [PHP_BINARY, 'vendor/bin/phpunit', '--fail-on-skipped', '--do-not-record-test-run-history', '--no-progress', $testFile]);
}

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
