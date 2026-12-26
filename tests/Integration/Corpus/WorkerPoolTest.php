<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\WorkerCall;
use PdfReader\Corpus\WorkerPool;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * Real processes that run small PHP scripts. Where two processes have to meet, they wait for a file of the other one and
 * not for a time, so that a busy machine makes a test slower but does not make it fail.
 */
final class WorkerPoolTest extends TestCase
{
    private const GENEROUS_TIMEOUT_SECONDS = 30;
    private const GENEROUS_OUTPUT_BYTES = 1_000_000;
    private const LONGEST_WAIT_FOR_THE_END_SECONDS = 5;

    /** Given to every script: waits until as many files match the pattern, at most ten seconds. */
    private const WAIT_FOR_FILES_FUNCTION = <<<'PHP'
        function waitForFiles(string $pattern, int $count): void
        {
            for ($attempt = 0; $attempt < 1000 && count(glob($pattern)) < $count; $attempt++) {
                usleep(10_000);
            }
        }
        PHP;

    /** Tells the process id; the renaming makes the file appear together with its content. */
    private const TELL_PROCESS_ID = <<<'PHP'
        file_put_contents(__DIR__ . '/id.part', (string) getmypid());
        rename(__DIR__ . '/id.part', __DIR__ . '/sleeper.id');
        PHP;
    private const TELL_PROCESS_ID_AND_SLEEP = self::TELL_PROCESS_ID . "\nsleep(30);";

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/pdfreader-pool-' . bin2hex(random_bytes(4));
        mkdir($this->root, 0700);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function testReturnsTheOutputsInTheOrderOfTheCalls(): void
    {
        $outputs = (new WorkerPool(2))->run([
            $this->call('first', 'usleep(300_000); echo "slow";'),
            $this->call('second', 'echo "fast";'),
        ]);

        self::assertSame(['slow', 'fast'], $outputs);
    }

    public function testRunsNoMoreProcessesThanAllowedAndAsManyAsAllowed(): void
    {
        $calls = [];

        foreach (range(1, 6) as $number) {
            // The first three go on only when three have started; the pause leaves time to a process too many.
            $calls[] = $this->call('call' . $number, <<<'PHP'
                $name = basename(__FILE__, '.php');
                file_put_contents(__DIR__ . '/' . $name . '.start', sprintf('%.6F', microtime(true)));
                waitForFiles(__DIR__ . '/*.start', 3);
                usleep(150_000);
                file_put_contents(__DIR__ . '/' . $name . '.end', sprintf('%.6F', microtime(true)));
                PHP);
        }

        (new WorkerPool(3))->run($calls);

        self::assertSame(3, $this->largestNumberOfProcessesAtOnce());
    }

    public function testReadsMoreThanAPipeHoldsOnBothStreams(): void
    {
        $script = 'foreach (range(1, 100) as $part) { fwrite(STDERR, str_repeat("e", 3000)); fwrite(STDOUT, str_repeat("%s", 3000)); }';

        $outputs = (new WorkerPool(2))->run([
            $this->call('first', sprintf($script, 'a')),
            $this->call('second', sprintf($script, 'b')),
        ]);

        self::assertCount(2, $outputs);
        self::assertTrue($outputs[0] === str_repeat('a', 300_000), 'the first output is whole and not mixed');
        self::assertTrue($outputs[1] === str_repeat('b', 300_000), 'the second output is whole and not mixed');
    }

    #[RequiresPhpExtension('posix')]
    public function testNamesTheCallThatFailsAndEndsTheOthers(): void
    {
        $started = microtime(true);

        $message = $this->messageOfTheFailure(new WorkerPool(2), [
            $this->call('sleeping document', self::TELL_PROCESS_ID_AND_SLEEP),
            $this->call('broken document', 'waitForFiles(__DIR__ . "/sleeper.id", 1); fwrite(STDERR, "broken"); exit(3);'),
        ]);

        self::assertLessThan(self::LONGEST_WAIT_FOR_THE_END_SECONDS, microtime(true) - $started);
        self::assertStringContainsString('broken document', $message);
        self::assertStringContainsString('exited with 3', $message);
        self::assertStringEndsWith('broken', $message);
        $this->assertTheSleeperHasEnded();
    }

    public function testCutsALongErrorTextInTheMessage(): void
    {
        $message = $this->messageOfTheFailure(new WorkerPool(1), [
            $this->call('document', 'fwrite(STDERR, str_repeat("e", 100_000)); exit(1);'),
        ]);

        self::assertStringEndsWith('exited with 1: ' . str_repeat('e', 2000), $message);
    }

    #[RequiresPhpExtension('posix')]
    public function testEndsTheOthersWhenACallCannotBeStarted(): void
    {
        $started = microtime(true);

        try {
            (new WorkerPool(2))->run([
                $this->call('sleeping document', self::TELL_PROCESS_ID_AND_SLEEP),
                $this->call('short document', 'waitForFiles(__DIR__ . "/sleeper.id", 1);'),
                new WorkerCall('no program', [], self::GENEROUS_TIMEOUT_SECONDS, self::GENEROUS_OUTPUT_BYTES),
            ]);
            self::fail('A call without a program cannot be started.');
        } catch (\ValueError) {
            self::assertLessThan(self::LONGEST_WAIT_FOR_THE_END_SECONDS, microtime(true) - $started);
            $this->assertTheSleeperHasEnded();
        }
    }

    #[RequiresPhpExtension('posix')]
    public function testEndsTheOthersWhenAProgramDoesNotExist(): void
    {
        $started = microtime(true);

        $message = $this->messageOfTheFailure(new WorkerPool(2), [
            $this->call('sleeping document', self::TELL_PROCESS_ID_AND_SLEEP),
            $this->call('short document', 'waitForFiles(__DIR__ . "/sleeper.id", 1);'),
            new WorkerCall('missing program', [$this->root . '/no-such-program'], self::GENEROUS_TIMEOUT_SECONDS, self::GENEROUS_OUTPUT_BYTES),
        ]);

        self::assertLessThan(self::LONGEST_WAIT_FOR_THE_END_SECONDS, microtime(true) - $started);
        // Where PHP starts programs with posix_spawn(), proc_open() itself fails and gives the cause. Where it forks,
        // only the child notices that the program is missing, and ends with 127.
        self::assertMatchesRegularExpression('/^missing program(: cannot start .+no-such-program: .+| exited with 127: .*)$/s', $message);
        $this->assertTheSleeperHasEnded();
    }

    #[RequiresPhpExtension('posix')]
    public function testNamesTheSignalThatEndedACall(): void
    {
        $message = $this->messageOfTheFailure(new WorkerPool(1), [
            $this->call('killed document', 'posix_kill(getmypid(), 9); sleep(30);'),
        ]);

        self::assertStringContainsString('killed document was ended by signal 9', $message);
    }

    #[RequiresPhpExtension('posix')]
    public function testEndsACallThatRunsOutOfTime(): void
    {
        $message = $this->messageOfTheFailure(new WorkerPool(1), [
            $this->call('slow document', self::TELL_PROCESS_ID_AND_SLEEP, timeoutSeconds: 1),
        ]);

        self::assertStringContainsString('slow document', $message);
        self::assertStringContainsString('timed out after 1 seconds', $message);
        $this->assertTheSleeperHasEnded();
    }

    #[RequiresPhpExtension('posix')]
    public function testEndsACallThatClosesItsOutputAndGoesOn(): void
    {
        $message = $this->messageOfTheFailure(new WorkerPool(1), [
            $this->call('silent document', 'fclose(STDOUT); fclose(STDERR);' . "\n" . self::TELL_PROCESS_ID_AND_SLEEP, timeoutSeconds: 1),
        ]);

        self::assertStringContainsString('silent document', $message);
        self::assertStringContainsString('timed out after 1 seconds', $message);
        $this->assertTheSleeperHasEnded();
    }

    public function testCountsTheTimeOfACallFromItsOwnStart(): void
    {
        $outputs = (new WorkerPool(1))->run([
            $this->call('long document', 'usleep(1_100_000); echo "long";'),
            $this->call('short document', 'echo "short";', timeoutSeconds: 1),
        ]);

        self::assertSame(['long', 'short'], $outputs);
    }

    #[RequiresPhpExtension('posix')]
    public function testEndsACallThatWritesTooMuch(): void
    {
        $message = $this->messageOfTheFailure(new WorkerPool(1), [
            $this->call('chatty document', self::TELL_PROCESS_ID . "\n" . 'echo str_repeat("x", 1001); sleep(30);', maxOutputBytes: 1000),
        ]);

        self::assertStringContainsString('chatty document', $message);
        self::assertStringContainsString('wrote more than 1000 bytes', $message);
        $this->assertTheSleeperHasEnded();
    }

    public function testAcceptsAnOutputAsLongAsTheLimit(): void
    {
        $outputs = (new WorkerPool(1))->run([
            $this->call('document', 'echo str_repeat("x", 1000);', maxOutputBytes: 1000),
        ]);

        self::assertSame([str_repeat('x', 1000)], $outputs);
    }

    public function testACallThatReadsItsInputFindsTheEndOfItAtOnce(): void
    {
        $outputs = (new WorkerPool(1))->run([
            $this->call('reading document', 'echo strlen(stream_get_contents(STDIN)), " bytes read";', timeoutSeconds: 5),
        ]);

        self::assertSame(['0 bytes read'], $outputs);
    }

    /**
     * The limit of a running process can only be narrowed, so the pool runs in a process of its own.
     */
    public function testStartsCallsWherePhpMayOpenOnlySomeDirectories(): void
    {
        $sources = dirname(__DIR__, 3) . '/src/Corpus';
        $worker = $this->call('document', 'echo "started";');
        $script = $this->root . '/pool.php';
        file_put_contents($script, sprintf(
            '<?php require %s; require %s; echo (new %s(1))->run([new %s("document", %s, 30, 1000)])[0];',
            var_export($sources . '/WorkerCall.php', true),
            var_export($sources . '/WorkerPool.php', true),
            WorkerPool::class,
            WorkerCall::class,
            var_export($worker->command, true),
        ));
        $command = [PHP_BINARY, '-n', '-d', 'display_errors=1', '-d', 'open_basedir=' . $this->root . PATH_SEPARATOR . $sources, '-f', $script];

        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $lines, $status);

        self::assertSame([0, 'started'], [$status, implode("\n", $lines)]);
    }

    public function testNoCallsGiveNoOutputs(): void
    {
        self::assertSame([], (new WorkerPool(4))->run([]));
    }

    public function testRefusesCallsThatAreNoList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('list');

        (new WorkerPool(1))->run([1 => $this->call('document', 'echo "text";')]);
    }

    public function testRefusesAPoolWithoutProcesses(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WorkerPool(0);
    }

    private function call(string $label, string $script, int $timeoutSeconds = self::GENEROUS_TIMEOUT_SECONDS, int $maxOutputBytes = self::GENEROUS_OUTPUT_BYTES): WorkerCall
    {
        $file = $this->root . '/' . str_replace(' ', '-', $label) . '.php';
        file_put_contents($file, "<?php\n" . self::WAIT_FOR_FILES_FUNCTION . "\n" . $script . "\n");

        // Without the php.ini of the machine: the scripts need no extension and start faster.
        return new WorkerCall($label, [PHP_BINARY, '-n', '-f', $file], $timeoutSeconds, $maxOutputBytes);
    }

    /**
     * @param list<WorkerCall> $calls
     */
    private function messageOfTheFailure(WorkerPool $pool, array $calls): string
    {
        try {
            $pool->run($calls);
        } catch (\RuntimeException $error) {
            return $error->getMessage();
        }

        self::fail('One of the calls has to fail.');
    }

    private function assertTheSleeperHasEnded(): void
    {
        $processId = (int) file_get_contents($this->root . '/sleeper.id');

        self::assertGreaterThan(0, $processId);
        self::assertFalse(posix_kill($processId, 0), 'the process is still there, running or not reaped');
    }

    private function largestNumberOfProcessesAtOnce(): int
    {
        $changes = [];

        foreach (['start' => 1, 'end' => -1] as $extension => $change) {
            foreach (glob($this->root . '/*.' . $extension) ?: [] as $file) {
                $changes[] = [(float) file_get_contents($file), $change];
            }
        }

        // At the same time an end (-1) comes before a start (1).
        sort($changes);
        $running = 0;
        $largest = 0;

        foreach ($changes as [, $change]) {
            $running += $change;
            $largest = max($largest, $running);
        }

        return $largest;
    }
}
