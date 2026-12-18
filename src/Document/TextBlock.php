<?php

declare(strict_types=1);

namespace PdfReader\Document;

use InvalidArgumentException;

/**
 * One block of the reflowed text: a heading, a paragraph, a table of contents, a list item, a footnote, a table, or the
 * hint at figures (images) or graphics (vector drawings) of a PDF page, or a block of a kind of its own that a
 * project's stage defines (`custom`, with a name in `customKind`; it has a plain text and spans like a paragraph). Plain text, escaped when it is rendered; the
 * footnotes and links of a text are spans (InlineSpan), the text holds no marker placeholders. The factories remove symbol font characters
 * (SymbolFontCharacters), so the text of no block shows them. Tables and hints have no text of their own. A paragraph
 * or a list item can be part of a quote (asQuote): the page shows consecutive quoted blocks as one block quote.
 */
final readonly class TextBlock
{
    public const MAX_HEADING_LEVEL = 4;
    public const MAX_LIST_LEVEL = 4;
    /** The name of a custom kind: lower case letters, digits and hyphens, starting with a letter. */
    public const string CUSTOM_KIND_PATTERN = '/^[a-z][a-z0-9-]{0,63}$/D';
    public const MAX_META_KEY_LENGTH = 64;
    /** The custom kind of a note in the margin (a gloss beside the text): the renderers know it. */
    public const string MARGIN_NOTE = 'margin-note';

    /**
     * @param int            $level   for headings: 1 (chapter) to 4; for list items: the nesting depth 1 to 4
     * @param ?string        $anchor  only for headings: the id that the table of contents links to
     * @param list<TocEntry> $entries only for a table of contents
     * @param ?string        $marker  for list items: the marker as shown ("•", "1.", "a)"); for footnotes: the number as printed
     * @param ?int           $number  for footnotes: the number of the footnote in the whole document (unique)
     * @param list<TableRow> $rows    only for tables
     * @param ?int           $count   only for figure and graphic hints: the number of figures or graphics
     * @param bool           $quoted  only for paragraphs and list items: the block is part of a quoted text
     * @param ?int           $pdfPage     the PDF page where the block starts (from 1); null where the reading knows no pages
     * @param ?string        $printedPage the page number as the page prints it ("12"); null where the page prints none
     * @param list<InlineSpan> $spans the footnotes and links of the text (plain text without markers); only for paragraphs, list items and footnotes
     * @param ?int           $rowHeaderColumn only for tables: the column whose cells name their row; null for a table of running text
     * @param list<ColumnKind> $columnKinds   only for tables: one kind per column, or none when not read
     * @param ?string        $customKind  exactly for custom blocks: the name of the kind (`protocol-header`)
     * @param array<string, string|int|float|bool> $meta free data of any block that the renderers ignore
     *
     * The constructor has more than six parameters on purpose (A6): the static factories are the interface, the constructor
     * serves them and the copies of a block.
     *
     * @throws InvalidArgumentException when the spans do not fit the text or the kind has none, or the custom kind or the meta is not valid
     */
    public function __construct(
        public BlockKind $kind,
        public string $text,
        public int $level = 1,
        public ?string $anchor = null,
        public array $entries = [],
        public ?string $marker = null,
        public ?int $number = null,
        public array $rows = [],
        public ?int $count = null,
        public bool $quoted = false,
        public array $spans = [],
        public ?int $pdfPage = null,
        public ?string $printedPage = null,
        public ?int $rowHeaderColumn = null,
        public array $columnKinds = [],
        public ?string $customKind = null,
        public array $meta = [],
    ) {
        if (($pdfPage !== null && $pdfPage < 1) || $printedPage === '') {
            throw new InvalidArgumentException('The PDF page must be 1 or more and the printed page must not be empty.');
        }

        $columns = $rows === [] ? 0 : count($rows[0]->cells);
        if (($rowHeaderColumn !== null || $columnKinds !== []) && $kind !== BlockKind::Table) {
            throw new InvalidArgumentException('Only a table has a row header column and column kinds.');
        }

        if (($columnKinds !== [] && count($columnKinds) !== $columns) || ($rowHeaderColumn !== null && ($rowHeaderColumn < 0 || $rowHeaderColumn >= $columns))) {
            throw new InvalidArgumentException('The row header column and the column kinds must fit the columns of the table.');
        }

        if (!self::colspansFit($rows)) {
            throw new InvalidArgumentException('A colspan must stay inside the row, belong to a header cell and cover only empty cells.');
        }

        if (($kind === BlockKind::Custom) !== ($customKind !== null) || ($customKind !== null && preg_match(self::CUSTOM_KIND_PATTERN, $customKind) !== 1)) {
            throw new InvalidArgumentException('A custom block needs a name of lower case letters, digits and hyphens (at most 64), no other block has one.');
        }

        if ($kind === BlockKind::Custom && ($quoted || $level !== 1 || $marker !== null || $rows !== [] || $count !== null)) {
            throw new InvalidArgumentException('A custom block has no level, marker, rows or count and is not quoted.');
        }

        if (!self::isValidMeta($meta)) {
            throw new InvalidArgumentException('The keys of the meta data must be strings of 1 to 64 characters and the values strings, whole numbers, finite numbers or booleans.');
        }

        if ($spans !== [] && !$this->canCarrySpans()) {
            throw new InvalidArgumentException(sprintf('A block of the kind %s has no spans.', $kind->value));
        }

        if (!InlineSpan::areValidFor($text, $spans)) {
            throw new InvalidArgumentException('The spans of a block must not overlap and must lie inside its text.');
        }
    }

    /**
     * The same block with the pages where it starts.
     *
     * @throws InvalidArgumentException when a page is not valid
     */
    public function onPage(?int $pdfPage, ?string $printedPage): self
    {
        return new self($this->kind, $this->text, $this->level, $this->anchor, $this->entries, $this->marker, $this->number, $this->rows, $this->count, $this->quoted, $this->spans, $pdfPage, $printedPage, $this->rowHeaderColumn, $this->columnKinds, $this->customKind, $this->meta);
    }

    /**
     * The same table with the row header column, the column kinds and the rows (with colspan and values) a reading found.
     *
     * @param list<ColumnKind> $columnKinds
     * @param list<TableRow>   $rows
     *
     * @throws InvalidArgumentException when they do not fit the table
     */
    public function withTableSemantics(?int $rowHeaderColumn, array $columnKinds, array $rows): self
    {
        return new self($this->kind, $this->text, $this->level, $this->anchor, $this->entries, $this->marker, $this->number, $rows, $this->count, $this->quoted, $this->spans, $this->pdfPage, $this->printedPage, $rowHeaderColumn, $columnKinds, $this->customKind, $this->meta);
    }

    /**
     * The same block with other meta data.
     *
     * @param array<string, string|int|float|bool> $meta
     *
     * @throws InvalidArgumentException when the meta data is not valid
     */
    public function withMeta(array $meta): self
    {
        return new self($this->kind, $this->text, $this->level, $this->anchor, $this->entries, $this->marker, $this->number, $this->rows, $this->count, $this->quoted, $this->spans, $this->pdfPage, $this->printedPage, $this->rowHeaderColumn, $this->columnKinds, $this->customKind, $meta);
    }

    /**
     * @param array<mixed> $meta
     */
    private static function isValidMeta(array $meta): bool
    {
        foreach ($meta as $key => $value) {
            if (!is_string($key) || $key === '' || mb_strlen($key) > self::MAX_META_KEY_LENGTH) {
                return false;
            }

            if (!(is_string($value) || is_int($value) || is_bool($value) || (is_float($value) && is_finite($value)))) {
                return false;
            }
        }

        return true;
    }

    private function canCarrySpans(): bool
    {
        return $this->kind === BlockKind::Paragraph || $this->kind === BlockKind::ListItem || $this->kind === BlockKind::Footnote || $this->kind === BlockKind::Custom;
    }

    /**
     * The same block as part of a quote. Only paragraphs and list items can be quoted; every other block stays as it is.
     */
    public function asQuote(): self
    {
        if ($this->kind !== BlockKind::Paragraph && $this->kind !== BlockKind::ListItem) {
            return $this;
        }

        return new self($this->kind, $this->text, $this->level, $this->anchor, $this->entries, $this->marker, $this->number, $this->rows, $this->count, true, $this->spans, $this->pdfPage, $this->printedPage, $this->rowHeaderColumn, $this->columnKinds, $this->customKind, $this->meta);
    }

    /**
     * @param list<InlineSpan> $spans
     */
    public static function paragraph(string $text, array $spans = []): self
    {
        return new self(BlockKind::Paragraph, SymbolFontCharacters::removeFromText($text), spans: $spans);
    }

    /**
     * A block of a kind of its own: plain text and spans like a paragraph, free meta data.
     *
     * @param list<InlineSpan>                     $spans
     * @param array<string, string|int|float|bool> $meta
     *
     * @throws InvalidArgumentException when the name of the kind or the meta data is not valid
     */
    public static function custom(string $customKind, string $text, array $spans = [], array $meta = []): self
    {
        return new self(BlockKind::Custom, SymbolFontCharacters::removeFromText($text), spans: $spans, customKind: $customKind, meta: $meta);
    }

    public static function heading(string $text, int $level, ?string $anchor): self
    {
        return new self(BlockKind::Heading, SymbolFontCharacters::removeFromText($text), max(1, min(self::MAX_HEADING_LEVEL, $level)), $anchor);
    }

    /**
     * @param list<TocEntry> $entries
     */
    public static function tableOfContents(string $title, array $entries): self
    {
        return new self(BlockKind::TableOfContents, SymbolFontCharacters::removeFromText($title), entries: $entries);
    }

    /**
     * @param list<InlineSpan> $spans
     */
    public static function listItem(string $marker, int $level, string $text, array $spans = []): self
    {
        return new self(BlockKind::ListItem, SymbolFontCharacters::removeFromText($text), max(1, min(self::MAX_LIST_LEVEL, $level)), marker: $marker, spans: $spans);
    }

    /**
     * @param int    $number         the number of the footnote in the whole document, used for the anchors
     * @param string $printedNumber  the number as the PDF prints it (numbers may start again on every page)
     * @param list<InlineSpan> $spans
     */
    public static function footnote(int $number, string $printedNumber, string $text, array $spans = []): self
    {
        return new self(BlockKind::Footnote, SymbolFontCharacters::removeFromText($text), marker: $printedNumber, number: $number, spans: $spans);
    }

    /**
     * @param non-empty-list<TableRow> $rows
     */
    public static function table(array $rows): self
    {
        return new self(BlockKind::Table, '', rows: $rows);
    }

    /**
     * @param int $page  the PDF page with the figures, from 1
     * @param int $count how many figures the page shows
     */
    public static function figureHint(int $page, int $count): self
    {
        return new self(BlockKind::FigureHint, '', count: max(1, $count), pdfPage: max(1, $page));
    }

    /**
     * @param int $page  the PDF page with the graphics, from 1
     * @param int $count how many graphics the hint stands for
     */
    public static function graphicHint(int $page, int $count): self
    {
        return new self(BlockKind::GraphicHint, '', count: max(1, $count), pdfPage: max(1, $page));
    }

    /**
     * The text a reader sees in the block: for a table the texts of its cells, for the other blocks their text.
     */
    public function readableText(): string
    {
        if ($this->kind !== BlockKind::Table) {
            return $this->text;
        }

        $texts = [];
        foreach ($this->rows as $row) {
            foreach ($row->cells as $cell) {
                $texts[] = $cell->text;
            }
        }

        return implode(' ', $texts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = ['kind' => $this->kind->value, 'text' => $this->text] + $this->dataOfTheKind();

        if ($this->kind !== BlockKind::Table && $this->kind !== BlockKind::FigureHint && $this->kind !== BlockKind::GraphicHint) {
            $data['spans'] = array_map(static fn(InlineSpan $span): array => $span->toArray(), $this->spans);
        }

        if ($this->quoted) {
            $data['quoted'] = true;
        }

        if ($this->meta !== []) {
            $data['meta'] = $this->meta;
        }

        if ($this->pdfPage !== null) {
            $data['pdfPage'] = $this->pdfPage;
        }

        if ($this->printedPage !== null) {
            $data['printedPage'] = $this->printedPage;
        }

        return $data;
    }

    /**
     * The entries of the raw data that only some kinds have, in the order the schema writes them.
     *
     * @return array<string, mixed>
     */
    private function dataOfTheKind(): array
    {
        return match ($this->kind) {
            BlockKind::Custom => ['customKind' => $this->customKind],
            BlockKind::Heading => ['level' => $this->level, 'anchor' => $this->anchor],
            BlockKind::TableOfContents => ['entries' => array_map(static fn(TocEntry $entry): array => $entry->toArray(), $this->entries)],
            BlockKind::ListItem => ['marker' => $this->marker, 'level' => $this->level],
            BlockKind::Footnote => ['number' => $this->number, 'marker' => $this->marker],
            BlockKind::Table => $this->tableData(),
            BlockKind::FigureHint, BlockKind::GraphicHint => ['count' => $this->count],
            BlockKind::Paragraph => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function tableData(): array
    {
        $data = ['rows' => array_map(static fn(TableRow $row): array => $row->toArray(), $this->rows)];

        if ($this->rowHeaderColumn !== null) {
            $data['rowHeaderColumn'] = $this->rowHeaderColumn;
        }

        if ($this->columnKinds !== []) {
            $data['columnKinds'] = array_map(static fn(ColumnKind $kind): string => $kind->value, $this->columnKinds);
        }

        return $data;
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): ?self
    {
        $kind = is_string($data['kind'] ?? null) ? BlockKind::tryFrom($data['kind']) : null;

        if ($kind === null || !is_string($data['text'] ?? null)) {
            return null;
        }

        $spans = self::spansFromArray($kind, $data['text'], $data);

        // toArray writes a text without symbol font characters and the spans are valid for that text only; a text that
        // still has some (data of a cache before schema 2) is cleaned when it has no spans, else refused.
        if ($spans !== null && $spans !== [] && SymbolFontCharacters::removeFromText($data['text']) !== $data['text']) {
            return null;
        }

        if ($spans === null) {
            return null;
        }

        $meta = $data['meta'] ?? [];
        $customKind = $data['customKind'] ?? null;

        if (!is_array($meta) || !self::isValidMeta($meta) || ($kind === BlockKind::Custom) !== ($customKind !== null)
            || ($customKind !== null && !(is_string($customKind) && preg_match(self::CUSTOM_KIND_PATTERN, $customKind) === 1))) {
            return null;
        }

        $block = match ($kind) {
            BlockKind::Custom => self::custom((string) $customKind, $data['text'], $spans),
            BlockKind::TableOfContents => self::tableOfContentsFromArray($data['text'], $data),
            BlockKind::Heading => self::heading(
                $data['text'],
                is_int($data['level'] ?? null) ? $data['level'] : 1,
                is_string($data['anchor'] ?? null) ? $data['anchor'] : null,
            ),
            BlockKind::ListItem => is_string($data['marker'] ?? null) && is_int($data['level'] ?? null)
                ? self::listItem($data['marker'], $data['level'], $data['text'], $spans)
                : null,
            BlockKind::Footnote => is_int($data['number'] ?? null) && $data['number'] >= 1 && is_string($data['marker'] ?? null)
                ? self::footnote($data['number'], $data['marker'], $data['text'], $spans)
                : null,
            BlockKind::Paragraph => self::paragraph($data['text'], $spans),
            BlockKind::Table => self::tableFromArray($data),
            BlockKind::FigureHint => self::hasPageAndCount($data) ? self::figureHint($data['pdfPage'], $data['count']) : null,
            BlockKind::GraphicHint => self::hasPageAndCount($data) ? self::graphicHint($data['pdfPage'], $data['count']) : null,
        };

        $pdfPage = $data['pdfPage'] ?? $block?->pdfPage;
        $printedPage = $data['printedPage'] ?? null;

        if ($block === null || !(is_int($pdfPage) && $pdfPage >= 1 || $pdfPage === null) || !($printedPage === null || is_string($printedPage) && $printedPage !== '')) {
            return null;
        }

        $block = $block->onPage($pdfPage, $printedPage)->withMeta($meta);

        return ($data['quoted'] ?? false) === true ? $block->asQuote() : $block;
    }

    /**
     * The spans of a block with a text that can carry them. A table and a hint have none; a heading and a table of
     * contents have no spans either, so a non-empty list is refused for them.
     *
     * @param array<mixed> $data
     *
     * @return list<InlineSpan>|null null when the spans are not valid for the text
     */
    private static function spansFromArray(BlockKind $kind, string $text, array $data): ?array
    {
        if ($kind === BlockKind::Table || $kind === BlockKind::FigureHint || $kind === BlockKind::GraphicHint) {
            return [];
        }

        $spans = InlineSpan::listFromArray($data['spans'] ?? null, $text);

        if ($spans === null || ($spans !== [] && ($kind === BlockKind::Heading || $kind === BlockKind::TableOfContents))) {
            return null;
        }

        return $spans;
    }

    /**
     * Whether every colspan stays inside its row, sits on a header cell and covers only empty cells.
     *
     * @param list<TableRow> $rows
     */
    private static function colspansFit(array $rows): bool
    {
        foreach ($rows as $row) {
            foreach ($row->cells as $index => $cell) {
                if ($cell->colspan === 1) {
                    continue;
                }

                if (!$row->header || $index + $cell->colspan > count($row->cells)) {
                    return false;
                }

                for ($covered = $index + 1; $covered < $index + $cell->colspan; $covered++) {
                    if (!$row->cells[$covered]->isEmpty() || $row->cells[$covered]->colspan !== 1) {
                        return false;
                    }
                }
            }
        }

        return true;
    }

    /**
     * A hint needs its page and its count, both whole numbers from 1.
     *
     * @param array<mixed> $data
     *
     * @phpstan-assert-if-true array{pdfPage: int, count: int, ...} $data
     */
    private static function hasPageAndCount(array $data): bool
    {
        return is_int($data['pdfPage'] ?? null) && $data['pdfPage'] >= 1 && is_int($data['count'] ?? null) && $data['count'] >= 1;
    }

    /**
     * A table needs a list of at least one row, every row the same number of cells and only leading rows may be header
     * rows, so the page never shows a ragged table or a header in the middle.
     *
     * @param array<mixed> $data
     */
    private static function tableFromArray(array $data): ?self
    {
        if (!is_array($data['rows'] ?? null) || $data['rows'] === [] || !array_is_list($data['rows'])) {
            return null;
        }

        $rows = [];
        foreach ($data['rows'] as $rowData) {
            $row = is_array($rowData) ? TableRow::fromArray($rowData) : null;

            if ($row === null || ($rows !== [] && (count($row->cells) !== count($rows[0]->cells) || ($row->header && !$rows[count($rows) - 1]->header)))) {
                return null;
            }

            $rows[] = $row;
        }

        if (!self::colspansFit($rows)) {
            return null;
        }

        $kinds = self::columnKindsFromArray($data['columnKinds'] ?? []);
        $rowHeaderColumn = $data['rowHeaderColumn'] ?? null;

        if ($kinds === null || !(is_int($rowHeaderColumn) || $rowHeaderColumn === null)
            || ($kinds !== [] && count($kinds) !== count($rows[0]->cells))
            || ($rowHeaderColumn !== null && ($rowHeaderColumn < 0 || $rowHeaderColumn >= count($rows[0]->cells)))) {
            return null;
        }

        return new self(BlockKind::Table, '', rows: $rows, rowHeaderColumn: $rowHeaderColumn, columnKinds: $kinds);
    }

    /**
     * @return list<ColumnKind>|null null when the data is not a list of known kinds
     */
    private static function columnKindsFromArray(mixed $data): ?array
    {
        if (!is_array($data) || !array_is_list($data)) {
            return null;
        }

        $kinds = [];
        foreach ($data as $name) {
            $kind = is_string($name) ? ColumnKind::tryFrom($name) : null;

            if ($kind === null) {
                return null;
            }

            $kinds[] = $kind;
        }

        return $kinds;
    }

    /**
     * @param array<mixed> $data
     */
    private static function tableOfContentsFromArray(string $title, array $data): ?self
    {
        $entries = [];

        foreach (is_array($data['entries'] ?? null) ? $data['entries'] : [] as $entryData) {
            $entry = is_array($entryData) ? TocEntry::fromArray($entryData) : null;

            if ($entry === null) {
                return null;
            }

            $entries[] = $entry;
        }

        return self::tableOfContents($title, $entries);
    }
}
