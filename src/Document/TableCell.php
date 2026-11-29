<?php

declare(strict_types=1);

namespace PdfReader\Document;

/**
 * One cell of a table: plain text (footnote markers as FootnoteMarker placeholders, escaped when it is rendered), its
 * alignment, its emphasis and the indentation of a label inside its column (0 to 3). Symbol font characters are removed
 * like in every block.
 */
final readonly class TableCell
{
    public const MAX_INDENT = 3;

    public string $text;
    public int $indent;

    public function __construct(
        string $text,
        public CellAlignment $alignment = CellAlignment::Left,
        public bool $bold = false,
        public bool $italic = false,
        int $indent = 0,
    ) {
        $this->text = SymbolFontCharacters::remove($text);
        $this->indent = max(0, min(self::MAX_INDENT, $indent));
    }

    public function isEmpty(): bool
    {
        return $this->text === '';
    }

    /**
     * @return array{text: string, alignment: string, bold: bool, italic: bool, indent: int}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'alignment' => $this->alignment->value,
            'bold' => $this->bold,
            'italic' => $this->italic,
            'indent' => $this->indent,
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $alignment = is_string($data['alignment'] ?? null) ? CellAlignment::tryFrom($data['alignment']) : null;

        if (!is_string($data['text'] ?? null) || $alignment === null || !is_bool($data['bold'] ?? null)
            || !is_bool($data['italic'] ?? null) || !is_int($data['indent'] ?? null)) {
            return null;
        }

        return new self($data['text'], $alignment, $data['bold'], $data['italic'], $data['indent']);
    }
}
