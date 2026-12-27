<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of figures: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, case, figures, pictures, note). "Figures" is what the figure hint of the page must count, "pictures" how many
 * pictures a reader sees. A page stands once.
 *
 * The cases: pictures that stand apart, one picture the PDF holds in pieces, pictures that touch or stand inside one
 * image, a picture that fills its page, a picture with drawn shapes (or a drawn graphic with pixel parts), an image
 * under the running text, decoration and nothing else, a scanned page.
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class FigureReferenceSet
{
    public const array CASES = [
        'picture', 'pieces', 'collage', 'full-page', 'mixed', 'background', 'decoration', 'scan',
    ];

    private const int FIELDS = 6;
    private const string FILE_NAME = 'the reference of figures';
    private const string PAGE_PATTERN = '/^[1-9]\d*$/D';
    private const string COUNT_PATTERN = '/^(0|[1-9]\d*)$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<FigureReference>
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
        $seen = [];

        foreach (preg_split(self::LINE_BREAK_PATTERN, $content) ?: [] as $index => $line) {
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $reference = self::parseLine($line, $index + 1);
            $key = $reference->documentId . "\t" . $reference->pdfPage;

            if (isset($seen[$key])) {
                throw new \InvalidArgumentException(sprintf('Line %d of %s: page %d of "%s" stands twice', $index + 1, self::FILE_NAME, $reference->pdfPage, $reference->documentId));
            }

            $seen[$key] = true;
            $references[] = $reference;
        }

        return $references;
    }

    private static function parseLine(string $line, int $number): FigureReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $case, $figures, $pictures, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::PAGE_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        if (!in_array($case, self::CASES, true)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no case (%s)', $number, self::FILE_NAME, $case, implode(', ', self::CASES)));
        }

        return new FigureReference(
            $documentId,
            (int) $page,
            $case,
            self::parseCount($figures, 'figures', $number),
            self::parseCount($pictures, 'pictures', $number),
            $note,
        );
    }

    private static function parseCount(string $count, string $name, int $number): int
    {
        if (preg_match(self::COUNT_PATTERN, $count) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the %s must be a whole number', $number, self::FILE_NAME, $name));
        }

        return (int) $count;
    }
}
