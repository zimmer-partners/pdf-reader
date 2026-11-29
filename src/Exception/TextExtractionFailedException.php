<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The program that turns a PDF into text failed, timed out or produced too much output.
 * Not an upstream problem: grosserrat.bs.ch answered, our own conversion did not work.
 */
final class TextExtractionFailedException extends \RuntimeException
{
}
