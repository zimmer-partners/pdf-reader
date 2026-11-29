<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The PDF of a location is larger than the limit of the PdfSource that was asked for it.
 */
final class PdfTooLargeException extends PdfSourceException {}
