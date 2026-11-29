<?php

declare(strict_types=1);

/**
 * Router of the PHP built-in server that the URL source test starts: a small PDF, a 404, a slow answer, an oversized
 * answer with and without an announced length, an announced size that never arrives, and a redirect.
 */
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

switch ($path) {
    case '/document.pdf':
        header('Content-Type: application/pdf');
        readfile(__DIR__ . '/../fixtures/pdf/vector-boxes.pdf');

        break;
    case '/slow.pdf':
        sleep(3);
        header('Content-Type: application/pdf');
        echo "%PDF-1.4\nslow";

        break;
    case '/big.pdf':
        header('Content-Type: application/pdf');
        echo "%PDF-1.4\n" . str_repeat('x', 200_000);

        break;
    case '/chunked.pdf':
        // No announced length: only the write function of the client can stop it.
        header('Content-Type: application/pdf');
        echo "%PDF-1.4\n";

        for ($chunk = 0; $chunk < 200; ++$chunk) {
            echo str_repeat('x', 5000);
            flush();
        }

        break;
    case '/announced.pdf':
        // Announces 50 MB, sends a few bytes and then stalls: only the announced size can make the client refuse it
        // before the timeout.
        header('Content-Type: application/pdf');
        header('Content-Length: 50000000');
        echo "%PDF-1.4\n";
        flush();
        sleep(5);

        break;
    case '/redirect.pdf':
        header('Location: /document.pdf', true, 302);

        break;
    default:
        http_response_code(404);
        echo 'Not found';
}
