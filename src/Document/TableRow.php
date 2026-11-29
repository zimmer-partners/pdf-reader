<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * One row of a table: its cells from left to right (every row of a table has the same number of cells) and whether it
 * is the header row.
 */
final readonly class TableRow
{
    /**
     * @param non-empty-list<TableCell> $cells
     */
    public function __construct(
        public array $cells,
        public bool $header = false,
    ) {
    }

    /**
     * @return array{header: bool, cells: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'header' => $this->header,
            'cells' => array_map(static fn (TableCell $cell): array => $cell->toArray(), $this->cells),
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!is_bool($data['header'] ?? null) || !is_array($data['cells'] ?? null) || $data['cells'] === [] || !array_is_list($data['cells'])) {
            return null;
        }

        $cells = [];
        foreach ($data['cells'] as $cellData) {
            $cell = is_array($cellData) ? TableCell::fromArray($cellData) : null;

            if ($cell === null) {
                return null;
            }

            $cells[] = $cell;
        }

        return new self($cells, $data['header']);
    }
}
