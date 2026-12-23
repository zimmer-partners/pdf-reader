<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * How a rotated word is set, taken from a fragment of its line.
 *
 * @internal Helper of the layout reader, not part of the public API.
 */
final readonly class RotatedWordStyle
{
    public function __construct(
        public float $fontSize,
        public bool $isBold,
        public bool $isItalic,
    ) {}
}
