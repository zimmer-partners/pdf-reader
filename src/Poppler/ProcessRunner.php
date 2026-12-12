<?php

declare(strict_types=1);

namespace PdfReader\Poppler;

use PdfReader\Exception\TextExtractionFailedException;

/**
 * Runs an external program: no shell (the command is an argument list), input through a pipe, a time limit and
 * a limit for the amount of output.
 *
 * Input and output go through non-blocking pipes at the same time. Writing all input first and reading afterwards
 * would deadlock as soon as the program starts writing while its input pipe is still full (a few dozen KB).
 *
 * @internal Runs the poppler programs for PopplerPdfTextExtractor, not part of the public API. Not final, so that tests
 * can replace it with a runner that records its calls.
 */
class ProcessRunner
{
    /** The code of the exception for a program that wrote more than allowed: it would do so again. */
    public const TOO_MUCH_OUTPUT_CODE = 1;

    private const CHUNK_BYTES = 65536;
    private const WAIT_MICROSECONDS = 200_000;
    private const MAX_ERROR_TEXT_BYTES = 2000;

    /**
     * @param list<string> $command program and arguments, no shell involved
     *
     * @return string what the program wrote to its standard output
     *
     * @throws TextExtractionFailedException
     */
    public function run(array $command, string $input, int $timeoutSeconds, int $maxOutputBytes): string
    {
        $process = @proc_open($command, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);

        if (!is_resource($process)) {
            throw new TextExtractionFailedException(sprintf('Cannot start %s', $command[0]));
        }

        foreach ($pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }

        $deadline = microtime(true) + $timeoutSeconds;
        $inputLength = strlen($input);
        $written = 0;
        $standardInputOpen = true;
        $readable = [1 => $pipes[1], 2 => $pipes[2]];
        $output = '';
        $errors = '';

        if ($inputLength === 0) {
            fclose($pipes[0]);
            $standardInputOpen = false;
        }

        while ($readable !== []) {
            if (microtime(true) >= $deadline) {
                $this->abort($process, $pipes, $standardInputOpen);
                throw new TextExtractionFailedException(sprintf('%s timed out after %d seconds', $command[0], $timeoutSeconds));
            }

            $toRead = array_values($readable);
            $toWrite = $standardInputOpen ? [$pipes[0]] : [];
            $except = null;

            if (@stream_select($toRead, $toWrite, $except, 0, self::WAIT_MICROSECONDS) === false) {
                $this->abort($process, $pipes, $standardInputOpen);
                throw new TextExtractionFailedException('Waiting for ' . $command[0] . ' failed');
            }

            if ($toWrite !== []) {
                $bytes = @fwrite($pipes[0], substr($input, $written, self::CHUNK_BYTES));
                $written += $bytes === false ? $inputLength : $bytes;

                if ($written >= $inputLength) {
                    fclose($pipes[0]);
                    $standardInputOpen = false;
                }
            }

            foreach ($toRead as $stream) {
                $key = array_search($stream, $readable, true);
                $chunk = fread($stream, self::CHUNK_BYTES);

                if ($chunk === false || ($chunk === '' && feof($stream))) {
                    fclose($stream);
                    unset($readable[$key]);
                    continue;
                }

                if ($key === 1) {
                    $output .= $chunk;

                    if (strlen($output) > $maxOutputBytes) {
                        $this->abort($process, $pipes, $standardInputOpen);
                        throw new TextExtractionFailedException(sprintf('%s wrote more than %d bytes', $command[0], $maxOutputBytes), self::TOO_MUCH_OUTPUT_CODE);
                    }
                } elseif (strlen($errors) < self::MAX_ERROR_TEXT_BYTES) {
                    $errors .= $chunk;
                }
            }
        }

        if ($standardInputOpen) {
            fclose($pipes[0]);
        }

        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            throw new TextExtractionFailedException(sprintf('%s exited with %d: %s', $command[0], $exitCode, trim(substr($errors, 0, self::MAX_ERROR_TEXT_BYTES))));
        }

        return $output;
    }

    /**
     * @param resource $process
     * @param array<int, resource> $pipes
     */
    private function abort($process, array $pipes, bool $standardInputOpen): void
    {
        proc_terminate($process, 9);

        foreach ($pipes as $key => $pipe) {
            if (is_resource($pipe) && ($key !== 0 || $standardInputOpen)) {
                @fclose($pipe);
            }
        }

        proc_close($process);
    }
}
