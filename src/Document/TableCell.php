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
     * @param int              $colspan how many columns the cell spans (the cells it covers stay in the row, empty)
     * @param ?CellValue       $value   the number of an amount cell
     * @param int              $rowspan how many rows the cell spans (the cells it covers stay in their rows, empty)
     *
     * @throws InvalidArgumentException when the spans do not fit the text, or the colspan or the rowspan is under 1
     */
    public function __construct(
        string $text,
        public CellAlignment $alignment = CellAlignment::Left,
        public bool $bold = false,
        public bool $italic = false,
        int $indent = 0,
        public array $spans = [],
        public int $colspan = 1,
        public ?CellValue $value = null,
        public int $rowspan = 1,
    ) {
        if ($colspan < 1) {
            throw new InvalidArgumentException('The colspan of a cell must be 1 or more.');
        }

        if ($rowspan < 1) {
            throw new InvalidArgumentException('The rowspan of a cell must be 1 or more.');
        }

        $this->text = SymbolFontCharacters::removeFromText($text);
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
     * The same cell with another colspan and value; the rowspan stays.
     */
    public function withSemantics(int $colspan, ?CellValue $value): self
    {
        return new self($this->text, $this->alignment, $this->bold, $this->italic, $this->indent, $this->spans, $colspan, $value, $this->rowspan);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'text' => $this->text,
            'alignment' => $this->alignment->value,
            'bold' => $this->bold,
            'italic' => $this->italic,
            'indent' => $this->indent,
            'spans' => array_map(static fn(InlineSpan $span): array => $span->toArray(), $this->spans),
        ];

        if ($this->colspan > 1) {
            $data['colspan'] = $this->colspan;
        }

        if ($this->rowspan > 1) {
            $data['rowspan'] = $this->rowspan;
        }

        if ($this->value !== null) {
            $data['value'] = $this->value->toArray();
        }

        return $data;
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
        if ($spans !== [] && SymbolFontCharacters::removeFromText($data['text']) !== $data['text']) {
            return null;
        }

        $colspan = $data['colspan'] ?? 1;
        $rowspan = $data['rowspan'] ?? 1;
        $value = isset($data['value']) ? (is_array($data['value']) ? CellValue::fromArray($data['value']) : null) : null;

        if (!is_int($colspan) || $colspan < 1 || !is_int($rowspan) || $rowspan < 1 || (isset($data['value']) && $value === null)) {
            return null;
        }

        return new self($data['text'], $alignment, $data['bold'], $data['italic'], $data['indent'], $spans, $colspan, $value, $rowspan);
    }
}
