<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of drawn grids: a tab separated file with `#` comment lines and one line per grid (document id, PDF
 * page, box in points as "left top right bottom", verdict, rows, columns, note). `-` stands for no count; the `~` of an
 * uncertain count is dropped. A grid (a box on a page) stands once.
 *
 * The verdicts: a whole table, a part of one, a table with bars or symbols in its cells, a form, a chart, a diagram, one
 * framed text, panels, decoration or the ground of a page, a picture, anything else.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class GridReferenceSet
{
    public const array VERDICTS = [
        'table', 'table-part', 'table-graphic', 'form', 'chart', 'diagram', 'box', 'boxes', 'furniture', 'picture', 'other',
    ];

    private const string FILE_NAME = 'the reference of drawn grids';
    private const int FIELDS = 7;
    private const string PAGE_PATTERN = '/^[1-9]\d*$/D';
    private const string BOX_PATTERN = '/^(-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?) (-?\d+(?:\.\d+)?)$/D';
    private const string COUNT_PATTERN = '/^~?(0|[1-9]\d*)$/D';
    private const string NO_COUNT = '-';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<GridReference>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public static function fromFile(string $path): array
    {
        $references = [];
        $seen = [];

        foreach (self::readLines($path) as $index => $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $reference = self::parseLine($line, $index + 1);
            $key = implode(' ', [$reference->documentId, $reference->pdfPage, ...$reference->boxInPoints]);

            if (isset($seen[$key])) {
                self::refuseLine($index + 1, sprintf('a grid of page %d of "%s" stands twice', $reference->pdfPage, $reference->documentId));
            }

            $seen[$key] = true;
            $references[] = $reference;
        }

        return $references;
    }

    /**
     * @return list<string>
     * @throws \InvalidArgumentException when the file cannot be read
     */
    private static function readLines(string $path): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s cannot be read at "%s"', self::FILE_NAME, $path));
        }

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        return preg_split(self::LINE_BREAK_PATTERN, $content) ?: [];
    }

    private static function parseLine(string $line, int $number): GridReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            self::refuseLine($number, sprintf('a line needs %d fields', self::FIELDS));
        }

        [$documentId, $page, $box, $verdict, $rows, $columns, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            self::refuseLine($number, sprintf('"%s" is no document id', $documentId));
        }

        if (preg_match(self::PAGE_PATTERN, $page) !== 1) {
            self::refuseLine($number, 'the page must be a whole number above 0');
        }

        if (!in_array($verdict, self::VERDICTS, true)) {
            self::refuseLine($number, sprintf('"%s" is no verdict (%s)', $verdict, implode(', ', self::VERDICTS)));
        }

        return new GridReference(
            $documentId,
            (int) $page,
            self::parseBox($box, $number),
            $verdict,
            self::parseCount($rows, 'rows', $number),
            self::parseCount($columns, 'columns', $number),
            $note,
        );
    }

    /**
     * @return array{float, float, float, float}
     */
    private static function parseBox(string $box, int $number): array
    {
        if (preg_match(self::BOX_PATTERN, $box, $matches) !== 1) {
            self::refuseLine($number, 'the box needs four numbers: left top right bottom');
        }

        [$left, $top, $right, $bottom] = array_map(floatval(...), array_slice($matches, 1));

        if ($left >= $right || $top >= $bottom) {
            self::refuseLine($number, 'the box is turned over: left must be below right and top below bottom');
        }

        return [$left, $top, $right, $bottom];
    }

    private static function parseCount(string $count, string $name, int $number): ?int
    {
        if ($count === self::NO_COUNT) {
            return null;
        }

        if (preg_match(self::COUNT_PATTERN, $count, $matches) !== 1) {
            self::refuseLine($number, sprintf('the %s must be a whole number or %s', $name, self::NO_COUNT));
        }

        return (int) $matches[1];
    }

    private static function refuseLine(int $number, string $fault): never
    {
        throw new \InvalidArgumentException(sprintf('Line %d of %s: %s', $number, self::FILE_NAME, $fault));
    }
}
