<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * One line of a table of contents. Without an anchor the heading was not found and the entry is shown without a link.
 */
final readonly class TocEntry
{
    public function __construct(
        public string $title,
        public int $level,
        public ?string $anchor,
    ) {
    }

    /**
     * @return array{title: string, level: int, anchor: ?string}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'level' => $this->level, 'anchor' => $this->anchor];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        if (!is_string($data['title'] ?? null) || !is_int($data['level'] ?? null) || !(is_string($data['anchor'] ?? null) || ($data['anchor'] ?? null) === null)) {
            return null;
        }

        return new self($data['title'], $data['level'], $data['anchor'] ?? null);
    }
}
