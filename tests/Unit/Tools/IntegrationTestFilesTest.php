<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Tools;

use PdfReader\Tools\IntegrationTestFiles;
use PHPUnit\Framework\TestCase;

final class IntegrationTestFilesTest extends TestCase
{
    /**
     * `composer check` runs the integration tests file by file. A file that PHPUnit takes into the suite and this list
     * does not would never run there, and nothing would say so. This test is a unit test, because it must run whatever the list holds.
     */
    public function testListsEveryFileOfTheIntegrationSuite(): void
    {
        $projectDirectory = dirname(__DIR__, 3);
        exec(sprintf(
            '%s %s --configuration %s --testsuite integration --list-test-files',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($projectDirectory . '/vendor/bin/phpunit'),
            escapeshellarg($projectDirectory . '/phpunit.xml.dist'),
        ), $printedLines, $exitCode);
        $filesOfTheSuite = [];

        foreach ($printedLines as $printedLine) {
            if (str_starts_with($printedLine, ' - ')) {
                $filesOfTheSuite[] = substr($printedLine, strlen(' - ' . $projectDirectory . '/'));
            }
        }
        sort($filesOfTheSuite);

        self::assertSame(0, $exitCode);
        self::assertContains('tests/Integration/Tools/ParallelCheckRunnerTest.php', $filesOfTheSuite);
        self::assertSame($filesOfTheSuite, (new IntegrationTestFiles($projectDirectory))->listRelativePaths());
    }
}
