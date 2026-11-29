<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

use PdfReader\Exception\PdfSourceException;
use PdfReader\Exception\PdfTooLargeException;

/**
 * Loads the PDF of an http or https address with curl: no redirect is followed, the answer is cut off at the size limit,
 * and the source waits after every request so that the origin is asked at the pace the caller chose. Messages carry the
 * address without its query string.
 */
final readonly class UrlPdfSource implements PdfSource
{
    private const USER_AGENT = 'pdf-reader corpus tool';
    private const CONNECT_TIMEOUT_SECONDS = 5;

    public function __construct(
        private int $timeoutSeconds = 60,
        private int $maxBytes = 25_000_000,
        private int $secondsBetweenRequests = 1,
    ) {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('The URL source needs the PHP extension curl (composer suggest ext-curl).');
        }
    }

    public function supports(string $location): bool
    {
        return self::isAddress($location);
    }

    public static function isAddress(string $location): bool
    {
        return preg_match('#^https?://#i', $location) === 1;
    }

    public function loadPdf(string $location): string
    {
        $shownAddress = self::addressWithoutSecrets($location);
        $handle = curl_init($location);

        if ($handle === false) {
            throw new PdfSourceException(sprintf('Request to %s could not be started', $shownAddress));
        }

        $download = new \stdClass();
        $download->body = '';
        $download->isTooLarge = false;
        $this->configureRequest($handle, $download);

        try {
            $hasFinished = curl_exec($handle) !== false;

            if ($download->isTooLarge || (!$hasFinished && curl_errno($handle) === CURLE_FILESIZE_EXCEEDED)) {
                throw new PdfTooLargeException(sprintf('The answer of %s is larger than %d bytes', $shownAddress, $this->maxBytes));
            }

            if (!$hasFinished) {
                throw new PdfSourceException(sprintf('Request to %s failed: %s', $shownAddress, curl_error($handle)));
            }

            $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);

            if ($statusCode < 200 || $statusCode > 299) {
                throw new PdfSourceException(sprintf('Request to %s answered HTTP %d', $shownAddress, $statusCode));
            }

            return $download->body;
        } finally {
            if ($this->secondsBetweenRequests > 0) {
                sleep($this->secondsBetweenRequests);
            }
        }
    }

    /**
     * Scheme, host, port and path: no user info, no query, no fragment, so that a message can be shown and logged.
     */
    private static function addressWithoutSecrets(string $location): string
    {
        $parts = parse_url($location);

        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return 'the address';
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '') . ($parts['path'] ?? '');
    }

    /**
     * @param \CurlHandle $handle
     * @param \stdClass   $download collects the body and notes that the limit was passed
     */
    private function configureRequest(\CurlHandle $handle, \stdClass $download): void
    {
        $maxBytes = $this->maxBytes;

        curl_setopt_array($handle, [
            // The body is collected here, so that an answer without an announced length is cut off as soon as it
            // exceeds the limit instead of filling the memory first.
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use ($download, $maxBytes): int {
                $download->body .= $chunk;

                if (strlen($download->body) > $maxBytes) {
                    $download->isTooLarge = true;

                    return 0;
                }

                return strlen($chunk);
            },
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            // Refuses at once when the server announces a size above the limit.
            CURLOPT_MAXFILESIZE_LARGE => $maxBytes,
        ]);
    }
}
