<?php

declare(strict_types=1);

namespace PdfReader\Completeness;

/**
 * A text that the reading left out: on which PDF page (counted from 1), what, and why.
 *
 * @internal Part of the list of removed text, not part of the public API.
 */
final readonly class RemovedText
{
    /**
     * @throws \InvalidArgumentException when the page is before the first or the text holds no character other than
     *                                   white space or format characters (U+00A0, U+200B, U+FEFF and their like)
     */
    public function __construct(public int $pdfPage, public string $text, public RemovalReason $reason)
    {
        if ($pdfPage < 1) {
            throw new \InvalidArgumentException(sprintf('A removed text stands on a page from 1 on, not on %d.', $pdfPage));
        }

        if (!self::holdsAVisibleCharacter($text)) {
            throw new \InvalidArgumentException('A removed text has a text.');
        }
    }

    /**
     * The entry of a text, or null for a text without a visible character or a page before the first: the list never
     * makes a conversion fail, so every place that removes text lists it through this factory.
     */
    public static function tryToList(int $pdfPage, string $text, RemovalReason $reason): ?self
    {
        return $pdfPage >= 1 && self::holdsAVisibleCharacter($text) ? new self($pdfPage, $text, $reason) : null;
    }

    /**
     * Whether a text holds a visible character: one that is no white space (a no-break space or another Unicode space is
     * white space) and no control or format character (U+200B, U+FEFF).
     */
    public static function holdsAVisibleCharacter(string $text): bool
    {
        return preg_match('/[^\s\p{Z}\p{C}]/u', $text) === 1;
    }
}
