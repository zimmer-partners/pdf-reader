<?php

declare(strict_types=1);

namespace PdfReader\Structure;

/**
 * The side of the body text on which glosses stand.
 *
 * @internal Helper of the structure stages, not part of the public API.
 */
enum MarginSide
{
    case Left;
    case Right;
}
