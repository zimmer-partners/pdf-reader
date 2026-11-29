<?php

declare(strict_types=1);

/**
 * Checks that the poppler programs the web view needs are installed: `composer check:poppler`.
 * Poppler is a system program that Composer cannot install:
 *   macOS:          brew install poppler
 *   Debian/Ubuntu:  apt install poppler-utils
 */

$missing = [];

foreach (['pdftotext', 'pdfinfo', 'pdftohtml', 'pdfimages', 'pdftocairo'] as $program) {
    $path = trim((string) shell_exec('command -v ' . escapeshellarg($program) . ' 2>/dev/null'));

    if ($path === '') {
        $missing[] = $program;
        continue;
    }

    $versionLine = trim((string) strtok((string) shell_exec(escapeshellarg($path) . ' -v 2>&1'), "\n"));
    echo sprintf("%-10s %s (%s)\n", $program, $path, $versionLine);
}

if ($missing !== []) {
    fwrite(STDERR, 'Missing: ' . implode(', ', $missing) . ". Install poppler (brew install poppler / apt install poppler-utils).\n");
    exit(1);
}

echo "poppler is installed.\n";
