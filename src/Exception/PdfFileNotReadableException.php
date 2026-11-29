<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The PDF file does not exist or cannot be read, so nothing can be made from it (not a cache key, not a document).
 */
final class PdfFileNotReadableException extends \RuntimeException {}
