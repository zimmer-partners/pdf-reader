<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Reads a reference file of pages: tab separated, with `#` comment lines and one line per page (document id, PDF page,
 * case, a count, another count, note). A page stands once. What the file is called in a fault, which cases it knows and
 * what its two counts are called is named by the set of references that reads it.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class ReferencePageFile
{
    private const int FIELDS = 6;
    private const string PAGE_PATTERN = '/^[1-9]\d*$/D';
    private const string COUNT_PATTERN = '/^(0|[1-9]\d*)$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @param list<string> $cases the cases a line may name
     */
    public function __construct(
        private readonly string $fileName,
        private readonly array $cases,
        private readonly string $firstCountName,
        private readonly string $secondCountName,
    ) {}

    /**
     * @template T of object
     *
     * @param \Closure(string, int, string, int, int, string): T $reference builds the reference of a line from its
     *                                                                      fields, in the order of the line
     *
     * @return list<T>
     * @throws \InvalidArgumentException when the file cannot be read or a line is malformed (the message names the line)
     */
    public function read(string $path, \Closure $reference): array
    {
        $content = is_file($path) ? file_get_contents($path) : false;

        if ($content === false) {
            throw new \InvalidArgumentException(sprintf('%s cannot be read at "%s"', $this->fileName, $path));
        }

        if (str_starts_with($content, self::BYTE_ORDER_MARK)) {
            $content = substr($content, strlen(self::BYTE_ORDER_MARK));
        }

        $references = [];
        $seen = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, $content) ?: [] as $index => $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $fields = $this->parseLine($line, $index + 1);
            [$documentId, $page] = $fields;
            $key = $documentId . "\t" . $page;

            if (isset($seen[$key])) {
                throw new \InvalidArgumentException(sprintf('Line %d of %s: page %d of "%s" stands twice', $index + 1, $this->fileName, $page, $documentId));
            }

            $seen[$key] = true;
            $references[] = $reference(...$fields);
        }

        return $references;
    }

    /**
     * @return array{string, int, string, int, int, string}
     */
    private function parseLine(string $line, int $number): array
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, $this->fileName, self::FIELDS));
        }

        [$documentId, $page, $case, $firstCount, $secondCount, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, $this->fileName, $documentId));
        }

        if (preg_match(self::PAGE_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, $this->fileName));
        }

        if (!in_array($case, $this->cases, true)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no case (%s)', $number, $this->fileName, $case, implode(', ', $this->cases)));
        }

        return [
            $documentId,
            (int) $page,
            $case,
            $this->parseCount($firstCount, $this->firstCountName, $number),
            $this->parseCount($secondCount, $this->secondCountName, $number),
            $note,
        ];
    }

    private function parseCount(string $count, string $name, int $number): int
    {
        if (preg_match(self::COUNT_PATTERN, $count) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the %s must be a whole number', $number, $this->fileName, $name));
        }

        return (int) $count;
    }
}
