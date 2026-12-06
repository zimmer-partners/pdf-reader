<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of columns: a tab separated file with a `#` comment line and one line per page (document id, PDF
 * page, expected, note). Expected is a number of text columns (`2`), `table` (no text columns) or `spread A+B` with a
 * number or `table` for each half.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ColumnReferenceSet
{
    private const int FIELDS = 4;
    private const string FILE_NAME = 'the reference of columns';
    private const string COLUMN_COUNT_PATTERN = '/^[1-9]\d*$/D';
    private const string SPREAD_PATTERN = '/^spread ([1-9]\d*|table)\+([1-9]\d*|table)$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<ColumnReference>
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

    private static function parseLine(string $line, int $number): ColumnReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $expected, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::COLUMN_COUNT_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        $pdfPage = (int) $page;

        if (preg_match(self::COLUMN_COUNT_PATTERN, $expected) === 1) {
            return new ColumnReference($documentId, $pdfPage, ColumnReference::COLUMNS, (int) $expected, [], $expected, $note);
        }

        if ($expected === ColumnReference::TABLE) {
            return new ColumnReference($documentId, $pdfPage, ColumnReference::TABLE, 0, [], $expected, $note);
        }

        if (preg_match(self::SPREAD_PATTERN, $expected, $match) === 1) {
            $halves = [self::half($match[1]), self::half($match[2])];

            return new ColumnReference($documentId, $pdfPage, ColumnReference::SPREAD, 0, $halves, $expected, $note);
        }

        throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is not a number of columns, "table" or "spread A+B"', $number, self::FILE_NAME, $expected));
    }

    /**
     * @return int|'table'
     */
    private static function half(string $text): int|string
    {
        return $text === ColumnReference::TABLE ? ColumnReference::TABLE : (int) $text;
    }
}
