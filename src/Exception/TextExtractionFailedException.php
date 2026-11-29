<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The program that turns a PDF into text failed, timed out or produced too much output.
 * The PDF itself may have been delivered fine: it is the conversion on this machine that did not work.
 */
final class TextExtractionFailedException extends \RuntimeException {}
