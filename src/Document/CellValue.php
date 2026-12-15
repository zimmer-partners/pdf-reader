<?php

declare(strict_types=1);

namespace PdfReader\Document;

use InvalidArgumentException;

/**
 * The number of an amount cell: a whole number is an int, else a float. The unit is what the cell prints beside the
 * number ("%", "CHF", "Mio. CHF"); null for a plain number. The text of the cell stays as printed.
 */
final readonly class CellValue
{
    /**
     * @throws InvalidArgumentException when the number is not finite or the unit is an empty string
     */
    public function __construct(
        public int|float $number,
        public ?string $unit = null,
    ) {
        if (is_float($number) && !is_finite($number)) {
            throw new InvalidArgumentException('The number of a cell value must be finite.');
        }

        if ($unit === '') {
            throw new InvalidArgumentException('The unit of a cell value must not be empty.');
        }
    }

    /**
     * @return array{number: int|float, unit: ?string}
     */
    public function toArray(): array
    {
        return ['number' => $this->number, 'unit' => $this->unit];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $number = $data['number'] ?? null;
        $unit = $data['unit'] ?? null;

        if (!(is_int($number) || is_float($number) && is_finite($number)) || !(is_string($unit) && $unit !== '' || $unit === null)) {
            return null;
        }

        return new self($number, $unit);
    }
}
