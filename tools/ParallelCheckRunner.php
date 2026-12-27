<?php

declare(strict_types=1);

namespace PdfReader\Tools;

use PdfReader\Corpus\TemporaryDirectory;

/**
 * Runs the parts of `composer check` at the same time, but never more of them than allowed. A part that fails does not
 * stop the others, so that one run shows every fault. The output of a part is printed as one piece, in the order of the
 * parts.
 *
 * Each part has a temporary directory of its own, because some tests look for files left in it.
 *
 * Not WorkerPool of the corpus tool: that one ends all programs at the first failure and shortens their messages.
 *
 * @phpstan-type RunningPart array{process: resource, startedAtNanoseconds: int, temporaryDirectory: string}
 */
final class ParallelCheckRunner
{
    private const PAUSE_BETWEEN_LOOKS_IN_MICROSECONDS = 10_000;
    private const NANOSECONDS_PER_SECOND = 1_000_000_000;
    /** SIGKILL, whose constant exists only with ext-pcntl. */
    private const KILL_SIGNAL = 9;

    /** @var array<int, RunningPart> by the position of the part */
    private array $runningParts = [];

    /** @var array<int, resource> the files that take the output of the started parts, by the position of the part */
    private array $outputFiles = [];

    /** @var array<int, string> how each ended part ended, by its position; a part that succeeded has an empty text */
    private array $faults = [];

    /** @var array<int, float> */
    private array $durationsInSeconds = [];

    /**
     * @param resource $printedOutput
     *
     * @throws \InvalidArgumentException when no process is allowed
     */
    public function __construct(
        private readonly int $maxProcesses,
        private readonly int $timeoutPerPartInSeconds,
        private $printedOutput,
    ) {
        if ($maxProcesses < 1) {
            throw new \InvalidArgumentException(sprintf('The check needs at least 1 process, not %d', $maxProcesses));
        }
    }

    /**
     * @param list<CheckPart> $parts started in this order
     *
     * @return list<string> the labels of the parts that failed
     *
     * @throws \InvalidArgumentException when there is no part, because a check of nothing must not succeed
     */
    public function runAllParts(array $parts): array
    {
        if ($parts === []) {
            throw new \InvalidArgumentException('There is nothing to check');
        }

        $this->faults = [];

        try {
            $this->runQueue($parts);
        } finally {
            // Nothing is left here unless the run broke off.
            $this->endRunningParts();
        }

        return $this->labelsOfFailedParts($parts);
    }

    /**
     * @param list<CheckPart> $parts
     */
    private function runQueue(array $parts): void
    {
        $nextToStart = 0;
        $nextToPrint = 0;

        while ($nextToPrint < count($parts)) {
            while ($nextToStart < count($parts) && count($this->runningParts) < $this->maxProcesses) {
                $this->startPart($nextToStart, $parts[$nextToStart]);
                $nextToStart++;
            }

            $this->collectEndedParts();

            while (isset($this->faults[$nextToPrint])) {
                $this->printPart($nextToPrint, $parts[$nextToPrint]);
                $nextToPrint++;
            }

            if ($this->runningParts !== []) {
                usleep(self::PAUSE_BETWEEN_LOOKS_IN_MICROSECONDS);
            }
        }
    }

    private function startPart(int $position, CheckPart $part): void
    {
        $startedAtNanoseconds = hrtime(true);
        $outputFile = tmpfile();

        if ($outputFile === false) {
            throw new \RuntimeException('No temporary file could be made for the output of ' . $part->label);
        }

        $this->outputFiles[$position] = $outputFile;
        // A file and not a pipe: nobody has to read it while the part runs, and both outputs keep their order.
        $descriptors = [['file', '/dev/null', 'r'], $outputFile, $outputFile];
        $temporaryDirectory = TemporaryDirectory::create();
        error_clear_last();
        $process = @proc_open($part->command, $descriptors, $pipes, null, ['TMPDIR' => $temporaryDirectory] + getenv());

        if (!is_resource($process)) {
            $this->faults[$position] = 'could not be started: ' . (error_get_last()['message'] ?? $part->command[0]);
            TemporaryDirectory::remove($temporaryDirectory);
            $this->durationsInSeconds[$position] = 0.0;

            return;
        }

        $this->runningParts[$position] = [
            'process' => $process,
            'startedAtNanoseconds' => $startedAtNanoseconds,
            'temporaryDirectory' => $temporaryDirectory,
        ];
    }

    private function collectEndedParts(): void
    {
        foreach ($this->runningParts as $position => $runningPart) {
            $status = proc_get_status($runningPart['process']);
            $seconds = (hrtime(true) - $runningPart['startedAtNanoseconds']) / self::NANOSECONDS_PER_SECOND;

            if ($status['running'] && $seconds < $this->timeoutPerPartInSeconds) {
                continue;
            }

            if ($status['running']) {
                proc_terminate($runningPart['process'], self::KILL_SIGNAL);
                $this->faults[$position] = sprintf('ended after %d seconds, it ran out of time', $this->timeoutPerPartInSeconds);
            } else {
                $this->faults[$position] = self::describeFault($status);
            }

            proc_close($runningPart['process']);
            $this->durationsInSeconds[$position] = $seconds;
            unset($this->runningParts[$position]);
            $this->removeTemporaryDirectory($position, $runningPart['temporaryDirectory']);
        }
    }

    /**
     * A directory that cannot be removed is a fault of its part and must not end the run.
     */
    private function removeTemporaryDirectory(int $position, string $temporaryDirectory): void
    {
        try {
            TemporaryDirectory::remove($temporaryDirectory);
        } catch (\UnexpectedValueException $exception) {
            $cause = 'left a temporary directory that cannot be removed: ' . $exception->getMessage();
            $this->faults[$position] = ltrim($this->faults[$position] . ', ' . $cause, ', ');
        }
    }

    private function endRunningParts(): void
    {
        foreach ($this->runningParts as $position => $runningPart) {
            proc_terminate($runningPart['process'], self::KILL_SIGNAL);
            proc_close($runningPart['process']);
            unset($this->runningParts[$position]);
            $this->faults[$position] = 'ended, because the run broke off';
            $this->removeTemporaryDirectory($position, $runningPart['temporaryDirectory']);
        }
    }

    /**
     * @param array{signaled: bool, termsig: int, exitcode: int, ...} $status
     */
    private static function describeFault(array $status): string
    {
        if ($status['signaled']) {
            return sprintf('ended by signal %d', $status['termsig']);
        }

        return $status['exitcode'] === 0 ? '' : sprintf('exited with %d', $status['exitcode']);
    }

    private function printPart(int $position, CheckPart $part): void
    {
        fwrite($this->printedOutput, sprintf("\n=== %s (%.1f s)\n", $part->label, $this->durationsInSeconds[$position]));
        rewind($this->outputFiles[$position]);
        stream_copy_to_stream($this->outputFiles[$position], $this->printedOutput);
        fclose($this->outputFiles[$position]);
        unset($this->outputFiles[$position]);

        if ($this->faults[$position] !== '') {
            fwrite($this->printedOutput, sprintf("\nFAILED: %s %s\n", $part->label, $this->faults[$position]));
        }
    }

    /**
     * @param list<CheckPart> $parts
     *
     * @return list<string>
     */
    private function labelsOfFailedParts(array $parts): array
    {
        $labels = [];

        foreach ($parts as $position => $part) {
            if ($this->faults[$position] !== '') {
                $labels[] = $part->label;
            }
        }

        return $labels;
    }
}
