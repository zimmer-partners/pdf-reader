<?php

declare(strict_types=1);

namespace PdfReader\Tests\Integration\Corpus;

use PdfReader\Corpus\UrlPdfSource;
use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;
use PHPUnit\Framework\TestCase;

final class UrlPdfSourceServerTest extends TestCase
{
    /** @var resource|null */
    private $server;
    private string $baseUrl = '';

    protected function setUp(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $port = (int) substr((string) stream_socket_get_name($socket, false), strlen('127.0.0.1:'));
        fclose($socket);

        $command = [PHP_BINARY, '-S', '127.0.0.1:' . $port, __DIR__ . '/../../Support/pdf-server-router.php'];
        // One process answers one request at a time, which is all these sequential tests need (worker processes would be
        // left behind when the server is stopped).
        $server = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($server);
        $this->server = $server;
        $this->baseUrl = 'http://127.0.0.1:' . $port;

        for ($attempt = 0; $attempt < 50; ++$attempt) {
            $connection = @fsockopen('127.0.0.1', $port);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100_000);
        }

        self::fail('The test server did not start');
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);

            for ($attempt = 0; $attempt < 50 && proc_get_status($this->server)['running']; ++$attempt) {
                usleep(100_000);
            }

            if (proc_get_status($this->server)['running']) {
                proc_terminate($this->server, 9);
            }

            proc_close($this->server);
            $this->server = null;
        }
    }

    public function testLoadsAPdf(): void
    {
        $pdf = $this->source()->loadPdf($this->baseUrl . '/document.pdf');

        self::assertStringStartsWith('%PDF', $pdf);
        self::assertSame((string) file_get_contents(__DIR__ . '/../../fixtures/pdf/vector-boxes.pdf'), $pdf);
    }

    public function testAnAnswerOtherThan2xxIsRefusedWithoutTheQueryString(): void
    {
        try {
            $this->source()->loadPdf($this->baseUrl . '/missing.pdf?token=secret');
            self::fail('Loaded a missing PDF');
        } catch (PdfSourceException $error) {
            self::assertStringContainsString('404', $error->getMessage());
            self::assertStringNotContainsString('secret', $error->getMessage());
        }
    }

    public function testAnOversizedAnswerIsRefused(): void
    {
        $this->expectException(PdfTooLargeException::class);

        $this->source(maxBytes: 1000)->loadPdf($this->baseUrl . '/big.pdf');
    }

    public function testAnAnswerWithoutAnAnnouncedLengthIsCutOffAtTheLimit(): void
    {
        // Fails when the write function no longer counts the bytes: nothing else knows the size of this answer.
        $this->expectException(PdfTooLargeException::class);

        $this->source(maxBytes: 100_000)->loadPdf($this->baseUrl . '/chunked.pdf');
    }

    public function testAnAnnouncedSizeOverTheLimitIsRefusedBeforeTheBodyArrives(): void
    {
        // Fails when the announced size is no longer checked: the body never comes, so the request would end in the timeout.
        $this->expectException(PdfTooLargeException::class);

        $this->source(timeoutSeconds: 2, maxBytes: 1000)->loadPdf($this->baseUrl . '/announced.pdf');
    }

    public function testMessagesShowNeitherUserInfoNorQueryNorFragment(): void
    {
        $address = str_replace('http://', 'http://someuser:somesecret@', $this->baseUrl) . '/missing.pdf?token=querysecret#fragmentsecret';

        try {
            $this->source()->loadPdf($address);
            self::fail('Loaded a missing PDF');
        } catch (PdfSourceException $error) {
            foreach (['someuser', 'somesecret', 'querysecret', 'fragmentsecret'] as $secret) {
                self::assertStringNotContainsString($secret, $error->getMessage());
            }

            self::assertStringContainsString('/missing.pdf', $error->getMessage());
        }
    }

    public function testASlowAnswerRunsIntoTheTimeout(): void
    {
        $this->expectException(PdfSourceException::class);

        $this->source(timeoutSeconds: 1)->loadPdf($this->baseUrl . '/slow.pdf');
    }

    public function testARedirectIsNotFollowed(): void
    {
        $this->expectException(PdfSourceException::class);

        $this->source()->loadPdf($this->baseUrl . '/redirect.pdf');
    }

    public function testAnUnreachableServerIsRefused(): void
    {
        $this->expectException(PdfSourceException::class);

        $this->source()->loadPdf('http://127.0.0.1:1/document.pdf');
    }

    private function source(int $timeoutSeconds = 10, int $maxBytes = 25_000_000): UrlPdfSource
    {
        return new UrlPdfSource($timeoutSeconds, $maxBytes, 0);
    }
}
