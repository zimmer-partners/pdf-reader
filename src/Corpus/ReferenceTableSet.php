<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference tables of a directory: `index.tsv` (a `#` comment line, then one tab separated line per table:
 * table id, document id, PDF page, number of header rows, description) and one `<table id>.csv` per table (UTF-8,
 * RFC 4180). The cells are trimmed and their whitespace is collapsed.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ReferenceTableSet
{
    private const string INDEX_FILE = 'index.tsv';
    private const int INDEX_COLUMNS = 5;
    private const string WHOLE_NUMBER_PATTERN = '/^\d+$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';
    private const string WHITESPACE_PATTERN = '/\s+/u';

    /**
     * @return list<ReferenceTable>
     * @throws \InvalidArgumentException when the index or a CSV file is missing or malformed
     */
    public static function fromDirectory(string $directory): array
    {
        $entries = self::readIndex($directory);
        $tables = [];

        foreach ($entries as [$id, $documentId, $page, $headerRows, $description]) {
            $rows = self::readRows($directory, $id);

            if ($headerRows > count($rows)) {
                throw new \InvalidArgumentException(sprintf('%s: table "%s" has %d header rows but only %d rows', self::INDEX_FILE, $id, $headerRows, count($rows)));
            }

            $tables[] = new ReferenceTable($id, $documentId, $page, $headerRows, $description, $rows);
        }

        return $tables;
    }

    /**
     * @return list<array{string, string, int, int, string}>
     */
    private static function readIndex(string $directory): array
    {
        $path = $directory . '/' . self::INDEX_FILE;
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('The reference directory "%s" has no %s', $directory, self::INDEX_FILE));
        }

        $entries = [];
        $seen = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, self::withoutByteOrderMark($content)) ?: [] as $index => $line) {
            if ($line !== '' && !str_starts_with($line, '#')) {
                $entry = self::parseLine($line, $index + 1);

                if (isset($seen[$entry[0]])) {
                    throw new \InvalidArgumentException(sprintf('%s line %d: the table id "%s" is listed twice', self::INDEX_FILE, $index + 1, $entry[0]));
                }

                $seen[$entry[0]] = true;
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    /**
     * @return array{string, string, int, int, string}
     */
    private static function parseLine(string $line, int $number): array
    {
        $columns = explode("\t", $line);

        if (count($columns) !== self::INDEX_COLUMNS) {
            throw new \InvalidArgumentException(sprintf('%s line %d needs %d columns', self::INDEX_FILE, $number, self::INDEX_COLUMNS));
        }

        [$id, $documentId, $page, $headerRows, $description] = $columns;

        if (!CorpusStore::isDocumentId($id)) {
            throw new \InvalidArgumentException(sprintf('%s line %d: "%s" is no table id', self::INDEX_FILE, $number, $id));
        }

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('%s line %d: "%s" is no document id', self::INDEX_FILE, $number, $documentId));
        }

        return [$id, $documentId, self::wholeNumber($page, 'page', $number), self::wholeNumber($headerRows, 'number of header rows', $number), $description];
    }

    private static function wholeNumber(string $text, string $name, int $lineNumber): int
    {
        if (preg_match(self::WHOLE_NUMBER_PATTERN, $text) !== 1) {
            throw new \InvalidArgumentException(sprintf('%s line %d: the %s must be a whole number', self::INDEX_FILE, $lineNumber, $name));
        }

        return (int) $text;
    }

    /**
     * @return list<list<string>>
     */
    private static function readRows(string $directory, string $id): array
    {
        $path = $directory . '/' . $id . '.csv';
        $content = is_file($path) ? file_get_contents($path) : false;
        $handle = $content === false ? false : fopen('php://temp', 'r+b');

        if ($content === false || $handle === false) {
            throw new \InvalidArgumentException(sprintf('%s.csv cannot be read in "%s"', $id, $directory));
        }

        fwrite($handle, self::withoutByteOrderMark($content));
        rewind($handle);

        $rows = [];

        while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($cells !== [null]) {
                $rows[] = array_map(self::cleanCell(...), $cells);
            }
        }

        fclose($handle);

        return $rows;
    }

    private static function withoutByteOrderMark(string $content): string
    {
        return str_starts_with($content, self::BYTE_ORDER_MARK) ? substr($content, strlen(self::BYTE_ORDER_MARK)) : $content;
    }

    private static function cleanCell(?string $cell): string
    {
        return trim(preg_replace(self::WHITESPACE_PATTERN, ' ', (string) $cell) ?? '');
    }
}
