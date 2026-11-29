<?php

declare(strict_types=1);

namespace PdfReader\Exception;

/**
 * The PDF holds too little text to make a document of it (a scan, for example).
 */
final class NoTextException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The PDF holds too little text, it is probably a scan.');
    }
}
