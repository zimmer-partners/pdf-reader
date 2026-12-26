<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Runs several external programs at once, but never more than allowed: no shell, no input, and for each one a time limit
 * and a limit for the amount of output. The first failure ends all the others.
 *
 * One loop watches all processes through non-blocking pipes. A process that has closed its outputs is asked whether it
 * has ended and not waited for, because waiting would block the loop and with it every time limit.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 *
 * @phpstan-type RunningWorker array{call: WorkerCall, process: resource, openPipes: array<int, resource>, output: string, errors: string, deadline: float}
 */
final class WorkerPool
{
    private const STANDARD_OUTPUT = 1;
    private const STANDARD_ERROR = 2;
    private const CHUNK_BYTES = 65536;
    private const MAX_ERROR_TEXT_BYTES = 2000;
    private const WAIT_FOR_OUTPUT_MICROSECONDS = 200_000;
    /** Between closing its outputs and its end a process needs about a millisecond, and nothing reports the end. */
    private const WAIT_FOR_END_MICROSECONDS = 2_000;
    /** SIGKILL, whose constant exists only with ext-pcntl. */
    private const KILL_SIGNAL = 9;

    /** @var array<int, RunningWorker> by the position of the call; a process in it has not been reaped yet */
    private array $runningWorkers = [];

    /**
     * @throws \InvalidArgumentException when no process is allowed
     */
    public function __construct(private readonly int $maxProcesses)
    {
        if ($maxProcesses < 1) {
            throw new \InvalidArgumentException(sprintf('A pool needs at least 1 process, not %d', $maxProcesses));
        }
    }

    /**
     * @param list<WorkerCall> $calls started in this order
     *
     * @return list<string> the standard output of each call, in the order of the calls
     *
     * @throws \RuntimeException for the first call that fails; every other process has ended by then
     */
    public function run(array $calls): array
    {
        $outputs = [];
        $nextPosition = 0;

        try {
            while (count($outputs) < count($calls)) {
                while (isset($calls[$nextPosition]) && count($this->runningWorkers) < $this->maxProcesses) {
                    $this->startWorker($nextPosition, $calls[$nextPosition]);
                    $nextPosition++;
                }

                $this->readAvailableOutput();
                $outputs += $this->removeEndedWorkers();
                $this->assertNoWorkerIsOutOfTime();
            }
        } finally {
            $this->killRunningWorkers();
        }

        ksort($outputs);

        return array_values($outputs);
    }

    /**
     * @throws \RuntimeException when the program cannot be started
     */
    private function startWorker(int $position, WorkerCall $call): void
    {
        $descriptors = [0 => ['file', '/dev/null', 'r'], self::STANDARD_OUTPUT => ['pipe', 'w'], self::STANDARD_ERROR => ['pipe', 'w']];
        $process = @proc_open($call->command, $descriptors, $pipes);

        if (!is_resource($process)) {
            throw new \RuntimeException(sprintf('%s: cannot start %s', $call->label, $call->command[0]));
        }

        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }

        $this->runningWorkers[$position] = [
            'call' => $call,
            'process' => $process,
            'openPipes' => $pipes,
            'output' => '',
            'errors' => '',
            'deadline' => microtime(true) + $call->timeoutSeconds,
        ];
    }

    /**
     * Waits a short time for output and reads at most one chunk of each pipe, so that no process holds up the others.
     *
     * @throws \RuntimeException when a worker wrote too much, or when the waiting fails
     */
    private function readAvailableOutput(): void
    {
        $readyPipes = $this->waitForReadyPipes();

        foreach ($this->runningWorkers as $position => $worker) {
            foreach ($worker['openPipes'] as $descriptor => $pipe) {
                if (in_array($pipe, $readyPipes, true)) {
                    $this->readChunk($position, $descriptor, $pipe);
                }
            }
        }
    }

    /**
     * @return array<resource>
     *
     * @throws \RuntimeException
     */
    private function waitForReadyPipes(): array
    {
        $pipesByWorker = array_column($this->runningWorkers, 'openPipes');
        $readyPipes = array_merge(...$pipesByWorker);
        $waitMicroseconds = in_array([], $pipesByWorker, true) ? self::WAIT_FOR_END_MICROSECONDS : self::WAIT_FOR_OUTPUT_MICROSECONDS;

        // stream_select() refuses to wait for nothing.
        if ($readyPipes === []) {
            usleep($waitMicroseconds);

            return [];
        }

        $toWrite = null;
        $except = null;

        if (@stream_select($readyPipes, $toWrite, $except, 0, $waitMicroseconds) === false) {
            throw new \RuntimeException('Waiting for the output of the workers failed');
        }

        return $readyPipes;
    }

    /**
     * @param resource $pipe
     *
     * @throws \RuntimeException when the worker wrote too much
     */
    private function readChunk(int $position, int $descriptor, $pipe): void
    {
        $chunk = fread($pipe, self::CHUNK_BYTES);

        if ($chunk === false || ($chunk === '' && feof($pipe))) {
            fclose($pipe);
            unset($this->runningWorkers[$position]['openPipes'][$descriptor]);

            return;
        }

        if ($descriptor === self::STANDARD_ERROR) {
            // Read on even when the text is long enough: a full pipe would stop the worker.
            $this->runningWorkers[$position]['errors'] = substr($this->runningWorkers[$position]['errors'] . $chunk, 0, self::MAX_ERROR_TEXT_BYTES);

            return;
        }

        $call = $this->runningWorkers[$position]['call'];
        $this->runningWorkers[$position]['output'] .= $chunk;

        if (strlen($this->runningWorkers[$position]['output']) > $call->maxOutputBytes) {
            throw new \RuntimeException(sprintf('%s wrote more than %d bytes', $call->label, $call->maxOutputBytes));
        }
    }

    /**
     * @return array<int, string> the outputs of the workers that have ended, by the position of their call
     *
     * @throws \RuntimeException when one of them failed
     */
    private function removeEndedWorkers(): array
    {
        $outputs = [];

        foreach ($this->runningWorkers as $position => $worker) {
            if ($worker['openPipes'] !== []) {
                continue;
            }

            $status = proc_get_status($worker['process']);

            if ($status['running']) {
                continue;
            }

            // Its process id is free again from here on, so it must not be killed any more.
            unset($this->runningWorkers[$position]);
            proc_close($worker['process']);

            if ($status['exitcode'] !== 0) {
                throw new \RuntimeException(sprintf('%s exited with %d: %s', $worker['call']->label, $status['exitcode'], trim($worker['errors'])));
            }

            $outputs[$position] = $worker['output'];
        }

        return $outputs;
    }

    /**
     * @throws \RuntimeException
     */
    private function assertNoWorkerIsOutOfTime(): void
    {
        $now = microtime(true);

        foreach ($this->runningWorkers as $worker) {
            if ($now >= $worker['deadline']) {
                throw new \RuntimeException(sprintf('%s timed out after %d seconds', $worker['call']->label, $worker['call']->timeoutSeconds));
            }
        }
    }

    /**
     * Kills all before it waits for the first one, so that they end at the same time. proc_close() reaps them.
     */
    private function killRunningWorkers(): void
    {
        foreach ($this->runningWorkers as $worker) {
            proc_terminate($worker['process'], self::KILL_SIGNAL);
        }

        foreach ($this->runningWorkers as $worker) {
            foreach ($worker['openPipes'] as $pipe) {
                fclose($pipe);
            }

            proc_close($worker['process']);
        }

        $this->runningWorkers = [];
    }
}
