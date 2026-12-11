<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of text cell tables: a tab separated file with `#` comment lines and one line per page (document id,
 * PDF page, rows, columns, cells, note). The cells are the first words of each cell: rows separated by ` // `, the cells of
 * a row by ` | `, `-` for an empty cell; rows and columns are the size of the table. A page that must have no table has `-`
 * for rows and columns, and the cells are anchors (first words of text that must not start a cell of any table).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class TextCellReferenceSet
{
    private const int FIELDS = 6;
    private const string FILE_NAME = 'the reference of text cell tables';
    private const string NUMBER_PATTERN = '/^[1-9]\d*$/D';
    private const string NO_TABLE = '-';
    private const string NO_TABLE_LABEL = 'no table';
    private const string ROW_SEPARATOR = ' // ';
    private const string CELL_SEPARATOR = ' | ';
    private const string EMPTY_CELL = '-';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<TextCellReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s cannot be read at "%s"', self::FILE_NAME, $path));
        }

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        $references = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, $content) ?: [] as $index => $line) {
            if ($line !== '' && !str_starts_with($line, '#')) {
                $references[] = self::parseLine($line, $index + 1);
            }
        }

        return $references;
    }

    private static function parseLine(string $line, int $number): TextCellReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $rowField, $columnField, $cells, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::NUMBER_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        if ($rowField === self::NO_TABLE && $columnField === self::NO_TABLE) {
            return new TextCellReference($documentId, (int) $page, null, null, [self::anchors($cells, $number)], self::NO_TABLE_LABEL, $note);
        }

        if ($rowField === self::NO_TABLE || $columnField === self::NO_TABLE) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: rows and columns are both - or both numbers', $number, self::FILE_NAME));
        }

        if (preg_match(self::NUMBER_PATTERN, $rowField) !== 1 || preg_match(self::NUMBER_PATTERN, $columnField) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: rows must be a whole number above 0, and columns too', $number, self::FILE_NAME));
        }

        $rows = self::rows($cells, (int) $rowField, (int) $columnField, $number);

        return new TextCellReference($documentId, (int) $page, (int) $rowField, (int) $columnField, $rows, $rowField . 'x' . $columnField, $note);
    }

    /**
     * @return list<string>
     */
    private static function anchors(string $cells, int $number): array
    {
        $anchors = array_values(array_filter(array_map(trim(...), explode(self::ROW_SEPARATOR, $cells)), static fn(string $anchor): bool => $anchor !== ''));

        if ($anchors === []) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: a page without a table needs at least one anchor', $number, self::FILE_NAME));
        }

        return $anchors;
    }

    /**
     * @return list<list<string>>
     */
    private static function rows(string $cells, int $rowCount, int $columnCount, int $number): array
    {
        $rows = array_map(
            static fn(string $row): array => array_map(static fn(string $cell): string => trim($cell) === self::EMPTY_CELL ? '' : trim($cell), explode(self::CELL_SEPARATOR, $row)),
            explode(self::ROW_SEPARATOR, $cells),
        );

        if (count($rows) !== $rowCount) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s says %d rows but has %d', $number, self::FILE_NAME, $rowCount, count($rows)));
        }

        foreach ($rows as $index => $row) {
            if (count($row) !== $columnCount) {
                throw new \InvalidArgumentException(sprintf('Line %d of %s says %d columns but row %d has %d', $number, self::FILE_NAME, $columnCount, $index + 1, count($row)));
            }
        }

        return $rows;
    }
}
