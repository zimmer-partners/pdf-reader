<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Tools;

use PdfReader\Tools\CheckPart;
use PdfReader\Tools\ParallelCheckRunner;
use PHPUnit\Framework\TestCase;

/**
 * Real processes that run small PHP scripts. Where two of them have to meet, they wait for a file of the other one and
 * not for a time, so that a busy machine makes a test slower but does not make it fail.
 */
final class ParallelCheckRunnerTest extends TestCase
{
    private const GENEROUS_TIMEOUT_IN_SECONDS = 30;

    /** Given to every script: waits until as many files match the pattern, at most ten seconds, and says whether they do. */
    private const WAIT_FOR_FILES_FUNCTION = <<<'PHP'
        function haveFilesAppeared(string $pattern, int $count): bool
        {
            for ($attempt = 0; $attempt < 1000 && count(glob($pattern)) < $count; $attempt++) {
                usleep(10_000);
            }

            return count(glob($pattern)) >= $count;
        }
        PHP;

    private string $directory;

    /** @var resource */
    private $output;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/pdf-reader-check-' . bin2hex(random_bytes(4));
        mkdir($this->directory, 0700);
        $output = fopen('php://memory', 'w+');
        self::assertIsResource($output);
        $this->output = $output;
    }

    protected function tearDown(): void
    {
        fclose($this->output);
        exec('rm -rf ' . escapeshellarg($this->directory));
    }

    public function testPrintsTheWholeOutputOfEachPartInTheOrderOfTheParts(): void
    {
        $failedLabels = $this->runner(maxProcesses: 2)->runAllParts([
            $this->part('slow', 'echo "slow starts\n"; haveFilesAppeared(__DIR__ . "/fast.done", 1); fwrite(STDERR, "slow ends\n");'),
            $this->part('fast', 'echo "fast text\n"; touch(__DIR__ . "/fast.done");'),
        ]);

        self::assertSame([], $failedLabels);
        self::assertMatchesRegularExpression('/slow starts\nslow ends\n.*fast text\n/s', $this->printedText());
    }

    public function testRunsAsManyPartsAtOnceAsAllowed(): void
    {
        $waitForBoth = 'touch(__DIR__ . "/" . basename(__FILE__) . ".started"); exit(haveFilesAppeared(__DIR__ . "/*.started", 2) ? 0 : 1);';

        self::assertSame([], $this->runner(maxProcesses: 2)->runAllParts([
            $this->part('first', $waitForBoth),
            $this->part('second', $waitForBoth),
        ]));
    }

    public function testRunsNoMorePartsAtOnceThanAllowed(): void
    {
        // Each part fails when it finds another one at work; the pause leaves time to a process too many.
        $refuseCompany = <<<'PHP'
            touch(__FILE__ . '.working');
            usleep(100_000);
            $partsAtWork = count(glob(__DIR__ . '/*.working'));
            unlink(__FILE__ . '.working');
            exit($partsAtWork === 1 ? 0 : 1);
            PHP;

        self::assertSame([], $this->runner(maxProcesses: 1)->runAllParts([
            $this->part('first', $refuseCompany),
            $this->part('second', $refuseCompany),
            $this->part('third', $refuseCompany),
        ]));
    }

    public function testNamesEveryFailedPartAndRunsTheOthersToTheirEnd(): void
    {
        $failedLabels = $this->runner(maxProcesses: 1)->runAllParts([
            $this->part('broken', 'echo "first fault\n"; exit(1);'),
            $this->part('good', 'echo "good text\n";'),
            $this->part('broken too', 'echo "second fault\n"; exit(255);'),
        ]);

        self::assertSame(['broken', 'broken too'], $failedLabels);
        self::assertMatchesRegularExpression('/first fault.*FAILED: broken exited with 1.*good text.*second fault.*FAILED: broken too exited with 255/s', $this->printedText());
    }

    public function testCountsAPartEndedByASignalAsFailed(): void
    {
        self::assertSame(['killed'], $this->runner(maxProcesses: 1)->runAllParts([
            $this->part('killed', 'exec("kill -9 " . getmypid()); sleep(30);'),
        ]));
        self::assertStringContainsString('FAILED: killed ended by signal 9', $this->printedText());
    }

    public function testEndsAPartThatRunsOutOfTimeAndCountsItAsFailed(): void
    {
        $startedAtNanoseconds = hrtime(true);

        $failedLabels = $this->runner(maxProcesses: 1, timeoutInSeconds: 2)->runAllParts([
            $this->part('hanging', 'echo "last sign\n"; file_put_contents(__FILE__ . ".told", sys_get_temp_dir()); sleep(20);'),
            $this->part('good', 'echo "good text\n";'),
        ]);

        self::assertSame(['hanging'], $failedLabels);
        self::assertLessThan(10, (hrtime(true) - $startedAtNanoseconds) / 1_000_000_000);
        self::assertMatchesRegularExpression('/last sign.*good text/s', $this->printedText());
        self::assertDirectoryDoesNotExist((string) file_get_contents($this->directory . '/hanging.php.told'));
    }

    public function testCountsAProgramThatDoesNotExistAsFailed(): void
    {
        self::assertSame(['missing'], $this->runner(maxProcesses: 1)->runAllParts([
            new CheckPart('missing', [$this->directory . '/no-such-program']),
        ]));
    }

    /**
     * Tests look for files left in the temporary directory, so they would find those of the parts beside them.
     */
    public function testGivesEachPartATemporaryDirectoryOfItsOwnAndRemovesIt(): void
    {
        $tellDirectory = <<<'PHP'
            mkdir(sys_get_temp_dir() . '/left');
            touch(sys_get_temp_dir() . '/left/file');
            file_put_contents(__FILE__ . '.told', sys_get_temp_dir());
            PHP;

        self::assertSame([], $this->runner(maxProcesses: 2)->runAllParts([
            $this->part('first', $tellDirectory),
            $this->part('second', $tellDirectory),
        ]));

        $firstDirectory = (string) file_get_contents($this->directory . '/first.php.told');
        $secondDirectory = (string) file_get_contents($this->directory . '/second.php.told');
        self::assertNotSame($firstDirectory, $secondDirectory);
        self::assertNotContains(sys_get_temp_dir(), [$firstDirectory, $secondDirectory]);
        self::assertDirectoryDoesNotExist($firstDirectory);
        self::assertDirectoryDoesNotExist($secondDirectory);
    }

    public function testNamesAPartWhoseTemporaryDirectoryCannotBeRemovedAndRunsTheOthers(): void
    {
        $failedLabels = $this->runner(maxProcesses: 1)->runAllParts([
            $this->part('locking', 'file_put_contents(__FILE__ . ".told", sys_get_temp_dir()); mkdir(sys_get_temp_dir() . "/locked", 0000); echo "first text\n";'),
            $this->part('good', 'echo "good text\n";'),
        ]);
        $leftDirectory = (string) file_get_contents($this->directory . '/locking.php.told');
        rmdir($leftDirectory . '/locked');
        rmdir($leftDirectory);

        self::assertSame(['locking'], $failedLabels);
        self::assertMatchesRegularExpression('/first text.*FAILED: locking .*good text/s', $this->printedText());
    }

    public function testEndsTheRunningPartsWhenTheRunBreaksOff(): void
    {
        $closedOutput = fopen('php://memory', 'w+');
        self::assertIsResource($closedOutput);
        fclose($closedOutput);
        $hasBrokenOff = false;

        try {
            (new ParallelCheckRunner(2, self::GENEROUS_TIMEOUT_IN_SECONDS, $closedOutput))->runAllParts([
                $this->part('first', 'haveFilesAppeared(__DIR__ . "/sleeping.php.told", 1);'),
                $this->part('sleeping', <<<'PHP'
                    file_put_contents(__FILE__ . '.part', getmypid() . ' ' . sys_get_temp_dir());
                    rename(__FILE__ . '.part', __FILE__ . '.told');
                    sleep(20);
                    PHP),
            ]);
        } catch (\TypeError) {
            // PHP refuses to write to the closed output.
            $hasBrokenOff = true;
        }

        [$processId, $temporaryDirectory] = explode(' ', (string) file_get_contents($this->directory . '/sleeping.php.told'), 2);
        exec('kill -0 ' . (int) $processId . ' 2>&1', $answer, $exitCode);
        self::assertTrue($hasBrokenOff);
        self::assertNotSame(0, $exitCode, 'the sleeping process has ended');
        self::assertDirectoryDoesNotExist($temporaryDirectory);
    }

    public function testRefusesToRunNothing(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->runner(maxProcesses: 1)->runAllParts([]);
    }

    public function testRefusesToRunWithoutAProcess(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->runner(maxProcesses: 0);
    }

    private function runner(int $maxProcesses, int $timeoutInSeconds = self::GENEROUS_TIMEOUT_IN_SECONDS): ParallelCheckRunner
    {
        return new ParallelCheckRunner($maxProcesses, $timeoutInSeconds, $this->output);
    }

    private function part(string $label, string $script): CheckPart
    {
        $file = $this->directory . '/' . str_replace(' ', '-', $label) . '.php';
        file_put_contents($file, "<?php\n" . self::WAIT_FOR_FILES_FUNCTION . "\n" . $script);

        return new CheckPart($label, [PHP_BINARY, '-n', '-f', $file]);
    }

    private function printedText(): string
    {
        return (string) stream_get_contents($this->output, null, 0);
    }
}
