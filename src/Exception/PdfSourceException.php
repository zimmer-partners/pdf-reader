<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * A PdfSource could not load the PDF of a location (missing file, failed request, no access).
 */
class PdfSourceException extends \RuntimeException {}
