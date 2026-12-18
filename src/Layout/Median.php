<?php

declare(strict_types=1);

namespace PdfReader\Layout;

/**
 * @internal Helper of the text frame analysis, not part of the public API.
 */
final class Median
{
    /**
     * @param non-empty-list<float> $numbers
     */
    public static function of(array $numbers): float
    {
        sort($numbers);
        $middle = intdiv(count($numbers), 2);

        return count($numbers) % 2 === 1 ? $numbers[$middle] : ($numbers[$middle - 1] + $numbers[$middle]) / 2;
    }
}
