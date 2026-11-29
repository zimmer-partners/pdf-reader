<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * The result of parsing a PDF: the title if the text shows one clearly, and the blocks of the body. The raw data
 * (toArray) carries a schema version, so that whoever reads stored or exchanged data can tell which shape it has.
 */
final readonly class Document
{
    /** Raised whenever the shape of the raw data changes; fromArray refuses data of any other version. */
    public const SCHEMA_VERSION = 1;

    /**
     * @param list<TextBlock> $blocks
     */
    public function __construct(
        public ?string $title,
        public array $blocks,
    ) {}

    /**
     * @return array{schemaVersion: int, title: ?string, blocks: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'schemaVersion' => self::SCHEMA_VERSION,
            'title' => $this->title,
            'blocks' => array_map(static fn(TextBlock $block): array => $block->toArray(), $this->blocks),
        ];
    }

    /**
     * @param array<mixed> $data
     *
     * @return self|null null when the data is not what toArray() produces: another schema version or damaged data
     */
    public static function fromArray(array $data): ?self
    {
        if (($data['schemaVersion'] ?? null) !== self::SCHEMA_VERSION) {
            return null;
        }

        $title = $data['title'] ?? null;
        $hasUsableTitle = $title === null || is_string($title);
        $hasListOfBlocks = is_array($data['blocks'] ?? null) && array_is_list($data['blocks']);

        if (!$hasUsableTitle || !$hasListOfBlocks) {
            return null;
        }

        $blocks = [];
        foreach ($data['blocks'] as $blockData) {
            $block = is_array($blockData) ? TextBlock::fromArray($blockData) : null;

            if ($block === null) {
                return null;
            }

            $blocks[] = $block;
        }

        return new self($title, $blocks);
    }
}
