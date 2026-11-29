<?php

declare(strict_types=1);

/**
 * Router of the PHP built-in server that the URL source test starts: a small PDF, a 404, a slow answer, an oversized
 * answer and a redirect.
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
    case '/redirect.pdf':
        header('Location: /document.pdf', true, 302);

        break;
    default:
        http_response_code(404);
        echo 'Not found';
}
