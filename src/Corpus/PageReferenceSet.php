<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of pages: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, expected, note). Expected is the printed page number (`5`), `-` for a page without one, or `a+b` for the two
 * numbers of a double-page spread, where `-` stands for a half without a number (`-+1`, `2+-`, `-+-`).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class PageReferenceSet
{
    private const int FIELDS = 4;
    private const string FILE_NAME = 'the reference of pages';
    private const string NUMBER_PATTERN = '/^[1-9]\d*$/D';
    private const string SPREAD_PATTERN = '/^([1-9]\d*|-)\+([1-9]\d*|-)$/D';
    private const string NO_NUMBER = '-';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<PageReference>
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

    private static function parseLine(string $line, int $number): PageReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $expected, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::NUMBER_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        $pdfPage = (int) $page;

        if (preg_match(self::NUMBER_PATTERN, $expected) === 1) {
            return new PageReference($documentId, $pdfPage, PageReference::NUMBER, [(int) $expected], $expected, $note);
        }

        if ($expected === self::NO_NUMBER) {
            return new PageReference($documentId, $pdfPage, PageReference::NONE, [], $expected, $note);
        }

        if (preg_match(self::SPREAD_PATTERN, $expected, $match) === 1) {
            return new PageReference($documentId, $pdfPage, PageReference::SPREAD, [self::halfNumber($match[1]), self::halfNumber($match[2])], $expected, $note);
        }

        throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is not a page number, "-" or "a+b"', $number, self::FILE_NAME, $expected));
    }

    private static function halfNumber(string $half): ?int
    {
        return $half === self::NO_NUMBER ? null : (int) $half;
    }
}
