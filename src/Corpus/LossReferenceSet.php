<?php

declare(strict_types=1);

namespace PdfReader\Corpus;

/**
 * Loads the reference of losses: a tab separated file with `#` comment lines and one line per page (document id, PDF
 * page, case, words out, words lost, note). "Words out" is how many words of the page rightly stay out of the document
 * as rotated text or text of a graphic (0 for a page that must be read in full, the number of label words for a page
 * with a real graphic); "words lost" is how many may be lost without a reason (blur of the measure, or labels that
 * need not be read). A page stands once.
 *
 * The cases: a page set sideways, rotated margin furniture, a rotated label of a graphic, a single rotated label beside
 * the text, a watermark, upright text taken for rotated, a form, body text on a background panel, a sidebar on a tint,
 * a table whose cells were taken for a graphic or whose turned column heads are missing, the labels of a diagram.
 *
 * The pages of an observed case are measured and shown, but they are no target: the library does nothing for them, so
 * they count for no figure of the pages right (forms are neither recognised nor converted).
 *
 * @internal Part of the corpus tool, not part of the public API (use CorpusCommand, PdfSource and its loaders).
 */
final class LossReferenceSet
{
    public const array CASES = [
        'sideways-page', 'margin-furniture', 'graphic-label', 'side-label', 'watermark',
        'not-rotated', 'form', 'panel-text', 'sidebar', 'table', 'diagram',
    ];
    public const array OBSERVED_CASES = ['form'];

    private const int FIELDS = 6;
    private const string FILE_NAME = 'the reference of losses';
    private const string PAGE_PATTERN = '/^[1-9]\d*$/D';
    private const string COUNT_PATTERN = '/^(0|[1-9]\d*)$/D';
    private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
    private const string LINE_BREAK_PATTERN = '/\r?\n/';

    /**
     * @return list<LossReference>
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

    private static function parseLine(string $line, int $number): LossReference
    {
        $fields = explode("\t", $line);

        if (count($fields) !== self::FIELDS) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s needs %d fields', $number, self::FILE_NAME, self::FIELDS));
        }

        [$documentId, $page, $case, $wordsOut, $wordsLost, $note] = $fields;

        if (!CorpusStore::isDocumentId($documentId)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no document id', $number, self::FILE_NAME, $documentId));
        }

        if (preg_match(self::PAGE_PATTERN, $page) !== 1) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: the page must be a whole number above 0', $number, self::FILE_NAME));
        }

        if (!in_array($case, self::CASES, true)) {
            throw new \InvalidArgumentException(sprintf('Line %d of %s: "%s" is no case (%s)', $number, self::FILE_NAME, $case, implode(', ', self::CASES)));
        }

        return new LossReference(
            $documentId,
            (int) $page,
            $case,
            self::parseCount($wordsOut, 'words out', $number),
            self::parseCount($wordsLost, 'words lost', $number),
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
