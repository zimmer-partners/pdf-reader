<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Tools;

use PdfReader\Tools\CheckPart;
use PdfReader\Tools\CheckPartList;
use PHPUnit\Framework\TestCase;

final class CheckPartListTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdf-reader-check-list-' . bin2hex(random_bytes(4));
        mkdir($this->directory . '/tests/Integration', 0700, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testHoldsEveryComposerScriptAndEveryIntegrationTestFile(): void
    {
        touch($this->directory . '/tests/Integration/OneTest.php');
        touch($this->directory . '/tests/Integration/OtherTest.php');

        $labels = array_map(
            static fn(CheckPart $part): string => $part->label,
            (new CheckPartList($this->directory, ['composer']))->buildParts(),
        );
        sort($labels);

        self::assertSame([
            'composer check:analyse',
            'composer check:file-sizes',
            'composer check:style',
            'composer test',
            'tests/Integration/OneTest.php',
            'tests/Integration/OtherTest.php',
        ], $labels);
    }

    public function testRefusesAProjectWithoutIntegrationTests(): void
    {
        $this->expectException(\RuntimeException::class);

        (new CheckPartList($this->directory, ['composer']))->buildParts();
    }

    /**
     * Without poppler the integration tests skip themselves; the check must not take that for a success.
     */
    public function testASkippedIntegrationTestFails(): void
    {
        self::assertSame(1, $this->exitCodeOfIntegrationTest('self::markTestSkipped();'));
        self::assertSame(0, $this->exitCodeOfIntegrationTest('self::assertTrue(true);'));
    }

    private function exitCodeOfIntegrationTest(string $body): int
    {
        $testFile = $this->directory . '/MadeUpTest.php';
        file_put_contents($testFile, sprintf(
            '<?php final class MadeUpTest extends \PHPUnit\Framework\TestCase { public function testOne(): void { %s } }',
            $body,
        ));
        $part = (new CheckPartList(dirname(__DIR__, 3), ['composer']))->buildPartOfIntegrationTest($testFile);
        exec('cd ' . escapeshellarg(dirname(__DIR__, 3)) . ' && ' . implode(' ', array_map(escapeshellarg(...), $part->command)), $printedLines, $exitCode);

        return $exitCode;
    }
}
