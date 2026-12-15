<?php

declare(strict_types=1);

namespace PdfReader\Document;

use InvalidArgumentException;

/**
 * One cell of a table: plain text (escaped when it is rendered; its footnotes and links are spans), its
 * alignment, its emphasis and the indentation of a label inside its column (0 to 3). Symbol font characters are removed
 * like in every block.
 */
final readonly class TableCell
{
    public const MAX_INDENT = 3;

    public string $text;
    public int $indent;

    /**
     * @param list<InlineSpan> $spans the footnotes and links of the text, valid for the text after the symbol font characters are removed
     *
     * @throws InvalidArgumentException when the spans do not fit the text
     */
    public function __construct(
        string $text,
        public CellAlignment $alignment = CellAlignment::Left,
        public bool $bold = false,
        public bool $italic = false,
        int $indent = 0,
        public array $spans = [],
    ) {
        $this->text = SymbolFontCharacters::remove($text);
        $this->indent = max(0, min(self::MAX_INDENT, $indent));

        if (!InlineSpan::areValidFor($this->text, $spans)) {
            throw new InvalidArgumentException('The spans of a cell must not overlap and must lie inside its text.');
        }
    }

    public function isEmpty(): bool
    {
        return $this->text === '' && $this->spans === [];
    }

    /**
     * @return array{text: string, alignment: string, bold: bool, italic: bool, indent: int, spans: list<array{start: int, end: int, kind: string, target: ?string}>}
     */
    public function toArray(): array
    {
        return [
            'text' => $this->text,
            'alignment' => $this->alignment->value,
            'bold' => $this->bold,
            'italic' => $this->italic,
            'indent' => $this->indent,
            'spans' => array_map(static fn(InlineSpan $span): array => $span->toArray(), $this->spans),
        ];
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $alignment = is_string($data['alignment'] ?? null) ? CellAlignment::tryFrom($data['alignment']) : null;

        $spans = is_string($data['text'] ?? null) ? InlineSpan::listFromArray($data['spans'] ?? null, $data['text']) : null;

        if ($spans === null || !is_string($data['text'] ?? null) || $alignment === null || !is_bool($data['bold'] ?? null)
            || !is_bool($data['italic'] ?? null) || !is_int($data['indent'] ?? null)) {
            return null;
        }

        // The spans are valid for the text as toArray wrote it, without symbol font characters: with such characters left they would not fit.
        if ($spans !== [] && SymbolFontCharacters::remove($data['text']) !== $data['text']) {
            return null;
        }

        return new self($data['text'], $alignment, $data['bold'], $data['italic'], $data['indent'], $spans);
    }
}
