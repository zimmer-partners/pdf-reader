<?php

declare(strict_types=1);

namespace PdfReader\Tests\Unit\Poppler;

use PdfReader\Exception\TextExtractionFailedException;
use PdfReader\Poppler\ProcessRunner;
use PHPUnit\Framework\TestCase;

final class ProcessRunnerTest extends TestCase
{
    public function testReturnsWhatTheProgramWrites(): void
    {
        self::assertSame("hello\n", (new ProcessRunner())->run(['echo', 'hello'], '', 10, 1000));
    }

    public function testFeedsTheInputThroughThePipe(): void
    {
        self::assertSame('Grüezi Welt', (new ProcessRunner())->run(['cat'], 'Grüezi Welt', 10, 1000));
    }

    public function testDoesNotBlockWhenTheInputIsMuchLargerThanThePipeBuffer(): void
    {
        // cat writes while it reads: writing everything first and reading afterwards would deadlock at about 64 KB.
        $input = str_repeat("Zeile mit etwas Text für den Test der Pipe\n", 50_000);

        $output = (new ProcessRunner())->run(['cat'], $input, 20, 10_000_000);

        self::assertSame(strlen($input), strlen($output));
        self::assertSame(md5($input), md5($output));
    }

    public function testFailsWhenTheProgramExitsWithAnError(): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessageMatches('/exited with 3/');

        (new ProcessRunner())->run(['sh', '-c', 'echo problem >&2; exit 3'], '', 10, 1000);
    }

    public function testReportsTheErrorOutputOfAFailedProgram(): void
    {
        try {
            (new ProcessRunner())->run(['sh', '-c', 'echo "kaputt" >&2; exit 1'], '', 10, 1000);
            self::fail('expected an exception');
        } catch (TextExtractionFailedException $error) {
            self::assertStringContainsString('kaputt', $error->getMessage());
        }
    }

    public function testStopsAProgramThatTakesTooLong(): void
    {
        $started = microtime(true);

        try {
            (new ProcessRunner())->run(['sleep', '10'], '', 1, 1000);
            self::fail('expected an exception');
        } catch (TextExtractionFailedException $error) {
            self::assertStringContainsString('timed out', $error->getMessage());
        }

        self::assertLessThan(4.0, microtime(true) - $started, 'the program was stopped after the time limit');
    }

    public function testStopsAProgramThatWritesMoreThanAllowed(): void
    {
        $this->expectException(TextExtractionFailedException::class);
        $this->expectExceptionMessageMatches('/more than/');

        (new ProcessRunner())->run(['sh', '-c', 'yes'], '', 10, 10_000);
    }

    public function testFailsForAProgramThatDoesNotExist(): void
    {
        $this->expectException(TextExtractionFailedException::class);

        (new ProcessRunner())->run(['/nonexistent/program-for-the-test'], '', 10, 1000);
    }
}
